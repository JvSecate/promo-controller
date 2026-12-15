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

/** IDs of published products, optionally narrowed by extra query arguments. */
function promo_controller_query_product_ids( array $args = array() ) {
	return get_posts( $args + array(
		'post_type'   => 'product',
		'post_status' => 'publish',
		'numberposts' => -1,
		'fields'      => 'ids',
	) );
}

function promo_controller_term_query( $taxonomy, array $term_ids ) {
	return array(
		'tax_query' => array(
			array(
				'taxonomy' => $taxonomy,
				'field'    => 'term_id',
				'terms'    => $term_ids,
			),
		),
	);
}

/** Applies one rule to a list of product IDs. */
function promo_controller_apply_rule( array $ids, array $rule ) {
	global $wpdb;

	$value = $rule['value'];
	$keep  = true; // False removes the matched products instead of keeping them.

	switch ( $rule['field'] ) {
		case 'tag':
		case 'category':
			$matched = promo_controller_query_product_ids( promo_controller_term_query( 'tag' === $rule['field'] ? 'product_tag' : 'product_cat', $value ) );
			$keep    = 'is' === $rule['op'];
			break;

		case 'price':
			// A variable product stores one _price per variation price, so any variation can match.
			$compare = 'below' === $rule['op'] ? '<' : '>=';
			$matched = $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_price' AND meta_value <> '' AND meta_value + 0 {$compare} %f",
				$value
			) );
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
			$matched = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_stock_status' AND meta_value = 'outofstock'" );
			$keep    = 'not' === $rule['op'];
			break;

		case 'added':
			$matched = promo_controller_query_product_ids( array(
				'date_query' => array( array( 'after' => absint( $value ) . ' days ago' ) ),
			) );
			$keep = 'within' === $rule['op'];
			break;

		default:
			return $ids;
	}

	$matched = array_map( 'intval', $matched );

	return array_values( $keep ? array_intersect( $ids, $matched ) : array_diff( $ids, $matched ) );
}

/**
 * IDs of the products a page lists.
 *
 * @param array $page Page data, see promo_controller_page_data().
 */
function promo_controller_page_product_ids( array $page ) {
	static $cache = array();

	if ( ! isset( $cache[ $page['id'] ] ) ) {
		$ids = array();
		if ( $page['tags'] || $page['rules'] ) {
			$query = $page['tags'] ? promo_controller_term_query( 'product_tag', $page['tags'] ) : array();
			$ids   = array_map( 'intval', promo_controller_query_product_ids( $query ) );
			foreach ( $page['rules'] as $rule ) {
				$ids = promo_controller_apply_rule( $ids, $rule );
			}
		}
		$cache[ $page['id'] ] = $ids;
	}

	return $cache[ $page['id'] ];
}
