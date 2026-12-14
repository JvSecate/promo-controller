<?php
/**
 * Running total beside the quantity field on the product page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Promo_Controller_Product_Total {
	const OPTION_FORMATS = 'promo_controller_total_formats';

	/** @var bool Whether the row around the quantity field is open. */
	private static $open = false;

	public static function init() {
		// Without this plugin's pricing the total could not include the discount the cart applies.
		if ( class_exists( 'Store_Dynamic_Pricing' ) || ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_action( 'woocommerce_before_add_to_cart_quantity', array( __CLASS__, 'open_row' ) );
		add_action( 'woocommerce_after_add_to_cart_quantity', array( __CLASS__, 'close_row' ) );
		add_filter( 'woocommerce_available_variation', array( __CLASS__, 'add_variation_prices' ), 10, 3 );
	}

	public static function open_row() {
		global $product;

		self::$open = is_product()
			&& $product instanceof WC_Product
			&& $product->get_id() === get_queried_object_id()
			&& ( $product->is_type( 'simple' ) || $product->is_type( 'variable' ) )
			&& ! $product->is_sold_individually();

		if ( self::$open ) {
			echo '<div class="promoctl-quantity-row">';
		}
	}

	public static function close_row() {
		global $product;

		if ( ! self::$open ) {
			return;
		}

		self::$open = false;

		wp_enqueue_script(
			'promo-controller-product-total',
			PROMO_CONTROLLER_URL . 'assets/js/product-total.js',
			array( 'jquery' ),
			promo_controller_asset_version( 'assets/js/product-total.js' ),
			true
		);

		$config = array(
			'line'              => self::format( 'line' ),
			'discount'          => self::format( 'discount' ),
			'decimals'          => wc_get_price_decimals(),
			'decimalSeparator'  => wc_get_price_decimal_separator(),
			'thousandSeparator' => wc_get_price_thousand_separator(),
			'currencyFormat'    => html_entity_decode( get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8' ),
			'currencySymbol'    => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			// Variable products get their prices from the chosen variation.
			'prices'            => $product->is_type( 'simple' ) ? self::price_ranges( $product, $product ) : null,
		);

		printf(
			'<p class="promoctl-total" data-promoctl-total="%s" aria-live="polite" hidden></p></div>',
			esc_attr( wp_json_encode( $config ) )
		);
	}

	public static function add_variation_prices( $data, $product, $variation ) {
		$data['promoctl_total'] = self::price_ranges( $product, $variation );

		return $data;
	}

	/**
	 * Unit prices shown to the customer by starting quantity.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function price_ranges( WC_Product $product, WC_Product $item ) {
		$base = $item->get_price( 'edit' );

		if ( '' === $base ) {
			return array();
		}

		$base      = (float) $base;
		$original  = (float) wc_get_price_to_display( $item, array( 'price' => $base ) );
		$cart_item = array(
			'product_id'   => $product->get_id(),
			'variation_id' => $item->is_type( 'variation' ) ? $item->get_id() : 0,
			'data'         => $item,
		);
		$ranges    = array();

		foreach ( Promo_Controller_Pricing::instance()->get_quantity_discounts( $cart_item, $base ) as $from => $discount ) {
			$range = array(
				'from'     => $from,
				'original' => $original,
				'price'    => $original,
			);

			if ( $discount ) {
				$range['price']   = (float) wc_get_price_to_display( $item, array( 'price' => $discount['price'] ) );
				$range['name']    = $discount['rule']['label'];
				$range['percent'] = 'percent' === $discount['tier']['discount_type']
					? wc_format_localized_decimal( (float) $discount['tier']['amount'] )
					: null;
			}

			$ranges[] = $range;
		}

		return $ranges;
	}

	public static function default_formats() {
		return array(
			/* translators: {quantity}, {price} and {total} are replaced on the product page. */
			'line'     => __( '{quantity}x {price} = {total}', 'promo-controller' ),
			/* translators: {discount} is the percentage or amount off, {name} the rule name. */
			'discount' => __( '- {discount} {name}', 'promo-controller' ),
		);
	}

	public static function format( $key ) {
		$saved  = (array) get_option( self::OPTION_FORMATS, array() );
		$format = ! empty( $saved[ $key ] ) ? $saved[ $key ] : self::default_formats()[ $key ];

		return apply_filters( 'promo_controller_total_format', $format, $key );
	}

	public static function sanitize_formats( $value ) {
		$value = is_array( $value ) ? $value : array();
		$clean = array();

		foreach ( array_keys( self::default_formats() ) as $key ) {
			$clean[ $key ] = sanitize_text_field( $value[ $key ] ?? '' );
		}

		return $clean;
	}

	public static function render_format_fields() {
		$saved  = (array) get_option( self::OPTION_FORMATS, array() );
		$labels = array(
			'line'     => __( 'Total line', 'promo-controller' ),
			'discount' => __( 'Discount text', 'promo-controller' ),
		);

		echo '<h2>' . esc_html__( 'Product page total', 'promo-controller' ) . '</h2><table class="form-table" role="presentation">';

		foreach ( self::default_formats() as $key => $default ) {
			printf(
				'<tr><th scope="row"><label for="promoctl_total_%1$s">%2$s</label></th><td><input type="text" class="large-text" id="promoctl_total_%1$s" name="%3$s[%1$s]" value="%4$s" placeholder="%5$s"></td></tr>',
				esc_attr( $key ),
				esc_html( $labels[ $key ] ),
				esc_attr( self::OPTION_FORMATS ),
				esc_attr( $saved[ $key ] ?? '' ),
				esc_attr( $default )
			);
		}

		echo '</table>';
	}
}

add_action( 'plugins_loaded', array( 'Promo_Controller_Product_Total', 'init' ), 20 );
