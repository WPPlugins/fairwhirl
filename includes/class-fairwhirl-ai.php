<?php
/**
 * Optional "Create with AI": turns a description or a photo of notes into a wheel proposal.
 *
 * Uses the AI client built into WordPress 7.0+ and the AI provider the site owner connected
 * under Settings > Connectors. The plugin holds no API key and calls no service by itself.
 * A proposal is only shown to the shop manager; nothing is saved until they save the form.
 *
 * @package Fairwhirl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI wheel proposals and the phone photo hand-off.
 */
class Fairwhirl_AI {

	/**
	 * Largest photo accepted, in bytes (after the browser has shrunk it).
	 */
	const MAX_IMAGE = 1572864;

	/**
	 * How long a phone link works, in seconds.
	 */
	const PHONE_TTL = 600;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'phone_page' ), 1 );
	}

	/**
	 * Whether this WordPress has the AI client the tool uses (WordPress 7.0 or newer).
	 * No AI provider is asked anything here, and no connector setting is read. Whether a provider is
	 * connected and can answer is asked through the AI client only when a shop manager clicks
	 * "Create my wheel" (see available()).
	 *
	 * @return bool
	 */
	public static function has_client() {
		return function_exists( 'wp_ai_client_prompt' );
	}

	/**
	 * Whether WordPress has an AI provider that can answer. This contacts the provider, so it is
	 * only called when a shop manager has asked for a wheel.
	 *
	 * @return bool
	 */
	public static function available() {
		$ok = false;
		if ( function_exists( 'wp_ai_client_prompt' ) ) {
			$builder = wp_ai_client_prompt( 'Hello' );
			$ok      = is_object( $builder ) && true === $builder->is_supported_for_text_generation();
		}
		/**
		 * Filters whether the "Create with AI" tools are offered.
		 *
		 * @param bool $ok Whether an AI provider is ready.
		 */
		return (bool) apply_filters( 'fairwhirl_ai_available', $ok );
	}

	/**
	 * REST routes.
	 */
	public static function routes() {
		$manager = static function () {
			return current_user_can( 'manage_woocommerce' );
		};
		register_rest_route(
			Fairwhirl_REST::NS,
			'/ai',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_ai' ),
				'permission_callback' => $manager,
			)
		);
		register_rest_route(
			Fairwhirl_REST::NS,
			'/phone/start',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_phone_start' ),
				'permission_callback' => $manager,
			)
		);
		register_rest_route(
			Fairwhirl_REST::NS,
			'/phone/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_phone_status' ),
				'permission_callback' => $manager,
			)
		);
		// The phone is not logged in: the one-time token from the QR code is the permission.
		register_rest_route(
			Fairwhirl_REST::NS,
			'/phone/upload',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_phone_upload' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Transient name for a phone token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function key( $token ) {
		return 'fairwhirl_ph_' . md5( $token );
	}

	/**
	 * A valid token string or ''.
	 *
	 * @param mixed $token Raw token.
	 * @return string
	 */
	private static function token( $token ) {
		$token = is_string( $token ) ? strtolower( $token ) : '';
		return preg_match( '/^[a-f0-9]{40}$/', $token ) ? $token : '';
	}

	/**
	 * Check a data URI image and return it clean, or ''.
	 *
	 * @param mixed $image Raw data URI.
	 * @return string
	 */
	private static function image( $image ) {
		if ( ! is_string( $image ) || ! preg_match( '#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $image, $m ) ) {
			return '';
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding an uploaded image to check it.
		$bin = base64_decode( $m[2], true );
		if ( false === $bin || strlen( $bin ) > self::MAX_IMAGE ) {
			return '';
		}
		$info = function_exists( 'getimagesizefromstring' ) ? getimagesizefromstring( $bin ) : false;
		if ( ! $info || empty( $info['mime'] ) || 'image/' . $m[1] !== $info['mime'] ) {
			return '';
		}
		return $image;
	}

	/**
	 * Start a phone hand-off: a one-time link for the QR code.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_phone_start() {
		$token = bin2hex( random_bytes( 20 ) );
		set_transient(
			self::key( $token ),
			array(
				'user'  => get_current_user_id(),
				'image' => '',
			),
			self::PHONE_TTL
		);
		return rest_ensure_response(
			array(
				'token' => $token,
				'url'   => add_query_arg( 'fairwhirl_phone', $token, home_url( '/' ) ),
			)
		);
	}

	/**
	 * Whether the phone has sent its photo.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_phone_status( $request ) {
		$token = self::token( $request->get_param( 'token' ) );
		$data  = $token ? get_transient( self::key( $token ) ) : false;
		$mine  = is_array( $data ) && (int) $data['user'] === get_current_user_id();
		return rest_ensure_response(
			array(
				'expired' => ! $mine,
				'done'    => $mine && '' !== $data['image'],
			)
		);
	}

	/**
	 * The phone sends its photo.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_phone_upload( $request ) {
		$token = self::token( $request->get_param( 'token' ) );
		$data  = $token ? get_transient( self::key( $token ) ) : false;
		if ( ! is_array( $data ) || '' !== $data['image'] ) {
			return new WP_Error( 'fairwhirl_phone_expired', __( 'This link has expired. Create a new one on your computer.', 'fairwhirl' ), array( 'status' => 403 ) );
		}
		$image = self::image( $request->get_param( 'image' ) );
		if ( '' === $image ) {
			return new WP_Error( 'fairwhirl_phone_image', __( 'That file could not be read as a photo. Please try again.', 'fairwhirl' ), array( 'status' => 400 ) );
		}
		$data['image'] = $image;
		set_transient( self::key( $token ), $data, self::PHONE_TTL );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * The small page the phone opens from the QR code.
	 */
	public static function phone_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The one-time token is the check.
		if ( ! isset( $_GET['fairwhirl_phone'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = self::token( sanitize_text_field( wp_unslash( $_GET['fairwhirl_phone'] ) ) );
		$data  = $token ? get_transient( self::key( $token ) ) : false;
		$ok    = is_array( $data ) && '' === $data['image'];
		wp_register_style( 'fairwhirl-phone', FAIRWHIRL_URL . 'assets/phone.css', array(), FAIRWHIRL_VERSION );
		wp_register_script( 'fairwhirl-phone', FAIRWHIRL_URL . 'assets/phone.js', array(), FAIRWHIRL_VERSION, true );
		wp_add_inline_script(
			'fairwhirl-phone',
			'window.fairwhirlPhone = ' . wp_json_encode(
				array(
					'rest'  => esc_url_raw( rest_url( Fairwhirl_REST::NS . '/phone/upload' ) ),
					'token' => $ok ? $token : '',
					'text'  => array(
						'sending' => __( 'Sending the photo…', 'fairwhirl' ),
						'done'    => __( 'Done. Go back to your computer: the photo is there.', 'fairwhirl' ),
						'error'   => __( 'That did not work. Please try again.', 'fairwhirl' ),
					),
				)
			) . ';',
			'before'
		);
		nocache_headers();
		status_header( $ok ? 200 : 410 );
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr( get_option( 'blog_charset' ) ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core function returns escaped attributes.
		echo '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">';
		echo '<title>' . esc_html__( 'Photo for your wheel', 'fairwhirl' ) . '</title>';
		wp_print_styles( array( 'fairwhirl-phone' ) );
		echo '</head><body><main class="fwhl-phone">';
		echo '<h1>' . esc_html__( 'Photo for your wheel', 'fairwhirl' ) . '</h1>';
		if ( $ok ) {
			echo '<p>' . esc_html__( 'Take a clear photo of your notes or your sketch: the rewards you want, and how often each should come up.', 'fairwhirl' ) . '</p>';
			echo '<label class="fwhl-phone-btn"><input type="file" accept="image/*" capture="environment" class="fwhl-phone-file">' . esc_html__( 'Take the photo', 'fairwhirl' ) . '</label>';
			echo '<p class="fwhl-phone-status" role="status" aria-live="polite"></p>';
			echo '<p class="fwhl-phone-small">' . esc_html__( 'The photo goes to your own site and is deleted after it is used. This link works once, for 10 minutes.', 'fairwhirl' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'This link has expired. Create a new one on your computer.', 'fairwhirl' ) . '</p>';
		}
		echo '</main>';
		if ( $ok ) {
			wp_print_scripts( array( 'fairwhirl-phone' ) );
		}
		echo '</body></html>';
		exit;
	}

	/**
	 * Create a proposal from a description and/or a photo.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_ai( $request ) {
		$prompt = sanitize_textarea_field( (string) $request->get_param( 'prompt' ) );
		$prompt = mb_substr( $prompt, 0, 1500 );
		$image  = self::image( $request->get_param( 'image' ) );
		$token  = self::token( $request->get_param( 'phone' ) );
		if ( '' === $image && $token ) {
			$data = get_transient( self::key( $token ) );
			if ( is_array( $data ) && (int) $data['user'] === get_current_user_id() ) {
				$image = (string) $data['image'];
			}
			delete_transient( self::key( $token ) );
		}
		if ( '' === $prompt && '' === $image ) {
			return new WP_Error( 'fairwhirl_ai_empty', __( 'Describe your offer or add a photo first.', 'fairwhirl' ), array( 'status' => 400 ) );
		}
		$raw = self::ask( $prompt, $image );
		if ( is_wp_error( $raw ) ) {
			$why = $raw->get_error_message();
			if ( 0 !== strpos( (string) $raw->get_error_code(), 'fairwhirl_' ) ) {
				/* translators: %s: the error message that came from WordPress or the AI provider */
				$why = sprintf( __( 'The AI provider did not give an answer. Please try again in a moment. Details: %s', 'fairwhirl' ), $why );
			}
			return new WP_Error( 'fairwhirl_ai_failed', $why, array( 'status' => 502 ) );
		}
		$proposal = self::proposal( $raw );
		if ( ! $proposal ) {
			return new WP_Error( 'fairwhirl_ai_unclear', __( 'The AI could not turn that into a wheel. Try describing the rewards more plainly.', 'fairwhirl' ), array( 'status' => 422 ) );
		}
		return rest_ensure_response( array( 'proposal' => $proposal ) );
	}

	/**
	 * Ask the AI provider connected in WordPress. Returns the decoded answer.
	 *
	 * @param string $prompt What the shop manager wrote.
	 * @param string $image  Data URI of a photo, or ''.
	 * @return array|WP_Error
	 */
	private static function ask( $prompt, $image ) {
		/**
		 * Short-circuits the AI request (tests, or your own generator). Return an array to skip the request.
		 *
		 * @param array|null $result Result, or null to ask the AI provider.
		 * @param string     $prompt The description.
		 * @param bool       $has_image Whether a photo came with it.
		 */
		$pre = apply_filters( 'fairwhirl_ai_pre_result', null, $prompt, '' !== $image );
		if ( is_array( $pre ) ) {
			return $pre;
		}
		if ( ! self::available() ) {
			return new WP_Error( 'fairwhirl_ai_off', __( 'No AI provider is connected. Connect one under Settings > Connectors.', 'fairwhirl' ) );
		}
		list( $system, $ask, $schema ) = self::brief( $prompt );
		$make = static function ( $words ) use ( $image, $system ) {
			$builder = wp_ai_client_prompt( $words );
			if ( '' !== $image ) {
				$builder = $builder->with_file( $image );
			}
			return $builder->using_system_instruction( $system )->using_temperature( 0.4 );
		};
		// WordPress gives an AI request 30 seconds. A wheel from a photo can need longer, so this one gets 45 seconds.
		$minute = static function () {
			return 45.0;
		};
		add_filter( 'wp_ai_client_default_request_timeout', $minute );
		$start = microtime( true );
		$text  = $make( $ask )->as_json_response( $schema )->generate_text();
		if ( is_wp_error( $text ) && microtime( true ) - $start < 5 ) {
			// Refused at once: not every provider accepts an answer format. Ask once more, with the
			// format in plain words. A slow failure (no connection, no answer in time) is not repeated.
			$shape = 'Answer with one JSON object and nothing else, in exactly this shape: {"heading":"","text":"","button":"","theme":"","slices":[{"label":"","type":"percent","amount":10,"chance":50}]}';
			$text  = $make( $ask . "\n" . $shape )->generate_text();
		}
		remove_filter( 'wp_ai_client_default_request_timeout', $minute );
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		// Some models wrap JSON in a code fence: keep what is between the first { and the last }.
		$a    = strpos( (string) $text, '{' );
		$b    = strrpos( (string) $text, '}' );
		$json = ( false !== $a && false !== $b && $b > $a ) ? json_decode( substr( (string) $text, $a, $b - $a + 1 ), true ) : null;
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'fairwhirl_ai_json', __( 'The AI answer could not be read. Please try again.', 'fairwhirl' ) );
		}
		return $json;
	}

	/**
	 * What the AI is asked: the instructions, the request and the answer format.
	 *
	 * @param string $prompt What the shop manager wrote.
	 * @return array{0:string,1:string,2:array}
	 */
	public static function brief( $prompt ) {
		$themes = array();
		foreach ( Fairwhirl_Options::presets() as $key => $p ) {
			// Plain English on purpose: this goes to the AI, not to the screen.
			$themes[] = $key;
		}
		$themes = implode( ', ', $themes ) . ' (halo: clean and bright, fits most shops; aurora: dark and glowing, tech and beauty; maison: quiet luxury, perfume, jewellery, fashion; clay: soft and playful, kids, gifts, food; neon: gaming, streetwear, nightlife; pop: loud and fun, sales and young brands)';
		$system = 'You set up a discount wheel for an online shop. Answer with JSON only.' . "\n"
			. 'Rules:' . "\n"
			. '- 4 to 8 slices unless the shop asks for another number (never fewer than 2 or more than 12).' . "\n"
			. '- Each slice has: label (at most 16 characters, like "10% OFF" or "FREE SHIPPING"), type (percent, fixed, ship or none), amount (1 to 100 for percent; a money amount in ' . get_woocommerce_currency() . ' for fixed; 0 for ship and none), chance (a number; all chances add up to 100).' . "\n"
			. '- Smaller rewards get higher chances unless the shop says otherwise.' . "\n"
			. '- Only discounts and free shipping exist. Do not invent gifts or other prizes. Use "none" only if the shop asks for a slice without a discount.' . "\n"
			. '- If a photo or the notes list rewards or chances, use exactly those. Read handwriting carefully.' . "\n"
			. '- Plain wording. Do not use the words win, winner, jackpot, prize or lucky.' . "\n"
			. '- heading: at most 40 characters. text: one more sentence, at most 90 characters, that does not repeat the heading. button: at most 22 characters.' . "\n"
			. '- theme: the one of these that fits the shop best: ' . $themes . '.' . "\n"
			. '- Write the slice labels, heading, text and button all in the language of the notes; if unclear, use ' . get_bloginfo( 'language' ) . '.';
		$ask    = 'Shop name: ' . wp_strip_all_tags( get_bloginfo( 'name' ) ) . "\n" . 'Currency: ' . get_woocommerce_currency() . "\n"
			. ( '' !== $prompt ? 'What the shop wants: ' . $prompt : 'The shop sent a photo of its notes or sketch. Build the wheel from it.' );
		$schema = array(
			'type'       => 'object',
			'properties' => array(
				'heading' => array( 'type' => 'string' ),
				'text'    => array( 'type' => 'string' ),
				'button'  => array( 'type' => 'string' ),
				'theme'   => array( 'type' => 'string' ),
				'slices'  => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'label'  => array( 'type' => 'string' ),
							'type'   => array(
								'type' => 'string',
								'enum' => array( 'percent', 'fixed', 'ship', 'none' ),
							),
							'amount' => array( 'type' => 'number' ),
							'chance' => array( 'type' => 'number' ),
						),
						'required'   => array( 'label', 'type', 'amount', 'chance' ),
					),
				),
			),
			'required'   => array( 'heading', 'text', 'button', 'theme', 'slices' ),
		);
		return array( $system, $ask, $schema );
	}

	/**
	 * Turn an AI answer into a safe proposal, or null.
	 *
	 * @param array $raw Decoded answer.
	 * @return array|null
	 */
	public static function proposal( array $raw ) {
		$slices = array();
		$total  = 0;
		foreach ( isset( $raw['slices'] ) && is_array( $raw['slices'] ) ? $raw['slices'] : array() as $r ) {
			if ( ! is_array( $r ) || count( $slices ) >= Fairwhirl_Options::MAX_SLICES ) {
				continue;
			}
			$label = mb_substr( sanitize_text_field( isset( $r['label'] ) ? (string) $r['label'] : '' ), 0, 30 );
			$type  = isset( $r['type'] ) && in_array( $r['type'], array( 'percent', 'fixed', 'ship', 'none' ), true ) ? $r['type'] : 'percent';
			$amt   = isset( $r['amount'] ) && is_numeric( $r['amount'] ) ? max( 0, (float) $r['amount'] ) : 0;
			$ch    = isset( $r['chance'] ) && is_numeric( $r['chance'] ) ? max( 0, (float) $r['chance'] ) : 0;
			if ( '' === $label || $ch <= 0 ) {
				continue;
			}
			if ( 'percent' === $type ) {
				$amt = min( 100, $amt );
			}
			if ( in_array( $type, array( 'ship', 'none' ), true ) ) {
				$amt = 0;
			} elseif ( $amt <= 0 ) {
				continue;
			}
			$total   += $ch;
			$slices[] = array(
				'label'  => $label,
				'type'   => $type,
				'amount' => round( $amt, 2 ),
				'chance' => $ch,
			);
		}
		if ( count( $slices ) < 2 || $total <= 0 ) {
			return null;
		}
		$left = 100;
		foreach ( $slices as $i => $s ) {
			$c                      = $i === count( $slices ) - 1 ? $left : round( $s['chance'] * 100 / $total, 1 );
			$slices[ $i ]['chance'] = max( 0.1, round( $c, 1 ) );
			$left                  -= $slices[ $i ]['chance'];
		}
		$sets  = Fairwhirl_Options::presets();
		$theme = isset( $raw['theme'] ) ? sanitize_key( $raw['theme'] ) : '';
		$get   = static function ( $key, $max ) use ( $raw ) {
			return mb_substr( sanitize_text_field( isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? $raw[ $key ] : '' ), 0, $max );
		};
		return array(
			'heading' => $get( 'heading', 60 ),
			'text'    => $get( 'text', 140 ),
			'button'  => $get( 'button', 30 ),
			'theme'   => isset( $sets[ $theme ] ) ? $theme : '',
			'slices'  => $slices,
		);
	}
}
