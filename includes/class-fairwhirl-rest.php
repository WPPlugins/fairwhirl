<?php
/**
 * REST endpoints: open (token and live odds) and spin. They work on cached pages.
 *
 * @package Fairwhirl
 */

defined( 'ABSPATH' ) || exit;

/**
 * The spin happens here, never in the browser.
 */
class Fairwhirl_REST {

	const NS = 'fairwhirl/v1';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register routes. Both are public: visitors are guests, and every check happens inside.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/open',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'open' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'preview' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/spin',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'spin' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'email'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'name'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'consent' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'token'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'device'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'website' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Whether spins are allowed now (on, or a shop manager previewing).
	 *
	 * @return bool
	 */
	private static function live() {
		return Fairwhirl_Options::get()['enabled'] || current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Slices with their live state: which are gone and the real chance of the rest.
	 *
	 * @return array List of [ slice, available, effective chance ].
	 */
	public static function live_slices() {
		$settings = Fairwhirl_Options::get();
		$slices   = Fairwhirl_Options::wheel_slices();
		$given    = Fairwhirl_DB::given_counts();
		$out      = array();
		$total    = 0;
		foreach ( $slices as $slice ) {
			$left  = $slice['stock'] > 0 ? max( 0, $slice['stock'] - ( isset( $given[ $slice['id'] ] ) ? $given[ $slice['id'] ] : 0 ) ) : -1;
			$avail = 0 !== $left;
			$out[] = array(
				'slice' => $slice,
				'left'  => $left,
				'avail' => $avail,
				'eff'   => 0,
			);
			if ( $avail ) {
				$total += 'same' === $settings['mode'] ? 1 : $slice['chance'];
			}
		}
		foreach ( $out as $i => $row ) {
			if ( $row['avail'] && $total > 0 ) {
				$out[ $i ]['eff'] = round( ( 'same' === $settings['mode'] ? 1 : $row['slice']['chance'] ) * 100 / $total, 2 );
			}
		}
		return $out;
	}

	/**
	 * The wheel was opened: count the view, hand out a spin token and the live odds.
	 *
	 * @return WP_REST_Response
	 */
	public static function open( WP_REST_Request $req ) {
		nocache_headers();
		if ( ! self::live() ) {
			return self::fail( __( 'The wheel is not running right now.', 'fairwhirl' ), 403, 'off' );
		}
		// A shop manager looking at the preview is not a visitor: keep it out of the stats.
		if ( ! ( rest_sanitize_boolean( $req['preview'] ) && current_user_can( 'manage_woocommerce' ) ) ) {
			Fairwhirl_DB::bump( 'view' );
		}
		$odds = array();
		foreach ( self::live_slices() as $row ) {
			$odds[] = array(
				'chance' => $row['eff'],
				'gone'   => ! $row['avail'],
				'left'   => $row['left'],
			);
		}
		$now = array();
		foreach ( Fairwhirl_Options::wheel_slices() as $slice ) {
			$now[] = array(
				'label' => $slice['label'],
				'color' => $slice['color'],
			);
		}
		return new WP_REST_Response(
			array(
				'token'  => Fairwhirl_Guard::token(),
				'odds'   => $odds,
				// The wheel as it is right now: a cached page may still hold an older list.
				'slices' => $now,
			)
		);
	}

	/**
	 * An error response.
	 *
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @param string $code    Short code.
	 * @return WP_REST_Response
	 */
	private static function fail( $message, $status = 400, $code = 'invalid' ) {
		return new WP_REST_Response(
			array(
				'code'    => $code,
				'message' => $message,
			),
			$status
		);
	}

	/**
	 * Pick a slice with a secure random number, using the chances and remaining stock.
	 *
	 * @param array|null $rows Live slices (from live_slices()); read fresh when null.
	 * @return int|null Wheel index, or null when nothing is left.
	 */
	public static function pick( $rows = null ) {
		$rows  = null === $rows ? self::live_slices() : $rows;
		$pool  = array();
		$total = 0;
		foreach ( $rows as $i => $row ) {
			if ( ! $row['avail'] ) {
				continue;
			}
			$weight = (int) round( $row['eff'] * 100 );
			if ( $weight > 0 ) {
				$pool[ $i ] = $weight;
				$total     += $weight;
			}
		}
		if ( $total <= 0 ) {
			return null;
		}
		$r = random_int( 1, $total );
		foreach ( $pool as $i => $weight ) {
			$r -= $weight;
			if ( $r <= 0 ) {
				return $i;
			}
		}
		return array_key_last( $pool );
	}

	/**
	 * The part of a spin that must not overlap with another visitor's: the repeat checks, the pick,
	 * one unit of the reward's stock and the saved lead. Runs under Fairwhirl_DB::lock() where the
	 * database has named locks; the checks after saving cover databases that do not.
	 *
	 * @param array  $s       Settings.
	 * @param string $email   Email.
	 * @param string $key     Comparison key of the email.
	 * @param string $dhash   Hash of the browser id, or ''.
	 * @param string $name    First name.
	 * @param bool   $consent Marketing consent.
	 * @return array|WP_REST_Response [ slice, wheel index, lead row, lead id ], or the refusal.
	 */
	private static function reserve( array $s, $email, $key, $dhash, $name, $consent ) {
		$days = (int) $s['limits']['repeat_days'];
		if ( Fairwhirl_DB::seen( 'email_key', $key, $days ) ) {
			return self::fail( __( 'This email address has already had a spin.', 'fairwhirl' ), 409, 'repeat' );
		}
		if ( $s['limits']['device'] && Fairwhirl_DB::seen( 'device_hash', $dhash, $days ) ) {
			return self::fail( __( 'This device has already had a spin.', 'fairwhirl' ), 409, 'device' );
		}
		// Pick, then take one unit of that reward. If its last one has just gone to someone else,
		// pick again from the other rewards, so nobody is told "all given out" while one is left.
		$slice  = null;
		$index  = null;
		$slices = Fairwhirl_Options::wheel_slices();
		$gone   = array();
		for ( $try = 0; $try <= count( $slices ); $try++ ) {
			$rows = self::live_slices();
			foreach ( $rows as $i => $row ) {
				if ( in_array( $row['slice']['id'], $gone, true ) ) {
					$rows[ $i ]['avail'] = false;
				}
			}
			$index = self::pick( $rows );
			if ( null === $index ) {
				break;
			}
			if ( Fairwhirl_DB::claim( $slices[ $index ]['id'], (int) $slices[ $index ]['stock'] ) ) {
				$slice = $slices[ $index ];
				break;
			}
			$gone[] = $slices[ $index ]['id'];
		}
		if ( null === $slice ) {
			return self::fail( __( 'All rewards have been given out. Thank you for stopping by.', 'fairwhirl' ), 410, 'empty' );
		}
		if ( 'same' === $s['mode'] ) {
			$index = random_int( 0, count( $slices ) - 1 ); // Every slice is the same reward; any one is honest.
		}
		$lead = array(
			'email'        => $email,
			'email_key'    => $key,
			'name'         => $s['form']['name_field'] ? $name : '',
			'consent'      => $consent ? 1 : 0,
			'consent_text' => $consent ? mb_substr( $s['texts']['consent'], 0, 255 ) : '',
			'ip_hash'      => $s['limits']['store_ip'] ? Fairwhirl_Guard::hash( Fairwhirl_Guard::ip() ) : '',
			'device_hash'  => $dhash,
			'slice_id'     => $slice['id'],
			'slice_label'  => mb_substr( $slice['label'], 0, 60 ),
		);
		// The lead is saved before any code exists, and the saved row is the visitor's claim on the spin.
		$lead_id = Fairwhirl_DB::insert_lead( $lead );
		if ( ! $lead_id && '' !== $lead['name'] ) {
			$lead['name'] = ''; // A name the database cannot store must not block the spin.
			$lead_id      = Fairwhirl_DB::insert_lead( $lead );
		}
		if ( ! $lead_id ) {
			Fairwhirl_DB::release( $slice['id'] );
			return self::fail( __( 'Sorry, something went wrong. Please try again.', 'fairwhirl' ), 500, 'lead' );
		}
		// Without a database lock, requests sent at the same moment can all get this far. A row that finds
		// another one for the same address or browser gives its spin up, so at most one of them keeps it.
		$repeat = ! Fairwhirl_DB::is_first( 'email_key', $key, $days, $lead_id );
		$twice  = $s['limits']['device'] && ! Fairwhirl_DB::is_first( 'device_hash', $dhash, $days, $lead_id );
		if ( $repeat || $twice ) {
			Fairwhirl_DB::delete_leads( array( $lead_id ) );
			Fairwhirl_DB::release( $slice['id'] );
			return $repeat
				? self::fail( __( 'This email address has already had a spin.', 'fairwhirl' ), 409, 'repeat' )
				: self::fail( __( 'This device has already had a spin.', 'fairwhirl' ), 409, 'device' );
		}
		return array( $slice, $index, $lead, $lead_id );
	}

	/**
	 * Spin: checks, pick, coupon, lead, cart.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function spin( WP_REST_Request $req ) {
		nocache_headers();
		$s = Fairwhirl_Options::get();
		if ( ! self::live() ) {
			return self::fail( __( 'The wheel is not running right now.', 'fairwhirl' ), 403, 'off' );
		}
		if ( '' !== trim( (string) $req['website'] ) ) {
			return self::fail( __( 'Please try again.', 'fairwhirl' ) );
		}
		if ( ! Fairwhirl_Guard::token_ok( $req['token'] ) ) {
			return self::fail( __( 'Please reload the page and try again.', 'fairwhirl' ), 400, 'token' );
		}
		$email = sanitize_email( (string) $req['email'] );
		// A star is a wildcard in WooCommerce's coupon email check, and very long addresses do not fit the list.
		if ( ! $email || ! is_email( $email ) || false !== strpos( $email, '*' ) || strlen( $email ) > 100 ) {
			return self::fail( __( 'Please enter a valid email address.', 'fairwhirl' ), 400, 'email' );
		}
		if ( $s['limits']['disposable'] && Fairwhirl_Guard::is_disposable( $email ) ) {
			return self::fail( __( 'Please use your usual email address, not a temporary one.', 'fairwhirl' ), 400, 'disposable' );
		}
		// Counted after the address checks, so a typing mistake does not use up an attempt.
		if ( Fairwhirl_Guard::rate_limited( (int) $s['limits']['ip_hourly'] ) ) {
			return self::fail( __( 'Too many spins from your connection. Please try again later.', 'fairwhirl' ), 429, 'rate' );
		}
		$key    = Fairwhirl_Guard::email_key( $email );
		$device = preg_replace( '/[^a-zA-Z0-9]/', '', (string) $req['device'] );
		$dhash  = '' !== $device ? Fairwhirl_Guard::hash( substr( $device, 0, 64 ) ) : '';
		if ( $s['limits']['device'] && '' === $dhash ) {
			// The script always sends a browser id. Without one the check could be skipped.
			return self::fail( __( 'Please reload the page and try again.', 'fairwhirl' ), 400, 'device' );
		}
		$name    = mb_substr( sanitize_text_field( (string) $req['name'] ), 0, 100 );
		$consent = $s['form']['consent_field'] && rest_sanitize_boolean( $req['consent'] );
		// The checks, the pick and the saved lead happen one visitor at a time, so requests sent at the same
		// moment cannot each pass a check before the other is saved. The slow part (the coupon) comes after.
		$locked = Fairwhirl_DB::lock();
		if ( false === $locked ) {
			return self::fail( __( 'The wheel is busy. Please try again in a moment.', 'fairwhirl' ), 429, 'busy' );
		}
		$got = self::reserve( $s, $email, $key, $dhash, $name, $consent );
		if ( $locked ) {
			Fairwhirl_DB::unlock();
		}
		if ( $got instanceof WP_REST_Response ) {
			return $got;
		}
		list( $slice, $index, $lead, $lead_id ) = $got;
		Fairwhirl_DB::bump( 'spin', $slice['id'] );

		$out = array(
			'index' => $index,
			'label' => $slice['label'],
			'type'  => $slice['type'],
		);
		if ( 'none' === $slice['type'] ) {
			$out['message'] = $s['texts']['none_text'];
			return new WP_REST_Response( $out );
		}

		// A signed-in customer may type another address than the one on their account. WooCommerce checks the code
		// against the account and billing address, so the code must accept those too or it would never apply.
		$also = array();
		if ( is_user_logged_in() ) {
			$user   = wp_get_current_user();
			$also[] = (string) $user->user_email;
			$also[] = (string) get_user_meta( $user->ID, 'billing_email', true );
		}
		$coupon = Fairwhirl_Coupons::create( $slice, $email, $also );
		if ( is_wp_error( $coupon ) ) {
			Fairwhirl_DB::delete_leads( array( $lead_id ) );
			Fairwhirl_DB::release( $slice['id'] );
			return self::fail( __( 'Sorry, something went wrong. Please try again.', 'fairwhirl' ), 500, 'coupon' );
		}
		$lead['coupon_code'] = strtoupper( $coupon['code'] );
		$lead['coupon_id']   = $coupon['id'];
		$lead['expires']     = gmdate( 'Y-m-d H:i:s', $coupon['expires'] );
		Fairwhirl_DB::update_lead(
			$lead_id,
			array(
				'coupon_code' => $lead['coupon_code'],
				'coupon_id'   => $lead['coupon_id'],
				'expires'     => $lead['expires'],
			)
		);
		update_post_meta( $coupon['id'], '_fairwhirl_lead', $lead_id );
		Fairwhirl_DB::bump( 'issued', $slice['id'] );

		$applied    = false;
		$cart_empty = true;
		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
			// For guests only: the address goes into their cart session so checkout starts with it. An account is never changed.
			if ( ! is_user_logged_in() && WC()->customer && '' === (string) WC()->customer->get_billing_email() ) {
				WC()->customer->set_billing_email( $email );
				WC()->customer->save();
			}
			$applied    = Fairwhirl_Coupons::remember( $coupon['code'] );
			$cart_empty = WC()->cart ? WC()->cart->is_empty() : true;
			if ( $applied && WC()->cart ) {
				WC()->cart->calculate_totals();
			}
		}
		if ( $s['coupons']['send_email'] ) {
			Fairwhirl_Coupons::send_email( $email, $coupon['code'], $slice['label'], $coupon['expires'] );
		}
		do_action( 'fairwhirl_spin', $lead_id, $lead, $coupon );

		$out['code']    = $coupon['code'];
		$out['expires'] = $coupon['expires'];
		$out['applied'] = $applied;
		if ( $applied ) {
			$out['message'] = __( 'Added to your cart. It applies at checkout.', 'fairwhirl' );
		} elseif ( $cart_empty ) {
			$out['message'] = __( 'Saved for your cart. It is added when you add a product.', 'fairwhirl' );
		} else {
			$out['message'] = __( 'Saved for your cart. It is added once your cart meets the code rules.', 'fairwhirl' );
		}
		$rules = array();
		if ( $slice['min_spend'] > 0 ) {
			/* translators: %s: amount */
			$rules[] = sprintf( __( 'Minimum spend %s.', 'fairwhirl' ), html_entity_decode( wp_strip_all_tags( wc_price( $slice['min_spend'] ) ), ENT_QUOTES, 'UTF-8' ) );
		}
		if ( ! empty( $slice['exclude_sale'] ) ) {
			$rules[] = __( 'Not for sale items.', 'fairwhirl' );
		}
		$out['rules'] = implode( ' ', $rules );
		return new WP_REST_Response( $out );
	}
}
