import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { PaymentforWcCvs } from './payment-method';
import { PAYMENT_METHOD_NAME } from './constants';
import { getBlocksConfigurationCvs } from '../utils';

const PaymentforWcCvsComponent = ( { RenderedComponent, ...props } ) => {
	const [ errorMessage, setErrorMessage ] = useState( '' );

	useEffect( () => {
		// Promise.resolve( stripePromise ).then( ( { error } ) => {
		// 	if ( error ) {
		// 		setErrorMessage( error.message );
		// 	}
		// } );
	}, [ setErrorMessage ] );

	useEffect( () => {
		if ( errorMessage ) {
			throw new Error( errorMessage );
		}
	}, [ errorMessage ] );

	const { eventRegistration, emitResponse, billing } = props;
	const { onPaymentSetup } = eventRegistration;

	// The billing form is not rendered when "Use same address for billing" is checked,
	// so read the phone number from the cart store instead of the DOM.
	const billingPhone = billing?.billingAddress?.phone || '';

	useEffect( () => {
		const unsubscribe = onPaymentSetup( async () => {
			const PaymentforWcCvsStore = document.getElementById('paymentfor-wc-cvs-store')?.value || '';
			const config = getBlocksConfigurationCvs();
			const res = !billingPhone;

			if ( !res ) {
				return {
					type: emitResponse.responseTypes.SUCCESS,
					meta: {
						paymentMethodData: {
							is_block: true,
							'paymentfor-wc-cvs_store': PaymentforWcCvsStore,
						},
					},
				};
			} else {
				return {
					type: emitResponse.responseTypes.ERROR,
					message: config.message.error_phone,
				};
			}
		} );
		// Unsubscribes when this component is unmounted.
		return () => {
			unsubscribe();
		};
	}, [
		emitResponse.responseTypes.ERROR,
		emitResponse.responseTypes.SUCCESS,
		onPaymentSetup,
		billingPhone,
	] );

	return <RenderedComponent { ...props } />;
};

const PaymentforWcCvsLabel = (props) => {
	const {PaymentMethodLabel} = props.components;

	const labelText =
		getBlocksConfigurationCvs()?.title ??
		'Paymentfor Gateway for WooCommerce CVS';

	return <PaymentMethodLabel text={labelText}/>;
};

const PaymentforWcCvsMethod = {
	name: PAYMENT_METHOD_NAME,
	label: <PaymentforWcCvsLabel/>,
	content: <PaymentforWcCvsComponent RenderedComponent={ PaymentforWcCvs } />,
	edit: <PaymentforWcCvsComponent RenderedComponent={ PaymentforWcCvs } />,
	canMakePayment: () => getBlocksConfigurationCvs() !== null,
	ariaLabel: 'Paymentfor Gateway for WooCommerce CVS',
	supports: {
		// Use `false` as fallback values in case server provided configuration is missing.
		features: getBlocksConfigurationCvs()?.supports ?? [],
	},
};

export default PaymentforWcCvsMethod;
