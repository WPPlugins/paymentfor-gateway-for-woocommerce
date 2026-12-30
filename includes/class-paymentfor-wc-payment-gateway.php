<?php
/**
 * WC_Gateway_Paymentfor_WC class.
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
 * WC_Gateway_Paymentfor_WC class.
 *
 * @since 1.0.0
 */
class WC_Gateway_Paymentfor_WC extends WC_Payment_Gateway {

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
	public $connection_type;

	/**
	 * Use EMV 3-D Secure authentication.
	 *
	 * @var bool
	 */
	public $emv3ds;

	/**
	 * ユーザーID決済.
	 *
	 * @var bool
	 */
	public $card_user_id;

	/**
	 * 注文番号およびユーザーID接頭辞.
	 *
	 * @var string
	 */
	public $card_prefix;

	/**
	 * 決済確定.
	 * [0|1] 与信のみ|即時売上.
	 *
	 * @var string
	 */
	public $card_kakutei;

	/**
	 * The number of installments.
	 *
	 * @var string
	 */
	public $number_of_payments;

	/**
	 * Order Status.
	 *
	 * @var string
	 */
	public $order_status;

	/**
	 * Save the log.
	 *
	 * @var bool
	 */
	public $logging;

	/**
	 * Constructor for the gateway.
	 */
	public function __construct() {

		$this->id                 = PAYMENTFOR_WC_METHOD_CARD;
		$this->has_fields         = true;
		$this->method_title       = __( 'Credit Card Payment by Paymentfor', 'paymentfor-gateway-for-woocommerce' );
		$this->method_description = __( 'Available in Link Method or Token Method. Supports various security measures, installment payments, and subscription payments.', 'paymentfor-gateway-for-woocommerce' );
		$this->supports           = array(
			'products',
			'default_credit_card_form',
			'refunds',
		);

		// Load the form fields.
		$this->init_form_fields();

		// Load the settings.
		$this->init_settings();

		// Define user set variables.
		$this->enabled            = $this->get_option( 'enabled' );
		$this->title              = $this->get_option( 'title' );
		$this->description        = $this->get_option( 'description' );
		$this->ip_code            = $this->get_option( 'ip_code' );
		$this->ip_pass            = $this->get_option( 'ip_pass' );
		$this->connection_type    = $this->get_option( 'connection_type', 'link' );
		$this->emv3ds             = 'yes' === $this->get_option( 'emv3ds', 'yes' );
		$this->card_user_id       = 'yes' === $this->get_option( 'card_user_id', 'no' );
		$this->card_prefix        = $this->get_option( 'card_prefix', 'pf' );
		$this->card_kakutei       = $this->get_option( 'card_kakutei', '1' );
		$this->number_of_payments = $this->get_option( 'number_of_payments', array( '1' ) );
		$this->order_status       = $this->get_option( 'order_status', 'processing' );
		$this->logging            = 'yes' === $this->get_option( 'logging', 'yes' );

		// Hooks.
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_filter( 'woocommerce_generate_paymentfor_card_notice_url_html', array( $this, 'generate_html_paymentfor_notice_url' ), 10, 4 );
		add_action( 'wp_enqueue_scripts', array( $this, 'payment_scripts' ) );
		add_action( 'woocommerce_api_' . Paymentfor_WC_Connection::PAYMENTFOR_CARD_RETURN_WC_API, array( $this, 'handle_card_return' ) );
		add_action( 'woocommerce_api_' . Paymentfor_WC_Connection::PAYMENTFOR_CARD_REDIRECT_WC_API, array( $this, 'handle_card_redirect' ) );
		add_action( 'woocommerce_api_' . Paymentfor_WC_Connection::PAYMENTFOR_CARD_CALLBACK_WC_API, array( $this, 'response_hook_handler' ) );
		// add_filter( 'woocommerce_order_needs_payment', array( $this, 'check_order_needs_payment' ), 10, 3 );
		add_filter( 'woocommerce_payment_complete_order_status', array( $this, 'payment_complete_order_status' ), 10, 3 );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( $this, 'payment_complete_order_actions' ), 10, 2 );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'handle_order_status_refunded' ), 10, 2 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'handle_order_status_changed' ), 10, 4 );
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

		$ip_code     = $this->get_option( 'ip_code' );
		$ip_pass     = $this->get_option( 'ip_pass' );
		$card_prefix = $this->get_option( 'card_prefix' );

		if ( empty( $ip_code ) ) {
			WC_Admin_Settings::add_error( __( 'IP Code is required.', 'paymentfor-gateway-for-woocommerce' ) );
			$saved = false;
		}

		if ( empty( $ip_pass ) ) {
			WC_Admin_Settings::add_error( __( 'IP Password is required.', 'paymentfor-gateway-for-woocommerce' ) );
			$saved = false;
		}

		if ( ! empty( $card_prefix ) ) {
			if ( ! preg_match( '/^[a-zA-Z0-9]{1,3}$/', $card_prefix ) ) {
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

		if ( empty( $this->ip_code ) || 'yes' !== $this->enabled ) {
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
			'paymentfor_wc_gateway_settings',
			array(
				'enabled'            => array(
					'title'   => __( 'Enable/Disable', 'paymentfor-gateway-for-woocommerce' ),
					'type'    => 'checkbox',
					'label'   => __( 'Enable Credit Card Payment by Paymentfor', 'paymentfor-gateway-for-woocommerce' ),
					'default' => 'no',
				),
				'title'              => array(
					'title'       => __( 'Title', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'This controls the title which the user sees during checkout.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => __( 'Credit Card', 'paymentfor-gateway-for-woocommerce' ),
					'desc_tip'    => true,
				),
				'description'        => array(
					'title'       => __( 'Description', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'text',
					'desc_tip'    => true,
					'description' => __( 'This controls the description which the user sees during checkout.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => __( 'Pay with your credit card.', 'paymentfor-gateway-for-woocommerce' ),
				),
				'ip_code'            => array(
					'title'             => __( 'IP Code', 'paymentfor-gateway-for-woocommerce' ),
					'type'              => 'text',
					'description'       => __( 'IP code issued by Paymentfor (alphanumeric)', 'paymentfor-gateway-for-woocommerce' ),
					'desc_tip'          => true,
					'custom_attributes' => array(
						'required' => 'required',
					),
				),
				'ip_pass'            => array(
					'title'             => __( 'IP Password', 'paymentfor-gateway-for-woocommerce' ),
					'type'              => 'text',
					'description'       => __( 'IP password issued by Paymentfor (alphanumeric)', 'paymentfor-gateway-for-woocommerce' ),
					'desc_tip'          => true,
					'custom_attributes' => array(
						'required' => 'required',
					),
				),
				'connection_type'    => array(
					'title'       => __( 'Payment Integration Method', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'select',
					'options'     => array(
						'link'  => __( 'Link Method', 'paymentfor-gateway-for-woocommerce' ),
						'token' => __( 'Token Method', 'paymentfor-gateway-for-woocommerce' ),
					),
					'default'     => 'link',
					'description' => __( 'Link Method redirects to Paymentfor\'s payment screen. Token Method completes payment on your checkout screen, with card information securely tokenized.', 'paymentfor-gateway-for-woocommerce' ),
				),
				'emv3ds'             => array(
					'title'       => __( 'EMV3-D Secure', 'paymentfor-gateway-for-woocommerce' ),
					'label'       => __( 'Enable EMV3-D Secure', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'checkbox',
					'default'     => 'yes',
					'description' => __( 'EMV3-D Secure transfers liability for fraudulent transactions to the card company, reducing chargeback risk for merchants. Strongly recommended as it became mandatory in March 2025.', 'paymentfor-gateway-for-woocommerce' ),
				),
				'card_user_id'       => array(
					'title'       => __( 'User ID Payment', 'paymentfor-gateway-for-woocommerce' ),
					'label'       => __( 'Enable User ID Payment', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'checkbox',
					'default'     => 'no',
					'description' => __( 'Customers who have previously paid by credit card can make payments without re-entering their card information.', 'paymentfor-gateway-for-woocommerce' ),
				),
				'card_prefix'        => array(
					'title'       => __( 'Order Number and User ID Prefix', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'Add a custom prefix to order numbers and user IDs. Up to 3 alphanumeric characters.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => 'pf',
				),
				'card_kakutei'       => array(
					'title'       => __( 'Payment Auto-Capture', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'select',
					'options'     => array(
						'0' => __( 'Authorization Only', 'paymentfor-gateway-for-woocommerce' ),
						'1' => __( 'Immediate Capture', 'paymentfor-gateway-for-woocommerce' ),
					),
					'default'     => '1',
					'description' => __( 'Authorization Only requires manual capture later. Immediate Capture completes both authorization and capture at once.', 'paymentfor-gateway-for-woocommerce' ),
				),
				'number_of_payments' => array(
					'title'       => __( 'Number of payments', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'multiselect',
					'class'       => 'wc-number-select',
					'options'     => array(
						'1'  => __( 'Lump Sum', 'paymentfor-gateway-for-woocommerce' ),
						'21' => __( 'Bonus Lump Sum', 'paymentfor-gateway-for-woocommerce' ),
						'31' => __( 'Bonus Combined', 'paymentfor-gateway-for-woocommerce' ),
						'80' => __( 'Revolving', 'paymentfor-gateway-for-woocommerce' ),
						'3'  => '3' . __( 'times', 'paymentfor-gateway-for-woocommerce' ),
						'5'  => '5' . __( 'times', 'paymentfor-gateway-for-woocommerce' ),
						'6'  => '6' . __( 'times', 'paymentfor-gateway-for-woocommerce' ),
						'10' => '10' . __( 'times', 'paymentfor-gateway-for-woocommerce' ),
						'12' => '12' . __( 'times', 'paymentfor-gateway-for-woocommerce' ),
						'15' => '15' . __( 'times', 'paymentfor-gateway-for-woocommerce' ),
						'18' => '18' . __( 'times', 'paymentfor-gateway-for-woocommerce' ),
						'20' => '20' . __( 'times', 'paymentfor-gateway-for-woocommerce' ),
						'24' => '24' . __( 'times', 'paymentfor-gateway-for-woocommerce' ),
					),
					'default'     => array( '1' ),
					'description' => __( 'Please note that available payment methods and installment options may vary depending on the customer\'s agreement with their card company.', 'paymentfor-gateway-for-woocommerce' ),
				),
				'order_status'       => array(
					'title'       => __( 'Order Status', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'select',
					'options'     => array(
						'processing' => __( 'Set to Processing', 'paymentfor-gateway-for-woocommerce' ),
						'completed'  => __( 'Set to Completed', 'paymentfor-gateway-for-woocommerce' ),
					),
					'default'     => 'processing',
					'description' => __( 'Even if Completed is selected, orders will be set to Processing if Payment Auto-Capture is set to Authorization Only or if non-virtual products are purchased.', 'paymentfor-gateway-for-woocommerce' ),
				),
				'notice_url'         => array(
					'type'        => 'paymentfor_card_notice_url',
					'title'       => __( 'Notification Destinations', 'paymentfor-gateway-for-woocommerce' ),
					'desc_tip'    => true,
					'description' => __( 'Notification URLs to be registered with Paymentfor.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => '',
				),
				'logging'            => array(
					'title'       => __( 'Save Logs', 'paymentfor-gateway-for-woocommerce' ),
					'label'       => __( 'Save the log of payment results', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'checkbox',
					'description' => __( 'You can check logs at Status > Logs > paymentfor-gateway-for-woocommerce source.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => 'yes',
					'desc_tip'    => true,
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
		$url  = home_url( '/' ) . '?wc-api=' . Paymentfor_WC_Connection::PAYMENTFOR_CARD_CALLBACK_WC_API;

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
	 * Payment form on checkout page.
	 */
	public function payment_fields() {

		$description = $this->get_description() ? $this->get_description() : '';

		echo '<div id="paymentfor-wc-data">';
		if ( $description ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<p>' . wpautop( wp_kses_post( $description ) ) . '</p>';
		}
		if ( 'token' === $this->connection_type ) {
			$this->elements_form();
		} elseif ( 'link' === $this->connection_type ) {
			$card_user_id             = get_user_meta( get_current_user_id(), '_paymentfor_card_user_id', true );
			$is_change_payment_method = isset( $_GET['change_payment_method'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $this->card_user_id && is_user_logged_in() && ! empty( $card_user_id ) ) :
				if ( $is_change_payment_method ) :
					// Subscription payment method change - show only stored card option (no payment plan needed).
					?>
					<input type="hidden" name="paymentfor_select_card" value="saved">
					<p class="form-row form-row-wide">
						<span><?php esc_html_e( 'Use Stored Card', 'paymentfor-gateway-for-woocommerce' ); ?></span>
					</p>
					<?php
				else :
					// Normal checkout - show card selection options.
					?>
					<p class="form-row form-row-wide">
						<input type="radio" class="input-radio" name="paymentfor_select_card" id="paymentfor_select_card-saved" value="saved" checked="checked">
						<label for="paymentfor_select_card-saved" style="display:inline;"><span><?php esc_html_e( 'Use Stored Card', 'paymentfor-gateway-for-woocommerce' ); ?></span></label>
					</p>
					<?php echo $this->number_of_payments_select_field(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<p class="form-row form-row-wide">
						<input type="radio" class="input-radio" name="paymentfor_select_card" id="paymentfor_select_card-new" value="new">
						<label for="paymentfor_select_card-new" style="display:inline;"><span><?php esc_html_e( 'Use New Card', 'paymentfor-gateway-for-woocommerce' ); ?></span></label>
					</p>
					<?php
				endif;
			endif;
		}
		echo '</div>';
	}

	/**
	 * Render payment form for Credit Card.
	 */
	public function elements_form() {

		$card_user_id = get_user_meta( get_current_user_id(), '_paymentfor_card_user_id', true );

		$default_fields = array();
		$fields         = array();

		$default_fields['card-number-field'] = '<p class="form-row form-row-wide">
			<label for="paymentfor_token-card-number">' . esc_html__( 'Credit Card Number', 'paymentfor-gateway-for-woocommerce' ) . ' <span class="required">*</span></label>
			<input id="paymentfor_token-card-number" class="input-text" inputmode="numeric" autocomplete="off" autocorrect="no" autocapitalize="no" spellcheck="no" type="tel" placeholder="&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;" />
		</p>';
		$default_fields['card-expiry-field'] = '<p class="form-row form-row-wide">
			<label>' . esc_html__( 'Expiration Date (month / year)', 'paymentfor-gateway-for-woocommerce' ) . ' <span class="required">*</span></label>
			<input id="paymentfor_token-card-expmm" class="input-text" inputmode="numeric" autocomplete="off" autocorrect="no" autocapitalize="no" spellcheck="no" type="tel" maxlength="2" style="width:60px" placeholder="MM" />&nbsp;/&nbsp;
			<input id="paymentfor_token-card-expyy" class="input-text" inputmode="numeric" autocomplete="off" autocorrect="no" autocapitalize="no" spellcheck="no" type="tel" maxlength="2" style="width:60px" placeholder="YY" />
		</p>';
		$default_fields['card-cvc-field']    = '<p class="form-row form-row-wide">
			<label for="paymentfor_token-card-cvc">' . esc_html__( 'Security Code', 'paymentfor-gateway-for-woocommerce' ) . ' <span class="required">*</span></label>
			<input id="paymentfor_token-card-cvc" class="input-text" inputmode="numeric" autocomplete="off" autocorrect="no" autocapitalize="no" spellcheck="no" type="tel" maxlength="4" style="width:80px" />
		</p>';
		$default_fields['card-holder-field'] = '<p class="form-row form-row-wide">
			<label for="paymentfor_token-card-holder">' . esc_html__( 'Cardholder Name', 'paymentfor-gateway-for-woocommerce' ) . ' <span class="required">*</span></label>
			<input id="paymentfor_token-card-holder" class="input-text" inputmode="text" autocomplete="off" autocorrect="no" autocapitalize="no" spellcheck="no" type="text" placeholder="TARO&nbsp;SUZUKI" />
		</p>';

		$fields = wp_parse_args( $fields, apply_filters( 'woocommerce_credit_card_form_fields', $default_fields, $this->id ) );
		?>
		<fieldset id="<?php echo esc_attr( $this->id ); ?>-card-form" class="wc-payment-form" style="background:transparent;">
		<?php do_action( 'woocommerce_credit_card_form_start', $this->id ); ?>
		<?php
		$is_change_payment_method = isset( $_GET['change_payment_method'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $this->card_user_id && is_user_logged_in() && ! empty( $card_user_id ) ) :
			if ( $is_change_payment_method ) :
				?>
				<input type="hidden" name="paymentfor_select_card" value="saved">
				<p class="form-row form-row-wide">
					<span><?php esc_html_e( 'Use Stored Card', 'paymentfor-gateway-for-woocommerce' ); ?></span>
				</p>
				<?php
			else :
				?>
				<p class="form-row form-row-wide">
					<input type="radio" class="input-radio" name="paymentfor_select_card" id="paymentfor_select_card-saved" value="saved" checked="checked">
					<label for="paymentfor_select_card-saved" style="display:inline;"><span><?php esc_html_e( 'Use Stored Card', 'paymentfor-gateway-for-woocommerce' ); ?></span></label>
				</p>
				<p class="form-row form-row-wide">
					<input type="radio" class="input-radio" name="paymentfor_select_card" id="paymentfor_select_card-new" value="new">
					<label for="paymentfor_select_card-new" style="display:inline;"><span><?php esc_html_e( 'Use New Card', 'paymentfor-gateway-for-woocommerce' ); ?></span></label>
				</p>
				<?php
			endif;
		endif;
		?>
			<div id="paymentfor-new-info" style="<?php echo ( $this->card_user_id && is_user_logged_in() && ! empty( $card_user_id ) ) ? 'display:none;' : ''; ?>">
		<?php
		foreach ( $fields as $field ) {
			echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
			</div>
		<?php
		if ( ! $is_change_payment_method ) {
			echo $this->number_of_payments_select_field(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
			<div class="paymentfor-errors" role="alert"></div>
		<?php do_action( 'woocommerce_credit_card_form_end', $this->id ); ?>
			<div class="clear"></div>
		</fieldset>
		<input type="hidden" name="paymentfor_token_crno" id="paymentfor_token_crno"/>
		<input type="hidden" name="paymentfor_token_r_exp_y" id="paymentfor_token_r_exp_y"/>
		<input type="hidden" name="paymentfor_token_r_exp_m" id="paymentfor_token_r_exp_m"/>
		<input type="hidden" name="paymentfor_token_id" id="paymentfor_token_id"/>
		<?php
	}

	/**
	 * Selection of installments field.
	 */
	public function number_of_payments_select_field() {

		$field  = '<input type="hidden" name="paymentfor_number_of_payments" value="" />';
		$field .= '
			<p class="form-row form-row-wide">
				<label for="paymentfor_paymode">' . esc_html__( 'Payment Plan', 'paymentfor-gateway-for-woocommerce' ) . '</label>
				<select name="paymentfor_paymode" id="paymentfor_paymode">
					<option value="10">' . esc_html__( 'Lump Sum', 'paymentfor-gateway-for-woocommerce' ) . '</option>';
		if ( ! empty( $this->number_of_payments ) ) {
			if ( in_array( '21', $this->number_of_payments, true ) ) {
				$field .= '
					<option value="21">' . esc_html__( 'Bonus Lump Sum', 'paymentfor-gateway-for-woocommerce' ) . '</option>';
			}
			if ( in_array( '31', $this->number_of_payments, true ) ) {
				$field .= '
					<option value="31">' . esc_html__( 'Bonus Combined', 'paymentfor-gateway-for-woocommerce' ) . '</option>';
			}
			if ( in_array( '80', $this->number_of_payments, true ) ) {
				$field .= '
					<option value="80">' . esc_html__( 'Revolving', 'paymentfor-gateway-for-woocommerce' ) . '</option>';
			}
			$installment_options = array( '3', '5', '6', '10', '12', '15', '18', '20', '24' );
			if ( ! empty( array_intersect( $this->number_of_payments, $installment_options ) ) ) {
				$field .= '
					<option value="61">' . esc_html__( 'Installments', 'paymentfor-gateway-for-woocommerce' ) . '</option>
				</select>
			</p>
			<p class="form-row form-row-wide" style="display:none;">
				<label for="paymentfor_incount">' . esc_html__( 'Number of payments', 'paymentfor-gateway-for-woocommerce' ) . '</label>
				<select name="paymentfor_incount" id="paymentfor_incount">';
				foreach ( $this->number_of_payments as $incount ) {
					if ( in_array( $incount, $installment_options, true ) ) {
						$field .= '<option value="' . $incount . '">' . $incount . __( 'times', 'paymentfor-gateway-for-woocommerce' ) . '</option>';
					}
				}
			}
		}
		$field .= '
			</select>
			</p>';

		return $field;
	}

	/**
	 * Outputs scripts.
	 */
	public function payment_scripts() {

		if ( ! is_cart() && ! is_checkout() ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$pay_for_order_raw         = isset( $_GET['pay_for_order'] ) ? $_GET['pay_for_order'] : '';
			$change_payment_method_raw = isset( $_GET['change_payment_method'] ) ? $_GET['change_payment_method'] : '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

			$pay_for_order         = is_array( $pay_for_order_raw ) ? '' : sanitize_text_field( wp_unslash( $pay_for_order_raw ) );
			$change_payment_method = is_array( $change_payment_method_raw ) ? '' : sanitize_text_field( wp_unslash( $change_payment_method_raw ) );

			if ( '' === $pay_for_order && ! is_add_payment_method_page() && '' === $change_payment_method ) {
				return;
			}
		}

		if ( 'yes' !== $this->enabled ) {
			return;
		}

		wp_register_style( 'paymentfor-wc-styles', plugins_url( 'assets/css/paymentfor-wc.css', PAYMENTFOR_WC_PLUGIN_FILE ), array(), PAYMENTFOR_WC_VERSION );
		wp_enqueue_style( 'paymentfor-wc-styles' );

		if ( 'token' === $this->connection_type ) {
			wp_enqueue_script( 'paymentfor_wc_token_script', Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_TOKEN_JS, array(), null, false ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}

		$card_user_id = '';
		if ( $this->card_user_id && is_user_logged_in() ) {
			$card_user_id = get_user_meta( get_current_user_id(), '_paymentfor_card_user_id', true );
		}
		wp_register_script( 'paymentfor_wc_script', plugins_url( 'assets/js/paymentfor-wc-payment.js', PAYMENTFOR_WC_PLUGIN_FILE ), array(), PAYMENTFOR_WC_VERSION, true );
		$script_params                      = array();
		$script_params['connection_type']   = $this->connection_type;
		$script_params['card_user_id']      = $this->card_user_id;
		$script_params['is_user_logged_in'] = is_user_logged_in();
		$script_params['is_card_user']      = ( ! empty( $card_user_id ) );
		$script_params['message']           = array(
			'error_card'  => __( 'Your credit card information is incorrect.', 'paymentfor-gateway-for-woocommerce' ),
			'error_token' => __( 'Your credit card information is incorrect.', 'paymentfor-gateway-for-woocommerce' ),
		);
		wp_localize_script( 'paymentfor_wc_script', 'paymentfor_params', apply_filters( 'paymentfor_wc_script_params', $script_params ) );
		wp_enqueue_script( 'paymentfor_wc_script' );
	}

	/**
	 * Validate the payment fields.
	 *
	 * @since 1.0.7
	 * @return bool
	 */
	public function validate_fields() {

		// EMV 3-D Secure payments with the saved card do not send the email address.
		$select_card = isset( $_POST['paymentfor_select_card'] ) ? sanitize_text_field( wp_unslash( $_POST['paymentfor_select_card'] ) ) : 'new'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by WooCommerce checkout process
		if ( $this->emv3ds && $this->card_user_id && is_user_logged_in() && 'saved' === $select_card && ! empty( get_user_meta( get_current_user_id(), '_paymentfor_card_user_id', true ) ) ) {
			return true;
		}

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
			$sid             = paymentfor_wc_generate_sid( $this->card_prefix, $order_id );
			$items           = $order->get_items();
			$first_item      = reset( $items );
			$item_name1      = ( ! empty( $first_item ) ) ? paymentfor_wc_mb_string_format_sjis( $first_item->get_name(), 50 ) : '';
			$address         = '';
			$billing_country = $order->get_billing_country();

			$user_id_payment = false;
			$select_card     = 'new';
			$card_user_id    = '';
			if ( $this->card_user_id && is_user_logged_in() ) {
				$select_card  = ( isset( $_POST['paymentfor_select_card'] ) ) ? sanitize_text_field( wp_unslash( $_POST['paymentfor_select_card'] ) ) : 'new'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by WooCommerce checkout process
				$card_user_id = get_user_meta( get_current_user_id(), '_paymentfor_card_user_id', true );
				if ( 'saved' === $select_card && ! empty( $card_user_id ) ) {
					$user_id_payment = true;
				}
			}

			// Subscription payment method change with stored card - no actual payment needed.
			$is_subscription_payment_method_change = function_exists( 'wcs_is_subscription' ) && wcs_is_subscription( $order_id );
			if ( $is_subscription_payment_method_change && $user_id_payment ) {

				// Just redirect to subscription page (WooCommerce Subscriptions handles the payment method update).
				$redirect_url = wc_get_endpoint_url( 'view-subscription', $order_id, wc_get_page_permalink( 'myaccount' ) );

				return array(
					'result'   => 'success',
					'redirect' => $redirect_url,
				);
			}

			$params            = array();
			$params['IP']      = $this->ip_code;
			$params['SID']     = $sid;
			$params['N1']      = $item_name1;
			$params['K1']      = $order->get_total();
			$params['FUKA']    = $order_id;
			$params['KAKUTEI'] = $this->card_kakutei;
			$params['STORE']   = '51';
			if ( 'token' === $this->connection_type && ! $user_id_payment ) {
				$params['TOKEN'] = ( isset( $_POST['paymentfor_token_id'] ) ) ? sanitize_text_field( wp_unslash( $_POST['paymentfor_token_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by WooCommerce checkout process
			}
			if ( $this->card_user_id && is_user_logged_in() ) {
				if ( $user_id_payment ) {
					$params['PASS']       = $this->ip_pass;
					$params['IP_USER_ID'] = $card_user_id;
				} else {
					$params['IP_USER_ID'] = ( ! empty( $card_user_id ) ) ? $card_user_id : $this->get_new_card_user_id( get_current_user_id() );
				}
			}
			$params['NAME1'] = paymentfor_wc_mb_string_format_sjis( $order->get_billing_last_name(), 20 );
			$params['NAME2'] = paymentfor_wc_mb_string_format_sjis( $order->get_billing_first_name(), 20 );
			if ( 'JP' === $billing_country ) {
				$billing_yomigana_last_name  = $order->get_meta( '_billing_yomigana_last_name', true );
				$billing_yomigana_first_name = $order->get_meta( '_billing_yomigana_first_name', true );
				if ( $billing_yomigana_last_name && $billing_yomigana_first_name ) {
					$params['KANA1'] = paymentfor_wc_mb_string_format_sjis( $billing_yomigana_last_name, 20 );
					$params['KANA2'] = paymentfor_wc_mb_string_format_sjis( $billing_yomigana_first_name, 20 );
				}
				$state   = $order->get_billing_state();
				$address = WC()->countries->get_states( $billing_country )[ $state ] . $order->get_billing_city() . $order->get_billing_address_1() . $order->get_billing_address_2();
				$address = paymentfor_wc_mb_string_format_sjis( $address );
			}
			$params['TEL'] = substr( str_replace( '-', '', $order->get_billing_phone() ), 0, 11 );
			if ( $address ) {
				$params['YUBIN1'] = substr( str_replace( '-', '', $order->get_billing_postcode() ), 0, 7 );
				$params['ADR1']   = substr( $address, 0, 50 );
				if ( strlen( $address ) > 50 ) {
					$params['ADR2'] = substr( $address, 50, 50 );
				}
			}
			$params['MAIL'] = $order->get_billing_email();

			if ( 'token' === $this->connection_type || $user_id_payment ) {
				if ( empty( $this->number_of_payments ) || ( 1 === count( $this->number_of_payments ) && '1' === $this->number_of_payments[0] ) ) {
					$params['PAYMODE'] = '10';
				} else {
					$paymode = ( isset( $_POST['paymentfor_paymode'] ) ) ? sanitize_text_field( wp_unslash( $_POST['paymentfor_paymode'] ) ) : '10'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by WooCommerce checkout process
					if ( '61' === $paymode && isset( $_POST['paymentfor_incount'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by WooCommerce checkout process
						$params['PAYMODE'] = $paymode;
						$params['INCOUNT'] = sanitize_text_field( wp_unslash( $_POST['paymentfor_incount'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by WooCommerce checkout process
					} else {
						$params['PAYMODE'] = ( '61' === $paymode ) ? '10' : $paymode;
					}
				}
			}

			if ( $this->emv3ds ) {
				$params['BILL_ADDR_COUNTRY'] = paymentfor_wc_alpha_to_numeric( $billing_country );
				if ( 'JP' === $billing_country ) {
					if ( preg_match( '/^JP(\d{2})$/', $order->get_billing_state(), $matches ) ) {
						$params['BILL_ADDR_STATE'] = $matches[1];
					}
					$params['BILL_ADDR_ZIP']  = str_replace( '-', '', $order->get_billing_postcode() );
					$params['BILL_ADDR_CITY'] = paymentfor_wc_mb_string_format_sjis( $order->get_billing_city(), 50 );
					$params['BILL_ADDR_LINE'] = paymentfor_wc_mb_string_format_sjis( $order->get_billing_address_1(), 144 );
				}
				$country_calling_code  = WC()->countries->get_country_calling_code( $billing_country );
				$calling_code_number   = str_replace( '+', '', $country_calling_code );
				$params['TEL_COUNTRY'] = $calling_code_number;
			}

			$needs_redirect = false;
			if ( $user_id_payment ) {
				// ユーザーID決済2回目以降.
				if ( $this->emv3ds ) {
					// EMV3-DS有効なら2回目以降もリダイレクト.
					$needs_redirect = true;
				} else {
					// EMV3-DS無効ならソケット通信.
					$needs_redirect = false;
				}
			} elseif ( $this->emv3ds && 'token' === $this->connection_type ) {
				// トークン型でEMV3-DS有効（初回）.
				$needs_redirect = true;
			} elseif ( 'link' === $this->connection_type ) {
				// リンク型.
				$needs_redirect = true;
			}

			if ( $needs_redirect ) {
				$is_subscription = function_exists( 'wcs_is_subscription' ) && wcs_is_subscription( $order_id );
				if ( ! $is_subscription ) {
					$order->update_status( 'pending', __( 'Awaiting payment gateway response.', 'paymentfor-gateway-for-woocommerce' ) );
				}

				$return_url      = str_replace( 'http://', 'https://', home_url( '/?wc-api=' . Paymentfor_WC_Connection::PAYMENTFOR_CARD_RETURN_WC_API ) );
				$params['OKURL'] = $return_url;
				$params['RT']    = $return_url;

				// The card is regarded as registered only after the payment completion notification is verified.
				if ( $this->card_user_id && is_user_logged_in() && ! $user_id_payment ) {
					$order->update_meta_data( PAYMENTFOR_WC_METAKEY_CUSTOMER, get_current_user_id() );
				} else {
					$order->delete_meta_data( PAYMENTFOR_WC_METAKEY_CUSTOMER );
				}
				$order->update_meta_data( PAYMENTFOR_WC_METAKEY_USER_ID, isset( $params['IP_USER_ID'] ) ? $params['IP_USER_ID'] : '' );
				$order->save();
				paymentfor_wc_set_payment_session( $order_id );

				if ( $user_id_payment && isset( $params['IP_USER_ID'] ) && $this->emv3ds ) {
					// 2回目以降のユーザーID決済 + EMV3-DS.
					if ( $user_id_payment ) {
						// PASS is not stored here. It is added when the redirect page is output.
						$minimal_params = array(
							'IP'         => $params['IP'],
							'SID'        => $params['SID'],
							'IP_USER_ID' => $params['IP_USER_ID'],
							'N1'         => mb_convert_encoding( $params['N1'], 'UTF-8', 'SJIS-win' ), // The browser converts it back to Shift_JIS.
							'K1'         => $params['K1'],
							'FUKA'       => $params['FUKA'],
							'KAKUTEI'    => $params['KAKUTEI'],
							'OKURL'      => $params['OKURL'],
							'RT'         => $params['RT'],
						);
						if ( isset( $params['PAYMODE'] ) ) {
							$minimal_params['PAYMODE'] = $params['PAYMODE'];
						}
						if ( isset( $params['INCOUNT'] ) ) {
							$minimal_params['INCOUNT'] = $params['INCOUNT'];
						}

						WC()->session->set( 'paymentfor_card_redirect_' . $order_id, $minimal_params );
						if ( is_callable( array( WC()->session, 'save_data' ) ) ) {
							WC()->session->save_data();
						}

						$redirect_url = str_replace( 'http://', 'https://', home_url( '/?wc-api=' . Paymentfor_WC_Connection::PAYMENTFOR_CARD_REDIRECT_WC_API . '&order_id=' . $order_id ) );

						// Redirect to the page that posts to the payment page.
						return array(
							'result'   => 'success',
							'redirect' => $redirect_url,
						);
					}
				} else {
					// 初回決済（リンク型 or トークン型 + EMV3-DS）.
					$send_url = Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_URL;
				}

				$encode_params = array( 'N1', 'NAME1', 'NAME2', 'KANA1', 'KANA2', 'ADR1', 'ADR2', 'BILL_ADDR_CITY', 'BILL_ADDR_LINE' );
				foreach ( $encode_params as $key ) {
					if ( isset( $params[ $key ] ) && ! empty( $params[ $key ] ) ) {
						$params[ $key ] = urlencode( $params[ $key ] );
					}
				}

				$redirect_url = add_query_arg( $params, $send_url );

				// Redirect to payment page.
				return array(
					'result'   => 'success',
					'redirect' => $redirect_url,
				);

			} else {
				if ( $user_id_payment ) {
					$send_url = Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_USER_URL;
				} else {
					$send_url = Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_TOKEN_URL;
				}

				$is_notified = false;
				try {
					$p4conn   = new Paymentfor_WC_Connection();
					$response = $p4conn->connection( $params, $send_url );

					if ( ! is_array( $response ) || empty( $response[0] ) ) {
						$message = __( 'Payment processing failed. Please retry.', 'paymentfor-gateway-for-woocommerce' );
						throw new Paymentfor_WC_Exception( wp_json_encode( $response ), $message );
					}
				} catch ( Paymentfor_WC_Exception $e ) {
					// The payment may have been completed by the notification even if the response is not received.
					$is_notified = Paymentfor_WC_Payment_Logger::has_log( $order_id, $sid );
					if ( ! $is_notified ) {
						throw $e;
					}
				}
				if ( ! $is_notified && 'OK' !== $response[0] ) {
					// if ( isset( $response[2] ) && ! empty( $response[2] ) ) {
					// 	$message = $response[2];
					// } else {
					// 	$message = __( 'Payment processing failed. Please retry.', 'paymentfor-gateway-for-woocommerce' );
					// }
					$message = __( 'Your credit card information is incorrect.', 'paymentfor-gateway-for-woocommerce' );
					throw new Paymentfor_WC_Exception( wp_json_encode( $response ), $message );
				}

				if ( $this->card_user_id && is_user_logged_in() && ! $user_id_payment ) {
					$this->save_card_user_id( get_current_user_id(), $params['IP_USER_ID'] );
				}

				if ( ! $is_notified ) {
					if ( $order->get_total() > 0 ) {
						do_action( 'paymentfor_wc_card_process_payment', $response, $order );
						if ( false !== $this->process_response( $response, $order ) ) {
							if ( '1' === $this->card_kakutei ) {
								$order->payment_complete();
							} else {
								$order->update_status( 'processing', __( 'Credit is completed.', 'paymentfor-gateway-for-woocommerce' ) );
							}
						}
					} else {
						$order->payment_complete();
					}
				}

				// Remove cart.
				WC()->cart->empty_cart();

				// Return redirect URL.
				$is_subscription = function_exists( 'wcs_is_subscription' ) && wcs_is_subscription( $order_id );
				if ( $is_subscription ) {
					// Subscription payment method change - redirect to subscription detail page.
					$redirect_url = wc_get_endpoint_url( 'view-subscription', $order_id, wc_get_page_permalink( 'myaccount' ) );
				} else {
					// Normal order - redirect to thank you page.
					$redirect_url = $this->get_return_url( $order );
				}

				return array(
					'result'   => 'success',
					'redirect' => $redirect_url,
				);
			} // phpcs:ignore Squiz.WhiteSpace.ControlStructureSpacing.SpacingAfterOpen

		} catch ( Paymentfor_WC_Exception $e ) {
			wc_add_notice( $e->getLocalizedMessage(), 'error' );
			Paymentfor_WC_Logger::add_log( 'Card Payment Error - Order ID: ' . $order_id . ', Error: ' . $e->getMessage() );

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
	 * Store extra meta data for an order.
	 *
	 * @param array $response The response data.
	 * @param array $order    WC_Order instance.
	 * @return bool False if the payment had already been processed by the notification, true otherwise.
	 */
	public function process_response( $response, $order ) {

		$card_kakutei = $this->card_kakutei;
		if ( 'subscription' === $order->get_created_via() ) {
			$settings = get_option( PAYMENTFOR_WC_SETTINGS_CARD, array() );
			if ( ! empty( $settings['subscription_kakutei'] ) ) {
				$card_kakutei = $settings['subscription_kakutei'];
			} else {
				$card_kakutei = '1';
			}
		}

		$sid      = sanitize_text_field( wp_unslash( $response[1] ) );
		$status   = ( '1' === $card_kakutei ) ? 'capture' : 'authorize';
		$log_data = array(
			'seq'          => '',
			'response'     => $response,
			'status'       => $status,
			'payment_type' => 'card',
			'log_type'     => '',
			'cvs_store'    => '',
		);
		if ( ! Paymentfor_WC_Payment_Logger::add_log_once( $order->get_id(), $sid, $log_data ) ) {
			// The order has already been updated by the notification.
			do_action( 'paymentfor_wc_process_response', $response, $order );

			return false;
		}

		$order->update_meta_data( PAYMENTFOR_WC_METAKEY_SID, $sid );

		if ( '1' === $card_kakutei ) {
			$message = __( 'Payment is completed.', 'paymentfor-gateway-for-woocommerce' );
			$order->payment_complete();
		} else {
			$message = __( 'Credit is completed.', 'paymentfor-gateway-for-woocommerce' );
			$order->update_status( 'processing', $message );
		}
		$order->add_order_note( $message );

		if ( is_callable( array( $order, 'save' ) ) ) {
			$order->save();
		}

		do_action( 'paymentfor_wc_process_response', $response, $order );

		return true;
	}

	/**
	 * Output the page that posts the registered card payment to the payment page.
	 *
	 * @since 1.0.7
	 * @return void
	 */
	public function handle_card_redirect() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only the parameters in the session of the customer are used.
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$session_key = 'paymentfor_card_redirect_' . $order_id;
		$params      = WC()->session->get( $session_key );
		$order       = wc_get_order( $order_id );

		// The parameters can be used only once.
		WC()->session->set( $session_key, null );

		if ( empty( $params ) || ! $order || $this->id !== $order->get_payment_method() || ! $order->has_status( 'pending' ) ) {
			wp_safe_redirect( wc_get_checkout_url() );
			die();
		}

		$params['PASS'] = $this->ip_pass;

		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		?>
		<!DOCTYPE html>
		<html><head><meta charset="UTF-8"><meta name="robots" content="noindex"><title></title></head><body>
		<form id="redirect-form" method="POST" action="<?php echo esc_url( Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_USER_3DS_URL ); ?>" accept-charset="Shift_JIS" style="display:none;">
			<?php foreach ( $params as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
		</form>
		<script>document.getElementById('redirect-form').submit();</script>
		</body></html>
		<?php
		die();
	}

	/**
	 * Get the card user ID to be sent for the customer whose card has not been registered.
	 *
	 * @since 1.0.8
	 * @param int $customer_id Customer ID.
	 * @return string Card user ID (within 16 characters).
	 */
	private function get_new_card_user_id( $customer_id ) {

		// The same ID is used until the card is registered, since the payment may be started more than once.
		$card_user_id = get_user_meta( $customer_id, '_paymentfor_card_user_id_new', true );
		if ( empty( $card_user_id ) ) {
			$card_user_id = substr( $this->card_prefix . bin2hex( random_bytes( 8 ) ), 0, 16 );
			update_user_meta( $customer_id, '_paymentfor_card_user_id_new', $card_user_id );
		}

		return $card_user_id;
	}

	/**
	 * Save the card user ID of the customer whose card has been registered.
	 *
	 * @since 1.0.7
	 * @param int    $customer_id      Customer ID.
	 * @param string $new_card_user_id Card user ID sent with the payment request.
	 * @return void
	 */
	private function save_card_user_id( $customer_id, $new_card_user_id ) {

		$customer_id = absint( $customer_id );
		if ( ! $customer_id ) {
			return;
		}

		$card_user_id = get_user_meta( $customer_id, '_paymentfor_card_user_id', true );
		if ( empty( $card_user_id ) ) {
			if ( empty( $new_card_user_id ) ) {
				// The payment was started before the ID was stored in the order.
				$new_card_user_id = $this->card_prefix . 'uid' . $customer_id;
			}
			update_user_meta( $customer_id, '_paymentfor_card_user_id', $new_card_user_id );
		}
	}

	/**
	 * Handle card payment return from gateway.
	 */
	public function handle_card_return() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- External payment gateway callback, nonce not applicable.
		$order_id = isset( $_GET['FUKA'] ) ? absint( $_GET['FUKA'] ) : 0;

		if ( ! $order_id ) {
			$this->redirect_to_checkout_with_error();
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			$this->redirect_to_checkout_with_error( $order_id );
		}

		if ( PAYMENTFOR_WC_METHOD_CARD !== $order->get_payment_method() ) {
			$this->redirect_to_checkout_with_error( $order_id );
		}

		$url_sid      = isset( $_GET['SID'] ) ? sanitize_text_field( wp_unslash( $_GET['SID'] ) ) : '';
		$error        = isset( $_GET['ERROR'] ) ? sanitize_text_field( wp_unslash( $_GET['ERROR'] ) ) : '';
		$error_code   = isset( $_GET['ERROR_CODE'] ) ? sanitize_text_field( wp_unslash( $_GET['ERROR_CODE'] ) ) : '';
		$error_detail = isset( $_GET['ERROR_DTL'] ) ? sanitize_text_field( wp_unslash( $_GET['ERROR_DTL'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $error || $error_code ) {
			// The return request can be forged, so only a pending order with its own SID is marked as failed, and only by its customer.
			if ( ! $order->has_status( 'pending' ) || ! paymentfor_wc_is_sid_for_order( $url_sid, $this->card_prefix, $order_id ) || ! paymentfor_wc_is_order_customer( $order ) ) {
				$this->redirect_to_checkout_with_error( $order_id );
			}

			$order->update_status( 'failed', __( 'Payment failed at gateway.', 'paymentfor-gateway-for-woocommerce' ) );

			$response_data = array( 'ERROR', $error, $error_code );
			if ( ! empty( $error_detail ) ) {
				$response_data[] = $error_detail;
			}

			$log_data = array(
				'seq'          => '',
				'response'     => $response_data,
				'status'       => 'failed',
				'payment_type' => 'card',
				'log_type'     => 'redirect_failure',
				'cvs_store'    => '',
			);
			Paymentfor_WC_Payment_Logger::add_log( $order_id, $url_sid, $log_data );

			if ( $this->logging ) {
				$log_message = 'Card Payment Error Return - Order ID: ' . $order_id . ', SID: ' . $url_sid;
				if ( ! empty( $error ) ) {
					$log_message .= ', ERROR: ' . $error;
				}
				if ( ! empty( $error_code ) ) {
					$log_message .= ', ERROR_CODE: ' . $error_code;
				}
				if ( ! empty( $error_detail ) ) {
					$log_message .= ', ERROR_DTL: ' . $error_detail;
				}
				Paymentfor_WC_Logger::add_log( $log_message );
			}

			// Redirect to checkout page.
			$this->redirect_to_checkout_with_error( $order_id );

		} else {
			// The order status is updated only by the payment completion notification.
			if ( $this->logging ) {
				$log_message  = 'Card Payment Success Return - Order ID: ' . $order_id . ', SID: ' . $url_sid;
				$log_message .= ', Status: ' . ( ( '1' === $this->card_kakutei ) ? 'capture' : 'authorize' );
				Paymentfor_WC_Logger::add_log( $log_message );
			}

			$is_subscription = function_exists( 'wcs_is_subscription' ) && wcs_is_subscription( $order_id );
			if ( $is_subscription ) {
				// For subscription payment method change, redirect back to the subscription page.
				// WooCommerce Subscriptions will handle the success message display.
				$redirect_url = wc_get_endpoint_url( 'view-subscription', $order_id, wc_get_page_permalink( 'myaccount' ) );
				wp_redirect( $redirect_url );
			} else {
				if ( paymentfor_wc_is_order_customer( $order ) ) {
					WC()->cart->empty_cart();
					$redirect_url = $order->get_checkout_order_received_url();
				} else {
					// The order key is not passed to anyone other than the customer.
					$redirect_url = wc_get_endpoint_url( 'order-received', $order_id, wc_get_checkout_url() );
				}

				// Redirect to order received page.
				wp_redirect( $redirect_url );
			}
			die();
		}
	}

	/**
	 * Redirect to checkout page with error message.
	 *
	 * @param int|null $order_id Order ID (optional).
	 * @return void
	 */
	private function redirect_to_checkout_with_error( $order_id = null ) {

		$order = $order_id ? wc_get_order( $order_id ) : false;
		if ( $order ) {
			$payment_page_url = paymentfor_wc_get_payment_page_url( $order );
			if ( wc_get_checkout_url() !== $payment_page_url ) {
				// The payment was started on the order pay page.
				wc_add_notice( __( 'Your credit card information is incorrect.', 'paymentfor-gateway-for-woocommerce' ), 'error' );
				wp_safe_redirect( $payment_page_url );
				die();
			}
		}

		$checkout_page_id = wc_get_page_id( 'checkout' );
		$is_block         = has_block( 'woocommerce/checkout', $checkout_page_id );
		if ( $is_block ) {
			$redirect_url = add_query_arg(
				array(
					'payment_error' => '1',
					'order_id'      => $order_id ?? '1',
				),
				get_permalink( $checkout_page_id )
			);
			wp_redirect( $redirect_url );
		} else {
			wc_add_notice( __( 'Your credit card information is incorrect.', 'paymentfor-gateway-for-woocommerce' ), 'error' );
			wp_redirect( wc_get_checkout_url() );
		}
		die();
	}

	/**
	 * Handle payment completion notification from payment gateway.
	 *
	 * Processes the result notification sent by the payment gateway after
	 * a credit card payment is completed. Updates the order status and logs
	 * the payment information. Always responds with status code "0" to
	 * acknowledge receipt of the notification.
	 *
	 * @throws Exception If processing cannot continue, acknowledgment is still sent.
	 * @return void
	 */
	public function response_hook_handler() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- External payment gateway callback, nonce not applicable.
		if ( ! isset( $_GET['wc-api'] ) || ( Paymentfor_WC_Connection::PAYMENTFOR_CARD_CALLBACK_WC_API !== $_GET['wc-api'] ) ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		try {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- External payment gateway callback, nonce not applicable.
			$order_id = paymentfor_wc_get_notification_param( 'FUKA', FILTER_SANITIZE_NUMBER_INT );
			if ( ! $order_id ) {
				throw new Exception();
			}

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
			$shonin  = paymentfor_wc_get_notification_param( 'SHONIN' );
			$user_id = paymentfor_wc_get_notification_param( 'IP_USER_ID' );
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			if ( ! $sid ) {
				throw new Exception();
			}

			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				throw new Exception();
			}

			if ( $order->get_payment_method() !== $this->id ) {
				throw new Exception();
			}

			if ( Paymentfor_WC_Payment_Logger::has_log( $order_id, $sid ) ) {
				// Already processed at payment time.
				throw new Exception();
			}

			// An active subscription is rejected by the status check below, so the card for the changed payment method is saved here.
			$is_subscription = function_exists( 'wcs_is_subscription' ) && wcs_is_subscription( $order );
			if ( $is_subscription && paymentfor_wc_is_sid_for_order( $sid, $this->card_prefix, $order_id ) ) {
				$this->save_card_user_id( $order->get_meta( PAYMENTFOR_WC_METAKEY_CUSTOMER, true ), $order->get_meta( PAYMENTFOR_WC_METAKEY_USER_ID, true ) );
			}

			if ( ! $order->has_status( array( 'pending', 'on-hold', 'failed' ) ) ) {
				throw new Exception( 'invalid_status' );
			}

			if ( ! paymentfor_wc_is_sid_for_order( $sid, $this->card_prefix, $order_id ) ) {
				throw new Exception( 'sid_mismatch' );
			}

			if ( ! ctype_digit( (string) $kingaku ) || (int) round( (float) $order->get_total() ) !== (int) $kingaku ) {
				throw new Exception( 'amount_mismatch' );
			}

			// The user ID is compared only when it is returned and the order holds the one sent with the payment request.
			if ( $user_id && $order->meta_exists( PAYMENTFOR_WC_METAKEY_USER_ID ) && $order->get_meta( PAYMENTFOR_WC_METAKEY_USER_ID, true ) !== $user_id ) {
				throw new Exception( 'user_id_mismatch' );
			}

			// The transaction status is obtained from the payment gateway.
			$status = $this->confirm_card_transaction( $sid, $order );
			if ( 'retry' === $status ) {
				// The status could not be obtained. The notification is expected to be sent again.
				Paymentfor_WC_Logger::add_log( 'Card notification deferred - Order ID: ' . absint( $order_id ) . ', Reason: inquiry_failed', 'warning' );
				$this->send_response_code( '9' );
			}
			if ( 'capture' !== $status && 'authorize' !== $status ) {
				throw new Exception( 'not_confirmed' );
			}

			$this->save_card_user_id( $order->get_meta( PAYMENTFOR_WC_METAKEY_CUSTOMER, true ), $order->get_meta( PAYMENTFOR_WC_METAKEY_USER_ID, true ) );

			$response = array(
				'OK',
				$date,
				$time,
				$ip,
				$sid,
				$kingaku,
				$cvs,
				'', // SCODE is not stored.
				$shonin,
				$order_id,
			);

			$log_data = array(
				'seq'          => $seq,
				'response'     => $response,
				'status'       => $status,
				'payment_type' => 'card',
				'log_type'     => 'result_notice',
				'cvs_store'    => '',
			);
			if ( ! Paymentfor_WC_Payment_Logger::add_log_once( $order_id, $sid, $log_data ) ) {
				// Already processed while waiting for the payment gateway.
				throw new Exception();
			}

			$order->update_meta_data( PAYMENTFOR_WC_METAKEY_SID, $sid );
			$order->save();

			// Update order status to processing.
			if ( 'capture' === $status ) {
				$order->payment_complete();
			} else {
				$order->set_status( 'processing' );
				$order->save();
			}
			$order->add_order_note( __( 'Payment completed by payment gateway notification.', 'paymentfor-gateway-for-woocommerce' ) );

			// Response code.
			$this->send_response_code();

		} catch ( Exception $e ) {

			if ( '' !== $e->getMessage() ) {
				Paymentfor_WC_Logger::add_log( 'Card notification rejected - Order ID: ' . absint( $order_id ) . ', Reason: ' . $e->getMessage(), 'warning' );
			}

			// Response code.
			$this->send_response_code();
		}
	}

	/**
	 * Send response code.
	 *
	 * @param string $code Response code. '0' for received, '9' to have the notification sent again.
	 */
	private function send_response_code( $code = '0' ) {

		header( 'Content-Type: text/plain; charset=Shift_JIS' );
		echo ( '9' === $code ) ? "9\r\n" : "0\r\n";
		die();
	}

	/**
	 * Obtain the status of a card transaction from the payment gateway.
	 *
	 * @param string   $sid   Transaction code.
	 * @param WC_Order $order Order object.
	 * @return string 'capture', 'authorize', 'rejected' or 'retry'.
	 */
	private function confirm_card_transaction( $sid, $order ) {

		$total = (int) round( (float) $order->get_total() );

		if ( '1' === $this->card_kakutei ) {

			$captured = $this->inquire_card_transaction( Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_CAPTURE_CHECK_URL, $sid );
			if ( 'OK' === $captured['result'] ) {
				return ( $total === $captured['kingaku'] ) ? 'capture' : 'rejected';
			}
			if ( 'NG' !== $captured['result'] ) {
				return 'retry';
			}

			$authorized = $this->inquire_card_transaction( Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_AUTH_CHECK_URL, $sid );
			if ( 'NG' === $authorized['result'] ) {
				// Status 3 means captured, which differs from the result above.
				return ( '3' === $authorized['status'] ) ? 'retry' : 'rejected';
			}
			if ( 'OK' !== $authorized['result'] ) {
				return 'retry';
			}
			if ( $total !== $authorized['kingaku'] ) {
				return 'rejected';
			}

			// Authorized only. Capture it as configured.
			$capture = $this->inquire_card_transaction( Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_CAPTURE_URL, $sid );
			Paymentfor_WC_Logger::add_log( 'Card capture requested on notification - Order ID: ' . absint( $order->get_id() ) . ', Result: ' . $capture['result'] . ( '' !== $capture['status'] ? ', Status: ' . $capture['status'] : '' ) );
			if ( 'OK' === $capture['result'] ) {
				return ( $total === $capture['kingaku'] ) ? 'capture' : 'rejected';
			}
			if ( 'NG' === $capture['result'] ) {
				// Status 3 means already captured.
				return ( '3' === $capture['status'] ) ? 'capture' : 'rejected';
			}
			return 'retry';
		}

		$authorized = $this->inquire_card_transaction( Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_AUTH_CHECK_URL, $sid );
		if ( 'OK' === $authorized['result'] ) {
			return ( $total === $authorized['kingaku'] ) ? 'authorize' : 'rejected';
		}
		if ( 'NG' !== $authorized['result'] ) {
			return 'retry';
		}
		if ( '3' !== $authorized['status'] ) {
			return 'rejected';
		}

		// Already captured.
		$captured = $this->inquire_card_transaction( Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_CAPTURE_CHECK_URL, $sid );
		if ( 'OK' === $captured['result'] ) {
			return ( $total === $captured['kingaku'] ) ? 'capture' : 'rejected';
		}
		return ( 'NG' === $captured['result'] ) ? 'rejected' : 'retry';
	}

	/**
	 * Send a request with IP and SID to the payment gateway, and parse the result.
	 *
	 * @param string $url Request URL.
	 * @param string $sid Transaction code.
	 * @return array {
	 *     Parsed result.
	 *
	 *     @type string   $result  'OK', 'NG' or 'RETRY'.
	 *     @type int|null $kingaku Amount, set when the result is 'OK'.
	 *     @type string   $status  Status number, set when the result is 'NG' and it is returned.
	 * }
	 */
	private function inquire_card_transaction( $url, $sid ) {

		$inquiry = array(
			'result'  => 'RETRY',
			'kingaku' => null,
			'status'  => '',
		);

		try {
			$p4conn = new Paymentfor_WC_Connection();
			$p4conn->set_connection_timeout( 10 );
			$response = $p4conn->connection(
				array(
					'IP'  => $this->ip_code,
					'SID' => $sid,
				),
				$url
			);
		} catch ( Exception $e ) {
			return $inquiry;
		}

		if ( ! is_array( $response ) || empty( $response[0] ) ) {
			return $inquiry;
		}

		$line = trim( $response[0] );
		if ( 0 === strpos( $line, 'C-CHECK:OK' ) ) {
			// The result is used only when it is for the requested transaction and has an amount.
			if ( preg_match( '/(?<![A-Z_])SID=([0-9A-Za-z]+)/', $line, $sid_matches ) && $sid_matches[1] === $sid && preg_match( '/(?<![A-Z_])KINGAKU=(\d+)/', $line, $kingaku_matches ) ) {
				$inquiry['result']  = 'OK';
				$inquiry['kingaku'] = (int) $kingaku_matches[1];
			}
		} elseif ( 0 === strpos( $line, 'C-CHECK:NG' ) ) {
			$inquiry['result'] = 'NG';
			// The status number is on the first or the second line.
			if ( preg_match( '/STATUS=(\d+)/', $line . ' ' . ( isset( $response[1] ) ? $response[1] : '' ), $status_matches ) ) {
				$inquiry['status'] = $status_matches[1];
			}
		}

		return $inquiry;
	}

	/**
	 * Check if order needs payment to hide payment links for authorized transactions.
	 *
	 * @param bool     $needs_payment  Whether the order needs payment.
	 * @param WC_Order $order          Order object.
	 * @param array    $valid_statuses Valid order statuses for payment.
	 * @return bool Modified needs payment status.
	 */
	public function check_order_needs_payment( $needs_payment, $order, $valid_statuses ) {

		if ( $order->get_payment_method() === $this->id ) {
			$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
			if ( $sid && 'processing' === $order->get_status() ) {
				return false;
			}
		}
		return $needs_payment;
	}

	/**
	 * Set order status.
	 *
	 * @param string   $order_status Order status.
	 * @param int      $order_id     Order ID.
	 * @param WC_Order $order        Order object.
	 * @return string
	 */
	public function payment_complete_order_status( $order_status, $order_id, $order ) {

		if ( 'completed' === $this->order_status ) {
			$card_kakutei = $this->card_kakutei;
			if ( 'subscription' === $order->get_created_via() ) {
				$settings = get_option( PAYMENTFOR_WC_SETTINGS_CARD, array() );
				if ( ! empty( $settings['subscription_kakutei'] ) ) {
					$card_kakutei = $settings['subscription_kakutei'];
				} else {
					$card_kakutei = '1';
				}
			}
			if ( '1' === $card_kakutei ) {
				$only_virtual = false;
				$order_items  = $order->get_items();
				if ( 0 < count( $order_items ) ) {
					$only_virtual = true;
					foreach ( $order->get_items() as $item ) {
						$product = $item->get_product();
						if ( ! $product->is_virtual() ) {
							$only_virtual = false;
							break;
						}
					}
				}
				if ( $only_virtual ) {
					$order_status = 'completed';
				}
			}
		}

		return $order_status;
	}

	/**
	 * Orders actions.
	 *
	 * @param array    $actions Array of actions.
	 * @param WC_Order $order Order instance.
	 * @return array
	 */
	public function payment_complete_order_actions( $actions, $order ) {

		if ( in_array( $order->get_status(), array( 'pending', 'on-hold' ) ) ) {
			unset( $actions['pay'] );
			unset( $actions['cancel'] );
		}
		if ( $order->get_payment_method() === $this->id && 'processing' === $order->get_status() ) {
			$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
			if ( $sid ) {
				unset( $actions['pay'] );
			}
		}

		return $actions;
	}

	/**
	 * Process refund.
	 *
	 * @param  int        $order_id Order ID.
	 * @param  float|null $amount Refund amount.
	 * @param  string     $reason Refund reason.
	 * @return bool|\WP_Error True or false based on success, or a WP_Error object.
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return false;
		}

		if ( $amount != $order->order_total ) {
			$message = __( 'Auto refund must total only.', 'paymentfor-gateway-for-woocommerce' ) . ' ' . __( 'If you need partial refund, please process manually.', 'paymentfor-gateway-for-woocommerce' );
			$order->add_order_note( $message );
			return new WP_Error( 'paymentfor_refund_error', $message );
		}

		$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
		if ( ! $sid ) {
			$order->add_order_note(
				__( 'SID not found.', 'paymentfor-gateway-for-woocommerce' ) . ' ' .
				__( 'WooCommerce order status updated only.', 'paymentfor-gateway-for-woocommerce' )
			);
			return true;
		}

		$status_detail = Paymentfor_WC_Status_Checker::get_detailed_status( $order_id, $sid );
		if ( ! $status_detail['can_refund'] && ! $status_detail['can_cancel'] ) {
			switch ( $status_detail['status'] ) {
				case 'cancelled':
					$order->add_order_note( __( 'This payment has already been cancelled.', 'paymentfor-gateway-for-woocommerce' ) );
					break;
				case 'refunded':
					$order->add_order_note( __( 'This payment has already been refunded.', 'paymentfor-gateway-for-woocommerce' ) );
					break;
				case 'pending':
					$order->add_order_note(
						__( 'This payment has not been completed yet.', 'paymentfor-gateway-for-woocommerce' ) . ' ' .
						__( 'WooCommerce order status updated only.', 'paymentfor-gateway-for-woocommerce' )
					);
					break;
				default:
					$order->add_order_note(
						__( 'This payment cannot be refunded in its current state.', 'paymentfor-gateway-for-woocommerce' ) . ' ' .
						__( 'WooCommerce order status updated only.', 'paymentfor-gateway-for-woocommerce' )
					);
			}
			return true;
		}

		$params         = array();
		$params['IP']   = $this->ip_code;
		$params['PASS'] = $this->ip_pass;
		$params['SID']  = $sid;

		if ( $status_detail['can_refund'] ) {
			$send_url = Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_CANCELLATION_URL;
			$status   = 'refund';
		} else {
			$send_url = Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_REVERSAL_URL;
			$status   = 'cancel';
		}

		$p4conn   = new Paymentfor_WC_Connection();
		$response = $p4conn->connection( $params, $send_url );

		$log_data = array(
			'seq'          => '',
			'response'     => $response,
			'status'       => $status,
			'payment_type' => 'card',
			'log_type'     => '',
			'cvs_store'    => '',
		);
		Paymentfor_WC_Payment_Logger::add_log( $order_id, $sid, $log_data );

		if ( ! is_array( $response ) || empty( $response[0] ) ) {
			$order->add_order_note(
				__( 'Payment gateway refund failed due to communication error.', 'paymentfor-gateway-for-woocommerce' ) . ' ' .
				__( 'WooCommerce refund completed. Please process payment gateway refund manually if needed.', 'paymentfor-gateway-for-woocommerce' )
			);
			return true;
		}

		$result = Paymentfor_WC_Status_Checker::get_result( $response );
		switch ( $result ) {
			case 'OK':
				$order->add_order_note( __( 'Payment gateway refund completed.', 'paymentfor-gateway-for-woocommerce' ) );
				break;
			case 'NG':
				$status_value      = Paymentfor_WC_Status_Checker::get_status_value( $response );
				$already_processed = false;
				$message           = '';
				switch ( $status_value ) {
					case '1':
						$message = __( 'This payment is authorized.', 'paymentfor-gateway-for-woocommerce' );
						break;
					case '2':
						$message           = __( 'This payment has already been cancelled.', 'paymentfor-gateway-for-woocommerce' );
						$already_processed = true;
						break;
					case '3':
						$message = __( 'This payment has already been captured.', 'paymentfor-gateway-for-woocommerce' );
						break;
					case '4':
						$message           = __( 'This payment has already been refunded.', 'paymentfor-gateway-for-woocommerce' );
						$already_processed = true;
						break;
					default:
						$message = __( 'Unknown error occurred.', 'paymentfor-gateway-for-woocommerce' );
				}
				if ( $already_processed ) {
					$order->add_order_note( $message );
				} else {
					$order->add_order_note(
						$message . ' ' .
						__( 'WooCommerce refund completed. Please process payment gateway refund manually if needed.', 'paymentfor-gateway-for-woocommerce' )
					);
				}
				break;
			case 'TO':
				$order->add_order_note( __( 'Payment gateway refund deadline has passed.', 'paymentfor-gateway-for-woocommerce' ) );
				break;
			case 'ERROR':
			default:
				$order->add_order_note( __( 'Payment gateway refund failed.', 'paymentfor-gateway-for-woocommerce' ) );
		}

		return true;
	}

	/**
	 * Handle order status change to refunded.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    Order object.
	 */
	public function handle_order_status_refunded( $order_id, $order ) {

		if ( $order->get_payment_method() !== $this->id ) {
			return;
		}

		$this->handle_payment_status_change( $order );
	}

	/**
	 * Handle order status changes (comprehensive).
	 *
	 * @param int      $order_id   Order ID.
	 * @param string   $old_status Old status.
	 * @param string   $new_status New status.
	 * @param WC_Order $order      Order object.
	 */
	public function handle_order_status_changed( $order_id, $old_status, $new_status, $order ) {

		if ( $order->get_payment_method() !== $this->id ) {
			return;
		}
		if ( 'pending' === $old_status && 'processing' === $new_status ) {
			return;
		}
		if ( 'refunded' === $new_status ) {
			return;
		}

		if ( 'cancelled' === $new_status ) {
			$this->handle_payment_status_change( $order );
		}
	}

	/**
	 * Handle payment status change (common logic for refund/cancel).
	 *
	 * @param WC_Order $order Order object.
	 */
	private function handle_payment_status_change( $order ) {

		$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
		if ( ! $sid ) {
			return;
		}

		$result  = false;
		$message = '';

		$status_detail = Paymentfor_WC_Status_Checker::get_detailed_status( $order->get_id(), $sid );
		if ( $status_detail['can_refund'] ) {
			$result = $this->execute_payment_refund( $order, $sid );
		} elseif ( $status_detail['can_cancel'] ) {
			$result = $this->execute_payment_cancel( $order, $sid );
		} else {
			switch ( $status_detail['status'] ) {
				case 'cancelled':
					$message = __( 'This payment has already been cancelled.', 'paymentfor-gateway-for-woocommerce' );
					break;
				case 'refunded':
					$message = __( 'This payment has already been refunded.', 'paymentfor-gateway-for-woocommerce' );
					break;
				case 'pending':
					$message = __( 'This payment has not been completed yet.', 'paymentfor-gateway-for-woocommerce' ) . ' ' .
						__( 'WooCommerce order status updated only.', 'paymentfor-gateway-for-woocommerce' );
					break;
				default:
					$message = __( 'This payment cannot be refunded in its current state.', 'paymentfor-gateway-for-woocommerce' ) . ' ' .
						__( 'WooCommerce order status updated only.', 'paymentfor-gateway-for-woocommerce' );

			}
		}

		if ( ! empty( $message ) ) {
			$order->add_order_note( $message );
		}
	}

	/**
	 * Execute payment refund API call.
	 *
	 * @param WC_Order $order Order object.
	 * @param string   $sid   Transaction ID.
	 * @return string Status.
	 */
	private function execute_payment_refund( $order, $sid ) {

		$params         = array();
		$params['IP']   = $this->ip_code;
		$params['PASS'] = $this->ip_pass;
		$params['SID']  = $sid;

		$p4conn   = new Paymentfor_WC_Connection();
		$response = $p4conn->connection( $params, Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_CANCELLATION_URL );

		$status  = 'refund';
		$message = '';
		if ( ! is_array( $response ) || empty( $response[0] ) ) {
			$status  = 'error';
			$message = __( 'System error occurred.', 'paymentfor-gateway-for-woocommerce' );
		} else {
			$result = Paymentfor_WC_Status_Checker::get_result( $response );
			switch ( $result ) {
				case 'OK':
					$message = __( 'Payment refund completed successfully.', 'paymentfor-gateway-for-woocommerce' );
					break;
				case 'NG':
					$status       = 'error';
					$status_value = Paymentfor_WC_Status_Checker::get_status_value( $response );
					switch ( $status_value ) {
						case '1':
							$message = __( 'This payment is authorized.', 'paymentfor-gateway-for-woocommerce' );
							break;
						case '2':
							$message = __( 'This payment has already been cancelled.', 'paymentfor-gateway-for-woocommerce' );
							break;
						case '3':
							$message = __( 'This payment has already been captured.', 'paymentfor-gateway-for-woocommerce' );
							break;
						case '4':
							$message = __( 'This payment has already been refunded.', 'paymentfor-gateway-for-woocommerce' );
							break;
						default:
							$message = __( 'Unknown error occurred.', 'paymentfor-gateway-for-woocommerce' );
					}
					break;
				case 'TO':
					$status  = 'error';
					$message = __( 'The deadline for processing has passed.', 'paymentfor-gateway-for-woocommerce' );
					break;
				case 'ERROR':
				default:
					$status  = 'error';
					$message = __( 'Payment cancellation failed.', 'paymentfor-gateway-for-woocommerce' );
					break;
			}
		}

		$log_data = array(
			'seq'          => '',
			'response'     => $response,
			'status'       => $status,
			'payment_type' => 'card',
			'log_type'     => 'status_change',
			'cvs_store'    => '',
		);
		Paymentfor_WC_Payment_Logger::add_log( $order->get_id(), $sid, $log_data );

		if ( ! empty( $message ) ) {
			$order->add_order_note( $message );
		}

		return $status;
	}

	/**
	 * Execute payment cancel API call.
	 *
	 * @param WC_Order $order Order object.
	 * @param string   $sid   Transaction ID.
	 * @return bool Success or failure.
	 */
	private function execute_payment_cancel( $order, $sid ) {

		$params         = array();
		$params['IP']   = $this->ip_code;
		$params['PASS'] = $this->ip_pass;
		$params['SID']  = $sid;

		$p4conn   = new Paymentfor_WC_Connection();
		$response = $p4conn->connection( $params, Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_REVERSAL_URL );

		$status  = 'cancel';
		$message = '';
		if ( ! is_array( $response ) || empty( $response[0] ) ) {
			$status  = 'error';
			$message = __( 'System error occurred.', 'paymentfor-gateway-for-woocommerce' );
		} else {
			$result = Paymentfor_WC_Status_Checker::get_result( $response );
			switch ( $result ) {
				case 'OK':
					$message = __( 'Authorization cancellation completed successfully.', 'paymentfor-gateway-for-woocommerce' );
					break;
				case 'NG':
					$status       = 'error';
					$status_value = Paymentfor_WC_Status_Checker::get_status_value( $response );
					switch ( $status_value ) {
						case '1':
							$message = __( 'This payment is authorized.', 'paymentfor-gateway-for-woocommerce' );
							break;
						case '2':
							$message = __( 'This payment has already been cancelled.', 'paymentfor-gateway-for-woocommerce' );
							break;
						case '3':
							$message = __( 'This payment has already been captured.', 'paymentfor-gateway-for-woocommerce' );
							break;
						case '4':
							$message = __( 'This payment has already been refunded.', 'paymentfor-gateway-for-woocommerce' );
							break;
						default:
							$message = __( 'Unknown error occurred.', 'paymentfor-gateway-for-woocommerce' );
					}
					break;
				case 'TO':
					$status  = 'error';
					$message = __( 'The deadline for processing has passed.', 'paymentfor-gateway-for-woocommerce' );
					break;
				case 'ERROR':
				default:
					$status  = 'error';
					$message = __( 'Payment cancellation failed.', 'paymentfor-gateway-for-woocommerce' );
					break;
			}
		}

		$log_data = array(
			'seq'          => '',
			'response'     => $response,
			'status'       => $status,
			'payment_type' => 'card',
			'log_type'     => 'admin',
			'cvs_store'    => '',
		);
		Paymentfor_WC_Payment_Logger::add_log( $order->get_id(), $sid, $log_data );

		if ( ! empty( $message ) ) {
			$order->add_order_note( $message );
		}

		return $status;
	}
}
