# Promo Controller

WooCommerce plugin for promo and collection pages, storefront banners and category images.

## Admin

**Promo Controller → Pages** creates special offer and collection pages. Each page has a type, an address, product tags (a product needs any of them), optional start and end dates, and banners above and below the title. Pages use the theme's WooCommerce product archive template. An `outlet` tag and page are created on first run.

**Promo Controller → Settings** sets the address base of each page type.

**Promo Controller → Banners** lists every banner and category image. The product category screen and the edit screen of registered post types edit the same data.

A banner has a desktop and a mobile image, a desktop and a mobile video, an aspect ratio and a link.

## Theme API

Check each function with `function_exists()` so the theme works without the plugin.

### `promo_controller_get_banner( $type, $id, $position = '' )`

`$type` is `term` or `page` (positions `above`, `below`), or `post` (no position). Returns the filled fields only:

```php
array(
	'desktop_image' => 12,    // attachment ID
	'mobile_image'  => 13,    // attachment ID
	'desktop_video' => 14,    // attachment ID
	'mobile_video'  => 15,    // attachment ID
	'ratio'         => '16:9',
	'url'           => 'https://example.com/',
)
```

### `promo_controller_banner_html( $type, $id, $position = '', $args = array() )`

Returns the banner markup, or an empty string without media. `$args`: `class`, `url` (fallback link), `label` (link `aria-label`), `image_attrs`.

The wrapper has the class `promoctl-banner`. With a ratio it also has `has-banner-ratio` and the `--banner-ratio` custom property.

### `promo_controller_render_listing_banner( $position, $args = array() )`

Prints the banner of the promo page or product category being viewed.

## Pages API

### `promo_controller_get_pages( $args = array() )`

`$args`: `type` (`promo`, `collection` or empty for both), `active` (default `true`: published and within its dates). Ordered by the page's Order field, then title.

```php
array(
	array(
		'id'          => 21,
		'type'        => 'promo',          // or 'collection'
		'title'       => 'Outlet',
		'slug'        => 'outlet',
		'url'         => 'https://example.com/offers/outlet/',
		'description' => '',               // HTML
		'tags'        => array( 7 ),       // product_tag term IDs
		'start'       => '',               // Y-m-d or empty
		'end'         => '',
		'priority'    => 0,
		'active'      => true,
	),
)
```

### `promo_controller_get_default_page()`

The outlet page in the same shape, or `null` when removed or inactive.

### `promo_controller_current_page()`

The page behind the listing being viewed, or `null`.

## Filters

### `promo_controller_banner_post_types`

Adds a banner to post types. `meta` maps banner fields to existing meta keys; missing fields use `_promoctl_{field}`. `extras` picks from `ratio` and `url` (default both). `slots` overrides the `label` and `help` of a media slot.

```php
add_filter( 'promo_controller_banner_post_types', function ( $types ) {
	$types['my_section'] = array( 'meta' => array( 'desktop_image' => '_thumbnail_id' ) );
	return $types;
} );
```

### `promo_controller_term_banner_meta_key`

Changes the term meta key of a category banner. Default: `_promoctl_banner_{position}`. Arguments: key, position.

Category images use WooCommerce's `thumbnail_id` term meta.
