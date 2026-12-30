<?php
/**
 * Uninstall Paymentfor Gateway for WooCommerce.
 *
 * Removes the gateway settings. The payment log table, the order meta and the user meta
 * are kept so that past payments remain traceable when the plugin is installed again.
 *
 * @package Paymentfor Gateway for WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$paymentfor_wc_option_names = array(
	'woocommerce_paymentfor-wc_settings',
	'woocommerce_paymentfor-wc-cvs_settings',
	'woocommerce_paymentfor-wc-paypay_settings',
	'paymentfor-wc_cvs_settlement_fees',
);

if ( is_multisite() ) {
	$paymentfor_wc_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $paymentfor_wc_site_ids as $paymentfor_wc_site_id ) {
		switch_to_blog( $paymentfor_wc_site_id );
		array_map( 'delete_option', $paymentfor_wc_option_names );
		restore_current_blog();
	}
} else {
	array_map( 'delete_option', $paymentfor_wc_option_names );
}
