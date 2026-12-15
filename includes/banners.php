<?php
/**
 * Banner targets, storage, rendering and the fields on the native edit screens.
 *
 * A target is a product category or a promo page (positions "above" and "below"),
 * or a post of a type registered through the promo_controller_banner_post_types
 * filter (single position ""). The plugin menu and the native screens read and write
 * the same meta, so they cannot drift apart.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post types that carry one banner.
 *
 * Filter promo_controller_banner_post_types:
 *   array( 'post_type' => array(
 *       'meta'   => array( field => meta key ),
 *       'extras' => array( 'ratio', 'url' ),
 *       'slots'  => array( slot => array( 'label' => '', 'help' => '' ) ),
 *   ) )
 * Fields without a meta key use _promoctl_{field}.
 */
function promo_controller_banner_post_types() {
	$types = array();

	foreach ( (array) apply_filters( 'promo_controller_banner_post_types', array() ) as $post_type => $config ) {
		$extras = (array) ( $config['extras'] ?? array( 'ratio', 'url' ) );
		$meta   = array();
		foreach ( array_merge( array( 'desktop_image', 'mobile_image', 'desktop_video', 'mobile_video' ), $extras ) as $field ) {
			$meta[ $field ] = $config['meta'][ $field ] ?? '_promoctl_' . $field;
		}
		$types[ sanitize_key( $post_type ) ] = array(
			'meta'   => $meta,
			'extras' => $extras,
			'slots'  => (array) ( $config['slots'] ?? array() ),
		);
	}

	return $types;
}

function promo_controller_term_banner_positions() {
	return array(
		'above' => __( 'Banner above the title', 'promo-controller' ),
		'below' => __( 'Banner below the title and filters', 'promo-controller' ),
	);
}

function promo_controller_term_banner_meta_key( $position ) {
	return (string) apply_filters( 'promo_controller_term_banner_meta_key', '_promoctl_banner_' . $position, $position );
}

/**
 * Stored banner of a target.
 *
 * @param string $type     "term", "page" or "post".
 * @param int    $id       Term or post ID.
 * @param string $position "above" or "below" for terms and pages, "" for posts.
 * @return array Empty fields are omitted.
 */
function promo_controller_get_banner( $type, $id, $position = '' ) {
	$id = absint( $id );
	if ( ! $id ) {
		return array();
	}

	if ( 'term' === $type ) {
		$banner = get_term_meta( $id, promo_controller_term_banner_meta_key( $position ), true );

		return is_array( $banner ) ? array_filter( $banner ) : array();
	}

	if ( 'page' === $type ) {
		$banner = get_post_meta( $id, '_promoctl_banner_' . $position, true );

		return is_array( $banner ) ? array_filter( $banner ) : array();
	}

	$types = promo_controller_banner_post_types();
	$post_type = get_post_type( $id );
	if ( ! isset( $types[ $post_type ] ) ) {
		return array();
	}

	$banner = array();
	foreach ( $types[ $post_type ]['meta'] as $field => $key ) {
		$banner[ $field ] = get_post_meta( $id, $key, true );
	}

	return array_filter( $banner );
}

/** Sanitizes a submitted banner: media IDs, ratio preset or custom ratio, link. */
function promo_controller_sanitize_banner( array $raw ) {
	$banner = array();

	foreach ( promo_controller_media_slots() as $slot => $config ) {
		$id = absint( $raw[ $slot ] ?? 0 );
		if ( promo_controller_is_valid_media( $config['type'], $id ) ) {
			$banner[ $slot ] = $id;
		}
	}

	$ratio = ( $raw['ratio'] ?? '' ) === 'custom' ? ( $raw['ratio_custom'] ?? '' ) : ( $raw['ratio'] ?? '' );
	$ratio = promo_controller_sanitize_ratio( sanitize_text_field( $ratio ) );
	if ( $ratio ) {
		$banner['ratio'] = $ratio;
	}

	$url = esc_url_raw( $raw['url'] ?? '' );
	if ( $url ) {
		$banner['url'] = $url;
	}

	return $banner;
}

function promo_controller_save_banner( $type, $id, $position, array $raw ) {
	$id     = absint( $id );
	$banner = promo_controller_sanitize_banner( $raw );

	if ( 'term' === $type ) {
		$key = promo_controller_term_banner_meta_key( $position );
		$banner ? update_term_meta( $id, $key, $banner ) : delete_term_meta( $id, $key );
		return;
	}

	if ( 'page' === $type ) {
		$key = '_promoctl_banner_' . $position;
		$banner ? update_post_meta( $id, $key, $banner ) : delete_post_meta( $id, $key );
		return;
	}

	$types     = promo_controller_banner_post_types();
	$post_type = get_post_type( $id );
	if ( ! isset( $types[ $post_type ] ) ) {
		return;
	}

	foreach ( $types[ $post_type ]['meta'] as $field => $key ) {
		isset( $banner[ $field ] ) ? update_post_meta( $id, $key, $banner[ $field ] ) : delete_post_meta( $id, $key );
	}
}

/** Admin inputs of one banner, submitted as $name[field]. */
function promo_controller_banner_fields( $name, array $banner, array $extras = array( 'ratio', 'url' ), array $slots = array() ) {
	echo '<div class="promoctl-media-grid">';
	foreach ( promo_controller_media_slots() as $slot => $config ) {
		$config = array_merge( $config, $slots[ $slot ] ?? array() );
		promo_controller_media_field( array_merge( $config, array(
			'name'  => $name . '[' . $slot . ']',
			'value' => $banner[ $slot ] ?? 0,
		) ) );
	}
	echo '</div>';

	if ( in_array( 'ratio', $extras, true ) ) {
		$ratio    = promo_controller_sanitize_ratio( $banner['ratio'] ?? '' );
		$options  = promo_controller_ratio_options();
		$selected = isset( $options[ $ratio ] ) ? $ratio : 'custom';

		echo '<p><label><strong>' . esc_html__( 'Banner aspect ratio', 'promo-controller' ) . '</strong><br><select name="' . esc_attr( $name ) . '[ratio]">';
		foreach ( $options as $option => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $option ), selected( $selected, $option, false ), esc_html( $label ) );
		}
		echo '</select></label> ';
		printf(
			'<label>%s <input type="text" name="%s[ratio_custom]" value="%s" placeholder="5:2" size="8"></label></p>',
			esc_html__( 'Custom ratio (width:height)', 'promo-controller' ),
			esc_attr( $name ),
			esc_attr( 'custom' === $selected ? $ratio : '' )
		);
	}

	if ( in_array( 'url', $extras, true ) ) {
		printf(
			'<p><label><strong>%s</strong><br><input type="url" class="large-text" name="%s[url]" value="%s"></label></p>',
			esc_html__( 'Banner link URL', 'promo-controller' ),
			esc_attr( $name ),
			esc_attr( $banner['url'] ?? '' )
		);
	}
}

/** Fields of a registered post type's banner. */
function promo_controller_post_banner_fields( $post ) {
	$config = promo_controller_banner_post_types()[ $post->post_type ];
	promo_controller_banner_fields( 'promoctl_banner', promo_controller_get_banner( 'post', $post->ID ), $config['extras'], $config['slots'] );
}

/**
 * Wrapped banner markup, or '' when the target has no media.
 *
 * @param array $args class (extra wrapper classes), url (used when the banner has none),
 *                    label (aria-label of a linked banner), image_attrs.
 */
function promo_controller_banner_html( $type, $id, $position = '', array $args = array() ) {
	$banner = promo_controller_get_banner( $type, $id, $position );
	$media  = promo_controller_banner_media_html( $banner, $args['image_attrs'] ?? array() );
	if ( '' === $media ) {
		return '';
	}

	$class = trim( 'promoctl-banner ' . ( $args['class'] ?? '' ) );
	$style = '';
	$ratio = promo_controller_sanitize_ratio( $banner['ratio'] ?? '' );
	if ( $ratio ) {
		$class .= ' has-banner-ratio';
		$style  = ' style="--banner-ratio: ' . esc_attr( str_replace( ':', ' / ', $ratio ) ) . '"';
	}

	$url  = $banner['url'] ?? ( $args['url'] ?? '' );
	$tag  = $url ? 'a' : 'div';
	$link = $url ? ' href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $args['label'] ?? '' ) . '"' : '';

	return '<' . $tag . $link . ' class="' . esc_attr( $class ) . '"' . $style . '>' . $media . '</' . $tag . '>';
}

/** Prints the banner of the product listing being viewed. */
function promo_controller_render_listing_banner( $position, array $args = array() ) {
	$page = promo_controller_current_page();
	if ( $page ) {
		list( $type, $id, $label ) = array( 'page', $page['id'], $page['title'] );
	} elseif ( function_exists( 'is_product_category' ) && is_product_category() ) {
		$term                      = get_queried_object();
		list( $type, $id, $label ) = array( 'term', $term->term_id, $term->name );
	} else {
		return;
	}

	$args += array(
		'label'       => $label,
		'image_attrs' => 'above' === $position ? array( 'loading' => 'eager' ) : array(),
	);

	echo promo_controller_banner_html( $type, $id, $position, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/* Product category edit screen. The category image there is WooCommerce's own field. */
add_action( 'product_cat_edit_form_fields', function ( $term ) {
	foreach ( promo_controller_term_banner_positions() as $position => $heading ) {
		echo '<tr class="form-field"><th scope="row">' . esc_html( $heading ) . '</th><td>';
		promo_controller_banner_fields( 'promoctl_banner[' . $position . ']', promo_controller_get_banner( 'term', $term->term_id, $position ) );
		echo '</td></tr>';
	}
	wp_nonce_field( 'promoctl_term_banner', 'promoctl_term_banner_nonce' );
}, 20 );

add_action( 'edited_product_cat', function ( $term_id ) {
	if ( ! isset( $_POST['promoctl_term_banner_nonce'], $_POST['promoctl_banner'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['promoctl_term_banner_nonce'] ) ), 'promoctl_term_banner' )
		|| ! current_user_can( 'manage_product_terms' ) ) {
		return;
	}

	$input = (array) wp_unslash( $_POST['promoctl_banner'] );
	foreach ( array_keys( promo_controller_term_banner_positions() ) as $position ) {
		promo_controller_save_banner( 'term', $term_id, $position, (array) ( $input[ $position ] ?? array() ) );
	}
} );

/* Edit screen of registered post types. */
add_action( 'add_meta_boxes', function ( $post_type ) {
	if ( ! isset( promo_controller_banner_post_types()[ $post_type ] ) ) {
		return;
	}

	add_meta_box( 'promoctl_banner', __( 'Banner', 'promo-controller' ), function ( $post ) {
		wp_nonce_field( 'promoctl_post_banner', 'promoctl_post_banner_nonce' );
		promo_controller_post_banner_fields( $post );
	}, $post_type, 'normal', 'high' );
} );

add_action( 'save_post', function ( $post_id ) {
	if ( ! isset( $_POST['promoctl_post_banner_nonce'], $_POST['promoctl_banner'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['promoctl_post_banner_nonce'] ) ), 'promoctl_post_banner' )
		|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
		|| wp_is_post_revision( $post_id )
		|| ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	promo_controller_save_banner( 'post', $post_id, '', (array) wp_unslash( $_POST['promoctl_banner'] ) );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}

	$post_screen = in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && isset( promo_controller_banner_post_types()[ $screen->post_type ] );
	$term_screen = 'term.php' === $hook && 'product_cat' === $screen->taxonomy;
	if ( $post_screen || $term_screen ) {
		promo_controller_enqueue_media_assets();
	}
} );
