import { InlineCard, ThreeDSecure, ThreeDSecureResponse } from './elements';
import { getBlocksConfigurationCredit } from '../utils';
import parse from 'html-react-parser';

/**
 * Paymentfor Credit Card component
 *
 * @param {RegisteredPaymentMethodProps} props Incoming props
 */
const CreditCardComponent = ( {
	tokenCodeRef
} ) => {
	const config = getBlocksConfigurationCredit();
	const form = config?.form || '';
	return (
		<>
			<div id="paymentfor-wc-payment-data">
				{ parse( form ) }
				{/*<fieldset id="paymentfor-wc-payment-card-form" className="wc-payment-form">*/}
				{/*	<input type="hidden" name="paymentfor-wc_token_code" id="paymentfor-wc-token-code" value="" data-isblock="1" ref={tokenCodeRef} />*/}
				{/*	<input type="hidden" name="paymentfor-wc_billing_name" id="paymentfor-wc-billing-name" value="" />*/}
				{/*	{ parse(description) }*/}
				{/*	<InlineCard/>*/}
				{/*	<ThreeDSecure/>*/}
				{/*	<ThreeDSecureResponse/>*/}
				{/*</fieldset>*/}
			</div>
		</>
	);
};

export const PaymentforWcCreditCard = (props) => {
	return (
		<CreditCardComponent {...props} />
	);
};
