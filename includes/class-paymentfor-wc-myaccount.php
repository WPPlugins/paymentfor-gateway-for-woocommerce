<?php
/**
 * Paymentfor_WC_MyAccount class.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Paymentfor_WC_MyAccount class.
 *
 * @since 1.0.0
 */
class Paymentfor_WC_MyAccount {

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
	 * 決済接続方法.
	 * [token|link] トークン方式|リンク方式.
	 *
	 * @var string
	 */
	private $connection_type;

	/**
	 * Use EMV 3-D Secure authentication.
	 *
	 * @var bool
	 */
	private $emv3ds;

	/**
	 * ユーザーID決済.
	 *
	 * @var bool
	 */
	private $card_user_id;

	/**
	 * 注文番号及びユーザーID接頭辞.
	 *
	 * @var string
	 */
	public $card_prefix;

	/**
	 * Constructor.
	 */
	public function __construct() {

		$settings              = get_option( PAYMENTFOR_WC_SETTINGS_CARD, array() );
		$this->ip_code         = isset( $settings['ip_code'] ) ? $settings['ip_code'] : '';
		$this->ip_pass         = isset( $settings['ip_pass'] ) ? $settings['ip_pass'] : '';
		$this->connection_type = isset( $settings['connection_type'] ) ? $settings['connection_type'] : 'link';
		$this->emv3ds          = ( isset( $settings['emv3ds'] ) && 'yes' === $settings['emv3ds'] ) ? true : false;
		$this->card_user_id    = ( isset( $settings['card_user_id'] ) && 'yes' === $settings['card_user_id'] ) ? true : false;
		$this->card_prefix     = isset( $settings['card_prefix'] ) ? $settings['card_prefix'] : 'pf';

		add_action( 'wp_loaded', array( $this, 'add_endpoints' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'account_scripts' ) );
		add_action( 'woocommerce_api_paymentfor_card_return', array( $this, 'handle_card_return' ) );
		if ( is_user_logged_in() && $this->card_user_id ) {
			add_filter( 'woocommerce_get_query_vars', array( $this, 'get_query_vars' ) );
			add_filter( 'woocommerce_account_menu_items', array( $this, 'account_menu_items' ) );
			add_filter( 'woocommerce_get_endpoint_url', array( $this, 'add_delete_nonce' ), 10, 2 );
			add_filter( 'woocommerce_endpoint_edit-carduser-update_title', array( $this, 'get_endpoint_update_title' ) );
			add_filter( 'woocommerce_endpoint_edit-carduser-delete_title', array( $this, 'get_endpoint_delete_title' ) );
			add_action( 'woocommerce_account_edit-carduser-update_endpoint', array( $this, 'account_edit_update_endpoint' ) );
			add_action( 'woocommerce_account_edit-carduser-delete_endpoint', array( $this, 'account_edit_delete_endpoint' ) );
			if ( 'token' === $this->connection_type ) {
				add_action( 'template_redirect', array( $this, 'update_carduser' ) );
			}
		}
	}

	/**
	 * Add custom endpoints.
	 */
	public function add_endpoints() {

		if ( $this->card_user_id ) {
			add_rewrite_endpoint( 'edit-carduser-update', EP_ROOT | EP_PAGES );
			add_rewrite_endpoint( 'edit-carduser-delete', EP_ROOT | EP_PAGES );
		}
	}

	/**
	 * My Account scripts.
	 */
	public function account_scripts() {

		if ( ! is_account_page() && ! is_wc_endpoint_url( 'edit-carduser-update' ) ) {
			return;
		}

		if ( 'token' === $this->connection_type ) {
			wp_enqueue_script( 'paymentfor_wc_token_script', Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_TOKEN_JS, array(), null, false ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}

		$card_user_id = '';
		if ( $this->card_user_id && is_user_logged_in() ) {
			$card_user_id = get_user_meta( get_current_user_id(), '_paymentfor_card_user_id', true );
		}
		wp_register_script( 'paymentfor_wc_script', plugins_url( 'assets/js/paymentfor-wc-myaccount.js', PAYMENTFOR_WC_PLUGIN_FILE ), array(), PAYMENTFOR_WC_VERSION, true );
		$script_params                      = array();
		$script_params['connection_type']   = $this->connection_type;
		$script_params['card_user_id']      = $this->card_user_id;
		$script_params['is_user_logged_in'] = is_user_logged_in();
		$script_params['is_card_user']      = ( ! empty( $card_user_id ) );
		$script_params['return_url']        = wc_get_page_permalink( 'myaccount' );
		$script_params['message']           = array(
			'error_card'     => __( 'Your credit card information is incorrect.', 'paymentfor-gateway-for-woocommerce' ),
			'error_token'    => __( 'Your credit card information is incorrect.', 'paymentfor-gateway-for-woocommerce' ),
			'confirm_delete' => __( 'Are you sure you want to delete the registered credit card?', 'paymentfor-gateway-for-woocommerce' ),
		);
		wp_localize_script( 'paymentfor_wc_script', 'paymentfor_params', apply_filters( 'paymentfor_wc_script_params', $script_params ) );
		wp_enqueue_script( 'paymentfor_wc_script' );
	}

	/**
	 * Handle card return from payment screen via wc-api.
	 */
	public function handle_card_return() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$result = isset( $_GET['result'] ) ? sanitize_text_field( wp_unslash( $_GET['result'] ) ) : '';

		if ( 'ok' === $result ) {
			wc_add_notice( __( 'Card user update successfully.', 'paymentfor-gateway-for-woocommerce' ), 'success' );
		// } elseif ( 'cancel' === $result ) {
		// 	wc_add_notice( __( 'Card update was cancelled.', 'paymentfor-gateway-for-woocommerce' ), 'notice' );
		}

		wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
		die();
	}

	/**
	 * Add "Edit card user page" to My Account.
	 *
	 * @param  array $query_vars Query vars.
	 * @return array
	 */
	public function get_query_vars( $query_vars ) {

		$card_user_id = get_user_meta( get_current_user_id(), '_paymentfor_card_user_id', true );
		if ( $card_user_id ) {
			$query_vars['edit-carduser-update'] = 'edit-carduser-update';
			if ( $this->is_deletable( get_current_user_id() ) ) {
				$query_vars['edit-carduser-delete'] = 'edit-carduser-delete';
			}
		}
		return $query_vars;
	}

	/**
	 * Menu name of "Edit card user page".
	 *
	 * @param  array $items Navigation items.
	 * @return array
	 */
	public function account_menu_items( $items ) {

		$card_user_id = get_user_meta( get_current_user_id(), '_paymentfor_card_user_id', true );
		if ( $card_user_id ) {
			$new_items = array();
			foreach ( $items as $key => $value ) {
				if ( 'customer-logout' !== $key ) {
					$new_items[ $key ] = $value;
				}
			}
			$new_items['edit-carduser-update'] = __( 'Update Credit Card', 'paymentfor-gateway-for-woocommerce' );
			if ( $this->is_deletable( get_current_user_id() ) ) {
				$new_items['edit-carduser-delete'] = __( 'Delete Credit Card', 'paymentfor-gateway-for-woocommerce' );
			}
			if ( isset( $items['customer-logout'] ) ) {
				$new_items['customer-logout'] = $items['customer-logout'];
			}
			return $new_items;
		}
		return $items;
	}

	/**
	 * Add a nonce to the card deletion URL.
	 *
	 * @since 1.0.7
	 * @param  string $url      The endpoint URL.
	 * @param  string $endpoint The endpoint slug.
	 * @return string
	 */
	public function add_delete_nonce( $url, $endpoint ) {

		if ( 'edit-carduser-delete' === $endpoint ) {
			$url = add_query_arg( '_wpnonce', wp_create_nonce( 'paymentfor_delete_carduser' ), $url );
		}
		return $url;
	}

	/**
	 * Title of "Edit card user page".
	 *
	 * @param  string $title The page title.
	 * @return string
	 */
	public function get_endpoint_update_title( $title ) {

		$card_user_id = get_user_meta( get_current_user_id(), '_paymentfor_card_user_id', true );
		if ( $card_user_id ) {
			$title = __( 'Update Credit Card', 'paymentfor-gateway-for-woocommerce' );
		}
		return $title;
	}

	/**
	 * Title of "Edit card user page".
	 *
	 * @param  string $title The page title.
	 * @return string
	 */
	public function get_endpoint_delete_title( $title ) {

		$card_user_id = get_user_meta( get_current_user_id(), '_paymentfor_card_user_id', true );
		if ( $card_user_id ) {
			$title = __( 'Delete Credit Card', 'paymentfor-gateway-for-woocommerce' );
		}
		return $title;
	}

	/**
	 * Display "Edit card user page".
	 *
	 * @throws Paymentfor_WC_Exception On error.
	 */
	public function account_edit_update_endpoint() {

		if ( 'token' !== $this->connection_type ) {

			try {
				$customer_id  = get_current_user_id();
				$customer     = get_user_by( 'id', absint( $customer_id ) );
				$card_user_id = get_user_meta( $customer_id, '_paymentfor_card_user_id', true );
				$sid          = $this->generate_sid( $customer_id );
				$email        = $this->get_customer_email( $customer );

				// The page output has already started, so the error is displayed here without redirecting.
				if ( paymentfor_wc_has_invalid_email_symbol( $email ) ) {
					wc_print_notice( $this->get_invalid_email_message(), 'error' );
					return;
				}

				$params               = array();
				$params['IP']         = $this->ip_code;
				$params['SID']        = $sid;
				$params['K1']         = 1;
				$params['FUKA']       = $customer_id;
				$params['KAKUTEI']    = '2';
				$params['STORE']      = '51';
				$params['IP_USER_ID'] = $card_user_id;
				$params['OKURL']      = str_replace( 'http://', 'https://', home_url( '/?wc-api=paymentfor_card_return&result=ok' ) );
				$params['RT']         = str_replace( 'http://', 'https://', home_url( '/?wc-api=paymentfor_card_return&result=cancel' ) );
				$params['NAME1']      = paymentfor_wc_trim_by_sjis_bytes( $customer->billing_last_name, 20 );
				$params['NAME2']      = paymentfor_wc_trim_by_sjis_bytes( $customer->billing_first_name, 20 );
				if ( 'JP' === $customer->billing_country ) {
					$billing_yomigana_last_name  = get_user_meta( $customer_id, 'billing_yomigana_last_name', true );
					$billing_yomigana_first_name = get_user_meta( $customer_id, 'billing_yomigana_first_name', true );
					if ( $billing_yomigana_last_name && $billing_yomigana_first_name ) {
						$params['KANA1'] = paymentfor_wc_trim_by_sjis_bytes( $billing_yomigana_last_name, 20 );
						$params['KANA2'] = paymentfor_wc_trim_by_sjis_bytes( $billing_yomigana_first_name, 20 );
					}
				}
				$params['TEL']  = substr( str_replace( '-', '', $customer->billing_phone ), 0, 11 );
				$params['MAIL'] = $email;
				if ( $this->emv3ds ) {
					$params['BILL_ADDR_COUNTRY'] = paymentfor_wc_alpha_to_numeric( $customer->billing_country );
					if ( 'JP' === $customer->billing_country ) {
						if ( preg_match( '/^JP(\d{2})$/', $customer->billing_state, $matches ) ) {
							$params['BILL_ADDR_STATE'] = $matches[1];
						}
						$params['BILL_ADDR_ZIP']  = str_replace( '-', '', $customer->billing_postcode );
						$params['BILL_ADDR_CITY'] = paymentfor_wc_trim_by_sjis_bytes( $customer->billing_city, 50 );
						$params['BILL_ADDR_LINE'] = paymentfor_wc_trim_by_sjis_bytes( $customer->billing_address_1, 144 );
					}
					$country_calling_code  = WC()->countries->get_country_calling_code( $customer->billing_country );
					$calling_code_number   = str_replace( '+', '', $country_calling_code );
					$params['TEL_COUNTRY'] = $calling_code_number;
				}

				$send_url = Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_URL;
				$this->redirect_to_payment_screen( $params, $send_url );
				die();

			} catch ( Paymentfor_WC_Exception $e ) {
				Paymentfor_WC_Logger::add_log( 'Card user update Error: ' . $e->getMessage() );
				wc_add_notice( $e->getLocalizedMessage(), 'error' );
				wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
				die();
			} // phpcs:ignore Squiz.WhiteSpace.ControlStructureSpacing.SpacingAfterOpen

		} else {
			if ( isset( $_GET['ERROR_CODE'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				?>
				<div class="woocommerce-error"><?php echo esc_html__( 'Failed update card user.', 'paymentfor-gateway-for-woocommerce' ); ?></div>
				<?php
			} elseif ( isset( $_GET['SID'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				?>
				<div class="woocommerce-message woocommerce-info"><?php echo esc_html__( 'Card user update successfully.', 'paymentfor-gateway-for-woocommerce' ); ?></div>
				<?php
			}
			do_action( 'paymentfor_before_edit_carduser_form' );
			?>
		<form name="paymentfor_carduser" class="paymentfor-edit-carduser-form" action="paymentfor_update_carduser" method="post">
			<?php do_action( 'paymentfor_edit_carduser_form_start' ); ?>
			<fieldset id="paymentfor-wc-card-form" class="wc-payment-form" style="background:transparent;">
				<p class="form-row form-row-wide">
					<label for="paymentfor_token-card-number"><?php esc_html_e( 'Credit Card Number', 'paymentfor-gateway-for-woocommerce' ); ?> <span class="required">*</span></label>
					<input id="paymentfor_token-card-number" class="input-text" inputmode="numeric" autocomplete="off" autocorrect="no" autocapitalize="no" spellcheck="no" type="tel" placeholder="&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;" />
				</p>
				<p class="form-row form-row-wide">
					<label><?php esc_html_e( 'Expiration Date (month / year)', 'paymentfor-gateway-for-woocommerce' ); ?> <span class="required">*</span></label>
					<input id="paymentfor_token-card-expmm" class="input-text" inputmode="numeric" autocomplete="off" autocorrect="no" autocapitalize="no" spellcheck="no" type="tel" maxlength="2" style="width:60px" placeholder="MM" />&nbsp;/&nbsp;
					<input id="paymentfor_token-card-expyy" class="input-text" inputmode="numeric" autocomplete="off" autocorrect="no" autocapitalize="no" spellcheck="no" type="tel" maxlength="2" style="width:60px" placeholder="YY" />
				</p>
				<p class="form-row form-row-wide">
					<label for="paymentfor_token-card-cvc"><?php esc_html_e( 'Security Code', 'paymentfor-gateway-for-woocommerce' ); ?> <span class="required">*</span></label>
					<input id="paymentfor_token-card-cvc" class="input-text" inputmode="numeric" autocomplete="off" autocorrect="no" autocapitalize="no" spellcheck="no" type="tel" maxlength="4" style="width:80px" />
				</p>
				<p class="form-row form-row-wide">
					<label for="paymentfor_token-card-holder"><?php esc_html_e( 'Cardholder Name', 'paymentfor-gateway-for-woocommerce' ); ?> <span class="required">*</span></label>
					<input id="paymentfor_token-card-holder" class="input-text" inputmode="text" autocomplete="off" autocorrect="no" autocapitalize="no" spellcheck="no" type="text" placeholder="TARO&nbsp;SUZUKI" />
				</p>
				<div class="clear"></div>
			</fieldset>
			<?php do_action( 'paymentfor_edit_carduser_form' ); ?>
			<p>
				<button type="submit" class="woocommerce-Button button" id="save-carduser" value="save"><?php esc_html_e( 'Save changes', 'paymentfor-gateway-for-woocommerce' ); ?></button>
			</p>
			<?php wp_nonce_field( 'paymentfor_edit_carduser' ); ?>
			<input type="hidden" name="paymentfor_token_crno" id="paymentfor_token_crno"/>
			<input type="hidden" name="paymentfor_token_r_exp_y" id="paymentfor_token_r_exp_y"/>
			<input type="hidden" name="paymentfor_token_r_exp_m" id="paymentfor_token_r_exp_m"/>
			<input type="hidden" name="paymentfor_token_id" id="paymentfor_token_id"/>
			<?php do_action( 'paymentfor_edit_carduser_form_end' ); ?>
		</form>
			<?php
			do_action( 'paymentfor_after_edit_carduser_form' );
		}
	}

	/**
	 * Display "Edit card user page".
	 *
	 * @throws Paymentfor_WC_Exception On error.
	 */
	public function account_edit_delete_endpoint() {

		$customer_id = get_current_user_id();
		if ( $customer_id <= 0 ) {
			return;
		}

		try {
			$card_user_id = get_user_meta( $customer_id, '_paymentfor_card_user_id', true );

			// The endpoint can be opened directly, so check the same conditions as the menu before deleting.
			$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'paymentfor_delete_carduser' ) || empty( $card_user_id ) || ! $this->is_deletable( $customer_id ) ) {
				$message = __( 'Failed deleting card user.', 'paymentfor-gateway-for-woocommerce' );
				throw new Paymentfor_WC_Exception( 'Invalid delete request', $message );
			}

			$params               = array();
			$params['IP']         = $this->ip_code;
			$params['PASS']       = $this->ip_pass;
			$params['IP_USER_ID'] = $card_user_id;

			$p4conn   = new Paymentfor_WC_Connection();
			$response = $p4conn->connection( $params, Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_USER_DELETE_URL );
			if ( ! is_array( $response ) || empty( $response[0] ) ) {
				$message = __( 'Failed deleting card user.', 'paymentfor-gateway-for-woocommerce' );
				throw new Paymentfor_WC_Exception( 'Empty response', $message );
			}

			$response1 = $response[0];
			if ( 0 === strpos( $response1, 'C-CHECK:OK' ) ) {
				delete_user_meta( $customer_id, '_paymentfor_card_user_id' );
				wc_add_notice( __( 'Card user deleted successfully.', 'paymentfor-gateway-for-woocommerce' ), 'success' );
			} elseif ( 0 === strpos( $response1, 'C-CHECK:NG' ) ) {
				$message = __( 'Target user ID does not exist.', 'paymentfor-gateway-for-woocommerce' );
				throw new Paymentfor_WC_Exception( $response1, $message );
			} elseif ( 0 === strpos( $response1, 'C-CHECK:ERROR' ) ) {
				$message = __( 'Failed deleting card user.', 'paymentfor-gateway-for-woocommerce' );
				throw new Paymentfor_WC_Exception( $response1, $message );
			}

			if ( ! headers_sent() ) {
				wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			} else {
				echo '<script>window.location.href="' . esc_js( wc_get_page_permalink( 'myaccount' ) ) . '";</script>';
			}
			die();

		} catch ( Paymentfor_WC_Exception $e ) {
			Paymentfor_WC_Logger::add_log( 'Card user delete Error: ' . $e->getMessage() );
			wc_add_notice( $e->getLocalizedMessage(), 'error' );
			if ( ! headers_sent() ) {
				wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			} else {
				echo '<script>window.location.href="' . esc_js( wc_get_page_permalink( 'myaccount' ) ) . '";</script>';
			}
			die();
		}
	}

	/**
	 * Update card information.
	 *
	 * @throws Paymentfor_WC_Exception On error.
	 */
	public function update_carduser() {

		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) || 'token' !== $this->connection_type ) {
			return;
		}

		$customer_id = get_current_user_id();
		if ( $customer_id <= 0 ) {
			return;
		}

		if ( empty( $_POST['paymentfor_token_id'] ) || empty( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'paymentfor_edit_carduser' ) ) {
			return;
		}

		wc_nocache_headers();

		try {
			$customer     = get_user_by( 'id', absint( $customer_id ) );
			$card_user_id = get_user_meta( $customer_id, '_paymentfor_card_user_id', true );
			$sid          = $this->generate_sid( $customer_id );
			$email        = $this->get_customer_email( $customer );

			if ( paymentfor_wc_has_invalid_email_symbol( $email ) ) {
				throw new Paymentfor_WC_Exception( 'The billing email address contains invalid symbols.', $this->get_invalid_email_message() );
			}

			$params               = array();
			$params['IP']         = $this->ip_code;
			$params['SID']        = $sid;
			$params['K1']         = 1;
			$params['FUKA']       = $customer_id;
			$params['KAKUTEI']    = '2';
			$params['STORE']      = '51';
			$params['TOKEN']      = sanitize_text_field( wp_unslash( $_POST['paymentfor_token_id'] ) );
			$params['IP_USER_ID'] = $card_user_id;
			$params['OKURL']      = wc_get_endpoint_url( 'edit-carduser-update', '', wc_get_page_permalink( 'myaccount' ) );
			$params['RT']         = wc_get_endpoint_url( 'edit-carduser-update', '', wc_get_page_permalink( 'myaccount' ) );
			$params['NAME1']      = paymentfor_wc_mb_string_format_sjis( $customer->billing_last_name, 20 );
			$params['NAME2']      = paymentfor_wc_mb_string_format_sjis( $customer->billing_first_name, 20 );
			if ( 'JP' === $customer->billing_country ) {
				$billing_yomigana_last_name  = get_user_meta( $customer_id, 'billing_yomigana_last_name', true );
				$billing_yomigana_first_name = get_user_meta( $customer_id, 'billing_yomigana_first_name', true );
				if ( $billing_yomigana_last_name && $billing_yomigana_first_name ) {
					$params['KANA1'] = paymentfor_wc_mb_string_format_sjis( $billing_yomigana_last_name, 20 );
					$params['KANA2'] = paymentfor_wc_mb_string_format_sjis( $billing_yomigana_first_name, 20 );
				}
			}
			$params['TEL']  = substr( str_replace( '-', '', $customer->billing_phone ), 0, 11 );
			$params['MAIL'] = $email;
			if ( $this->emv3ds ) {
				$params['BILL_ADDR_COUNTRY'] = paymentfor_wc_alpha_to_numeric( $customer->billing_country );
				if ( 'JP' === $customer->billing_country ) {
					if ( preg_match( '/^JP(\d{2})$/', $customer->billing_state, $matches ) ) {
						$params['BILL_ADDR_STATE'] = $matches[1];
					}
					$params['BILL_ADDR_ZIP']  = str_replace( '-', '', $customer->billing_postcode );
					$params['BILL_ADDR_CITY'] = paymentfor_wc_mb_string_format_sjis( $customer->billing_city );
					$params['BILL_ADDR_LINE'] = paymentfor_wc_mb_string_format_sjis( $customer->billing_address_1 );
				}
				$country_calling_code  = WC()->countries->get_country_calling_code( $customer->billing_country );
				$calling_code_number   = str_replace( '+', '', $country_calling_code );
				$params['TEL_COUNTRY'] = $calling_code_number;

				// The form is submitted with accept-charset="Shift_JIS", so the values are output in UTF-8.
				$sjis_params = array( 'NAME1', 'NAME2', 'KANA1', 'KANA2', 'BILL_ADDR_CITY', 'BILL_ADDR_LINE' );
				foreach ( $sjis_params as $key ) {
					if ( ! empty( $params[ $key ] ) ) {
						$params[ $key ] = mb_convert_encoding( $params[ $key ], 'UTF-8', 'SJIS' );
					}
				}
				$send_url = Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_URL;
				$this->redirect_to_payment_screen( $params, $send_url );
			} else {
				$send_url = Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_TOKEN_URL;
				$p4conn   = new Paymentfor_WC_Connection();
				$response = $p4conn->connection( $params, $send_url );
				if ( ! is_array( $response ) || empty( $response[0] ) ) {
					$message = __( 'Failed update card user.', 'paymentfor-gateway-for-woocommerce' );
					throw new Paymentfor_WC_Exception( wp_json_encode( $response ), $message );
				}
				if ( 'OK' !== $response[0] ) {
					$message = __( 'Failed update card user.', 'paymentfor-gateway-for-woocommerce' );
					throw new Paymentfor_WC_Exception( wp_json_encode( $response ), $message );
				}

				wc_add_notice( __( 'Card user update successfully.', 'paymentfor-gateway-for-woocommerce' ), 'success' );
				wp_safe_redirect( wc_get_endpoint_url( 'edit-carduser-update', '', wc_get_page_permalink( 'myaccount' ) ) );
			}
			die();

		} catch ( Paymentfor_WC_Exception $e ) {
			Paymentfor_WC_Logger::add_log( 'Card user update Error: ' . $e->getMessage() );
			wc_add_notice( $e->getLocalizedMessage(), 'error' );
			wp_safe_redirect( wc_get_endpoint_url( 'edit-carduser-update', '', wc_get_page_permalink( 'myaccount' ) ) );
			die();
		}
	}

	/**
	 * Check if card user is deletable.
	 *
	 * @param  int $customer_id The WP user ID.
	 * @return bool
	 */
	private function is_deletable( $customer_id ) {

		$deletable = false;
		if ( ! $this->is_customer_active_card_orders( $customer_id ) ) {
			$deletable = true;
		}
		$deletable = apply_filters( 'paymentfor_wc_deletable_carduser', $deletable, $customer_id );
		return $deletable;
	}

	/**
	 * Get the billing email address, or the account email address if it is not set.
	 *
	 * @since 1.0.7
	 * @param  WP_User $customer The WP user.
	 * @return string
	 */
	private function get_customer_email( $customer ) {

		return ! empty( $customer->billing_email ) ? $customer->billing_email : $customer->user_email;
	}

	/**
	 * Error message for invalid symbols in the email address, with a link to edit the billing address.
	 *
	 * @since 1.0.7
	 * @return string
	 */
	private function get_invalid_email_message() {

		$url = wc_get_endpoint_url( 'edit-address', 'billing', wc_get_page_permalink( 'myaccount' ) );

		return esc_html__( 'The billing email address contains symbols that cannot be used. Only the symbols "-", "_", "." and "@" can be used.', 'paymentfor-gateway-for-woocommerce' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Change billing address', 'paymentfor-gateway-for-woocommerce' ) . '</a>';
	}

	/**
	 * Generate unique SID for card user.
	 *
	 * @param  int $customer_id The WP user ID.
	 * @return string
	 */
	private function generate_sid( $customer_id ) {
		// Use the common SID generator function.
		return paymentfor_wc_generate_sid( $this->card_prefix, $customer_id );
	}

	/**
	 * Card users have active orders.
	 *
	 * @param  int $customer_id The WP user ID.
	 * @return bool
	 */
	private function is_customer_active_card_orders( $customer_id ) {

		$active = false;

		$default_active_statuses = array(
			'wc-pending',
			'wc-processing',
			'wc-on-hold',
			'wc-refunded',
			'wc-active',
			'wc-pending-cancel',
		);
		$active_statuses         = apply_filters( 'paymentfor_wc_active_statuses', $default_active_statuses );

		$order_statuses        = apply_filters( 'paymentfor_wc_active_order_statuses', $active_statuses );
		$subscription_statuses = apply_filters( 'paymentfor_wc_active_subscription_statuses', $active_statuses );

		$customer = get_user_by( 'id', absint( $customer_id ) );
		if ( ! $customer ) {
			return false;
		}

		$customer_orders = wc_get_orders(
			array(
				'limit'    => -1,
				'customer' => array( array( 0, $customer->user_email ) ),
				'return'   => 'ids',
				'type'     => 'shop_order',
			)
		);

		foreach ( $customer_orders as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}
			$payment_method = $order->get_payment_method();
			$order_status   = 'wc-' . $order->get_status();
			if ( 'paymentfor-wc' === $payment_method && in_array( $order_status, $order_statuses, true ) ) {
				$active = true;
				break;
			}
		}

		if ( ! $active && class_exists( 'WC_Subscriptions' ) ) {
			$customer_subscriptions = wc_get_orders(
				array(
					'limit'    => -1,
					'customer' => array( array( 0, $customer->user_email ) ),
					'return'   => 'ids',
					'type'     => 'shop_subscription',
				)
			);

			foreach ( $customer_subscriptions as $subscription_id ) {
				$subscription = wc_get_order( $subscription_id );
				if ( ! $subscription ) {
					continue;
				}
				$payment_method      = $subscription->get_payment_method();
				$subscription_status = 'wc-' . $subscription->get_status();
				if ( 'paymentfor-wc' === $payment_method && in_array( $subscription_status, $subscription_statuses, true ) ) {
					$active = true;
					break;
				}
			}
		}

		return $active;
	}

	/**
	 * Redirect to payment screen for EMV3-D Secure authentication.
	 *
	 * @param array  $params   Payment parameters.
	 * @param string $send_url Payment server URL.
	 */
	private function redirect_to_payment_screen( $params, $send_url ) {

		if ( ob_get_level() ) {
			ob_end_clean();
		}
		?>
		<html><head><meta charset="Shift_JIS"><title></title></head><body>
		<form id="redirect-form" method="POST" action="<?php echo esc_url( $send_url ); ?>" accept-charset="Shift_JIS" style="display:none;">
			<?php foreach ( $params as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
		</form>
		<script>document.getElementById('redirect-form').submit();</script>
		</body></html>
		<?php
	}
}

new Paymentfor_WC_MyAccount();
