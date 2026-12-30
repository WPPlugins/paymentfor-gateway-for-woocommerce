<?php
/**
 * WC_Gateway_Paymentfor_WC_Subscriptions class.
 *
 * Payment gateway class that extends WC_Gateway_Paymentfor_WC.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WC_Gateway_Paymentfor_WC_Subscriptions class.
 *
 * @since 1.0.0
 */
class WC_Gateway_Paymentfor_WC_Subscriptions extends WC_Gateway_Paymentfor_WC {

	/**
	 * 定期購入決済確定.
	 * [0|1] 与信のみ|即時売上.
	 *
	 * @var string
	 */
	public $subscription_kakutei;

	/**
	 * Constructor for the gateway.
	 */
	public function __construct() {

		parent::__construct();

		$this->subscription_kakutei = $this->get_option( 'subscription_kakutei', '1' );

		if ( class_exists( 'WC_Subscriptions_Order' ) ) {

			$this->supports = array_merge(
				$this->supports,
				array(
					'subscriptions',
					'subscription_suspension',
					'subscription_cancellation',
					'subscription_reactivation',
					'subscription_amount_changes',
					'subscription_date_changes',
					'subscription_payment_method_change',
					'subscription_payment_method_change_customer',
					'subscription_payment_method_change_admin',
				)
			);

			add_action( 'woocommerce_scheduled_subscription_payment_' . $this->id, array( $this, 'scheduled_subscription_payment' ), 10, 2 );
			add_filter( 'wcs_view_subscription_actions', array( $this, 'view_subscription_actions' ), 10, 2 );
			add_filter( 'paymentfor_wc_deletable_carduser', array( $this, 'deletable_carduser' ), 10, 2 );
		}
	}

	/**
	 * Check if order contains subscriptions.
	 *
	 * @param int $order_id Order ID.
	 * @return bool Returns true of order contains subscription.
	 */
	protected function order_contains_subscription( $order_id ) {
		return ( function_exists( 'wcs_order_contains_subscription' ) && ( wcs_order_contains_subscription( $order_id ) || wcs_is_subscription( $order_id ) || wcs_order_contains_renewal( $order_id ) ) );
	}

	/**
	 * Process a scheduled subscription payment.
	 *
	 * @param float    $amount_to_charge The amount to charge.
	 * @param WC_Order $renewal_order A WC_Order object created to record the renewal payment.
	 * @throws Paymentfor_WC_Exception If payment is invalid.
	 */
	public function scheduled_subscription_payment( $amount_to_charge, $renewal_order ) {

		try {
			$order_id     = $renewal_order->get_id();
			$customer_id  = $renewal_order->get_customer_id();
			$card_user_id = get_user_meta( $customer_id, '_paymentfor_card_user_id', true );

			if ( 0 < $customer_id && ! empty( $card_user_id ) ) {
				$sid        = paymentfor_wc_generate_sid( $this->card_prefix, $order_id );
				$items      = $renewal_order->get_items();
				$first_item = reset( $items );
				$item_name1 = ( ! empty( $first_item ) ) ? paymentfor_wc_mb_string_format_sjis( $first_item->get_name(), 50 ) : '';

				$params               = array();
				$params['IP']         = $this->ip_code;
				$params['PASS']       = $this->ip_pass;
				$params['SID']        = $sid;
				$params['IP_USER_ID'] = $card_user_id;
				$params['N1']         = $item_name1;
				$params['K1']         = $amount_to_charge;
				$params['FUKA']       = $order_id;
				$params['KAKUTEI']    = $this->subscription_kakutei;
				$params['PAYMODE']    = '10';

				$send_url = Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_USER_URL;
				try {
					$p4conn   = new Paymentfor_WC_Connection();
					$response = $p4conn->connection( $params, $send_url );

					if ( ! is_array( $response ) || empty( $response[0] ) ) {
						$message = __( 'Subscription payment processing failed.', 'paymentfor-gateway-for-woocommerce' );
						throw new Paymentfor_WC_Exception( wp_json_encode( $response ), $message );
					}
				} catch ( Paymentfor_WC_Exception $e ) {
					// The payment may have been completed by the notification even if the response is not received.
					if ( Paymentfor_WC_Payment_Logger::has_log( $order_id, $sid ) ) {
						return;
					}
					throw $e;
				}
				if ( 'OK' !== $response[0] ) {
					$message = __( 'Subscription payment processing failed.', 'paymentfor-gateway-for-woocommerce' );
					throw new Paymentfor_WC_Exception( wp_json_encode( $response ), $message );
				}

				do_action( 'paymentfor_wc_scheduled_subscription_payment', $response, $renewal_order );
				parent::process_response( $response, $renewal_order );

			} else {
				$message  = __( 'Subscription payment processing failed.', 'paymentfor-gateway-for-woocommerce' );
				$message .= __( 'Card user does not found.', 'paymentfor-gateway-for-woocommerce' );
				throw new Paymentfor_WC_Exception( wp_json_encode( $response ), $message );
			} // phpcs:ignore Squiz.WhiteSpace.ControlStructureSpacing.SpacingAfterOpen

		} catch ( Paymentfor_WC_Exception $e ) {
			Paymentfor_WC_Logger::add_log( 'Payment Subscription Error: ' . $e->getMessage() );
			wc_add_notice( $e->getLocalizedMessage(), 'error' );

			do_action( 'paymentfor_wc_scheduled_subscription_payment_error', $e, $renewal_order );

			$renewal_order->update_status( 'failed' );
		}
	}

	/**
	 * Initialise gateway settings form fields for sunscriptions.
	 */
	public function init_form_fields() {

		parent::init_form_fields();

		$form_fields = array();
		foreach ( $this->form_fields as $key => $field ) {
			if ( 'card_user_id' === $key ) {
				$field['description'] .= '<br />' . __( 'Must be enabled when using subscriptions.', 'paymentfor-gateway-for-woocommerce' );
			}
			$form_fields[ $key ] = $field;
			if ( 'card_kakutei' === $key ) {
				$form_fields['subscription_kakutei'] = array(
					'title'       => __( 'Subscription Payment Auto-Capture', 'paymentfor-gateway-for-woocommerce' ),
					'type'        => 'select',
					'options'     => array(
						'0' => __( 'Authorization Only', 'paymentfor-gateway-for-woocommerce' ),
						'1' => __( 'Immediate Capture', 'paymentfor-gateway-for-woocommerce' ),
					),
					'default'     => '1',
					'description' => __( 'Sets the processing for subscription payments.', 'paymentfor-gateway-for-woocommerce' ) . '<br />' . __( 'Authorization Only requires manual capture later. Immediate Capture completes both authorization and capture when subscription payment is processed.', 'paymentfor-gateway-for-woocommerce' ),
				);
			}
		}
		$this->form_fields = $form_fields;
	}

	/**
	 * Retrieve available actions that a user can perform on the subscription.
	 *
	 * @param array           $actions Actions.
	 * @param WC_Subscription $subscription the subscription details.
	 * @return array
	 */
	public function view_subscription_actions( $actions, $subscription ) {

		if ( array_key_exists( 'resubscribe', $actions ) ) {
			unset( $actions['resubscribe'] );
		}

		return $actions;
	}

	/**
	 * Members with subscription contracts can not deletable.
	 *
	 * @param bool $deletable Is deletable.
	 * @param int  $customer_id The WP user ID.
	 * @return bool
	 */
	public function deletable_carduser( $deletable, $customer_id ) {

		$card_user_id = get_user_meta( $customer_id, '_paymentfor_card_user_id', true );
		if ( 0 < $customer_id && ! empty( $card_user_id ) ) {
			if ( wcs_user_has_subscription( $customer_id, '', 'active' ) ) {
				$deletable = false;
			}
		}

		return $deletable;
	}
}
