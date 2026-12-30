import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { PaymentforWcPaypay } from './payment-method';
import { PAYMENT_METHOD_NAME } from './constants';
import { getBlocksConfigurationPaypay } from '../utils';

const PaymentforWcPaypayComponent = ( { RenderedComponent, ...props } ) => {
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

	const { eventRegistration, emitResponse } = props;
	const { onPaymentSetup } = eventRegistration;

	useEffect( () => {
		const unsubscribe = onPaymentSetup( async () => {
			const res = true;

			if(res){
				return {
					type: emitResponse.responseTypes.SUCCESS,
					meta: {
						paymentMethodData: {
							is_block: true,
						},
					},
				};
			} else {
				return {
					type: emitResponse.responseTypes.ERROR,
					message: 'There was an error',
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
	] );

	return <RenderedComponent { ...props } />;
};

const PaymentforWcPaypayLabel = (props) => {
	const {PaymentMethodLabel} = props.components;

	const labelText =
		getBlocksConfigurationPaypay()?.title ??
		'Paymentfor Gateway for WooCommerce PayPay';

	return <PaymentMethodLabel text={labelText}/>;
};

const PaymentforWcPaypayMethod = {
	name: PAYMENT_METHOD_NAME,
	label: <PaymentforWcPaypayLabel/>,
	content: <PaymentforWcPaypayComponent RenderedComponent={ PaymentforWcPaypay } />,
	edit: <PaymentforWcPaypayComponent RenderedComponent={ PaymentforWcPaypay } />,
	canMakePayment: () => getBlocksConfigurationPaypay() !== null,
	ariaLabel: 'Paymentfor Gateway for WooCommerce PayPay',
	supports: {
		// Use `false` as fallback values in case server provided configuration is missing.
		features: getBlocksConfigurationPaypay()?.supports ?? [],
	},
};

export default PaymentforWcPaypayMethod;
