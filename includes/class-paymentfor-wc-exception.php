<?php
/**
 * Paymentfor_WC_Exception class.
 *
 * Extends Exception to provide additional data.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Paymentfor_WC_Exception class.
 *
 * @since 1.0.0
 */
class Paymentfor_WC_Exception extends Exception {

	/**
	 * Error message.
	 *
	 * @var string sanitized/localized
	 */
	protected $localized_message;

	/**
	 * Error code.
	 *
	 * @var string sanitized/localized
	 */
	protected $error_code;

	/**
	 * Setup exception.
	 *
	 * @param string $error_message Full response.
	 * @param string $localized_message user-friendly translated error message.
	 * @param string $error_code Machine-readable error code, e.g `woocommerce_invalid_product_id`.
	 */
	public function __construct( $error_message = '', $localized_message = '', $error_code = '' ) {
		$this->localized_message = $localized_message;
		$this->error_code        = $error_code;
		parent::__construct( $error_message );
	}

	/**
	 * Returns the localized message.
	 *
	 * @return string
	 */
	public function getLocalizedMessage() {
		if ( ! empty( $this->localized_message ) ) {
			return $this->localized_message;
		}
		return __( 'Unknown error', 'paymentfor-gateway-for-woocommerce' ) . '<br />';
	}

	/**
	 * Returns the error code.
	 *
	 * @return mixed|string
	 */
	public function getErrorCode() {
		return $this->error_code;
	}
}
