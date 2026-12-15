<?php
/**
 * Page rules: which products a promo or collection page lists.
 *
 * A page lists the products that have any of its tags (when it has tags) and
 * pass every rule. A rule is array( field, op, value ); value is a list of term
 * IDs for tags and categories, a number for price, discount and date.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Rule fields, their operators and the kind of value each takes. */
function promo_controller_rule_fields() {
	return array(
		'tag'      => array(
			'label' => __( 'Tag', 'promo-controller' ),
			'value' => 'terms',
			'ops'   => array(
				'is'  => __( 'is any of', 'promo-controller' ),
				'not' => __( 'is none of', 'promo-controller' ),
			),
		),
		'category' => array(
			'label' => __( 'Category', 'promo-controller' ),
			'value' => 'terms',
			'ops'   => array(
				'is'  => __( 'is any of', 'promo-controller' ),
				'not' => __( 'is none of', 'promo-controller' ),
			),
		),
		'price'    => array(
			'label' => __( 'Price', 'promo-controller' ),
			'value' => 'number',
			'ops'   => array(
				'below' => __( 'is below', 'promo-controller' ),
				'min'   => __( 'is at least', 'promo-controller' ),
			),
		),
		'sale'     => array(
			'label' => __( 'On sale', 'promo-controller' ),
			'value' => '',
			'ops'   => array(
				'is'  => __( 'yes', 'promo-controller' ),
				'not' => __( 'no', 'promo-controller' ),
			),
		),
		'discount' => array(
			'label' => __( 'Discount (%)', 'promo-controller' ),
			'value' => 'number',
			'ops'   => array(
				'min'   => __( 'is at least', 'promo-controller' ),
				'below' => __( 'is below', 'promo-controller' ),
			),
		),
		'stock'    => array(
			'label' => __( 'In stock', 'promo-controller' ),
			'value' => '',
			'ops'   => array(
				'is'  => __( 'yes', 'promo-controller' ),
				'not' => __( 'no', 'promo-controller' ),
			),
		),
		'added'    => array(
			'label' => __( 'Date added (days)', 'promo-controller' ),
			'value' => 'number',
			'ops'   => array(
				'within' => __( 'in the last', 'promo-controller' ),
				'older'  => __( 'older than', 'promo-controller' ),
			),
		),
	);
}

/** Keeps the complete, known rules. */
function promo_controller_sanitize_rules( array $input ) {
	$fields = promo_controller_rule_fields();
	$rules  = array();

	foreach ( $input as $rule ) {
		$field = sanitize_key( $rule['field'] ?? '' );
		$op    = sanitize_key( $rule['op'] ?? '' );
		if ( ! isset( $fields[ $field ]['ops'][ $op ] ) ) {
			continue;
		}

		$value = '';
		if ( 'terms' === $fields[ $field ]['value'] ) {
			$value = array_values( array_filter( array_map( 'absint', (array) ( $rule['value'] ?? array() ) ) ) );
			if ( ! $value ) {
				continue;
			}
		} elseif ( 'number' === $fields[ $field ]['value'] ) {
			$number = str_replace( ',', '.', trim( (string) ( $rule['value'] ?? '' ) ) );
			if ( ! is_numeric( $number ) || $number < 0 ) {
				continue;
			}
			$value = (float) $number;
		}

		$rules[] = array(
			'field' => $field,
			'op'    => $op,
			'value' => $value,
		);
	}

	return $rules;
}

/** IDs of all published products (one indexed query per request). */
function promo_controller_published_product_ids() {
	global $wpdb;
	static $ids = null;

	if ( null === $ids ) {
		$ids = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'" ) );
	}

	return $ids;
}

/** IDs of products that have any of the given terms (categories include their sub-categories). */
function promo_controller_term_product_ids( $taxonomy, array $term_ids ) {
	global $wpdb;

	if ( 'product_cat' === $taxonomy ) {
		foreach ( $term_ids as $term_id ) {
			$children = get_term_children( (int) $term_id, $taxonomy );
			if ( is_array( $children ) ) {
				$term_ids = array_merge( $term_ids, $children );
			}
		}
	}
	$term_ids = array_values( array_unique( array_filter( array_map( 'absint', $term_ids ) ) ) );
	if ( ! $term_ids ) {
		return array();
	}

	$in = implode( ',', array_fill( 0, count( $term_ids ), '%d' ) );

	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT tr.object_id FROM {$wpdb->term_relationships} tr
		INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
		WHERE tt.taxonomy = %s AND tt.term_id IN ( $in )",
		array_merge( array( $taxonomy ), $term_ids )
	) ) );
}

/** Applies one rule to a list of product IDs. */
function promo_controller_apply_rule( array $ids, array $rule ) {
	global $wpdb;

	$value  = $rule['value'];
	$keep   = true; // False removes the matched products instead of keeping them.
	$lookup = $wpdb->prefix . 'wc_product_meta_lookup'; // WooCommerce's indexed price and stock table.

	switch ( $rule['field'] ) {
		case 'tag':
		case 'category':
			$matched = promo_controller_term_product_ids( 'tag' === $rule['field'] ? 'product_tag' : 'product_cat', (array) $value );
			$keep    = 'is' === $rule['op'];
			break;

		case 'price':
			// A variable product keeps its cheapest and dearest variation price, so any variation can match.
			$matched = 'below' === $rule['op']
				? $wpdb->get_col( $wpdb->prepare( "SELECT product_id FROM {$lookup} WHERE min_price < %f", $value ) )
				: $wpdb->get_col( $wpdb->prepare( "SELECT product_id FROM {$lookup} WHERE max_price >= %f", $value ) );
			break;

		case 'sale':
			$matched = wc_get_product_ids_on_sale();
			$keep    = 'is' === $rule['op'];
			break;

		case 'discount':
			$matched = $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT IF( p.post_type = 'product_variation', p.post_parent, p.ID )
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = '_regular_price'
				INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_price'
				WHERE p.post_type IN ( 'product', 'product_variation' ) AND p.post_status = 'publish'
				AND r.meta_value + 0 > 0 AND s.meta_value <> ''
				AND ROUND( ( r.meta_value - s.meta_value ) / r.meta_value * 100 ) >= %f",
				$value
			) );
			$keep = 'min' === $rule['op'];
			break;

		case 'stock':
			$matched = $wpdb->get_col( "SELECT product_id FROM {$lookup} WHERE stock_status = 'outofstock'" );
			$keep    = 'not' === $rule['op'];
			break;

		case 'added':
			$since   = wp_date( 'Y-m-d H:i:s', time() - absint( $value ) * DAY_IN_SECONDS );
			$matched = $wpdb->get_col( $wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND post_date > %s",
				$since
			) );
			$keep = 'within' === $rule['op'];
			break;

		default:
			return $ids;
	}

	$matched = array_map( 'intval', $matched );

	return array_values( $keep ? array_intersect( $ids, $matched ) : array_diff( $ids, $matched ) );
}

/** Part of every cached page list. Changes whenever something a rule looks at changes. */
function promo_controller_rules_version() {
	return (string) get_option( 'promo_controller_rules_version', '1' );
}

/** Marks every cached page list as outdated, once per request however many products change. */
function promo_controller_invalidate_page_products() {
	static $queued = false;

	if ( $queued ) {
		return;
	}
	$queued = true;
	add_action( 'shutdown', function () {
		update_option( 'promo_controller_rules_version', (string) microtime( true ) );
	} );
}

// Product, variation, price, stock, sale and term changes outdate the lists.
foreach ( array(
	'woocommerce_new_product',
	'woocommerce_update_product',
	'woocommerce_new_product_variation',
	'woocommerce_update_product_variation',
	'woocommerce_product_set_stock_status',
	'woocommerce_variation_set_stock_status',
	'woocommerce_scheduled_sales',
	'deleted_post',
	'trashed_post',
	'untrashed_post',
	'edited_product_cat',
	'edited_product_tag',
	'delete_product_cat',
	'delete_product_tag',
) as $promo_controller_hook ) {
	add_action( $promo_controller_hook, 'promo_controller_invalidate_page_products' );
}

add_action( 'set_object_terms', function ( $object_id, $terms, $tt_ids, $taxonomy ) {
	if ( in_array( $taxonomy, array( 'product_cat', 'product_tag' ), true ) ) {
		promo_controller_invalidate_page_products();
	}
}, 10, 4 );

/**
 * IDs of the products a page lists.
 *
 * The result is kept for a few minutes and thrown away as soon as a product, price,
 * stock or term changes (see promo_controller_invalidate_page_products), so the
 * queries behind the rules run once, not on every page view.
 *
 * @param array $page Page data, see promo_controller_page_data().
 */
function promo_controller_page_product_ids( array $page ) {
	static $cache = array();

	$key = md5( wp_json_encode( array( $page['tags'], $page['rules'] ) ) );

	if ( ! isset( $cache[ $key ] ) ) {
		$transient = 'promoctl_ids_' . $key;
		$stored    = get_transient( $transient );
		if ( is_array( $stored ) && isset( $stored['v'], $stored['ids'] ) && promo_controller_rules_version() === $stored['v'] ) {
			$ids = $stored['ids'];
		} else {
			$ids = array();
			if ( $page['tags'] || $page['rules'] ) {
				$ids = $page['tags']
					? array_values( array_intersect( promo_controller_published_product_ids(), promo_controller_term_product_ids( 'product_tag', $page['tags'] ) ) )
					: promo_controller_published_product_ids();
				foreach ( $page['rules'] as $rule ) {
					if ( ! $ids ) {
						break;
					}
					$ids = promo_controller_apply_rule( $ids, $rule );
				}
			}
			$ids = array_map( 'intval', $ids );
			set_transient( $transient, array( 'v' => promo_controller_rules_version(), 'ids' => $ids ), 15 * MINUTE_IN_SECONDS );
		}
		$cache[ $key ] = $ids;
	}

	return $cache[ $key ];
}

/** The same IDs as array keys, for fast "is this product listed" checks. */
function promo_controller_page_product_set( array $page ) {
	static $sets = array();

	$key = md5( wp_json_encode( array( $page['tags'], $page['rules'] ) ) );
	if ( ! isset( $sets[ $key ] ) ) {
		$sets[ $key ] = array_flip( promo_controller_page_product_ids( $page ) );
	}

	return $sets[ $key ];
}
