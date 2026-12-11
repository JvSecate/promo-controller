<?php
/**
 * Badge settings: the Badges screen, product tag fields, product and page boxes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	add_submenu_page(
		PROMO_CONTROLLER_MENU_PARENT,
		__( 'Badges', 'promo-controller' ),
		__( 'Promo Badges', 'promo-controller' ),
		'manage_product_terms',
		'promo-controller-badges',
		'promo_controller_badges_page'
	);
}, 15 );

function promo_controller_color_input( $name, $value, $label ) {
	return sprintf( '<input type="color" name="%s" value="%s" aria-label="%s">', esc_attr( $name ), esc_attr( $value ), esc_attr( $label ) );
}

function promo_controller_badges_page() {
	if ( ! current_user_can( 'manage_product_terms' ) ) {
		return;
	}

	echo '<div class="wrap"><h1>' . esc_html__( 'Badges', 'promo-controller' ) . '</h1>';

	if ( isset( $_POST['promoctl_badges_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['promoctl_badges_nonce'] ) ), 'promoctl_badges' ) ) {
		$settings = isset( $_POST['promoctl_settings'] ) ? (array) wp_unslash( $_POST['promoctl_settings'] ) : array();
		update_option( 'promo_controller_badges', promo_controller_sanitize_badge_settings( $settings ) );

		$tags = isset( $_POST['promoctl_tag'] ) ? (array) wp_unslash( $_POST['promoctl_tag'] ) : array();
		foreach ( $tags as $term_id => $input ) {
			if ( term_exists( (int) $term_id, 'product_tag' ) ) {
				promo_controller_save_tag_badge( (int) $term_id, (array) $input );
			}
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'promo-controller' ) . '</p></div>';
	}

	$settings = promo_controller_badge_settings();
	$bg       = __( 'Background color', 'promo-controller' );
	$color    = __( 'Text color', 'promo-controller' );
	$row      = function ( $label, $field ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $field . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	};
	$number   = function ( $key, $min, $max ) use ( $settings ) {
		return sprintf( '<input type="number" class="small-text" name="promoctl_settings[%s]" value="%d" min="%d" max="%d">', esc_attr( $key ), $settings[ $key ], $min, $max );
	};

	echo '<form method="post">';
	wp_nonce_field( 'promoctl_badges', 'promoctl_badges_nonce' );

	echo '<h2>' . esc_html__( 'Left badge position', 'promo-controller' ) . '</h2><table class="form-table" role="presentation">';
	$row( __( 'Distance from the left edge (px)', 'promo-controller' ), $number( 'left_x', 0, 80 ) . '<p class="description">' . esc_html__( '0 attaches the badge to the edge.', 'promo-controller' ) . '</p>' );
	$row( __( 'Distance from the top (px)', 'promo-controller' ), $number( 'left_y', 0, 80 ) );
	echo '</table>';

	echo '<h2>' . esc_html__( 'Discount percentage', 'promo-controller' ) . '</h2>';
	echo '<p>' . esc_html__( 'Switched on per product, in the Badges box of the product.', 'promo-controller' ) . '</p><table class="form-table" role="presentation">';
	$row( $bg, promo_controller_color_input( 'promoctl_settings[discount_bg]', $settings['discount_bg'], $bg ) );
	$row( $color, promo_controller_color_input( 'promoctl_settings[discount_color]', $settings['discount_color'], $color ) );
	echo '</table>';

	echo '<h2>' . esc_html__( 'New products', 'promo-controller' ) . '</h2><table class="form-table" role="presentation">';
	$row(
		__( 'Automatic', 'promo-controller' ),
		'<label><input type="checkbox" name="promoctl_settings[new_enabled]" value="1" ' . checked( $settings['new_enabled'], 1, false ) . '> ' . esc_html__( 'Show on recently published products', 'promo-controller' ) . '</label>'
	);
	$row( __( 'Days after publishing', 'promo-controller' ), $number( 'new_days', 1, 3650 ) );
	$row( __( 'Badge text', 'promo-controller' ), '<input name="promoctl_settings[new_label]" value="' . esc_attr( $settings['new_label'] ) . '">' );
	$row( $bg, promo_controller_color_input( 'promoctl_settings[new_bg]', $settings['new_bg'], $bg ) );
	$row( $color, promo_controller_color_input( 'promoctl_settings[new_color]', $settings['new_color'], $color ) );
	echo '</table>';

	$terms = get_terms( array( 'taxonomy' => 'product_tag', 'hide_empty' => false ) );
	echo '<h2>' . esc_html__( 'Tag badges', 'promo-controller' ) . '</h2>';
	echo '<p>' . esc_html__( 'A product shows up to two badges. Tag badges come first, lowest priority number on top.', 'promo-controller' ) . '</p>';
	echo '<table class="widefat striped promoctl-list"><thead><tr>';
	foreach ( array( __( 'Tag', 'promo-controller' ), __( 'Show', 'promo-controller' ), __( 'Badge text', 'promo-controller' ), $bg, $color, __( 'Priority', 'promo-controller' ) ) as $heading ) {
		echo '<th>' . esc_html( $heading ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		$badge = promo_controller_tag_badge( $term->term_id );
		$name  = 'promoctl_tag[' . $term->term_id . ']';
		printf(
			'<tr><td>%1$s</td><td><input type="checkbox" name="%2$s[enabled]" value="1" %3$s aria-label="%1$s"></td><td><input name="%2$s[label]" value="%4$s" aria-label="%1$s"></td><td>%5$s</td><td>%6$s</td><td><input type="number" class="small-text" name="%2$s[priority]" value="%7$d" aria-label="%1$s"></td></tr>',
			esc_html( $term->name ),
			esc_attr( $name ),
			checked( $badge['enabled'], 1, false ),
			esc_attr( $badge['label'] ),
			promo_controller_color_input( $name . '[bg]', $badge['bg'], $bg ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			promo_controller_color_input( $name . '[color]', $badge['color'], $color ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			(int) $badge['priority']
		);
	}
	echo '</tbody></table>';

	submit_button();
	echo '</form></div>';
}

/* The same tag badge on the product tag edit screen. */
add_action( 'product_tag_edit_form_fields', function ( $term ) {
	$badge = promo_controller_tag_badge( $term->term_id );
	echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Image badge', 'promo-controller' ) . '</th><td>';
	wp_nonce_field( 'promoctl_tag_badge', 'promoctl_tag_badge_nonce' );
	printf( '<p><label><input type="checkbox" name="promoctl_tag_badge[enabled]" value="1" %s> %s</label></p>', checked( $badge['enabled'], 1, false ), esc_html__( 'Show', 'promo-controller' ) );
	printf( '<p><label>%s<br><input name="promoctl_tag_badge[label]" value="%s"></label></p>', esc_html__( 'Badge text', 'promo-controller' ), esc_attr( $badge['label'] ) );
	printf(
		'<p><label>%s %s</label> <label>%s %s</label></p>',
		esc_html__( 'Background color', 'promo-controller' ),
		promo_controller_color_input( 'promoctl_tag_badge[bg]', $badge['bg'], __( 'Background color', 'promo-controller' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		esc_html__( 'Text color', 'promo-controller' ),
		promo_controller_color_input( 'promoctl_tag_badge[color]', $badge['color'], __( 'Text color', 'promo-controller' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	);
	printf( '<p><label>%s<br><input type="number" class="small-text" name="promoctl_tag_badge[priority]" value="%d"></label></p>', esc_html__( 'Priority', 'promo-controller' ), (int) $badge['priority'] );
	echo '</td></tr>';
} );

add_action( 'edited_product_tag', function ( $term_id ) {
	if ( ! isset( $_POST['promoctl_tag_badge_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['promoctl_tag_badge_nonce'] ) ), 'promoctl_tag_badge' )
		|| ! current_user_can( 'manage_product_terms' ) ) {
		return;
	}

	promo_controller_save_tag_badge( $term_id, isset( $_POST['promoctl_tag_badge'] ) ? (array) wp_unslash( $_POST['promoctl_tag_badge'] ) : array() );
} );

/* Per product switches. */
add_action( 'add_meta_boxes_product', function () {
	add_meta_box( 'promoctl_product_badges', __( 'Badges', 'promo-controller' ), function ( $post ) {
		wp_nonce_field( 'promoctl_product_badges', 'promoctl_product_badges_nonce' );
		$new = get_post_meta( $post->ID, '_promoctl_new', true );

		printf(
			'<p><label><input type="checkbox" name="promoctl_discount" value="yes" %s> %s</label></p>',
			checked( get_post_meta( $post->ID, '_promoctl_discount', true ), 'yes', false ),
			esc_html__( 'Show the discount percentage', 'promo-controller' )
		);
		echo '<p><label>' . esc_html__( '"New" badge', 'promo-controller' ) . '<br><select name="promoctl_new">';
		foreach ( array(
			''       => __( 'Automatic', 'promo-controller' ),
			'always' => __( 'Always show', 'promo-controller' ),
			'never'  => __( 'Never show', 'promo-controller' ),
		) as $value => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $new, $value, false ), esc_html( $label ) );
		}
		echo '</select></label></p>';
	}, 'product', 'side' );
} );

add_action( 'save_post_product', function ( $post_id ) {
	if ( ! isset( $_POST['promoctl_product_badges_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['promoctl_product_badges_nonce'] ) ), 'promoctl_product_badges' )
		|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
		|| ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	empty( $_POST['promoctl_discount'] )
		? delete_post_meta( $post_id, '_promoctl_discount' )
		: update_post_meta( $post_id, '_promoctl_discount', 'yes' );

	$new = isset( $_POST['promoctl_new'] ) ? sanitize_key( wp_unslash( $_POST['promoctl_new'] ) ) : '';
	in_array( $new, array( 'always', 'never' ), true )
		? update_post_meta( $post_id, '_promoctl_new', $new )
		: delete_post_meta( $post_id, '_promoctl_new' );
} );

/* Right badge of a promo page. Saved with the page settings. */
function promo_controller_page_badge_metabox( $post ) {
	$badge = promo_controller_page_badge( $post->ID );

	printf( '<p><label><input type="checkbox" name="promoctl_page_badge[enabled]" value="1" %s> %s</label></p>', checked( $badge['enabled'], 1, false ), esc_html__( 'Show a badge on the products of this page', 'promo-controller' ) );
	echo '<p><label><strong>' . esc_html__( 'Shape', 'promo-controller' ) . '</strong><br><select name="promoctl_page_badge[shape]">';
	foreach ( array(
		'rect'   => __( 'Rectangle at the right edge', 'promo-controller' ),
		'square' => __( 'Square icon in the top right corner', 'promo-controller' ),
	) as $value => $label ) {
		printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $badge['shape'], $value, false ), esc_html( $label ) );
	}
	echo '</select></label></p>';
	printf( '<p><label><strong>%s</strong><br><input name="promoctl_page_badge[text]" value="%s" class="regular-text"></label><br><span class="description">%s</span></p>', esc_html__( 'Badge text', 'promo-controller' ), esc_attr( $badge['text'] ), esc_html__( 'Empty uses the page name.', 'promo-controller' ) );
	printf(
		'<p><label>%s %s</label> <label>%s %s</label></p>',
		esc_html__( 'Background color', 'promo-controller' ),
		promo_controller_color_input( 'promoctl_page_badge[bg]', $badge['bg'], __( 'Background color', 'promo-controller' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		esc_html__( 'Text color', 'promo-controller' ),
		promo_controller_color_input( 'promoctl_page_badge[color]', $badge['color'], __( 'Text color', 'promo-controller' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	);

	echo '<div class="promoctl-media-grid">';
	promo_controller_media_field( array(
		'name'  => 'promoctl_page_badge[image]',
		'value' => $badge['image'],
		'label' => __( 'Image', 'promo-controller' ),
		'help'  => __( 'Replaces the text. Animated WebP or GIF with transparency works on every device.', 'promo-controller' ),
	) );
	promo_controller_media_field( array(
		'name'  => 'promoctl_page_badge[video]',
		'value' => $badge['video'],
		'type'  => 'video',
		'mimes' => array( 'video/webm' ),
		'label' => __( 'Video (WebM)', 'promo-controller' ),
		'help'  => __( 'Transparent WebM. Not shown on iPhone, iPad or Safari.', 'promo-controller' ),
	) );
	promo_controller_media_field( array(
		'name'  => 'promoctl_page_badge[video_apple]',
		'value' => $badge['video_apple'],
		'type'  => 'video',
		'mimes' => array( 'video/quicktime', 'video/mp4' ),
		'label' => __( 'Video for Apple devices', 'promo-controller' ),
		'help'  => __( 'HEVC with transparency (.mov). Optional.', 'promo-controller' ),
	) );
	echo '</div>';

	printf( '<p><label>%s <input type="number" class="small-text" name="promoctl_page_badge[width]" value="%d" min="30" max="200"></label></p>', esc_html__( 'Image or video width (px)', 'promo-controller' ), (int) $badge['width'] );
	printf( '<p><label>%s <input type="number" class="small-text" name="promoctl_page_badge[offset]" value="%d" min="0" max="40"></label><br><span class="description">%s</span></p>', esc_html__( 'Square icon offset (px)', 'promo-controller' ), (int) $badge['offset'], esc_html__( 'How far the square icon sticks out of the product card corner. Leave 0 for the default.', 'promo-controller' ) );
}
