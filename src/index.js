/**
 * Registers a new block provided a unique name and an object defining its behavior.
 *
 * @see https://developer.wordpress.org/block-editor/reference-guides/block-api/block-registration/
 */
import {
	registerPaymentMethod,
	registerExpressPaymentMethod,
} from '@woocommerce/blocks-registry';

/**
 * Internal dependencies
 */
import paymentforWcCreditMethod from './blocks/credit-card';
import paymentforWcCvsMethod from './blocks/cvs';
import paymentforWcPaypayMethod from './blocks/paypay';

/**
 * Lets webpack process CSS, SASS or SCSS files referenced in JavaScript files.
 * All files containing `style` keyword are bundled together. The code used
 * gets applied both to the front of your site and to the editor.
 *
 * @see https://www.npmjs.com/package/@wordpress/scripts#using-css
 */
import './style.scss';
import {getBlocksConfigurationCredit, getBlocksConfigurationCvs, getBlocksConfigurationPaypay} from "./blocks/utils";

if (getBlocksConfigurationCredit() !== null) {
	registerPaymentMethod(paymentforWcCreditMethod);
}
if (getBlocksConfigurationCvs() !== null) {
	registerPaymentMethod(paymentforWcCvsMethod);
}
if (getBlocksConfigurationPaypay() !== null) {
	registerPaymentMethod(paymentforWcPaypayMethod);
}
