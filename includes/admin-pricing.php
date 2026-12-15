<?php
/**
 * Dynamic pricing screen: one card per rule.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PROMO_CONTROLLER_PRICING_PAGE = 'promo-controller-pricing';

add_action( 'admin_menu', function () {
	$hook = add_submenu_page(
		PROMO_CONTROLLER_MENU_PARENT,
		__( 'Dynamic Pricing', 'promo-controller' ),
		__( 'Dynamic Pricing', 'promo-controller' ),
		'manage_woocommerce',
		PROMO_CONTROLLER_PRICING_PAGE,
		'promo_controller_pricing_page'
	);

	add_action( 'load-' . $hook, function () {
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'promo-controller-pricing', PROMO_CONTROLLER_URL . 'assets/css/admin-pricing.css', array( 'woocommerce_admin_styles' ), promo_controller_asset_version( 'assets/css/admin-pricing.css' ) );
		wp_enqueue_script( 'promo-controller-pricing', PROMO_CONTROLLER_URL . 'assets/js/admin-pricing.js', array( 'jquery', 'wc-enhanced-select' ), promo_controller_asset_version( 'assets/js/admin-pricing.js' ), true );
	} );
}, 16 );

add_action( 'admin_init', function () {
	register_setting(
		'promo_controller_pricing',
		Promo_Controller_Pricing::OPTION_RULES,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'promo_controller_pricing_sanitize',
		)
	);
	register_setting(
		'promo_controller_pricing',
		Promo_Controller_Coupons::OPTION_MESSAGES,
		array(
			'type'              => 'array',
			'sanitize_callback' => array( 'Promo_Controller_Coupons', 'sanitize_messages' ),
		)
	);
	register_setting(
		'promo_controller_pricing',
		Promo_Controller_Product_Total::OPTION_FORMATS,
		array(
			'type'              => 'array',
			'sanitize_callback' => array( 'Promo_Controller_Product_Total', 'sanitize_formats' ),
		)
	);
	// Copies the rules of the retired standalone plugin on the first visit.
	Promo_Controller_Pricing::instance()->get_saved_rules();
} );

add_filter( 'option_page_capability_promo_controller_pricing', function () {
	return 'manage_woocommerce';
} );

function promo_controller_pricing_sanitize( $value ) {
	$pricing = Promo_Controller_Pricing::instance();

	if ( ! is_array( $value ) ) {
		$current = $pricing->get_saved_rules();

		return $current;
	}

	$rules = array();

	foreach ( $value as $rule ) {
		$normalized = $pricing->normalize_rule( $rule );

		if ( $normalized ) {
			$rules[] = $normalized;
		}
	}

	add_settings_error( 'promo_controller_pricing', 'rules_saved', __( 'Pricing rules saved.', 'promo-controller' ), 'updated' );

	return $rules;
}

function promo_controller_pricing_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage dynamic pricing.', 'promo-controller' ) );
	}

	$pricing       = Promo_Controller_Pricing::instance();
	$rules         = $pricing->get_rules( false );
	$template_rule = $pricing->normalize_rule( array(
		'id'            => 'rule-__INDEX__',
		'enabled'       => true,
		'type'          => 'quantity_tier',
		'label'         => __( 'Quantity discount', 'promo-controller' ),
		'display_title' => __( 'Discount', 'promo-controller' ),
		'scope'         => 'all',
		'quantity_mode' => 'line',
		'tiers'         => array(
			array(
				'min'           => 2,
				'max'           => 0,
				'discount_type' => 'percent',
				'amount'        => 10,
			),
		),
	) );
	// normalize_rule() lowercases the id, so set the JS placeholder after it.
	$template_rule['id'] = 'rule-__INDEX__';

	echo '<div class="wrap"><h1>' . esc_html__( 'Dynamic Pricing', 'promo-controller' ) . '</h1>';
	settings_errors( 'promo_controller_pricing' );
	echo '<p>' . esc_html__( 'Create as many product, category, quantity, and buy X get Y rules as you need.', 'promo-controller' ) . '</p>';

	echo '<form method="post" action="options.php">';
	settings_fields( 'promo_controller_pricing' );
	echo '<input type="hidden" name="' . esc_attr( Promo_Controller_Pricing::OPTION_RULES ) . '[_empty]" value="1">';

	echo '<div id="promoctl_rules" class="promoctl-pricing-grid">';
	foreach ( array_values( $rules ) as $index => $rule ) {
		promo_controller_pricing_rule_card( $rule, (string) $index );
	}
	echo '</div>';

	echo '<div class="promoctl-pricing-actions"><button type="button" class="button button-secondary" id="promoctl_add_rule">' . esc_html__( 'Add rule', 'promo-controller' ) . '</button></div>';
	Promo_Controller_Coupons::render_message_fields();
	Promo_Controller_Product_Total::render_format_fields();
	submit_button( __( 'Save pricing rules', 'promo-controller' ) );

	echo '<script type="text/template" id="promoctl_rule_template">';
	promo_controller_pricing_rule_card( $template_rule, '__INDEX__' );
	echo '</script>';
	echo '</form></div>';
}

function promo_controller_pricing_rule_card( array $rule, $index ) {
	$option = Promo_Controller_Pricing::OPTION_RULES . '[' . $index . ']';
	$title  = 'quantity_tier' === ( $rule['type'] ?? 'quantity_tier' )
		? __( 'Quantity Discount', 'promo-controller' )
		: __( 'Buy X, Get Y Free', 'promo-controller' );
	$i      = esc_attr( $index );
	?>
	<div class="promoctl-pricing-card" data-rule-card>
		<div class="promoctl-pricing-card-header">
			<h2><?php echo esc_html( $title ); ?></h2>
			<button type="button" class="button-link-delete promoctl-remove-rule"><?php esc_html_e( 'Remove rule', 'promo-controller' ); ?></button>
		</div>

		<p class="promoctl-rule-toggle">
			<input type="hidden" name="<?php echo esc_attr( $option ); ?>[enabled]" value="0">
			<label>
				<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[enabled]" value="1" <?php checked( ! empty( $rule['enabled'] ) ); ?>>
				<?php esc_html_e( 'Enable this rule', 'promo-controller' ); ?>
			</label>
		</p>

		<input type="hidden" name="<?php echo esc_attr( $option ); ?>[id]" value="<?php echo esc_attr( $rule['id'] ); ?>">

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="promoctl_rule_type_<?php echo $i; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Rule type', 'promo-controller' ); ?></label></th>
				<td><?php
				promo_controller_pricing_select( 'promoctl_rule_type_' . $index, $option . '[type]', $rule['type'], array(
					'quantity_tier' => __( 'Quantity discount', 'promo-controller' ),
					'buy_x_get_y'   => __( 'Buy X, get Y free', 'promo-controller' ),
				), 'promoctl-rule-type' );
				?></td>
			</tr>
			<tr>
				<th scope="row"><label for="promoctl_label_<?php echo $i; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Discount label', 'promo-controller' ); ?></label></th>
				<td><input type="text" class="regular-text" id="promoctl_label_<?php echo $i; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" name="<?php echo esc_attr( $option ); ?>[label]" value="<?php echo esc_attr( $rule['label'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="promoctl_display_title_<?php echo $i; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Checkout label', 'promo-controller' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="promoctl_display_title_<?php echo $i; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" name="<?php echo esc_attr( $option ); ?>[display_title]" value="<?php echo esc_attr( $rule['display_title'] ); ?>">
					<p class="promoctl-field-note"><?php esc_html_e( 'This is the text before the colon at cart and checkout, for example Discount.', 'promo-controller' ); ?></p>
				</td>
			</tr>
			<tr class="promoctl-type-section" data-type="buy_x_get_y">
				<th scope="row"><label for="promoctl_buy_quantity_<?php echo $i; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Offer', 'promo-controller' ); ?></label></th>
				<td>
					<?php esc_html_e( 'Buy', 'promo-controller' ); ?>
					<input type="number" min="1" step="1" class="small-text promoctl-inline-number" id="promoctl_buy_quantity_<?php echo $i; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>" name="<?php echo esc_attr( $option ); ?>[buy_quantity]" value="<?php echo esc_attr( $rule['buy_quantity'] ?? 2 ); ?>">
					<?php esc_html_e( 'get', 'promo-controller' ); ?>
					<input type="number" min="1" step="1" class="small-text promoctl-inline-number" name="<?php echo esc_attr( $option ); ?>[free_quantity]" value="<?php echo esc_attr( $rule['free_quantity'] ?? 1 ); ?>">
					<?php esc_html_e( 'free', 'promo-controller' ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="promoctl_scope_<?php echo $i; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Apply to', 'promo-controller' ); ?></label></th>
				<td>
					<?php
					promo_controller_pricing_select( 'promoctl_scope_' . $index, $option . '[scope]', $rule['scope'], array(
						'all'      => __( 'All products', 'promo-controller' ),
						'product'  => __( 'Specific products', 'promo-controller' ),
						'category' => __( 'Specific categories', 'promo-controller' ),
					), 'promoctl-rule-scope' );
					?>
					<p class="promoctl-field-note"><?php esc_html_e( 'Use Specific products to set a rule for one product or a selected product group.', 'promo-controller' ); ?></p>
				</td>
			</tr>
			<tr class="promoctl-scope-row" data-scope="product">
				<th scope="row"><label for="promoctl_products_<?php echo $i; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Specific products', 'promo-controller' ); ?></label></th>
				<td><?php promo_controller_pricing_product_search( 'promoctl_products_' . $index, $option . '[product_ids][]', $rule['product_ids'] ); ?></td>
			</tr>
			<tr class="promoctl-scope-row" data-scope="category">
				<th scope="row"><label for="promoctl_categories_<?php echo $i; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Specific categories', 'promo-controller' ); ?></label></th>
				<td><?php promo_controller_pricing_category_select( 'promoctl_categories_' . $index, $option . '[category_ids][]', $rule['category_ids'] ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="promoctl_excluded_tags_<?php echo $i; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Exclude tags', 'promo-controller' ); ?></label></th>
				<td><?php promo_controller_pricing_tag_select( 'promoctl_excluded_tags_' . $index, $option . '[excluded_tag_ids][]', $rule['excluded_tag_ids'] ?? array() ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="promoctl_quantity_mode_<?php echo $i; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Count quantity by', 'promo-controller' ); ?></label></th>
				<td><?php
				promo_controller_pricing_select( 'promoctl_quantity_mode_' . $index, $option . '[quantity_mode]', $rule['quantity_mode'], array(
					'line'     => __( 'Each cart line', 'promo-controller' ),
					'product'  => __( 'Same product together', 'promo-controller' ),
					'category' => __( 'Selected category together', 'promo-controller' ),
					'cart'     => __( 'Whole cart', 'promo-controller' ),
				) );
				?></td>
			</tr>
			<tr class="promoctl-type-section" data-type="quantity_tier">
				<th scope="row"><?php esc_html_e( 'Discount tiers', 'promo-controller' ); ?></th>
				<td>
					<?php promo_controller_pricing_tiers_table( $option . '[tiers]', $rule['tiers'] ?? array() ); ?>
					<p class="promoctl-field-note"><?php esc_html_e( 'Leave Max empty for open-ended tiers like 6+ items.', 'promo-controller' ); ?></p>
				</td>
			</tr>
		</table>
	</div>
	<?php
}

function promo_controller_pricing_select( $id, $name, $selected, array $options, $class = '' ) {
	printf( '<select id="%s" class="%s" name="%s">', esc_attr( $id ), esc_attr( $class ), esc_attr( $name ) );

	foreach ( $options as $value => $label ) {
		printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $selected, $value, false ), esc_html( $label ) );
	}

	echo '</select>';
}

function promo_controller_pricing_product_search( $id, $name, array $product_ids ) {
	printf(
		'<select id="%s" class="wc-product-search promoctl-pricing-select" multiple="multiple" name="%s" data-placeholder="%s" data-action="woocommerce_json_search_products_and_variations">',
		esc_attr( $id ),
		esc_attr( $name ),
		esc_attr__( 'Search for a product...', 'promo-controller' )
	);

	foreach ( $product_ids as $product_id ) {
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			continue;
		}

		printf(
			'<option value="%d" selected="selected">%s</option>',
			(int) $product_id,
			esc_html( sprintf( '%s (#%d)', $product->get_name(), $product_id ) )
		);
	}

	echo '</select>';
	echo '<p class="promoctl-field-note">' . esc_html__( 'Use this when Apply to is set to Specific products.', 'promo-controller' ) . '</p>';
}

function promo_controller_pricing_category_select( $id, $name, array $category_ids ) {
	$terms = get_terms( array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
		'orderby'    => 'name',
		'order'      => 'ASC',
	) );

	printf(
		'<select id="%s" class="wc-enhanced-select promoctl-pricing-select" multiple="multiple" name="%s" data-placeholder="%s">',
		esc_attr( $id ),
		esc_attr( $name ),
		esc_attr__( 'Choose categories...', 'promo-controller' )
	);

	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		printf(
			'<option value="%d" %s>%s</option>',
			(int) $term->term_id,
			selected( in_array( (int) $term->term_id, $category_ids, true ), true, false ),
			esc_html( $term->name )
		);
	}

	echo '</select>';
	echo '<p class="promoctl-field-note">' . esc_html__( 'Use this when Apply to is set to Specific categories.', 'promo-controller' ) . '</p>';
}

function promo_controller_pricing_tag_select( $id, $name, array $tag_ids ) {
	$terms = get_terms( array(
		'taxonomy'   => 'product_tag',
		'hide_empty' => false,
		'orderby'    => 'name',
		'order'      => 'ASC',
	) );

	printf(
		'<select id="%s" class="wc-enhanced-select promoctl-pricing-select" multiple="multiple" name="%s" data-placeholder="%s">',
		esc_attr( $id ),
		esc_attr( $name ),
		esc_attr__( 'No tags', 'promo-controller' )
	);

	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		printf(
			'<option value="%d" %s>%s</option>',
			(int) $term->term_id,
			selected( in_array( (int) $term->term_id, $tag_ids, true ), true, false ),
			esc_html( $term->name )
		);
	}

	echo '</select>';
	echo '<p class="promoctl-field-note">' . esc_html__( 'Products with one of these tags do not get this rule and do not count toward its quantity.', 'promo-controller' ) . '</p>';
}

function promo_controller_pricing_tiers_table( $name, array $tiers ) {
	$rows = array_values( $tiers );

	while ( count( $rows ) < 5 ) {
		$rows[] = array(
			'min'           => '',
			'max'           => '',
			'discount_type' => 'percent',
			'amount'        => '',
		);
	}

	echo '<table class="promoctl-tiers"><thead><tr>';
	echo '<th>' . esc_html__( 'Min qty', 'promo-controller' ) . '</th>';
	echo '<th>' . esc_html__( 'Max qty', 'promo-controller' ) . '</th>';
	echo '<th>' . esc_html__( 'Discount type', 'promo-controller' ) . '</th>';
	echo '<th>' . esc_html__( 'Amount', 'promo-controller' ) . '</th>';
	echo '</tr></thead><tbody>';

	foreach ( $rows as $index => $tier ) {
		printf( '<tr><td><input type="number" min="1" step="1" class="small-text" name="%s[%d][min]" value="%s"></td>', esc_attr( $name ), (int) $index, esc_attr( $tier['min'] ) );
		printf( '<td><input type="number" min="0" step="1" class="small-text" name="%s[%d][max]" value="%s"></td>', esc_attr( $name ), (int) $index, esc_attr( (int) ( $tier['max'] ?? 0 ) > 0 ? $tier['max'] : '' ) );
		printf( '<td><select name="%s[%d][discount_type]">', esc_attr( $name ), (int) $index );

		foreach ( array(
			'percent'     => __( 'Percent off', 'promo-controller' ),
			'fixed'       => __( 'Fixed amount off', 'promo-controller' ),
			'fixed_price' => __( 'Fixed item price', 'promo-controller' ),
		) as $value => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $tier['discount_type'] ?? 'percent', $value, false ), esc_html( $label ) );
		}

		echo '</select></td>';
		printf( '<td><input type="number" min="0" step="0.01" class="small-text" name="%s[%d][amount]" value="%s"></td></tr>', esc_attr( $name ), (int) $index, esc_attr( $tier['amount'] ) );
	}

	echo '</tbody></table>';
}
