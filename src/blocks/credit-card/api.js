export const getToken = (...props) => {
	const { tokenCode, setTokenCode } = props;
	const isNumberString = n => typeof n === 'string' && n !== '' && ! isNaN( n );

	return new Promise((resolve) => {
		const card_number_elem = document.getElementById('paymentfor_token-card-number');
		const card_expmm_elem = document.getElementById('paymentfor_token-card-expmm');
		const card_expyy_elem = document.getElementById('paymentfor_token-card-expyy');
		const card_cvc_elem = document.getElementById('paymentfor_token-card-cvc');
		const card_holder_elem = document.getElementById('paymentfor_token-card-holder');
		const token_elem = document.getElementById('paymentfor_token_id');

		let check = true;

		if ( !isNumberString(card_number_elem.value) ) {
			check = false;
		}
		if ( !isNumberString(card_expmm_elem.value) ) {
			check = false;
		}
		if ( !isNumberString(card_expyy_elem.value) ) {
			check = false;
		}
		if ( !isNumberString(card_cvc_elem.value) ) {
			check = false;
		}
		if ( !isValidInput(card_holder_elem.value) ) {
			check = false;
		}
		if ( !check ) {
			resolve(false);
		}

		let card_number = card_number_elem.value;
		card_number = card_number.replace(/ /g, '');
		const exp_m = card_expmm_elem.value;
		const exp_y = card_expyy_elem.value;
		const cvc = card_cvc_elem.value;
		const card_holder = card_holder_elem.value;
		if ( metapspayment.validateCardNumber(card_number) && metapspayment.validateExpiry(exp_m,exp_y) && metapspayment.validateCSC(cvc) ) {
			token_elem.value = '';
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
				function( status, response ) {
					if ( response.error ) {
						resolve(false);
					} else {
						resolve(response);
					}
				}
			);
		} else {
			resolve(false);
		}
	});
}
