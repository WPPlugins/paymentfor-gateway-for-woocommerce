jQuery(function($) {

	var paymentfor_admin = {

		init: function () {
			this.toggleNumberOfPayments();
			this.bindEvents();
		},

		toggleNumberOfPayments: function() {
			const connectionType = $('#woocommerce_paymentfor-wc_connection_type').val();
			const isUserIdEnabled = $('#woocommerce_paymentfor-wc_card_user_id').is(':checked');
			
			if ( connectionType === 'token' || ( connectionType === 'link' && isUserIdEnabled ) ) {
				$('#woocommerce_paymentfor-wc_number_of_payments').closest('tr').show();
			} else {
				$('#woocommerce_paymentfor-wc_number_of_payments').closest('tr').hide();
			}
		},

		bindEvents: function() {
			var self = this;

			$(document).on('change', '#woocommerce_paymentfor-wc_connection_type', function() {
				self.toggleNumberOfPayments();
			});

			$(document).on('change', '#woocommerce_paymentfor-wc_card_user_id', function() {
				self.toggleNumberOfPayments();
			});
		}
	};

	paymentfor_admin.init();
});
