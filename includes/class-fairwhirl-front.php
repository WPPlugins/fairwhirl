<?php
/**
 * Front end: decides where the wheel may load and passes its settings to the script.
 *
 * @package Fairwhirl
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loader for the wheel script, the [fairwhirl] button and the "code used" signal.
 */
class Fairwhirl_Front {

	/**
	 * Whether the script was already enqueued on this request.
	 *
	 * @var bool
	 */
	private static $loaded = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_load' ), 20 );
		add_shortcode( 'fairwhirl', array( __CLASS__, 'shortcode' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'embed_bar' ) );
	}

	/**
	 * The preview inside the admin page shows the store without the toolbar.
	 *
	 * @param bool $show Whether to show the toolbar.
	 * @return bool
	 */
	public static function embed_bar( $show ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag.
		return isset( $_GET['fairwhirl_embed'] ) && self::is_preview() ? false : $show;
	}

	/**
	 * Shop manager preview (?fairwhirl_preview=1).
	 *
	 * @return bool
	 */
	public static function is_preview() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag, only honoured for shop managers.
		return isset( $_GET['fairwhirl_preview'] ) && current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Codes from this plugin used in the order shown on the order received page (for the buyer only).
	 *
	 * @return array
	 */
	private static function used_codes() {
		if ( ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) {
			return array();
		}
		global $wp;
		$order_id = isset( $wp->query_vars['order-received'] ) ? absint( $wp->query_vars['order-received'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The order key is the access check WooCommerce uses on this page.
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		if ( ! $order || ! hash_equals( $order->get_order_key(), $key ) ) {
			return array();
		}
		$codes = array();
		foreach ( $order->get_coupon_codes() as $code ) {
			if ( Fairwhirl_Coupons::is_ours( $code ) ) {
				$codes[] = strtoupper( $code );
			}
		}
		return $codes;
	}

	/**
	 * Whether the popup may appear on this page (server-side rules; device rules run in the browser).
	 *
	 * @return bool
	 */
	public static function page_allowed() {
		$d = Fairwhirl_Options::get()['display'];
		if ( ( $d['hide_checkout'] && is_checkout() ) || ( $d['hide_cart'] && is_cart() ) || ( $d['hide_account'] && is_account_page() ) ) {
			return false;
		}
		if ( is_checkout() && is_order_received_page() ) {
			return false;
		}
		if ( is_user_logged_in() ) {
			if ( $d['hide_logged_in'] ) {
				return false;
			}
			if ( $d['hide_customers'] && get_user_meta( get_current_user_id(), 'paying_customer', true ) ) {
				return false;
			}
		}
		if ( 'all' !== $d['show_on'] ) {
			$id = function_exists( 'is_shop' ) && is_shop() ? wc_get_page_id( 'shop' ) : get_queried_object_id();
			$in = in_array( (int) $id, array_map( 'intval', $d['pages'] ), true );
			if ( ( 'include' === $d['show_on'] && ! $in ) || ( 'exclude' === $d['show_on'] && $in ) ) {
				return false;
			}
		}
		return (bool) apply_filters( 'fairwhirl_show_on_page', true );
	}

	/**
	 * Load on normal front-end pages when the wheel is on.
	 */
	public static function maybe_load() {
		if ( is_admin() || is_feed() || is_embed() ) {
			return;
		}
		$s       = Fairwhirl_Options::get();
		$preview = self::is_preview();
		if ( ! $s['enabled'] && ! $preview ) {
			return;
		}
		// The script loads on every page while the wheel is on. Where the popup is not allowed it only runs the
		// reminder bar and the "fairwhirl-open" buttons and links, so a visitor's code and countdown follow them around the shop.
		self::enqueue();
	}

	/**
	 * [fairwhirl text="Spin for a discount"] button that opens the wheel.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$s    = Fairwhirl_Options::get();
		$atts = shortcode_atts( array( 'text' => $s['texts']['teaser'] ), $atts, 'fairwhirl' );
		if ( ! $s['enabled'] && ! self::is_preview() ) {
			return '';
		}
		self::enqueue();
		return '<button type="button" class="fairwhirl-open fwhl-inline-btn">' . esc_html( $atts['text'] ) . '</button>';
	}

	/**
	 * Enqueue the script with its settings. Whether the popup may open by itself on this page is worked out here,
	 * so it is the same whether the page loader or a [fairwhirl] button asked first (block themes render content before the head).
	 */
	public static function enqueue() {
		if ( self::$loaded ) {
			return;
		}
		self::$loaded = true;
		$used         = self::used_codes();
		$auto         = self::is_preview() || self::page_allowed();
		$min          = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';
		$js           = file_exists( FAIRWHIRL_DIR . "assets/fairwhirl{$min}.js" ) ? "fairwhirl{$min}.js" : 'fairwhirl.js';
		$css          = file_exists( FAIRWHIRL_DIR . "assets/fairwhirl{$min}.css" ) ? "fairwhirl{$min}.css" : 'fairwhirl.css';
		wp_register_script(
			'fairwhirl',
			FAIRWHIRL_URL . 'assets/' . $js,
			array(),
			FAIRWHIRL_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( 'fairwhirl', 'window.fairwhirlConfig = ' . wp_json_encode( self::config( $auto, $used, FAIRWHIRL_URL . 'assets/' . $css ) ) . ';', 'before' );
		wp_enqueue_script( 'fairwhirl' );
	}

	/**
	 * Settings for the browser. Contains nothing personal, so cached pages are safe.
	 *
	 * @param bool   $auto Triggers allowed.
	 * @param array  $used Codes used.
	 * @param string $css  Stylesheet URL (the script loads it when needed).
	 * @return array
	 */
	public static function config( $auto, array $used, $css ) {
		$s      = Fairwhirl_Options::get();
		$t      = $s['texts'];
		$slices = array();
		$mode   = $s['mode'];
		$blank  = false;
		$stock  = false;
		foreach ( Fairwhirl_Options::wheel_slices() as $slice ) {
			$slices[] = array(
				'label' => $slice['label'],
				'color' => $slice['color'],
			);
			$blank    = $blank || 'none' === $slice['type'];
			$stock    = $stock || $slice['stock'] > 0;
		}
		$g = $s['design'];
		if ( self::is_preview() ) {
			// The admin preview can try a look before it is saved. Read-only, shop managers only.
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$sets   = Fairwhirl_Options::presets();
			$wheels = Fairwhirl_Options::wheels();
			$try    = isset( $_GET['fairwhirl_look'] ) ? sanitize_key( wp_unslash( $_GET['fairwhirl_look'] ) ) : '';
			$wheel  = isset( $_GET['fairwhirl_wheel'] ) ? sanitize_key( wp_unslash( $_GET['fairwhirl_wheel'] ) ) : '';
			$tpl    = isset( $_GET['fairwhirl_offer'] ) ? sanitize_key( wp_unslash( $_GET['fairwhirl_offer'] ) ) : '';
			$all    = Fairwhirl_Options::templates();
			$recolor = false;
			if ( isset( $sets[ $try ] ) && $try !== $g['preset'] ) {
				$g = array_merge(
					$g,
					array(
						'preset'      => $try,
						'wheel'       => $sets[ $try ]['wheel'],
						'button'      => $sets[ $try ]['button'],
						'button_text' => $sets[ $try ]['btext'],
						'ink'         => $sets[ $try ]['ink'],
						'bg'          => $sets[ $try ]['bg'],
						'text'        => $sets[ $try ]['text'],
						'panel'       => $sets[ $try ]['panel'],
						'side'        => $sets[ $try ]['side'],
						'radius'      => $sets[ $try ]['radius'],
						'slice_auto'  => true,
					)
				);
				$recolor = true;
			}
			$accent = isset( $_GET['fairwhirl_accent'] ) ? sanitize_hex_color( '#' . sanitize_key( wp_unslash( $_GET['fairwhirl_accent'] ) ) ) : '';
			if ( $accent && strtolower( $accent ) !== strtolower( $g['ink'] ) ) {
				$g['ink'] = $accent;
				$recolor  = $recolor || 'halo' === ( isset( $wheels[ $wheel ] ) ? $wheel : $g['wheel'] );
			}
			if ( isset( $wheels[ $wheel ] ) && ( $recolor || $wheel !== $g['wheel'] ) ) {
				$g['wheel']      = $wheel;
				$g['slice_auto'] = true;
				$recolor         = true;
			}
			if ( isset( $all[ $tpl ] ) ) {
				$rows    = Fairwhirl_Options::template_slices( $tpl, $g['wheel'], 24, $g['ink'] );
				$slices  = array();
				$recolor = true;
				$mode    = $all[ $tpl ]['mode'];
				$blank   = false;
				$stock   = false;
				foreach ( $rows as $row ) {
					$stock = $stock || $row['stock'] > 0;
				}
				for ( $i = 0; $i < ( 'same' === $all[ $tpl ]['mode'] ? 6 : count( $rows ) ); $i++ ) {
					$slices[] = array( 'label' => 'same' === $all[ $tpl ]['mode'] ? $rows[0]['label'] : $rows[ $i ]['label'] );
				}
			}
			if ( $recolor ) {
				$colors = Fairwhirl_Options::wheel_colors( $g['wheel'], count( $slices ), $g['ink'] );
				foreach ( $slices as $i => $slice ) {
					$slices[ $i ]['color'] = $colors[ $i ];
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}
		// The default line promises an offer on every slice. A wheel with a "No discount" slice must not say that.
		$intro = 'same' === $mode ? $t['same_text'] : $t['text'];
		if ( $blank && 'same' !== $mode && Fairwhirl_Options::defaults()['texts']['text'] === $intro ) {
			$intro = __( 'One spin per email.', 'fairwhirl' );
		}
		// What the small print promises must match the limits that are on.
		$repeat = (int) $s['limits']['repeat_days'];
		if ( $repeat > 0 ) {
			/* translators: %d: number of days */
			$once = sprintf( _n( 'One spin per email address every %d day. No purchase needed to spin.', 'One spin per email address every %d days. No purchase needed to spin.', $repeat, 'fairwhirl' ), $repeat );
		} elseif ( $s['limits']['device'] ) {
			$once = __( 'One spin per email address and device. No purchase needed to spin.', 'fairwhirl' );
		} else {
			$once = __( 'One spin per email address. No purchase needed to spin.', 'fairwhirl' );
		}
		$logo    = $g['logo_id'] ? wp_get_attachment_image_url( $g['logo_id'], 'thumbnail' ) : '';
		$privacy = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
		$config  = array(
			'rest'    => esc_url_raw( rest_url( Fairwhirl_REST::NS . '/' ) ),
			'cartApi' => esc_url_raw( rest_url( 'wc/store/v1/cart' ) ),
			'nonce'   => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'css'     => esc_url_raw( add_query_arg( 'ver', FAIRWHIRL_VERSION, $css ) ),
			'auto'    => (bool) $auto,
			'preview' => self::is_preview(),
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'embed'   => self::is_preview() && isset( $_GET['fairwhirl_embed'] ),
			'used'    => $used,
			'page'    => array(
				'cart'     => is_cart(),
				'checkout' => is_checkout(),
			),
			'rtl'     => is_rtl(),
			'mode'    => $mode,
			'stock'   => $stock,
			'repeat'  => (int) $s['limits']['repeat_days'],
			'slices'  => $slices,
			'form'    => array(
				'name'    => (bool) $s['form']['name_field'],
				'consent' => (bool) $s['form']['consent_field'],
				'odds'    => (bool) $s['form']['odds_link'],
				'badge'   => (bool) $s['form']['badge_field'],
			),
			'design'  => array(
				'button'     => $g['button'],
				'buttonText' => $g['button_text'],
				'ink'        => $g['ink'],
				'bg'         => $g['bg'],
				'text'       => $g['text'],
				'panel'      => $g['panel'],
				'sliceText'  => $g['slice_auto'] ? '' : $g['slice_text'],
				'logo'       => $logo ? esc_url_raw( $logo ) : '',
				'popup'      => $g['preset'],
				'wheel'      => $g['wheel'],
				'font'       => $g['font'],
				'side'       => $g['side'],
				'radius'     => (int) $g['radius'],
				'overlay'    => (int) $g['overlay'],
				'blur'       => (bool) $g['blur'],
				'lights'     => (bool) $g['lights'],
				'confetti'   => (bool) $g['confetti'],
				'spin'       => (int) $g['spin_secs'],
			),
			'display' => array(
				'delay'         => (int) $s['display']['delay'],
				'scroll'        => (int) $s['display']['scroll'],
				'exit'          => (bool) $s['display']['exit'],
				'mobile'        => $s['display']['mobile'],
				'teaserDesktop' => (bool) $s['display']['teaser_desktop'],
				'teaserSide'    => $s['display']['teaser_side'],
				'devices'       => $s['display']['devices'],
				'closeDays'     => (int) $s['display']['close_days'],
				'minCart'       => (float) $s['display']['min_cart'],
				'bar'           => (bool) $s['display']['bar'],
				'barSide'       => $s['display']['bar_side'],
			),
			'text'    => array(
				'heading'   => $t['heading'],
				'badge'     => $t['badge'],
				'hub'       => __( 'SPIN', 'fairwhirl' ),
				'text'      => $intro,
				'button'    => $t['button'],
				'email'     => $t['email'],
				'name'      => $t['name'],
				'consent'   => $t['consent'],
				'teaser'    => $t['teaser'],
				'noThanks'  => $t['no_thanks'],
				'continue'  => $t['continue'],
				'rules'     => $t['rules_extra'],
				'privacy'   => $privacy ? esc_url_raw( $privacy ) : '',
				'privacyL'  => __( 'Privacy policy', 'fairwhirl' ),
				'close'     => __( 'Close', 'fairwhirl' ),
				'odds'      => __( 'See odds and rules', 'fairwhirl' ),
				'oddsTitle' => __( 'Odds and rules', 'fairwhirl' ),
				'oddsNote'  => 'same' === $mode
					? __( 'Everyone gets the same reward. The wheel only reveals it.', 'fairwhirl' )
					: __( 'The store sets these chances. Your result is picked on the store\'s server with a secure random number, not in your browser. When a reward runs out, its chance is shared among the others.', 'fairwhirl' ),
				'reward'    => __( 'Reward', 'fairwhirl' ),
				'chance'    => __( 'Chance', 'fairwhirl' ),
				'left'      => __( 'Left', 'fairwhirl' ),
				'gone'      => __( 'Gone', 'fairwhirl' ),
				'back'      => __( 'Back', 'fairwhirl' ),
				'oneSpin'   => $once,
				/* translators: %s: number of days. Short, shown in a countdown: "3d 04:10:22". */
				'days'      => __( '%sd', 'fairwhirl' ),
				'testNote'  => self::is_preview() && ! isset( $_GET['fairwhirl_embed'] ) ? __( 'Preview: this was a real spin. It made a real code and a lead, so you can test the checkout.', 'fairwhirl' ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				/* translators: %s: reward label, e.g. 15% OFF */
				'yourCode'  => __( 'Your code: %s', 'fairwhirl' ),
				'copy'      => __( 'Copy', 'fairwhirl' ),
				'copied'    => __( 'Copied', 'fairwhirl' ),
				'single'    => $s['coupons']['lock_email'] ? __( 'Single use, for this email address only.', 'fairwhirl' ) : __( 'Single use.', 'fairwhirl' ),
				/* translators: %s: time left, e.g. 23:59:12 */
				'expiresIn' => __( 'Expires in %s', 'fairwhirl' ),
				'spinning'  => __( 'Spinning…', 'fairwhirl' ),
				'badEmail'  => __( 'Please enter a valid email address.', 'fairwhirl' ),
				'error'     => __( 'Sorry, something went wrong. Please try again.', 'fairwhirl' ),
				/* translators: %s: reward label */
				'barText'   => __( 'Your %s code is saved in your cart', 'fairwhirl' ),
				/* translators: %s: reward label */
				'live'      => __( 'Result: %s.', 'fairwhirl' ),
				'dismiss'   => __( 'Hide', 'fairwhirl' ),
			),
		);
		return apply_filters( 'fairwhirl_front_config', $config );
	}
}
