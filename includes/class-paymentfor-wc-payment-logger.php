<?php
/**
 * Paymentfor_WC_Payment_Logger class.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Paymentfor_WC_Payment_Logger class.
 *
 * Handles payment logging functionality for Paymentfor transactions.
 *
 * @since 1.0.0
 */
class Paymentfor_WC_Payment_Logger {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'woocommerce_delete_order_item', array( $this, 'clear_log' ) );
		add_action( 'woocommerce_deleted_order_items', array( $this, 'clear_log' ) );
	}

	/**
	 * Add log data.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $sid      SID.
	 * @param array  $params   Log parameters with optional keys:
	 *                         - timestamp: Transaction timestamp.
	 *                         - seq: Sequence number.
	 *                         - response: API response data.
	 *                         - status: Payment status.
	 *                         - payment_type: Type of payment.
	 *                         - log_type: Type of log entry.
	 *                         - cvs_store: Convenience store code.
	 */
	public static function add_log( $order_id, $sid, $params ) {
		global $wpdb;

		if ( empty( $timestamp ) ) {
			$timestamp = current_time( 'mysql' );
		}

		$default_params = array(
			'timestamp'    => $timestamp,
			'seq'          => '',
			'response'     => array(),
			'status'       => '',
			'payment_type' => '',
			'log_type'     => '',
			'cvs_store'    => '',
		);
		$params         = wp_parse_args( $params, $default_params );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$res = $wpdb->query(
			$wpdb->prepare( "INSERT INTO {$wpdb->prefix}paymentfor_wc_log ( `order_id`, `sid`, `timestamp`, `seq`, `response`, `status`, `payment_type`, `log_type`, `cvs_store` )
				VALUES ( %d, %s, %s, %s, %s, %s, %s, %s, %s )",
				$order_id,
				$sid,
				$params['timestamp'],
				$params['seq'],
				json_encode( $params['response'] ),
				$params['status'],
				$params['payment_type'],
				$params['log_type'],
				$params['cvs_store']
			)
		);
	}

	/**
	 * Check if a payment log exists for the given order and SID.
	 *
	 * This method is useful for preventing duplicate log entries when
	 * webhook notifications arrive before standard payment processing.
	 *
	 * @param int    $order_id Order ID to check.
	 * @param string $sid      Payment SID to check.
	 * @return bool True if at least one log entry exists, false otherwise.
	 */
	public static function has_log( $order_id, $sid ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}paymentfor_wc_log WHERE `order_id` = %d AND `sid` = %s",
				$order_id,
				$sid
			)
		);

		return $count > 0;
	}

	/**
	 * Get the latest log data.
	 *
	 * @param  int    $order_id  Order ID.
	 * @param  string $sid  SID.
	 *
	 * @return array|mixed|stdClass
	 */
	public static function get_first_log( $order_id, $sid ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$log_data = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}paymentfor_wc_log WHERE `order_id` = %d AND `sid` = %s ORDER BY `timestamp` ASC",
				$order_id,
				$sid
			)
		);

		return $log_data;
	}

	/**
	 * Get the latest log data.
	 *
	 * @param  int    $order_id Order ID.
	 * @param  string $sid      SID.
	 *
	 * @return array|mixed|stdClass
	 */
	public static function get_latest_log( $order_id, $sid ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$log_data = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}paymentfor_wc_log WHERE `order_id` = %d AND `sid` = %s ORDER BY `timestamp` DESC",
				$order_id,
				$sid
			)
		);

		return $log_data;
	}

	/**
	 * Get the log data.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $sid      SID.
	 * @param string $order_by Sort order for results. Accepts 'ASC' or 'DESC'. Default 'DESC'.
	 *
	 * @return array|mixed|stdClass
	 */
	public static function get_log( $order_id, $sid, $order_by = 'DESC' ) {
		global $wpdb;

		$allowed_order      = array( 'ASC', 'DESC' );
		$order_by_validated = in_array( strtoupper( $order_by ), $allowed_order, true ) ? strtoupper( $order_by ) : 'DESC';

		if ( 'ASC' === $order_by_validated ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$log_data = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}paymentfor_wc_log WHERE `order_id` = %d AND `sid` = %s ORDER BY `timestamp` ASC",
					$order_id,
					$sid
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$log_data = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}paymentfor_wc_log WHERE `order_id` = %d AND `sid` = %s ORDER BY `timestamp` DESC",
					$order_id,
					$sid
				)
			);
		}

		return $log_data;
	}

	/**
	 * Clear log data.
	 *
	 * @param int $order_id Order ID.
	 */
	public function clear_log( $order_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}paymentfor_wc_log WHERE `order_id` = %d", $order_id ) );
	}
}

new Paymentfor_WC_Payment_Logger();
