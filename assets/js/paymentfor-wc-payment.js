jQuery(function($) {

	const isNumberString = n => typeof n === 'string' && n !== '' && !isNaN(n);

	var paymentfor = {

		init: function() {

			if ( $('form.checkout').length ) {
				this.form = $('form.checkout');
			} else if ( $('form#order_review').length ) {
				// Order pay page.
				this.form = $('form#order_review');
			}

			$(document.body).on('change', 'input[name="paymentfor_select_card"]', function() {
				const selectedValue = $('input[name="paymentfor_select_card"]:checked').val();
				const newCardForm = $('#paymentfor-new-info');
				if ( selectedValue === 'new' ) {
					newCardForm.css('opacity', '0').show().animate({opacity: 1}, 300);
				} else {
					newCardForm.animate({opacity: 0}, 300, function() {
						$(this).hide();
					});
				}
			});

			if ( $('#paymentfor_select_card-saved').is(':checked') ) {
				$('#paymentfor-new-info').addClass('paymentfor-hidden');
			} else {
				$('#paymentfor-new-info').addClass('paymentfor-visible');
			}

			$(document.body).on('click', '#place_order', function() {
				if ( paymentfor.isPaymentforChosen() && 'token' === paymentfor_params.connection_type ) {
					if ( paymentfor_params.is_user_logged_in && paymentfor_params.card_user_id && paymentfor_params.is_card_user ) {
						var select_card = paymentfor.getSelectCardOption();
						if ( select_card == 'saved' ) {
							if ( $(this.form).is('form.checkout') ) {
								$('<input>', {
									type: 'hidden',
									name: 'woocommerce_checkout_place_order',
									value: ''
								}).appendTo(this.form);
							}
							this.form.submit();
							return false;
						} else {
							paymentfor.getToken();
							return false;
						}
					} else {
						paymentfor.getToken();
						return false;
					}
				}
			});
		},

		isPaymentforChosen: function() {
			return $('#payment_method_paymentfor-wc').prop('checked');
		},

		getSelectCardOption: function() {
			return $('input[name="paymentfor_select_card"]:checked').val();
		},

		block: function() {
			if ( paymentfor.form ) {
				paymentfor.form.block({
					message: null,
					overlayCSS: {
						background: '#fff',
						opacity: 0.6
					}
				});
			}
		},

		unblock: function() {
			if ( paymentfor.form ) {
				paymentfor.form.unblock();
			}
			$('form.checkout, #order_review, .processing').removeClass('processing').unblock();
			$('.blockUI, .blockOverlay, .blockMsg').remove();
			$.unblockUI();
		},

		reset: function() {
			$('.paymentfor-errors').remove();
		},

		getToken: function() {
			paymentfor.block();

			var check = true;
			if ( !isNumberString($('#paymentfor_token-card-number').val()) ) {
				check = false;
			}
			if ( !isNumberString($('#paymentfor_token-card-expmm').val()) ) {
				check = false;
			}
			if ( !isNumberString($('#paymentfor_token-card-expyy').val()) ) {
				check = false;
			}
			if ( !isNumberString($('#paymentfor_token-card-cvc').val()) ) {
				check = false;
			}
			if ( !isValidInput($('#paymentfor_token-card-holder').val()) ) {
				check = false;
			}
			if ( !check ) {
				paymentfor.submit_error('<div class="woocommerce-error"><li>'+paymentfor_params.message.error_card+'</li></div>');
				return false;
			}

			paymentfor.reset();

			var card_number = $('#paymentfor_token-card-number').val();
			card_number = card_number.replace(/ /g, '');
			var exp_m = $('#paymentfor_token-card-expmm').val();
			var exp_y = $('#paymentfor_token-card-expyy').val();
			var cvc = $('#paymentfor_token-card-cvc').val();
			var card_holder = $('#paymentfor_token-card-holder').val();
			if ( metapspayment.validateCardNumber(card_number) && metapspayment.validateExpiry(exp_m,exp_y) && metapspayment.validateCSC(cvc) ) {
				$('#paymentfor_token_id').val('');
				metapspayment.setLang('ja');
				metapspayment.setRequireName(true);
				metapspayment.setTimeout(20000);
				metapspayment.createToken(
					{
						number:card_number,
						csc:cvc,
						exp_m:exp_m,
						exp_y:exp_y,
						card_holder_name:card_holder
					},
					metapspaymentResponseHandler
				);
			} else {
				paymentfor.submit_error('<div class="woocommerce-error"><li>'+paymentfor_params.message.error_token+'</li></div>');
				return false;
			}
		},

		submit_error: function( error_message ) {
			$('.woocommerce-NoticeGroup-checkout, .woocommerce-error, .woocommerce-message').remove();
			if ( paymentfor.form ) {
				paymentfor.form.prepend('<div class="woocommerce-NoticeGroup woocommerce-NoticeGroup-checkout">'+error_message+'</div>');
				paymentfor.form.removeClass('processing').unblock();
				paymentfor.form.find('.input-text, select, input:checkbox').trigger('validate').trigger('blur');
			}
			paymentfor.scroll_to_notices();
			$(document.body).trigger('checkout_error');
			paymentfor.unblock();
		},

		scroll_to_notices: function() {
			var scrollElement = $('.woocommerce-NoticeGroup-updateOrderReview, .woocommerce-NoticeGroup-checkout'),
				isSmoothScrollSupported = 'scrollBehavior' in document.documentElement.style;

			if ( !scrollElement.length ) {
				scrollElement = $('.form.checkout');
			}

			if ( scrollElement.length ) {
				if ( isSmoothScrollSupported ) {
					scrollElement[0].scrollIntoView({
						behavior: 'smooth'
					});
				} else {
					$('html, body').animate( {
						scrollTop: ( scrollElement.offset().top - 100 )
					}, 1000 );
				}
			}
		}
	};

	paymentfor.init();

	$(document).ajaxComplete( function( event, xhr, settings ) {
		if ( settings.url.indexOf('wc-ajax') > -1 ) {
			setTimeout( function() {
				paymentfor.unblock();
			}, 100 );
		}
	});

	$(document).on('change', '#paymentfor_paymode', function() {
		if ( $(this).val() === '61' ) {
			$('#paymentfor_incount').closest('.form-row').show();
		} else {
			$('#paymentfor_incount').closest('.form-row').hide();
		}
	});
});

let paymentfor_block_page = false;
var metapspaymentResponseHandler = function( status, response ) {
	if ( response.error ) {
		console.log(response.error);
	} else {
		document.getElementById('paymentfor_token_id').value = response.id;
	}
	if ( !document.checkout ) {
		// Order pay page.
		document.getElementById('order_review').submit();
		return;
	}
	var place_order = document.createElement('input');
	place_order.value = '';
	place_order.name = 'woocommerce_checkout_place_order';
	document.checkout.appendChild(place_order);
	document.checkout.submit();
}

function isValidInput(input) {
	for ( let i = 0; i < input.length; i++ ) {
		let char = input.charAt(i);
		if ( !( char >= 'A' && char <= 'Z' ) && !( char >= 'a' && char <= 'z' ) && char !== ' ' ) {
			return false;
		}
	}
	return true;
}
