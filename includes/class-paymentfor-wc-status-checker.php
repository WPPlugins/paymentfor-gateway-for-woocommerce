<?php
/**
 * Paymentfor_WC_Status_Checker class.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

/**
 * Paymentfor_WC_Status_Checker class.
 *
 * @since 1.0.0
 */
class Paymentfor_WC_Status_Checker {

	/**
	 * 決済が既に取消済みかチェック.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $sid      SID.
	 * @return array ['is_cancelled' => bool, 'cancel_type' => string, 'latest_status' => string]
	 */
	public static function check_payment_status( $order_id, $sid ) {

		$logs = Paymentfor_WC_Payment_Logger::get_log( $order_id, $sid );
		if ( ! is_array( $logs ) || empty( $logs ) ) {
			return array(
				'is_cancelled'  => false,
				'cancel_type'   => '',
				'latest_status' => 'unknown',
			);
		}

		$is_cancelled  = false;
		$cancel_type   = '';
		$latest_status = '';

		// ログを時系列順（新しい順）でチェック.
		foreach ( $logs as $log ) {
			if ( empty( $latest_status ) ) {
				$latest_status = $log->status;
			}
			// 取消系のステータスをチェック.
			if ( in_array( $log->status, array( 'cancel', 'refund' ), true ) ) {
				// レスポンスから成功したかどうかを確認.
				$response = is_array( $log->response ) ? $log->response : json_decode( $log->response, true );
				if ( self::is_successful_response( $response ) ) {
					$is_cancelled = true;
					$cancel_type  = $log->status;
					break; // 最新の成功した取消を採用.
				}
			}
		}

		return array(
			'is_cancelled'  => $is_cancelled,
			'cancel_type'   => $cancel_type,
			'latest_status' => $latest_status,
		);
	}

	/**
	 * 決済が与信状態かチェック.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $sid      SID.
	 * @return bool
	 */
	public static function is_authorized( $order_id, $sid ) {

		$logs = Paymentfor_WC_Payment_Logger::get_log( $order_id, $sid );
		if ( ! is_array( $logs ) || empty( $logs ) ) {
			return false;
		}

		$is_authorized = false;
		$is_captured   = false;
		$is_cancelled  = false;

		foreach ( $logs as $log ) {
			$response = is_array( $log->response ) ? $log->response : json_decode( $log->response, true );
			if ( ! self::is_successful_response( $response ) ) {
				continue;
			}

			switch ( $log->status ) {
				case 'authorize':
					$is_authorized = true;
					break;
				case 'capture':
					$is_captured = true;
					break;
				case 'cancel':
				case 'refund':
					$is_cancelled = true;
					break;
			}
		}

		// 与信済みで、かつ確定も取消もされていない.
		return $is_authorized && ! $is_captured && ! $is_cancelled;
	}

	/**
	 * 決済が確定済みかチェック.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $sid      SID.
	 * @return bool
	 */
	public static function is_captured( $order_id, $sid ) {

		$logs = Paymentfor_WC_Payment_Logger::get_log( $order_id, $sid );
		if ( ! is_array( $logs ) || empty( $logs ) ) {
			return false;
		}

		$is_captured  = false;
		$is_cancelled = false;

		foreach ( $logs as $log ) {
			$response = is_array( $log->response ) ? $log->response : json_decode( $log->response, true );
			if ( ! self::is_successful_response( $response ) ) {
				continue;
			}

			switch ( $log->status ) {
				case 'capture':
					$is_captured = true;
					break;
				case 'cancel':
				case 'refund':
					$is_cancelled = true;
					break;
			}
		}

		// 確定済みで、かつ取消されていない.
		return $is_captured && ! $is_cancelled;
	}

	/**
	 * 現在の決済状態を詳細に取得.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $sid      SID.
	 * @return array 詳細な状態情報.
	 */
	public static function get_detailed_status( $order_id, $sid ) {

		$logs = Paymentfor_WC_Payment_Logger::get_log( $order_id, $sid );
		if ( ! is_array( $logs ) || empty( $logs ) ) {
			return array(
				'status'      => 'unknown',
				'can_capture' => false,
				'can_cancel'  => false,
				'can_refund'  => false,
				'history'     => array(),
			);
		}

		$has_authorize = false;
		$has_capture   = false;
		$has_cancel    = false;
		$has_refund    = false;
		$latest_status = '';
		$history       = array();

		foreach ( $logs as $log ) {
			$response   = is_array( $log->response ) ? $log->response : json_decode( $log->response, true );
			$is_success = self::is_successful_response( $response );
			$history[]  = array(
				'status'    => $log->status,
				'timestamp' => $log->timestamp,
				'success'   => $is_success,
				'response'  => $response,
			);

			if ( ! $is_success ) {
				continue; // 失敗したログは状態に影響しない.
			}

			$latest_status = $log->status;

			switch ( $log->status ) {
				case 'authorize':
					$has_authorize = true;
					break;
				case 'capture':
					$has_capture = true;
					break;
				case 'cancel':
					$has_cancel = true;
					break;
				case 'refund':
					$has_refund = true;
					break;
			}
		}

		// 現在の状態を判定.
		$current_status = 'unknown';
		$can_capture    = false;
		$can_cancel     = false;
		$can_refund     = false;

		if ( $has_cancel || $has_refund ) {
			$current_status = $has_refund ? 'refunded' : 'cancelled';
			// 取消済み・返品済みの場合は何もできない.
		} elseif ( $has_capture ) {
			$current_status = 'captured';
			$can_refund     = true; // 確定済みは返品可能.
		} elseif ( $has_authorize ) {
			$current_status = 'authorized';
			$can_capture    = true; // 与信のみは確定可能.
			$can_cancel     = true; // 与信のみは取消可能.
		} else {
			$current_status = 'pending';
			// 決済前は何もできない.
		}

		return array(
			'status'        => $current_status,
			'latest_action' => $latest_status,
			'can_capture'   => $can_capture,
			'can_cancel'    => $can_cancel,
			'can_refund'    => $can_refund,
			'has_authorize' => $has_authorize,
			'has_capture'   => $has_capture,
			'has_cancel'    => $has_cancel,
			'has_refund'    => $has_refund,
			'history'       => $history,
		);
	}

	/**
	 * レスポンスが成功かどうかチェック.
	 *
	 * @param mixed $response Response data.
	 * @return bool
	 */
	private static function is_successful_response( $response ) {

		if ( is_array( $response ) ) {
			if ( ! empty( $response[0] ) ) {
				return 'OK' === $response[0] || 0 === strpos( $response[0], 'C-CHECK:OK' );
			}
		} elseif ( is_string( $response ) ) {
			return 'OK' === $response || 0 === strpos( $response, 'C-CHECK:OK' );
		}
		return false;
	}

	/**
	 * 決済状態の説明文を取得.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $sid      SID.
	 * @return string
	 */
	public static function get_status_description( $order_id, $sid ) {

		$status_info = self::check_payment_status( $order_id, $sid );
		if ( $status_info['is_cancelled'] ) {
			switch ( $status_info['cancel_type'] ) {
				case 'cancel':
					return __( 'Payment has been cancelled (authorization cancelled)', 'paymentfor-gateway-for-woocommerce' );
				case 'refund':
					return __( 'Payment has been refunded (sales cancelled)', 'paymentfor-gateway-for-woocommerce' );
				default:
					return __( 'Payment has been cancelled', 'paymentfor-gateway-for-woocommerce' );
			}
		}

		if ( self::is_captured( $order_id, $sid ) ) {
			return __( 'Payment has been captured', 'paymentfor-gateway-for-woocommerce' );
		}

		if ( self::is_authorized( $order_id, $sid ) ) {
			return __( 'Payment is authorized', 'paymentfor-gateway-for-woocommerce' );
		}

		return __( 'Payment status unknown', 'paymentfor-gateway-for-woocommerce' );
	}

	/**
	 * Parse result from API response.
	 *
	 * @param array $response Response data.
	 * @return string
	 */
	public static function get_result( $response ) {

		$result = '';
		if ( ! is_array( $response ) ) {
			$response = json_decode( $response );
		}
		if ( isset( $response[0] ) ) {
			if ( 0 === strpos( $response[0], 'C-CHECK:' ) ) {
				if ( preg_match( '/C-CHECK:([A-Z]+)/', $response[0], $matches ) ) {
					$result = $matches[1];
				} else {
					$result = 'UNKNOWN';
				}
			} else {
				$result = $response[0];
			}
		}

		return $result;
	}

	/**
	 * Parse status from API response.
	 *
	 * @param array $response Response data.
	 * @return string
	 */
	public static function get_status_value( $response ) {

		$status_value = '';
		if ( isset( $response[1] ) && preg_match( '/STATUS=(\d+)/', $response[1], $status_matches ) ) {
			$status_value = $status_matches[1];
		}

		return $status_value;
	}
}
