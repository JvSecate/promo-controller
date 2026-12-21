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
	const META_RULES      = '_promoctl_rule_behavior';
	const OPTION_MESSAGES = 'promo_controller_coupon_messages';

	const BEHAVIOR_STACK    = 'stackable';
	const BEHAVIOR_UNUSABLE = 'unusable';
	const BEHAVIOR_REPLACE  = 'replace';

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
		add_action( 'woocommerce_coupon_options_usage_restriction', array( __CLASS__, 'render_rule_fields' ), 11, 2 );
		add_action( 'woocommerce_coupon_options_save', array( __CLASS__, 'save_rule_fields' ), 10, 2 );
		add_filter( 'woocommerce_coupon_is_valid', array( __CLASS__, 'validate_rule_behavior' ), 20, 3 );
	}

	public static function behaviors() {
		return array(
			self::BEHAVIOR_UNUSABLE => __( 'Unusable', 'promo-controller' ),
			self::BEHAVIOR_REPLACE  => __( 'Replace if higher', 'promo-controller' ),
			self::BEHAVIOR_STACK    => __( 'Stackable', 'promo-controller' ),
		);
	}

	/** Behavior per rule id; a rule without a saved choice is stackable. */
	private static function rule_behaviors( $coupon ) {
		$saved = $coupon instanceof WC_Coupon ? $coupon->get_meta( self::META_RULES ) : array();

		return is_array( $saved ) ? $saved : array();
	}

	/** @return string[] Ids of the rules the coupon treats with the given behavior. */
	public static function rule_ids_with_behavior( $coupon, $behavior ) {
		return array_map( 'strval', array_keys( array_filter( self::rule_behaviors( $coupon ), static function ( $value ) use ( $behavior ) {
			return $value === $behavior;
		} ) ) );
	}

	public static function render_rule_fields( $coupon_id, $coupon ) {
		$rules = Promo_Controller_Pricing::instance()->get_rules();

		if ( ! $rules ) {
			return;
		}

		$saved = self::rule_behaviors( $coupon );
		$tip   = __( 'Unusable: the coupon cannot be used while this rule is active. Replace if higher: when the coupon discounts more than the rule, the coupon applies and the rule discount is dropped. Stackable: the coupon and the rule discount apply together.', 'promo-controller' );

		foreach ( $rules as $rule ) {
			$id      = $rule['id'];
			$current = $saved[ $id ] ?? self::BEHAVIOR_STACK;
			$label   = empty( $rule['enabled'] )
				/* translators: %s: dynamic pricing rule name. */
				? sprintf( __( '%s (disabled)', 'promo-controller' ), $rule['label'] )
				: $rule['label'];

			/* translators: %s: dynamic pricing rule name. */
			echo '<p class="form-field"><label for="' . esc_attr( self::META_RULES . '_' . $id ) . '">' . esc_html( sprintf( __( 'Dynamic pricing: %s', 'promo-controller' ), $label ) ) . '</label>';
			echo '<select id="' . esc_attr( self::META_RULES . '_' . $id ) . '" name="' . esc_attr( self::META_RULES . '[' . $id . ']' ) . '" style="width:50%;">';

			foreach ( self::behaviors() as $value => $text ) {
				echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $text ) . '</option>';
			}

			echo '</select>' . wc_help_tip( $tip ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/** WooCommerce has already checked the nonce and capability. */
	public static function save_rule_fields( $coupon_id, $coupon ) {
		$posted = isset( $_POST[ self::META_RULES ] ) && is_array( $_POST[ self::META_RULES ] ) ? wp_unslash( $_POST[ self::META_RULES ] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$known  = wp_list_pluck( Promo_Controller_Pricing::instance()->get_rules(), 'id' );
		$clean  = array();

		foreach ( $posted as $rule_id => $behavior ) {
			$rule_id  = sanitize_key( $rule_id );
			$behavior = sanitize_key( $behavior );

			if ( in_array( $rule_id, $known, true ) && in_array( $behavior, array( self::BEHAVIOR_UNUSABLE, self::BEHAVIOR_REPLACE ), true ) ) {
				$clean[ $rule_id ] = $behavior;
			}
		}

		if ( $clean ) {
			$coupon->update_meta_data( self::META_RULES, $clean );
		} else {
			$coupon->delete_meta_data( self::META_RULES );
		}

		$coupon->save_meta_data();
	}

	public static function validate_rule_behavior( $valid, $coupon, $discounts ) {
		$cart = $discounts->get_object();
		$ids  = self::rule_ids_with_behavior( $coupon, self::BEHAVIOR_UNUSABLE );

		if ( ! $valid || ! $ids || ! $cart instanceof WC_Cart || $cart->is_empty() ) {
			return $valid;
		}

		if ( array_intersect_key( array_flip( $ids ), Promo_Controller_Pricing::instance()->get_rule_discounts( $cart ) ) ) {
			throw new Exception( esc_html( self::message( 'blocked' ) ), (int) WC_Coupon::E_WC_COUPON_INVALID_FILTERED );
		}

		return $valid;
	}

	/**
	 * What the coupon would take off the given items at their original prices.
	 *
	 * @param array<string, array{base: float, quantity: int}> $items Cart items keyed by cart item key.
	 */
	public static function estimate_discount( WC_Coupon $coupon, array $items, WC_Cart $cart ) {
		$type   = $coupon->get_discount_type();
		$amount = (float) $coupon->get_amount();
		$total  = 0.0;
		$base   = 0.0;
		$lines  = $cart->get_cart();

		foreach ( $items as $key => $line ) {
			if ( ! isset( $lines[ $key ] ) || ( 'fixed_cart' !== $type && ! $coupon->is_valid_for_product( $lines[ $key ]['data'], $lines[ $key ] ) ) ) {
				continue;
			}

			$base += $line['base'] * $line['quantity'];

			if ( 'percent' === $type ) {
				$total += $line['base'] * $line['quantity'] * min( 100, $amount ) / 100;
			} elseif ( 'fixed_product' === $type ) {
				$total += min( $amount, $line['base'] ) * $line['quantity'];
			}
		}

		return 'fixed_cart' === $type ? min( $amount, $base ) : $total;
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
			'blocked'  => __( 'This coupon cannot be used while a discount is active on your cart.', 'promo-controller' ),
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
			'blocked'  => __( 'Coupon unusable with an active rule', 'promo-controller' ),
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
