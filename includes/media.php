<?php
/**
 * Banner media: slots, validation, the admin picker and the front-end markup.
 * A banner is an array with desktop_image, mobile_image, desktop_video,
 * mobile_video (attachment IDs), ratio ("W:H" or empty) and url.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Media slots of a banner, with their labels and admin hints. */
function promo_controller_media_slots() {
	return array(
		'desktop_image' => array(
			'type'      => 'image',
			'label'     => __( 'Desktop banner', 'promo-controller' ),
			'help'      => __( 'Wide image, for example 1920×320.', 'promo-controller' ),
			'max_bytes' => 0,
		),
		'mobile_image'  => array(
			'type'      => 'image',
			'label'     => __( 'Mobile banner', 'promo-controller' ),
			'help'      => __( 'For example 1080×540. Optional: the desktop banner is used when empty.', 'promo-controller' ),
			'max_bytes' => 0,
		),
		'desktop_video' => array(
			'type'      => 'video',
			'label'     => __( 'Desktop banner video', 'promo-controller' ),
			'help'      => __( 'MP4 (H.264) or WebM, no audio, up to 6 MB. Optional: plays in a loop over the banner image.', 'promo-controller' ),
			'max_bytes' => 10 * MB_IN_BYTES,
		),
		'mobile_video'  => array(
			'type'      => 'video',
			'label'     => __( 'Mobile banner video', 'promo-controller' ),
			'help'      => __( 'MP4 (H.264) or WebM, no audio, up to 3 MB. Optional: the desktop video is used when empty.', 'promo-controller' ),
			'max_bytes' => 5 * MB_IN_BYTES,
		),
	);
}

function promo_controller_video_mime_types() {
	return array( 'video/mp4', 'video/webm' );
}

function promo_controller_is_video( $attachment_id ) {
	$attachment_id = absint( $attachment_id );

	return $attachment_id
		&& 'attachment' === get_post_type( $attachment_id )
		&& in_array( get_post_mime_type( $attachment_id ), promo_controller_video_mime_types(), true );
}

/** Whether an attachment fits a slot type ("image" or "video"). */
function promo_controller_is_valid_media( $type, $attachment_id ) {
	if ( ! absint( $attachment_id ) ) {
		return false;
	}

	return 'image' === $type ? wp_attachment_is_image( $attachment_id ) : promo_controller_is_video( $attachment_id );
}

/** Attachment data the admin preview needs. */
function promo_controller_media_preview_data( $attachment_id ) {
	$data = wp_prepare_attachment_for_js( absint( $attachment_id ) );
	if ( ! $data ) {
		return null;
	}

	$preview = $data['url'];
	if ( ! empty( $data['sizes']['medium']['url'] ) ) {
		$preview = $data['sizes']['medium']['url'];
	} elseif ( ! empty( $data['sizes']['large']['url'] ) ) {
		$preview = $data['sizes']['large']['url'];
	}

	return array(
		'id'       => $data['id'],
		'type'     => $data['type'],
		'url'      => $data['url'],
		'preview'  => $preview,
		'filename' => $data['filename'],
		'mime'     => $data['mime'],
		'width'    => $data['width'] ?? 0,
		'height'   => $data['height'] ?? 0,
		'filesize' => $data['filesizeInBytes'] ?? 0,
		'length'   => $data['fileLength'] ?? '',
	);
}

/** Media Library picker with a live preview. */
function promo_controller_media_field( array $args ) {
	$type = $args['type'] ?? 'image';
	$id   = absint( $args['value'] ?? 0 );
	$mimes = (array) ( $args['mimes'] ?? array() );
	$valid = $mimes ? $id && in_array( get_post_mime_type( $id ), $mimes, true ) : promo_controller_is_valid_media( $type, $id );
	$data  = $valid ? promo_controller_media_preview_data( $id ) : null;

	printf(
		'<div class="promoctl-media" data-promoctl-media data-type="%1$s" data-max-bytes="%2$d" data-attachment="%3$s" data-mimes="%4$s">',
		esc_attr( $type ),
		absint( $args['max_bytes'] ?? 0 ),
		esc_attr( $data ? wp_json_encode( $data ) : '' ),
		esc_attr( implode( ',', $mimes ) )
	);
	echo '<strong>' . esc_html( $args['label'] ?? '' ) . '</strong>';
	printf( '<input type="hidden" name="%s" value="%s" data-promoctl-media-input>', esc_attr( $args['name'] ), esc_attr( $data ? $data['id'] : '' ) );
	echo '<div class="promoctl-media__preview" data-promoctl-media-preview></div>';
	echo '<p class="promoctl-media__info" data-promoctl-media-info></p>';
	echo '<p class="promoctl-media__warning" data-promoctl-media-warning hidden></p>';
	echo '<p>';
	echo '<button type="button" class="button" data-promoctl-media-choose>' . esc_html( 'video' === $type ? __( 'Choose video', 'promo-controller' ) : __( 'Choose image', 'promo-controller' ) ) . '</button> ';
	echo '<button type="button" class="button-link button-link-delete" data-promoctl-media-remove>' . esc_html__( 'Remove', 'promo-controller' ) . '</button>';
	echo '</p>';
	if ( ! empty( $args['help'] ) ) {
		echo '<p class="description">' . esc_html( $args['help'] ) . '</p>';
	}
	echo '</div>';
}

function promo_controller_enqueue_media_assets() {
	wp_enqueue_media();
	wp_enqueue_style( 'promo-controller-admin', PROMO_CONTROLLER_URL . 'assets/css/admin.css', array(), promo_controller_asset_version( 'assets/css/admin.css' ) );
	wp_enqueue_script( 'promo-controller-admin', PROMO_CONTROLLER_URL . 'assets/js/admin-media.js', array( 'media-editor' ), promo_controller_asset_version( 'assets/js/admin-media.js' ), true );
	wp_localize_script( 'promo-controller-admin', 'promoControllerMedia', array(
		'videoMimes' => promo_controller_video_mime_types(),
		'text'       => array(
			'chooseImage' => __( 'Choose image', 'promo-controller' ),
			'chooseVideo' => __( 'Choose video', 'promo-controller' ),
			'use'         => __( 'Use this file', 'promo-controller' ),
			'empty'       => __( 'Nothing selected', 'promo-controller' ),
			/* translators: %s: file size */
			'tooLarge'    => __( 'This file is %s. It will make the page slow: export a smaller file.', 'promo-controller' ),
			'cannotPlay'  => __( 'This browser cannot play this video. It is probably HEVC/H.265 or another unsupported codec: export it again as MP4 H.264.', 'promo-controller' ),
			'notMp4'      => __( 'Use MP4 (H.264) for videos. Other formats do not play on every device.', 'promo-controller' ),
		),
	) );
}

function promo_controller_ratio_options() {
	return array(
		''       => __( 'Automatic (current height)', 'promo-controller' ),
		'16:9'   => '16:9',
		'21:9'   => '21:9',
		'3:1'    => '3:1',
		'4:3'    => '4:3',
		'1:1'    => '1:1',
		'custom' => __( 'Custom', 'promo-controller' ),
	);
}

/** Returns "W:H" with positive numbers, or '' when invalid. */
function promo_controller_sanitize_ratio( $value ) {
	if ( ! preg_match( '/^\s*(\d{1,5})\s*[:\/x×]\s*(\d{1,5})\s*$/u', (string) $value, $parts ) || ! (int) $parts[1] || ! (int) $parts[2] ) {
		return '';
	}

	return (int) $parts[1] . ':' . (int) $parts[2];
}

/** Banner media markup: the responsive image, with the video (if any) layered over it. */
function promo_controller_banner_media_html( array $banner, array $image_attrs = array() ) {
	$desktop = promo_controller_is_valid_media( 'image', $banner['desktop_image'] ?? 0 ) ? absint( $banner['desktop_image'] ) : 0;
	$mobile  = promo_controller_is_valid_media( 'image', $banner['mobile_image'] ?? 0 ) ? absint( $banner['mobile_image'] ) : 0;
	if ( ! $desktop ) {
		$desktop = $mobile;
		$mobile  = 0;
	}

	$html = '';
	if ( $desktop ) {
		$html = wp_get_attachment_image( $desktop, 'full', false, $image_attrs + array( 'loading' => 'lazy', 'sizes' => '100vw' ) );
		if ( $mobile && $mobile !== $desktop ) {
			$srcset = wp_get_attachment_image_srcset( $mobile, 'full' );
			$html   = '<picture class="promoctl-picture"><source media="(max-width: 720px)" srcset="'
				. esc_attr( $srcset ? $srcset : wp_get_attachment_image_url( $mobile, 'full' ) )
				. '" sizes="100vw">' . $html . '</picture>';
		}
	}

	$video        = promo_controller_is_video( $banner['desktop_video'] ?? 0 ) ? absint( $banner['desktop_video'] ) : 0;
	$mobile_video = promo_controller_is_video( $banner['mobile_video'] ?? 0 ) ? absint( $banner['mobile_video'] ) : 0;
	$main         = $video ? $video : $mobile_video;
	if ( ! $main ) {
		return $html;
	}

	$sources = '';
	if ( $mobile_video && $mobile_video !== $main ) {
		$sources .= sprintf( '<source src="%s" type="%s" media="(max-width: 720px)">', esc_url( wp_get_attachment_url( $mobile_video ) ), esc_attr( get_post_mime_type( $mobile_video ) ) );
	}
	$sources .= sprintf( '<source src="%s" type="%s">', esc_url( wp_get_attachment_url( $main ) ), esc_attr( get_post_mime_type( $main ) ) );

	return $html . '<video class="promoctl-banner__video" autoplay muted loop playsinline preload="metadata" disablepictureinpicture aria-hidden="true" tabindex="-1">' . $sources . '</video>';
}
