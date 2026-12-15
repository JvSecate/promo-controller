<?php
/**
 * Promo and collection pages.
 *
 * A page is a promoctl_page post. Its address is rewritten to the WooCommerce
 * product archive and filtered by the page's product tags and rules, so the theme's
 * listing template, filters, sorting and pagination work unchanged.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PROMO_CONTROLLER_POST_TYPE = 'promoctl_page';

function promo_controller_page_types() {
	return array(
		'promo'      => __( 'Special offer', 'promo-controller' ),
		'collection' => __( 'Collection', 'promo-controller' ),
	);
}

/** URL base of each page type. */
function promo_controller_bases() {
	$stored   = (array) get_option( 'promo_controller_bases', array() );
	$defaults = array(
		'promo'      => 'offers',
		'collection' => 'collections',
	);

	foreach ( $defaults as $type => $default ) {
		$base              = sanitize_title( $stored[ $type ] ?? '' );
		$defaults[ $type ] = $base ? $base : $default;
	}

	return $defaults;
}

add_action( 'init', function () {
	register_post_type( PROMO_CONTROLLER_POST_TYPE, array(
		'labels'          => array(
			'name'          => __( 'Promo pages', 'promo-controller' ),
			'singular_name' => __( 'Promo page', 'promo-controller' ),
			'add_new'       => __( 'Add page', 'promo-controller' ),
			'add_new_item'  => __( 'Add promo or collection page', 'promo-controller' ),
			'edit_item'     => __( 'Edit page', 'promo-controller' ),
			'all_items'     => __( 'Promo pages', 'promo-controller' ),
			'not_found'     => __( 'No pages found.', 'promo-controller' ),
		),
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => PROMO_CONTROLLER_MENU_PARENT,
		'supports'        => array( 'title', 'editor', 'page-attributes' ),
		'capability_type' => 'product',
		'map_meta_cap'    => true,
	) );

	$bases = promo_controller_bases();
	foreach ( $bases as $type => $base ) {
		$target = 'index.php?post_type=product&promoctl_type=' . $type . '&promoctl_slug=$matches[1]';
		add_rewrite_rule( '^' . $base . '/([^/]+)/page/([0-9]+)/?$', $target . '&paged=$matches[2]', 'top' );
		add_rewrite_rule( '^' . $base . '/([^/]+)/?$', $target, 'top' );
	}
} );

/** Flushes once per version or base change, after every plugin and theme added its rules. */
add_action( 'wp_loaded', function () {
	$signature = PROMO_CONTROLLER_VERSION . ':' . implode( ',', promo_controller_bases() );
	if ( get_option( 'promo_controller_rewrite' ) !== $signature ) {
		flush_rewrite_rules( false );
		update_option( 'promo_controller_rewrite', $signature );
	}
} );

/** Creates the "outlet" tag and page once, after WooCommerce registered its taxonomies. */
add_action( 'init', function () {
	if ( get_option( 'promo_controller_seeded' ) || ! taxonomy_exists( 'product_tag' ) ) {
		return;
	}
	update_option( 'promo_controller_seeded', 1 );

	if ( ! get_option( 'promo_controller_bases' ) ) {
		update_option( 'promo_controller_bases', array(
			'promo'      => sanitize_title( _x( 'offers', 'URL base', 'promo-controller' ) ),
			'collection' => sanitize_title( _x( 'collections', 'URL base', 'promo-controller' ) ),
		) );
	}

	$term = get_term_by( 'slug', 'outlet', 'product_tag' );
	if ( ! $term ) {
		$created = wp_insert_term( 'outlet', 'product_tag', array( 'slug' => 'outlet' ) );
		$term_id = is_wp_error( $created ) ? 0 : (int) $created['term_id'];
	} else {
		$term_id = (int) $term->term_id;
	}

	$page_id = wp_insert_post( array(
		'post_type'   => PROMO_CONTROLLER_POST_TYPE,
		'post_status' => 'publish',
		'post_title'  => 'Outlet',
		'post_name'   => 'outlet',
		'meta_input'  => array(
			'_promoctl_type' => 'promo',
			'_promoctl_tags' => $term_id ? array( $term_id ) : array(),
		),
	) );
	if ( $page_id && ! is_wp_error( $page_id ) ) {
		update_option( 'promo_controller_default_page_id', $page_id );
	}
}, 20 );

function promo_controller_page_url( $page ) {
	$page = get_post( $page );
	$type = promo_controller_page_type( $page->ID );

	if ( ! get_option( 'permalink_structure' ) ) {
		return add_query_arg(
			array(
				'post_type'     => 'product',
				'promoctl_type' => $type,
				'promoctl_slug' => $page->post_name,
			),
			home_url( '/' )
		);
	}

	return home_url( user_trailingslashit( promo_controller_bases()[ $type ] . '/' . $page->post_name ) );
}

function promo_controller_page_type( $page_id ) {
	return 'collection' === get_post_meta( $page_id, '_promoctl_type', true ) ? 'collection' : 'promo';
}

/**
 * Public shape of a page.
 *
 * @return array{id:int,type:string,title:string,slug:string,url:string,description:string,tags:int[],rules:array,start:string,end:string,priority:int,active:bool}
 */
function promo_controller_page_data( WP_Post $page ) {
	$start = (string) get_post_meta( $page->ID, '_promoctl_start', true );
	$end   = (string) get_post_meta( $page->ID, '_promoctl_end', true );
	$today = current_time( 'Y-m-d' );

	return array(
		'id'          => $page->ID,
		'type'        => promo_controller_page_type( $page->ID ),
		'title'       => get_the_title( $page ),
		'slug'        => $page->post_name,
		'url'         => promo_controller_page_url( $page ),
		'description' => $page->post_content ? wpautop( wp_kses_post( $page->post_content ) ) : '',
		'tags'        => array_values( array_filter( array_map( 'absint', (array) get_post_meta( $page->ID, '_promoctl_tags', true ) ) ) ),
		'rules'       => array_values( array_filter( (array) get_post_meta( $page->ID, '_promoctl_rules', true ) ) ),
		'start'       => $start,
		'end'         => $end,
		'priority'    => (int) $page->menu_order,
		'active'      => 'publish' === $page->post_status && ( ! $start || $today >= $start ) && ( ! $end || $today <= $end ),
	);
}

/**
 * Pages ordered by their "Order" field, then title.
 *
 * @param array $args type: "promo", "collection" or "" for both; active: only pages visible today.
 */
function promo_controller_get_pages( array $args = array() ) {
	static $all = null;

	$args += array(
		'type'   => '',
		'active' => true,
	);

	if ( null === $all ) {
		// Every page of every status, kept until a promo page changes (or the day does, since
		// start and end dates decide whether a page is active).
		$key = 'promo_controller_pages_' . get_option( 'promo_controller_pages_version', '1' ) . '_' . current_time( 'Y-m-d' );
		$all = get_transient( $key );

		if ( ! is_array( $all ) ) {
			$posts = get_posts( array(
				'post_type'   => PROMO_CONTROLLER_POST_TYPE,
				'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'numberposts' => 200,
				'orderby'     => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
			) );
			$all = array_map( 'promo_controller_page_data', $posts );
			set_transient( $key, $all, DAY_IN_SECONDS );
		}
	}

	return array_values( array_filter( $all, function ( $page ) use ( $args ) {
		return ( ! $args['active'] || $page['active'] ) && ( ! $args['type'] || $page['type'] === $args['type'] );
	} ) );
}

/** Forget the cached list of promo pages. */
function promo_controller_pages_changed() {
	update_option( 'promo_controller_pages_version', (string) microtime( true ) );
}
add_action( 'save_post_' . PROMO_CONTROLLER_POST_TYPE, 'promo_controller_pages_changed', 99 );
add_action( 'update_option_promo_controller_bases', 'promo_controller_pages_changed' );
foreach ( array( 'deleted_post', 'trashed_post', 'untrashed_post' ) as $promo_controller_hook ) {
	add_action( $promo_controller_hook, function ( $post_id ) {
		if ( PROMO_CONTROLLER_POST_TYPE === get_post_type( $post_id ) ) {
			promo_controller_pages_changed();
		}
	} );
}

/** The seeded outlet page while it is active, otherwise null. */
function promo_controller_get_default_page() {
	$post = get_post( (int) get_option( 'promo_controller_default_page_id' ) );
	if ( ! $post || PROMO_CONTROLLER_POST_TYPE !== $post->post_type ) {
		return null;
	}
	$page = promo_controller_page_data( $post );

	return $page['active'] ? $page : null;
}

/** The page behind the listing being viewed, or null. Editors can preview inactive pages. */
function promo_controller_current_page() {
	static $cache = array();

	$slug = sanitize_title( (string) get_query_var( 'promoctl_slug' ) );
	if ( ! $slug ) {
		return null;
	}

	if ( ! array_key_exists( $slug, $cache ) ) {
		$posts = get_posts( array(
			'post_type'   => PROMO_CONTROLLER_POST_TYPE,
			'name'        => $slug,
			'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'numberposts' => 1,
		) );
		$page = $posts ? promo_controller_page_data( $posts[0] ) : null;
		if ( $page && ( $page['type'] !== get_query_var( 'promoctl_type' ) || ( ! $page['active'] && ! current_user_can( 'edit_post', $page['id'] ) ) ) ) {
			$page = null;
		}
		$cache[ $slug ] = $page;
	}

	return $cache[ $slug ];
}

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'promoctl_type';
	$vars[] = 'promoctl_slug';

	return $vars;
} );

// After the theme's own filters, which may set post__in themselves.
add_action( 'woocommerce_product_query', function ( $query ) {
	if ( ! $query->get( 'promoctl_slug' ) ) {
		return;
	}

	$page = promo_controller_current_page();
	$ids  = $page ? promo_controller_page_product_ids( $page ) : array();

	$others = array_map( 'intval', (array) $query->get( 'post__in' ) );
	if ( $others ) {
		$ids = array_values( array_intersect( $ids, $others ) );
	}
	$query->set( 'post__in', $ids ? $ids : array( 0 ) );
}, 20 );

add_action( 'template_redirect', function () {
	if ( get_query_var( 'promoctl_slug' ) && ! promo_controller_current_page() ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}, 1 );

add_filter( 'woocommerce_page_title', function ( $title ) {
	$page = promo_controller_current_page();

	return $page ? $page['title'] : $title;
} );

add_filter( 'document_title_parts', function ( $parts ) {
	$page = promo_controller_current_page();
	if ( $page ) {
		$parts['title'] = $page['title'];
	}

	return $parts;
}, 20 );
