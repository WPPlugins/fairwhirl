<?php
/**
 * WooCommerce coupons: creating, auto-applying, free shipping and redemption tracking.
 *
 * @package Fairwhirl
 */

defined( 'ABSPATH' ) || exit;

/**
 * One unique coupon per spin.
 */
class Fairwhirl_Coupons {

	const SESSION_CODE = 'fairwhirl_code';
	const SESSION_OFF  = 'fairwhirl_off';

	/**
	 * True while this class applies a coupon itself (silences the "applied" notice).
	 *
	 * @var bool
	 */
	private static $applying = false;

	/**
	 * True while the visitor is taking a coupon off themselves (as opposed to WooCommerce dropping an invalid one).
	 *
	 * @var bool
	 */
	private static $removing = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'maybe_apply_loaded' ), 20 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'maybe_apply' ), 20, 0 );
		add_action( 'woocommerce_after_cart_item_quantity_update', array( __CLASS__, 'maybe_apply' ), 20, 0 );
		add_action( 'woocommerce_removed_coupon', array( __CLASS__, 'removed' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'watch_removal' ), 10, 3 );
		add_filter( 'woocommerce_coupon_is_valid', array( __CLASS__, 'one_per_cart' ), 10, 2 );
		add_filter( 'woocommerce_coupon_message', array( __CLASS__, 'quiet_message' ), 10, 3 );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'free_shipping' ), 50 );
		foreach ( array( 'processing', 'completed', 'on-hold' ) as $status ) {
			add_action( 'woocommerce_order_status_' . $status, array( __CLASS__, 'order_paid' ) );
		}
	}

	/**
	 * A new unique code.
	 *
	 * @return string
	 */
	public static function new_code() {
		$prefix   = Fairwhirl_Options::get()['coupons']['prefix'];
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		for ( $try = 0; $try < 20; $try++ ) {
			$chars = '';
			for ( $i = 0; $i < 8; $i++ ) {
				$chars .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
			}
			$code = ( '' !== $prefix ? $prefix . '-' : '' ) . substr( $chars, 0, 4 ) . '-' . substr( $chars, 4 );
			if ( ! wc_get_coupon_id_by_code( $code ) ) {
				return $code;
			}
		}
		return ( '' !== $prefix ? $prefix . '-' : '' ) . strtoupper( wp_generate_password( 12, false ) );
	}

	/**
	 * Create the WooCommerce coupon for a slice.
	 *
	 * @param array  $slice Slice settings.
	 * @param string $email Email the code is locked to.
	 * @param array  $also  More addresses of the same person that may use the code (a signed-in customer's account and billing address).
	 * @return array{code:string,id:int,expires:int}|WP_Error
	 */
	public static function create( array $slice, $email, array $also = array() ) {
		$settings = Fairwhirl_Options::get();
		$code     = self::new_code();
		$expires  = time() + max( 1, (int) $slice['expiry_hours'] ) * HOUR_IN_SECONDS;
		try {
			$coupon = new WC_Coupon();
			$coupon->set_code( $code );
			/* translators: 1: slice label, 2: email */
			$coupon->set_description( sprintf( __( 'Fairwhirl spin: %1$s for %2$s', 'fairwhirl' ), $slice['label'], $email ) );
			if ( 'percent' === $slice['type'] ) {
				$coupon->set_discount_type( 'percent' );
				$coupon->set_amount( $slice['amount'] );
			} elseif ( 'fixed' === $slice['type'] ) {
				$coupon->set_discount_type( 'fixed_cart' );
				$coupon->set_amount( $slice['amount'] );
			} else {
				$coupon->set_discount_type( 'fixed_cart' );
				$coupon->set_amount( 0 );
				$coupon->set_free_shipping( true );
			}
			$coupon->set_date_expires( $expires );
			$coupon->set_usage_limit( 1 );
			$coupon->set_usage_limit_per_user( 1 );
			$coupon->set_individual_use( false );
			if ( $slice['min_spend'] > 0 ) {
				$coupon->set_minimum_amount( $slice['min_spend'] );
			}
			if ( ! empty( $slice['exclude_sale'] ) ) {
				$coupon->set_exclude_sale_items( true );
			}
			if ( $settings['coupons']['lock_email'] ) {
				$coupon->set_email_restrictions( array_values( array_unique( array_map( 'strtolower', array_filter( array_merge( array( $email ), $also ), 'is_email' ) ) ) ) );
			}
			$coupon->update_meta_data( '_fairwhirl_slice', $slice['id'] );
			$coupon->update_meta_data( '_fairwhirl_type', $slice['type'] );
			$coupon = apply_filters( 'fairwhirl_coupon_before_save', $coupon, $slice, $email );
			$id     = $coupon->save();
		} catch ( Exception $e ) {
			return new WP_Error( 'fairwhirl_coupon', $e->getMessage() );
		}
		if ( ! $id ) {
			return new WP_Error( 'fairwhirl_coupon', __( 'The coupon could not be created.', 'fairwhirl' ) );
		}
		return array(
			'code'    => $code,
			'id'      => (int) $id,
			'expires' => $expires,
		);
	}

	/**
	 * Whether a code belongs to this plugin.
	 *
	 * @param string $code Code.
	 * @return bool
	 */
	public static function is_ours( $code ) {
		$id = wc_get_coupon_id_by_code( $code );
		return $id && '' !== (string) get_post_meta( $id, '_fairwhirl_slice', true );
	}

	/**
	 * Remember a code for this visitor's cart and apply it now if the cart allows.
	 *
	 * @param string $code Code.
	 * @return bool Applied now.
	 */
	public static function remember( $code ) {
		if ( ! WC()->session ) {
			return false;
		}
		WC()->session->set( self::SESSION_CODE, $code );
		WC()->session->set( self::SESSION_OFF, null );
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		return self::maybe_apply();
	}

	/**
	 * After the cart loads from the session.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function maybe_apply_loaded( $cart ) {
		if ( self::maybe_apply( $cart ) ) {
			$cart->calculate_totals();
		}
	}

	/**
	 * Apply the remembered code when the cart has items and the coupon is valid.
	 *
	 * @param WC_Cart|null $cart Cart.
	 * @return bool Applied.
	 */
	public static function maybe_apply( $cart = null ) {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return false;
		}
		$cart = $cart instanceof WC_Cart ? $cart : WC()->cart;
		$code = WC()->session->get( self::SESSION_CODE );
		if ( ! $cart || ! $code || WC()->session->get( self::SESSION_OFF ) || $cart->is_empty() ) {
			return false;
		}
		if ( $cart->has_discount( $code ) ) {
			return true;
		}
		$coupon = new WC_Coupon( $code );
		if ( ! $coupon->get_id() ) {
			WC()->session->set( self::SESSION_CODE, null );
			return false;
		}
		$discounts = new WC_Discounts( $cart );
		$valid     = $discounts->is_coupon_valid( $coupon );
		if ( is_wp_error( $valid ) ) {
			return false;
		}
		self::$applying = true;
		$ok             = $cart->apply_coupon( $code );
		self::$applying = false;
		return (bool) $ok;
	}

	/**
	 * Note when a cart request is the visitor removing a coupon (block cart and checkout).
	 *
	 * @param mixed           $result  Response to replace the requested one, usually null.
	 * @param WP_REST_Server  $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function watch_removal( $result, $server, $request ) {
		if ( false !== strpos( (string) $request->get_route(), '/cart/remove-coupon' ) ) {
			self::$removing = true;
		}
		return $result;
	}

	/**
	 * Only one wheel code per cart. Codes are single use and one per person, so a second one
	 * can only come from a second address. Without this rule several of them would add up.
	 *
	 * @param bool      $valid  Valid so far.
	 * @param WC_Coupon $coupon Coupon being checked.
	 * @return bool
	 * @throws Exception When another wheel code is already in the cart.
	 */
	public static function one_per_cart( $valid, $coupon ) {
		if ( ! $valid || ! WC()->cart || '' === (string) $coupon->get_meta( '_fairwhirl_slice' ) ) {
			return $valid;
		}
		$mine = wc_strtolower( $coupon->get_code() );
		foreach ( WC()->cart->get_applied_coupons() as $code ) {
			if ( wc_strtolower( $code ) === $mine ) {
				break; // Codes before this one were checked already; this one came first among the wheel codes.
			}
			if ( self::is_ours( $code ) ) {
				throw new Exception( esc_html__( 'Only one code from the discount wheel can be used per order.', 'fairwhirl' ), 100 );
			}
		}
		return $valid;
	}

	/**
	 * The visitor removed our code: don't add it back. (WooCommerce also removes a code by itself when the cart
	 * stops meeting its rules; that one comes back when the cart meets them again.)
	 *
	 * @param string $code Code.
	 */
	public static function removed( $code ) {
		if ( ! WC()->session ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of which WooCommerce request this is.
		$by_visitor = self::$removing || isset( $_GET['remove_coupon'] ) || ( isset( $_GET['wc-ajax'] ) && 'remove_coupon' === $_GET['wc-ajax'] );
		if ( ! $by_visitor ) {
			return;
		}
		$ours = WC()->session->get( self::SESSION_CODE );
		if ( $ours && wc_strtolower( $ours ) === wc_strtolower( $code ) ) {
			WC()->session->set( self::SESSION_OFF, 1 );
		}
	}

	/**
	 * No "Coupon code applied" notice when the plugin applies the code by itself.
	 *
	 * @param string    $msg      Message.
	 * @param int       $msg_code Message code.
	 * @param WC_Coupon $coupon   Coupon.
	 * @return string
	 */
	public static function quiet_message( $msg, $msg_code, $coupon ) {
		return self::$applying ? '' : $msg;
	}

	/**
	 * Free shipping slices: make delivery free when such a code is in the cart.
	 * If the zone has a "Free shipping" method, WooCommerce offers it next to the others;
	 * otherwise the cheapest delivery method costs 0.
	 *
	 * @param array $rates Rates.
	 * @return array
	 */
	public static function free_shipping( $rates ) {
		if ( ! WC()->cart ) {
			return $rates;
		}
		$ours = false;
		foreach ( WC()->cart->get_coupons() as $coupon ) {
			if ( 'ship' === $coupon->get_meta( '_fairwhirl_type' ) ) {
				$ours = true;
				break;
			}
		}
		if ( ! $ours ) {
			return $rates;
		}
		$cheapest = null;
		foreach ( $rates as $key => $rate ) {
			if ( 'free_shipping' === $rate->get_method_id() ) {
				return $rates; // The shop's own "Free shipping" method is offered. Every other choice stays as it is.
			}
			if ( 'local_pickup' === $rate->get_method_id() || false !== strpos( $rate->get_method_id(), 'pickup' ) ) {
				continue;
			}
			if ( null === $cheapest || (float) $rate->get_cost() < (float) $rates[ $cheapest ]->get_cost() ) {
				$cheapest = $key;
			}
		}
		// No "Free shipping" method in this zone: the cheapest delivery becomes free. Faster, dearer choices keep their price.
		if ( null !== $cheapest ) {
			$rates[ $cheapest ]->set_cost( 0 );
			$rates[ $cheapest ]->set_taxes( array() );
		}
		return $rates;
	}

	/**
	 * Count wheel codes used in a paid (or on-hold) order, once per order.
	 *
	 * @param int $order_id Order id.
	 */
	public static function order_paid( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_fairwhirl_counted' ) ) {
			return;
		}
		$found = false;
		foreach ( $order->get_items( 'coupon' ) as $item ) {
			$lead = Fairwhirl_DB::lead_by_code( $item->get_code() );
			if ( ! $lead ) {
				continue;
			}
			$discount = (float) $item->get_discount() + (float) $item->get_discount_tax();
			Fairwhirl_DB::update_lead(
				$lead['id'],
				array(
					'order_id' => $order->get_id(),
					'used_at'  => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			Fairwhirl_DB::bump( 'used', $lead['slice_id'] );
			Fairwhirl_DB::bump( 'discount', $lead['slice_id'], (int) round( $discount * 100 ) );
			if ( ! $found ) {
				Fairwhirl_DB::bump( 'revenue', $lead['slice_id'], (int) round( (float) $order->get_total() * 100 ) );
			}
			$found = true;
		}
		if ( $found ) {
			$order->update_meta_data( '_fairwhirl_counted', 1 );
			$order->save_meta_data();
			if ( WC()->session && WC()->session->get( self::SESSION_CODE ) ) {
				WC()->session->set( self::SESSION_CODE, null );
			}
		}
	}

	/**
	 * Delete expired, unused wheel coupons after the owner's grace period.
	 */
	public static function cleanup() {
		$days = (int) Fairwhirl_Options::get()['coupons']['cleanup_days'];
		if ( $days <= 0 ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 200,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'     => '_fairwhirl_slice',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => 'date_expires',
						'value'   => time() - $days * DAY_IN_SECONDS,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => 'usage_count',
						'value'   => 0,
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
	}

	/**
	 * Email the code (only when the owner turned it on).
	 *
	 * @param string $email   Address.
	 * @param string $code    Code.
	 * @param string $label   Reward label.
	 * @param int    $expires Expiry timestamp.
	 */
	public static function send_email( $email, $code, $label, $expires ) {
		$mailer = WC()->mailer();
		/* translators: %s: reward label */
		$heading = sprintf( __( 'Your code: %s', 'fairwhirl' ), $label );
		$body    = '<p>' . esc_html__( 'Here is your discount code. It is already saved in your cart on this device.', 'fairwhirl' ) . '</p>';
		$body   .= '<p style="font-size:22px;font-weight:bold;letter-spacing:2px">' . esc_html( $code ) . '</p>';
		/* translators: %s: date and time */
		$body .= '<p>' . esc_html( sprintf( __( 'Single use, for this email address. Expires: %s', 'fairwhirl' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $expires ) ) ) . '</p>';
		$body .= '<p><a href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' . esc_html__( 'Go to the shop', 'fairwhirl' ) . '</a></p>';
		$mailer->send( $email, wp_strip_all_tags( $heading ) . ' - ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $mailer->wrap_message( $heading, $body ) );
	}
}
