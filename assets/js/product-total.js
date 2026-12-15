( function ( $ ) {
	'use strict';

	$( '[data-promoctl-total]' ).each( function () {
		var line = this;
		var config = JSON.parse( line.getAttribute( 'data-promoctl-total' ) );
		var $form = $( line ).closest( 'form.cart' );
		var prices = config.prices;

		function number( value ) {
			var parts = value.toFixed( config.decimals ).split( '.' );
			parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, config.thousandSeparator );
			return parts.join( config.decimalSeparator );
		}

		function money( value ) {
			return config.currencyFormat.replace( '%1$s', config.currencySymbol ).replace( '%2$s', number( value ) );
		}

		function round( value ) {
			var factor = Math.pow( 10, config.decimals );
			return Math.round( ( value + Number.EPSILON ) * factor ) / factor;
		}

		// Text and elements mixed, so that rule names are never read as HTML.
		function fill( template, values ) {
			var fragment = document.createDocumentFragment();
			template.split( /(\{\w+\})/ ).forEach( function ( piece ) {
				var key = piece.slice( 1, -1 );
				var value = /^\{\w+\}$/.test( piece ) && Object.prototype.hasOwnProperty.call( values, key ) ? values[ key ] : piece;
				fragment.append( value );
			} );
			return fragment;
		}

		function element( tag, text ) {
			var node = document.createElement( tag );
			node.textContent = text;
			return node;
		}

		function render() {
			var quantity = Number( $form.find( 'input.qty' ).val() );
			var range = null;

			( prices || [] ).forEach( function ( candidate ) {
				if ( candidate.from <= quantity ) {
					range = candidate;
				}
			} );

			line.textContent = '';
			line.hidden = ! range || quantity <= 1;

			if ( ! range || quantity <= 1 ) {
				return;
			}

			var original = round( range.original * quantity );
			var total = round( range.price * quantity );
			var discounted = total < original;
			var totalNode = document.createDocumentFragment();

			if ( discounted ) {
				totalNode.append( element( 'del', number( original ) ), ' ', element( 'strong', number( total ) ) );
			} else {
				totalNode.append( element( 'strong', number( original ) ) );
			}

			line.append( fill( config.line, {
				quantity: String( quantity ),
				price: number( range.original ),
				total: totalNode
			} ) );

			if ( discounted ) {
				line.append( ' ', fill( config.discount, {
					discount: range.percent !== null ? range.percent + '%' : money( original - total ),
					name: range.name
				} ) );
			}
		}

		$form
			.on( 'input change', 'input.qty', render )
			.on( 'found_variation', function ( event, variation ) {
				prices = variation.promoctl_total;
				render();
			} )
			.on( 'reset_data hide_variation', function () {
				prices = config.prices;
				render();
			} );

		render();
	} );
} )( window.jQuery );
