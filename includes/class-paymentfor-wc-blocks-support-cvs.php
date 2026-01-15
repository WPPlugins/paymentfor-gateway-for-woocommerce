<?php
/**
 * Paymentfor Gateway for WooCommerce Blocks Support.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Automattic\WooCommerce\Blocks\Payments\PaymentResult;
use Automattic\WooCommerce\Blocks\Payments\PaymentContext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Paymentfor_WC_Blocks_Support_CVS class.
 *
 * Blocks Support class that extends AbstractPaymentMethodType to provide
 * WooCommerce Blocks integration for Paymentfor Gateway convenience store payment method.
 *
 * @since 1.0.0
 */
final class Paymentfor_WC_Blocks_Support_CVS extends AbstractPaymentMethodType {

	/**
	 * The gateway instance.
	 *
	 * @var WC_Gateway_Paymentfor_WC_CVS
	 */
	private $gateway;

	/**
	 * Payment method name/id/slug.
	 *
	 * @var string
	 */
	protected $name = PAYMENTFOR_WC_PREFIX_ID . '-cvs';

	/**
	 * Initializes the payment method type.
	 */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_' . $this->name . '_settings', array() );
		$gateways       = WC()->payment_gateways->payment_gateways();
		$this->gateway  = $gateways[ $this->name ] ?? null;
	}

	/**
	 * Returns if this payment method should be active. If false, the scripts will not be enqueued.
	 *
	 * @return boolean
	 */
	public function is_active() {
		if ( is_null( $this->gateway ) ) {
			return false;
		}
		return $this->gateway->is_available();
	}

	/**
	 * Returns an array of scripts/handles to be registered for this payment method.
	 *
	 * @return array
	 */
	public function get_payment_method_script_handles() {

		$script_path       = '/build/index.js';
		$script_asset_path = PAYMENTFOR_WC_PLUGIN_DIR . '/build/index.asset.php';
		if ( file_exists( $script_asset_path ) ) {
			$script_asset = require $script_asset_path;
		} else {
			$script_asset = array(
				'dependencies' => array(),
				'version'      => PAYMENTFOR_WC_VERSION,
			);
		}
		$script_url = PAYMENTFOR_WC_PLUGIN_URL . $script_path;

		wp_register_script(
			'wc-paymentfor-wc-blocks',
			$script_url,
			$script_asset['dependencies'],
			$script_asset['version'],
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'wc-paymentfor-wc-blocks', 'paymentfor-gateway-for-woocommerce', plugin_dir_path( __FILE__ ) . 'languages' );
		}

		return array( 'wc-paymentfor-wc-blocks' );
	}

	/**
	 * Returns an array of key=>value pairs of data made available to the payment methods script.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {

		$customer_id = get_current_user_id();
		$language    = array();
		$form        = '';

		$checkout_page_id = get_option( 'woocommerce_checkout_page_id' );
		if ( is_page( $checkout_page_id ) ) {
			ob_start();
			$this->gateway->payment_fields();
			$form = ob_get_contents();
			ob_end_clean();
		}
		$data = array(
			'title'       => $this->get_setting( 'title' ),
			'description' => $this->get_setting( 'description' ),
			'supports'    => array_filter( $this->gateway->supports, array( $this->gateway, 'supports' ) ),
			'language'    => $language,
			'form'        => $form,
			'message'     => array(
				'error_phone' => __( 'Phone number is required for this payment method.', 'paymentfor-gateway-for-woocommerce' ),
			),
		);

		return $data;
	}
}
