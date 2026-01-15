jQuery(function($) {

	var paymentfor_admin_cvs = {

		init: function() {

			if ( $('#woocommerce_paymentfor-wc-cvs_settlement_fee').is(':checked') ) {
				$('#woocommerce_paymentfor-wc-cvs_settlement_fee_table').closest('tr').show();
			} else {
				$('#woocommerce_paymentfor-wc-cvs_settlement_fee_table').closest('tr').hide();
			}

			$(document).on('change', '#woocommerce_paymentfor-wc-cvs_settlement_fee', function() {
				if ( $(this).is(':checked') ) {
					$('#woocommerce_paymentfor-wc-cvs_settlement_fee_table').closest('tr').show();
				} else {
					$('#woocommerce_paymentfor-wc-cvs_settlement_fee_table').closest('tr').hide();
				}
			});

			paymentfor_admin_cvs.createFeeTable();

			$(document).on('click', '.insert_fee', function() {
				paymentfor_admin_cvs.onAddNewRow();
			});

			$(document).on('click', '.remove_fee', function() {
				paymentfor_admin_cvs.onDeleteRow();
			});

			$(document).on('click', '.fee-input', function() {
				paymentfor_admin_cvs.onSelectedRow();
			});
		},

		createFeeTable: function() {
			var fee_table = '<table class="paymentfor-wc-cvs_settlement_fee wc_input_table widefat" id="paymentfor-wc-cvs-fee-table"></table>';
			var fee_table_thead = '<thead><tr><th width="8%">'+paymentfor_wc_admin_cvs_params.label.amount_from+'</th><th width="8%">'+paymentfor_wc_admin_cvs_params.label.amount_to+'</th><th width="8%">'+paymentfor_wc_admin_cvs_params.label.fee+'</th></tr></thead>';
			var fee_table_tfoot = '<tfoot><tr><th colspan="3"><a href="javascript:void(0);" class="button insert_fee">'+paymentfor_wc_admin_cvs_params.label.insert_row+'</a><a href="javascript:void(0);" class="button remove_fee">'+paymentfor_wc_admin_cvs_params.label.remove_row+'</a></th></tr></tfoot>';
			var fee_table_tbody = '<tbody id="paymentfor-wc-cvs-fee"></tbody>';
			$('#woocommerce_paymentfor-wc-cvs_settlement_fee_table' ).closest('td').append(fee_table);
			$('#paymentfor-wc-cvs-fee-table').append(fee_table_thead);
			$('#paymentfor-wc-cvs-fee-table').append(fee_table_tfoot);
			$('#paymentfor-wc-cvs-fee-table').append(fee_table_tbody);

			$.each( paymentfor_wc_admin_cvs_params.fees, function( index, fees ) {
				$('#paymentfor-wc-cvs-fee').append('<tr><td><input type="text" value="'+fees.amount_from+'" placeholder="*" name="cvs_amount_from[]" class="ui-autocomplete-input fee-input" style="text-transform:uppercase" autocomplete="off"></td>'
					+'<td><input type="text" value="'+fees.amount_to+'" placeholder="*" name="cvs_amount_to[]" class="ui-autocomplete-input fee-input" style="text-transform:uppercase" autocomplete="off"></td>'
					+'<td><input type="text" value="'+fees.fee+'" placeholder="*" name="cvs_fee[]" class="ui-autocomplete-input fee-input" style="text-transform:uppercase" autocomplete="off"></td></tr>');
			});
			var rows = $('#paymentfor-wc-cvs-fee-table tbody').children().length;
			if ( rows < 1 ) {
				paymentfor_admin_cvs.onAddNewRow();
			}
		},

		onAddNewRow: function( event ) {
			var amount_from = 0;
			var amount_to = 0;
			var rows = $('#paymentfor-wc-cvs-fee-table tbody').children().length;
			if ( 0 < rows ) {
				$('input[name^="amount_to"]').each( function( index, elem ) {
					amount_to = $(this).val();
				});
				amount_from = (amount_to) ? parseInt(amount_to) + 1 : '';
			}
			$('#paymentfor-wc-cvs-fee').append('<tr><td><input type="text" value="'+amount_from+'" placeholder="*" name="cvs_amount_from[]" class="ui-autocomplete-input fee-input" style="text-transform:uppercase" autocomplete="off"></td>'
				+'<td><input type="text" value="" placeholder="*" name="cvs_amount_to[]" class="ui-autocomplete-input fee-input" style="text-transform:uppercase" autocomplete="off"></td>'
				+'<td><input type="text" value="" placeholder="*" name="cvs_fee[]" class="ui-autocomplete-input fee-input" style="text-transform:uppercase" autocomplete="off"></td></tr>');
		},

		onDeleteRow: function() {
			$('.current-row').remove();
		},

		onSelectedRow: function() {
			var focused = $(':focus');
			$('#paymentfor-wc-cvs-fee-table tr').removeClass('current-row');
			$(focused).closest('tr').addClass('current-row');
		},
	};

	paymentfor_admin_cvs.init();
});
