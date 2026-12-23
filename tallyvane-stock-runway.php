<?php
/**
 * Plugin Name:       Tallyvane Stock Runway & Dead Stock for WooCommerce
 * Description:       Shows how many days of stock each WooCommerce product has left, the date to reorder and how many to order, plus a dead stock list with the money tied up in products that stopped selling. Runs inside your shop; the optional Reorder Desk service adds a seasonal forecast with Black Friday peaks and purchase orders per supplier.
 * Version:           1.1.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Nero Engine Group Ltd
 * Author URI:        https://neroengine.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tallyvane-stock-runway
 * WC requires at least: 8.0
 * WC tested up to:   11.4
 *
 * @package TallyvaneStockRunway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TVSR_VERSION', '1.1.1' );
define( 'TVSR_FILE', __FILE__ );
define( 'TVSR_DIR', plugin_dir_path( __FILE__ ) );
define( 'TVSR_URL', plugin_dir_url( __FILE__ ) );

require_once TVSR_DIR . 'includes/class-tvsr-math.php';
require_once TVSR_DIR . 'includes/class-tvsr-report.php';
require_once TVSR_DIR . 'includes/class-tvsr-email.php';
require_once TVSR_DIR . 'includes/class-tvsr-admin.php';
require_once TVSR_DIR . 'includes/class-tvsr-desk.php';

// Works with WooCommerce's order tables (HPOS) and the block cart and checkout.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TVSR_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', TVSR_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		TVSR_Report::init();
		TVSR_Email::init();
		TVSR_Desk::init();
		if ( is_admin() ) {
			TVSR_Admin::init();
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'tvsr_weekly_email' );
		wp_clear_scheduled_hook( 'tvsr_desk_daily' );
	}
);
