<?php
/**
 * Paymentfor_WC_Connection class.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

/**
 * Paymentfor_WC_Connection class.
 */
class Paymentfor_WC_Connection {

	/**
	 * クレジット トークン作成URL.
	 */
	const PAYMENTFOR_CREDIT_TOKEN_JS = '//www.paydesign.jp/settle/token/metapsToken-min.js';

	/**
	 * クレジット 決済要求.
	 */
	const PAYMENTFOR_CREDIT_URL = 'https://www.paydesign.jp/settle/settle3/bp3.dll';

	/**
	 * クレジット トークン決済要求.
	 */
	const PAYMENTFOR_CREDIT_TOKEN_URL = 'https://www.paydesign.jp/settle/settle2/ubp3.dll';

	/**
	 * クレジット ユーザーID決済要求.
	 */
	const PAYMENTFOR_CREDIT_USER_URL = 'https://www.paydesign.jp/settle/settlex/credit2.dll';

	/**
	 * クレジット EMV3-DセキュアユーザーID決済要求.
	 */
	const PAYMENTFOR_CREDIT_USER_3DS_URL = 'https://www.paydesign.jp/settle/settlex/credit23d.dll';

	/**
	 * クレジット ユーザーID削除要求.
	 */
	const PAYMENTFOR_CREDIT_USER_DELETE_URL = 'https://www.paydesign.jp/settle_api/crdelete/crdelete.php';

	/**
	 * クレジット 決済確定要求.
	 */
	const PAYMENTFOR_CREDIT_CAPTURE_URL = 'https://www.paydesign.jp/settle/Fixation/crDkakutei.dll';

	/**
	 * クレジット 決済取消要求（与信取消）.
	 */
	const PAYMENTFOR_CREDIT_REVERSAL_URL = 'https://www.paydesign.jp/settle/Fixation/canauthp.dll';

	/**
	 * クレジット 決済返品要求（売上キャンセル）.
	 */
	const PAYMENTFOR_CREDIT_CANCELLATION_URL = 'https://www.paydesign.jp/settle/Fixation/cantorip.dll';

	/**
	 * Credit card: authorization status inquiry.
	 */
	const PAYMENTFOR_CREDIT_AUTH_CHECK_URL = 'https://www.paydesign.jp/settle/inquiry/reskaricr.dll';

	/**
	 * Credit card: capture status inquiry.
	 */
	const PAYMENTFOR_CREDIT_CAPTURE_CHECK_URL = 'https://www.paydesign.jp/settle/inquiry/result3.dll';

	/**
	 * クレジット 画面リターンURL.
	 * ex home_url( '/?wc-api=' . PAYMENTFOR_CARD_RETURN_WC_API )
	 */
	const PAYMENTFOR_CARD_RETURN_WC_API = 'wc_paymentfor_card_return_hook';

	/**
	 * クレジット 決済画面への中継ページ.
	 * ex home_url( '/?wc-api=' . PAYMENTFOR_CARD_REDIRECT_WC_API )
	 */
	const PAYMENTFOR_CARD_REDIRECT_WC_API = 'wc_paymentfor_card_redirect_hook';

	/**
	 * クレジット 決済完了通知 コールバックのパラメータ.
	 * ex home_url( '/?wc-api=' . PAYMENTFOR_CARD_CALLBACK_WC_API )
	 */
	const PAYMENTFOR_CARD_CALLBACK_WC_API = 'wc_paymentfor_card_res_hook';

	/**
	 * コンビニ 決済要求.
	 */
	const PAYMENTFOR_CVS_URL = 'https://www.paydesign.jp/settle/settle2/ubp3.dll';

	/**
	 * コンビニ 決済完了（入金）通知 コールバックのパラメータ.
	 * ex home_url( '/?wc-api=' . PAYMENTFOR_CVS_CALLBACK_WC_API )
	 */
	const PAYMENTFOR_CVS_CALLBACK_WC_API = 'wc_paymentfor_cvs_res_hook';

	/**
	 * コンビニ 決済取消通知 コールバックのパラメータ.
	 * ex home_url( '/?wc-api=' . PAYMENTFOR_CVS_CAN_CALLBACK_WC_API )
	 */
	const PAYMENTFOR_CVS_CAN_CALLBACK_WC_API = 'wc_paymentfor_cvs_can_res_hook';

	/**
	 * PayPay 決済要求.
	 */
	const PAYMENTFOR_PAYPAY_URL = 'https://www.paydesign.jp/settle/settle3/bp3.dll';

	/**
	 * PayPay 申込キャンセル要求.
	 */
	const PAYMENTFOR_PAYPAY_CANCELLATION_URL = 'https://www.paydesign.jp/settle/Fixation/can_paypay_payment.do';

	/**
	 * PayPay 決済完了通知 コールバックのパラメータ.
	 * ex home_url( '/?wc-api=' . PAYMENTFOR_PAYPAY_CALLBACK_WC_API )
	 */
	const PAYMENTFOR_PAYPAY_CALLBACK_WC_API = 'wc_paymentfor_paypay_res_hook';

	/**
	 * PayPay 画面リターンURL.
	 * ex home_url( '/?wc-api=' . PAYMENTFOR_PAYPAY_RETURN_WC_API )
	 */
	const PAYMENTFOR_PAYPAY_RETURN_WC_API = 'wc_paymentfor_paypay_return_hook';

	/**
	 * Connection URL.
	 *
	 * @var string
	 */
	private $connection_url;

	/**
	 * Connection timeout.
	 *
	 * @var int
	 */
	private $connection_timeout;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->connection_url     = '';
		$this->connection_timeout = 30;
	}

	/**
	 * Set connection URL.
	 *
	 * @param string $connection_url Connection URL.
	 *
	 * @return void
	 */
	public function set_connection_url( $connection_url ) {
		$this->connection_url = $connection_url;
	}

	/**
	 * Get connection URL.
	 *
	 * @return string
	 */
	public function get_connection_url() {
		return $this->connection_url;
	}

	/**
	 * Set connection timeout.
	 *
	 * @param int $connection_timeout Connection timeout.
	 *
	 * @return void
	 */
	public function set_connection_timeout( $connection_timeout = 0 ) {
		$this->connection_timeout = $connection_timeout;
	}

	/**
	 * Get connection timeout.
	 *
	 * @return int
	 */
	public function get_connection_timeout() {
		return $this->connection_timeout;
	}

	/**
	 * Connection.
	 *
	 * @param mixed  $params Params.
	 * @param string $send_url Request URL.
	 * @return array
	 */
	public function connection( $params, $send_url ) {

		$this->set_connection_url( $send_url );
		$response = $this->send_request( $params );

		return $response;
	}

	/**
	 * Request connection.
	 *
	 * @param array $param_list Request parameters.
	 * @return array Response parameters.
	 */
	public function send_request( &$param_list = array() ) {

		$response = array();
		if ( empty( $param_list ) === false ) {
			$url      = $this->connection_url;
			$body     = $this->wp_post( $url, $param_list );
			$response = preg_split( '/\r\n|\r|\n/', $body );
		}

		return $response;
	}

	/**
	 * 通信用のベース関数.
	 *
	 * @param string $url  Connection URL.
	 * @param mixed  $body Post data.
	 * @throws Paymentfor_WC_Exception If payment is invalid.
	 * @return string
	 */
	private function wp_post( $url, $body ) {

		$args     = array(
			'body'    => $body,
			'timeout' => $this->connection_timeout,
		);
		$response = wp_remote_post( $url, $args );
		$headers  = wp_remote_retrieve_headers( $response );
		$body     = wp_remote_retrieve_body( $response );

		// Check Content-Type header.
		if ( isset( $headers['content-type'] ) && stripos( $headers['content-type'], 'charset=Shift_JIS' ) !== false ) {
			// Convert Shift_JIS → UTF-8.
			if ( function_exists( 'mb_convert_encoding' ) ) {
				$body = mb_convert_encoding( $body, 'UTF-8', 'SJIS' );
			} elseif ( function_exists( 'iconv' ) ) {
				$body = iconv( 'SJIS', 'UTF-8//IGNORE', $body );
			}
			return $body;
		} else {
			throw new Paymentfor_WC_Exception(
				'Invalid response from the server.',
				esc_html__( 'Invalid response from the server.', 'paymentfor-gateway-for-woocommerce' ),
				'invalid_response'
			);
		}
	}
}
