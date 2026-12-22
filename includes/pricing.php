<?php
/**
 * Dynamic pricing: quantity tiers, product and category bulk discounts, buy X get Y offers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Promo_Controller_Pricing {
	const OPTION_RULES       = 'promo_controller_pricing_rules';
	const LEGACY_OPTION      = 'store_dynamic_pricing_rules';
	const APPLIED_LABEL      = '_promoctl_pricing_label';
	const APPLIED_DISPLAY    = '_promoctl_pricing_display_title';

	/** @var Promo_Controller_Pricing|null */
	private static $instance = null;

	/**
	 * Original prices of cart products changed in this request, keyed by object id.
	 * Kept in memory only, so a stale price is never persisted to the cart session.
	 *
	 * @var array<int, array{product: WC_Product, base: float, applied: float}>
	 */
	private $price_state = array();

	/**
	 * Rule ids a coupon replaces in the current totals calculation.
	 *
	 * @var array<string, true>
	 */
	private $suppressed_rules = array();

	/** @var array<string, array|null> Per request results of evaluate_replace_coupon. */
	private $replace_cache = array();

	private $evaluating_coupon = false;

	/** @var array|null Normalized rules for this request. */
	private $rules_cache = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public static function init() {
		$plugin = self::instance();

		// The retired standalone plugin applies the same rules: running both would discount twice.
		if ( class_exists( 'Store_Dynamic_Pricing' ) ) {
			add_action( 'admin_notices', array( $plugin, 'legacy_plugin_notice' ) );
			return;
		}

		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' ) ) {
			return;
		}

		add_action( 'woocommerce_before_calculate_totals', array( $plugin, 'apply_quantity_pricing' ), 20 );
		add_action( 'woocommerce_cart_calculate_fees', array( $plugin, 'apply_buy_x_get_y_offers' ), 20 );
		add_filter( 'woocommerce_get_item_data', array( $plugin, 'display_cart_item_discount' ), 10, 2 );

		foreach ( array( 'add_option_', 'update_option_', 'delete_option_' ) as $prefix ) {
			add_action( $prefix . self::OPTION_RULES, array( $plugin, 'flush_rules_cache' ) );
		}
	}

	public function flush_rules_cache() {
		$this->rules_cache   = null;
		$this->replace_cache = array();
	}

	public function legacy_plugin_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Store Dynamic Pricing is active. Promo Controller now includes dynamic pricing, so its pricing rules are paused. Deactivate Store Dynamic Pricing to apply them.', 'promo-controller' ) . '</p></div>';
	}

	public function apply_quantity_pricing( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		if ( ! $cart || ! method_exists( $cart, 'get_cart' ) ) {
			return;
		}

		$this->remove_losing_coupons( $cart );
		$this->suppressed_rules = $this->find_replaced_rules( $cart );

		$rules = $this->get_enabled_rules( 'quantity_tier' );

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			unset(
				$cart->cart_contents[ $cart_item_key ][ self::APPLIED_LABEL ],
				$cart->cart_contents[ $cart_item_key ][ self::APPLIED_DISPLAY ]
			);

			$product = $cart_item['data'] ?? null;

			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$base_price = $this->get_base_price( $product );

			list( $best_price, $best_rule ) = $this->find_best_quantity_discount( $rules, $cart, $cart_item, $base_price );

			if ( null === $best_rule ) {
				$this->restore_base_price( $product );
				continue;
			}

			$this->set_discounted_price( $product, $base_price, $best_price );
			$cart->cart_contents[ $cart_item_key ][ self::APPLIED_LABEL ]   = $best_rule['label'];
			$cart->cart_contents[ $cart_item_key ][ self::APPLIED_DISPLAY ] = $best_rule['display_title'];
		}
	}

	public function apply_buy_x_get_y_offers( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		if ( ! $cart || ! method_exists( $cart, 'get_cart' ) ) {
			return;
		}

		foreach ( $this->get_enabled_rules( 'buy_x_get_y' ) as $rule_index => $rule ) {
			$discount = $this->buy_x_get_y_discount( $rule, $cart );

			if ( $discount > 0 ) {
				// A unique id keeps rules with the same label from being dropped as duplicates.
				$cart->fees_api()->add_fee(
					array(
						'id'      => 'promoctl-' . $rule_index . '-' . $rule['id'],
						'name'    => $rule['label'],
						'amount'  => -1 * $discount,
						'taxable' => false,
					)
				);
			}
		}
	}

	private function buy_x_get_y_discount( array $rule, $cart ) {
		$group_size = $rule['buy_quantity'] + $rule['free_quantity'];
		$discount   = 0;

		foreach ( $this->group_buy_x_get_y_unit_prices( $rule, $cart ) as $unit_prices ) {
			$eligible_quantity = count( $unit_prices );

			if ( $eligible_quantity < $group_size ) {
				continue;
			}

			$free_quantity = (int) floor( $eligible_quantity / $group_size ) * $rule['free_quantity'];

			if ( $free_quantity <= 0 ) {
				continue;
			}

			sort( $unit_prices, SORT_NUMERIC );
			$discount += array_sum( array_slice( $unit_prices, 0, $free_quantity ) );
		}

		return $discount;
	}

	/**
	 * What each active rule takes off the cart, ignoring any coupon replacing it.
	 *
	 * @return array<string, array{amount: float, items: array<string, array{base: float, quantity: int}>}> Keyed by rule id.
	 */
	public function get_rule_discounts( $cart ) {
		$out = array();

		$quantity_rules = $this->get_enabled_rules( 'quantity_tier', true );

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			$product = $cart_item['data'] ?? null;

			if ( ! $quantity_rules || ! $product instanceof WC_Product ) {
				continue;
			}

			$base = $this->get_base_price( $product );
			$best = $this->find_best_quantity_discount( $quantity_rules, $cart, $cart_item, $base );

			if ( null === $best[1] || $base <= $best[0] ) {
				continue;
			}

			$id       = $best[1]['id'];
			$quantity = (int) ( $cart_item['quantity'] ?? 0 );

			$out[ $id ]['amount']                  = ( $out[ $id ]['amount'] ?? 0 ) + ( $base - $best[0] ) * $quantity;
			$out[ $id ]['items'][ $cart_item_key ] = array( 'base' => $base, 'quantity' => $quantity );
		}

		foreach ( $this->get_enabled_rules( 'buy_x_get_y', true ) as $rule ) {
			$discount = $this->buy_x_get_y_discount( $rule, $cart );

			if ( $discount <= 0 ) {
				continue;
			}

			$group_size = $rule['buy_quantity'] + $rule['free_quantity'];
			$out[ $rule['id'] ] = array( 'amount' => $discount, 'items' => array() );

			foreach ( $this->group_buy_x_get_y_unit_prices( $rule, $cart ) as $group_key => $unit_prices ) {
				if ( count( $unit_prices ) < $group_size ) {
					continue;
				}

				foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
					$product = $cart_item['data'] ?? null;

					if ( $product instanceof WC_Product && $this->rule_matches_cart_item( $rule, $cart_item ) && $this->buy_x_get_y_group_key( $rule, $cart_item_key, $cart_item ) === $group_key ) {
						$out[ $rule['id'] ]['items'][ $cart_item_key ] = array(
							'base'     => $this->get_base_price( $product ),
							'quantity' => (int) ( $cart_item['quantity'] ?? 0 ),
						);
					}
				}
			}
		}

		return $out;
	}

	/**
	 * How a coupon set to replace rules fares against the rules active on the cart.
	 * A coupon that does not discount more than a rule gives nothing on that rule's items.
	 *
	 * @return array{wins: bool, losing_items: string[]}|null Null when the coupon replaces no rule that is active.
	 */
	public function evaluate_replace_coupon( WC_Coupon $coupon, $cart ) {
		$ids = Promo_Controller_Coupons::rule_ids_with_behavior( $coupon, Promo_Controller_Coupons::BEHAVIOR_REPLACE );

		// Estimating the coupon asks WooCommerce which items it is valid for, which comes back here.
		if ( ! $ids || $this->evaluating_coupon || ! $cart instanceof WC_Cart || $cart->is_empty() ) {
			return null;
		}

		$signature = $coupon->get_code() . '|' . implode( ',', $ids ) . '|' . md5( wp_json_encode( wp_list_pluck( $cart->get_cart(), 'quantity' ) ) );

		if ( array_key_exists( $signature, $this->replace_cache ) ) {
			return $this->replace_cache[ $signature ];
		}

		$this->evaluating_coupon = true;
		$discounts               = $this->get_rule_discounts( $cart );
		$wins                    = false;
		$losing                  = array();
		$active                  = false;

		foreach ( $ids as $id ) {
			if ( ! isset( $discounts[ $id ] ) ) {
				continue;
			}

			$active = true;

			if ( Promo_Controller_Coupons::estimate_discount( $coupon, $discounts[ $id ]['items'], $cart ) > $discounts[ $id ]['amount'] ) {
				$wins = true;
			} else {
				$losing = array_merge( $losing, array_map( 'strval', array_keys( $discounts[ $id ]['items'] ) ) );
			}
		}

		$this->evaluating_coupon = false;

		if ( count( $this->replace_cache ) > 50 ) {
			$this->replace_cache = array();
		}

		return $this->replace_cache[ $signature ] = $active ? array( 'wins' => $wins, 'losing_items' => $losing ) : null;
	}

	/** Removes applied coupons that do not discount more than every rule they replace, so they are not used up. */
	private function remove_losing_coupons( $cart ) {
		foreach ( (array) $cart->get_applied_coupons() as $code ) {
			$result = $this->evaluate_replace_coupon( new WC_Coupon( $code ), $cart );

			if ( $result && ! $result['wins'] ) {
				$cart->remove_coupon( $code );
				wc_add_notice( Promo_Controller_Coupons::message( 'not_higher' ), 'notice' );
			}
		}
	}

	/**
	 * Rules a coupon replaces: the coupon is set to replace the rule and discounts more than it does.
	 *
	 * @return array<string, true>
	 */
	private function find_replaced_rules( $cart ) {
		$replaced = array();
		$coupons  = array();

		foreach ( (array) $cart->get_applied_coupons() as $code ) {
			$coupon = new WC_Coupon( $code );
			$ids    = Promo_Controller_Coupons::rule_ids_with_behavior( $coupon, Promo_Controller_Coupons::BEHAVIOR_REPLACE );

			if ( $ids ) {
				$coupons[] = array( $coupon, $ids );
			}
		}

		if ( ! $coupons ) {
			return $replaced;
		}

		$discounts = $this->get_rule_discounts( $cart );

		foreach ( $coupons as list( $coupon, $ids ) ) {
			foreach ( $ids as $id ) {
				if ( isset( $discounts[ $id ] ) && Promo_Controller_Coupons::estimate_discount( $coupon, $discounts[ $id ]['items'], $cart ) > $discounts[ $id ]['amount'] ) {
					$replaced[ $id ] = true;
				}
			}
		}

		return $replaced;
	}

	/**
	 * Keys of the cart items that currently receive a dynamic discount.
	 * Every line of a qualifying buy X get Y group counts, paid units included.
	 *
	 * @return string[]
	 */
	public function get_discounted_cart_item_keys( $cart ) {
		$keys           = array();
		$quantity_rules = $this->get_enabled_rules( 'quantity_tier' );

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			$product = $cart_item['data'] ?? null;

			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$best = $this->find_best_quantity_discount( $quantity_rules, $cart, $cart_item, $this->get_base_price( $product ) );

			if ( null !== $best[1] ) {
				$keys[] = (string) $cart_item_key;
			}
		}

		foreach ( $this->get_enabled_rules( 'buy_x_get_y' ) as $rule ) {
			$group_size = $rule['buy_quantity'] + $rule['free_quantity'];

			foreach ( $this->group_buy_x_get_y_unit_prices( $rule, $cart ) as $group_key => $unit_prices ) {
				if ( count( $unit_prices ) < $group_size || array_sum( $unit_prices ) <= 0 ) {
					continue;
				}

				foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
					if ( $this->rule_matches_cart_item( $rule, $cart_item ) && $this->buy_x_get_y_group_key( $rule, $cart_item_key, $cart_item ) === $group_key ) {
						$keys[] = (string) $cart_item_key;
					}
				}
			}
		}

		return array_values( array_unique( $keys ) );
	}

	/**
	 * @return array{0: float, 1: array|null} Best unit price and the rule giving it.
	 */
	private function find_best_quantity_discount( array $rules, $cart, array $cart_item, $base_price ) {
		$best_price = $base_price;
		$best_rule  = null;

		foreach ( $rules as $rule ) {
			if ( ! $this->rule_matches_cart_item( $rule, $cart_item ) ) {
				continue;
			}

			$quantity = $this->get_rule_quantity( $rule, $cart, $cart_item );
			$tier     = $this->find_matching_tier( $rule, $quantity );

			if ( ! $tier ) {
				continue;
			}

			$candidate_price = $this->calculate_discounted_price( $base_price, $tier );

			if ( $candidate_price < $best_price ) {
				$best_price = $candidate_price;
				$best_rule  = $rule;
			}
		}

		return array( $best_price, $best_rule );
	}

	/**
	 * Best quantity discount of one item at each quantity where it can change, counting only that item.
	 *
	 * @param array $cart_item Item as it would sit in the cart: product_id, variation_id and data.
	 * @return array<int, array{price: float, rule: array, tier: array}|null> Keyed by starting quantity.
	 */
	public function get_quantity_discounts( array $cart_item, $base_price ) {
		$rules  = array();
		$starts = array( 1 );

		foreach ( $this->get_enabled_rules( 'quantity_tier' ) as $rule ) {
			if ( ! $this->rule_matches_cart_item( $rule, $cart_item ) ) {
				continue;
			}

			$rules[] = $rule;

			foreach ( $rule['tiers'] ?? array() as $tier ) {
				$starts[] = (int) $tier['min'];

				if ( $tier['max'] ) {
					$starts[] = (int) $tier['max'] + 1;
				}
			}
		}

		$starts = array_unique( $starts );
		sort( $starts, SORT_NUMERIC );

		$discounts = array();

		foreach ( $starts as $quantity ) {
			$best = null;

			foreach ( $rules as $rule ) {
				$tier = $this->find_matching_tier( $rule, $quantity );

				if ( ! $tier ) {
					continue;
				}

				$price = $this->calculate_discounted_price( $base_price, $tier );

				if ( $price < ( $best ? $best['price'] : $base_price ) ) {
					$best = compact( 'price', 'rule', 'tier' );
				}
			}

			$discounts[ $quantity ] = $best;
		}

		return $discounts;
	}

	private function group_buy_x_get_y_unit_prices( array $rule, $cart ) {
		$grouped_unit_prices = array();

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( ! $this->rule_matches_cart_item( $rule, $cart_item ) ) {
				continue;
			}

			$quantity = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 0;
			$product  = $cart_item['data'] ?? null;

			if ( ! $quantity || ! $product instanceof WC_Product ) {
				continue;
			}

			$unit_price = $this->get_fee_unit_price( $product );
			$group_key  = $this->buy_x_get_y_group_key( $rule, $cart_item_key, $cart_item );

			if ( ! isset( $grouped_unit_prices[ $group_key ] ) ) {
				$grouped_unit_prices[ $group_key ] = array();
			}

			for ( $i = 0; $i < $quantity; $i++ ) {
				$grouped_unit_prices[ $group_key ][] = $unit_price;
			}
		}

		return $grouped_unit_prices;
	}

	public function display_cart_item_discount( $item_data, $cart_item ) {
		if ( ! empty( $cart_item[ self::APPLIED_LABEL ] ) ) {
			$display_title = ! empty( $cart_item[ self::APPLIED_DISPLAY ] )
				? $cart_item[ self::APPLIED_DISPLAY ]
				: __( 'Discount', 'promo-controller' );

			$item_data[] = array(
				'key'     => wc_clean( $display_title ),
				'value'   => wc_clean( $cart_item[ self::APPLIED_LABEL ] ),
				'display' => wc_clean( $cart_item[ self::APPLIED_LABEL ] ),
			);
		}

		return $item_data;
	}

	private function get_base_price( WC_Product $product ) {
		$key     = spl_object_id( $product );
		$current = (float) $product->get_price( 'edit' );

		if ( isset( $this->price_state[ $key ] ) ) {
			$state = $this->price_state[ $key ];

			// Only trust the stored base while the price is still the one this plugin set.
			if ( $state['product'] === $product && $current === $state['applied'] ) {
				return $state['base'];
			}

			unset( $this->price_state[ $key ] );
		}

		return max( 0.0, $current );
	}

	private function set_discounted_price( WC_Product $product, $base_price, $price ) {
		$product->set_price( $price );

		$this->price_state[ spl_object_id( $product ) ] = array(
			'product' => $product,
			'base'    => $base_price,
			'applied' => (float) $product->get_price( 'edit' ),
		);
	}

	private function restore_base_price( WC_Product $product ) {
		$key = spl_object_id( $product );

		if ( ! isset( $this->price_state[ $key ] ) ) {
			return;
		}

		$product->set_price( $this->price_state[ $key ]['base'] );
		unset( $this->price_state[ $key ] );
	}

	/**
	 * WooCommerce treats negative fees as tax exclusive and spreads their tax across the cart,
	 * so the free item value must be the price without tax when taxes are enabled.
	 */
	private function get_fee_unit_price( WC_Product $product ) {
		if ( wc_tax_enabled() ) {
			return (float) wc_get_price_excluding_tax( $product );
		}

		return (float) $product->get_price();
	}

	private function get_enabled_rules( $type, $ignore_replaced = false ) {
		$replaced = $ignore_replaced ? array() : $this->suppressed_rules;

		return array_values(
			array_filter(
				$this->get_rules(),
				static function ( $rule ) use ( $type, $replaced ) {
					return ! empty( $rule['enabled'] ) && $rule['type'] === $type && ! isset( $replaced[ $rule['id'] ] );
				}
			)
		);
	}

	/**
	 * Saved rules. Rules of the retired Store Dynamic Pricing plugin are copied once,
	 * so nothing is lost when switching; the old option is left untouched.
	 */
	public function get_saved_rules() {
		$rules = get_option( self::OPTION_RULES, false );

		if ( false === $rules ) {
			$legacy = get_option( self::LEGACY_OPTION, false );
			$rules  = is_array( $legacy ) ? $legacy : self::default_rules();
			add_option( self::OPTION_RULES, $rules );
		}

		return is_array( $rules ) ? $rules : self::default_rules();
	}

	public function get_rules( $apply_filter = true ) {
		if ( $apply_filter && null !== $this->rules_cache ) {
			return $this->rules_cache;
		}

		$normalized = array();

		foreach ( $this->get_saved_rules() as $rule ) {
			$normalized_rule = $this->normalize_rule( $rule );

			if ( $normalized_rule ) {
				$normalized[] = $normalized_rule;
			}
		}

		if ( ! $apply_filter ) {
			return $normalized;
		}

		$this->rules_cache = apply_filters( 'promo_controller_pricing_rules', $normalized );

		return $this->rules_cache;
	}

	public function normalize_rule( $rule ) {
		if ( ! is_array( $rule ) ) {
			return null;
		}

		$type = sanitize_key( $rule['type'] ?? 'quantity_tier' );

		if ( ! in_array( $type, array( 'quantity_tier', 'buy_x_get_y' ), true ) ) {
			return null;
		}

		$scope = sanitize_key( $rule['scope'] ?? 'all' );

		if ( ! in_array( $scope, array( 'all', 'product', 'category' ), true ) ) {
			$scope = 'all';
		}

		$quantity_mode = sanitize_key( $rule['quantity_mode'] ?? 'line' );

		if ( ! in_array( $quantity_mode, array( 'line', 'product', 'category', 'cart' ), true ) ) {
			$quantity_mode = 'line';
		}

		$normalized = array(
			'id'            => sanitize_key( $rule['id'] ?? uniqid( 'rule-', false ) ),
			'enabled'       => $this->truthy( $rule['enabled'] ?? true ),
			'type'          => $type,
			'label'         => sanitize_text_field( $rule['label'] ?? __( 'Dynamic pricing discount', 'promo-controller' ) ),
			'display_title' => sanitize_text_field( $rule['display_title'] ?? __( 'Discount', 'promo-controller' ) ),
			'scope'         => $scope,
			'product_ids'   => $this->absint_list( $rule['product_ids'] ?? array() ),
			'category_ids'  => $this->absint_list( $rule['category_ids'] ?? array() ),
			'quantity_mode' => $quantity_mode,
			'excluded_tag_ids' => $this->absint_list( $rule['excluded_tag_ids'] ?? array() ),
		);

		if ( '' === trim( $normalized['label'] ) ) {
			$normalized['label'] = __( 'Dynamic pricing discount', 'promo-controller' );
		}

		if ( '' === trim( $normalized['display_title'] ) ) {
			$normalized['display_title'] = __( 'Discount', 'promo-controller' );
		}

		if ( 'quantity_tier' === $type ) {
			$normalized['tiers'] = $this->normalize_tiers( $rule['tiers'] ?? array() );
		}

		if ( 'buy_x_get_y' === $type ) {
			$normalized['buy_quantity']  = max( 1, absint( $rule['buy_quantity'] ?? 2 ) );
			$normalized['free_quantity'] = max( 1, absint( $rule['free_quantity'] ?? 1 ) );
		}

		return $normalized;
	}

	private function normalize_tiers( $tiers ) {
		if ( ! is_array( $tiers ) ) {
			return array();
		}

		$normalized = array();

		foreach ( $tiers as $tier ) {
			if ( ! is_array( $tier ) ) {
				continue;
			}

			if ( ! isset( $tier['amount'] ) || '' === trim( (string) $tier['amount'] ) ) {
				continue;
			}

			$discount_type = sanitize_key( $tier['discount_type'] ?? 'percent' );

			if ( ! in_array( $discount_type, array( 'percent', 'fixed', 'fixed_price' ), true ) ) {
				$discount_type = 'percent';
			}

			$normalized[] = array(
				'min'           => max( 1, absint( $tier['min'] ?? 1 ) ),
				'max'           => absint( $tier['max'] ?? 0 ),
				'discount_type' => $discount_type,
				'amount'        => max( 0, (float) ( $tier['amount'] ?? 0 ) ),
			);
		}

		usort(
			$normalized,
			static function ( $a, $b ) {
				return $a['min'] <=> $b['min'];
			}
		);

		return $normalized;
	}

	private function find_matching_tier( array $rule, $quantity ) {
		foreach ( $rule['tiers'] ?? array() as $tier ) {
			$max = (int) $tier['max'];

			if ( $quantity >= (int) $tier['min'] && ( 0 === $max || $quantity <= $max ) ) {
				return $tier;
			}
		}

		return null;
	}

	private function calculate_discounted_price( $base_price, array $tier ) {
		$amount = (float) $tier['amount'];

		if ( 'fixed_price' === $tier['discount_type'] ) {
			return max( 0, $amount );
		}

		if ( 'fixed' === $tier['discount_type'] ) {
			return max( 0, $base_price - $amount );
		}

		return max( 0, $base_price * ( 1 - min( 100, $amount ) / 100 ) );
	}

	private function get_rule_quantity( array $rule, $cart, array $cart_item ) {
		$mode = $rule['quantity_mode'] ?? 'line';

		if ( 'line' === $mode ) {
			return isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 0;
		}

		$quantity          = 0;
		$target_product_id = $this->cart_item_product_group_id( $cart_item );

		foreach ( $cart->get_cart() as $other_item ) {
			if ( ! $this->rule_matches_cart_item( $rule, $other_item ) ) {
				continue;
			}

			if ( 'product' === $mode && $this->cart_item_product_group_id( $other_item ) !== $target_product_id ) {
				continue;
			}

			$quantity += isset( $other_item['quantity'] ) ? (int) $other_item['quantity'] : 0;
		}

		return $quantity;
	}

	private function buy_x_get_y_group_key( array $rule, $cart_item_key, array $cart_item ) {
		$mode = $rule['quantity_mode'] ?? 'cart';

		if ( 'line' === $mode ) {
			return 'line:' . $cart_item_key;
		}

		if ( 'product' === $mode ) {
			return 'product:' . $this->cart_item_product_group_id( $cart_item );
		}

		if ( 'category' === $mode ) {
			return 'category:' . implode( '-', $rule['category_ids'] ?? array() );
		}

		return 'cart';
	}

	/** True when the item's product has a tag this rule excludes. */
	private function cart_item_has_excluded_tag( array $rule, array $cart_item ) {
		$excluded = $rule['excluded_tag_ids'] ?? array();
		$group_id = $this->cart_item_product_group_id( $cart_item );

		if ( ! $excluded || ! $group_id ) {
			return false;
		}

		return (bool) array_intersect( array_map( 'intval', $excluded ), array_map( 'intval', (array) wc_get_product_term_ids( $group_id, 'product_tag' ) ) );
	}

	private function rule_matches_cart_item( array $rule, array $cart_item ) {
		if ( $this->cart_item_has_excluded_tag( $rule, $cart_item ) ) {
			return false;
		}

		$scope = $rule['scope'] ?? 'all';

		if ( 'all' === $scope ) {
			return true;
		}

		$product_id   = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;
		$variation_id = isset( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : 0;
		$group_id     = $this->cart_item_product_group_id( $cart_item );

		if ( 'product' === $scope ) {
			$product_ids = $rule['product_ids'] ?? array();

			return in_array( $product_id, $product_ids, true )
				|| in_array( $variation_id, $product_ids, true )
				|| in_array( $group_id, $product_ids, true );
		}

		if ( 'category' === $scope ) {
			$category_ids = $rule['category_ids'] ?? array();

			if ( ! $category_ids || ! $group_id ) {
				return false;
			}

			return has_term( $category_ids, 'product_cat', $group_id );
		}

		return false;
	}

	private function cart_item_product_group_id( array $cart_item ) {
		if ( ! empty( $cart_item['data'] ) && is_object( $cart_item['data'] ) && method_exists( $cart_item['data'], 'get_parent_id' ) ) {
			$parent_id = (int) $cart_item['data']->get_parent_id();

			if ( $parent_id > 0 ) {
				return $parent_id;
			}
		}

		return isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;
	}

	private function absint_list( $values ) {
		if ( ! is_array( $values ) ) {
			$values = array( $values );
		}

		$values = array_filter(
			array_map( 'absint', $values ),
			static function ( $value ) {
				return $value > 0;
			}
		);

		return array_values( array_unique( $values ) );
	}

	private function truthy( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_string( $value ) ) {
			return in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true );
		}

		return (bool) $value;
	}

	public static function default_rules() {
		return array(
			array(
				'id'            => 'default-quantity-tiers',
				'enabled'       => false,
				'type'          => 'quantity_tier',
				'label'         => __( 'Quantity discount', 'promo-controller' ),
				'display_title' => __( 'Discount', 'promo-controller' ),
				'scope'         => 'all',
				'product_ids'   => array(),
				'category_ids'  => array(),
				'excluded_tag_ids' => array(),
				'quantity_mode' => 'line',
				'tiers'         => array(
					array(
						'min'           => 2,
						'max'           => 3,
						'discount_type' => 'percent',
						'amount'        => 5,
					),
					array(
						'min'           => 4,
						'max'           => 5,
						'discount_type' => 'percent',
						'amount'        => 10,
					),
					array(
						'min'           => 6,
						'max'           => 0,
						'discount_type' => 'percent',
						'amount'        => 15,
					),
				),
			),
			array(
				'id'            => 'default-buy-2-get-1',
				'enabled'       => false,
				'type'          => 'buy_x_get_y',
				'label'         => __( 'Buy 2, get 1 free', 'promo-controller' ),
				'display_title' => __( 'Discount', 'promo-controller' ),
				'scope'         => 'all',
				'product_ids'   => array(),
				'category_ids'  => array(),
				'quantity_mode' => 'cart',
				'buy_quantity'  => 2,
				'free_quantity' => 1,
			),
		);
	}
}

add_action( 'plugins_loaded', array( 'Promo_Controller_Pricing', 'init' ), 20 );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PROMO_CONTROLLER_FILE, true );
		}
	}
);
