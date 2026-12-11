<?php
/**
 * Product image badges.
 *
 * Left: up to two badges, in this order: tag badges, discount percentage (per product), "New".
 * Right: the badge of the first active promo page that lists the product.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function promo_controller_badge_settings() {
	$stored = (array) get_option( 'promo_controller_badges', array() );

	return array_merge(
		array(
			'left_x'         => 0,
			'left_y'         => 20,
			'discount_bg'    => '#a72323',
			'discount_color' => '#ffffff',
			'new_enabled'    => 0,
			'new_days'       => 30,
			'new_label'      => __( 'New', 'promo-controller' ),
			'new_bg'         => '#222222',
			'new_color'      => '#ffffff',
		),
		$stored
	);
}

function promo_controller_sanitize_badge_settings( array $input ) {
	$label = sanitize_text_field( $input['new_label'] ?? '' );

	return array_filter(
		array(
			'left_x'         => min( 80, absint( $input['left_x'] ?? 0 ) ),
			'left_y'         => min( 80, absint( $input['left_y'] ?? 20 ) ),
			'discount_bg'    => sanitize_hex_color( $input['discount_bg'] ?? '' ),
			'discount_color' => sanitize_hex_color( $input['discount_color'] ?? '' ),
			'new_enabled'    => empty( $input['new_enabled'] ) ? 0 : 1,
			'new_days'       => max( 1, absint( $input['new_days'] ?? 30 ) ),
			'new_label'      => $label,
			'new_bg'         => sanitize_hex_color( $input['new_bg'] ?? '' ),
			'new_color'      => sanitize_hex_color( $input['new_color'] ?? '' ),
		),
		function ( $value ) {
			return null !== $value && '' !== $value;
		}
	);
}

/** Badge of a product tag. */
function promo_controller_tag_badge( $term_id ) {
	return array_merge(
		array(
			'enabled'  => 0,
			'label'    => '',
			'bg'       => '#222222',
			'color'    => '#ffffff',
			'priority' => 10,
		),
		array_filter(
			(array) get_term_meta( $term_id, '_promoctl_badge', true ),
			function ( $value ) {
				return null !== $value && '' !== $value;
			}
		)
	);
}

function promo_controller_save_tag_badge( $term_id, array $input ) {
	$badge = array(
		'enabled'  => empty( $input['enabled'] ) ? 0 : 1,
		'label'    => sanitize_text_field( $input['label'] ?? '' ),
		'bg'       => (string) sanitize_hex_color( $input['bg'] ?? '' ),
		'color'    => (string) sanitize_hex_color( $input['color'] ?? '' ),
		'priority' => (int) ( $input['priority'] ?? 10 ),
	);

	if ( ! $badge['enabled'] && '' === $badge['label'] ) {
		delete_term_meta( $term_id, '_promoctl_badge' );
		return;
	}
	update_term_meta( $term_id, '_promoctl_badge', $badge );
}

/** Right-hand badge settings of a promo page. */
function promo_controller_page_badge( $page_id ) {
	return array_merge(
		array(
			'enabled'     => 1,
			'shape'       => 'rect',
			'text'        => '',
			'bg'          => '#555555',
			'color'       => '#ffffff',
			'image'       => 0,
			'video'       => 0,
			'video_apple' => 0,
			'width'       => 80,
			'offset'      => 0,
		),
		array_filter(
			(array) get_post_meta( $page_id, '_promoctl_badge', true ),
			function ( $value ) {
				return null !== $value && '' !== $value;
			}
		)
	);
}

/** Video attachment of a given mime list, or 0. */
function promo_controller_badge_video_id( $id, array $mimes ) {
	$id = absint( $id );

	return $id && in_array( get_post_mime_type( $id ), $mimes, true ) ? $id : 0;
}

function promo_controller_save_page_badge( $page_id, array $input ) {
	$image = absint( $input['image'] ?? 0 );

	update_post_meta( $page_id, '_promoctl_badge', array(
		'enabled'     => empty( $input['enabled'] ) ? 0 : 1,
		'shape'       => 'square' === ( $input['shape'] ?? '' ) ? 'square' : 'rect',
		'text'        => sanitize_text_field( $input['text'] ?? '' ),
		'bg'          => (string) sanitize_hex_color( $input['bg'] ?? '' ),
		'color'       => (string) sanitize_hex_color( $input['color'] ?? '' ),
		'image'       => promo_controller_is_valid_media( 'image', $image ) ? $image : 0,
		'video'       => promo_controller_badge_video_id( $input['video'] ?? 0, array( 'video/webm' ) ),
		'video_apple' => promo_controller_badge_video_id( $input['video_apple'] ?? 0, array( 'video/quicktime', 'video/mp4' ) ),
		'width'       => max( 30, min( 200, absint( $input['width'] ?? 80 ) ) ),
		'offset'      => min( 40, absint( $input['offset'] ?? 0 ) ),
	) );
}

/** Largest discount of a product on sale, in whole percent. */
function promo_controller_discount_percent( WC_Product $product ) {
	if ( ! $product->is_on_sale() ) {
		return 0;
	}

	$pairs = array();
	if ( $product->is_type( 'variable' ) ) {
		$prices = $product->get_variation_prices();
		foreach ( $prices['price'] as $variation_id => $price ) {
			$pairs[] = array( $prices['regular_price'][ $variation_id ] ?? 0, $price );
		}
	} else {
		$pairs[] = array( $product->get_regular_price(), $product->get_price() );
	}

	$best = 0;
	foreach ( $pairs as list( $regular, $price ) ) {
		if ( (float) $regular > 0 && '' !== $price ) {
			$best = max( $best, (int) round( ( (float) $regular - (float) $price ) / (float) $regular * 100 ) );
		}
	}

	return $best;
}

function promo_controller_product_is_new( WC_Product $product ) {
	$mode = $product->get_meta( '_promoctl_new' );
	if ( 'always' === $mode ) {
		return true;
	}

	$settings = promo_controller_badge_settings();
	$created  = $product->get_date_created();
	if ( 'never' === $mode || ! $settings['new_enabled'] || ! $created ) {
		return false;
	}

	return time() - $created->getTimestamp() <= (int) $settings['new_days'] * DAY_IN_SECONDS;
}

/**
 * The left badges of a product, at most two, manual tag badges first.
 *
 * @return array<int, array{type:string,text:string,bg:string,color:string}> type: tag, discount or new.
 */
function promo_controller_left_badges( WC_Product $product ) {
	$tags = array();
	foreach ( $product->get_tag_ids() as $term_id ) {
		$badge = promo_controller_tag_badge( $term_id );
		if ( $badge['enabled'] && '' !== $badge['label'] ) {
			$tags[] = $badge;
		}
	}
	usort( $tags, function ( $a, $b ) {
		return $a['priority'] <=> $b['priority'];
	} );

	$badges = array();
	foreach ( $tags as $badge ) {
		$badges[] = array( 'type' => 'tag', 'text' => $badge['label'], 'bg' => $badge['bg'], 'color' => $badge['color'] );
	}

	$settings = promo_controller_badge_settings();
	if ( 'yes' === $product->get_meta( '_promoctl_discount' ) ) {
		$percent = promo_controller_discount_percent( $product );
		if ( $percent > 0 ) {
			$badges[] = array( 'type' => 'discount', 'text' => '-' . $percent . '%', 'bg' => $settings['discount_bg'], 'color' => $settings['discount_color'] );
		}
	}

	if ( promo_controller_product_is_new( $product ) ) {
		$badges[] = array( 'type' => 'new', 'text' => $settings['new_label'], 'bg' => $settings['new_bg'], 'color' => $settings['new_color'] );
	}

	return array_slice( $badges, 0, 2 );
}

/** The right badge: from the first active page (lowest Order) with a badge that lists the product. */
function promo_controller_right_badge( WC_Product $product ) {
	static $pages = null;
	if ( null === $pages ) {
		$pages = array();
		foreach ( promo_controller_get_pages() as $page ) {
			$badge = promo_controller_page_badge( $page['id'] );
			if ( $badge['enabled'] && ( $page['tags'] || $page['rules'] ) ) {
				$badge['page'] = $page;
				$badge['text'] = '' !== $badge['text'] ? $badge['text'] : $page['title'];
				$pages[]       = $badge;
			}
		}
	}

	$tags = $product->get_tag_ids();
	foreach ( $pages as $badge ) {
		$page = $badge['page'];
		// Without rules the tags decide, with no extra queries.
		$listed = $page['rules']
			? in_array( $product->get_id(), promo_controller_page_product_ids( $page ), true )
			: (bool) array_intersect( $tags, $page['tags'] );
		if ( $listed ) {
			return $badge;
		}
	}

	return null;
}

function promo_controller_right_badge_html( array $badge ) {
	$text  = '<span class="promoctl-badge__text">' . esc_html( $badge['text'] ) . '</span>';
	$image = $badge['image'] ? wp_get_attachment_image( $badge['image'], 'full', false, array( 'alt' => $badge['text'] ) ) : '';
	$webm  = $badge['video'] ? wp_get_attachment_url( $badge['video'] ) : '';
	$apple = $badge['video_apple'] ? wp_get_attachment_url( $badge['video_apple'] ) : '';
	$media = $image || $webm || $apple;

	$class = 'promoctl-badge promoctl-badge--' . ( 'square' === $badge['shape'] ? 'square' : 'rect' );
	$style = $media
		? '--promoctl-width:' . absint( $badge['width'] ) . 'px'
		: 'background:' . $badge['bg'] . ';color:' . $badge['color'];
	// How far a square icon sticks out of the card corner.
	if ( 'square' === $badge['shape'] && $badge['offset'] ) {
		$style .= ';--promoctl-out:' . absint( $badge['offset'] ) . 'px';
	}
	if ( $media ) {
		$class .= ' promoctl-badge--media';
	}

	// The image, or the text, stays until a video actually plays.
	if ( $media ) {
		$text = '<span class="promoctl-badge__text" style="' . esc_attr( 'display:block;padding:6px 10px;background:' . $badge['bg'] . ';color:' . $badge['color'] ) . '">' . esc_html( $badge['text'] ) . '</span>';
	}
	$content = $image ? $image : $text;
	if ( $webm || $apple ) {
		wp_enqueue_script( 'promo-controller-badges' );
		$content .= sprintf(
			'<video muted loop playsinline preload="none" aria-hidden="true" data-promoctl-webm="%s" data-promoctl-apple="%s" hidden></video>',
			esc_url( $webm ),
			esc_url( $apple )
		);
	}

	return '<span class="' . esc_attr( $class ) . '" style="' . esc_attr( $style ) . '">' . $content . '</span>';
}

/**
 * Badge markup of a product, to print inside a position:relative wrapper.
 *
 * $part: 'all' (default), 'left' for the badges over the image, or 'right' for the
 * corner badge, which cards print outside the image so it can stick out of the card.
 */
function promo_controller_badges_html( $product, $part = 'all' ) {
	if ( ! $product instanceof WC_Product ) {
		return '';
	}

	$html = '';
	$left = 'right' === $part ? array() : promo_controller_left_badges( $product );
	if ( $left ) {
		$settings = promo_controller_badge_settings();
		// Away from the edge the badges become floating boxes with even padding.
		$class = 'promoctl-badges-left' . ( $settings['left_x'] ? ' is-offset' : '' );
		$html .= '<span class="' . $class . '" style="' . esc_attr( sprintf( 'left:%dpx;top:%dpx', $settings['left_x'], $settings['left_y'] ) ) . '">';
		foreach ( $left as $badge ) {
			$style = 'background:' . $badge['bg'] . ';color:' . $badge['color'];
			$html .= '<span class="promoctl-badge promoctl-badge--left" style="' . esc_attr( $style ) . '">' . esc_html( $badge['text'] ) . '</span>';
		}
		$html .= '</span>';
	}

	$right = 'left' === $part ? null : promo_controller_right_badge( $product );
	if ( $right ) {
		$html .= promo_controller_right_badge_html( $right );
	}

	return $html;
}

add_action( 'wp_enqueue_scripts', function () {
	wp_register_script(
		'promo-controller-badges',
		PROMO_CONTROLLER_URL . 'assets/js/badges.js',
		array(),
		promo_controller_asset_version( 'assets/js/badges.js' ),
		true
	);
}, 5 );
