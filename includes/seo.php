<?php
/**
 * Search engine title, description, address and sitemap entries of promo and collection pages.
 *
 * The pages are rewrites of the product archive, so without this they are described as the shop.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function promo_controller_seo_default_description() {
	return __( 'See {name} at {store}. Compare models and prices and choose yours.', 'promo-controller' );
}

/** Title without the store name: the page's own search title, else its name. */
function promo_controller_seo_title( array $page ) {
	$title = trim( (string) get_post_meta( $page['id'], '_promoctl_seo_title', true ) );

	return html_entity_decode( $title ? $title : wp_strip_all_tags( $page['title'] ), ENT_QUOTES, 'UTF-8' );
}

/** The page's own search description, else its text, else the template from the settings. */
function promo_controller_seo_description( array $page ) {
	$text = trim( (string) get_post_meta( $page['id'], '_promoctl_seo_description', true ) );
	if ( ! $text ) {
		$content = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $page['description'] ) ) ) );
		$text    = wp_html_excerpt( $content, 160, '…' );
	}
	if ( ! $text ) {
		$template = (string) get_option( 'promo_controller_seo_description', '' );
		$text     = strtr( $template ? $template : promo_controller_seo_default_description(), array(
			'{name}'  => wp_strip_all_tags( $page['title'] ),
			'{store}' => get_bloginfo( 'name' ),
		) );
	}

	return html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
}

/** Address of the listing being viewed, including its page number. */
function promo_controller_seo_url( array $page ) {
	$paged = (int) get_query_var( 'paged' );
	if ( $paged < 2 ) {
		return $page['url'];
	}
	if ( ! get_option( 'permalink_structure' ) ) {
		return add_query_arg( 'paged', $paged, $page['url'] );
	}

	return user_trailingslashit( trailingslashit( $page['url'] ) . 'page/' . $paged );
}

function promo_controller_seo_document_title( $title ) {
	$page = is_admin() ? null : promo_controller_current_page();
	if ( ! $page ) {
		return $title;
	}

	$parts = array( promo_controller_seo_title( $page ) );
	$paged = (int) get_query_var( 'paged' );
	if ( $paged > 1 ) {
		/* translators: %d: page number */
		$parts[] = sprintf( __( 'Page %d', 'promo-controller' ), $paged );
	}
	$parts[] = get_bloginfo( 'name' );

	return esc_html( implode( ' - ', $parts ) );
}
add_filter( 'pre_get_document_title', 'promo_controller_seo_document_title', 20 );
// The SEO Framework removes every other title filter and offers its own.
add_filter( 'the_seo_framework_pre_get_document_title', 'promo_controller_seo_document_title' );

// The SEO Framework: every tag it prints about the page.
add_filter( 'the_seo_framework_meta_render_data', function ( $tags ) {
	$page = promo_controller_current_page();
	if ( ! $page ) {
		return $tags;
	}

	$url         = promo_controller_seo_url( $page );
	$title       = promo_controller_seo_title( $page );
	$description = promo_controller_seo_description( $page );

	$tags['description'] = array( 'attributes' => array( 'name' => 'description', 'content' => $description ) );
	$tags['canonical']   = array( 'tag' => 'link', 'attributes' => array( 'rel' => 'canonical', 'href' => $url ) );

	// Social tags only when they are switched on.
	if ( isset( $tags['og:title'] ) ) {
		$tags['og:title']['attributes']['content'] = $title;
		$tags['og:description']                    = array( 'attributes' => array( 'property' => 'og:description', 'content' => $description ) );
		$tags['og:url']                            = array( 'attributes' => array( 'property' => 'og:url', 'content' => $url ) );
	}
	if ( isset( $tags['twitter:title'] ) ) {
		$tags['twitter:title']['attributes']['content'] = $title;
		$tags['twitter:description']                    = array( 'attributes' => array( 'name' => 'twitter:description', 'content' => $description ) );
	}

	// These would point at the shop's pages.
	unset( $tags['prev'], $tags['next'], $tags['shortlink'] );

	return $tags;
} );

// The SEO Framework's structured data, which also names the shop.
add_filter( 'the_seo_framework_schema_graph_data', function ( $graph, $args = null ) {
	$page = null === $args ? promo_controller_current_page() : null;
	if ( ! $page ) {
		return $graph;
	}

	$url   = promo_controller_seo_url( $page );
	$title = promo_controller_seo_title( $page );

	foreach ( $graph as &$entity ) {
		$type = $entity['@type'] ?? '';
		if ( 'CollectionPage' !== $type && 'WebPage' !== $type ) {
			continue;
		}

		$old                   = $entity['url'] ?? '';
		$entity['@id']         = $url;
		$entity['url']         = $url;
		$entity['name']        = $title;
		$entity['description'] = promo_controller_seo_description( $page );
		if ( isset( $entity['potentialAction']['target'] ) && $entity['potentialAction']['target'] === $old ) {
			$entity['potentialAction']['target'] = $url;
		}

		// The last breadcrumb is the page itself.
		if ( isset( $entity['breadcrumb']['itemListElement'][0] ) ) {
			$last = count( $entity['breadcrumb']['itemListElement'] ) - 1;

			$entity['breadcrumb']['@id']                              = $url . '#breadcrumb';
			$entity['breadcrumb']['itemListElement'][ $last ]['name'] = wp_strip_all_tags( $page['title'] );
		}
	}
	unset( $entity );

	return $graph;
}, 10, 2 );

// Active pages that list at least one product.
add_filter( 'the_seo_framework_sitemap_additional_urls', function ( $urls ) {
	foreach ( promo_controller_get_pages() as $page ) {
		if ( promo_controller_page_product_ids( $page ) ) {
			$urls[] = $page['url'];
		}
	}

	return $urls;
} );

function promo_controller_seo_refresh_sitemap() {
	if ( function_exists( 'tsf' ) ) {
		tsf()->sitemap()->cache()->clear_sitemap_caches();
	}
}

// The sitemap is cached for days, while pages start and end by date.
add_action( 'wp_loaded', function () {
	$signature = PROMO_CONTROLLER_VERSION . ':' . get_option( 'promo_controller_pages_version', '1' ) . ':' . current_time( 'Y-m-d' );
	if ( get_option( 'promo_controller_sitemap' ) !== $signature ) {
		update_option( 'promo_controller_sitemap', $signature );
		promo_controller_seo_refresh_sitemap();
	}
} );
