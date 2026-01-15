jQuery(function($) {

	const isNumberString = n => typeof n === 'string' && n !== '' && !isNaN(n);

	var paymentfor_myaccount = {

		init: function() {

			if ( $('form.paymentfor-edit-carduser-form').length ) {
				this.form = $('form.paymentfor-edit-carduser-form');
			}

			$(document).on('click', '#save-carduser', function() {
				$('#edit-carduser-action').val('save_carduser');
				paymentfor_myaccount.getToken();
				return false;
			});

			$(document).on('click', 'a[href*="edit-carduser-delete"]', function(e) {
				if ( !window.confirm(paymentfor_params.message.confirm_delete) ) {
					e.preventDefault();
					return false;
				}
			});
		},

		block: function() {
			paymentfor_myaccount.form.block( {
				message: null,
				overlayCSS: {
					background: '#fff',
					opacity: 0.6
				}
			});
		},

		unblock: function() {
			paymentfor_myaccount.form.unblock();
		},

		reset: function() {
			$('.paymentfor-errors').remove();
		},

		getToken: function() {
			paymentfor_myaccount.block();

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
				paymentfor_myaccount.submit_error('<div class="woocommerce-error"><li>'+paymentfor_params.message.error_card+'</li></div>');
				return false;
			}

			paymentfor_myaccount.reset();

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
				paymentfor_myaccount.submit_error('<div class="woocommerce-error"><li>'+paymentfor_params.message.error_token+'</li></div>');
				return false;
			}
		},

		submit_error: function( error_message ) {
			$('.woocommerce-NoticeGroup-myaccount, .woocommerce-error, .woocommerce-message').remove();
			paymentfor_myaccount.form.prepend('<div class="woocommerce-NoticeGroup woocommerce-NoticeGroup-myaccount">'+error_message+'</div>');
			paymentfor_myaccount.form.removeClass('processing').unblock();
			paymentfor_myaccount.form.find('.input-text, select').trigger('validate').blur();
			paymentfor_myaccount.scroll_to_notices();
			$(document.body).trigger('myaccount_error');
		},

		scroll_to_notices: function() {
			var scrollElement = $('.woocommerce-NoticeGroup-updateOrderReview, .woocommerce-NoticeGroup-myaccount'),
				isSmoothScrollSupported = 'scrollBehavior' in document.documentElement.style;

			if ( !scrollElement.length ) {
				scrollElement = $('.form.myaccount');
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

	paymentfor_myaccount.init();
});

var metapspaymentResponseHandler = function( status, response ) {
	if ( response.error ) {
		console.log(response.error);
	} else {
		document.getElementById('paymentfor_token_id').value = response.id;
	}
	document.paymentfor_carduser.submit();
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
