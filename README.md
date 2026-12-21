# Promo Controller

WooCommerce plugin for product badges, promo and collection pages, storefront banners, category images and dynamic pricing.

## Admin

Every screen is under **Marketing** in the WordPress dashboard (WooCommerce Marketing menu).

**Marketing → Promo Badges** sets the badges over product images.

- Left, up to two per product, in this order: tag badges (own text per tag, lowest priority number first), discount percentage (switched on per product), "New" (automatic for a number of days, off by default; per product automatic, always or never).
- Right: badge of the first active promo or collection page of the product (lowest Order). Set on the page: rectangle or square icon; text, image, or transparent video. WebM transparency does not work on Apple browsers, which use the optional HEVC `.mov`, else the image or text.

**Marketing → Promo pages** creates special offer and collection pages. Each page has a type, an address, product tags (a product needs any of them), rules, optional start and end dates, and banners above and below the title. Pages use the theme's WooCommerce product archive template. An `outlet` tag and page are created on first run.

Rules narrow the tagged products, or select on their own when the page has no tags. A product must pass every rule: tag or category (is any of / is none of), price (below / at least, any variation), on sale, discount percentage, in stock, date added. Rules read the product's own regular and sale prices, not discounts applied at runtime by other plugins.

**Marketing → Promo Settings** sets the address base of each page type and the default search engine description (`{name}`, `{store}`).

Each page has its own search engine title and description. With The SEO Framework, each page also gets its own canonical address, social tags, structured data and sitemap entry.

**Marketing → Promo Banners** lists every banner and category image. The product category screen and the edit screen of registered post types edit the same data.

A banner has a desktop and a mobile image, a desktop and a mobile video, an aspect ratio and a link.

**Marketing → Dynamic Pricing** sets quantity discounts and buy X get Y offers.

## Dynamic pricing

- Quantity tiers, such as 2-3 items = 5% off, 4-5 items = 10% off, 6+ items = 15% off.
- Product or category scoped rules, with searchable product selection.
- Percentage discounts, fixed amount discounts and fixed unit prices.
- Buy X get Y offers, such as buy 2 and get 1 free.
- Quantity counted per cart line, per product, per category or for the whole cart.
- Two default rules are saved, both disabled.

Rules are saved in the `promo_controller_pricing_rules` option. On first use the rules of the retired Store Dynamic Pricing plugin (`store_dynamic_pricing_rules`) are copied, so nothing is lost. The old option stays untouched. If that plugin is still active, its rules apply and the pricing of this plugin pauses with a notice: deactivate it.

Rule fields: `enabled`, `type` (`quantity_tier` or `buy_x_get_y`), `label` (customer-facing), `display_title` (text before the colon at cart and checkout), `scope` (`all`, `product` or `category`), `product_ids`, `category_ids`, `quantity_mode` (`line`, `product`, `category` or `cart`). Tier discount types: `percent`, `fixed`, `fixed_price`. Use `"max": 0` for open-ended tiers.

### Product page total

Simple and variable products show a line beside the quantity field, such as `3x 10,00 = 30,00`. With a quantity discount at that quantity, the original total is struck through and followed by the discounted total, the percentage or amount off and the rule's `label`. Buy X get Y offers are not shown. The line counts only the selected quantity, not items already in the cart.

Both texts are editable under **Marketing → Dynamic Pricing** (`{quantity}`, `{price}`, `{total}`; `{discount}`, `{name}`), and filterable with `promo_controller_total_format` (arguments: format, key `line` or `discount`).

### Coupons

Each coupon lists every dynamic pricing rule under Usage restriction, with one choice per rule (default **Stackable**):

- **Unusable**: the coupon is rejected while the rule is active in the cart.
- **Replace if higher**: when the coupon discounts more than the rule on the items the rule discounts, the coupon applies and the rule gives no discount. The coupon's discount and the rule's discount are compared as money amounts on the original prices of the items the rule discounts (a fixed cart coupon by its amount); the higher one wins.
- **Stackable**: the coupon and the rule discount apply together.

The customer messages are editable under **Marketing → Dynamic Pricing**, and filterable with `promo_controller_coupon_message` (arguments: message, key `blocked`).

#### Re-allow a coupon for a customer

The coupon edit screen has a **Usage by customer** box listing everyone who used the coupon (registered users and guest emails) with their number of uses. **Re-allow one use** or **Re-allow all uses** removes those uses from the coupon's *Used by* list so the customer can use it again. The coupon's total usage count is not changed. A customer can also be released by typing a user ID or email. Requires the permission to edit the coupon.

Filter `promo_controller_pricing_rules` changes the normalized rules at runtime.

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

## Badges API

Print inside a `position: relative` image wrapper:

```php
<div class="image"<?php echo promo_controller_badge_wrapper_attributes( $product ); ?>>
	...
	<?php echo promo_controller_badges_html( $product ); ?>
</div>
```

`promo_controller_badge_wrapper_attributes()` sets `--promoctl-inset` when a square icon has an offset; pad the photo by that value. `promo_controller_left_badges( $product )` and `promo_controller_right_badge( $product )` return the data.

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
		'rules'       => array(),          // field, op, value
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
