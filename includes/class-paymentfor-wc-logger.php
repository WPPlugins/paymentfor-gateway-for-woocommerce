<?php
/**
 * Paymentfor_WC_Logger class.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logger class.
 *
 * @since 1.0.0
 */
class Paymentfor_WC_Logger {

	/**
	 * The logger instance.
	 *
	 * @var WC_Logger|null
	 */
	public static $logger;

	/**
	 * Logging method.
	 *
	 * @param string $message Log message.
	 * @param string $level Optional. Default 'info'.
	 *     emergency|alert|critical|error|warning|notice|info|debug.
	 */
	public static function add_log( $message, $level = 'info' ) {

		$settings = get_option( PAYMENTFOR_WC_SETTINGS_CARD, array() );
		if ( empty( $settings ) || ( isset( $settings['logging'] ) && 'yes' !== $settings['logging'] ) ) {
			return;
		}

		if ( empty( self::$logger ) ) {
			self::$logger = wc_get_logger();
		}
		self::$logger->log( $level, $message, array( 'source' => 'paymentfor-gateway-for-woocommerce' ) );
	}
}
