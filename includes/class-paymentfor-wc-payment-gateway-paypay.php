<?php
/**
 * WC_Gateway_Paymentfor_WC_PayPay class.
 *
 * Payment gateway class that extends WC_Payment_Gateway.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WC_Gateway_Paymentfor_WC_PayPay class.
 *
 * @since 1.0.0
 */
class WC_Gateway_Paymentfor_WC_PayPay extends WC_Payment_Gateway {

	/**
	 * 加盟店IPコード.
	 *
	 * @var string
	 */
	public $ip_code;

	/**
	 * 加盟店IPパスワード.
	 *
	 * @var string
	 */
	public $ip_pass;

	/**
	 * 注文番号接頭辞.
	 *
	 * @var string
	 */
	public $paypay_prefix;

	/**
	 * Constructor for the gateway.
	 */
	public function __construct() {

		$this->id                 = PAYMENTFOR_WC_METHOD_PAYPAY;
		$this->has_fields         = true;
		$this->method_title       = __( 'PayPay Payment by Paymentfor', 'paymentfor-gateway-for-woocommerce' );
		$this->method_description = __( 'Enables payments using the PayPay payment app. Customers can pay for products quickly and easily.', 'paymentfor-gateway-for-woocommerce' );
		$this->supports           = array(
			'products',
		);

		// Load the form fields.
		$this->init_form_fields();

		// Load the settings.
		$this->init_settings();

		// Define user set variables.
		$this->enabled       = $this->get_option( 'enabled' );
		$this->title         = $this->get_option( 'title' );
		$this->description   = $this->get_option( 'description' );
		$this->ip_code       = $this->get_option( 'ip_code' );
		$this->ip_pass       = $this->get_option( 'ip_pass' );
		$this->paypay_prefix = $this->get_option( 'paypay_prefix', 'pf' );

		// Hooks.
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_filter( 'woocommerce_generate_paymentfor_paypay_notice_url_html', array( $this, 'generate_html_paymentfor_notice_url' ), 10, 4 );
		add_action( 'woocommerce_api_' . Paymentfor_WC_Connection::PAYMENTFOR_PAYPAY_RETURN_WC_API, array( $this, 'response_handler' ) );
		add_action( 'woocommerce_api_' . Paymentfor_WC_Connection::PAYMENTFOR_PAYPAY_CALLBACK_WC_API, array( $this, 'response_hook_handler' ) );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'order_status_refunded' ), 10, 3 );
	}

	/**
	 * Check if this gateway is enabled and available in the user's country.
	 *
	 * @return bool
	 */
	public function is_valid_for_use() {
		return in_array( get_woocommerce_currency(), apply_filters( 'paymentfor_wc_supported_currencies', array( 'JPY' ) ) );
	}

	/**
	 * Admin save options.
	 */
	public function admin_options() {

		if ( $this->is_valid_for_use() ) {
			parent::admin_options();
		} else {
			?>
			<div class="inline error"><p>
				<strong><?php esc_html_e( 'Gateway disabled', 'paymentfor-gateway-for-woocommerce' ); ?></strong>: <?php esc_html_e( 'Paymentfor does not support your store currency.', 'paymentfor-gateway-for-woocommerce' ); ?>
			</p></div>
			<?php
		}
	}

	/**
	 * Process admin options.
	 *
	 * @return bool
	 */
	public function process_admin_options() {

		$saved = parent::process_admin_options();
		if ( 'yes' !== $this->get_option( 'enabled' ) ) {
			return $saved;
		}

		$ip_code       = $this->get_option( 'ip_code' );
		$ip_pass       = $this->get_option( 'ip_pass' );
		$paypay_prefix = $this->get_option( 'paypay_prefix' );

		if ( empty( $ip_code ) ) {
			WC_Admin_Settings::add_error( __( 'IP Code is required.', 'paymentfor-gateway-for-woocommerce' ) );
			$saved = false;
		}

		if ( empty( $ip_pass ) ) {
			WC_Admin_Settings::add_error( __( 'IP Password is required.', 'paymentfor-gateway-for-woocommerce' ) );
			$saved = false;
		}

		if ( ! empty( $paypay_prefix ) ) {
			if ( ! preg_match( '/^[a-zA-Z0-9]{1,3}$/', $paypay_prefix ) ) {
				WC_Admin_Settings::add_error( __( 'Please enter up to 3 alphanumeric characters.', 'paymentfor-gateway-for-woocommerce' ) );
				$saved = false;
			}
		}

		return $saved;
	}

	/**
	 * Checks if required items are set.
	 *
	 * @return bool
	 */
	public function is_valid_setting() {

		if ( empty( $this->ip_code ) || 'no' === $this->enabled ) {
			return false;
		}

		return true;
	}

	/**
	 * Check if the gateway is available for use.
	 *
	 * @return bool
	 */
	public function is_available() {

		if ( ! $this->is_valid_setting() ) {
			return false;
		}

		return parent::is_available();
	}

	/**
	 * Initialise gateway settings form fields.
	 */
	public function init_form_fields() {

		$this->form_fields = apply_filters(
			'paymentfor_wc_gateway_paypay_settings',
			array(
				'enabled'       => array(
					'title'   => __( 'Enable/Disable', 'paymentfor-gateway-for-woocommerce' ),
					'type'    => 'checkbox',
					'label'   => __( 'Enable PayPay Payment by Paymentfor', 'paymentfor-gateway-for-woocommerce' ),
					'default' => 'no',
				),
				'title'         => array(
					'title'       => __( 'Title', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'This controls the title which the user sees during checkout.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => __( 'PayPay Payment', 'paymentfor-gateway-for-woocommerce' ),
					'desc_tip'    => true,
				),
				'description'   => array(
					'title'       => __( 'Description', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'text',
					'desc_tip'    => true,
					'description' => __( 'This controls the description which the user sees during checkout.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => __( 'Pay with PayPay.', 'paymentfor-gateway-for-woocommerce' ),
				),
				'ip_code'       => array(
					'title'             => __( 'IP Code', 'paymentfor-gateway-for-woocommerce' ),
					'type'              => 'text',
					'description'       => __( 'IP code issued by Paymentfor (alphanumeric)', 'paymentfor-gateway-for-woocommerce' ),
					'desc_tip'          => true,
					'custom_attributes' => array(
						'required' => 'required',
					),
				),
				'ip_pass'       => array(
					'title'             => __( 'IP Password', 'paymentfor-gateway-for-woocommerce' ),
					'type'              => 'text',
					'description'       => __( 'IP password issued by Paymentfor (alphanumeric)', 'paymentfor-gateway-for-woocommerce' ),
					'desc_tip'          => true,
					'custom_attributes' => array(
						'required' => 'required',
					),
				),
				'paypay_prefix' => array(
					'title'       => __( 'Order Number Prefix', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'Add a custom prefix to order numbers. Up to 3 alphanumeric characters.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => 'pf',
				),
				'notice_url'    => array(
					'type'        => 'paymentfor_paypay_notice_url',
					'title'       => __( 'Notification Destinations', 'paymentfor-gateway-for-woocommerce' ),
					'desc_tip'    => true,
					'description' => __( 'Notification URLs to be registered with Paymentfor.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => '',
				),
			)
		);
	}

	/**
	 * Generates the HTML for the payment notification URL field.
	 *
	 * @param string $html The default HTML output.
	 * @param string $key  The field key.
	 * @param array  $data The field data/configuration.
	 * @param object $api  The API object instance.
	 * @return string|false The generated HTML or false on failure.
	 */
	public function generate_html_paymentfor_notice_url( $html, $key, $data, $api ) {

		$field_key = $this->get_field_key( $key );
		$defaults  = array(
			'title'             => '',
			'disabled'          => false,
			'class'             => '',
			'css'               => '',
			'placeholder'       => '',
			'desc_tip'          => false,
			'description'       => '',
			'items'             => array(),
			'custom_attributes' => array(),
		);

		$data = wp_parse_args( $data, $defaults );
		$url  = home_url( '/' ) . '?wc-api=' . Paymentfor_WC_Connection::PAYMENTFOR_PAYPAY_CALLBACK_WC_API;

		ob_start();
		?>
		<tr>
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo wp_kses_post( $data['title'] ); ?><?php echo $this->get_tooltip_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
			</th>
			<td class="forminp">
				<p><?php esc_html_e( 'Payment Completion Notification URL:', 'paymentfor-gateway-for-woocommerce' ); ?><br><?php echo esc_url( $url ); ?></p>
				<p><?php esc_html_e( 'Port: 443', 'paymentfor-gateway-for-woocommerce' ); ?></p>
				<p><?php esc_html_e( 'Method: POST', 'paymentfor-gateway-for-woocommerce' ); ?></p>
			</td>
		</tr>
		<?php

		return ob_get_clean();
	}

	/**
	 * Output payment fields for classic checkout.
	 */
	public function payment_fields() {
		$description = $this->get_description() ? $this->get_description() : '';
		if ( $description ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<p>' . wpautop( wp_kses_post( $description ) ) . '</p>';
		}
		$this->elements_form();
	}

	/**
	 * Render payment form for PayPay.
	 */
	public function elements_form() {

		$default_fields = array();
		$fields         = array();

		$fields = wp_parse_args( $fields, apply_filters( 'paymentfor_wc_paypay_form_fields', $default_fields, $this->id ) );
		?>
		<fieldset id="<?php echo esc_attr( $this->id ); ?>-paypay-form" class="wc-payment-form" style="background:transparent;">
			<?php do_action( 'paymentfor_wc_paypay_form_start', $this->id ); ?>
			<?php
			foreach ( $fields as $field ) {
				echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
			<div class="paymentfor-wc-paypay-errors" role="alert"></div>
			<?php do_action( 'paymentfor_wc_paypay_form_end', $this->id ); ?>
			<div class="clear"></div>
		</fieldset>
		<?php
	}

	/**
	 * Validate the payment fields.
	 *
	 * @since 1.0.7
	 * @return bool
	 */
	public function validate_fields() {

		return paymentfor_wc_validate_billing_email();
	}

	/**
	 * Process the payment and return the result.
	 *
	 * @param int  $order_id Order ID.
	 * @param bool $retry    Whether to retry on failure.
	 * @throws Paymentfor_WC_Exception If payment is invalid.
	 * @return array
	 */
	public function process_payment( $order_id, $retry = true ) {

		$order = wc_get_order( $order_id );

		try {
			$country    = $order->get_billing_country();
			$address    = '';
			$items      = $order->get_items();
			$first_item = reset( $items );
			$item_name1 = ( ! empty( $first_item ) ) ? urlencode( paymentfor_wc_mb_string_format_sjis( $first_item->get_name(), 50 ) ) : '';

			$return_url_success = str_replace( 'http://', 'https://', home_url( '/?wc-api=' . Paymentfor_WC_Connection::PAYMENTFOR_PAYPAY_RETURN_WC_API . '&res=success' ) );
			$return_url_failure = str_replace( 'http://', 'https://', home_url( '/?wc-api=' . Paymentfor_WC_Connection::PAYMENTFOR_PAYPAY_RETURN_WC_API . '&res=failure' ) );

			$sid = paymentfor_wc_generate_sid( $this->paypay_prefix, $order_id );

			$params          = array();
			$params['IP']    = $this->ip_code; // IPコード 10固定 半角英数字.
			$params['SID']   = $sid; // 取引コード 16以内 半角英数字.
			$params['N1']    = $item_name1; // 商品名1 50以内 漢字可(SJIS).
			$params['K1']    = $order->get_total(); // 金額1 6以内 半角数字.
			$params['STORE'] = '42'; // 決済方法 2以内 半角数字 PayPayは42.
			$params['OKURL'] = $return_url_success; // 完了URL.
			// The URL is encoded to keep "res" in it. The maximum length is 100.
			$params['RT']    = ( strlen( $return_url_failure ) > 100 ) ? $return_url_failure : rawurlencode( $return_url_failure ); // 戻りURL.
			$params['NAME1'] = urlencode( paymentfor_wc_mb_string_format_sjis( $order->get_billing_last_name(), 20 ) ); // 購入者漢字氏名(姓） 20以内 漢字可(SJIS).
			$params['NAME2'] = urlencode( paymentfor_wc_mb_string_format_sjis( $order->get_billing_first_name(), 20 ) ); // 購入者漢字氏名(名) 20以内 漢字可(SJIS).
			$params['FUKA']  = $order_id;
			if ( 'JP' === $country ) {
				$billing_yomigana_last_name  = $order->get_meta( '_billing_yomigana_last_name', true );
				$billing_yomigana_first_name = $order->get_meta( '_billing_yomigana_first_name', true );
				if ( $billing_yomigana_last_name && $billing_yomigana_first_name ) {
					$params['KANA1'] = urlencode( paymentfor_wc_mb_string_format_sjis( $billing_yomigana_last_name, 20 ) ); // 購入者カナ氏名(姓) 20以内 漢字可(SJIS).
					$params['KANA2'] = urlencode( paymentfor_wc_mb_string_format_sjis( $billing_yomigana_first_name, 20 ) ); // 購入者カナ氏名(名) 20以内 漢字可(SJIS).
				}
				$state   = $order->get_billing_state();
				$address = WC()->countries->get_states( $country )[ $state ] . $order->get_billing_city() . $order->get_billing_address_1() . $order->get_billing_address_2();
				$address = paymentfor_wc_mb_string_format_sjis( $address );
			}
			$params['YUBIN1'] = substr( str_replace( '-', '', $order->get_billing_postcode() ), 0, 7 ); // 購入者郵便番号１ 7以下 半角数字 YUBIN2は利用しない.
			$params['TEL']    = substr( str_replace( '-', '', $order->get_billing_phone() ), 0, 11 ); // 購入者電話番号 11以下 半角数字.
			if ( $address ) {
				$params['ADR1'] = urlencode( substr( $address, 0, 50 ) ); // 購入者住所1 50以内 漢字可(SJIS).
				if ( strlen( $address ) > 50 ) {
					$params['ADR2'] = urlencode( substr( $address, 50, 50 ) ); // 購入者住所2 50以内 漢字可(SJIS).
				}
			}
			$params['MAIL'] = $order->get_billing_email(); // 購入者ﾒｰﾙｱﾄﾞﾚｽ 100以内または50以内 文字列長はSTORE=2/73は100byteまで、STORE=3/5/6は50byte.

			$redirect_url = add_query_arg(
				$params,
				Paymentfor_WC_Connection::PAYMENTFOR_PAYPAY_URL
			);
			$log_data     = array(
				'seq'          => '',
				'response'     => array(),
				'status'       => 'processing',
				'payment_type' => 'paypay',
				'log_type'     => '',
				'cvs_store'    => '',
			);
			Paymentfor_WC_Payment_Logger::add_log(
				$order_id,
				$params['SID'],
				$log_data
			);
			$order->update_meta_data( PAYMENTFOR_WC_METAKEY_SID, $params['SID'] );
			$order->save();
			paymentfor_wc_set_payment_session( $order_id );

			return array(
				'result'   => 'success',
				'redirect' => $redirect_url,
			);

		} catch ( Paymentfor_WC_Exception $e ) {
			wc_add_notice( $e->getLocalizedMessage(), 'error' );
			Paymentfor_WC_Logger::add_log( 'PayPay Payment Error - Order ID: ' . $order_id . ', Error: ' . $e->getMessage() );

			do_action( 'paymentfor_wc_process_payment_error', $e, $order );

			$order->update_status( 'failed' );

			// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- WooCommerce payment processing handles verification internally.
			$is_block_raw = isset( $_POST['is_block'] ) ? $_POST['is_block'] : false;
			$is_block     = rest_sanitize_boolean( wp_unslash( $is_block_raw ) );
			// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			if ( $is_block ) {
				return array(
					'result'   => 'failure',
					'messages' => $e->getLocalizedMessage(),
				);
			}

			return array(
				'result'   => 'fail',
				'redirect' => '',
			);
		}
	}

	/**
	 * Response handler.
	 */
	public function response_handler() {
		global $wpdb;

		$sid = filter_input( INPUT_GET, 'SID', FILTER_SANITIZE_SPECIAL_CHARS );
		if ( empty( $sid ) ) {
			wp_safe_redirect( home_url() );
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query is required for custom table
		$log = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}paymentfor_wc_log WHERE sid = %s",
				$sid
			)
		);
		if ( empty( $log ) ) {
			wp_safe_redirect( home_url() );
			return;
		}

		$order_id = $log->order_id;

		$order = wc_get_order( $order_id );
		if ( empty( $order_id ) || empty( $order ) ) {
			wp_safe_redirect( home_url() );
			return;
		}

		if ( $this->id !== $order->get_payment_method() ) {
			wp_safe_redirect( home_url() );
			return;
		}

		// The order status is updated only by the payment completion notification.

		if ( 'failure' === filter_input( INPUT_GET, 'res', FILTER_SANITIZE_SPECIAL_CHARS ) && $order->needs_payment() && paymentfor_wc_is_order_customer( $order ) ) {
			// The cart is kept so that the customer can retry the payment.
			wc_add_notice( __( 'Payment processing failed. Please retry.', 'paymentfor-gateway-for-woocommerce' ), 'error' );
			wp_safe_redirect( paymentfor_wc_get_payment_page_url( $order ) );
			return;
		}

		if ( paymentfor_wc_is_order_customer( $order ) ) {
			// Remove cart.
			WC()->cart->empty_cart();

			$return_url = $order->get_checkout_order_received_url();
		} else {
			// The order key is not passed to anyone other than the customer.
			$return_url = wc_get_endpoint_url( 'order-received', $order->get_id(), wc_get_checkout_url() );
		}

		// Return thank you page redirect.
		wp_safe_redirect( $return_url );
	}

	/**
	 * Response handler.
	 *
	 * @throws Exception If processing cannot continue, acknowledgment is still sent.
	 */
	public function response_hook_handler() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- External payment gateway callback, nonce not applicable.
		if ( ! isset( $_GET['wc-api'] ) || ( Paymentfor_WC_Connection::PAYMENTFOR_PAYPAY_CALLBACK_WC_API !== $_GET['wc-api'] ) ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		try {
			global $wpdb;

			if ( ! paymentfor_wc_is_notification_ip() ) {
				throw new Exception( 'invalid_source' );
			}

			$seq     = paymentfor_wc_get_notification_param( 'SEQ', FILTER_SANITIZE_NUMBER_INT );
			$date    = paymentfor_wc_get_notification_param( 'DATE' );
			$time    = paymentfor_wc_get_notification_param( 'TIME' );
			$ip      = paymentfor_wc_get_notification_param( 'IP' );
			$sid     = paymentfor_wc_get_notification_param( 'SID' );
			$kingaku = paymentfor_wc_get_notification_param( 'KINGAKU' );
			$cvs     = paymentfor_wc_get_notification_param( 'CVS' );
			$fuka    = paymentfor_wc_get_notification_param( 'FUKA' );

			if ( 'paypay' !== $cvs ) {
				throw new Exception();
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query is required for custom table
			$seq_log = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}paymentfor_wc_log WHERE sid = %s AND seq = %s",
					$sid,
					$seq
				)
			);
			if ( $seq_log ) {
				throw new Exception();
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query is required for custom table
			$log = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}paymentfor_wc_log WHERE sid = %s",
					$sid
				)
			);
			if ( ! $log ) {
				throw new Exception();
			}
			$order = wc_get_order( $log->order_id );
			if ( ! $order ) {
				throw new Exception();
			}
			if ( $this->id !== $order->get_payment_method() ) {
				throw new Exception( 'invalid_method' );
			}
			// The IP code is returned only when the notification is set up to include it.
			if ( $ip && 0 !== strcasecmp( $ip, $this->ip_code ) ) {
				throw new Exception( 'ip_code_mismatch' );
			}
			if ( ! $order->has_status( array( 'pending', 'on-hold', 'failed' ) ) ) {
				throw new Exception( 'invalid_status' );
			}
			if ( ! ctype_digit( (string) $kingaku ) || (int) round( (float) $order->get_total() ) !== (int) $kingaku ) {
				throw new Exception( 'amount_mismatch' );
			}

			$response = array(
				'OK',
				$seq,
				$date,
				$time,
				$ip,
				$sid,
				$kingaku,
				$cvs,
				'', // SCODE is not stored.
				$fuka,
			);

			$log_data = array(
				'seq'          => $seq,
				'response'     => $response,
				'status'       => 'completed',
				'payment_type' => 'paypay',
				'log_type'     => '',
				'cvs_store'    => '',
			);
			if ( ! Paymentfor_WC_Payment_Logger::add_log_once( $log->order_id, $sid, $log_data, $seq ) ) {
				// Already processed by the same notification.
				throw new Exception();
			}

			$order->update_status( 'processing' );

			$message = __( 'Credit is completed.', 'paymentfor-gateway-for-woocommerce' );
			$order->add_order_note( $message );
			$order->save();

			// Response code.
			$this->send_response_code();

		} catch ( Exception $e ) {

			if ( '' !== $e->getMessage() ) {
				$order_id = ( isset( $order ) && $order ) ? $order->get_id() : 0;
				Paymentfor_WC_Logger::add_log( 'PayPay notification rejected - Order ID: ' . absint( $order_id ) . ', Reason: ' . $e->getMessage(), 'warning' );
			}

			// Response code.
			$this->send_response_code();
		}
	}

	/**
	 * Send response code.
	 */
	private function send_response_code() {

		header( 'Content-Type: text/plain; charset=Shift_JIS' );
		echo "0\r\n";
		die();
	}

	/**
	 * Handle order status change to refunded.
	 * Processes PayPay payment cancellation when order status changes to refunded.
	 *
	 * @param int      $order_id          Order ID.
	 * @param WC_Order $order             The order object.
	 * @param array    $status_transition Status transition data.
	 *     @type string  $from   Order status transitioning from.
	 *     @type string  $to     Order status transitioning to.
	 *     @type string  $note   Order note.
	 *     @type boolean $manual True if the order status was manually changed.
	 * @return void
	 * @throws Exception When payment cancellation fails.
	 */
	public function order_status_refunded( $order_id, $order, $status_transition = array() ) {

		if ( $order->get_payment_method() !== $this->id ) {
			return;
		}

		$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
		if ( ! $sid ) {
			throw new Exception( esc_html__( 'SID not found.', 'paymentfor-gateway-for-woocommerce' ) );
		}

		$logs = Paymentfor_WC_Payment_Logger::get_log( $order->get_id(), $sid, 'ASC' );
		if ( ! is_array( $logs ) || empty( $logs ) ) {
			return;
		}
		foreach ( $logs as $log ) {
			if ( 'cancel' === $log->status ) {
				throw new Exception( esc_html__( 'This payment has been cancelled.', 'paymentfor-gateway-for-woocommerce' ) );
			}
		}

		$refund_amount = (int) round( $order->get_total() );

		$params         = array();
		$params['IP']   = $this->ip_code; // IPコード 10固定 半角英数字.
		$params['PASS'] = $this->ip_pass; // IPパスワード.
		$params['SID']  = $sid; // 取引コード 16以内 半角英数字.
		if ( $refund_amount > 0 ) {
			$params['REFUND'] = $refund_amount; // 返品金額.
		}

		$p4conn   = new Paymentfor_WC_Connection();
		$response = $p4conn->connection( $params, Paymentfor_WC_Connection::PAYMENTFOR_PAYPAY_CANCELLATION_URL );

		if ( ! is_array( $response ) || empty( $response[0] ) ) {
			throw new Exception( esc_html__( 'Payment cancellation failed.', 'paymentfor-gateway-for-woocommerce' ) );
		}
		$first_response = $response[0];
		$first_response = explode( ' ', $first_response );
		if ( ! isset( $first_response[0] ) ) {
			throw new Exception( esc_html__( 'Payment cancellation failed.', 'paymentfor-gateway-for-woocommerce' ) );
		}
		switch ( $first_response[0] ) {
			case 'C-CHECK:OK':
				$log_data = array(
					'seq'          => '',
					'response'     => $response,
					'status'       => 'cancel',
					'payment_type' => 'paypay',
					'log_type'     => '',
					'cvs_store'    => '',
				);
				Paymentfor_WC_Payment_Logger::add_log(
					$order->get_id(),
					$sid,
					$log_data
				);
				break;
			case 'C-CHECK:NG':
				throw new Exception( esc_html__( 'Payment cancellation failed.', 'paymentfor-gateway-for-woocommerce' ) );
			case 'C-CHECK:ERROR':
				throw new Exception( esc_html__( 'Payment cancellation failed.', 'paymentfor-gateway-for-woocommerce' ) );
		}
	}
}
