jQuery( function ( $ ) {
	$( document.body ).trigger( 'wc-enhanced-select-init' );

	function updateRuleCard( $card ) {
		var type = $card.find( '.promoctl-rule-type' ).val();
		var scope = $card.find( '.promoctl-rule-scope' ).val();

		$card.find( '.promoctl-type-section' ).addClass( 'is-hidden' );
		$card.find( '.promoctl-type-section[data-type="' + type + '"]' ).removeClass( 'is-hidden' );
		$card.find( '.promoctl-scope-row' ).addClass( 'is-hidden' );
		$card.find( '.promoctl-scope-row[data-scope="' + scope + '"]' ).removeClass( 'is-hidden' );
	}

	$( document ).on( 'change', '.promoctl-rule-type,.promoctl-rule-scope', function () {
		updateRuleCard( $( this ).closest( '[data-rule-card]' ) );
	} );

	$( document ).on( 'click', '.promoctl-remove-rule', function ( e ) {
		e.preventDefault();
		$( this ).closest( '[data-rule-card]' ).remove();
	} );

	$( document ).on( 'click', '#promoctl_add_rule', function ( e ) {
		e.preventDefault();

		var index = Date.now().toString();
		var $card = $( $( '#promoctl_rule_template' ).html().replace( /__INDEX__/g, index ) );

		$( '#promoctl_rules' ).append( $card );
		$( document.body ).trigger( 'wc-enhanced-select-init' );
		updateRuleCard( $card );
	} );

	$( '[data-rule-card]' ).each( function () {
		updateRuleCard( $( this ) );
	} );
} );
