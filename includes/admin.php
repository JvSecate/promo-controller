<?php
/**
 * Banners screen under WooCommerce Marketing: every banner and category image in one place.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PROMO_CONTROLLER_PAGE = 'promo-controller';

add_action( 'admin_menu', function () {
	$hook = add_submenu_page(
		PROMO_CONTROLLER_MENU_PARENT,
		__( 'Banners', 'promo-controller' ),
		__( 'Promo Banners', 'promo-controller' ),
		'manage_product_terms',
		PROMO_CONTROLLER_PAGE,
		'promo_controller_banners_page'
	);
	add_action( 'load-' . $hook, 'promo_controller_enqueue_media_assets' );
}, 9 ); // After WooCommerce adds the Marketing menu (priority 6).

function promo_controller_edit_url( $type, $id ) {
	return add_query_arg(
		array(
			'page'   => PROMO_CONTROLLER_PAGE,
			'target' => $type,
			'id'     => absint( $id ),
		),
		admin_url( 'admin.php' )
	);
}

/** The target being edited, if it exists and the user may edit it. */
function promo_controller_requested_target( $type, $id ) {
	if ( 'term' === $type ) {
		$term = get_term( $id, 'product_cat' );

		return $term instanceof WP_Term && current_user_can( 'manage_product_terms' ) ? $term : null;
	}

	$post = in_array( $type, array( 'post', 'page' ), true ) ? get_post( $id ) : null;
	if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
		return null;
	}
	$allowed = 'page' === $type ? PROMO_CONTROLLER_POST_TYPE === $post->post_type : isset( promo_controller_banner_post_types()[ $post->post_type ] );

	return $allowed ? $post : null;
}

add_action( 'admin_post_promoctl_save_banners', function () {
	$type = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( $_POST['target'] ) ) : '';
	$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	check_admin_referer( 'promoctl_save_banners_' . $type . '_' . $id );

	if ( ! promo_controller_requested_target( $type, $id ) ) {
		wp_die( esc_html__( 'You cannot edit this item.', 'promo-controller' ) );
	}

	$input = isset( $_POST['promoctl_banner'] ) ? (array) wp_unslash( $_POST['promoctl_banner'] ) : array();

	if ( 'post' !== $type ) {
		foreach ( array_keys( promo_controller_term_banner_positions() ) as $position ) {
			promo_controller_save_banner( $type, $id, $position, (array) ( $input[ $position ] ?? array() ) );
		}
	}

	if ( 'term' === $type ) {
		// Same term meta WooCommerce uses for the category image.
		$image = isset( $_POST['promoctl_category_image'] ) ? absint( $_POST['promoctl_category_image'] ) : 0;
		promo_controller_is_valid_media( 'image', $image )
			? update_term_meta( $id, 'thumbnail_id', $image )
			: delete_term_meta( $id, 'thumbnail_id' );
	} elseif ( 'post' === $type ) {
		promo_controller_save_banner( 'post', $id, '', $input );
	}

	wp_safe_redirect( add_query_arg( 'updated', '1', promo_controller_edit_url( $type, $id ) ) );
	exit;
} );

function promo_controller_banners_page() {
	$type = isset( $_GET['target'] ) ? sanitize_key( wp_unslash( $_GET['target'] ) ) : '';
	$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	$item = $type ? promo_controller_requested_target( $type, $id ) : null;

	echo '<div class="wrap">';
	if ( $item ) {
		promo_controller_banner_edit_view( $type, $item );
	} else {
		promo_controller_banner_list_view();
	}
	echo '</div>';
}

function promo_controller_banner_edit_view( $type, $item ) {
	$id    = 'term' === $type ? $item->term_id : $item->ID;
	$title = 'term' === $type ? $item->name : get_the_title( $item );

	echo '<h1>' . esc_html( $title ) . '</h1>';
	echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . PROMO_CONTROLLER_PAGE ) ) . '">&larr; ' . esc_html__( 'All banners', 'promo-controller' ) . '</a></p>';
	if ( isset( $_GET['updated'] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'promo-controller' ) . '</p></div>';
	}

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="promoctl_save_banners">';
	echo '<input type="hidden" name="target" value="' . esc_attr( $type ) . '">';
	echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
	wp_nonce_field( 'promoctl_save_banners_' . $type . '_' . $id );

	if ( 'term' === $type ) {
		echo '<h2>' . esc_html__( 'Category image', 'promo-controller' ) . '</h2><div class="promoctl-media-grid">';
		promo_controller_media_field( array(
			'name'  => 'promoctl_category_image',
			'value' => get_term_meta( $id, 'thumbnail_id', true ),
			'label' => __( 'Category image', 'promo-controller' ),
		) );
		echo '</div>';
	}

	if ( 'post' === $type ) {
		promo_controller_post_banner_fields( $item );
	} else {
		foreach ( promo_controller_term_banner_positions() as $position => $heading ) {
			echo '<h2>' . esc_html( $heading ) . '</h2>';
			promo_controller_banner_fields( 'promoctl_banner[' . $position . ']', promo_controller_get_banner( $type, $id, $position ) );
		}
	}

	submit_button();
	echo '</form>';
}

/** Small preview of the first image of a banner. */
function promo_controller_banner_thumb( array $banner ) {
	$id = $banner['desktop_image'] ?? ( $banner['mobile_image'] ?? 0 );
	if ( $id ) {
		return wp_get_attachment_image( $id, 'thumbnail', false, array( 'class' => 'promoctl-thumb' ) );
	}

	return empty( $banner['desktop_video'] ) && empty( $banner['mobile_video'] )
		? '—'
		: esc_html__( 'Video', 'promo-controller' );
}

function promo_controller_banner_list_view() {
	echo '<h1>' . esc_html__( 'Banners', 'promo-controller' ) . '</h1>';

	foreach ( array_keys( promo_controller_banner_post_types() ) as $post_type ) {
		$object = get_post_type_object( $post_type );
		if ( ! $object ) {
			continue;
		}
		$posts = get_posts( array(
			'post_type'      => $post_type,
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => -1,
			'orderby'        => array( 'menu_order' => 'ASC', 'date' => 'ASC' ),
		) );

		echo '<h2>' . esc_html( $object->labels->name ) . '</h2>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'post-new.php?post_type=' . $post_type ) ) . '">' . esc_html( $object->labels->add_new_item ) . '</a></p>';
		echo '<table class="widefat striped promoctl-list"><thead><tr><th>' . esc_html__( 'Name', 'promo-controller' ) . '</th><th>' . esc_html__( 'Banner', 'promo-controller' ) . '</th></tr></thead><tbody>';
		foreach ( $posts as $post ) {
			printf(
				'<tr><td><a href="%s">%s</a></td><td>%s</td></tr>',
				esc_url( promo_controller_edit_url( 'post', $post->ID ) ),
				esc_html( get_the_title( $post ) ),
				promo_controller_banner_thumb( promo_controller_get_banner( 'post', $post->ID ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}
		echo '</tbody></table>';
	}

	$terms     = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
	$positions = promo_controller_term_banner_positions();

	echo '<h2>' . esc_html__( 'Promo pages', 'promo-controller' ) . '</h2>';
	echo '<table class="widefat striped promoctl-list"><thead><tr><th>' . esc_html__( 'Name', 'promo-controller' ) . '</th>';
	foreach ( $positions as $heading ) {
		echo '<th>' . esc_html( $heading ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( promo_controller_get_pages( array( 'active' => false ) ) as $page ) {
		printf( '<tr><td><a href="%s">%s</a></td>', esc_url( promo_controller_edit_url( 'page', $page['id'] ) ), esc_html( $page['title'] ) );
		foreach ( array_keys( $positions ) as $position ) {
			echo '<td>' . promo_controller_banner_thumb( promo_controller_get_banner( 'page', $page['id'], $position ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tr>';
	}
	echo '</tbody></table>';

	echo '<h2>' . esc_html__( 'Product categories', 'promo-controller' ) . '</h2>';
	echo '<table class="widefat striped promoctl-list"><thead><tr><th>' . esc_html__( 'Name', 'promo-controller' ) . '</th><th>' . esc_html__( 'Category image', 'promo-controller' ) . '</th>';
	foreach ( $positions as $heading ) {
		echo '<th>' . esc_html( $heading ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		$image = absint( get_term_meta( $term->term_id, 'thumbnail_id', true ) );
		printf( '<tr><td><a href="%s">%s</a></td>', esc_url( promo_controller_edit_url( 'term', $term->term_id ) ), esc_html( $term->name ) );
		echo '<td>' . ( $image ? wp_get_attachment_image( $image, 'thumbnail', false, array( 'class' => 'promoctl-thumb' ) ) : '—' ) . '</td>';
		foreach ( array_keys( $positions ) as $position ) {
			echo '<td>' . promo_controller_banner_thumb( promo_controller_get_banner( 'term', $term->term_id, $position ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
}
