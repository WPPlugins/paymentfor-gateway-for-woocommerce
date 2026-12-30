<?php
/**
 * WC_Gateway_Paymentfor_WC_CVS class.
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
 * WC_Gateway_Paymentfor_WC_CVS class.
 *
 * @since 1.0.0
 */
class WC_Gateway_Paymentfor_WC_CVS extends WC_Payment_Gateway {

	/**
	 * 加盟店IPコード.
	 *
	 * @var string
	 */
	public $ip_code;

	/**
	 * 注文番号接頭辞.
	 *
	 * @var string
	 */
	public $cvs_prefix;

	/**
	 * 利用コンビニ.
	 *
	 * @var mixed
	 */
	public $cvs_store;

	/**
	 * 支払期限.
	 *
	 * @var int
	 */
	public $cvs_kigen;

	/**
	 * 手数料.
	 *
	 * @var int
	 */
	public $settlement_fee;

	/**
	 * Processing Email Subject
	 *
	 * @var string
	 */
	public $processing_email_subject;

	/**
	 * Processing Email Heading
	 *
	 * @var string
	 */
	public $processing_email_heading;

	/**
	 * Processing Email Body
	 *
	 * @var string
	 */
	public $processing_email_body;

	/**
	 * Payment limit description
	 *
	 * @var string
	 */
	public $payment_limit_description;

	/**
	 * Order Status.
	 *
	 * @var string
	 */
	public $order_status;

	/**
	 * Constructor for the gateway.
	 */
	public function __construct() {

		$this->id                 = PAYMENTFOR_WC_METHOD_CVS;
		$this->has_fields         = true;
		$this->method_title       = __( 'Convenience Store Online Payment by Paymentfor', 'paymentfor-gateway-for-woocommerce' );
		$this->method_description = __( 'Customers can pay at convenience stores by presenting the payment number displayed at checkout or using in-store terminals.', 'paymentfor-gateway-for-woocommerce' );
		$this->supports           = array(
			'products',
		);

		// Load the form fields.
		$this->init_form_fields();

		// Load the settings.
		$this->init_settings();

		// Define user set variables.
		$this->enabled        = $this->get_option( 'enabled' );
		$this->title          = $this->get_option( 'title' );
		$this->description    = $this->get_option( 'description' );
		$this->ip_code        = $this->get_option( 'ip_code' );
		$this->cvs_prefix     = $this->get_option( 'cvs_prefix', 'pf' );
		$this->cvs_store      = $this->get_option( 'cvs_store', array() );
		$this->cvs_kigen      = $this->get_option( 'cvs_kigen', 14 );
		$this->settlement_fee = 'yes' === $this->get_option( 'settlement_fee' );
		// $this->order_status = $this->get_option( 'order_status', 'processing' );
		$this->payment_limit_description = $this->get_option( 'payment_limit_description', __( 'The payment deadline is 14 days from order completion.', 'paymentfor-gateway-for-woocommerce' ) );
		$this->processing_email_subject  = $this->get_option( 'processing_email_subject', __( 'Convenience Store Payment Confirmation Notice', 'paymentfor-gateway-for-woocommerce' ) );
		$this->processing_email_heading  = $this->get_option( 'processing_email_heading', __( 'We have confirmed payment for your order.', 'paymentfor-gateway-for-woocommerce' ) );
		$this->processing_email_body     = $this->get_option( 'processing_email_body', __( 'Thank you for your payment. We will begin preparing your order for shipment as soon as possible.', 'paymentfor-gateway-for-woocommerce' ) );

		// Hooks.
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_filter( 'woocommerce_generate_paymentfor_multi_checkbox_html', array( $this, 'generate_html_paymentfor_multi_checkbox' ), 10, 4 );
		add_filter( 'woocommerce_generate_paymentfor_cvs_notice_url_html', array( $this, 'generate_html_paymentfor_notice_url' ), 10, 4 );
		add_action( 'woocommerce_thankyou_order_received_text', array( $this, 'thankyou_order_received_text' ), 10, 2 );
		add_action( 'woocommerce_checkout_process', array( $this, 'validate_cvs_phone_number' ) );
		// add_filter( 'woocommerce_payment_complete_order_status', array( $this, 'payment_complete_order_status' ), 10, 3 );
		add_action( 'woocommerce_api_' . Paymentfor_WC_Connection::PAYMENTFOR_CVS_CALLBACK_WC_API, array( $this, 'response_hook_handler' ) );
		add_action( 'woocommerce_api_' . Paymentfor_WC_Connection::PAYMENTFOR_CVS_CAN_CALLBACK_WC_API, array( $this, 'response_cancel_hook_handler' ) );
		add_filter( 'woocommerce_email_subject_customer_processing_order', array( $this, 'change_email_subject' ), 10, 2 );
		add_filter( 'woocommerce_email_heading_customer_processing_order', array( $this, 'change_email_heading' ), 10, 2 );
		add_action( 'woocommerce_email_before_order_table', array( $this, 'change_email_instructions' ), 10, 2 );
		add_action( 'woocommerce_email_after_order_table', array( $this, 'add_cvs_payment_info_to_email' ), 10, 4 );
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
	 * Get CVS store list.
	 *
	 * @return array
	 */
	public static function get_cvs_stores() {
		return array(
			'2'  => __( 'Seven-Eleven', 'paymentfor-gateway-for-woocommerce' ),
			'3'  => __( 'FamilyMart', 'paymentfor-gateway-for-woocommerce' ),
			'5'  => __( 'Lawson / Ministop', 'paymentfor-gateway-for-woocommerce' ),
			'6'  => __( 'Seicomart', 'paymentfor-gateway-for-woocommerce' ),
			'73' => __( 'Daily Yamazaki / Yamazaki Daily', 'paymentfor-gateway-for-woocommerce' ),
		);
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
	 * Save settings.
	 */
	public function process_admin_options() {
		global $current_section;

		if ( $this->id == $current_section ) {
			$saved = parent::process_admin_options();

			if ( 'yes' === $this->get_option( 'enabled' ) ) {
				$ip_code = $this->get_option( 'ip_code' );
				if ( empty( $ip_code ) ) {
					WC_Admin_Settings::add_error( __( 'IP Code is required.', 'paymentfor-gateway-for-woocommerce' ) );
					$saved = false;
				}
				$cvs_prefix = $this->get_option( 'cvs_prefix' );
				if ( ! empty( $cvs_prefix ) ) {
					if ( ! preg_match( '/^[a-zA-Z0-9]{1,3}$/', $cvs_prefix ) ) {
						WC_Admin_Settings::add_error( __( 'Please enter up to 3 alphanumeric characters.', 'paymentfor-gateway-for-woocommerce' ) );
						$saved = false;
					}
				}

				// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce settings form handles nonce verification.
				if ( $this->settlement_fee && isset( $_POST['cvs_amount_from'] ) && isset( $_POST['cvs_amount_to'] ) && isset( $_POST['cvs_fee'] ) ) {
					$cvs_amount_from = isset( $_POST['cvs_amount_from'] ) && is_array( $_POST['cvs_amount_from'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['cvs_amount_from'] ) ) : array();
					$cvs_amount_to   = isset( $_POST['cvs_amount_to'] ) && is_array( $_POST['cvs_amount_to'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['cvs_amount_to'] ) ) : array();
					$cvs_fee         = isset( $_POST['cvs_fee'] ) && is_array( $_POST['cvs_fee'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['cvs_fee'] ) ) : array();
					// phpcs:enable WordPress.Security.NonceVerification.Missing

					$settlement_fees = array();
					foreach ( (array) $cvs_fee as $i => $value ) {
						$settlement_fees[ $i ] = array(
							'amount_from' => $cvs_amount_from[ $i ],
							'amount_to'   => $cvs_amount_to[ $i ],
							'fee'         => $cvs_fee[ $i ],
						);
					}

					update_option( 'paymentfor-wc_cvs_settlement_fees', $settlement_fees );
				}
			}

			return $saved;
		}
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

		$cvs_kigen_options = array();
		for ( $i = 1; $i <= 30; $i++ ) {
			/* translators: %d: Number of days */
			$cvs_kigen_options[ $i ] = sprintf( __( '%d days', 'paymentfor-gateway-for-woocommerce' ), $i );
		}
		$store_items = self::get_cvs_stores();

		$this->form_fields = apply_filters(
			'paymentfor_wc_gateway_cvs_settings',
			array(
				'enabled'                   => array(
					'title'   => __( 'Enable/Disable', 'paymentfor-gateway-for-woocommerce' ),
					'type'    => 'checkbox',
					'label'   => __( 'Enable Convenience Store Online Payment by Paymentfor', 'paymentfor-gateway-for-woocommerce' ),
					'default' => 'no',
				),
				'title'                     => array(
					'title'       => __( 'Title', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'This controls the title which the user sees during checkout.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => __( 'Convenience Store Online Payment', 'paymentfor-gateway-for-woocommerce' ),
					'desc_tip'    => true,
				),
				'description'               => array(
					'title'       => __( 'Description', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'text',
					'desc_tip'    => true,
					'description' => __( 'This controls the description which the user sees during checkout.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => __( 'Pay at a convenience store.', 'paymentfor-gateway-for-woocommerce' ),
				),
				'ip_code'                   => array(
					'title'             => __( 'IP Code', 'paymentfor-gateway-for-woocommerce' ),
					'type'              => 'text',
					'description'       => __( 'IP code issued by Paymentfor (alphanumeric)', 'paymentfor-gateway-for-woocommerce' ),
					'desc_tip'          => true,
					'custom_attributes' => array(
						'required' => 'required',
					),
				),
				'cvs_prefix'                => array(
					'title'       => __( 'Order Number Prefix', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'Add a custom prefix to order numbers. Up to 3 alphanumeric characters.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => 'pf',
				),
				'cvs_store'                 => array(
					'title'             => __( 'Available Convenience Stores', 'paymentfor-gateway-for-woocommerce' ),
					'type'              => 'paymentfor_multi_checkbox',
					'description'       => __( 'Select available convenience stores. Each store requires separate approval and becomes available after approval.', 'paymentfor-gateway-for-woocommerce' ),
					'items'             => $store_items,
					'default'           => '',
					'desc_tip'          => true,
					'sanitize_callback' => array( $this, 'sanitize_cvs_store_field' ),
				),
				'cvs_kigen'                 => array(
					'title'       => __( 'Payment Due Days', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'select',
					'options'     => $cvs_kigen_options,
					'default'     => '14',
					'description' => __( 'Payment deadline for payment at convenience stores.', 'paymentfor-gateway-for-woocommerce' ),
				),
				'settlement_fee'            => array(
					'title'       => __( 'Settlement fee', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'checkbox',
					'label'       => __( 'Set the settlement fee', 'paymentfor-gateway-for-woocommerce' ),
					'desc_tip'    => true,
					'description' => __( 'Add settlement fee to total amount.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => 'no',
				),
				'settlement_fee_table'      => array(
					'type'        => 'hidden',
					'default'     => '',
					'description' => __( 'Please set the settlement fee as a tax-included amount. The settlement fee will be added to the total amount including shipping and tax for convenience store payments.', 'paymentfor-gateway-for-woocommerce' ),
				),
				// 'order_status'              => array(
				// 	'title'       => __( 'Order Status', 'paymentfor-gateway-for-woocommerce' ),
				// 	'type'        => 'select',
				// 	'options'     => array(
				// 		'processing' => __( 'Set to \'Processing\' after payment is received', 'paymentfor-gateway-for-woocommerce' ),
				// 		'completed'  => __( 'Set to \'Completed\' after payment is received', 'paymentfor-gateway-for-woocommerce' ),
				// 	),
				// 	'default'     => 'processing',
				// 	'description' => __( 'If a non-virtual item is purchased, it will be \'Processing\' even if \'Completed\' is selected.', 'paymentfor-gateway-for-woocommerce' ),
				// ),
				'notice_url'                => array(
					'type'        => 'paymentfor_cvs_notice_url',
					'title'       => __( 'Notification Destinations', 'paymentfor-gateway-for-woocommerce' ),
					'desc_tip'    => true,
					'description' => __( 'Notification URLs to be registered with Paymentfor.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => '',
				),
				'payment_limit_description' => array(
					'title'       => __( 'Payment Deadline Description', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'Add payment deadline information to new order emails. Make sure this matches the configured payment deadline days.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => __( 'The payment deadline is 14 days from order completion.', 'paymentfor-gateway-for-woocommerce' ),
				),
				'processing_email_subject'  => array(
					'title'       => __( 'Payment Confirmation Email Subject', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'Subject line for payment confirmation email sent from Paymentfor after customer payment.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => __( 'Convenience Store Payment Confirmation Notice', 'paymentfor-gateway-for-woocommerce' ),
				),
				'processing_email_heading'  => array(
					'title'       => __( 'Payment Confirmation Email Header', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'text',
					'description' => __( 'Header for payment confirmation email sent from Paymentfor after customer payment.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => __( 'We have confirmed payment for your order.', 'paymentfor-gateway-for-woocommerce' ),
				),
				'processing_email_body'     => array(
					'title'       => __( 'Payment Confirmation Email Body', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'textarea',
					'description' => __( 'Body text for payment confirmation email sent from Paymentfor after customer payment.', 'paymentfor-gateway-for-woocommerce' ),
					'default'     => __( 'Thank you for your payment. We will begin preparing your order for shipment as soon as possible.', 'paymentfor-gateway-for-woocommerce' ),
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

		$data       = wp_parse_args( $data, $defaults );
		$url        = home_url( '/' ) . '?wc-api=' . Paymentfor_WC_Connection::PAYMENTFOR_CVS_CALLBACK_WC_API;
		$cancel_url = home_url( '/' ) . '?wc-api=' . Paymentfor_WC_Connection::PAYMENTFOR_CVS_CAN_CALLBACK_WC_API;

		ob_start();
		?>
		<tr>
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo wp_kses_post( $data['title'] ); ?><?php echo $this->get_tooltip_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
			</th>
			<td class="forminp">
				<p><?php esc_html_e( 'Payment Completion (Deposit) Notification URL:', 'paymentfor-gateway-for-woocommerce' ); ?><br><?php echo esc_url( $url ); ?></p>
				<p><?php esc_html_e( 'Cancellation Notification URL:', 'paymentfor-gateway-for-woocommerce' ); ?><br><?php echo esc_url( $cancel_url ); ?></p>
				<p><?php esc_html_e( 'Port: 443', 'paymentfor-gateway-for-woocommerce' ); ?></p>
				<p><?php esc_html_e( 'Method: POST', 'paymentfor-gateway-for-woocommerce' ); ?></p>
			</td>
		</tr>
		<?php

		return ob_get_clean();
	}

	/**
	 * Generates the HTML for the convenience store selection field.
	 *
	 * @param string $html The default HTML output.
	 * @param string $key  The field key.
	 * @param array  $data The field data/configuration.
	 * @param object $api  The API object instance.
	 *
	 * @return string|false The generated HTML or false on failure.
	 */
	public function generate_html_paymentfor_multi_checkbox( $html, $key, $data, $api ) {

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

		ob_start();
		?>
		<tr>
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo wp_kses_post( $data['title'] ); ?><?php echo $this->get_tooltip_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
			</th>
			<td class="forminp">
				<fieldset>
					<legend class="screen-reader-text"><span><?php echo wp_kses_post( $data['title'] ); ?></span>
					</legend>
					<?php foreach ( $data['items'] as $item_key => $item_label ) : ?>
						<label for="<?php echo esc_attr( $field_key . '-' . $item_key ); ?>">
							<input <?php disabled( $data['disabled'], true ); ?>
								class="<?php echo esc_attr( $data['class'] ); ?>" type="checkbox"
								name="<?php echo esc_attr( $field_key . '[]' ); ?>"
								id="<?php echo esc_attr( $field_key . '-' . $item_key ); ?>"
								style="<?php echo esc_attr( $data['css'] ); ?>"
								value="<?php echo esc_attr( $item_key ); ?>"
								<?php checked( in_array( $item_key, (array) $this->get_option( $key, array() ) ), true ); ?>
								<?php echo $this->get_custom_attribute_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> /> <?php echo wp_kses_post( $item_label ); ?>
						</label><br/>
					<?php endforeach; ?>
				</fieldset>
			</td>
		</tr>
		<?php

		return ob_get_clean();
	}

	/**
	 * Sanitizes the convenience store value.
	 *
	 * @param array|string $value The convenience store value(s) to sanitize.
	 * @return array|string|string[] Sanitized convenience store value(s).
	 */
	public function sanitize_cvs_store_field( $value ) {

		if ( is_array( $value ) ) {
			return array_map(
				function ( $row ) {
					$row = is_null( $row ) ? '' : $row;
					return wp_kses_post( trim( stripslashes( $row ) ) );
				},
				$value
			);
		} else {
			$value = is_null( $value ) ? '' : $value;
			return array( wp_kses_post( trim( stripslashes( $value ) ) ) );
		}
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
	 * Render payment form for convenience store payment.
	 */
	public function elements_form() {

		$default_fields = array();
		$fields         = array();
		$cvs_store      = $this->cvs_store;

		$default_fields[ esc_attr( $this->id ) . '-store' ] = '
		<div class="form-row form-row-wide input-form">
			<select id="' . esc_attr( $this->id ) . '-store" name="' . esc_attr( $this->id ) . '_store" >';
		$stores = self::get_cvs_stores();
		foreach ( (array) $cvs_store as $value ) {
			if ( ! isset( $stores[ $value ] ) ) {
				continue;
			}
			$default_fields[ esc_attr( $this->id ) . '-store' ] .= '
				<option value="' . esc_attr( $value ) . '">' . esc_html( $stores[ $value ] ) . '</option>';
		}
		$default_fields[ esc_attr( $this->id ) . '-store' ] .= '
			</select>
		</div>';
		$fields = wp_parse_args( $fields, apply_filters( 'woocommerce_cvs_form_fields', $default_fields, $this->id ) );
		?>
		<fieldset id="<?php echo esc_attr( $this->id ); ?>-form" class="wc-payment-form" style="background:transparent;">
			<?php do_action( 'woocommerce_cvs_form_start', $this->id ); ?>
			<?php
			foreach ( $fields as $field ) {
				echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( $this->settlement_fee ) {
				$cart_totals = WC()->session->get( 'cart_totals' );
				if ( isset( $cart_totals['total'] ) ) {
					$fee = $this->get_settlement_fee( $cart_totals['total'] );
					if ( 0 < $fee ) {
						/* translators: %s: Settlement fee amount */
						echo wp_kses_post( '<div class="paymentfor-wc-cvs-settlement-fee">' . sprintf( __( '* A settlement fee of <strong>%s</strong> will be added at the time of settlement.', 'paymentfor-gateway-for-woocommerce' ), wc_price( $fee ) ) . '</div>' );
					}
				}
			}
			?>
			<div class="paymentfor-wc-errors" role="alert"></div>
			<?php do_action( 'woocommerce_cvs_form_end', $this->id ); ?>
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
			if ( $this->settlement_fee ) {
				// Add settlement fee.
				$fee = $this->get_settlement_fee( $order->get_total() );
				if ( $fee ) {
					$fee_already_added = false;
					$fee_already_added = false;
					foreach ( $order->get_items( 'fee' ) as $item_id => $item ) {
						$fee_name = $item->get_name();
						$fee_meta = $item->get_meta( '_cvs_settlement_fee', true );
						if ( $fee_name === __( 'Settlement fee', 'paymentfor-gateway-for-woocommerce' ) && $fee_meta === $this->id ) {
							$fee_already_added = true;
							break;
						}
					}
					if ( ! $fee_already_added ) {
						$fee      = floatval( $fee );
						$item_fee = new WC_Order_Item_Fee();
						$item_fee->set_amount( $fee );
						$item_fee->set_total( $fee );
						$item_fee->set_tax_status( 'none' );
						$item_fee->set_total_tax( '0' );
						$item_fee->set_name( __( 'Settlement fee', 'paymentfor-gateway-for-woocommerce' ) );
						$item_fee->add_meta_data( '_cvs_settlement_fee', $this->id, true );
						$order->add_item( $item_fee );
						$order->calculate_totals( false );
						$order->save();
					}
				}
			}
			$sid     = paymentfor_wc_generate_sid( $this->cvs_prefix, $order_id );
			$country = $order->get_billing_country();
			$address = '';
			if ( 'JP' === $country ) {
				$state   = $order->get_billing_state();
				$address = WC()->countries->get_states( $country )[ $state ] . $order->get_billing_city() . $order->get_billing_address_1() . $order->get_billing_address_2();
				$address = paymentfor_wc_mb_string_format_sjis( $address );
			}
			$billing_yomigana_last_name  = $order->get_meta( '_billing_yomigana_last_name', true );
			$billing_yomigana_first_name = $order->get_meta( '_billing_yomigana_first_name', true );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce payment processing handles verification internally.
			$store                       = isset( $_POST[ $this->id . '_store' ] ) ? sanitize_key( wp_unslash( $_POST[ $this->id . '_store' ] ) ) : '';
			if ( empty( $store ) ) {
				throw new Paymentfor_WC_Exception( __( 'No convenience store selected for payment.', 'paymentfor-gateway-for-woocommerce' ), __( 'No convenience store selected for payment.', 'paymentfor-gateway-for-woocommerce' ) );
			}
			$stores = self::get_cvs_stores();
			if ( ! isset( $stores[ $store ] ) ) {
				throw new Paymentfor_WC_Exception( __( 'Invalid convenience store selected.', 'paymentfor-gateway-for-woocommerce' ), __( 'Invalid convenience store selected.', 'paymentfor-gateway-for-woocommerce' ) );
			}
			$cvs_store = $this->cvs_store;
			if ( ! in_array( $store, (array) $cvs_store, true ) ) {
				throw new Paymentfor_WC_Exception( __( 'The selected convenience store is currently unavailable.', 'paymentfor-gateway-for-woocommerce' ), __( 'The selected convenience store is currently unavailable.', 'paymentfor-gateway-for-woocommerce' ) );
			}

			$items      = $order->get_items();
			$first_item = reset( $items );
			$item_name1 = ( ! empty( $first_item ) ) ? paymentfor_wc_mb_string_format_sjis( $first_item->get_name(), 50 ) : '';
			$kigen      = new DateTime( wp_date( 'Y-m-d H:i:s' ) );
			$kigen->modify( '+' . $this->cvs_kigen . ' days' );

			$params          = array();
			$params['IP']    = $this->ip_code; // IPコード 10固定 半角英数字.
			$params['SID']   = $sid; // 取引コード 16以内 半角英数字.
			$params['NAME1'] = paymentfor_wc_mb_string_format_sjis( $order->get_billing_last_name(), 20 ); // 購入者漢字氏名(姓） 20以内 漢字可(SJIS).
			$params['NAME2'] = paymentfor_wc_mb_string_format_sjis( $order->get_billing_first_name(), 20 ); // 購入者漢字氏名(名) 20以内 漢字可(SJIS).
			if ( $billing_yomigana_last_name && $billing_yomigana_first_name ) {
				$params['KANA1'] = paymentfor_wc_mb_string_format_sjis( $billing_yomigana_last_name, 20 ); // 購入者カナ氏名(姓) 20以内 漢字可(SJIS).
				$params['KANA2'] = paymentfor_wc_mb_string_format_sjis( $billing_yomigana_first_name, 20 ); // 購入者カナ氏名(名) 20以内 漢字可(SJIS).
			}
			$params['YUBIN1'] = substr( str_replace( '-', '', $order->get_billing_postcode() ), 0, 7 ); // 購入者郵便番号１ 7以下 半角数字 YUBIN2は利用しない.
			// $params['AUTONO'] = '0'; // STORE=6において予約番号を当社で自動発行する機能です。自動発行しない場合は購入者電話番号が予約番号となります。省略時:無効/0:無効/1:有効.
			$params['TEL']    = substr( str_replace( '-', '', $order->get_billing_phone() ), 0, 11 ); // 購入者電話番号 11以下 半角数字.
			if ( $address ) {
				$params['ADR1'] = substr( $address, 0, 50 ); // 購入者住所1 50以内 漢字可(SJIS).
				if ( strlen( $address ) > 50 ) {
					$params['ADR2'] = substr( $address, 50, 50 ); // 購入者住所2 50以内 漢字可(SJIS).
				}
			}
			$params['MAIL']  = $order->get_billing_email(); // 購入者ﾒｰﾙｱﾄﾞﾚｽ 100以内または50以内 文字列長はSTORE=2/73は100byteまで、STORE=3/5/6は50byte.
			$params['FUKA']  = $order_id; // 付加情報.
			$params['STORE'] = $store; // 決済方法 2以内 半角数字.
			$params['N1']    = $item_name1; // 商品名1 50以内 漢字可(SJIS).
			$params['K1']    = $order->get_total(); // 金額1 6以内 半角数字.
			$params['KIGEN'] = $kigen->format( 'Ymd' ); // 支払期限 8固定 半角数字 YYYYMMDD形式で、決済日の当日～60日後までの期間.
			// $params['TAX'] = null; // 内税額 8以内 半角数.

			$p4conn   = new Paymentfor_WC_Connection();
			$response = $p4conn->connection( $params, Paymentfor_WC_Connection::PAYMENTFOR_CVS_URL );
			if ( ! isset( $response[0] ) ) {
				$message = __( 'Payment processing failed. Please retry.', 'paymentfor-gateway-for-woocommerce' );
				throw new Paymentfor_WC_Exception( wp_json_encode( $response ), $message );
			}
			if ( 'OK' !== $response[0] ) {
				if ( isset( $response[2] ) && ! empty( $response[2] ) ) {
					$message = $response[2];
				} else {
					$message = __( 'Payment processing failed. Please retry.', 'paymentfor-gateway-for-woocommerce' );
				}
				throw new Paymentfor_WC_Exception( wp_json_encode( $response ), $message );
			}

			if ( $order->get_total() > 0 ) {
				do_action( 'paymentfor_wc_cvs_process_payment', $response, $order, $store );
				$order->update_meta_data( PAYMENTFOR_WC_METAKEY_CVS_KINGAKU, (string) (int) round( (float) $params['K1'] ) );
				$this->process_response( $response, $order, $store );

			} else {
				$order->payment_complete();
			}
			$order->update_status( 'wc-on-hold' );

			// Remove cart.
			WC()->cart->empty_cart();

			// Return thank you page redirect.
			return array(
				'result'   => 'success',
				'redirect' => $this->get_return_url( $order ),
			);

		} catch ( Paymentfor_WC_Exception $e ) {
			wc_add_notice( $e->getLocalizedMessage(), 'error' );
			Paymentfor_WC_Logger::add_log( 'CVS Payment Error - Order ID: ' . $order_id . ', Error: ' . $e->getMessage() );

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
	 * @param array    $response The response data.
	 * @param WC_Order $order    The order object.
	 * @param string   $store    Selected convenience store .
	 */
	public function process_response( $response, $order, $store ) {

		if ( isset( $response[1] ) ) {
			$order->update_meta_data( PAYMENTFOR_WC_METAKEY_SID, sanitize_text_field( wp_unslash( $response[1] ) ) );
		}
		if ( isset( $response[3] ) ) {
			$order->update_meta_data( PAYMENTFOR_WC_METAKEY_CVS_SHNO, sanitize_text_field( wp_unslash( $response[3] ) ) );
		}
		if ( isset( $response[6] ) ) {
			$order->update_meta_data( PAYMENTFOR_WC_METAKEY_CVS_FURL, sanitize_url( wp_unslash( $response[6] ) ) );
		}

		$log_data = array(
			'seq'          => '',
			'response'     => $response,
			'status'       => 'processing',
			'payment_type' => 'cvs',
			'log_type'     => '',
			'cvs_store'    => sanitize_text_field( wp_unslash( $store ) ),
		);
		Paymentfor_WC_Payment_Logger::add_log(
			$order->get_id(),
			sanitize_text_field( wp_unslash( $response[1] ) ),
			$log_data
		);
		$message = __( 'Convenience store payment application accepted. Awaiting payment.', 'paymentfor-gateway-for-woocommerce' );

		$order->add_order_note( $message );

		if ( is_callable( array( $order, 'save' ) ) ) {
			$order->save();
		}

		// Remove cart.
		WC()->cart->empty_cart();

		do_action( 'paymentfor_wc_process_response', $response, $order );
	}

	/**
	 * Adds CVS payment information to the order email.
	 *
	 * @param WC_Order $order         The order object.
	 * @param bool     $sent_to_admin Whether the email is sent to admin.
	 * @param bool     $plain_text    Whether the email is plain text.
	 * @param WC_Email $email         The email object.
	 * @return void
	 */
	public function add_cvs_payment_info_to_email( $order, $sent_to_admin, $plain_text, $email ) {

		if ( $sent_to_admin ) {
			return;
		}
		if ( $this->id !== $order->get_payment_method() ) {
			return;
		}
		if ( ! ( $email instanceof WC_Email_Customer_On_Hold_Order ) ) {
			return;
		}
		$shno = $order->get_meta( PAYMENTFOR_WC_METAKEY_CVS_SHNO, true );
		$furl = $order->get_meta( PAYMENTFOR_WC_METAKEY_CVS_FURL, true );
		if ( empty( $shno ) && empty( $furl ) ) {
			return;
		}
		if ( $plain_text ) {
			if ( ! empty( $shno ) ) {
				echo esc_html__( 'Payment Number', 'paymentfor-gateway-for-woocommerce' ) . ': ' . esc_html( $shno ) . "\n";
			}
			if ( ! empty( $furl ) ) {
				echo esc_html__( 'Payment Information URL', 'paymentfor-gateway-for-woocommerce' ) . ': ' . esc_url( $furl ) . "\n";
			}
		} else {
			echo '<h2>' . esc_html__( 'Payment Information', 'paymentfor-gateway-for-woocommerce' ) . '</h2>';
			echo '<table><tbody>';
			if ( ! empty( $shno ) ) {
				echo '<tr><th>' . esc_html__( 'Payment Number', 'paymentfor-gateway-for-woocommerce' ) . '</th><td>' . esc_html( $shno ) . '</td></tr>';
			}
			if ( ! empty( $furl ) ) {
				echo '<tr><th>' . esc_html__( 'Payment Information URL', 'paymentfor-gateway-for-woocommerce' ) . '</th><td><a href="' . esc_url( $furl ) . '">' . esc_url( $furl ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * Adds a custom message to the order received (thank you) page.
	 *
	 * @param string              $message The default thank you message.
	 * @param WC_Order|false|null $order   The order object, or false or null if the order cannot be displayed.
	 * @return string The modified thank you message.
	 */
	public function thankyou_order_received_text( $message, $order ) {

		if ( ! $order instanceof WC_Order ) {
			return $message;
		}
		$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
		if ( empty( $sid ) ) {
			return $message;
		}

		$log = Paymentfor_WC_Payment_Logger::get_latest_log( $order->get_id(), $sid );
		if ( ! $log || ! isset( $log->response ) ) {
			return $message;
		}
		if ( 'cvs' !== $log->payment_type ) {
			return $message;
		}
		$response = json_decode( $log->response, true );
		if ( ! isset( $response[6] ) ) {
			return $message;
		}

		return $message . '<br><a href="' . esc_url( $response[6] ) . '" target="_blank" rel="noopener noreferrer">' . __( 'Pay here', 'paymentfor-gateway-for-woocommerce' ) . '</a>';
	}

	/**
	 * Validate phone number for CVS payment.
	 *
	 * @return void
	 */
	public function validate_cvs_phone_number() {

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce checkout form handles nonce verification.
		$payment_method = ( isset( $_POST['payment_method'] ) ) ? sanitize_text_field( wp_unslash( $_POST['payment_method'] ) ) : '';
		if ( $this->id !== $payment_method ) {
			return;
		}

		$phone = sanitize_text_field( isset( $_POST['billing_phone'] ) ? wp_unslash( $_POST['billing_phone'] ) : '' );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( empty( $phone ) ) {
			wc_add_notice(
				__( 'Phone number is required for this payment method.', 'paymentfor-gateway-for-woocommerce' ),
				'error'
			);
		}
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

		return $order_status;
	}

	/**
	 * Get settlement fee.
	 *
	 * @param  string $amount Amount.
	 * @return string $amount Fee amount.
	 */
	public function get_settlement_fee( $amount ) {

		$fee                 = 0;
		$cvs_settlement_fees = get_option( 'paymentfor-wc_cvs_settlement_fees', array() );
		foreach ( $cvs_settlement_fees as $fees ) {
			if ( (float) $fees['amount_from'] <= (float) $amount ) {
				$fee = (int) $fees['fee'];
				if ( empty( $fees['amount_to'] ) || (float) $amount <= (float) $fees['amount_to'] ) {
					break;
				} else {
					$fee = 0;
				}
			}
		}

		return $fee;
	}

	/**
	 * Response handler.
	 *
	 * @throws Exception If processing cannot continue, acknowledgment is still sent.
	 */
	public function response_hook_handler() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- External payment gateway callback, nonce not applicable.
		if ( ! isset( $_GET['wc-api'] ) || ( Paymentfor_WC_Connection::PAYMENTFOR_CVS_CALLBACK_WC_API !== $_GET['wc-api'] ) ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		try {
			global $wpdb;

			if ( ! paymentfor_wc_is_notification_ip() ) {
				throw new Exception( 'invalid_source' );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- External payment gateway callback, nonce not applicable.
			$seq     = paymentfor_wc_get_notification_param( 'SEQ', FILTER_SANITIZE_NUMBER_INT );
			$date    = paymentfor_wc_get_notification_param( 'DATE' );
			$time    = paymentfor_wc_get_notification_param( 'TIME' );
			$ip      = paymentfor_wc_get_notification_param( 'IP' );
			$sid     = paymentfor_wc_get_notification_param( 'SID' );
			$kingaku = paymentfor_wc_get_notification_param( 'KINGAKU' );
			$fuka    = paymentfor_wc_get_notification_param( 'FUKA' );
			// phpcs:enable WordPress.Security.NonceVerification.Missing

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
			if ( 'on-hold' !== $order->get_status() ) {
				throw new Exception();
			}
			// The amount is compared with the one sent with the application, since the order total may be changed afterwards.
			$applied_amount = $order->get_meta( PAYMENTFOR_WC_METAKEY_CVS_KINGAKU, true );
			if ( '' !== $applied_amount && $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true ) === $sid ) {
				if ( ! ctype_digit( (string) $kingaku ) || (int) $applied_amount !== (int) $kingaku ) {
					throw new Exception( 'amount_mismatch' );
				}
			}

			$response = array(
				'OK',
				$seq,
				$date,
				$time,
				$ip,
				$sid,
				$kingaku,
				$fuka,
			);

			$log_data = array(
				'seq'          => $seq,
				'response'     => $response,
				'status'       => 'completed',
				'payment_type' => 'cvs',
				'log_type'     => '',
				'cvs_store'    => $log->cvs_store,
			);
			if ( ! Paymentfor_WC_Payment_Logger::add_log_once( $log->order_id, $sid, $log_data, $seq ) ) {
				// Already processed by the same notification.
				throw new Exception();
			}

			$order->add_order_note( __( 'Payment is completed.', 'paymentfor-gateway-for-woocommerce' ) );
			$order->update_status( 'wc-processing' );

			// Response code.
			$this->send_response_code();

		} catch ( Exception $e ) {

			if ( '' !== $e->getMessage() ) {
				$order_id = ( isset( $order ) && $order ) ? $order->get_id() : 0;
				Paymentfor_WC_Logger::add_log( 'CVS notification rejected - Order ID: ' . absint( $order_id ) . ', Reason: ' . $e->getMessage(), 'warning' );
			}

			// Response code.
			$this->send_response_code();
		}
	}

	/**
	 * Response handler.
	 *
	 * @throws Exception If processing cannot continue, acknowledgment is still sent.
	 */
	public function response_cancel_hook_handler() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- External payment gateway callback, nonce not applicable.
		if ( ! isset( $_GET['wc-api'] ) || ( Paymentfor_WC_Connection::PAYMENTFOR_CVS_CAN_CALLBACK_WC_API !== $_GET['wc-api'] ) ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		try {
			global $wpdb;

			if ( ! paymentfor_wc_is_notification_ip() ) {
				throw new Exception( 'invalid_source' );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- External payment gateway callback, nonce not applicable.
			$seq     = paymentfor_wc_get_notification_param( 'SEQ', FILTER_SANITIZE_NUMBER_INT );
			$date    = paymentfor_wc_get_notification_param( 'DATE' );
			$ip      = paymentfor_wc_get_notification_param( 'IP' );
			$sid     = paymentfor_wc_get_notification_param( 'SID' );
			$kingaku = paymentfor_wc_get_notification_param( 'KINGAKU' );
			$fuka    = paymentfor_wc_get_notification_param( 'FUKA' );
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query is required for custom table
			$last_log = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}paymentfor_wc_log WHERE sid = %s ORDER BY log_id DESC LIMIT 1",
					$sid
				)
			);
			if ( ! $last_log ) {
				throw new Exception();
			}
			if ( 'cancel' === $last_log->status ) {
				throw new Exception();
			}
			$order = wc_get_order( $last_log->order_id );
			if ( ! $order || $this->id !== $order->get_payment_method() ) {
				throw new Exception( 'invalid_method' );
			}
			// The IP code is returned only when the notification is set up to include it.
			if ( $ip && 0 !== strcasecmp( $ip, $this->ip_code ) ) {
				throw new Exception( 'ip_code_mismatch' );
			}

			$response = array(
				'OK',
				$seq,
				$date,
				$ip,
				$sid,
				$kingaku,
				$fuka,
			);

			$log_data = array(
				'seq'          => $seq,
				'response'     => $response,
				'status'       => 'cancel',
				'payment_type' => 'cvs',
				'log_type'     => '',
				'cvs_store'    => $last_log->cvs_store,
			);
			Paymentfor_WC_Payment_Logger::add_log(
				$last_log->order_id,
				$sid,
				$log_data
			);

			if ( 'completed' === $last_log->status ) {
				$message = __( 'Payment has been cancelled', 'paymentfor-gateway-for-woocommerce' );
				if ( $order->has_status( 'processing' ) ) {
					$order->update_status( 'on-hold', $message );
				} else {
					$order->add_order_note( $message );
				}
			}

			// Response code.
			$this->send_response_code();

		} catch ( Exception $e ) {

			if ( '' !== $e->getMessage() ) {
				$order_id = ( isset( $order ) && $order ) ? $order->get_id() : 0;
				Paymentfor_WC_Logger::add_log( 'CVS cancel notification rejected - Order ID: ' . absint( $order_id ) . ', Reason: ' . $e->getMessage(), 'warning' );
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
	 * Modifies the email subject line for payment completion notification.
	 *
	 * @param string   $subject The default email subject.
	 * @param WC_Order $order   The order object.
	 *
	 * @return string The modified email subject.
	 */
	public function change_email_subject( $subject, $order ) {

		$payment_method = $order->get_payment_method();
		$status         = $order->get_status();
		if ( $this->id === $payment_method && 'processing' === $status ) {
			$subject = $this->processing_email_subject;
		}

		return $subject;
	}

	/**
	 * Modifies the email heading for payment completion notification.
	 *
	 * @param string   $heading The default email heading.
	 * @param WC_Order $order   The order object.
	 *
	 * @return string The modified email heading.
	 */
	public function change_email_heading( $heading, $order ) {

		$payment_method = $order->get_payment_method();
		$status         = $order->get_status();
		if ( $this->id === $payment_method && 'processing' === $status ) {
			$heading = $this->processing_email_heading;
		}

		return $heading;
	}

	/**
	 * Adds custom instructions to the payment completion email body.
	 *
	 * @param WC_Order $order         The order object.
	 * @param bool     $sent_to_admin Whether the email is being sent to admin.
	 *
	 * @return void
	 */
	public function change_email_instructions( $order, $sent_to_admin ) {

		$payment_method = $order->get_payment_method();
		$status         = $order->get_status();
		if ( $this->id === $payment_method && 'processing' === $status ) {
			echo esc_html( $this->processing_email_body );
		}
	}
}
