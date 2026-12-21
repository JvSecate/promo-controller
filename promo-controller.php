<?php
/**
 * Plugin Name: Promo Controller
 * Description: Product badges, promo and collection pages, banners, category images and dynamic pricing for WooCommerce.
 * Version: 0.4.0
 * Author: Jv Secate
 * Text Domain: promo-controller
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PROMO_CONTROLLER_VERSION', '0.4.0' );
define( 'PROMO_CONTROLLER_FILE', __FILE__ );
// WooCommerce's Marketing menu.
define( 'PROMO_CONTROLLER_MENU_PARENT', 'woocommerce-marketing' );
define( 'PROMO_CONTROLLER_DIR', plugin_dir_path( __FILE__ ) );
define( 'PROMO_CONTROLLER_URL', plugin_dir_url( __FILE__ ) );

require_once PROMO_CONTROLLER_DIR . 'includes/media.php';
require_once PROMO_CONTROLLER_DIR . 'includes/banners.php';
require_once PROMO_CONTROLLER_DIR . 'includes/pages.php';
require_once PROMO_CONTROLLER_DIR . 'includes/rules.php';
require_once PROMO_CONTROLLER_DIR . 'includes/seo.php';
require_once PROMO_CONTROLLER_DIR . 'includes/badges.php';
require_once PROMO_CONTROLLER_DIR . 'includes/admin.php';
require_once PROMO_CONTROLLER_DIR . 'includes/admin-pages.php';
require_once PROMO_CONTROLLER_DIR . 'includes/admin-badges.php';
require_once PROMO_CONTROLLER_DIR . 'includes/pricing.php';
require_once PROMO_CONTROLLER_DIR . 'includes/admin-pricing.php';
require_once PROMO_CONTROLLER_DIR . 'includes/coupons.php';
require_once PROMO_CONTROLLER_DIR . 'includes/coupon-usage.php';
require_once PROMO_CONTROLLER_DIR . 'includes/product-total.php';

add_action( 'init', function () {
	load_plugin_textdomain( 'promo-controller', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}, 0 );

function promo_controller_asset_version( $relative_path ) {
	$path = PROMO_CONTROLLER_DIR . ltrim( $relative_path, '/' );

	return file_exists( $path ) ? PROMO_CONTROLLER_VERSION . '-' . filemtime( $path ) : PROMO_CONTROLLER_VERSION;
}

register_deactivation_hook( __FILE__, function () {
	delete_option( 'promo_controller_rewrite' );
	// Rebuilt on the next request, without this plugin's rules.
	delete_option( 'rewrite_rules' );
} );

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style(
		'promo-controller',
		PROMO_CONTROLLER_URL . 'assets/css/front.css',
		array(),
		promo_controller_asset_version( 'assets/css/front.css' )
	);
}, 5 );
