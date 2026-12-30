import { getSetting } from '@woocommerce/settings';

export const getBlocksConfigurationCredit = () => {
	const paymentforWcCreditServerData = getSetting( 'paymentfor-wc_data', null );
	return paymentforWcCreditServerData;
};

export const getBlocksConfigurationCvs = () => {
	const paymentforWcServerCvsData = getSetting( 'paymentfor-wc-cvs_data', null );
	return paymentforWcServerCvsData;
};

export const getBlocksConfigurationPaypay = () => {
	const paymentforWcServerPaypayData = getSetting( 'paymentfor-wc-paypay_data', null );
	return paymentforWcServerPaypayData;
};
