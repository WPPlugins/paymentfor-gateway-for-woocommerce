import {getBlocksConfigurationCvs} from '../utils';
import parse from 'html-react-parser';

/**
 * Paymentfor CVS component
 *
 * @param {RegisteredPaymentMethodProps} props Incoming props
 */
const PaymentforWcCvsComponent = ( {
	billing,
	eventRegistration,
	emitResponse,
	components,
} ) => {

	const config = getBlocksConfigurationCvs();
	const form = config?.form || '';
	return (
		<>
			<div id="paymentfor-wc-cvs-payment-data" name="charge_form">
				{ parse(form) }
			</div>
		</>
	);
};

export const PaymentforWcCvs = (props) => {
	return (
		<PaymentforWcCvsComponent {...props} />
	);
};
