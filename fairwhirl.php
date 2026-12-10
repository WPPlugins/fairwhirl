<?php
/**
 * Plugin Name:          Fairwhirl – Spin Wheel Discount Popup for WooCommerce
 * Plugin URI:           https://nadeem.digital/plugins/fairwhirl/
 * Description:          A spin wheel popup that gives each visitor a real, single-use WooCommerce coupon, shows it on screen and puts it in the cart (block and classic). Honest odds picked on the server, exit intent and scroll triggers, leads list and stats. Nothing locked.
 * Version:              1.0.0
 * Requires at least:    6.7
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Nadeem Farooqi
 * Author URI:           https://nadeem.digital
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          fairwhirl
 * WC requires at least: 9.9
 * WC tested up to:      11.3
 *
 * @package Fairwhirl
 */

defined( 'ABSPATH' ) || exit;

define( 'FAIRWHIRL_VERSION', '1.0.0' );
define( 'FAIRWHIRL_DB_VERSION', '1' );
define( 'FAIRWHIRL_FILE', __FILE__ );
define( 'FAIRWHIRL_DIR', plugin_dir_path( __FILE__ ) );
define( 'FAIRWHIRL_URL', plugin_dir_url( __FILE__ ) );

require_once FAIRWHIRL_DIR . 'includes/class-fairwhirl-options.php';
require_once FAIRWHIRL_DIR . 'includes/class-fairwhirl-db.php';
require_once FAIRWHIRL_DIR . 'includes/class-fairwhirl-guard.php';
require_once FAIRWHIRL_DIR . 'includes/class-fairwhirl-coupons.php';
require_once FAIRWHIRL_DIR . 'includes/class-fairwhirl-rest.php';
require_once FAIRWHIRL_DIR . 'includes/class-fairwhirl-front.php';
require_once FAIRWHIRL_DIR . 'includes/class-fairwhirl-privacy.php';
require_once FAIRWHIRL_DIR . 'includes/class-fairwhirl-ai.php';
require_once FAIRWHIRL_DIR . 'includes/class-fairwhirl-admin.php';

register_activation_hook( __FILE__, array( 'Fairwhirl_DB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Fairwhirl_DB', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FAIRWHIRL_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', FAIRWHIRL_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( 'Fairwhirl_Admin', 'notice_no_woocommerce' ) );
			return;
		}
		Fairwhirl_DB::maybe_upgrade();
		Fairwhirl_Coupons::init();
		Fairwhirl_REST::init();
		Fairwhirl_AI::init();
		Fairwhirl_Front::init();
		Fairwhirl_Privacy::init();
		if ( is_admin() ) {
			Fairwhirl_Admin::init();
		}
	}
);
