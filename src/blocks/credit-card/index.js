import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { PaymentforWcCreditCard } from './payment-method';
import { PAYMENT_METHOD_NAME } from './constants';
import { getBlocksConfigurationCredit } from '../utils';
import { getToken } from './api';

async function onBlockRenderedFor3dsForm() {
	document.getElementById('radio-control-wc-payment-method-options-paymentfor-wc').click();
	await onBlockRenderedFor3dsSubmit();
}

function onBlockRenderedFor3dsSubmit() {

	return new Promise(resolve => {
		let count = 0

		const id = setInterval(() => {
			if (count > 60 * 10) {
				resolve(false);
			}
			if (document.querySelector('.wc-block-components-checkout-place-order-button')) {
				document.querySelector('.wc-block-components-checkout-place-order-button').click();
				resolve(true);
			}
			count++;
		}, 1000)
	})
}
// console.log('=== blocks/credit-card/index.js loaded ===');

function checkPaymentError() {
	if ( !document.body.classList.contains('woocommerce-checkout') ) {
		// console.log('Not checkout page, skipping error check');
		return;
	}

	const urlParams = new URLSearchParams(window.location.search);
	const orderIdFromUrl = urlParams.get('order_id');
	const hasPaymentError = urlParams.get('payment_error');
	// console.log('checkPaymentError: orderIdFromUrl =', orderIdFromUrl);
	// console.log('checkPaymentError: hasPaymentError =', hasPaymentError);

	if (hasPaymentError && orderIdFromUrl) {
		// console.log('Payment error detected from URL - showing notice');
		const errorMessage = paymentfor_params.message.error_card;

		try {
			const errorDiv = document.createElement('div');
			errorDiv.className = 'wc-block-components-notice-banner is-error is-dismissible paymentfor-error-notice';
			errorDiv.role = 'alert';
			errorDiv.style.cssText = 'background-color: #fee; border: 1px solid #c00; padding: 12px; margin: 12px 0; color: #c00;';
			errorDiv.textContent = errorMessage;

			const noticesContainer = document.querySelector('[role="region"][aria-label*="Notices"]');
			// console.log('noticesContainer:', noticesContainer);

			if (noticesContainer) {
				// console.log('Notices container found');
				noticesContainer.appendChild(errorDiv);
				// console.log('Error notice appended to container');
			} else {
				// console.log('Notices container not found, trying alternative method');
				const mainContent = document.querySelector('main') || document.querySelector('[role="main"]') || document.querySelector('.wc-block-checkout');
				// console.log('mainContent:', mainContent);

				if (mainContent) {
					mainContent.insertBefore(errorDiv, mainContent.firstChild);
					// console.log('Error notice inserted to mainContent');
				} else {
					document.body.insertBefore(errorDiv, document.body.firstChild);
					// console.log('Error notice inserted to body');
				}
			}

			const cleanUrl = window.location.origin + window.location.pathname;
			// console.log('Before replaceState - current URL:', window.location.href);
			// console.log('Clean URL:', cleanUrl);
			window.history.replaceState({}, document.title, cleanUrl);
			// console.log('URL parameters cleaned');
			// console.log('After replaceState - current URL:', window.location.href);
		} catch (e) {
			console.error('Error processing payment error notification:', e);
		}
	}
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', checkPaymentError);
} else {
	checkPaymentError();
}

document.addEventListener('DOMContentLoaded', async function () {

	if ( !document.body.classList.contains('woocommerce-checkout') ) {
		return;
	}

	const config = getBlocksConfigurationCredit();

	if (config && config.response_data_3d) {
		const response_data_3d = config.response_data_3d;
		if (Object.keys(response_data_3d).length !== 0) {
			const paymentBlock = document.querySelector('.wp-block-woocommerce-checkout-payment-block')
			if (paymentBlock) {
				onBlockRenderedFor3dsForm();
			}

			const observer = new MutationObserver(function (mutations) {
				mutations.forEach(function (mutation) {
					if (mutation.addedNodes.length > 0) {
						mutation.addedNodes.forEach(function (node) {
							if (node.nodeType === 1 && node.matches('.wp-block-woocommerce-checkout-payment-block')) {
								onBlockRenderedFor3dsForm();
								onBlockRenderedFor3dsSubmit();
							}
						});
					}
				});
			});

			observer.observe(document.body, {childList: true, subtree: true});
		}
	}
});

const PaymentforWcCreditComponent = ( { RenderedComponent, ...props } ) => {

	const [ errorMessage, setErrorMessage ] = useState( '' );

	// Clear the error notice when the customer switches to another payment method.
	useEffect( () => {
		const clearErrorNotices = () => {
			const errorNotices = document.querySelectorAll('.wc-block-components-notice-banner.is-error.paymentfor-error-notice');
			errorNotices.forEach(notice => {
				notice.remove();
			});
		};
		return clearErrorNotices;
	}, []);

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
	const tokenCodeRef = React.useRef(null);
	props.tokenCodeRef = tokenCodeRef;

	const getPayWayValue = () => {
		let selectedPayWayValue = '01'
		const allPayWaySelects = document.querySelectorAll('select[name=paymentfor-wc_card_paytype]');
		const enabledSelectsPayWay = Array.from(allPayWaySelects).filter(select => !select.disabled);
		enabledSelectsPayWay.forEach(select => {
			selectedPayWayValue = select.options[select.selectedIndex].value;
		});
		return selectedPayWayValue;
	}

	const errorMassage = {
		type: emitResponse.responseTypes.ERROR,
		message: paymentfor_params.message.error_card,
	}

	useEffect( () => {
		// console.log('=== useEffect onPaymentSetup started ===');
		const unsubscribe = onPaymentSetup( async () => {
			// console.log('=== onPaymentSetup called ===');
			const config = getBlocksConfigurationCredit();
			let paymentMethodData = {
				is_block: true
			};

			if ( config.connection_type === 'link' ) {
				if ( paymentfor_params.is_user_logged_in && paymentfor_params.is_card_user ) {
					const card_user = document.querySelector( "input:checked[name=paymentfor_select_card]" );
					if ( card_user && card_user.value === 'saved' ) {
						paymentMethodData = Object.assign( paymentMethodData, { paymentfor_select_card: 'saved' } );
						const paymode = document.querySelector( 'select[name="paymentfor_paymode"]' );
						if ( paymode ) {
							paymentMethodData.paymentfor_paymode = paymode.value;
							if ( paymode.value === '61' ) {
								const incount = document.querySelector( 'select[name="paymentfor_incount"]' );
								if ( incount ) {
									paymentMethodData.paymentfor_incount = incount.value;
								}
							}
						}
					}
				}

				return {
					type: emitResponse.responseTypes.SUCCESS,
					meta: {
						paymentMethodData: paymentMethodData,
					},
				};
			}

			if ( paymentfor_params.is_user_logged_in && paymentfor_params.is_card_user ) {
				const card_user = document.querySelector( "input:checked[name=paymentfor_select_card]" );
				if ( card_user && card_user.value === 'saved' ) {
					paymentMethodData = Object.assign( paymentMethodData, { paymentfor_select_card: 'saved' } );
					const paymode = document.querySelector( 'select[name="paymentfor_paymode"]' );
					if ( paymode ) {
						paymentMethodData.paymentfor_paymode = paymode.value;
						if ( paymode.value === '61' ) {
							const incount = document.querySelector( 'select[name="paymentfor_incount"]' );
							if ( incount ) {
								paymentMethodData.paymentfor_incount = incount.value;
							}
						}
					}
					return {
						type: emitResponse.responseTypes.SUCCESS,
						meta: {
							paymentMethodData: paymentMethodData,
						},
					};
				}
			}

			const res = await getToken( props );
			if ( ! res ) {
				return errorMassage;
			}
			paymentMethodData = Object.assign( paymentMethodData, { paymentfor_token_id: res.id } );

			const paymode = document.querySelector( 'select[name="paymentfor_paymode"]' );
			if ( paymode ) {
				paymentMethodData.paymentfor_paymode = paymode.value;
				if ( paymode.value === '61' ) {
					const incount = document.querySelector( 'select[name="paymentfor_incount"]' );
					if ( incount ) {
						paymentMethodData.paymentfor_incount = incount.value;
					}
				}
			}

			return {
				type: emitResponse.responseTypes.SUCCESS,
				meta: {
					paymentMethodData: paymentMethodData,
				},
			};
		} );
		// Unsubscribes when this component is unmounted.
		return () => {
			// console.log('=== useEffect cleanup ===');
			unsubscribe();
		};
	}, [
		emitResponse.responseTypes.ERROR,
		emitResponse.responseTypes.SUCCESS,
		onPaymentSetup,
	] );

	return <RenderedComponent { ...props } />;
};

const PaymentforWcCreditLabel = (props) => {
	const {PaymentMethodLabel} = props.components;

	const labelText =
		getBlocksConfigurationCredit()?.title ??
		'Paymentfor Gateway for WooCommerce Card';

	return <PaymentMethodLabel text={labelText}/>;
};

const PaymentforWcCreditMethod = {
	name: PAYMENT_METHOD_NAME,
	label: <PaymentforWcCreditLabel/>,
	content: <PaymentforWcCreditComponent RenderedComponent={ PaymentforWcCreditCard } />,
	edit: <PaymentforWcCreditComponent RenderedComponent={ PaymentforWcCreditCard } />,
	canMakePayment: () => getBlocksConfigurationCredit() !== null,
	ariaLabel: 'Paymentfor Gateway for WooCommerce Card',
	supports: {
		// Use `false` as fallback values in case server provided configuration is missing.
		showSavedCards: getBlocksConfigurationCredit()?.showSavedCards ?? false,
		showSaveOption: getBlocksConfigurationCredit()?.showSaveOption ?? false,
		features: getBlocksConfigurationCredit()?.supports ?? [],
	},
};

export default PaymentforWcCreditMethod;
