<?php
/**
 * WordPress privacy tools: export, erase, suggested policy text.
 *
 * @package Fairwhirl
 */

defined( 'ABSPATH' ) || exit;

/**
 * Personal data held in the leads table.
 */
class Fairwhirl_Privacy {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $list Exporters.
	 * @return array
	 */
	public static function exporters( $list ) {
		$list['fairwhirl'] = array(
			'exporter_friendly_name' => __( 'Fairwhirl spin wheel', 'fairwhirl' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $list;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $list Erasers.
	 * @return array
	 */
	public static function erasers( $list ) {
		$list['fairwhirl'] = array(
			'eraser_friendly_name' => __( 'Fairwhirl spin wheel', 'fairwhirl' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $list;
	}

	/**
	 * Export spins for an email.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export( $email ) {
		$data = array();
		foreach ( Fairwhirl_DB::leads_for_email( $email ) as $lead ) {
			$data[] = array(
				'group_id'    => 'fairwhirl',
				'group_label' => __( 'Spin wheel', 'fairwhirl' ),
				'item_id'     => 'fairwhirl-' . $lead['id'],
				'data'        => array(
					array(
						'name'  => __( 'Date', 'fairwhirl' ),
						'value' => $lead['created'] . ' UTC',
					),
					array(
						'name'  => __( 'Email', 'fairwhirl' ),
						'value' => $lead['email'],
					),
					array(
						'name'  => __( 'Name', 'fairwhirl' ),
						'value' => $lead['name'],
					),
					array(
						'name'  => __( 'Marketing consent', 'fairwhirl' ),
						'value' => $lead['consent'] ? __( 'Yes', 'fairwhirl' ) . ': ' . $lead['consent_text'] : __( 'No', 'fairwhirl' ),
					),
					array(
						'name'  => __( 'Reward', 'fairwhirl' ),
						'value' => $lead['slice_label'],
					),
					array(
						'name'  => __( 'Coupon code', 'fairwhirl' ),
						'value' => $lead['coupon_code'],
					),
					array(
						'name'  => __( 'Code expires', 'fairwhirl' ),
						'value' => $lead['expires'] ? $lead['expires'] . ' UTC' : '',
					),
					array(
						'name'  => __( 'Used in order', 'fairwhirl' ),
						'value' => $lead['order_id'] ? '#' . $lead['order_id'] . ( $lead['used_at'] ? ' (' . $lead['used_at'] . ' UTC)' : '' ) : '',
					),
					array(
						'name'  => __( 'Browser check', 'fairwhirl' ),
						'value' => '' !== $lead['device_hash'] || '' !== $lead['ip_hash'] ? __( 'A one-way code of the browser ID or IP address is kept to stop repeat spins. It cannot be turned back into the original.', 'fairwhirl' ) : '',
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Delete lead rows and take their email address out of WooCommerce too: an unused code is deleted,
	 * a used one stays for the order history without the address. Used by the eraser, the retention
	 * clean-up and "Delete selected" on the Leads tab.
	 *
	 * @param array $leads Lead rows (each with id and coupon_id).
	 */
	public static function forget( array $leads ) {
		foreach ( $leads as $lead ) {
			if ( empty( $lead['coupon_id'] ) || ! class_exists( 'WC_Coupon' ) ) {
				continue;
			}
			$coupon = new WC_Coupon( (int) $lead['coupon_id'] );
			if ( ! $coupon->get_id() || '' === (string) $coupon->get_meta( '_fairwhirl_slice' ) ) {
				continue;
			}
			if ( 0 === (int) $coupon->get_usage_count() ) {
				wp_delete_post( $coupon->get_id(), true );
				continue;
			}
			$coupon->set_email_restrictions( array() );
			$coupon->set_description( __( 'Fairwhirl spin (email erased)', 'fairwhirl' ) );
			$coupon->save();
		}
		Fairwhirl_DB::delete_leads( wp_list_pluck( $leads, 'id' ) );
	}

	/**
	 * Erase spins for an email (the coupon itself stays, like any WooCommerce coupon, without the email).
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		$leads = Fairwhirl_DB::leads_for_email( $email );
		self::forget( $leads );
		return array(
			'items_removed'  => count( $leads ),
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . esc_html__( 'When you use the discount wheel, we store the email address you enter (and your first name if asked), whether you ticked the box to receive offers and the exact wording of that box, the time, the reward and the coupon code. A random device identifier and, if the store turns it on, your IP address are stored only as one-way codes to stop repeat spins. We use the email to lock the coupon to you and, only if you agreed, to send you offers.', 'fairwhirl' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Your browser keeps your code, its expiry, a random device identifier and the time you used or closed the wheel in local storage, so the reminder bar can show the code and the wheel does not come back too soon. The coupon holds the email address it is locked to. Nothing is sent to other companies by the wheel.', 'fairwhirl' ) . '</p>';
		wp_add_privacy_policy_content( 'Fairwhirl', wp_kses_post( $text ) );
	}
}
