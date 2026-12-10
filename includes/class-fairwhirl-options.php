<?php
/**
 * Settings: defaults, reading and sanitizing.
 *
 * @package Fairwhirl
 */

defined( 'ABSPATH' ) || exit;

/**
 * All settings live in one option, fairwhirl_settings.
 */
class Fairwhirl_Options {

	const OPTION = 'fairwhirl_settings';

	const MAX_SLICES = 12;

	/**
	 * Cached merged settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Popup templates: the card style with its colours, its matching wheel style, wheel side and corner radius.
	 * The colour called "ink" is the accent: highlights, the pointer and the reminder bar.
	 *
	 * @return array
	 */
	public static function presets() {
		$rows = array(
			'halo'   => array( __( 'Halo', 'fairwhirl' ), __( 'Clean and bright, built from one brand colour.', 'fairwhirl' ), '#202020', '#ffffff', '#6647f0', '#ffffff', '#202020', '#f3f1fe', 'left', 38 ),
			'aurora' => array( __( 'Aurora', 'fairwhirl' ), __( 'Dark glass with a soft glow.', 'fairwhirl' ), '#7c3aed', '#ffffff', '#a78bfa', '#161233', '#ffffff', '#161233', 'left', 34 ),
			'maison' => array( __( 'Maison', 'fairwhirl' ), __( 'Editorial and quiet, for premium shops.', 'fairwhirl' ), '#171512', '#f4eee3', '#b8935a', '#f4eee3', '#171512', '#171512', 'left', 6 ),
			'clay'   => array( __( 'Clay', 'fairwhirl' ), __( 'Soft, rounded and friendly.', 'fairwhirl' ), '#ff8f6b', '#3a2a26', '#d6431f', '#ffffff', '#3a2a26', '#ffe5d6', 'left', 44 ),
			'neon'   => array( __( 'Neon', 'fairwhirl' ), __( 'Dark with glowing outlines.', 'fairwhirl' ), '#c6ff4d', '#090a12', '#2ee6ff', '#090a12', '#e9edff', '#090a12', 'right', 26 ),
			'pop'    => array( __( 'Pop', 'fairwhirl' ), __( 'Bold, flat and sticker-like.', 'fairwhirl' ), '#111111', '#ffffff', '#ff5a5f', '#ffde59', '#111111', '#ffde59', 'left', 26 ),
		);
		$out  = array();
		foreach ( $rows as $key => $r ) {
			$out[ $key ] = array(
				'label'  => $r[0],
				'desc'   => $r[1],
				'button' => $r[2],
				'btext'  => $r[3],
				'ink'    => $r[4],
				'bg'     => $r[5],
				'text'   => $r[6],
				'panel'  => $r[7],
				'side'   => $r[8],
				'radius' => $r[9],
				'wheel'  => $key,
				'slices' => self::wheel_colors( $key, 12, $r[4] ),
			);
		}
		return $out;
	}

	/**
	 * Wheel styles: the finish of the wheel and its slice colours. Any wheel fits any popup template.
	 *
	 * @return array
	 */
	public static function wheels() {
		return array(
			'halo'   => array(
				'label'  => __( 'Halo', 'fairwhirl' ),
				'desc'   => __( 'Shades of your accent colour.', 'fairwhirl' ),
				'slices' => array(),
			),
			'aurora' => array(
				'label'  => __( 'Aurora', 'fairwhirl' ),
				'desc'   => __( 'Glowing colour spectrum.', 'fairwhirl' ),
				'slices' => array( '#7c3aed', '#4f46e5', '#2563eb', '#0284c7', '#0891b2', '#db2777', '#c026d3', '#9333ea' ),
			),
			'maison' => array(
				'label'  => __( 'Maison', 'fairwhirl' ),
				'desc'   => __( 'Cream, black and gold dial.', 'fairwhirl' ),
				'slices' => array( '#efe6d5', '#1f1c18' ),
				'alt'    => '#b8935a',
			),
			'clay'   => array(
				'label'  => __( 'Clay', 'fairwhirl' ),
				'desc'   => __( 'Soft pastel, thick white rim.', 'fairwhirl' ),
				'slices' => array( '#ff9f80', '#ffd76a', '#7fe3b8', '#7cc8ff', '#b9a4ff', '#ff9ec7', '#ffbe7a', '#6fe0d6' ),
			),
			'neon'   => array(
				'label'  => __( 'Neon', 'fairwhirl' ),
				'desc'   => __( 'Glowing tubes on a dark dial.', 'fairwhirl' ),
				'slices' => array( '#2ee6ff', '#ff4fd8', '#c6ff4d', '#ffb84d' ),
			),
			'pop'    => array(
				'label'  => __( 'Pop', 'fairwhirl' ),
				'desc'   => __( 'Flat colours, black outlines.', 'fairwhirl' ),
				'slices' => array( '#ff5a5f', '#ffffff', '#3a86ff', '#06d6a0', '#ff9f1c', '#111111', '#b388ff', '#ff70a6' ),
			),
		);
	}

	/**
	 * Slice colours of a wheel style. The Halo wheel is made of shades of the accent colour.
	 *
	 * @param string $wheel  Wheel style key.
	 * @param int    $count  How many slices.
	 * @param string $accent Accent colour, for the Halo wheel.
	 * @return array
	 */
	public static function wheel_colors( $wheel, $count, $accent = '#6647f0' ) {
		$sets = self::wheels();
		$set  = isset( $sets[ $wheel ] ) ? $sets[ $wheel ] : $sets['halo'];
		$pal  = $set['slices'];
		if ( ! $pal ) {
			$accent = self::color( $accent, '#6647f0' );
			$pal    = array( $accent, self::mix( $accent, '#ffffff', 0.91 ), self::mix( $accent, '#000000', 0.2 ), self::mix( $accent, '#ffffff', 0.8 ) );
		}
		$len = count( $pal );
		$out = array();
		for ( $i = 0; $i < $count; $i++ ) {
			// The last slice sits next to the first one: never the same colour twice in a row.
			$clash = $i > 0 && $i === $count - 1 && 0 === $i % $len;
			$out[] = $clash ? ( isset( $set['alt'] ) ? $set['alt'] : $pal[2] ) : $pal[ $i % $len ];
		}
		return $out;
	}

	/**
	 * Mix two hex colours.
	 *
	 * @param string $a      First colour.
	 * @param string $b      Second colour.
	 * @param float  $weight Share of the second colour, 0 to 1.
	 * @return string
	 */
	public static function mix( $a, $b, $weight ) {
		$out = '#';
		for ( $i = 0; $i < 3; $i++ ) {
			$x    = hexdec( substr( $a, 1 + 2 * $i, 2 ) );
			$y    = hexdec( substr( $b, 1 + 2 * $i, 2 ) );
			$out .= str_pad( dechex( (int) round( $x + ( $y - $x ) * $weight ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	/**
	 * Ready-made offers for the quick setup: label, type, amount, chance, stock.
	 *
	 * @return array
	 */
	public static function templates() {
		/* translators: %s: a number, the discount percent. */
		$off  = __( '%s%% OFF', 'fairwhirl' );
		$ship = __( 'FREE SHIPPING', 'fairwhirl' );
		$p    = static function ( $n, $chance, $stock = 0 ) use ( $off ) {
			return array( sprintf( $off, $n ), 'percent', $n, $chance, $stock );
		};
		return array(
			'welcome' => array(
				'label' => __( 'Welcome discounts', 'fairwhirl' ),
				'desc'  => __( '5% to 25% off and free shipping. A safe start for most shops.', 'fairwhirl' ),
				'mode'  => 'chance',
				'rows'  => array( $p( 5, 20 ), $p( 10, 30 ), $p( 15, 20 ), array( $ship, 'ship', 0, 15, 0 ), $p( 20, 10 ), $p( 25, 5 ) ),
			),
			'ship'    => array(
				'label' => __( 'Free shipping first', 'fairwhirl' ),
				'desc'  => __( 'Mostly free shipping, with a few small discounts.', 'fairwhirl' ),
				'mode'  => 'chance',
				'rows'  => array( array( $ship, 'ship', 0, 25, 0 ), $p( 5, 20 ), array( $ship, 'ship', 0, 25, 0 ), $p( 10, 20 ), $p( 15, 10 ) ),
			),
			'big'     => array(
				'label' => __( 'Big sale, limited stock', 'fairwhirl' ),
				'desc'  => __( '10% to 40% off. The biggest rewards are limited to a few codes.', 'fairwhirl' ),
				'mode'  => 'chance',
				'rows'  => array( $p( 10, 34 ), $p( 15, 28 ), $p( 20, 20 ), array( $ship, 'ship', 0, 10, 0 ), $p( 30, 6, 20 ), $p( 40, 2, 5 ) ),
			),
			'same'    => array(
				'label' => __( 'Same reward for everyone', 'fairwhirl' ),
				'desc'  => __( 'Everybody gets 10% off. The wheel only reveals it, so no chance is involved.', 'fairwhirl' ),
				'mode'  => 'same',
				'rows'  => array( $p( 10, 50 ), $p( 15, 50 ) ),
			),
		);
	}

	/**
	 * Slices built from a ready-made offer, coloured for a wheel style.
	 *
	 * @param string $template Offer key.
	 * @param string $wheel    Wheel style key.
	 * @param int    $hours    How long a code lasts.
	 * @param string $accent   Accent colour, for the Halo wheel.
	 * @param bool   $fresh    Give the slices new ids. Used when an offer is applied, so its stock and stats start at zero
	 *                         instead of taking over the counts of the wheel before it.
	 * @return array
	 */
	public static function template_slices( $template, $wheel, $hours = 24, $accent = '#6647f0', $fresh = false ) {
		$all  = self::templates();
		$rows = isset( $all[ $template ] ) ? $all[ $template ]['rows'] : $all['welcome']['rows'];
		$rows = array_values(
			array_filter(
				$rows,
				static function ( $r ) {
					return $r[3] > 0;
				}
			)
		);
		$colors = self::wheel_colors( $wheel, count( $rows ), $accent );
		$out    = array();
		foreach ( $rows as $i => $r ) {
			$out[] = array(
				'id'           => $fresh ? self::new_id() : 's' . ( $i + 1 ),
				'label'        => $r[0],
				'color'        => $colors[ $i ],
				'type'         => $r[1],
				'amount'       => $r[2],
				'chance'       => $r[3],
				'stock'        => $r[4],
				'expiry_hours' => $hours,
				'min_spend'    => 0,
				'exclude_sale' => false,
			);
		}
		return $out;
	}

	/**
	 * A new slice id.
	 *
	 * @return string
	 */
	public static function new_id() {
		return 's' . strtolower( wp_generate_password( 6, false ) );
	}

	/**
	 * Default slices, all real offers.
	 *
	 * @return array
	 */
	public static function default_slices() {
		return self::template_slices( 'welcome', 'halo' );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled' => false,
			'mode'    => 'chance',
			'same_id' => 's2',
			'slices'  => self::default_slices(),
			'texts'   => array(
				/* translators: The stars mark the words to highlight. Keep them around the matching words. */
				'heading'     => __( 'Spin for a *discount code*', 'fairwhirl' ),
				'badge'       => __( 'Welcome offer', 'fairwhirl' ),
				'text'        => __( 'Every slice is a real offer. One spin per email.', 'fairwhirl' ),
				'same_text'   => __( 'Spin to reveal your discount code. One code per email.', 'fairwhirl' ),
				'button'      => __( 'Spin the wheel', 'fairwhirl' ),
				'email'       => __( 'Your email', 'fairwhirl' ),
				'name'        => __( 'Your first name', 'fairwhirl' ),
				'consent'     => __( 'Send me offers and news by email (optional)', 'fairwhirl' ),
				'teaser'      => __( 'Spin for a discount', 'fairwhirl' ),
				'no_thanks'   => __( 'No thanks', 'fairwhirl' ),
				'continue'    => __( 'Continue shopping', 'fairwhirl' ),
				'none_text'   => __( 'No discount this time. Thanks for playing.', 'fairwhirl' ),
				'rules_extra' => '',
			),
			'form'    => array(
				'name_field'    => false,
				'consent_field' => true,
				'odds_link'     => true,
				'badge_field'   => true,
			),
			'design'  => array(
				'preset'      => 'halo',
				'wheel'       => 'halo',
				'button'      => '#202020',
				'button_text' => '#ffffff',
				'ink'         => '#6647f0',
				'bg'          => '#ffffff',
				'text'        => '#202020',
				'panel'       => '#f3f1fe',
				'slice_text'  => '#ffffff',
				'slice_auto'  => true,
				'logo_id'     => 0,
				'font'        => 'template',
				'side'        => 'left',
				'radius'      => 38,
				'overlay'     => 50,
				'blur'        => true,
				'lights'      => true,
				'confetti'    => true,
				'spin_secs'   => 5,
			),
			'display' => array(
				'delay'          => 8,
				'scroll'         => 60,
				'exit'           => true,
				'mobile'         => 'tab',
				'teaser_desktop' => true,
				'teaser_side'    => 'left',
				'devices'        => 'all',
				'show_on'        => 'all',
				'pages'          => array(),
				'hide_cart'      => false,
				'hide_checkout'  => true,
				'hide_account'   => true,
				'hide_logged_in' => false,
				'hide_customers' => false,
				'min_cart'       => 0,
				'close_days'     => 1,
				'bar'            => true,
				'bar_side'       => 'bottom',
			),
			'coupons' => array(
				'prefix'       => 'FW',
				'lock_email'   => true,
				'send_email'   => false,
				'cleanup_days' => 30,
			),
			'limits'  => array(
				'repeat_days'   => 0,
				'device'        => true,
				'ip_hourly'     => 5,
				'disposable'    => true,
				'store_ip'      => false,
				'retention'     => 0,
				'delete_data'   => false,
			),
		);
	}

	/**
	 * Merged settings.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$saved    = get_option( self::OPTION, array() );
		$saved    = is_array( $saved ) ? $saved : array();
		$defaults = self::defaults();
		$out      = $defaults;
		foreach ( $defaults as $key => $value ) {
			if ( ! array_key_exists( $key, $saved ) ) {
				continue;
			}
			if ( is_array( $value ) && 'slices' !== $key && is_array( $saved[ $key ] ) ) {
				$out[ $key ] = array_merge( $value, $saved[ $key ] );
			} else {
				$out[ $key ] = $saved[ $key ];
			}
		}
		if ( empty( $out['slices'] ) || ! is_array( $out['slices'] ) ) {
			$out['slices'] = $defaults['slices'];
		}
		// Slices saved by an older version may miss a field.
		$shape = array(
			'id'           => '',
			'label'        => '',
			'color'        => '#6647f0',
			'type'         => 'percent',
			'amount'       => 0,
			'chance'       => 0,
			'stock'        => 0,
			'expiry_hours' => 24,
			'min_spend'    => 0,
			'exclude_sale' => false,
		);
		foreach ( $out['slices'] as $i => $slice ) {
			$out['slices'][ $i ] = array_merge( $shape, is_array( $slice ) ? $slice : array() );
			if ( '' === $out['slices'][ $i ]['id'] ) {
				$out['slices'][ $i ]['id'] = 's' . ( $i + 1 );
			}
		}
		$out['slices'] = array_values( $out['slices'] );
		// A text saved empty means "the default", read in the site's language at the time it is shown.
		foreach ( $defaults['texts'] as $key => $text ) {
			if ( ! isset( $out['texts'][ $key ] ) || ! is_string( $out['texts'][ $key ] ) || ( '' === $out['texts'][ $key ] && 'rules_extra' !== $key ) ) {
				$out['texts'][ $key ] = $text;
			}
		}
		$sets   = self::presets();
		$wheels = self::wheels();
		if ( ! isset( $sets[ $out['design']['preset'] ] ) ) {
			$out['design']['preset'] = $defaults['design']['preset'];
		}
		$design = isset( $saved['design'] ) && is_array( $saved['design'] ) ? $saved['design'] : array();
		$preset = $sets[ $out['design']['preset'] ];
		// Settings from before the wheel styles existed: take what is missing from the saved template, not from Halo.
		foreach ( array( 'wheel', 'side', 'panel', 'radius' ) as $key ) {
			if ( $design && ! isset( $design[ $key ] ) ) {
				$out['design'][ $key ] = $preset[ $key ];
			}
		}
		if ( ! isset( $wheels[ $out['design']['wheel'] ] ) ) {
			$out['design']['wheel'] = $preset['wheel'];
		}
		self::$cache = $out;
		return $out;
	}

	/**
	 * Save settings (already sanitized).
	 *
	 * @param array $settings Settings.
	 */
	public static function save( array $settings ) {
		$before = array();
		foreach ( self::get()['slices'] as $slice ) {
			$before[ $slice['id'] ] = (int) $slice['stock'];
		}
		foreach ( isset( $settings['slices'] ) && is_array( $settings['slices'] ) ? $settings['slices'] : array() as $slice ) {
			// A new stock number means "this many from now": the count of codes given starts again.
			if ( isset( $before[ $slice['id'] ] ) && $before[ $slice['id'] ] !== (int) $slice['stock'] ) {
				Fairwhirl_DB::restock( $slice['id'] );
			}
		}
		update_option( self::OPTION, $settings, true );
		self::$cache = null;
	}

	/**
	 * Clear the cache (tests and after saves).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * A slice by id.
	 *
	 * @param string $id Slice id.
	 * @return array|null
	 */
	public static function slice( $id ) {
		foreach ( self::get()['slices'] as $slice ) {
			if ( $slice['id'] === $id ) {
				return $slice;
			}
		}
		return null;
	}

	/**
	 * The slices the wheel shows. In "same reward" mode the one reward is repeated.
	 *
	 * @return array
	 */
	public static function wheel_slices() {
		$s = self::get();
		if ( 'same' !== $s['mode'] ) {
			// A slice with no chance is never shown: every slice on the wheel can really land.
			return array_values(
				array_filter(
					$s['slices'],
					static function ( $slice ) {
						return $slice['chance'] > 0;
					}
				)
			);
		}
		$one = self::slice( $s['same_id'] );
		if ( ! $one ) {
			$one = $s['slices'][0];
		}
		$alt = self::wheel_colors( $s['design']['wheel'], 2, $s['design']['ink'] );
		$alt = strtolower( $alt[1] ) === strtolower( $one['color'] ) ? $alt[0] : $alt[1];
		$out = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$copy          = $one;
			$copy['color'] = 0 === $i % 2 ? $one['color'] : $alt;
			$out[]         = $copy;
		}
		return $out;
	}

	/**
	 * Sanitize a hex colour with a fallback.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	private static function color( $value, $fallback ) {
		$c = sanitize_hex_color( is_string( $value ) ? $value : '' );
		if ( $c && 4 === strlen( $c ) ) {
			// Short form (#abc): the colour maths and the colour inputs need all six digits.
			$c = '#' . $c[1] . $c[1] . $c[2] . $c[2] . $c[3] . $c[3];
		}
		return $c ? strtolower( $c ) : $fallback;
	}

	/**
	 * Number within a range.
	 *
	 * @param mixed $value Raw.
	 * @param float $min   Min.
	 * @param float $max   Max.
	 * @param float $def   Default when empty.
	 * @return float
	 */
	private static function num( $value, $min, $max, $def = 0 ) {
		if ( ! is_numeric( $value ) ) {
			return $def;
		}
		return (float) max( $min, min( $max, (float) $value ) );
	}

	/**
	 * Sanitize the posted settings (already unslashed) into a full settings array.
	 * Returns the settings and a list of notices for the admin.
	 *
	 * @param array $in Raw input.
	 * @return array{0:array,1:array}
	 */
	public static function sanitize( array $in ) {
		$d       = self::defaults();
		$cur     = self::get();
		$notices = array();
		$out     = $cur;

		$out['enabled'] = ! empty( $in['enabled'] );
		$out['mode']    = ( isset( $in['mode'] ) && 'same' === $in['mode'] ) ? 'same' : 'chance';

		// Slices.
		$slices  = array();
		$used    = array();
		$ids     = array();
		$raw     = isset( $in['slices'] ) && is_array( $in['slices'] ) ? array_values( $in['slices'] ) : array();
		$presets = self::presets();
		$wheels  = self::wheels();
		$spare   = self::wheel_colors( 'halo', 12 );
		foreach ( $raw as $i => $r ) {
			if ( ! is_array( $r ) || count( $slices ) >= self::MAX_SLICES ) {
				continue;
			}
			$label = isset( $r['label'] ) ? sanitize_text_field( $r['label'] ) : '';
			$label = mb_substr( $label, 0, 30 );
			if ( '' === $label ) {
				continue;
			}
			$id = isset( $r['id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $r['id'] ) ) : '';
			$id = substr( $id, 0, 12 );
			if ( '' === $id || isset( $used[ $id ] ) ) {
				$id = self::new_id();
			}
			$used[ $id ] = true;
			$ids[ $i ]   = $id;
			$type        = isset( $r['type'] ) && in_array( $r['type'], array( 'percent', 'fixed', 'ship', 'none' ), true ) ? $r['type'] : 'percent';
			$amount      = self::num( isset( $r['amount'] ) ? $r['amount'] : 0, 0, 'percent' === $type ? 100 : 1000000 );
			$slices[]    = array(
				'id'           => $id,
				'label'        => $label,
				'color'        => self::color( isset( $r['color'] ) ? $r['color'] : '', $spare[ $i % 12 ] ),
				'type'         => $type,
				'amount'       => round( $amount, 2 ),
				'chance'       => round( self::num( isset( $r['chance'] ) ? $r['chance'] : 0, 0, 100 ), 2 ),
				'stock'        => (int) self::num( isset( $r['stock'] ) ? $r['stock'] : 0, 0, 1000000 ),
				'expiry_hours' => (int) self::num( isset( $r['expiry_hours'] ) ? $r['expiry_hours'] : 24, 1, 8760, 24 ),
				'min_spend'    => round( self::num( isset( $r['min_spend'] ) ? $r['min_spend'] : 0, 0, 1000000 ), 2 ),
				'exclude_sale' => ! empty( $r['exclude_sale'] ),
			);
			if ( in_array( $type, array( 'percent', 'fixed' ), true ) && $amount <= 0 ) {
				/* translators: %s: slice label */
				$notices[] = array( 'warning', sprintf( __( 'Slice "%s" gives no discount (amount 0). Set an amount or choose "No discount" so the wheel stays honest.', 'fairwhirl' ), $label ) );
			}
		}
		if ( count( $slices ) < 2 ) {
			$notices[] = array( 'error', __( 'The wheel needs at least 2 slices. The previous slices were kept.', 'fairwhirl' ) );
			$slices    = $cur['slices'];
		}
		$total = 0;
		foreach ( $slices as $s ) {
			$total += $s['chance'];
		}
		if ( 'chance' === $out['mode'] ) {
			if ( $total <= 0 ) {
				$notices[] = array( 'error', __( 'All chances were 0, so every slice now has the same chance.', 'fairwhirl' ) );
				$each      = round( 100 / count( $slices ), 2 );
				foreach ( $slices as $k => $s ) {
					$slices[ $k ]['chance'] = $each;
				}
			} elseif ( abs( $total - 100 ) > 0.01 ) {
				$sum = 0;
				foreach ( $slices as $k => $s ) {
					$slices[ $k ]['chance'] = round( $s['chance'] * 100 / $total, 2 );
					$sum                   += $slices[ $k ]['chance'];
				}
				// Put any rounding difference on the biggest slice.
				$big = 0;
				foreach ( $slices as $k => $s ) {
					if ( $s['chance'] > $slices[ $big ]['chance'] ) {
						$big = $k;
					}
				}
				$slices[ $big ]['chance'] = round( $slices[ $big ]['chance'] + ( 100 - $sum ), 2 );
				/* translators: %s: the total the owner entered */
				$notices[] = array( 'warning', sprintf( __( 'The chances added up to %s%%, so they were scaled to total 100%%. Please check them.', 'fairwhirl' ), wc_format_decimal( $total, 2 ) ) );
			}
		}
		$out['slices']  = $slices;
		$same = isset( $in['same_id'] ) ? (string) $in['same_id'] : '';
		// A slice added in this save has no id yet: the form names it by its row ("new3").
		if ( preg_match( '/^new(\d+)$/', $same, $m ) && isset( $ids[ (int) $m[1] ] ) ) {
			$same = $ids[ (int) $m[1] ];
		}
		$out['same_id'] = $slices[0]['id'];
		foreach ( $slices as $s ) {
			if ( $s['id'] === $same ) {
				$out['same_id'] = $same;
			}
		}

		// Texts.
		$t = isset( $in['texts'] ) && is_array( $in['texts'] ) ? $in['texts'] : array();
		foreach ( $d['texts'] as $k => $def ) {
			if ( 'rules_extra' === $k ) {
				$out['texts'][ $k ] = isset( $t[ $k ] ) ? mb_substr( sanitize_textarea_field( $t[ $k ] ), 0, 1000 ) : '';
				continue;
			}
			$v = isset( $t[ $k ] ) ? mb_substr( sanitize_text_field( $t[ $k ] ), 0, 160 ) : '';
			// The default is not stored: it is read when shown, so it follows the site language
			// even when the person saving uses another language in the admin.
			$out['texts'][ $k ] = $v === $def ? '' : $v;
		}

		$f           = isset( $in['form'] ) && is_array( $in['form'] ) ? $in['form'] : array();
		$out['form'] = array(
			'name_field'    => ! empty( $f['name_field'] ),
			'consent_field' => ! empty( $f['consent_field'] ),
			'odds_link'     => ! empty( $f['odds_link'] ),
			'badge_field'   => ! empty( $f['badge_field'] ),
		);

		$g             = isset( $in['design'] ) && is_array( $in['design'] ) ? $in['design'] : array();
		$out['design'] = array(
			'preset'      => isset( $g['preset'] ) && isset( $presets[ $g['preset'] ] ) ? $g['preset'] : $d['design']['preset'],
			'wheel'       => isset( $g['wheel'] ) && isset( $wheels[ $g['wheel'] ] ) ? $g['wheel'] : $d['design']['wheel'],
			'button'      => self::color( isset( $g['button'] ) ? $g['button'] : '', $d['design']['button'] ),
			'button_text' => self::color( isset( $g['button_text'] ) ? $g['button_text'] : '', $d['design']['button_text'] ),
			'ink'         => self::color( isset( $g['ink'] ) ? $g['ink'] : '', $d['design']['ink'] ),
			'bg'          => self::color( isset( $g['bg'] ) ? $g['bg'] : '', $d['design']['bg'] ),
			'text'        => self::color( isset( $g['text'] ) ? $g['text'] : '', $d['design']['text'] ),
			'panel'       => self::color( isset( $g['panel'] ) ? $g['panel'] : '', $d['design']['panel'] ),
			'slice_text'  => self::color( isset( $g['slice_text'] ) ? $g['slice_text'] : '', $d['design']['slice_text'] ),
			'slice_auto'  => ! empty( $g['slice_auto'] ),
			'logo_id'     => isset( $g['logo_id'] ) ? absint( $g['logo_id'] ) : 0,
			'font'        => isset( $g['font'] ) && 'theme' === $g['font'] ? 'theme' : 'template',
			'side'        => isset( $g['side'] ) && 'right' === $g['side'] ? 'right' : 'left',
			'radius'      => (int) self::num( isset( $g['radius'] ) ? $g['radius'] : $d['design']['radius'], 0, 48, $d['design']['radius'] ),
			'overlay'     => (int) self::num( isset( $g['overlay'] ) ? $g['overlay'] : $d['design']['overlay'], 0, 90, $d['design']['overlay'] ),
			'blur'        => ! empty( $g['blur'] ),
			'lights'      => ! empty( $g['lights'] ),
			'confetti'    => ! empty( $g['confetti'] ),
			'spin_secs'   => (int) self::num( isset( $g['spin_secs'] ) ? $g['spin_secs'] : $d['design']['spin_secs'], 2, 10, $d['design']['spin_secs'] ),
		);

		$x     = isset( $in['display'] ) && is_array( $in['display'] ) ? $in['display'] : array();
		$pages = array();
		if ( isset( $x['pages'] ) ) {
			$list = is_array( $x['pages'] ) ? $x['pages'] : explode( ',', (string) $x['pages'] );
			foreach ( $list as $p ) {
				$p = absint( $p );
				if ( $p ) {
					$pages[] = $p;
				}
			}
		}
		$out['display'] = array(
			'delay'          => (int) self::num( isset( $x['delay'] ) ? $x['delay'] : 0, 0, 600 ),
			'scroll'         => (int) self::num( isset( $x['scroll'] ) ? $x['scroll'] : 0, 0, 100 ),
			'exit'           => ! empty( $x['exit'] ),
			'mobile'         => isset( $x['mobile'] ) && 'popup' === $x['mobile'] ? 'popup' : 'tab',
			'teaser_desktop' => ! empty( $x['teaser_desktop'] ),
			'teaser_side'    => isset( $x['teaser_side'] ) && 'right' === $x['teaser_side'] ? 'right' : 'left',
			'devices'        => isset( $x['devices'] ) && in_array( $x['devices'], array( 'all', 'desktop', 'mobile' ), true ) ? $x['devices'] : 'all',
			'show_on'        => isset( $x['show_on'] ) && in_array( $x['show_on'], array( 'all', 'include', 'exclude' ), true ) ? $x['show_on'] : 'all',
			'pages'          => array_values( array_unique( $pages ) ),
			'hide_cart'      => ! empty( $x['hide_cart'] ),
			'hide_checkout'  => ! empty( $x['hide_checkout'] ),
			'hide_account'   => ! empty( $x['hide_account'] ),
			'hide_logged_in' => ! empty( $x['hide_logged_in'] ),
			'hide_customers' => ! empty( $x['hide_customers'] ),
			'min_cart'       => round( self::num( isset( $x['min_cart'] ) ? $x['min_cart'] : 0, 0, 1000000 ), 2 ),
			'close_days'     => (int) self::num( isset( $x['close_days'] ) ? $x['close_days'] : 1, 0, 365, 1 ),
			'bar'            => ! empty( $x['bar'] ),
			'bar_side'       => isset( $x['bar_side'] ) && 'top' === $x['bar_side'] ? 'top' : 'bottom',
		);

		$c                     = isset( $in['coupons'] ) && is_array( $in['coupons'] ) ? $in['coupons'] : array();
		$prefix                = isset( $c['prefix'] ) ? strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $c['prefix'] ) ) : '';
		$out['coupons']        = array(
			'prefix'       => substr( $prefix, 0, 8 ),
			'lock_email'   => ! empty( $c['lock_email'] ),
			'send_email'   => ! empty( $c['send_email'] ),
			'cleanup_days' => (int) self::num( isset( $c['cleanup_days'] ) ? $c['cleanup_days'] : 0, 0, 3650 ),
		);
		$l                     = isset( $in['limits'] ) && is_array( $in['limits'] ) ? $in['limits'] : array();
		$out['limits']         = array(
			'repeat_days' => (int) self::num( isset( $l['repeat_days'] ) ? $l['repeat_days'] : 0, 0, 3650 ),
			'device'      => ! empty( $l['device'] ),
			'ip_hourly'   => (int) self::num( isset( $l['ip_hourly'] ) ? $l['ip_hourly'] : 0, 0, 1000 ),
			'disposable'  => ! empty( $l['disposable'] ),
			'store_ip'    => ! empty( $l['store_ip'] ),
			'retention'   => (int) self::num( isset( $l['retention'] ) ? $l['retention'] : 0, 0, 120 ),
			'delete_data' => ! empty( $l['delete_data'] ),
		);
		if ( ! $out['display']['delay'] && ! $out['display']['scroll'] && ! $out['display']['exit'] && ! $out['display']['teaser_desktop'] && 'tab' !== $out['display']['mobile'] ) {
			$notices[] = array( 'warning', __( 'No trigger is on, so the wheel only opens from a [fairwhirl] button or a link with the class fairwhirl-open.', 'fairwhirl' ) );
		}
		return array( $out, $notices );
	}
}
