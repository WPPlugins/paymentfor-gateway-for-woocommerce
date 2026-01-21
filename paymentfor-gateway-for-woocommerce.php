<?php
/**
 * Plugin Name: Paymentfor Gateway for WooCommerce
 * Description: Paymentfor Gateway for WooCommerce enables credit card, convenience store, and PayPay payments in WooCommerce.
 * Author: Welcart Inc.
 * Author URI: https://www.welcart.com/
 * Version: 1.0.1
 * Requires Plugins: woocommerce
 * WC requires at least: 3.5
 * WC tested up to: 10.4
 * License: GNU General Public License v2.0
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: paymentfor-gateway-for-woocommerce
 * Domain Path: /languages
 *
 * @package Paymentfor Gateway for WooCommerce
 */

use Automattic\WooCommerce\Blocks\Registry\FactoryType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PAYMENTFOR_WC_VERSION', '1.0.1' );
define( 'PAYMENTFOR_WC_PLUGIN_FILE', __FILE__ );
define( 'PAYMENTFOR_WC_PLUGIN_DIR', untrailingslashit( __DIR__ ) );
define( 'PAYMENTFOR_WC_PLUGIN_URL', untrailingslashit( plugin_dir_url( __FILE__ ) ) );
define( 'PAYMENTFOR_WC_PLUGIN_BASENAME', untrailingslashit( plugin_basename( __FILE__ ) ) );
define( 'PAYMENTFOR_WC_PREFIX_ID', 'paymentfor-wc' );

if ( ! class_exists( 'Paymentfor_WC' ) ) {
	include_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc.php';
}

global $paymentfor_wc;
$paymentfor_wc = Paymentfor_WC::get_instance();

/**
 * WooCommerce Block Support for Paymentfor.
 *
 * @return void
 */
function woocommerce_gateway_paymentfor_wc_block_support() {
	if ( class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-blocks-support.php';
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
				$payment_method_registry->register( new Paymentfor_WC_Blocks_Support() );
			}
		);
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-blocks-support-cvs.php';
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
				$payment_method_registry->register( new Paymentfor_WC_Blocks_Support_CVS() );
			}
		);
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-blocks-support-paypay.php';
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
				$payment_method_registry->register( new Paymentfor_WC_Blocks_Support_PayPay() );
			}
		);
	}
}
add_action( 'woocommerce_blocks_loaded', 'woocommerce_gateway_paymentfor_wc_block_support' );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
