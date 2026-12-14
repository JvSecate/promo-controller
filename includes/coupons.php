<?php
/**
 * Per coupon choice of stacking with dynamic pricing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Promo_Controller_Coupons {
	const META_EXCLUDE    = '_promoctl_exclude_dynamic_pricing';
	const META_TAGS       = '_promoctl_product_tags';
	const META_EXCL_TAGS  = '_promoctl_excluded_product_tags';
	const OPTION_MESSAGES = 'promo_controller_coupon_messages';

	public static function init() {
		if ( class_exists( 'WooCommerce' ) ) {
			add_action( 'woocommerce_coupon_options_usage_restriction', array( __CLASS__, 'render_tag_fields' ), 20, 2 );
			add_action( 'woocommerce_coupon_options_save', array( __CLASS__, 'save_tag_fields' ), 10, 2 );
			add_filter( 'woocommerce_coupon_is_valid_for_product', array( __CLASS__, 'is_valid_for_product_tags' ), 20, 4 );
			add_filter( 'woocommerce_coupon_is_valid', array( __CLASS__, 'validate_tags' ), 15, 3 );
		}

		// Without this plugin's pricing there is no way to tell which items are discounted.
		if ( class_exists( 'Store_Dynamic_Pricing' ) || ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_action( 'woocommerce_coupon_options_usage_restriction', array( __CLASS__, 'render_coupon_field' ), 10, 2 );
		add_action( 'woocommerce_coupon_options_save', array( __CLASS__, 'save_coupon_field' ), 10, 2 );
		add_filter( 'woocommerce_coupon_is_valid', array( __CLASS__, 'validate_coupon' ), 20, 3 );
		add_filter( 'woocommerce_coupon_get_items_to_apply', array( __CLASS__, 'filter_items_to_apply' ), 20, 3 );
		add_action( 'woocommerce_applied_coupon', array( __CLASS__, 'add_partial_notice' ) );
	}

	public static function render_tag_fields( $coupon_id, $coupon ) {
		$fields = array(
			self::META_TAGS      => array( __( 'Product tags', 'promo-controller' ), __( 'The coupon applies only to products with one of these tags.', 'promo-controller' ) ),
			self::META_EXCL_TAGS => array( __( 'Exclude tags', 'promo-controller' ), __( 'The coupon does not apply to products with one of these tags.', 'promo-controller' ) ),
		);
		$tags   = get_terms( array( 'taxonomy' => 'product_tag', 'hide_empty' => false ) );

		foreach ( $fields as $meta => $text ) {
			$selected = self::tag_ids( $coupon, $meta );

			echo '<p class="form-field"><label for="' . esc_attr( $meta ) . '">' . esc_html( $text[0] ) . '</label>';
			echo '<select id="' . esc_attr( $meta ) . '" name="' . esc_attr( $meta ) . '[]" class="wc-enhanced-select" multiple="multiple" style="width:50%;" data-placeholder="' . esc_attr__( 'No tags', 'promo-controller' ) . '">';

			if ( ! is_wp_error( $tags ) ) {
				foreach ( $tags as $tag ) {
					echo '<option value="' . esc_attr( $tag->term_id ) . '"' . selected( in_array( (int) $tag->term_id, $selected, true ), true, false ) . '>' . esc_html( $tag->name ) . '</option>';
				}
			}

			echo '</select>' . wc_help_tip( $text[1] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/** WooCommerce has already checked the nonce and capability. */
	public static function save_tag_fields( $coupon_id, $coupon ) {
		foreach ( array( self::META_TAGS, self::META_EXCL_TAGS ) as $meta ) {
			$ids = isset( $_POST[ $meta ] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST[ $meta ] ) ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$coupon->update_meta_data( $meta, $ids );
		}

		$coupon->save_meta_data();
	}

	public static function is_valid_for_product_tags( $valid, $product, $coupon, $values ) {
		if ( ! $valid || ! $coupon instanceof WC_Coupon || ! $product instanceof WC_Product ) {
			return $valid;
		}

		return self::product_matches_tags( $product, $coupon );
	}

	public static function validate_tags( $valid, $coupon, $discounts ) {
		$cart = $discounts->get_object();
		$has  = self::tag_ids( $coupon, self::META_TAGS ) || self::tag_ids( $coupon, self::META_EXCL_TAGS );

		if ( ! $valid || ! $has || ! $cart instanceof WC_Cart || $cart->is_empty() ) {
			return $valid;
		}

		foreach ( $cart->get_cart() as $item ) {
			if ( self::product_matches_tags( $item['data'], $coupon ) ) {
				return $valid;
			}
		}

		throw new Exception( esc_html( $coupon->get_coupon_error( WC_Coupon::E_WC_COUPON_NOT_APPLICABLE ) ), (int) WC_Coupon::E_WC_COUPON_NOT_APPLICABLE );
	}

	private static function product_matches_tags( $product, $coupon ) {
		$include  = self::tag_ids( $coupon, self::META_TAGS );
		$exclude  = self::tag_ids( $coupon, self::META_EXCL_TAGS );
		$parent   = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$product_tags = array_map( 'intval', (array) wc_get_product_term_ids( $parent, 'product_tag' ) );

		if ( $exclude && array_intersect( $exclude, $product_tags ) ) {
			return false;
		}

		return ! $include || (bool) array_intersect( $include, $product_tags );
	}

	private static function tag_ids( $coupon, $meta ) {
		return $coupon instanceof WC_Coupon ? array_map( 'intval', array_filter( (array) $coupon->get_meta( $meta ) ) ) : array();
	}

	public static function render_coupon_field( $coupon_id, $coupon ) {
		woocommerce_wp_checkbox( array(
			'id'          => self::META_EXCLUDE,
			'label'       => __( 'Exclude dynamic discounts', 'promo-controller' ),
			'description' => __( 'Check this box if the coupon should not be combined with dynamic pricing. It then applies only to items without an active dynamic discount.', 'promo-controller' ),
			'value'       => self::excludes_dynamic( $coupon ) ? 'yes' : 'no',
		) );
	}

	/** WooCommerce has already checked the nonce and capability. */
	public static function save_coupon_field( $coupon_id, $coupon ) {
		$coupon->update_meta_data( self::META_EXCLUDE, isset( $_POST[ self::META_EXCLUDE ] ) ? 'yes' : 'no' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$coupon->save_meta_data();
	}

	public static function validate_coupon( $valid, $coupon, $discounts ) {
		$cart = $discounts->get_object();

		if ( ! $valid || ! $cart instanceof WC_Cart || $cart->is_empty() || ! self::excludes_dynamic( $coupon ) ) {
			return $valid;
		}

		list( $eligible, $discounted ) = self::split_cart( $coupon, $cart );

		if ( $discounted && ! $eligible ) {
			// WooCommerce shows the exception message to the customer.
			throw new Exception( esc_html( self::message( 'rejected' ) ), (int) WC_Coupon::E_WC_COUPON_INVALID_FILTERED );
		}

		return $valid;
	}

	public static function filter_items_to_apply( $items, $coupon, $discounts ) {
		$cart = $discounts->get_object();

		if ( ! $cart instanceof WC_Cart || ! self::excludes_dynamic( $coupon ) ) {
			return $items;
		}

		$discounted = Promo_Controller_Pricing::instance()->get_discounted_cart_item_keys( $cart );

		return array_filter(
			$items,
			static function ( $item ) use ( $discounted ) {
				return ! in_array( (string) $item->key, $discounted, true );
			}
		);
	}

	public static function add_partial_notice( $code ) {
		$coupon = new WC_Coupon( $code );

		if ( ! WC()->cart || ! self::excludes_dynamic( $coupon ) ) {
			return;
		}

		list( $eligible, $discounted ) = self::split_cart( $coupon, WC()->cart );

		if ( $eligible && $discounted ) {
			wc_add_notice( esc_html( self::message( 'partial' ) ), 'notice' );
		}
	}

	public static function default_messages() {
		return array(
			'rejected' => __( 'This coupon cannot be combined with the discounts already applied to the items in your cart.', 'promo-controller' ),
			'partial'  => __( 'This coupon was not applied to items that already have a discount.', 'promo-controller' ),
		);
	}

	public static function message( $key ) {
		$saved   = (array) get_option( self::OPTION_MESSAGES, array() );
		$message = ! empty( $saved[ $key ] ) ? $saved[ $key ] : self::default_messages()[ $key ];

		return apply_filters( 'promo_controller_coupon_message', $message, $key );
	}

	public static function sanitize_messages( $value ) {
		$value = is_array( $value ) ? $value : array();
		$clean = array();

		foreach ( array_keys( self::default_messages() ) as $key ) {
			$clean[ $key ] = sanitize_text_field( $value[ $key ] ?? '' );
		}

		return $clean;
	}

	public static function render_message_fields() {
		$saved  = (array) get_option( self::OPTION_MESSAGES, array() );
		$labels = array(
			'rejected' => __( 'Coupon rejected', 'promo-controller' ),
			'partial'  => __( 'Coupon partially applied', 'promo-controller' ),
		);

		echo '<h2>' . esc_html__( 'Coupon messages', 'promo-controller' ) . '</h2><table class="form-table" role="presentation">';

		foreach ( self::default_messages() as $key => $default ) {
			printf(
				'<tr><th scope="row"><label for="promoctl_coupon_%1$s">%2$s</label></th><td><input type="text" class="large-text" id="promoctl_coupon_%1$s" name="%3$s[%1$s]" value="%4$s" placeholder="%5$s"></td></tr>',
				esc_attr( $key ),
				esc_html( $labels[ $key ] ),
				esc_attr( self::OPTION_MESSAGES ),
				esc_attr( $saved[ $key ] ?? '' ),
				esc_attr( $default )
			);
		}

		echo '</table>';
	}

	/**
	 * Cart items the coupon could use, and whether dynamic pricing discounts any item.
	 *
	 * @return array{0: bool, 1: bool} Has an eligible item, has a discounted item.
	 */
	private static function split_cart( WC_Coupon $coupon, WC_Cart $cart ) {
		$discounted = Promo_Controller_Pricing::instance()->get_discounted_cart_item_keys( $cart );
		$eligible   = false;

		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! in_array( (string) $key, $discounted, true ) && ( $coupon->is_valid_for_cart() || $coupon->is_valid_for_product( $item['data'], $item ) ) ) {
				$eligible = true;
				break;
			}
		}

		return array( $eligible, (bool) $discounted );
	}

	private static function excludes_dynamic( $coupon ) {
		return $coupon instanceof WC_Coupon && 'yes' === $coupon->get_meta( self::META_EXCLUDE );
	}
}

add_action( 'plugins_loaded', array( 'Promo_Controller_Coupons', 'init' ), 20 );
