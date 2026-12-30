import {getBlocksConfigurationPaypay} from '../utils';
import parse from 'html-react-parser';

/**
 * Paymentfor PayPay component
 *
 * @param {RegisteredPaymentMethodProps} props Incoming props
 */
const PaymentforWcPaypayComponent = ( {
	billing,
	eventRegistration,
	emitResponse,
	components,
} ) => {

	const config = getBlocksConfigurationPaypay();
	const form = config?.form || '';
	return (
		<>
			<div id="paymentfor-wc-paypay-payment-data" name="charge_form">
				{ parse(form) }
			</div>
		</>
	);
};

export const PaymentforWcPaypay = (props) => {
	return (
		<PaymentforWcPaypayComponent {...props} />
	);
};
