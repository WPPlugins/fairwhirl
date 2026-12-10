<?php
/**
 * Admin screens: wheel, texts, display, coupons and protection, leads, stats.
 *
 * @package Fairwhirl
 */

defined( 'ABSPATH' ) || exit;

/**
 * Marketing > Spin wheel.
 */
class Fairwhirl_Admin {

	const SLUG = 'fairwhirl';
	const CAP  = 'manage_woocommerce';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_fairwhirl_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_fairwhirl_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_fairwhirl_leads', array( __CLASS__, 'leads_action' ) );
		add_action( 'admin_post_fairwhirl_reset_stats', array( __CLASS__, 'reset_stats' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FAIRWHIRL_FILE ), array( __CLASS__, 'links' ) );
	}

	/**
	 * Notice when WooCommerce is missing.
	 */
	public static function notice_no_woocommerce() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Fairwhirl needs WooCommerce to create discount codes. Please install and activate WooCommerce.', 'fairwhirl' ) . '</p></div>';
	}

	/**
	 * Settings link on the plugins list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'fairwhirl' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin page URL.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args More query args.
	 * @return string
	 */
	public static function url( $tab = 'start', $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Menu item under WooCommerce Marketing (or WooCommerce when Marketing is turned off).
	 */
	public static function menu() {
		global $admin_page_hooks;
		$parent = isset( $admin_page_hooks['woocommerce-marketing'] ) ? 'woocommerce-marketing' : 'woocommerce';
		add_submenu_page( $parent, __( 'Fairwhirl spin wheel', 'fairwhirl' ), __( 'Spin wheel', 'fairwhirl' ), self::CAP, self::SLUG, array( __CLASS__, 'page' ) );
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private static function tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab name only selects which screen to show.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'start';
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'start';
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'start'   => __( 'Quick setup', 'fairwhirl' ),
			'wheel'   => __( 'Slices and design', 'fairwhirl' ),
			'texts'   => __( 'Texts', 'fairwhirl' ),
			'display' => __( 'When and where', 'fairwhirl' ),
			'coupons' => __( 'Codes and protection', 'fairwhirl' ),
			'leads'   => __( 'Leads', 'fairwhirl' ),
			'stats'   => __( 'Stats', 'fairwhirl' ),
		);
	}

	/**
	 * Admin assets, only on our page.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'fairwhirl-admin', FAIRWHIRL_URL . 'assets/admin.css', array(), FAIRWHIRL_VERSION );
		if ( 'wheel' === self::tab() ) {
			wp_enqueue_media();
		}
		$templates = array();
		foreach ( Fairwhirl_Options::templates() as $key => $t ) {
			$templates[ $key ] = array(
				'mode' => $t['mode'],
				'rows' => array_values(
					array_filter(
						$t['rows'],
						static function ( $r ) {
							return $r[3] > 0;
						}
					)
				),
			);
		}
		wp_enqueue_script( 'fairwhirl-admin', FAIRWHIRL_URL . 'assets/admin.js', array(), FAIRWHIRL_VERSION, true );
		$presets = array();
		foreach ( Fairwhirl_Options::presets() as $key => $p ) {
			$presets[ $key ] = array(
				'slices' => $p['slices'],
				'button' => $p['button'],
				'btext'  => $p['btext'],
				'ink'    => $p['ink'],
				'bg'     => $p['bg'],
				'text'   => $p['text'],
				'panel'  => $p['panel'],
				'wheel'  => $p['wheel'],
				'side'   => $p['side'],
				'radius' => $p['radius'],
			);
		}
		$wheels = array();
		foreach ( Fairwhirl_Options::wheels() as $key => $w ) {
			$wheels[ $key ] = array(
				'slices' => $w['slices'],
				'alt'    => isset( $w['alt'] ) ? $w['alt'] : '',
			);
		}
		wp_add_inline_script(
			'fairwhirl-admin',
			'window.fairwhirlAdmin = ' . wp_json_encode(
				array(
					'presets'   => $presets,
					'wheels'    => $wheels,
					'templates' => $templates,
					'max'       => Fairwhirl_Options::MAX_SLICES,
					'rest'      => esc_url_raw( rest_url( Fairwhirl_REST::NS . '/' ) ),
					'nonce'     => wp_create_nonce( 'wp_rest' ),
					'preview'   => esc_url_raw(
						add_query_arg(
							array(
								'fairwhirl_preview' => '1',
								'fairwhirl_embed'   => '1',
							),
							home_url( '/' )
						)
					),
					'i18n'      => array(
						'aiWorking' => __( 'Working on it. This can take half a minute.', 'fairwhirl' ),
						'aiError'   => __( 'That did not work. Please try again.', 'fairwhirl' ),
						'aiPhoto'   => __( 'Photo added.', 'fairwhirl' ),
						'aiWait'    => __( 'Waiting for the photo from your phone…', 'fairwhirl' ),
						'aiExpired' => __( 'The phone link has expired. Start again.', 'fairwhirl' ),
						'aiUsed'    => __( 'The AI wheel is selected. Save to use it.', 'fairwhirl' ),
						/* translators: 1: slice label, 2: chance in percent */
						'aiRow'     => __( '%1$s, %2$s%% chance', 'fairwhirl' ),
						/* translators: %s: sum of the chances, e.g. 100% */
						'total'     => __( 'Total: %s', 'fairwhirl' ),
						'remove'    => __( 'Remove', 'fairwhirl' ),
						'newLabel'  => __( 'NEW OFFER', 'fairwhirl' ),
						'pickLogo'  => __( 'Choose a logo', 'fairwhirl' ),
						'useLogo'   => __( 'Use this image', 'fairwhirl' ),
						'confirmDl' => __( 'Delete the selected leads? Their unused codes are deleted too. This cannot be undone.', 'fairwhirl' ),
						'confirmRs' => __( 'Reset all stats to zero? This cannot be undone. Leads, codes and stock counts stay.', 'fairwhirl' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Store notices for the next page load.
	 *
	 * @param array $notices List of [type, message].
	 */
	private static function flash( array $notices ) {
		set_transient( 'fairwhirl_notices_' . get_current_user_id(), $notices, 60 );
	}

	/**
	 * Print and clear stored notices.
	 */
	private static function notices() {
		$key     = 'fairwhirl_notices_' . get_current_user_id();
		$notices = get_transient( $key );
		delete_transient( $key );
		foreach ( (array) $notices as $n ) {
			if ( ! is_array( $n ) || count( $n ) < 2 ) {
				continue;
			}
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $n[0] ), esc_html( $n[1] ) );
		}
	}

	/**
	 * Save settings from any settings tab.
	 */
	public static function save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fairwhirl' ), 403 );
		}
		check_admin_referer( 'fairwhirl_save' );
		$tab      = isset( $_POST['fairwhirl_tab'] ) ? sanitize_key( wp_unslash( $_POST['fairwhirl_tab'] ) ) : 'wheel';
		$sections = array(
			'wheel'   => array( 'slices', 'design' ),
			'texts'   => array( 'texts', 'form' ),
			'display' => array( 'display' ),
			'coupons' => array( 'coupons', 'limits' ),
		);
		if ( 'start' === $tab ) {
			self::save_quick();
			return;
		}
		if ( ! isset( $sections[ $tab ] ) ) {
			$tab = 'wheel';
		}
		// Start from the saved settings, then replace only the sections this tab shows.
		$input = Fairwhirl_Options::get();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every field is sanitized in Fairwhirl_Options::sanitize().
		$posted = isset( $_POST['fairwhirl'] ) && is_array( $_POST['fairwhirl'] ) ? wp_unslash( $_POST['fairwhirl'] ) : array();
		foreach ( $sections[ $tab ] as $section ) {
			$input[ $section ] = isset( $posted[ $section ] ) && is_array( $posted[ $section ] ) ? $posted[ $section ] : array();
		}
		if ( 'wheel' === $tab ) {
			$input['enabled'] = ! empty( $posted['enabled'] );
			$input['mode']    = isset( $posted['mode'] ) ? (string) $posted['mode'] : 'chance';
			$input['same_id'] = isset( $posted['same_id'] ) ? (string) $posted['same_id'] : '';
		}
		list( $clean, $notices ) = Fairwhirl_Options::sanitize( $input );
		Fairwhirl_Options::save( $clean );
		array_unshift( $notices, array( 'success', __( 'Settings saved.', 'fairwhirl' ) ) );
		self::flash( $notices );
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	/**
	 * Save the quick setup: an offer, a look, a timing and two texts, on top of the saved settings.
	 */
	private static function save_quick() {
		$input = Fairwhirl_Options::get();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in save(); every value is checked below and in Fairwhirl_Options::sanitize().
		$q        = isset( $_POST['fairwhirl_quick'] ) && is_array( $_POST['fairwhirl_quick'] ) ? wp_unslash( $_POST['fairwhirl_quick'] ) : array();
		$sets     = Fairwhirl_Options::presets();
		$wheels   = Fairwhirl_Options::wheels();
		$all      = Fairwhirl_Options::templates();
		$old      = $input['design'];
		$preset   = isset( $q['preset'] ) && isset( $sets[ $q['preset'] ] ) ? (string) $q['preset'] : $old['preset'];
		$shown    = isset( $input['slices'][0]['expiry_hours'] ) ? (int) $input['slices'][0]['expiry_hours'] : 24;
		$hours    = isset( $q['hours'] ) ? max( 1, min( 8760, absint( $q['hours'] ) ) ) : $shown;
		$template = isset( $q['template'] ) ? sanitize_key( $q['template'] ) : 'keep';
		$ai       = 'ai' === $template && isset( $q['ai'] ) ? json_decode( (string) $q['ai'], true ) : null;
		$ai       = is_array( $ai ) ? Fairwhirl_AI::proposal( $ai ) : null;
		// A new popup template brings its own colours, wheel side and corners. The same template keeps what the shop changed.
		if ( $preset !== $old['preset'] ) {
			$input['design'] = array_merge(
				$old,
				array(
					'preset'      => $preset,
					'wheel'       => $sets[ $preset ]['wheel'],
					'button'      => $sets[ $preset ]['button'],
					'button_text' => $sets[ $preset ]['btext'],
					'ink'         => $sets[ $preset ]['ink'],
					'bg'          => $sets[ $preset ]['bg'],
					'text'        => $sets[ $preset ]['text'],
					'panel'       => $sets[ $preset ]['panel'],
					'side'        => $sets[ $preset ]['side'],
					'radius'      => $sets[ $preset ]['radius'],
				)
			);
		}
		// The accent picker follows the template when one is clicked, so what it shows on save is what the shop wants.
		$accent = isset( $q['accent'] ) ? sanitize_hex_color( (string) $q['accent'] ) : '';
		if ( $accent ) {
			$input['design']['ink'] = $accent;
		}
		if ( isset( $q['wheel'] ) && isset( $wheels[ $q['wheel'] ] ) ) {
			$input['design']['wheel'] = (string) $q['wheel'];
		}
		$wheel   = $input['design']['wheel'];
		$ink     = $input['design']['ink'];
		$recolor = $preset !== $old['preset'] || $wheel !== $old['wheel'] || ( 'halo' === $wheel && strtolower( $ink ) !== strtolower( $old['ink'] ) );
		if ( $ai ) {
			$input['mode']   = 'chance';
			$input['slices'] = array();
			$colors          = Fairwhirl_Options::wheel_colors( $wheel, count( $ai['slices'] ), $ink );
			$recolor         = true;
			foreach ( $ai['slices'] as $i => $row ) {
				$input['slices'][] = array(
					'id'           => Fairwhirl_Options::new_id(),
					'label'        => $row['label'],
					'color'        => $colors[ $i ],
					'type'         => $row['type'],
					'amount'       => $row['amount'],
					'chance'       => $row['chance'],
					'stock'        => 0,
					'expiry_hours' => $hours,
					'min_spend'    => 0,
					'exclude_sale' => false,
				);
			}
			if ( '' !== $ai['text'] ) {
				$input['texts']['text'] = $ai['text'];
			}
		} elseif ( isset( $all[ $template ] ) ) {
			$input['mode']    = $all[ $template ]['mode'];
			$input['slices']  = Fairwhirl_Options::template_slices( $template, $wheel, $hours, $ink, true );
			$input['same_id'] = $input['slices'][0]['id'];
			$recolor          = true;
		} else {
			$colors = Fairwhirl_Options::wheel_colors( $wheel, count( $input['slices'] ), $ink );
			foreach ( $input['slices'] as $i => $slice ) {
				// Only when the number was changed here: slices may each have their own code life on "Slices and design".
				if ( $hours !== $shown ) {
					$input['slices'][ $i ]['expiry_hours'] = $hours;
				}
				if ( $recolor ) {
					$input['slices'][ $i ]['color'] = $colors[ $i ];
				}
			}
		}
		if ( $recolor ) {
			$input['design']['slice_auto'] = true;
		}
		$when = self::timings();
		if ( isset( $q['when'] ) && isset( $when[ $q['when'] ] ) ) {
			$input['display'] = array_merge( $input['display'], $when[ $q['when'] ]['set'] );
		}
		foreach ( array( 'heading', 'button' ) as $key ) {
			if ( isset( $q[ $key ] ) && '' !== trim( (string) $q[ $key ] ) ) {
				$input['texts'][ $key ] = (string) $q[ $key ];
			}
		}
		// "on" and "off" come from the two buttons. Pressing Enter in a text field sends "keep", which changes nothing.
		if ( isset( $q['turn'] ) && in_array( $q['turn'], array( 'on', 'off' ), true ) ) {
			$input['enabled'] = 'on' === $q['turn'];
		}
		list( $clean, $notices ) = Fairwhirl_Options::sanitize( $input );
		Fairwhirl_Options::save( $clean );
		array_unshift( $notices, array( 'success', $clean['enabled'] ? __( 'Saved. The wheel is on.', 'fairwhirl' ) : __( 'Saved. The wheel is off: only you can see it, in the preview.', 'fairwhirl' ) ) );
		self::flash( $notices );
		wp_safe_redirect( self::url( 'start' ) );
		exit;
	}

	/**
	 * Ready-made timings for the quick setup.
	 *
	 * @return array
	 */
	private static function timings() {
		return array(
			'recommended' => array(
				'label' => __( 'Recommended', 'fairwhirl' ),
				'desc'  => __( 'After 8 seconds, after scrolling more than half of the page, or when the visitor is about to leave. Phones get a small tab first.', 'fairwhirl' ),
				'set'   => array(
					'delay'          => 8,
					'scroll'         => 60,
					'exit'           => true,
					'mobile'         => 'tab',
					'teaser_desktop' => true,
				),
			),
			'gentle'      => array(
				'label' => __( 'Only when leaving', 'fairwhirl' ),
				'desc'  => __( 'Opens when the visitor is about to leave the page. A small tab stays in the corner.', 'fairwhirl' ),
				'set'   => array(
					'delay'          => 0,
					'scroll'         => 0,
					'exit'           => true,
					'mobile'         => 'tab',
					'teaser_desktop' => true,
				),
			),
			'click'       => array(
				'label' => __( 'Only on click', 'fairwhirl' ),
				'desc'  => __( 'Never opens by itself. Visitors open it from the small tab or from your own button.', 'fairwhirl' ),
				'set'   => array(
					'delay'          => 0,
					'scroll'         => 0,
					'exit'           => false,
					'mobile'         => 'tab',
					'teaser_desktop' => true,
				),
			),
		);
	}

	/**
	 * The admin page.
	 */
	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$tab = self::tab();
		$s   = Fairwhirl_Options::get();
		echo '<div class="wrap fwhl-admin">';
		echo '<h1>' . esc_html__( 'Fairwhirl spin wheel', 'fairwhirl' ) . '</h1>';
		self::notices();
		if ( ! $s['enabled'] ) {
			echo '<div class="notice notice-info inline"><p>';
			if ( 'start' === $tab ) {
				echo esc_html__( 'The wheel is off. Pick an offer and a design below, then click "Save and turn on".', 'fairwhirl' );
			} else {
				echo wp_kses(
					sprintf(
						/* translators: %s: link to the Quick setup tab */
						__( 'The wheel is off: visitors do not see it yet. Turn it on from %s.', 'fairwhirl' ),
						'<a href="' . esc_url( self::url( 'start' ) ) . '">' . esc_html__( 'Quick setup', 'fairwhirl' ) . '</a>'
					),
					array( 'a' => array( 'href' => array() ) )
				);
			}
			echo '</p></div>';
		}
		echo '<nav class="nav-tab-wrapper">';
		foreach ( self::tabs() as $key => $label ) {
			printf( '<a href="%1$s" class="nav-tab%2$s">%3$s</a>', esc_url( self::url( $key ) ), $key === $tab ? ' nav-tab-active' : '', esc_html( $label ) );
		}
		printf( '<a href="%1$s" class="fwhl-preview button" target="_blank" rel="noopener">%2$s</a>', esc_url( add_query_arg( 'fairwhirl_preview', '1', home_url( '/' ) ) ), esc_html__( 'Preview on the store', 'fairwhirl' ) );
		echo '</nav>';
		if ( in_array( $tab, array( 'start', 'wheel', 'texts', 'display', 'coupons' ), true ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fwhl-form">';
			wp_nonce_field( 'fairwhirl_save' );
			echo '<input type="hidden" name="action" value="fairwhirl_save"><input type="hidden" name="fairwhirl_tab" value="' . esc_attr( $tab ) . '">';
			call_user_func( array( __CLASS__, 'tab_' . $tab ), $s );
			if ( 'start' !== $tab ) {
				submit_button( __( 'Save changes', 'fairwhirl' ) );
			}
			echo '</form>';
		} else {
			call_user_func( array( __CLASS__, 'tab_' . $tab ), $s );
		}
		echo '</div>';
	}

	/**
	 * Checkbox row helper.
	 *
	 * @param string $name    Field name.
	 * @param bool   $checked Checked.
	 * @param string $label   Label.
	 * @param string $help    Help text.
	 */
	private static function check( $name, $checked, $label, $help = '' ) {
		printf(
			'<label class="fwhl-check"><input type="checkbox" name="%1$s" value="1"%2$s> %3$s</label>%4$s',
			esc_attr( $name ),
			checked( $checked, true, false ),
			esc_html( $label ),
			$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	}

	/**
	 * Number input helper.
	 *
	 * @param string $name  Name.
	 * @param mixed  $value Value.
	 * @param string $step  Step.
	 * @param string $min   Min.
	 * @param string $max   Max.
	 * @param string $id    Id.
	 */
	private static function number( $name, $value, $step = '1', $min = '0', $max = '', $id = '' ) {
		printf(
			'<input type="number" class="small-text" name="%1$s" value="%2$s" step="%3$s" min="%4$s"%5$s%6$s>',
			esc_attr( $name ),
			esc_attr( (string) $value ),
			esc_attr( $step ),
			esc_attr( $min ),
			'' !== $max ? ' max="' . esc_attr( $max ) . '"' : '',
			'' !== $id ? ' id="' . esc_attr( $id ) . '"' : ''
		);
	}

	/**
	 * Quick setup: offer, look, timing and two texts on one screen, with a live preview.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_start( $s ) {
		$sets = Fairwhirl_Options::presets();
		$card = static function ( $name, $value, $checked, $title, $desc, $extra = '' ) {
			printf(
				'<label class="fwhl-card"><input type="radio" name="fairwhirl_quick[%1$s]" value="%2$s"%3$s><span class="fwhl-card-in"><strong>%4$s</strong>%5$s%6$s</span></label>',
				esc_attr( $name ),
				esc_attr( $value ),
				checked( $checked, true, false ),
				esc_html( $title ),
				$desc ? '<span class="fwhl-card-desc">' . esc_html( $desc ) . '</span>' : '',
				$extra // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped pieces below.
			);
		};
		$chips = static function ( array $labels ) {
			$out = '<span class="fwhl-chips">';
			foreach ( $labels as $label ) {
				$out .= '<span>' . esc_html( $label ) . '</span>';
			}
			return $out . '</span>';
		};

		echo '<div class="fwhl-quick"><div class="fwhl-quick-main">';
		// The first submit button of a form is the one the Enter key uses. This hidden one keeps the wheel as it is.
		echo '<button type="submit" name="fairwhirl_quick[turn]" value="keep" class="fwhl-enter" tabindex="-1" aria-hidden="true"></button>';

		// 1. Offer.
		echo '<section class="fwhl-step"><h2 id="fwhl-g-offer"><span class="fwhl-num">1</span>' . esc_html__( 'Choose your offer', 'fairwhirl' ) . '</h2><div class="fwhl-cards fwhl-offers" role="radiogroup" aria-labelledby="fwhl-g-offer">';
		$card( 'template', 'keep', true, __( 'My current wheel', 'fairwhirl' ), 'same' === $s['mode'] ? __( 'Same reward for everyone.', 'fairwhirl' ) : '', $chips( array_unique( wp_list_pluck( Fairwhirl_Options::wheel_slices(), 'label' ) ) ) );
		foreach ( Fairwhirl_Options::templates() as $key => $t ) {
			$labels = array();
			foreach ( $t['rows'] as $r ) {
				// "Same reward" gives the first reward to everybody; the others are only spare choices.
				if ( $r[3] > 0 && ( 'same' !== $t['mode'] || ! $labels ) ) {
					$labels[] = $r[0];
				}
			}
			$card( 'template', $key, false, $t['label'], $t['desc'], $chips( array_unique( $labels ) ) );
		}
		echo '<label class="fwhl-card fwhl-card-ai" hidden><input type="radio" name="fairwhirl_quick[template]" value="ai"><span class="fwhl-card-in"><strong>' . esc_html__( 'Wheel made with AI', 'fairwhirl' ) . '</strong><span class="fwhl-chips fwhl-ai-chips"></span></span></label>';
		echo '</div>';
		echo '<input type="hidden" name="fairwhirl_quick[ai]" class="fwhl-ai-json" value="">';
		echo '<p class="description">' . wp_kses(
			sprintf(
				/* translators: %s: link to the Slices and design tab */
				__( 'Want your own rewards, chances and stock limits? Edit every slice on %s.', 'fairwhirl' ),
				'<a href="' . esc_url( self::url( 'wheel' ) ) . '">' . esc_html__( 'Slices and design', 'fairwhirl' ) . '</a>'
			),
			array( 'a' => array( 'href' => array() ) )
		) . '</p>';

		// AI.
		$ready = Fairwhirl_AI::has_client(); // Nothing is sent to an AI provider to draw this screen.
		echo '<details class="fwhl-ai"' . ( $ready ? '' : ' data-off="1"' ) . '><summary>' . esc_html__( 'Or create it with AI, from a few words or a photo of your notes', 'fairwhirl' ) . '</summary><div class="fwhl-ai-in">';
		if ( $ready ) {
			echo '<label for="fwhl-ai-text" class="screen-reader-text">' . esc_html__( 'Describe your shop and the offer you want', 'fairwhirl' ) . '</label>';
			echo '<textarea id="fwhl-ai-text" class="fwhl-ai-text" rows="3" maxlength="1500" placeholder="' . esc_attr__( 'Example: Perfume shop. Mostly 10% off, some free shipping, and a few 25% codes for the weekend.', 'fairwhirl' ) . '"></textarea>';
			echo '<p class="fwhl-ai-photo"><label class="button"><input type="file" accept="image/*" class="fwhl-ai-file">' . esc_html__( 'Add a photo of my notes or sketch', 'fairwhirl' ) . '</label> ';
			echo '<button type="button" class="button fwhl-ai-phone">' . esc_html__( 'Take the photo with my phone', 'fairwhirl' ) . '</button> <span class="fwhl-ai-photo-state" role="status" aria-live="polite"></span></p>';
			echo '<div class="fwhl-ai-qr" hidden><div class="fwhl-qr" role="img" aria-label="' . esc_attr__( 'QR code for your phone', 'fairwhirl' ) . '"></div><p>' . esc_html__( 'Scan this with your phone camera, take the photo, then come back here. The link works once, for 10 minutes.', 'fairwhirl' ) . '</p></div>';
			echo '<p><button type="button" class="button button-primary fwhl-ai-go">' . esc_html__( 'Create my wheel', 'fairwhirl' ) . '</button> <span class="fwhl-ai-status" role="status" aria-live="polite"></span></p>';
			echo '<div class="fwhl-ai-result" hidden><div class="fwhl-ai-wheel" aria-hidden="true"></div><div><p class="fwhl-ai-head"></p><ul class="fwhl-ai-list"></ul><p><button type="button" class="button button-primary fwhl-ai-use">' . esc_html__( 'Use this wheel', 'fairwhirl' ) . '</button> <button type="button" class="button-link fwhl-ai-go">' . esc_html__( 'Try again', 'fairwhirl' ) . '</button></p></div></div>';
			echo '<p class="description">' . wp_kses(
				sprintf(
					/* translators: %s: link to the Connectors settings page */
					__( 'Your words and photo are sent to the AI provider you connected under %s. Without one, everything else still works. Check the result: you decide what goes on the wheel, and nothing changes until you save.', 'fairwhirl' ),
					'<a href="' . esc_url( admin_url( 'options-connectors.php' ) ) . '">' . esc_html__( 'Settings > Connectors', 'fairwhirl' ) . '</a>'
				),
				array( 'a' => array( 'href' => array() ) )
			) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'This tool needs WordPress 7.0 or newer, which has the AI connection it uses. Everything else works without it.', 'fairwhirl' ) . '</p>';
		}
		echo '</div></details></section>';

		// 2. Design: a popup template and a wheel style. Any pair works together.
		$wheels = Fairwhirl_Options::wheels();
		$g      = $s['design'];
		$cone   = static function ( array $colors ) {
			$stops = array();
			$n     = count( $colors );
			foreach ( $colors as $i => $c ) {
				$stops[] = $c . ' ' . round( $i * 100 / $n, 1 ) . '% ' . round( ( $i + 1 ) * 100 / $n, 1 ) . '%';
			}
			return 'conic-gradient(from -30deg,' . implode( ',', $stops ) . ')';
		};
		echo '<section class="fwhl-step"><h2><span class="fwhl-num">2</span>' . esc_html__( 'Choose a design', 'fairwhirl' ) . '</h2>';
		echo '<h3 class="fwhl-sub" id="fwhl-g-popup">' . esc_html__( 'Popup template', 'fairwhirl' ) . '</h3><div class="fwhl-cards fwhl-looks" role="radiogroup" aria-labelledby="fwhl-g-popup">';
		foreach ( $sets as $key => $p ) {
			$thumb = '<span class="fwhl-thumb fwhl-thumb-' . esc_attr( $key ) . '" style="' . esc_attr( '--b:' . $p['bg'] . ';--t:' . $p['text'] . ';--k:' . $p['button'] . ';--a:' . $p['ink'] . ';--p:' . $p['panel'] ) . '"><i style="' . esc_attr( 'background:' . $cone( array_slice( $p['slices'], 0, 6 ) ) ) . '"></i><u></u><b></b></span>';
			$card( 'preset', $key, $g['preset'] === $key, $p['label'], $p['desc'], $thumb );
		}
		echo '</div><h3 class="fwhl-sub" id="fwhl-g-wheel">' . esc_html__( 'Wheel style', 'fairwhirl' ) . '</h3><div class="fwhl-cards fwhl-looks fwhl-wheels" role="radiogroup" aria-labelledby="fwhl-g-wheel">';
		foreach ( $wheels as $key => $w ) {
			$thumb = '<span class="fwhl-wthumb fwhl-wthumb-' . esc_attr( $key ) . '"><i style="' . esc_attr( 'background:' . $cone( Fairwhirl_Options::wheel_colors( $key, 8, $g['ink'] ) ) ) . '"></i></span>';
			$card( 'wheel', $key, $g['wheel'] === $key, $w['label'], $w['desc'], $thumb );
		}
		echo '</div><p class="fwhl-accent"><label>' . esc_html__( 'Accent colour', 'fairwhirl' ) . ' <input type="color" name="fairwhirl_quick[accent]" value="' . esc_attr( $g['ink'] ) . '"></label> <span class="description">' . esc_html__( 'Your brand colour. It tints the highlights, and the whole Halo wheel is made of its shades.', 'fairwhirl' ) . '</span></p>';
		echo '<p class="description">' . esc_html__( 'Picking a template also picks its matching wheel; change the wheel afterwards for any mix. More colours, a logo and effects are on "Slices and design".', 'fairwhirl' ) . '</p></section>';

		// 3. When.
		echo '<section class="fwhl-step"><h2 id="fwhl-g-when"><span class="fwhl-num">3</span>' . esc_html__( 'When should it open?', 'fairwhirl' ) . '</h2><div class="fwhl-cards fwhl-whens" role="radiogroup" aria-labelledby="fwhl-g-when">';
		$now = '';
		foreach ( self::timings() as $key => $t ) {
			$same = true;
			foreach ( $t['set'] as $k => $v ) {
				$have = $s['display'][ $k ];
				if ( (string) ( is_bool( $v ) ? (int) $v : $v ) !== (string) ( is_bool( $have ) ? (int) $have : $have ) ) {
					$same = false;
				}
			}
			if ( $same ) {
				$now = $key;
			}
		}
		foreach ( self::timings() as $key => $t ) {
			$card( 'when', $key, $now === $key, $t['label'], $t['desc'] );
		}
		if ( '' === $now ) {
			$card( 'when', 'keep', true, __( 'My own timing', 'fairwhirl' ), __( 'Keep what is set on "When and where".', 'fairwhirl' ) );
		}
		echo '</div></section>';

		// 4. Words.
		$hours = isset( $s['slices'][0]['expiry_hours'] ) ? (int) $s['slices'][0]['expiry_hours'] : 24;
		echo '<section class="fwhl-step"><h2><span class="fwhl-num">4</span>' . esc_html__( 'Your words', 'fairwhirl' ) . '</h2><div class="fwhl-fields">';
		printf( '<label>%1$s<input type="text" name="fairwhirl_quick[heading]" value="%2$s" maxlength="80" class="regular-text"><span class="description">%3$s</span></label>', esc_html__( 'Heading', 'fairwhirl' ), esc_attr( $s['texts']['heading'] ), esc_html__( 'Put *stars* around the words to highlight.', 'fairwhirl' ) );
		printf( '<label>%1$s<input type="text" name="fairwhirl_quick[button]" value="%2$s" maxlength="40" class="regular-text"></label>', esc_html__( 'Button', 'fairwhirl' ), esc_attr( $s['texts']['button'] ) );
		printf( '<label>%1$s<span><input type="number" name="fairwhirl_quick[hours]" value="%2$s" min="1" max="8760" step="1" class="small-text"> %3$s</span></label>', esc_html__( 'A code works for', 'fairwhirl' ), esc_attr( (string) $hours ), esc_html__( 'hours', 'fairwhirl' ) );
		echo '</div></section>';

		echo '<div class="fwhl-quick-actions">';
		echo '<button type="submit" name="fairwhirl_quick[turn]" value="on" class="button button-primary button-hero">' . esc_html( $s['enabled'] ? __( 'Save changes', 'fairwhirl' ) : __( 'Save and turn on', 'fairwhirl' ) ) . '</button> ';
		echo '<button type="submit" name="fairwhirl_quick[turn]" value="off" class="button button-hero">' . esc_html( $s['enabled'] ? __( 'Save and turn off', 'fairwhirl' ) : __( 'Save, keep it off', 'fairwhirl' ) ) . '</button>';
		echo '<span class="fwhl-state ' . ( $s['enabled'] ? 'fwhl-on' : 'fwhl-off' ) . '">' . esc_html( $s['enabled'] ? __( 'The wheel is on', 'fairwhirl' ) : __( 'The wheel is off', 'fairwhirl' ) ) . '</span>';
		echo '</div>';
		echo '<p class="description fwhl-legal-short">' . esc_html__( 'You are responsible for the promotion rules where you sell (for example licences for discounts or chance-based promotions). Where chance is a problem, choose "Same reward for everyone".', 'fairwhirl' ) . '</p>';
		echo '</div>';

		echo '<aside class="fwhl-quick-side"><div class="fwhl-live"><div class="fwhl-live-head"><h2>' . esc_html__( 'Live preview', 'fairwhirl' ) . '</h2><span class="fwhl-device"><button type="button" class="button button-small fwhl-dev-on" data-device="desktop">' . esc_html__( 'Computer', 'fairwhirl' ) . '</button><button type="button" class="button button-small" data-device="phone">' . esc_html__( 'Phone', 'fairwhirl' ) . '</button></span></div>';
		echo '<div class="fwhl-frame" data-device="desktop"><iframe title="' . esc_attr__( 'Preview of the wheel on your store', 'fairwhirl' ) . '" loading="lazy" tabindex="-1"></iframe></div>';
		echo '<p class="description">' . esc_html__( 'The preview follows your choices before you save. It is your real store with the popup open, and it is not counted in your stats.', 'fairwhirl' ) . '</p></div></aside>';
		echo '</div>';
	}

	/**
	 * Wheel tab: on/off, mode, slices, design.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_wheel( $s ) {
		$given    = Fairwhirl_DB::given_counts();
		$types    = array(
			'percent' => __( 'Percent off', 'fairwhirl' ),
			'fixed'   => __( 'Amount off', 'fairwhirl' ),
			'ship'    => __( 'Free shipping', 'fairwhirl' ),
			'none'    => __( 'No discount', 'fairwhirl' ),
		);
		$currency = get_woocommerce_currency();
		echo '<div class="fwhl-legal"><strong>' . esc_html__( 'Before you start:', 'fairwhirl' ) . '</strong> ';
		echo esc_html__( 'You are responsible for the promotion rules where you sell. Some places need a licence or approval for online discounts or chance-based promotions (for example a Saudi Ministry of Commerce licence, discount approval in the UAE, and strict rules in Italy and Belgium). Where chance-based promotions are a problem, use "Same reward for everyone". This plugin does not make your promotion legally compliant on its own.', 'fairwhirl' );
		echo '</div>';

		echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Status', 'fairwhirl' ) . '</th><td>';
		self::check( 'fairwhirl[enabled]', $s['enabled'], __( 'Show the wheel on the store', 'fairwhirl' ), __( 'While this is off, only shop managers see it, through "Preview on the store".', 'fairwhirl' ) );
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'How results are picked', 'fairwhirl' ) . '</th><td><fieldset>';
		printf( '<label class="fwhl-radio"><input type="radio" name="fairwhirl[mode]" value="chance"%1$s> %2$s</label>', checked( $s['mode'], 'chance', false ), esc_html__( 'By chance: each slice has its own chance (they must add up to 100%)', 'fairwhirl' ) );
		printf( '<label class="fwhl-radio"><input type="radio" name="fairwhirl[mode]" value="same"%1$s> %2$s</label>', checked( $s['mode'], 'same', false ), esc_html__( 'Same reward for everyone: the wheel shows one reward on every slice and reveals it (no chance involved)', 'fairwhirl' ) );
		echo '<p class="description">' . esc_html__( 'Results are always picked on your server with a secure random number. The browser only animates to the result, so nobody can pick their own slice.', 'fairwhirl' ) . '</p>';
		echo '</fieldset></td></tr></table>';

		echo '<div class="fwhl-wheel-editor"><div class="fwhl-slices-wrap">';
		echo '<h2>' . esc_html__( 'Slices', 'fairwhirl' ) . '</h2>';
		/* translators: %d: maximum number of slices */
		echo '<p class="description">' . esc_html( sprintf( __( '2 to %d slices. Every slice must be a real offer: a slice with 0%% chance is hidden from the wheel. Stock is how many more codes a reward can give from now (0 = no limit): when it runs out the slice shows as "Gone" and its chance is shared among the others. Change the number to start the count again.', 'fairwhirl' ), Fairwhirl_Options::MAX_SLICES ) ) . '</p>';
		echo '<table class="widefat fwhl-slices"><thead><tr>';
		$heads = array( '', __( 'Colour', 'fairwhirl' ), __( 'Label on the wheel', 'fairwhirl' ), __( 'Reward', 'fairwhirl' ), __( 'Amount', 'fairwhirl' ), __( 'Chance %', 'fairwhirl' ), __( 'Stock', 'fairwhirl' ), __( 'Code valid (hours)', 'fairwhirl' ), __( 'Min. spend', 'fairwhirl' ), __( 'Not on sale items', 'fairwhirl' ), '' );
		foreach ( $heads as $i => $h ) {
			echo '<th scope="col"' . ( 0 === $i ? ' class="fwhl-same-cell"' : ( $i >= 6 && $i <= 9 ? ' class="fwhl-adv"' : '' ) ) . '>' . esc_html( 0 === $i ? __( 'Reward for all', 'fairwhirl' ) : $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( array_values( $s['slices'] ) as $i => $slice ) {
			$n = 'fairwhirl[slices][' . $i . ']';
			echo '<tr class="fwhl-slice">';
			printf( '<td class="fwhl-same-cell"><input type="radio" name="fairwhirl[same_id]" value="%1$s" aria-label="%2$s"%3$s></td>', esc_attr( $slice['id'] ), esc_attr__( 'Use for everyone', 'fairwhirl' ), checked( $s['same_id'], $slice['id'], false ) );
			printf( '<td><input type="hidden" name="%1$s[id]" value="%2$s"><input type="color" name="%1$s[color]" value="%3$s" aria-label="%4$s"></td>', esc_attr( $n ), esc_attr( $slice['id'] ), esc_attr( $slice['color'] ), esc_attr__( 'Colour', 'fairwhirl' ) );
			printf( '<td><input type="text" name="%1$s[label]" value="%2$s" maxlength="30" class="fwhl-label" aria-label="%3$s"></td>', esc_attr( $n ), esc_attr( $slice['label'] ), esc_attr__( 'Label on the wheel', 'fairwhirl' ) );
			echo '<td><select name="' . esc_attr( $n ) . '[type]" class="fwhl-type" aria-label="' . esc_attr__( 'Reward', 'fairwhirl' ) . '">';
			foreach ( $types as $k => $label ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $k ), selected( $slice['type'], $k, false ), esc_html( $label ) );
			}
			echo '</select></td>';
			printf( '<td><input type="number" name="%1$s[amount]" value="%2$s" step="0.01" min="0" class="small-text fwhl-amount" aria-label="%3$s"></td>', esc_attr( $n ), esc_attr( (string) $slice['amount'] ), esc_attr__( 'Amount (percent, or store currency)', 'fairwhirl' ) );
			printf( '<td><input type="number" name="%1$s[chance]" value="%2$s" step="0.01" min="0" max="100" class="small-text fwhl-chance" aria-label="%3$s"></td>', esc_attr( $n ), esc_attr( (string) $slice['chance'] ), esc_attr__( 'Chance %', 'fairwhirl' ) );
			$g = isset( $given[ $slice['id'] ] ) ? $given[ $slice['id'] ] : 0;
			/* translators: %d: number of codes given so far */
			printf( '<td class="fwhl-adv"><input type="number" name="%1$s[stock]" value="%2$s" step="1" min="0" class="small-text" aria-label="%3$s"><span class="fwhl-given">%4$s</span></td>', esc_attr( $n ), esc_attr( (string) $slice['stock'] ), esc_attr__( 'Stock', 'fairwhirl' ), esc_html( sprintf( __( '%d given', 'fairwhirl' ), $g ) ) );
			printf( '<td class="fwhl-adv"><input type="number" name="%1$s[expiry_hours]" value="%2$s" step="1" min="1" class="small-text" aria-label="%3$s"></td>', esc_attr( $n ), esc_attr( (string) $slice['expiry_hours'] ), esc_attr__( 'Code valid (hours)', 'fairwhirl' ) );
			printf( '<td class="fwhl-adv"><input type="number" name="%1$s[min_spend]" value="%2$s" step="0.01" min="0" class="small-text" aria-label="%3$s"></td>', esc_attr( $n ), esc_attr( (string) $slice['min_spend'] ), esc_attr__( 'Minimum spend', 'fairwhirl' ) );
			printf( '<td class="fwhl-adv"><input type="checkbox" name="%1$s[exclude_sale]" value="1" aria-label="%2$s"%3$s></td>', esc_attr( $n ), esc_attr__( 'Not on sale items', 'fairwhirl' ), checked( ! empty( $slice['exclude_sale'] ), true, false ) );
			echo '<td><button type="button" class="button-link fwhl-remove">' . esc_html__( 'Remove', 'fairwhirl' ) . '</button></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		/* translators: %s: currency code */
		echo '<p><button type="button" class="button fwhl-add">' . esc_html__( 'Add a slice', 'fairwhirl' ) . '</button> <button type="button" class="button fwhl-equal">' . esc_html__( 'Make chances equal', 'fairwhirl' ) . '</button> <label class="fwhl-more"><input type="checkbox" class="fwhl-more-toggle"> ' . esc_html__( 'Show stock limits, code life and minimum spend', 'fairwhirl' ) . '</label> <strong class="fwhl-total" aria-live="polite"></strong></p><p class="description">' . esc_html( sprintf( __( 'Amounts: percent for "Percent off", %s for "Amount off". In "Same reward" mode, the round button picks the reward.', 'fairwhirl' ), $currency ) ) . '</p>';
		echo '</div><div class="fwhl-preview-box"><h2>' . esc_html__( 'Preview', 'fairwhirl' ) . '</h2><div class="fwhl-admin-wheel" aria-hidden="true"></div><p class="description">' . esc_html__( 'A sketch of the slices, colours and wheel style. Save, then use "Preview on the store" for the real popup.', 'fairwhirl' ) . '</p></div></div>';

		$g = $s['design'];
		echo '<h2>' . esc_html__( 'Design', 'fairwhirl' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="fwhl-preset">' . esc_html__( 'Popup template', 'fairwhirl' ) . '</label></th><td><select id="fwhl-preset" name="fairwhirl[design][preset]">';
		foreach ( Fairwhirl_Options::presets() as $key => $p ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $g['preset'], $key, false ), esc_html( $p['label'] ) );
		}
		echo '</select> <button type="button" class="button fwhl-apply-preset">' . esc_html__( 'Apply its colours', 'fairwhirl' ) . '</button></td></tr>';
		echo '<tr><th scope="row"><label for="fwhl-wheel">' . esc_html__( 'Wheel style', 'fairwhirl' ) . '</label></th><td><select id="fwhl-wheel" name="fairwhirl[design][wheel]">';
		foreach ( Fairwhirl_Options::wheels() as $key => $w ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $g['wheel'], $key, false ), esc_html( $w['label'] ) );
		}
		echo '</select> <button type="button" class="button fwhl-apply-wheel">' . esc_html__( 'Apply its slice colours', 'fairwhirl' ) . '</button><p class="description">' . esc_html__( 'Any wheel style works with any popup template.', 'fairwhirl' ) . '</p></td></tr>';
		$colors = array(
			'button'      => __( 'Button', 'fairwhirl' ),
			'button_text' => __( 'Button text', 'fairwhirl' ),
			'bg'          => __( 'Popup background', 'fairwhirl' ),
			'text'        => __( 'Popup text', 'fairwhirl' ),
			'panel'       => __( 'Area behind the wheel', 'fairwhirl' ),
			'ink'         => __( 'Accent: highlights, pointer and bar', 'fairwhirl' ),
			'slice_text'  => __( 'Text on slices', 'fairwhirl' ),
		);
		echo '<tr><th scope="row">' . esc_html__( 'Colours', 'fairwhirl' ) . '</th><td class="fwhl-colors">';
		foreach ( $colors as $k => $label ) {
			printf( '<label><input type="color" name="fairwhirl[design][%1$s]" value="%2$s" data-key="%1$s"> %3$s</label>', esc_attr( $k ), esc_attr( $g[ $k ] ), esc_html( $label ) );
		}
		echo '<br>';
		self::check( 'fairwhirl[design][slice_auto]', $g['slice_auto'], __( 'Pick dark or light slice text automatically, so it is always readable', 'fairwhirl' ) );
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Layout and font', 'fairwhirl' ) . '</th><td><p><label for="fwhl-side">' . esc_html__( 'Wheel on the', 'fairwhirl' ) . '</label> <select id="fwhl-side" name="fairwhirl[design][side]">';
		printf( '<option value="left"%1$s>%2$s</option><option value="right"%3$s>%4$s</option>', selected( $g['side'], 'left', false ), esc_html_x( 'left', 'side of the popup', 'fairwhirl' ), selected( $g['side'], 'right', false ), esc_html_x( 'right', 'side of the popup', 'fairwhirl' ) );
		echo '</select> <span class="description">' . esc_html__( 'For Aurora, Maison, Neon and Pop. Halo keeps the wheel at the bottom and Clay at the top.', 'fairwhirl' ) . '</span></p>';
		echo '<p><label for="fwhl-font">' . esc_html__( 'Font', 'fairwhirl' ) . '</label> <select id="fwhl-font" name="fairwhirl[design][font]">';
		printf( '<option value="template"%1$s>%2$s</option><option value="theme"%3$s>%4$s</option>', selected( $g['font'], 'template', false ), esc_html__( 'The template\'s own font', 'fairwhirl' ), selected( $g['font'], 'theme', false ), esc_html__( 'My theme\'s font', 'fairwhirl' ) );
		echo '</select> <span class="description">' . esc_html__( 'Template fonts are ones already on the visitor\'s device. Nothing is downloaded.', 'fairwhirl' ) . '</span></p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Shape and background', 'fairwhirl' ) . '</th><td class="fwhl-inline">';
		echo '<label>' . esc_html__( 'Rounded corners', 'fairwhirl' ) . ' ';
		self::number( 'fairwhirl[design][radius]', $g['radius'], '1', '0', '48' );
		echo ' px</label> <label>' . esc_html__( 'Darken the page', 'fairwhirl' ) . ' ';
		self::number( 'fairwhirl[design][overlay]', $g['overlay'], '5', '0', '90' );
		echo ' %</label><br>';
		self::check( 'fairwhirl[design][blur]', $g['blur'], __( 'Blur the page behind the popup', 'fairwhirl' ) );
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Effects', 'fairwhirl' ) . '</th><td class="fwhl-inline">';
		self::check( 'fairwhirl[design][lights]', $g['lights'], __( 'Lights on the wheel rim (Neon and Pop wheels)', 'fairwhirl' ) );
		self::check( 'fairwhirl[design][confetti]', $g['confetti'], __( 'Confetti when a code appears', 'fairwhirl' ) );
		echo '<label>' . esc_html__( 'The spin takes', 'fairwhirl' ) . ' ';
		self::number( 'fairwhirl[design][spin_secs]', $g['spin_secs'], '1', '2', '10' );
		echo ' ' . esc_html__( 'seconds', 'fairwhirl' ) . '</label><p class="description">' . esc_html__( 'Visitors who ask their device for less motion get the result without the spin, the lights or the confetti.', 'fairwhirl' ) . '</p></td></tr>';
		$logo = $g['logo_id'] ? wp_get_attachment_image_url( $g['logo_id'], 'thumbnail' ) : '';
		echo '<tr><th scope="row">' . esc_html__( 'Logo in the centre', 'fairwhirl' ) . '</th><td><input type="hidden" name="fairwhirl[design][logo_id]" value="' . esc_attr( (string) $g['logo_id'] ) . '" class="fwhl-logo-id">';
		echo '<img class="fwhl-logo-img" src="' . esc_url( $logo ? $logo : '' ) . '" alt=""' . ( $logo ? '' : ' hidden' ) . '> ';
		echo '<button type="button" class="button fwhl-logo-pick">' . esc_html__( 'Choose image', 'fairwhirl' ) . '</button> <button type="button" class="button-link fwhl-logo-clear"' . ( $logo ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'fairwhirl' ) . '</button></td></tr>';
		echo '</table>';
	}

	/**
	 * Texts tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_texts( $s ) {
		$t      = $s['texts'];
		$fields = array(
			'badge'     => __( 'Small label above the heading', 'fairwhirl' ),
			'heading'   => __( 'Heading', 'fairwhirl' ),
			'text'      => __( 'Text under the heading', 'fairwhirl' ),
			'same_text' => __( 'Text in "Same reward" mode', 'fairwhirl' ),
			'button'    => __( 'Spin button', 'fairwhirl' ),
			'email'     => __( 'Email field', 'fairwhirl' ),
			'name'      => __( 'Name field', 'fairwhirl' ),
			'consent'   => __( 'Marketing box', 'fairwhirl' ),
			'teaser'    => __( 'Small tab', 'fairwhirl' ),
			'no_thanks' => __( 'Close link', 'fairwhirl' ),
			'continue'  => __( 'Button after the spin', 'fairwhirl' ),
			'none_text' => __( 'Message for a "No discount" slice', 'fairwhirl' ),
		);
		echo '<p class="description fwhl-intro">' . esc_html__( 'Keep the wording plain and honest: say what the code gives ("Your code: 10% off") and promise nothing more. Empty fields go back to the default text, which follows the site language.', 'fairwhirl' ) . '</p>';
		echo '<table class="form-table" role="presentation">';
		$hints = array(
			'heading' => __( 'Put *stars* around the words to highlight, for example: Spin for a *discount code*', 'fairwhirl' ),
			'text'    => __( 'If the wheel has a "No discount" slice, the default line is shortened so it stays true.', 'fairwhirl' ),
		);
		foreach ( $fields as $k => $label ) {
			printf( '<tr><th scope="row"><label for="fwhl-t-%1$s">%2$s</label></th><td><input type="text" class="large-text fwhl-text" id="fwhl-t-%1$s" name="fairwhirl[texts][%1$s]" value="%3$s" maxlength="160">%4$s</td></tr>', esc_attr( $k ), esc_html( $label ), esc_attr( $t[ $k ] ), isset( $hints[ $k ] ) ? '<p class="description">' . esc_html( $hints[ $k ] ) . '</p>' : '' );
		}
		printf( '<tr><th scope="row"><label for="fwhl-t-rules">%1$s</label></th><td><textarea id="fwhl-t-rules" class="large-text" rows="4" name="fairwhirl[texts][rules_extra]" maxlength="1000">%2$s</textarea><p class="description">%3$s</p></td></tr>', esc_html__( 'Your rules', 'fairwhirl' ), esc_textarea( $t['rules_extra'] ), esc_html__( 'Shown under the odds table: who runs the promotion, the end date, a licence number if you have one, and any other terms. Plain text.', 'fairwhirl' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Form', 'fairwhirl' ) . '</th><td>';
		self::check( 'fairwhirl[form][consent_field]', $s['form']['consent_field'], __( 'Show the marketing box (unticked, never required)', 'fairwhirl' ), __( 'The email is always needed to lock the code to the visitor. Marketing permission is separate and optional, with the wording saved next to each lead.', 'fairwhirl' ) );
		self::check( 'fairwhirl[form][name_field]', $s['form']['name_field'], __( 'Ask for a first name (optional field)', 'fairwhirl' ) );
		self::check( 'fairwhirl[form][odds_link]', $s['form']['odds_link'], __( 'Show the "See odds and rules" link', 'fairwhirl' ) );
		self::check( 'fairwhirl[form][badge_field]', $s['form']['badge_field'], __( 'Show the small label above the heading', 'fairwhirl' ) );
		echo '</td></tr></table>';
	}

	/**
	 * Display tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_display( $s ) {
		$d = $s['display'];
		echo '<h2>' . esc_html__( 'When it opens', 'fairwhirl' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="fwhl-delay">' . esc_html__( 'After a delay', 'fairwhirl' ) . '</label></th><td>';
		self::number( 'fairwhirl[display][delay]', $d['delay'], '1', '0', '600', 'fwhl-delay' );
		echo ' ' . esc_html__( 'seconds (0 = off)', 'fairwhirl' ) . '</td></tr>';
		echo '<tr><th scope="row"><label for="fwhl-scroll">' . esc_html__( 'After scrolling', 'fairwhirl' ) . '</label></th><td>';
		self::number( 'fairwhirl[display][scroll]', $d['scroll'], '1', '0', '100', 'fwhl-scroll' );
		echo ' ' . esc_html__( '% of the page (0 = off)', 'fairwhirl' ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Exit intent', 'fairwhirl' ) . '</th><td>';
		self::check( 'fairwhirl[display][exit]', $d['exit'], __( 'Open when the visitor is about to leave (mouse to the top on computers; a quick scroll back up on phones in popup mode)', 'fairwhirl' ) );
		echo '<p class="description">' . esc_html__( 'Whichever comes first opens the wheel, once per visit. Buttons and links with the class fairwhirl-open, links to #fairwhirl, and the [fairwhirl] shortcode always open it.', 'fairwhirl' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'On phones', 'fairwhirl' ) . '</th><td><fieldset>';
		printf( '<label class="fwhl-radio"><input type="radio" name="fairwhirl[display][mobile]" value="tab"%1$s> %2$s</label>', checked( $d['mobile'], 'tab', false ), esc_html__( 'Small tab only; the wheel opens when tapped (recommended: Google treats popups that cover the page on phones as intrusive)', 'fairwhirl' ) );
		printf( '<label class="fwhl-radio"><input type="radio" name="fairwhirl[display][mobile]" value="popup"%1$s> %2$s</label>', checked( $d['mobile'], 'popup', false ), esc_html__( 'Open automatically with the triggers above, as a bottom sheet', 'fairwhirl' ) );
		echo '</fieldset></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Small tab on computers', 'fairwhirl' ) . '</th><td>';
		self::check( 'fairwhirl[display][teaser_desktop]', $d['teaser_desktop'], __( 'Show the small tab on computers too', 'fairwhirl' ) );
		echo '<label for="fwhl-side">' . esc_html__( 'Side', 'fairwhirl' ) . '</label> <select id="fwhl-side" name="fairwhirl[display][teaser_side]"><option value="left"' . selected( $d['teaser_side'], 'left', false ) . '>' . esc_html__( 'Bottom left', 'fairwhirl' ) . '</option><option value="right"' . selected( $d['teaser_side'], 'right', false ) . '>' . esc_html__( 'Bottom right', 'fairwhirl' ) . '</option></select></td></tr>';
		echo '<tr><th scope="row"><label for="fwhl-close">' . esc_html__( 'After closing', 'fairwhirl' ) . '</label></th><td>';
		self::number( 'fairwhirl[display][close_days]', $d['close_days'], '1', '0', '365', 'fwhl-close' );
		echo ' ' . esc_html__( 'days before it opens by itself again (the tab stays, unless hidden)', 'fairwhirl' ) . '</td></tr>';
		echo '</table>';

		echo '<h2>' . esc_html__( 'Where', 'fairwhirl' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="fwhl-dev">' . esc_html__( 'Devices', 'fairwhirl' ) . '</label></th><td><select id="fwhl-dev" name="fairwhirl[display][devices]">';
		foreach ( array( 'all' => __( 'Phones and computers', 'fairwhirl' ), 'desktop' => __( 'Computers only', 'fairwhirl' ), 'mobile' => __( 'Phones only', 'fairwhirl' ) ) as $k => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $k ), selected( $d['devices'], $k, false ), esc_html( $label ) );
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row"><label for="fwhl-show">' . esc_html__( 'Pages', 'fairwhirl' ) . '</label></th><td><select id="fwhl-show" name="fairwhirl[display][show_on]">';
		$show_on = array(
			'all'     => __( 'Every page', 'fairwhirl' ),
			'include' => __( 'Only these pages', 'fairwhirl' ),
			'exclude' => __( 'Every page except these', 'fairwhirl' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Option labels, not a query.
		);
		foreach ( $show_on as $k => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $k ), selected( $d['show_on'], $k, false ), esc_html( $label ) );
		}
		echo '</select> <input type="text" class="regular-text" name="fairwhirl[display][pages]" value="' . esc_attr( implode( ',', $d['pages'] ) ) . '" aria-label="' . esc_attr__( 'Page, post or product IDs', 'fairwhirl' ) . '" placeholder="12, 40, 87">';
		echo '<p class="description">' . esc_html__( 'Page, post or product IDs, separated by commas (the shop page counts as its page ID).', 'fairwhirl' ) . '</p>';
		self::check( 'fairwhirl[display][hide_cart]', $d['hide_cart'], __( 'Not on the cart page', 'fairwhirl' ) );
		self::check( 'fairwhirl[display][hide_checkout]', $d['hide_checkout'], __( 'Not on the checkout page', 'fairwhirl' ) );
		self::check( 'fairwhirl[display][hide_account]', $d['hide_account'], __( 'Not on My account pages', 'fairwhirl' ) );
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Visitors', 'fairwhirl' ) . '</th><td>';
		self::check( 'fairwhirl[display][hide_logged_in]', $d['hide_logged_in'], __( 'Not for logged-in users', 'fairwhirl' ) );
		self::check( 'fairwhirl[display][hide_customers]', $d['hide_customers'], __( 'Not for logged-in customers who have already bought', 'fairwhirl' ) );
		echo '<label for="fwhl-min">' . esc_html__( 'Only when the cart is at least', 'fairwhirl' ) . '</label> ';
		self::number( 'fairwhirl[display][min_cart]', $d['min_cart'], '0.01', '0', '', 'fwhl-min' );
		echo ' ' . esc_html( get_woocommerce_currency() ) . ' ' . esc_html__( '(0 = always)', 'fairwhirl' ) . '</td></tr>';
		echo '</table>';

		echo '<h2>' . esc_html__( 'Reminder bar', 'fairwhirl' ) . '</h2><table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'After the spin', 'fairwhirl' ) . '</th><td>';
		self::check( 'fairwhirl[display][bar]', $d['bar'], __( 'Show a slim bar with the code and a countdown until it is used or expires (not on checkout)', 'fairwhirl' ) );
		echo '<select name="fairwhirl[display][bar_side]" aria-label="' . esc_attr__( 'Bar position', 'fairwhirl' ) . '"><option value="bottom"' . selected( $d['bar_side'], 'bottom', false ) . '>' . esc_html__( 'Bottom', 'fairwhirl' ) . '</option><option value="top"' . selected( $d['bar_side'], 'top', false ) . '>' . esc_html__( 'Top', 'fairwhirl' ) . '</option></select>';
		echo '</td></tr></table>';
	}

	/**
	 * Codes and protection tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_coupons( $s ) {
		$c = $s['coupons'];
		$l = $s['limits'];
		echo '<h2>' . esc_html__( 'Coupon codes', 'fairwhirl' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="fwhl-prefix">' . esc_html__( 'Code prefix', 'fairwhirl' ) . '</label></th><td><input type="text" id="fwhl-prefix" name="fairwhirl[coupons][prefix]" value="' . esc_attr( $c['prefix'] ) . '" maxlength="8" class="small-text"> <span class="description">' . esc_html__( 'Letters and numbers. Codes look like PREFIX-7KQ2-M9XA.', 'fairwhirl' ) . '</span></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Each code', 'fairwhirl' ) . '</th><td><p>' . esc_html__( 'Is a normal WooCommerce coupon, unique to one spin, usable once, with the expiry, minimum spend and sale rule of its slice. It is added to the visitor\'s cart automatically (block and classic cart and checkout).', 'fairwhirl' ) . '</p>';
		self::check( 'fairwhirl[coupons][lock_email]', $c['lock_email'], __( 'Lock each code to the email address entered (WooCommerce checks the billing email)', 'fairwhirl' ) );
		self::check( 'fairwhirl[coupons][send_email]', $c['send_email'], __( 'Also email the code to the visitor (uses your WooCommerce email design)', 'fairwhirl' ), __( 'The code is always shown on screen and saved in the cart, so this is optional.', 'fairwhirl' ) );
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="fwhl-clean">' . esc_html__( 'Tidy up', 'fairwhirl' ) . '</label></th><td>' . esc_html__( 'Delete unused codes', 'fairwhirl' ) . ' ';
		self::number( 'fairwhirl[coupons][cleanup_days]', $c['cleanup_days'], '1', '0', '3650', 'fwhl-clean' );
		echo ' ' . esc_html__( 'days after they expire (0 = keep them)', 'fairwhirl' ) . '</td></tr></table>';

		echo '<h2>' . esc_html__( 'Protection against repeat spins', 'fairwhirl' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="fwhl-repeat">' . esc_html__( 'One spin per email', 'fairwhirl' ) . '</label></th><td>' . esc_html__( 'The same email can spin again after', 'fairwhirl' ) . ' ';
		self::number( 'fairwhirl[limits][repeat_days]', $l['repeat_days'], '1', '0', '3650', 'fwhl-repeat' );
		echo ' ' . esc_html__( 'days (0 = never)', 'fairwhirl' ) . '<p class="description">' . esc_html__( 'Addresses are compared without dots and +tags for Gmail, and without +tags for others, so name+1@ and n.a.m.e@ count as the same person.', 'fairwhirl' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'More checks', 'fairwhirl' ) . '</th><td>';
		self::check( 'fairwhirl[limits][device]', $l['device'], __( 'One spin per browser too (a random ID kept in the browser)', 'fairwhirl' ) );
		self::check( 'fairwhirl[limits][disposable]', $l['disposable'], __( 'Refuse throwaway email services (about 100 known domains)', 'fairwhirl' ) );
		echo '<label for="fwhl-rate">' . esc_html__( 'Spins allowed per internet connection per hour', 'fairwhirl' ) . '</label> ';
		self::number( 'fairwhirl[limits][ip_hourly]', $l['ip_hourly'], '1', '0', '1000', 'fwhl-rate' );
		echo ' ' . esc_html__( '(0 = no limit; the address is only kept in memory for an hour, as a one-way code)', 'fairwhirl' ) . '</td></tr></table>';

		echo '<h2>' . esc_html__( 'Privacy and data', 'fairwhirl' ) . '</h2><table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Leads', 'fairwhirl' ) . '</th><td>';
		self::check( 'fairwhirl[limits][store_ip]', $l['store_ip'], __( 'Save a one-way code of the IP address with each lead (off by default)', 'fairwhirl' ) );
		echo '<label for="fwhl-ret">' . esc_html__( 'Delete leads older than', 'fairwhirl' ) . '</label> ';
		self::number( 'fairwhirl[limits][retention]', $l['retention'], '1', '0', '120', 'fwhl-ret' );
		echo ' ' . esc_html__( 'months (0 = keep)', 'fairwhirl' ) . '<p class="description">' . esc_html__( 'Leads are stored only in your own database. WordPress\'s Export and Erase Personal Data tools include them. Nothing is sent to other services.', 'fairwhirl' ) . '</p>';
		self::check( 'fairwhirl[limits][delete_data]', $l['delete_data'], __( 'When the plugin is deleted, also delete its leads, stats, settings and unused codes', 'fairwhirl' ) );
		echo '</td></tr></table>';
	}

	/**
	 * Leads tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_leads( $s ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Search and paging on a read-only list.
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$consent = ! empty( $_GET['consent'] );
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$per                   = 50;
		list( $rows, $total ) = Fairwhirl_DB::list_leads( $search, $per, ( $paged - 1 ) * $per, $consent );

		echo '<form method="get" class="fwhl-leads-search"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="leads">';
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" aria-label="' . esc_attr__( 'Search leads', 'fairwhirl' ) . '" placeholder="' . esc_attr__( 'Email, name or code', 'fairwhirl' ) . '"> ';
		echo '<label><input type="checkbox" name="consent" value="1"' . checked( $consent, true, false ) . '> ' . esc_html__( 'Only people who agreed to offers', 'fairwhirl' ) . '</label> ';
		echo '<button class="button">' . esc_html__( 'Filter', 'fairwhirl' ) . '</button> ';
		$export = wp_nonce_url( admin_url( 'admin-post.php?action=fairwhirl_export' ), 'fairwhirl_export' );
		echo '<a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Export all (CSV)', 'fairwhirl' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( add_query_arg( 'consent', '1', $export ) ) . '">' . esc_html__( 'Export people who agreed to offers (CSV)', 'fairwhirl' ) . '</a>';
		echo '</form>';

		/* translators: %d: number of leads */
		echo '<p>' . esc_html( sprintf( _n( '%d lead', '%d leads', $total, 'fairwhirl' ), $total ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fwhl-leads-form">';
		wp_nonce_field( 'fairwhirl_leads' );
		echo '<input type="hidden" name="action" value="fairwhirl_leads">';
		echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" class="fwhl-all" aria-label="' . esc_attr__( 'Select all', 'fairwhirl' ) . '"></td>';
		foreach ( array( __( 'Date', 'fairwhirl' ), __( 'Email', 'fairwhirl' ), __( 'Name', 'fairwhirl' ), __( 'Offers OK', 'fairwhirl' ), __( 'Reward', 'fairwhirl' ), __( 'Code', 'fairwhirl' ), __( 'Status', 'fairwhirl' ) ) as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="8">' . esc_html__( 'No leads yet.', 'fairwhirl' ) . '</td></tr>';
		}
		foreach ( $rows as $r ) {
			echo '<tr><th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="' . esc_attr( $r['id'] ) . '" aria-label="' . esc_attr( $r['email'] ) . '"></th>';
			echo '<td>' . esc_html( get_date_from_gmt( $r['created'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . '</td>';
			echo '<td>' . esc_html( $r['email'] ) . '</td><td>' . esc_html( $r['name'] ) . '</td>';
			echo '<td>' . ( $r['consent'] ? esc_html__( 'Yes', 'fairwhirl' ) : esc_html__( 'No', 'fairwhirl' ) ) . '</td>';
			echo '<td>' . esc_html( $r['slice_label'] ) . '</td><td><code>' . esc_html( $r['coupon_code'] ) . '</code></td><td>' . wp_kses_post( self::status( $r ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $rows ) {
			echo '<p><button class="button fwhl-delete" name="do" value="delete">' . esc_html__( 'Delete selected', 'fairwhirl' ) . '</button></p>';
		}
		echo '</form>';
		$pages = (int) ceil( $total / $per );
		if ( $pages > 1 ) {
			echo '<p class="fwhl-pages">';
			for ( $i = 1; $i <= $pages; $i++ ) {
				$args = array( 'paged' => $i );
				if ( '' !== $search ) {
					$args['s'] = $search;
				}
				if ( $consent ) {
					$args['consent'] = 1;
				}
				printf( $i === $paged ? '<strong>%2$d</strong> ' : '<a href="%1$s">%2$d</a> ', esc_url( self::url( 'leads', $args ) ), (int) $i );
			}
			echo '</p>';
		}
	}

	/**
	 * Code status for a lead.
	 *
	 * @param array $r Lead row.
	 * @return string HTML.
	 */
	private static function status( $r ) {
		if ( '' === $r['coupon_code'] ) {
			return esc_html__( 'No code', 'fairwhirl' );
		}
		if ( $r['order_id'] ) {
			$order = wc_get_order( (int) $r['order_id'] );
			$link  = $order ? $order->get_edit_order_url() : '';
			/* translators: %s: order number */
			$text = sprintf( __( 'Used in order #%s', 'fairwhirl' ), $order ? $order->get_order_number() : $r['order_id'] );
			return $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $text ) . '</a>' : esc_html( $text );
		}
		if ( $r['expires'] && strtotime( $r['expires'] . ' UTC' ) < time() ) {
			return esc_html__( 'Expired', 'fairwhirl' );
		}
		return esc_html__( 'Not used yet', 'fairwhirl' );
	}

	/**
	 * Delete selected leads.
	 */
	public static function leads_action() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fairwhirl' ), 403 );
		}
		check_admin_referer( 'fairwhirl_leads' );
		$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : array();
		if ( isset( $_POST['do'] ) && 'delete' === $_POST['do'] && $ids ) {
			Fairwhirl_Privacy::forget( Fairwhirl_DB::leads_by_ids( $ids ) );
			/* translators: %d: number of leads */
			self::flash( array( array( 'success', sprintf( _n( '%d lead deleted.', '%d leads deleted.', count( $ids ), 'fairwhirl' ), count( $ids ) ) ) ) );
		}
		wp_safe_redirect( self::url( 'leads' ) );
		exit;
	}

	/**
	 * A CSV cell, protected against spreadsheet formulas.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	private static function csv_cell( $v ) {
		$v = (string) $v;
		if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$v = "'" . $v;
		}
		return '"' . str_replace( '"', '""', $v ) . '"';
	}

	/**
	 * CSV export of leads.
	 */
	public static function export() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fairwhirl' ), 403 );
		}
		check_admin_referer( 'fairwhirl_export' );
		$consent = ! empty( $_GET['consent'] );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=fairwhirl-leads-' . gmdate( 'Y-m-d' ) . '.csv' );
		$cols = array( 'created_utc', 'email', 'name', 'marketing_consent', 'consent_text', 'reward', 'coupon_code', 'expires_utc', 'order_id', 'used_utc' );
		$out  = "\xEF\xBB\xBF" . implode( ',', array_map( array( __CLASS__, 'csv_cell' ), $cols ) ) . "\r\n";
		$page = 0;
		do {
			list( $rows ) = Fairwhirl_DB::list_leads( '', 500, $page * 500, $consent );
			foreach ( $rows as $r ) {
				$line = array( $r['created'], $r['email'], $r['name'], $r['consent'] ? 'yes' : 'no', $r['consent_text'], $r['slice_label'], $r['coupon_code'], $r['expires'], $r['order_id'] ? $r['order_id'] : '', $r['used_at'] );
				$out .= implode( ',', array_map( array( __CLASS__, 'csv_cell' ), $line ) ) . "\r\n";
			}
			++$page;
		} while ( count( $rows ) === 500 );
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file download, every cell quoted by csv_cell().
		exit;
	}

	/**
	 * Reset stats.
	 */
	public static function reset_stats() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fairwhirl' ), 403 );
		}
		check_admin_referer( 'fairwhirl_reset_stats' );
		Fairwhirl_DB::reset_stats();
		self::flash( array( array( 'success', __( 'Stats reset.', 'fairwhirl' ) ) ) );
		wp_safe_redirect( self::url( 'stats' ) );
		exit;
	}

	/**
	 * Stats tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_stats( $s ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only range filter.
		$range  = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30';
		$ranges = array(
			'7'   => __( 'Last 7 days', 'fairwhirl' ),
			'30'  => __( 'Last 30 days', 'fairwhirl' ),
			'90'  => __( 'Last 90 days', 'fairwhirl' ),
			'all' => __( 'All time', 'fairwhirl' ),
		);
		if ( ! isset( $ranges[ $range ] ) ) {
			$range = '30';
		}
		$days  = 'all' === $range ? 0 : (int) $range;
		$since = $days ? wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS ) : '';
		$rep   = Fairwhirl_DB::report( $since );
		$t     = $rep['totals'];
		$get   = static function ( $a, $k ) {
			return isset( $a[ $k ] ) ? (int) $a[ $k ] : 0;
		};
		echo '<p class="fwhl-ranges">';
		foreach ( $ranges as $k => $label ) {
			// Array keys that look like numbers are integers in PHP: compare as text.
			printf( (string) $k === $range ? '<strong>%2$s</strong> ' : '<a href="%1$s">%2$s</a> ', esc_url( self::url( 'stats', array( 'range' => $k ) ) ), esc_html( $label ) );
		}
		echo '</p>';
		$views  = $get( $t, 'view' );
		$spins  = $get( $t, 'spin' );
		$issued = $get( $t, 'issued' );
		$used   = $get( $t, 'used' );
		$pct    = static function ( $a, $b ) {
			return ( $b > 0 && $a <= $b ) ? ' (' . round( $a * 100 / $b ) . '%)' : '';
		};
		$cards  = array(
			array( number_format_i18n( $views ), __( 'Wheel opened', 'fairwhirl' ) ),
			array( number_format_i18n( $spins ) . $pct( $spins, $views ), __( 'Spins', 'fairwhirl' ) ),
			array( number_format_i18n( $issued ), __( 'Codes given', 'fairwhirl' ) ),
			array( number_format_i18n( $used ) . $pct( $used, $issued ), __( 'Codes used in orders', 'fairwhirl' ) ),
			array( html_entity_decode( wp_strip_all_tags( wc_price( $get( $t, 'revenue' ) / 100 ) ), ENT_QUOTES, 'UTF-8' ), __( 'Order totals with wheel codes', 'fairwhirl' ) ),
			array( html_entity_decode( wp_strip_all_tags( wc_price( $get( $t, 'discount' ) / 100 ) ), ENT_QUOTES, 'UTF-8' ), __( 'Discount given', 'fairwhirl' ) ),
		);
		echo '<div class="fwhl-kpis">';
		foreach ( $cards as $c ) {
			echo '<div class="fwhl-kpi"><b>' . esc_html( $c[0] ) . '</b><span>' . esc_html( $c[1] ) . '</span></div>';
		}
		echo '</div>';
		echo '<p class="description">' . esc_html__( 'Orders are counted once they are processing, completed or on hold. Free shipping savings are not part of "Discount given".', 'fairwhirl' ) . '</p>';

		// Daily chart.
		$n = $days ? $days : min( 90, max( 7, count( $rep['days'] ) ) );
		$w = 760;
		$h = 140;
		$max = 1;
		$series = array();
		for ( $i = $n - 1; $i >= 0; $i-- ) {
			$day      = wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$row      = isset( $rep['days'][ $day ] ) ? $rep['days'][ $day ] : array();
			$series[] = array( $day, $get( $row, 'spin' ), $get( $row, 'used' ) );
			$max      = max( $max, $get( $row, 'spin' ) );
		}
		$bw = $w / max( 1, count( $series ) );
		echo '<h2>' . esc_html__( 'Spins and codes used per day', 'fairwhirl' ) . '</h2>';
		if ( ! $spins && ! $used ) {
			echo '<p class="fwhl-empty">' . esc_html__( 'No spins in this period yet. The bars appear here after the first one.', 'fairwhirl' ) . '</p>';
		}
		echo '<svg class="fwhl-chart" viewBox="0 0 ' . esc_attr( (string) $w ) . ' ' . esc_attr( (string) ( $h + 4 ) ) . '" role="img" aria-label="' . esc_attr__( 'Spins and codes used per day', 'fairwhirl' ) . '">';
		foreach ( $series as $i => $p ) {
			$x  = $i * $bw;
			$sh = $p[1] / $max * $h;
			$uh = $p[2] / $max * $h;
			printf( '<rect x="%1$.1f" y="%2$.1f" width="%3$.1f" height="%4$.1f" fill="#c9cdd6"><title>%5$s</title></rect>', (float) $x + 1, (float) ( $h - $sh ), (float) max( 1, $bw - 2 ), (float) $sh, esc_html( $p[0] . ': ' . $p[1] . ' / ' . $p[2] ) );
			printf( '<rect x="%1$.1f" y="%2$.1f" width="%3$.1f" height="%4$.1f" fill="#6647f0"></rect>', (float) $x + 1, (float) ( $h - $uh ), (float) max( 1, $bw - 2 ), (float) $uh );
		}
		echo '</svg><p class="fwhl-legend"><span class="fwhl-key" style="background:#c9cdd6"></span>' . esc_html__( 'Spins', 'fairwhirl' ) . ' <span class="fwhl-key" style="background:#6647f0"></span>' . esc_html__( 'Codes used', 'fairwhirl' ) . '</p>';

		// Per slice.
		$given = Fairwhirl_DB::given_counts();
		echo '<h2>' . esc_html__( 'By slice', 'fairwhirl' ) . '</h2><table class="widefat striped fwhl-by-slice"><thead><tr>';
		foreach ( array( __( 'Slice', 'fairwhirl' ), __( 'Chance', 'fairwhirl' ), __( 'Spins landed', 'fairwhirl' ), __( 'Codes used', 'fairwhirl' ), __( 'Order totals', 'fairwhirl' ), __( 'Discount given', 'fairwhirl' ), __( 'Given / stock', 'fairwhirl' ) ) as $hd ) {
			echo '<th scope="col">' . esc_html( $hd ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $s['slices'] as $slice ) {
			$r = isset( $rep['slices'][ $slice['id'] ] ) ? $rep['slices'][ $slice['id'] ] : array();
			$g = isset( $given[ $slice['id'] ] ) ? $given[ $slice['id'] ] : 0;
			echo '<tr><td><span class="fwhl-key" style="background:' . esc_attr( $slice['color'] ) . '"></span>' . esc_html( $slice['label'] ) . '</td>';
			echo '<td>' . esc_html( 'same' === $s['mode'] ? '–' : $slice['chance'] . '%' ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( $get( $r, 'spin' ) ) ) . '</td><td>' . esc_html( number_format_i18n( $get( $r, 'used' ) ) ) . '</td>';
			echo '<td>' . wp_kses_post( wc_price( $get( $r, 'revenue' ) / 100 ) ) . '</td><td>' . wp_kses_post( wc_price( $get( $r, 'discount' ) / 100 ) ) . '</td>';
			echo '<td>' . esc_html( $g . ' / ' . ( $slice['stock'] > 0 ? $slice['stock'] : '∞' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fwhl-reset">';
		wp_nonce_field( 'fairwhirl_reset_stats' );
		echo '<input type="hidden" name="action" value="fairwhirl_reset_stats"><button class="button-link fwhl-danger">' . esc_html__( 'Reset stats', 'fairwhirl' ) . '</button></form>';
	}
}
