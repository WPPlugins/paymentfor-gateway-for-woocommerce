<?php
/**
 * Functions.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

/**
 * Constant definitions.
 */
const PAYMENTFOR_WC_METHOD_CARD      = PAYMENTFOR_WC_PREFIX_ID;             // Payment method: Card.
const PAYMENTFOR_WC_METHOD_CVS       = PAYMENTFOR_WC_PREFIX_ID . '-cvs';    // Payment method: CVS.
const PAYMENTFOR_WC_METHOD_PAYPAY    = PAYMENTFOR_WC_PREFIX_ID . '-paypay'; // Payment method: PayPay.
const PAYMENTFOR_WC_SETTINGS_CARD    = 'woocommerce_' . PAYMENTFOR_WC_PREFIX_ID . '_settings';        // Settings: Card.
const PAYMENTFOR_WC_SETTINGS_CVS     = 'woocommerce_' . PAYMENTFOR_WC_PREFIX_ID . '-cvs_settings';    // Settings: CVS.
const PAYMENTFOR_WC_SETTINGS_PAYPAY  = 'woocommerce_' . PAYMENTFOR_WC_PREFIX_ID . '-paypay_settings'; // Settings: PayPay.
const PAYMENTFOR_WC_METAKEY_SID      = '_' . PAYMENTFOR_WC_PREFIX_ID . '_SID';      // Order meta key: SID.
const PAYMENTFOR_WC_METAKEY_CUSTOMER = '_' . PAYMENTFOR_WC_PREFIX_ID . '_customer'; // Order meta key: Customer ID whose card is registered by the payment.
const PAYMENTFOR_WC_METAKEY_USER_ID  = '_' . PAYMENTFOR_WC_PREFIX_ID . '_IP_USER_ID'; // Order meta key: IP_USER_ID sent with the payment request.
const PAYMENTFOR_WC_METAKEY_CVS_SHNO = '_' . PAYMENTFOR_WC_PREFIX_ID . '_CVS_SHNO'; // Order meta key: CVS payment number.
const PAYMENTFOR_WC_METAKEY_CVS_FURL = '_' . PAYMENTFOR_WC_PREFIX_ID . '_CVS_FURL'; // Order meta key: CVS payment URL.
const PAYMENTFOR_WC_MAX_SID_LENGTH   = 16; // Maximum length available for SID.
const PAYMENTFOR_WC_TIMESTAMP_LENGTH = 6;  // Length of timestamp suffix in SID.

const PAYMENTFOR_WC_METAKEY_CVS_KINGAKU = '_' . PAYMENTFOR_WC_PREFIX_ID . '_CVS_KINGAKU'; // Order meta key: Amount of the CVS payment application.

const PAYMENTFOR_WC_NOTIFICATION_IP_RANGES = array( '27.110.52.0/27' ); // Source IP ranges of Payment for notifications.

/**
 * Generate unique SID.
 *
 * @param string $prefix Prefix (max 3 characters recommended).
 * @param int    $order_id Order ID.
 * @return string Unique SID (within 16 characters).
 */
function paymentfor_wc_generate_sid( $prefix, $order_id ) {

	// Get prefix length.
	$prefix_len = strlen( $prefix );

	// Calculate maximum length available for order_id.
	$max_order_id_len = PAYMENTFOR_WC_MAX_SID_LENGTH - $prefix_len - PAYMENTFOR_WC_TIMESTAMP_LENGTH;

	// Truncate order_id from the end if it's too long.
	$short_order_id = substr( (string) $order_id, -$max_order_id_len );

	// Get last 6 digits of timestamp.
	$timestamp_suffix = substr( (string) time(), -PAYMENTFOR_WC_TIMESTAMP_LENGTH );

	// Generate SID.
	$sid = $prefix . $short_order_id . $timestamp_suffix;

	return $sid;
}

/**
 * Whether the SID was generated for the order by paymentfor_wc_generate_sid().
 *
 * @since 1.0.6
 * @param string $sid      SID.
 * @param string $prefix   Prefix.
 * @param int    $order_id Order ID.
 * @return bool
 */
function paymentfor_wc_is_sid_for_order( $sid, $prefix, $order_id ) {

	$max_order_id_len = PAYMENTFOR_WC_MAX_SID_LENGTH - strlen( $prefix ) - PAYMENTFOR_WC_TIMESTAMP_LENGTH;
	$short_order_id   = substr( (string) $order_id, -$max_order_id_len );
	$pattern          = '/^' . preg_quote( $prefix . $short_order_id, '/' ) . '\d{' . PAYMENTFOR_WC_TIMESTAMP_LENGTH . '}$/';

	return 1 === preg_match( $pattern, (string) $sid );
}

/**
 * Whether the current request comes from the Payment for notification server.
 *
 * @since 1.0.6
 * @return bool
 */
function paymentfor_wc_is_notification_ip() {

	$remote_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$ip_long   = ip2long( $remote_ip );
	if ( false === $ip_long ) {
		return false;
	}

	foreach ( PAYMENTFOR_WC_NOTIFICATION_IP_RANGES as $range ) {
		list( $subnet, $bits ) = explode( '/', $range );
		$mask                  = -1 << ( 32 - (int) $bits );
		if ( ( $ip_long & $mask ) === ( ip2long( $subnet ) & $mask ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Get a parameter of the notification from Payment for.
 *
 * @since 1.0.8
 * @param string $key    Parameter name.
 * @param int    $filter Filter ID.
 * @return mixed Null if the parameter is not set.
 */
function paymentfor_wc_get_notification_param( $key, $filter = FILTER_SANITIZE_SPECIAL_CHARS ) {

	// The notification is sent by either POST or GET.
	$value = filter_input( INPUT_POST, $key, $filter );

	return ( null === $value ) ? filter_input( INPUT_GET, $key, $filter ) : $value;
}

/**
 * Store in the session that the customer has started the payment for the order.
 *
 * @since 1.0.7
 * @param int $order_id Order ID.
 * @return void
 */
function paymentfor_wc_set_payment_session( $order_id ) {
	global $wp;

	if ( ! WC()->session ) {
		return;
	}

	// The session of a guest without the cookie is not saved, such as on the order pay page.
	if ( is_callable( array( WC()->session, 'set_customer_session_cookie' ) ) && ! WC()->session->has_session() ) {
		WC()->session->set_customer_session_cookie( true );
	}

	// The page where the payment was started is also stored, to return to it when the payment fails.
	WC()->session->set( 'paymentfor_payment_' . absint( $order_id ), empty( $wp->query_vars['order-pay'] ) ? 1 : 'order-pay' );
}

/**
 * Get the URL of the page to retry the payment.
 *
 * @since 1.0.8
 * @param WC_Order $order Order object.
 * @return string Order pay page if the current visitor started the payment there, checkout page otherwise.
 */
function paymentfor_wc_get_payment_page_url( $order ) {

	$started = WC()->session ? WC()->session->get( 'paymentfor_payment_' . $order->get_id() ) : '';
	if ( 'order-pay' === $started && $order->needs_payment() ) {
		return $order->get_checkout_payment_url();
	}

	return wc_get_checkout_url();
}

/**
 * Whether the current visitor is the customer of the order.
 *
 * @since 1.0.7
 * @param WC_Order $order Order object.
 * @return bool
 */
function paymentfor_wc_is_order_customer( $order ) {

	// The customer who started the payment.
	if ( WC()->session && WC()->session->get( 'paymentfor_payment_' . $order->get_id() ) ) {
		return true;
	}

	// The logged-in customer who placed the order.
	return is_user_logged_in() && get_current_user_id() === $order->get_customer_id();
}

/**
 * Whether the email address contains symbols that Payment for does not accept.
 * Only alphanumeric characters, "-", "_", "." and "@" are accepted.
 *
 * @since 1.0.7
 * @param string $email Email address.
 * @return bool
 */
function paymentfor_wc_has_invalid_email_symbol( $email ) {

	return 1 === preg_match( '/[^A-Za-z0-9\-_.@]/', (string) $email );
}

/**
 * Validate the billing email address before the payment is processed.
 *
 * @since 1.0.7
 * @return bool
 */
function paymentfor_wc_validate_billing_email() {
	global $wp;

	$order = ! empty( $wp->query_vars['order-pay'] ) ? wc_get_order( absint( $wp->query_vars['order-pay'] ) ) : false;

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce checkout form handles nonce verification.
	if ( $order ) {
		// Order pay page.
		$email = $order->get_billing_email();
	} elseif ( isset( $_POST['billing_email'] ) ) {
		// Classic checkout.
		$email = sanitize_text_field( wp_unslash( $_POST['billing_email'] ) );
	} else {
		// Block checkout.
		$email = WC()->customer ? WC()->customer->get_billing_email() : '';
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	if ( paymentfor_wc_has_invalid_email_symbol( $email ) ) {
		wc_add_notice( __( 'The email address contains symbols that cannot be used. Only the symbols "-", "_", "." and "@" can be used.', 'paymentfor-gateway-for-woocommerce' ), 'error' );
		return false;
	}

	return true;
}

/**
 * SJIS変換＆文字数制限.
 *
 * @param string $value 入力値.
 * @param int    $limit 文字数制限.
 *
 * @return array|false|mixed|string
 */
function paymentfor_wc_mb_string_format_sjis( $value, $limit = null ) {

	if ( function_exists( 'mb_convert_encoding' ) ) {
		$value = mb_convert_encoding( $value, 'SJIS', 'UTF-8' );
	} elseif ( function_exists( 'iconv' ) ) {
		$value = iconv( 'UTF-8', 'SJIS//IGNORE', $value );
	}

	if ( ! is_null( $limit ) && strlen( $value ) > $limit ) {
		$value = mb_strcut( $value, 0, $limit, 'SJIS' );
	}

	return $value;
}

/**
 * Trim string to byte limit based on SJIS encoding, returning UTF-8.
 *
 * @param string $value Input value in UTF-8.
 * @param int    $limit Byte limit in SJIS encoding.
 *
 * @return string
 */
function paymentfor_wc_trim_by_sjis_bytes( $value, $limit ) {

	$sjis = mb_convert_encoding( $value, 'SJIS', 'UTF-8' );
	if ( strlen( $sjis ) > $limit ) {
		$sjis  = mb_strcut( $sjis, 0, $limit, 'SJIS' );
		$value = mb_convert_encoding( $sjis, 'UTF-8', 'SJIS' );
	}
	return $value;
}

/**
 * 国番号（ISO 3166-1 Alpha-2 から Numeric への変換テーブル）
 *
 * @param string $country 国コード.
 * @return string
 */
function paymentfor_wc_alpha_to_numeric( $country ) {

	$alpha_to_numeric = array(
		// アジア・太平洋.
		'JP' => '392', // 日本.
		'KR' => '410', // 韓国.
		'CN' => '156', // 中国.
		'TW' => '158', // 台湾.
		'HK' => '344', // 香港.
		'MO' => '446', // マカオ.
		'SG' => '702', // シンガポール.
		'MY' => '458', // マレーシア.
		'TH' => '764', // タイ.
		'VN' => '704', // ベトナム.
		'ID' => '360', // インドネシア.
		'PH' => '608', // フィリピン.
		'IN' => '356', // インド.
		'AU' => '036', // オーストラリア.
		'NZ' => '554', // ニュージーランド.

		// 北米.
		'US' => '840', // アメリカ.
		'CA' => '124', // カナダ.
		'MX' => '484', // メキシコ.

		// ヨーロッパ.
		'GB' => '826', // イギリス.
		'DE' => '276', // ドイツ.
		'FR' => '250', // フランス.
		'IT' => '380', // イタリア.
		'ES' => '724', // スペイン.
		'NL' => '528', // オランダ.
		'BE' => '056', // ベルギー.
		'CH' => '756', // スイス.
		'AT' => '040', // オーストリア.
		'SE' => '752', // スウェーデン.
		'NO' => '578', // ノルウェー.
		'DK' => '208', // デンマーク.
		'FI' => '246', // フィンランド.
		'IE' => '372', // アイルランド.
		'PT' => '620', // ポルトガル.
		'GR' => '300', // ギリシャ.
		'PL' => '616', // ポーランド.
		'CZ' => '203', // チェコ.
		'HU' => '348', // ハンガリー.
		'RU' => '643', // ロシア.

		// その他.
		'BR' => '076', // ブラジル.
		'AR' => '032', // アルゼンチン.
		'CL' => '152', // チリ.
		'ZA' => '710', // 南アフリカ.
		'EG' => '818', // エジプト.
		'AE' => '784', // UAE.
		'SA' => '682', // サウジアラビア.
		'IL' => '376', // イスラエル.
		'TR' => '792', // トルコ.
	);

	$numeric = ( isset( $alpha_to_numeric[ $country ] ) ) ? $alpha_to_numeric[ $country ] : '';
	return $numeric;
}
