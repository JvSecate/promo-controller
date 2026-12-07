<?php
/**
 * Edit screen and list of promo pages, and the plugin settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'add_meta_boxes_' . PROMO_CONTROLLER_POST_TYPE, function () {
	remove_meta_box( 'slugdiv', PROMO_CONTROLLER_POST_TYPE, 'normal' );
	add_meta_box( 'promoctl_page', __( 'Page settings', 'promo-controller' ), 'promo_controller_page_metabox', PROMO_CONTROLLER_POST_TYPE, 'normal', 'high' );
	add_meta_box( 'promoctl_page_badge', __( 'Product badge', 'promo-controller' ), 'promo_controller_page_badge_metabox', PROMO_CONTROLLER_POST_TYPE, 'normal' );
	add_meta_box( 'promoctl_page_banners', __( 'Banners', 'promo-controller' ), 'promo_controller_page_banners_metabox', PROMO_CONTROLLER_POST_TYPE, 'normal' );
} );

function promo_controller_page_metabox( $post ) {
	wp_nonce_field( 'promoctl_page', 'promoctl_page_nonce' );
	$type     = promo_controller_page_type( $post->ID );
	$selected = array_map( 'absint', (array) get_post_meta( $post->ID, '_promoctl_tags', true ) );
	$tags     = get_terms( array( 'taxonomy' => 'product_tag', 'hide_empty' => false ) );

	echo '<p><label><strong>' . esc_html__( 'Type', 'promo-controller' ) . '</strong><br><select name="promoctl_type">';
	foreach ( promo_controller_page_types() as $value => $label ) {
		printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $type, $value, false ), esc_html( $label ) );
	}
	echo '</select></label></p>';

	printf(
		'<p><label><strong>%s</strong><br><input type="text" class="regular-text" name="post_name" value="%s"></label></p>',
		esc_html__( 'Address (slug)', 'promo-controller' ),
		esc_attr( $post->post_name )
	);
	if ( 'publish' === $post->post_status ) {
		$url = promo_controller_page_url( $post );
		echo '<p><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $url ) . '</a></p>';
	}

	echo '<p><strong>' . esc_html__( 'Product tags', 'promo-controller' ) . '</strong><br>';
	echo '<span class="description">' . esc_html__( 'The page lists products that have any of these tags.', 'promo-controller' ) . '</span></p>';
	echo '<div class="promoctl-tags">';
	foreach ( is_wp_error( $tags ) ? array() : $tags as $tag ) {
		printf(
			'<label><input type="checkbox" name="promoctl_tags[]" value="%d" %s> %s</label>',
			absint( $tag->term_id ),
			checked( in_array( $tag->term_id, $selected, true ), true, false ),
			esc_html( $tag->name )
		);
	}
	echo '</div>';
	echo '<p><label>' . esc_html__( 'New tags, separated by commas', 'promo-controller' ) . '<br><input type="text" class="regular-text" name="promoctl_new_tags"></label></p>';

	foreach ( array(
		'start' => __( 'Start date (optional)', 'promo-controller' ),
		'end'   => __( 'End date (optional, included)', 'promo-controller' ),
	) as $key => $label ) {
		printf(
			'<p><label><strong>%s</strong><br><input type="date" name="promoctl_%s" value="%s"></label></p>',
			esc_html( $label ),
			esc_attr( $key ),
			esc_attr( get_post_meta( $post->ID, '_promoctl_' . $key, true ) )
		);
	}
}

function promo_controller_page_banners_metabox( $post ) {
	foreach ( promo_controller_term_banner_positions() as $position => $heading ) {
		echo '<h3>' . esc_html( $heading ) . '</h3>';
		promo_controller_banner_fields( 'promoctl_banner[' . $position . ']', promo_controller_get_banner( 'page', $post->ID, $position ) );
	}
}

add_action( 'save_post_' . PROMO_CONTROLLER_POST_TYPE, function ( $post_id ) {
	if ( ! isset( $_POST['promoctl_page_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['promoctl_page_nonce'] ) ), 'promoctl_page' )
		|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
		|| wp_is_post_revision( $post_id )
		|| ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$type = isset( $_POST['promoctl_type'] ) ? sanitize_key( wp_unslash( $_POST['promoctl_type'] ) ) : 'promo';
	update_post_meta( $post_id, '_promoctl_type', isset( promo_controller_page_types()[ $type ] ) ? $type : 'promo' );

	$tags = isset( $_POST['promoctl_tags'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['promoctl_tags'] ) ) : array();
	$new  = isset( $_POST['promoctl_new_tags'] ) ? sanitize_text_field( wp_unslash( $_POST['promoctl_new_tags'] ) ) : '';
	foreach ( array_filter( array_map( 'trim', explode( ',', $new ) ) ) as $name ) {
		$term = term_exists( $name, 'product_tag' );
		$term = $term ? $term : wp_insert_term( $name, 'product_tag' );
		if ( ! is_wp_error( $term ) ) {
			$tags[] = (int) $term['term_id'];
		}
	}
	update_post_meta( $post_id, '_promoctl_tags', array_values( array_unique( array_filter( $tags ) ) ) );

	foreach ( array( 'start', 'end' ) as $key ) {
		$date = isset( $_POST[ 'promoctl_' . $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'promoctl_' . $key ] ) ) : '';
		preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date )
			? update_post_meta( $post_id, '_promoctl_' . $key, $date )
			: delete_post_meta( $post_id, '_promoctl_' . $key );
	}

	promo_controller_save_page_badge( $post_id, isset( $_POST['promoctl_page_badge'] ) ? (array) wp_unslash( $_POST['promoctl_page_badge'] ) : array() );

	$banners = isset( $_POST['promoctl_banner'] ) ? (array) wp_unslash( $_POST['promoctl_banner'] ) : array();
	foreach ( array_keys( promo_controller_term_banner_positions() ) as $position ) {
		promo_controller_save_banner( 'page', $post_id, $position, (array) ( $banners[ $position ] ?? array() ) );
	}
} );

add_filter( 'manage_' . PROMO_CONTROLLER_POST_TYPE . '_posts_columns', function ( $columns ) {
	return array(
		'cb'             => $columns['cb'],
		'title'          => $columns['title'],
		'promoctl_type'  => __( 'Type', 'promo-controller' ),
		'promoctl_state' => __( 'Visible today', 'promo-controller' ),
		'promoctl_url'   => __( 'Address', 'promo-controller' ),
	);
} );

add_action( 'manage_' . PROMO_CONTROLLER_POST_TYPE . '_posts_custom_column', function ( $column, $post_id ) {
	$page = promo_controller_page_data( get_post( $post_id ) );

	if ( 'promoctl_type' === $column ) {
		echo esc_html( promo_controller_page_types()[ $page['type'] ] );
	} elseif ( 'promoctl_state' === $column ) {
		echo esc_html( $page['active'] ? __( 'Yes', 'promo-controller' ) : __( 'No', 'promo-controller' ) );
	} elseif ( 'promoctl_url' === $column && $page['slug'] ) {
		echo '<a href="' . esc_url( $page['url'] ) . '">' . esc_html( wp_make_link_relative( $page['url'] ) ) . '</a>';
	}
}, 10, 2 );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	$screen = get_current_screen();
	if ( $screen && PROMO_CONTROLLER_POST_TYPE === $screen->post_type && in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		promo_controller_enqueue_media_assets();
	}
} );

add_action( 'admin_menu', function () {
	add_submenu_page(
		'promo-controller',
		__( 'Settings', 'promo-controller' ),
		__( 'Settings', 'promo-controller' ),
		'manage_woocommerce',
		'promo-controller-settings',
		'promo_controller_settings_page'
	);
}, 20 );

function promo_controller_settings_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	echo '<div class="wrap"><h1>' . esc_html__( 'Settings', 'promo-controller' ) . '</h1>';

	if ( isset( $_POST['promoctl_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['promoctl_settings_nonce'] ) ), 'promoctl_settings' ) ) {
		$input = isset( $_POST['promoctl_bases'] ) ? (array) wp_unslash( $_POST['promoctl_bases'] ) : array();
		update_option( 'promo_controller_bases', array_map( 'sanitize_title', $input ) );
		// The new rewrite rules are flushed on the next request.
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Saved.', 'promo-controller' ) . '</p></div>';
	}

	echo '<form method="post">';
	wp_nonce_field( 'promoctl_settings', 'promoctl_settings_nonce' );
	echo '<table class="form-table" role="presentation">';
	$bases = promo_controller_bases();
	foreach ( array(
		'promo'      => __( 'Address base of special offers', 'promo-controller' ),
		'collection' => __( 'Address base of collections', 'promo-controller' ),
	) as $type => $label ) {
		printf(
			'<tr><th scope="row"><label for="promoctl-base-%1$s">%2$s</label></th><td><input id="promoctl-base-%1$s" name="promoctl_bases[%1$s]" value="%3$s"></td></tr>',
			esc_attr( $type ),
			esc_html( $label ),
			esc_attr( $bases[ $type ] )
		);
	}
	echo '</table>';
	submit_button();
	echo '</form></div>';
}
