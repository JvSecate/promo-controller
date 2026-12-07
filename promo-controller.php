<?php
/**
 * Plugin Name: Promo Controller
 * Description: Manages WooCommerce storefront banners and category images from one place.
 * Version: 0.1.0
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

define( 'PROMO_CONTROLLER_VERSION', '0.1.0' );
define( 'PROMO_CONTROLLER_DIR', plugin_dir_path( __FILE__ ) );
define( 'PROMO_CONTROLLER_URL', plugin_dir_url( __FILE__ ) );

require_once PROMO_CONTROLLER_DIR . 'includes/media.php';
require_once PROMO_CONTROLLER_DIR . 'includes/banners.php';
require_once PROMO_CONTROLLER_DIR . 'includes/admin.php';

add_action( 'init', function () {
	load_plugin_textdomain( 'promo-controller', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );

function promo_controller_asset_version( $relative_path ) {
	$path = PROMO_CONTROLLER_DIR . ltrim( $relative_path, '/' );

	return file_exists( $path ) ? PROMO_CONTROLLER_VERSION . '-' . filemtime( $path ) : PROMO_CONTROLLER_VERSION;
}

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style(
		'promo-controller',
		PROMO_CONTROLLER_URL . 'assets/css/banner.css',
		array(),
		promo_controller_asset_version( 'assets/css/banner.css' )
	);
}, 5 );
