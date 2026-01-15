<?php
/**
 * Paymentfor_WC_Install class.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Paymentfor_WC_Install class.
 *
 * Creates payment log table for Paymentfor Gateway for WooCommerce.
 *
 * @since 1.0.0
 */
class Paymentfor_WC_Install {

	/**
	 * Create tables.
	 */
	public static function create_tables() {
		global $wpdb;

		$wpdb->hide_errors();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = '';
		if ( $wpdb->has_cap( 'collation' ) ) {
			$collate = $wpdb->get_charset_collate();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}paymentfor_wc_log';" ) !== $wpdb->prefix . 'paymentfor_wc_log' ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$query = "CREATE TABLE {$wpdb->prefix}paymentfor_wc_log (
log_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
timestamp datetime NOT NULL,
order_id BIGINT UNSIGNED NULL,
sid char(20) NOT NULL,
seq char(20) NOT NULL,
response longtext NOT NULL,
payment_type char(20) NULL,
log_type char(20) NULL,
status char(50) NULL,
cvs_store char(10) NULL,
PRIMARY KEY (log_id),
KEY sid (sid),
KEY seq (seq),
KEY order_sid (order_id, sid),
KEY sid_seq (sid, seq),
KEY order_id (order_id)
) $collate;";
			dbDelta( $query );
		}
	}
}
