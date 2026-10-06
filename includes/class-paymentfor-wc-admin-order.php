<?php
/**
 * Paymentfor_WC_Admin_Order class.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Paymentfor_WC_Admin_Order class.
 *
 * @since 1.0.0
 */
class Paymentfor_WC_Admin_Order {

	/**
	 * Constructor.
	 */
	public function __construct() {

		add_filter( 'manage_shop_order_posts_columns', array( $this, 'define_columns' ), 20 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'define_columns' ), 20 ); // HPOS.
		add_filter( 'manage_shop_order_posts_custom_column', array( $this, 'render_columns' ), 20, 2 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_columns' ), 20, 2 ); // HPOS.

		add_action( 'add_meta_boxes', array( $this, 'meta_box' ), 10, 2 );
		add_action( 'wp_ajax_paymentfor_wc_settlement_actions', array( $this, 'ajax_handler' ) );
		add_action( 'admin_print_footer_scripts', array( $this, 'settlement_scripts' ) );
	}

	/**
	 * Render columm: paymentfor-wc_status.
	 *
	 * @param  array $columns Existing columns.
	 * @return array
	 */
	public function define_columns( $columns ) {

		$columns['paymentfor-wc_status'] = __( 'Payment Status', 'paymentfor-gateway-for-woocommerce' ) . '<br />' . __( '(Paymentfor)', 'paymentfor-gateway-for-woocommerce' );

		return $columns;
	}

	/**
	 * Render columm: paymentfor-wc_status.
	 *
	 * @param string       $column Column name to render.
	 * @param int|WC_Order $post_or_order_object  Post ID or WC_Order being shown.
	 */
	public function render_columns( $column, $post_or_order_object ) {

		if ( 'paymentfor-wc_status' !== $column ) {
			return;
		}
		if ( $post_or_order_object instanceof WC_order ) {
			$order = $post_or_order_object;
		} else {
			$order = wc_get_order( $post_or_order_object );
		}
		if ( ! is_object( $order ) ) {
			return;
		}

		$order_id = $order->get_id();
		$sid      = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
		if ( ! $sid ) {
			return;
		}
		$log = Paymentfor_WC_Payment_Logger::get_latest_log( $order_id, $sid );
		if ( ! $log ) {
			return;
		}

		$class = '';
		$label = '';

		switch ( $log->payment_type ) {
			/* Card */
			case 'card':
				switch ( $log->status ) {
					case 'authorize':
						$class = 'card-authorize';
						$label = $this->status_label( $log->status );
						break;
					case 'capture':
						$class = 'card-capture';
						$label = $this->status_label( $log->status );
						break;
					case 'cancel':
					case 'refund':
						$class = 'card-cancel';
						$label = $this->status_label( $log->status );
						break;
					case 'error':
						$status = '';
						$logs   = Paymentfor_WC_Payment_Logger::get_log( $order_id, $sid );
						foreach ( $logs as $log ) {
							if ( 'authorize' === $log->status || 'capture' === $log->status || 'cancel' === $log->status ) {
								$status = $log->status;
								break;
							}
						}
						if ( ! empty( $status ) ) {
							$class = 'card-' . $status;
							$label = $this->status_label( $status );
						}
						break;
					default:
						$label = __( 'Pending payment', 'paymentfor-gateway-for-woocommerce' );
						break;
				}
				break;
			/* CVS */
			case 'cvs':
				switch ( $log->status ) {
					case 'cancel':
						$class = 'cvs-del';
						$label = __( 'Canceled', 'paymentfor-gateway-for-woocommerce' );
						break;
					case 'completed':
						$class = 'cvs-paid';
						$label = __( 'Completed', 'paymentfor-gateway-for-woocommerce' );
						break;
					default:
						$label = __( 'Pending payment', 'paymentfor-gateway-for-woocommerce' );
						break;
				}
				break;
			/* PayPay */
			case 'paypay':
				switch ( $log->status ) {
					case 'processing':
						$class = 'paypay-processing';
						$label = __( 'Processing', 'paymentfor-gateway-for-woocommerce' );
						break;
					case 'completed':
						$class = 'paypay-paid';
						$label = __( 'Completed', 'paymentfor-gateway-for-woocommerce' );
						break;
					case 'cancel':
						$class = 'paypay-del';
						$label = __( 'Canceled', 'paymentfor-gateway-for-woocommerce' );
						break;
					default:
						$label = __( 'Pending payment', 'paymentfor-gateway-for-woocommerce' );
						break;
				}
				break;
		}

		printf( '<mark class="order-paymentfor-wc-status %s"><span>%s</span></mark>', esc_attr( sanitize_html_class( $class ) ), esc_html( $label ) );
	}

	/**
	 * Settlement actions metabox.
	 *
	 * @param string  $post_type The current post type.
	 * @param WP_Post $post      The current post object.
	 */
	public function meta_box( $post_type, $post ) {

		if ( 'shop_order' !== $post_type && wc_get_page_screen_id( 'shop-order' ) !== $post_type ) {
			return;
		}

		$order = wc_get_order( $post );
		if ( ! $order ) {
			return;
		}

		$payment_method = $order->get_payment_method();
		switch ( $payment_method ) {
			case PAYMENTFOR_WC_METHOD_CARD:
			case PAYMENTFOR_WC_METHOD_CVS:
			case PAYMENTFOR_WC_METHOD_PAYPAY:
				$screen = class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) && wc_get_container()->get( CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
					? wc_get_page_screen_id( 'shop-order' )
					: 'shop_order';
				$label  = __( 'Paymentfor', 'paymentfor-gateway-for-woocommerce' );
				add_meta_box( 'paymentfor-wc-settlement-actions', $label, array( $this, 'settlement_actions_box' ), $screen, 'side' );
				break;
			default:
				return; // 他の決済方法は処理しない.
		}
	}

	/**
	 * Settlement actions metabox content.
	 *
	 * @param int|WC_Order $post_or_order_object Post ID or WC_Order being shown.
	 */
	public function settlement_actions_box( $post_or_order_object ) {

		$order = ( $post_or_order_object instanceof WP_Post ) ? wc_get_order( $post_or_order_object->ID ) : $post_or_order_object;
		if ( empty( $order ) ) {
			return;
		}

		$order_id = $order->get_id();
		$sid      = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );

		$payment_method = $order->get_payment_method();
		?>
		<div id="paymentfor-wc-settlement-latest">
			<?php
			if ( PAYMENTFOR_WC_METHOD_CARD === $payment_method ) {
				$this->settlement_actions_box_card( $order, $sid );
			} elseif ( PAYMENTFOR_WC_METHOD_CVS === $payment_method ) {
				$this->settlement_actions_box_cvs( $order, $sid );
			} elseif ( PAYMENTFOR_WC_METHOD_PAYPAY === $payment_method ) {
				$this->settlement_actions_box_paypay( $order, $sid );
			} else {
				return;
			}
			?>
		</div>
		<p id="paymentfor-wc-settlement-latest-button">
			<input type="button" class="button paymentfor-wc-settlement-info" id="paymentfor-wc-<?php echo esc_attr( $order_id ); ?>-<?php echo esc_attr( $sid ); ?>"
				data-sid="<?php echo esc_attr( $sid ); ?>"
				value="<?php echo esc_attr__( 'Payment Info', 'paymentfor-gateway-for-woocommerce' ); ?>"/>
		</p>
		<?php
	}

	/**
	 * Settlement actions metabox content for Card.
	 *
	 * @param WC_Order $order Order instance.
	 * @param string   $sid   SID.
	 */
	private function settlement_actions_box_card( $order, $sid ) {

		$logs = Paymentfor_WC_Payment_Logger::get_log( $order->get_id(), $sid );
		if ( ! is_array( $logs ) || empty( $logs ) ) {
			return;
		}

		$payment_date = '';
		$status       = '';
		foreach ( $logs as $log ) {
			if ( 'authorize' === $log->status || 'capture' === $log->status || 'cancel' === $log->status || 'refund' === $log->status ) {
				$payment_date = $log->timestamp;
				$status       = $this->status_label( $log->status );
				break;
			}
		}
		?>
		<table>
			<tbody>
			<tr>
				<th><?php esc_html_e( 'Payment Method', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><?php echo esc_attr( $order->get_payment_method_title() ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Payment Date', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><span id="paymentfor-wc-settlement-date"><?php echo esc_attr( $payment_date ); ?></span></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'SID', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><?php echo esc_attr( $sid ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Status', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><span id="paymentfor-wc-settlement-status"><?php echo esc_attr( $status ); ?></span></td>
			</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Settlement actions metabox content for CVS.
	 *
	 * @param WC_Order $order Order instance.
	 * @param string   $sid   SID.
	 */
	private function settlement_actions_box_cvs( $order, $sid ) {

		$logs = Paymentfor_WC_Payment_Logger::get_log( $order->get_id(), $sid );
		if ( ! is_array( $logs ) || empty( $logs ) ) {
			return;
		}

		$first_log  = $logs[ count( $logs ) - 1 ];
		$store      = $first_log->cvs_store ?? '';
		$stores     = WC_Gateway_Paymentfor_WC_CVS::get_cvs_stores();
		$store_name = $stores[ $store ] ?? '';
		$limit_date = '';
		if ( $first_log ) {
			$response = json_decode( $first_log->response, true );
			if ( is_array( $response ) && isset( $response[4] ) ) {
				$limit_date = $response[4];
			}
		}

		$payment_date = '';
		$status       = '';

		foreach ( $logs as $log ) {
			if ( 'processing' === $log->status || 'completed' === $log->status || 'cancel' === $log->status ) {
				$payment_date = $log->timestamp;
				$status       = $this->status_label( $log->status );
				break;
			}
		}
		?>
		<table>
			<tbody>
			<tr>
				<th><?php esc_html_e( 'Payment Method', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><?php echo esc_attr( $order->get_payment_method_title() ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Payment Date', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><?php echo esc_attr( $payment_date ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'SID', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><?php echo esc_attr( $sid ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Status', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><?php echo esc_attr( $status ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Payment Convenience Store', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><?php echo esc_attr( $store_name ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Payment Deadline', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><?php echo esc_attr( $limit_date ); ?></td>
			</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Settlement actions metabox content for PayPay.
	 *
	 * @param WC_Order $order Order instance.
	 * @param string   $sid   SID.
	 */
	private function settlement_actions_box_paypay( $order, $sid ) {

		$logs = Paymentfor_WC_Payment_Logger::get_log( $order->get_id(), $sid );
		if ( ! is_array( $logs ) || empty( $logs ) ) {
			return;
		}

		$payment_date = '';
		$status       = '';

		foreach ( $logs as $log ) {
			if ( 'processing' === $log->status || 'completed' === $log->status || 'cancel' === $log->status ) {
				$payment_date = $log->timestamp;
				$status       = $this->status_label( $log->status );
				break;
			}
		}
		?>
		<table>
			<tbody>
			<tr>
				<th><?php esc_html_e( 'Payment Method', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><?php echo esc_attr( $order->get_payment_method_title() ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Payment Date', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><?php echo esc_attr( $payment_date ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'SID', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><?php echo esc_attr( $sid ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Status', 'paymentfor-gateway-for-woocommerce' ); ?>:</th>
				<td><?php echo esc_attr( $status ); ?></td>
			</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Get status label.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	private function status_label( $status ) {

		$label = '';
		switch ( $status ) {
			case 'authorize':
				$label = __( 'Authorization', 'paymentfor-gateway-for-woocommerce' );
				break;
			case 'capture':
				$label = __( 'Capture', 'paymentfor-gateway-for-woocommerce' );
				break;
			case 'cancel':
			case 'refund':
				$label = __( 'Canceled', 'paymentfor-gateway-for-woocommerce' );
				break;
			case 'processing':
				$label = __( 'Processing', 'paymentfor-gateway-for-woocommerce' );
				break;
			case 'completed':
				$label = __( 'Completed', 'paymentfor-gateway-for-woocommerce' );
				break;
			case 'error':
				$label = __( 'Error', 'paymentfor-gateway-for-woocommerce' );
				break;
		}
		return $label;
	}

	/**
	 * Settlement actions history.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $sid      SID.
	 * @return string
	 */
	private function settlement_history( $order_id, $sid ) {

		$history = '';
		$logs    = Paymentfor_WC_Payment_Logger::get_log( $order_id, $sid );
		if ( $logs ) {
			$num     = count( $logs );
			$history = '<table class="paymentfor-wc-settlement-history">
				<thead class="paymentfor-wc-settlement-history-head">
					<tr><th></th><th>' . esc_html__( 'Processing Date', 'paymentfor-gateway-for-woocommerce' ) . '</th><th>' . esc_html__( 'Status', 'paymentfor-gateway-for-woocommerce' ) . '</th><th>' . esc_html__( 'Result', 'paymentfor-gateway-for-woocommerce' ) . '</th></tr>
				</thead>
				<tbody class="paymentfor-wc-settlement-history-body">';
			foreach ( (array) $logs as $log ) {
				$result   = Paymentfor_WC_Status_Checker::get_result( $log->response );
				$class    = ( 'NG' === $result || 'ERROR' === $result ) ? ' error' : '';
				$history .= '<tr>
					<td class="num">' . esc_html( $num ) . '</td>
					<td class="datetime">' . esc_html( $log->timestamp ) . '</td>
					<td class="status">' . esc_html( $log->status ) . '</td>
					<td class="result' . esc_attr( $class ) . '">' . esc_html( $result ) . '</td>
				</tr>';
				$num--;
			}
			$history .= '</tbody>
				</table>';
		}

		return $history;
	}

	/**
	 * Ajax handler that performs settlement actions.
	 */
	public function ajax_handler() {

		check_ajax_referer( 'paymentfor-wc-settlement_actions', 'security' );

		if ( ! ( current_user_can( 'editor' ) || current_user_can( 'administrator' ) || current_user_can( 'shop_manager' ) || current_user_can( 'edit_shop_orders' ) ) ) {
			wp_die( 'You do not have sufficient permissions to perform this action.', 403 );
		}

		$mode = isset( $_POST['mode'] ) ? sanitize_text_field( wp_unslash( $_POST['mode'] ) ) : '';
		$data = array();

		switch ( $mode ) {
			/* Card - Information */
			case 'card_info':
				$order_id = isset( $_POST['order_id'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) ) : 0;
				$order    = wc_get_order( $order_id );
				if ( ! $order ) {
					wp_send_json_error( __( 'Order not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
				if ( ! $sid ) {
					wp_send_json_error( __( 'SID not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$logs = Paymentfor_WC_Payment_Logger::get_log( $order_id, $sid );
				if ( ! is_array( $logs ) || empty( $logs ) ) {
					wp_send_json_error( __( 'Payment log not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}

				$status_detail = Paymentfor_WC_Status_Checker::get_detailed_status( $order_id, $sid );

				$res  = '<div class="paymentfor-wc-settlement-status-info">';
				$res .= '<p><strong>' . __( 'Current Status:', 'paymentfor-gateway-for-woocommerce' ) . '</strong> ';
				switch ( $status_detail['status'] ) {
					case 'authorized':
						$res .= __( 'Authorized (Payment Reserved)', 'paymentfor-gateway-for-woocommerce' );
						break;
					case 'captured':
						$res .= __( 'Captured (Payment Completed)', 'paymentfor-gateway-for-woocommerce' );
						break;
					case 'cancelled':
						$res .= __( 'Cancelled (Authorization Cancelled)', 'paymentfor-gateway-for-woocommerce' );
						break;
					case 'refunded':
						$res .= __( 'Refunded (Sales Cancelled)', 'paymentfor-gateway-for-woocommerce' );
						break;
					case 'pending':
						$res .= __( 'Pending (Payment Not Completed)', 'paymentfor-gateway-for-woocommerce' );
						break;
					default:
						$res .= __( 'Unknown', 'paymentfor-gateway-for-woocommerce' );
				}
				$res .= '</p></div>';

				if ( $status_detail['can_capture'] || $status_detail['can_cancel'] || $status_detail['can_refund'] ) {
					$res .= '<div class="paymentfor-wc-settlement-admin-button">';
					if ( $status_detail['can_capture'] ) {
						$res .= '<input type="button" id="paymentfor-wc-card-capture-button" class="button button-primary" value="' . esc_attr__( 'Capture Payment', 'paymentfor-gateway-for-woocommerce' ) . '" />';
					}
					if ( $status_detail['can_cancel'] ) {
						$res .= '<input type="button" id="paymentfor-wc-card-cancel-button" class="button" value="' . esc_attr__( 'Cancel Authorization', 'paymentfor-gateway-for-woocommerce' ) . '" />';
					}
					if ( $status_detail['can_refund'] ) {
						$res .= '<input type="button" id="paymentfor-wc-card-refund-button" class="button" value="' . esc_attr__( 'Refund Payment', 'paymentfor-gateway-for-woocommerce' ) . '" />';
					}
					$res .= '</div>';
				}

				$res           .= $this->settlement_history( $order_id, $sid );
				$data['result'] = $res;
				$data['status'] = 'OK';
				break;

			/* Card - Capture 決済確定 */
			case 'card_capture':
				$order_id = isset( $_POST['order_id'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) ) : 0;
				$order    = wc_get_order( $order_id );
				if ( ! $order ) {
					wp_send_json_error( __( 'Order not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
				if ( ! $sid ) {
					wp_send_json_error( __( 'SID not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}

				$status_detail = Paymentfor_WC_Status_Checker::get_detailed_status( $order_id, $sid );
				if ( ! $status_detail['can_capture'] ) {
					wp_send_json_error( __( 'Cannot capture payment.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}

				$settings      = get_option( PAYMENTFOR_WC_SETTINGS_CARD, array() );
				$params        = array();
				$params['IP']  = $settings['ip_code'];
				$params['SID'] = $sid;

				$p4conn   = new Paymentfor_WC_Connection();
				$response = $p4conn->connection( $params, Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_CAPTURE_URL );

				$status          = 'capture';
				$capture_success = false;
				$can_cancel      = false;
				$can_refund      = false;
				$message         = '';

				if ( ! is_array( $response ) || empty( $response[0] ) ) {
					$message    = __( 'Communication error occurred.', 'paymentfor-gateway-for-woocommerce' );
					$status     = 'error';
					$can_cancel = $status_detail['can_cancel'];
				} else {
					$result = Paymentfor_WC_Status_Checker::get_result( $response );
					switch ( $result ) {
						case 'OK':
							$capture_success = true;
							$can_refund      = true;
							$message         = __( 'Payment capture completed successfully.', 'paymentfor-gateway-for-woocommerce' );
							break;
						case 'NG':
							$status       = 'error';
							$status_value = Paymentfor_WC_Status_Checker::get_status_value( $response );
							switch ( $status_value ) {
								case '2':
									$message = __( 'This payment has already been cancelled.', 'paymentfor-gateway-for-woocommerce' );
									break;
								case '3':
									$message         = __( 'This payment has already been captured.', 'paymentfor-gateway-for-woocommerce' );
									$capture_success = true;
									$can_refund      = true;
									break;
								case '4':
									$message = __( 'This payment has already been refunded.', 'paymentfor-gateway-for-woocommerce' );
									break;
								default:
									$message    = __( 'Unknown error occurred.', 'paymentfor-gateway-for-woocommerce' );
									$can_cancel = $status_detail['can_cancel'];
							}
							break;
						case 'TO':
							$status  = 'error';
							$message = __( 'The deadline for processing has passed.', 'paymentfor-gateway-for-woocommerce' );
							break;
						case 'ERROR':
						default:
							$status     = 'error';
							$message    = __( 'System error occurred.', 'paymentfor-gateway-for-woocommerce' );
							$can_cancel = $status_detail['can_cancel'];
							break;
					}
				}

				$order->add_order_note( $message );

				$log_data = array(
					'seq'          => '',
					'response'     => $response,
					'status'       => $status,
					'payment_type' => 'card',
					'log_type'     => 'admin',
					'cvs_store'    => '',
				);
				Paymentfor_WC_Payment_Logger::add_log( $order_id, $sid, $log_data );

				$res = '<div class="paymentfor-wc-settlement-admin-notice">';
				if ( $capture_success ) {
					$res .= '<div class="notice notice-success"><p>' . esc_html( $message ) . '</p></div>';
				} else {
					$res .= '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
				}
				$res .= '</div>';

				$res .= '<div class="paymentfor-wc-settlement-admin-button">';
				if ( $can_cancel ) {
					$res .= '<input type="button" id="paymentfor-wc-card-cancel-button" class="button" value="' . esc_attr__( 'Cancel Authorization', 'paymentfor-gateway-for-woocommerce' ) . '" />';
				}
				if ( $can_refund ) {
					$res .= '<input type="button" id="paymentfor-wc-card-refund-button" class="button" value="' . esc_attr__( 'Refund Payment', 'paymentfor-gateway-for-woocommerce' ) . '" />';
				}
				$res .= '</div>';

				$res           .= $this->settlement_history( $order_id, $sid );
				$data['result'] = $res;
				$data['status'] = 'OK';
				break;

			/* Card - Cancel 決済取消要求（与信取消） */
			case 'card_cancel':
				$order_id = isset( $_POST['order_id'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) ) : 0;
				$order    = wc_get_order( $order_id );
				if ( ! $order ) {
					wp_send_json_error( __( 'Order not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
				if ( ! $sid ) {
					wp_send_json_error( __( 'SID not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}

				$status_detail = Paymentfor_WC_Status_Checker::get_detailed_status( $order_id, $sid );
				if ( ! $status_detail['can_cancel'] ) {
					wp_send_json_error( __( 'Cannot cancel authorization.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}

				$settings       = get_option( PAYMENTFOR_WC_SETTINGS_CARD, array() );
				$params         = array();
				$params['IP']   = $settings['ip_code'];
				$params['PASS'] = $settings['ip_pass'];
				$params['SID']  = $sid;

				$p4conn   = new Paymentfor_WC_Connection();
				$response = $p4conn->connection( $params, Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_REVERSAL_URL );

				$status         = 'cancel';
				$authorize      = false;
				$cancel         = false;
				$cancel_success = false;
				$message        = '';
				if ( ! is_array( $response ) || empty( $response[0] ) ) {
					$message   = __( 'Communication error occurred.', 'paymentfor-gateway-for-woocommerce' );
					$authorize = $status_detail['can_cancel'];
					$status    = 'error';
				} else {
					$result = Paymentfor_WC_Status_Checker::get_result( $response );
					switch ( $result ) {
						case 'OK':
							$cancel         = true;
							$cancel_success = true;
							$message        = __( 'Authorization cancellation completed successfully.', 'paymentfor-gateway-for-woocommerce' );
							break;
						case 'NG':
							$authorize    = true;
							$status       = 'error';
							$status_value = Paymentfor_WC_Status_Checker::get_status_value( $response );
							switch ( $status_value ) {
								case '1':
									$message = __( 'This payment is authorized.', 'paymentfor-gateway-for-woocommerce' );
									break;
								case '2':
									$message        = __( 'This payment has already been cancelled.', 'paymentfor-gateway-for-woocommerce' );
									$cancel         = true;
									$authorize      = false;
									$cancel_success = true;
									break;
								case '3':
									$message = __( 'This payment has already been captured.', 'paymentfor-gateway-for-woocommerce' );
									break;
								case '4':
									$message        = __( 'This payment has already been refunded.', 'paymentfor-gateway-for-woocommerce' );
									$cancel         = true;
									$authorize      = false;
									$cancel_success = true;
									break;
								default:
									$message = __( 'Unknown error occurred.', 'paymentfor-gateway-for-woocommerce' );
							}
							break;
						case 'TO':
							$authorize = true;
							$status    = 'error';
							$message   = __( 'The deadline for processing has passed.', 'paymentfor-gateway-for-woocommerce' );
							break;
						case 'ERROR':
						default:
							$authorize = true;
							$status    = 'error';
							$message   = __( 'System error occurred.', 'paymentfor-gateway-for-woocommerce' );
							break;
					}
				}

				$order->add_order_note( $message );

				$log_data = array(
					'seq'          => '',
					'response'     => $response,
					'status'       => $status,
					'payment_type' => 'card',
					'log_type'     => 'admin',
					'cvs_store'    => '',
				);
				Paymentfor_WC_Payment_Logger::add_log( $order_id, $sid, $log_data );

				$res = '<div class="paymentfor-wc-settlement-admin-notice">';
				if ( $cancel_success ) {
					$res .= '<div class="notice notice-success"><p>' . esc_html( $message ) . '</p></div>';
				} else {
					$res .= '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
				}
				$res .= '</div>';

				if ( ! $cancel ) {
					$res .= '<div class="paymentfor-wc-settlement-admin-button">';
					if ( $authorize ) {
						$res .= '<input type="button" id="paymentfor-wc-card-capture-button" class="button" value="' . esc_attr__( 'Capture Payment', 'paymentfor-gateway-for-woocommerce' ) . '" />';
						$res .= '<input type="button" id="paymentfor-wc-card-cancel-button" class="button" value="' . esc_attr__( 'Cancel Authorization', 'paymentfor-gateway-for-woocommerce' ) . '" />';
					}
					$res .= '</div>';
				}

				$res           .= $this->settlement_history( $order_id, $sid );
				$data['result'] = $res;
				$data['status'] = 'OK';
				break;

			/* Card - Refund 決済返品要求（売上キャンセル） */
			case 'card_refund':
				$order_id = isset( $_POST['order_id'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) ) : 0;
				$order    = wc_get_order( $order_id );
				if ( ! $order ) {
					wp_send_json_error( __( 'Order not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
				if ( ! $sid ) {
					wp_send_json_error( __( 'SID not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}

				$status_detail = Paymentfor_WC_Status_Checker::get_detailed_status( $order_id, $sid );
				if ( ! $status_detail['can_refund'] ) {
					wp_send_json_error( __( 'Cannot refund payment.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}

				$settings       = get_option( PAYMENTFOR_WC_SETTINGS_CARD, array() );
				$params         = array();
				$params['IP']   = $settings['ip_code'];
				$params['PASS'] = $settings['ip_pass'];
				$params['SID']  = $sid;

				$p4conn   = new Paymentfor_WC_Connection();
				$response = $p4conn->connection( $params, Paymentfor_WC_Connection::PAYMENTFOR_CREDIT_CANCELLATION_URL );

				$status         = 'refund';
				$capture        = false;
				$cancel         = false;
				$refund_success = false;
				$message        = '';
				if ( ! is_array( $response ) || empty( $response[0] ) ) {
					$message = __( 'Communication error occurred.', 'paymentfor-gateway-for-woocommerce' );
					$capture = $status_detail['can_refund'];
					$status  = 'error';
				} else {
					$result = Paymentfor_WC_Status_Checker::get_result( $response );
					switch ( $result ) {
						case 'OK':
							$cancel         = true;
							$refund_success = true;
							$message        = __( 'Payment refund completed successfully.', 'paymentfor-gateway-for-woocommerce' );
							break;
						case 'NG':
							$capture      = true;
							$status       = 'error';
							$status_value = Paymentfor_WC_Status_Checker::get_status_value( $response );
							switch ( $status_value ) {
								case '1':
									$message = __( 'This payment is authorized.', 'paymentfor-gateway-for-woocommerce' );
									break;
								case '2':
									$message        = __( 'This payment has already been cancelled.', 'paymentfor-gateway-for-woocommerce' );
									$cancel         = true;
									$capture        = false;
									$refund_success = true;
									break;
								case '3':
									$message = __( 'This payment has already been captured.', 'paymentfor-gateway-for-woocommerce' );
									break;
								case '4':
									$message        = __( 'This payment has already been refunded.', 'paymentfor-gateway-for-woocommerce' );
									$cancel         = true;
									$capture        = false;
									$refund_success = true;
									break;
								default:
									$message = __( 'Unknown error occurred.', 'paymentfor-gateway-for-woocommerce' );
							}
							break;
						case 'TO':
							$capture = true;
							$status  = 'error';
							$message = __( 'The deadline for processing has passed.', 'paymentfor-gateway-for-woocommerce' );
							break;
						case 'ERROR':
						default:
							$capture = true;
							$status  = 'error';
							$message = __( 'System error occurred.', 'paymentfor-gateway-for-woocommerce' );
							break;
					}
				}

				$order->add_order_note( $message );

				$log_data = array(
					'seq'          => '',
					'response'     => $response,
					'status'       => $status,
					'payment_type' => 'card',
					'log_type'     => 'admin',
					'cvs_store'    => '',
				);
				Paymentfor_WC_Payment_Logger::add_log( $order_id, $sid, $log_data );

				$res = '<div class="paymentfor-wc-settlement-admin-notice">';
				if ( $refund_success ) {
					$res .= '<div class="notice notice-success"><p>' . esc_html( $message ) . '</p></div>';
				} else {
					$res .= '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
				}
				$res .= '</div>';

				if ( ! $cancel ) {
					$res .= '<div class="paymentfor-wc-settlement-admin-button">';
					if ( $capture ) {
						$res .= '<input type="button" id="paymentfor-wc-card-refund-button" class="button" value="' . esc_attr__( 'Refund Payment', 'paymentfor-gateway-for-woocommerce' ) . '" />';
					}
					$res .= '</div>';
				}

				$res           .= $this->settlement_history( $order_id, $sid );
				$data['result'] = $res;
				$data['status'] = 'OK';
				break;

			/* CVS - Information */
			case 'cvs_info':
				$order_id = isset( $_POST['order_id'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) ) : 0;
				$order    = wc_get_order( $order_id );
				if ( ! $order ) {
					wp_send_json_error( __( 'Order not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
				if ( ! $sid ) {
					wp_send_json_error( __( 'SID not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$log = Paymentfor_WC_Payment_Logger::get_latest_log( $order_id, $sid );
				if ( ! $log ) {
					wp_send_json_error( __( 'Payment log not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$status = $log->status ?? '';
				$res    = '<div class="paymentfor-wc-settlement-status-info">';
				$res   .= '<p><strong>' . __( 'Current Status:', 'paymentfor-gateway-for-woocommerce' ) . '</strong> ';
				$res   .= $this->status_label( $status );
				$res   .= '</p></div>';
				$res   .= $this->settlement_history( $order->get_id(), $sid );

				$data['result'] = $res;
				$data['status'] = 'OK';
				break;

			/* PayPay - Information */
			case 'paypay_info':
				$order_id = isset( $_POST['order_id'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) ) : 0;
				$order    = wc_get_order( $order_id );
				if ( ! $order ) {
					wp_send_json_error( __( 'Order not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
				if ( ! $sid ) {
					wp_send_json_error( __( 'SID not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$log = Paymentfor_WC_Payment_Logger::get_latest_log( $order_id, $sid );
				if ( ! $log ) {
					wp_send_json_error( __( 'Payment log not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}

				$status = $log->status ?? '';
				$res    = '<div class="paymentfor-wc-settlement-status-info">';
				$res   .= '<p><strong>' . __( 'Current Status:', 'paymentfor-gateway-for-woocommerce' ) . '</strong> ';
				$res   .= $this->status_label( $status );
				$res   .= '</p></div>';
				$res   .= '<div class="paymentfor-wc-settlement-admin-button">';
				$res   .= '<input type="button" id="paymentfor-wc-paypay-delete-button" class="button" value="' . esc_attr__( 'Cancel', 'paymentfor-gateway-for-woocommerce' ) . '" />';
				$res   .= '</div>';
				$res   .= $this->settlement_history( $order->get_id(), $sid );

				$data['result'] = $res;
				$data['status'] = 'OK';
				break;

			/* PayPay - Cancel / Return 取引取消 */
			case 'paypay_delete':
				$order_id      = isset( $_POST['order_id'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['order_id'] ) ) ) : 0;
				$refund_amount = isset( $_POST['refund_amount'] ) ? absint( wp_unslash( $_POST['refund_amount'] ) ) : 0;
				$order         = wc_get_order( $order_id );
				if ( ! $order ) {
					wp_send_json_error( __( 'Order not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$sid = $order->get_meta( PAYMENTFOR_WC_METAKEY_SID, true );
				if ( ! $sid ) {
					wp_send_json_error( __( 'SID not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}

				$logs = Paymentfor_WC_Payment_Logger::get_log( $order->get_id(), $sid, 'ASC' );
				if ( ! is_array( $logs ) || empty( $logs ) ) {
					wp_send_json_error( __( 'Payment log not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}

				$paypay_completed_response = '';
				foreach ( $logs as $log ) {
					if ( 'completed' === $log->status ) {
						$paypay_completed_response = json_decode( $log->response, true );
						break;
					}
				}
				if ( ! $paypay_completed_response ) {
					wp_send_json_error( __( 'Payment log not found.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				if ( ! is_array( $paypay_completed_response ) ) {
					wp_send_json_error( __( 'Payment log response is invalid.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}

				$settings       = get_option( PAYMENTFOR_WC_SETTINGS_PAYPAY, array() );
				$params         = array();
				$params['IP']   = $settings['ip_code'];
				$params['PASS'] = $settings['ip_pass'];
				$params['SID']  = $sid;
				if ( $refund_amount > 0 ) {
					$params['REFUND'] = $refund_amount; // 返品金額.
				}

				$p4conn   = new Paymentfor_WC_Connection();
				$response = $p4conn->connection( $params, Paymentfor_WC_Connection::PAYMENTFOR_PAYPAY_CANCELLATION_URL );

				if ( ! is_array( $response ) || empty( $response[0] ) ) {
					wp_send_json_error( __( 'Payment cancellation failed.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$first_response = $response[0];
				$first_response = explode( ' ', $first_response );
				if ( ! isset( $first_response[0] ) ) {
					wp_send_json_error( __( 'Payment cancellation failed.', 'paymentfor-gateway-for-woocommerce' ) );
					return;
				}
				$response_array = array(
					'C-CHECK' => str_replace( 'C-CHECK:', '', $first_response[0] ),
				);
				foreach ( $first_response as $index => $value ) {
					if ( 0 === $index ) {
						continue;
					}
					$values                       = explode( '=', $value );
					$response_array[ $values[0] ] = isset( $values[1] ) ? $values[1] : '';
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
						wp_send_json_error( __( 'Payment cancellation failed.', 'paymentfor-gateway-for-woocommerce' ) );
						break;
					case 'C-CHECK:ERROR':
						wp_send_json_error( __( 'Payment cancellation failed.', 'paymentfor-gateway-for-woocommerce' ) );
						break;
				}
				$data['status'] = 'OK';
				break;
		}
		wp_send_json( $data );
	}

	/**
	 * Outputs scripts.
	 */
	public function settlement_scripts() {

		$screen = get_current_screen();
		if ( 'woocommerce_page_wc-orders' === $screen->id ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$order_id = wc_get_order( absint( isset( $_GET['id'] ) ? $_GET['id'] : 0 ) );
			$order    = wc_get_order( $order_id );
			if ( ! $order ) {
				return;
			}
			$order_id = $order->get_id();
		} else {
			global $post, $post_type, $pagenow;
			if ( ! is_object( $post ) ) {
				return;
			}
			if ( ! current_user_can( 'edit_shop_orders' ) ) {
				return;
			}
			if ( 'post.php' !== $pagenow && 'shop_order' !== $post_type ) {
				return;
			}

			$order_id = absint( $post->ID );
			$order    = wc_get_order( $order_id );
		}

		if ( ! $order ) {
			return;
		}

		$nonce                = wp_create_nonce( 'paymentfor-wc-settlement_actions' );
		$customer_id          = $order->get_customer_id();
		$payment_method       = $order->get_payment_method();
		$payment_method_title = $order->get_payment_method_title();
		?>
<div id="paymentfor-wc-settlement-dialog" title="">
	<div id="paymentfor-wc-settlement-response-loading"></div>
	<fieldset>
		<div id="paymentfor-wc-settlement-response"></div>
		<input type="hidden" id="paymentfor-wc-order_id">
	</fieldset>
</div>
<script type="text/javascript">
jQuery(document).ready( function($) {

	paymentfor_wc_admin_order = {

		payment_method: '<?php echo esc_attr( $payment_method ); ?>',

		loadingOn: function() {
			$('#paymentfor-wc-settlement-response-loading').html('<img src="<?php echo esc_url( admin_url() ); ?>images/loading.gif" />');
		},

		loadingOff: function() {
			$('#paymentfor-wc-settlement-response-loading').html('');
		},

		<?php if ( PAYMENTFOR_WC_METHOD_CARD === $payment_method ) : ?>
		getSettlementInfoCard: function() {
			paymentfor_wc_admin_order.loadingOn();
			$.ajax({
				url: ajaxurl,
				type: 'POST',
				cache: false,
				dataType: 'json',
				data: {
					action: 'paymentfor_wc_settlement_actions',
					mode: 'card_info',
					order_id: <?php echo esc_attr( $order_id ); ?>,
					security: '<?php echo esc_attr( $nonce ); ?>',
				}
			}).done(function(retVal, dataType) {
				if ( '' != retVal.result ) {
					$('#paymentfor-wc-settlement-response').html(retVal.result);
				}
			}).fail(function(retVal) {
				window.console.log(retVal);
			}).always(function(retVal) {
				paymentfor_wc_admin_order.loadingOff();
			});
			return false;
		},

		captureSettlementCard: function() {
			paymentfor_wc_admin_order.loadingOn();
			$.ajax({
				url: ajaxurl,
				type: 'POST',
				cache: false,
				dataType: 'json',
				data: {
					action: 'paymentfor_wc_settlement_actions',
					mode: 'card_capture',
					order_id: <?php echo esc_attr( $order_id ); ?>,
					security: '<?php echo esc_attr( $nonce ); ?>'
				}
			}).done(function(retVal, dataType) {
				if ( '' != retVal.result ) {
					$('#paymentfor-wc-settlement-response').html(retVal.result);
					if ( 'OK' == retVal.status ) {
						$('#paymentfor-wc-settlement-status').html('<?php esc_html_e( 'Capture', 'paymentfor-gateway-for-woocommerce' ); ?>');
					}
				}
			}).fail(function(retVal) {
				window.console.log(retVal);
			}).always(function(retVal) {
				paymentfor_wc_admin_order.loadingOff();
			});
			return false;
		},

		cancelSettlementCard: function() {
			paymentfor_wc_admin_order.loadingOn();
			$.ajax({
				url: ajaxurl,
				type: 'POST',
				cache: false,
				dataType: 'json',
				data: {
					action: 'paymentfor_wc_settlement_actions',
					mode: 'card_cancel',
					order_id: <?php echo esc_attr( $order_id ); ?>,
					security: '<?php echo esc_attr( $nonce ); ?>'
				}
			}).done(function(retVal, dataType) {
				if ( '' != retVal.result ) {
					$('#paymentfor-wc-settlement-response').html(retVal.result);
					if ( 'OK' == retVal.status ) {
						$('#paymentfor-wc-settlement-status').html('<?php esc_html_e( 'Canceled', 'paymentfor-gateway-for-woocommerce' ); ?>');
					}
				}
			}).fail(function(retVal) {
				window.console.log(retVal);
			}).always(function(retVal) {
				paymentfor_wc_admin_order.loadingOff();
			});
			return false;
		},

		refundSettlementCard: function() {
			paymentfor_wc_admin_order.loadingOn();
			$.ajax({
				url: ajaxurl,
				type: 'POST',
				cache: false,
				dataType: 'json',
				data: {
					action: 'paymentfor_wc_settlement_actions',
					mode: 'card_refund',
					order_id: <?php echo esc_attr( $order_id ); ?>,
					security: '<?php echo esc_attr( $nonce ); ?>'
				}
			}).done(function(retVal, dataType) {
				if ( '' != retVal.result ) {
					$('#paymentfor-wc-settlement-response').html(retVal.result);
					if ( 'OK' == retVal.status ) {
						$('#paymentfor-wc-settlement-status').html('<?php esc_html_e( 'Canceled', 'paymentfor-gateway-for-woocommerce' ); ?>');
					}
				}
			}).fail(function(retVal) {
				window.console.log(retVal);
			}).always(function(retVal) {
				paymentfor_wc_admin_order.loadingOff();
			});
			return false;
		}
		<?php elseif ( PAYMENTFOR_WC_METHOD_CVS === $payment_method ) : ?>
		getSettlementInfoCVS: function() {
			paymentfor_wc_admin_order.loadingOn();
			$.ajax({
				url: ajaxurl,
				type: 'POST',
				cache: false,
				dataType: 'json',
				data: {
					action: 'paymentfor_wc_settlement_actions',
					mode: 'cvs_info',
					order_id: <?php echo esc_attr( $order_id ); ?>,
					security: '<?php echo esc_attr( $nonce ); ?>',
				}
			}).done(function(retVal, dataType) {
				$('#paymentfor-wc-settlement-response').html(retVal.result);
			}).fail(function(retVal) {
				window.console.log(retVal);
			}).always(function(retVal) {
				paymentfor_wc_admin_order.loadingOff();
			});
			return false;
		}
		<?php elseif ( PAYMENTFOR_WC_METHOD_PAYPAY === $payment_method ) : ?>
		getSettlementInfoPayPay: function() {
			paymentfor_wc_admin_order.loadingOn();
			$.ajax({
				url: ajaxurl,
				type: 'POST',
				cache: false,
				dataType: 'json',
				data: {
					action: 'paymentfor_wc_settlement_actions',
					mode: 'paypay_info',
					order_id: <?php echo esc_attr( $order_id ); ?>,
					security: '<?php echo esc_attr( $nonce ); ?>',
				}
			}).done(function(retVal, dataType) {
				$('#paymentfor-wc-settlement-response').html(retVal.result);
			}).fail(function(retVal) {
				window.console.log(retVal);
			}).always(function(retVal) {
				paymentfor_wc_admin_order.loadingOff();
			});
			return false;
		},

		deleteSettlementPayPay: function() {
			paymentfor_wc_admin_order.loadingOn();
			$.ajax({
				url: ajaxurl,
				type: 'POST',
				cache: false,
				dataType: 'json',
				data: {
					action: 'paymentfor_wc_settlement_actions',
					mode: 'paypay_delete',
					order_id: <?php echo esc_attr( $order_id ); ?>,
					security: '<?php echo esc_attr( $nonce ); ?>'
				}
			}).done(function(retVal, dataType) {
				paymentfor_wc_admin_order.getSettlementInfoPayPay();
			}).fail(function(retVal) {
				window.console.log(retVal);
			}).always(function(retVal) {
				paymentfor_wc_admin_order.loadingOff();
			});
			return false;
		}
		<?php endif; ?>
	};

	$('#paymentfor-wc-settlement-dialog').dialog({
		bgiframe: true,
		autoOpen: false,
		height: 'auto',
		width: 'auto',
		modal: true,
		resizable: true,
		position: { my: 'center', at: 'center', of: window },
		buttons: {
			"<?php esc_html_e( 'Close', 'paymentfor-gateway-for-woocommerce' ); ?>": function() {
				$(this).dialog('close');
			}
		},
		open: function() {
		<?php if ( PAYMENTFOR_WC_METHOD_CARD === $payment_method ) : ?>
			paymentfor_wc_admin_order.getSettlementInfoCard();
		<?php elseif ( PAYMENTFOR_WC_METHOD_CVS === $payment_method ) : ?>
			paymentfor_wc_admin_order.getSettlementInfoCVS();
		<?php elseif ( PAYMENTFOR_WC_METHOD_PAYPAY === $payment_method ) : ?>
			paymentfor_wc_admin_order.getSettlementInfoPayPay();
		<?php endif; ?>
		},
		close: function() {
		}
	});

	$(document).on('ajaxComplete', function() {
		var $dialog = $('#paymentfor-wc-settlement-dialog');
		if ( $dialog.dialog('isOpen') ) {
			$dialog.dialog('option', 'position', { my: 'center', at: 'center', of: window });
		}
	});

	$(document).on('click', '.paymentfor-wc-settlement-info', function() {
		$('#paymentfor-wc-sid').val($(this).data('sid'));
		$('#paymentfor-wc-error').val('');
		$('#paymentfor-wc-settlement-dialog').dialog('option', 'title', '<?php echo esc_attr( $payment_method_title ); ?>');
		$('#paymentfor-wc-settlement-dialog').dialog('open');
	});

		<?php if ( PAYMENTFOR_WC_METHOD_CARD === $payment_method ) : ?>
	$(document).on('click', '#paymentfor-wc-card-capture-button', function() {
		if ( !confirm("<?php esc_html_e( 'Are you sure you want to capture this payment?', 'paymentfor-gateway-for-woocommerce' ); ?>") ) {
			return;
		}
		paymentfor_wc_admin_order.captureSettlementCard();
	});

	$(document).on('click', '#paymentfor-wc-card-cancel-button', function() {
		if ( !confirm("<?php esc_html_e( 'Are you sure you want to cancel this authorization?', 'paymentfor-gateway-for-woocommerce' ); ?>") ) {
			return;
		}
		paymentfor_wc_admin_order.cancelSettlementCard();
	});

	$(document).on('click', '#paymentfor-wc-card-refund-button', function() {
		if ( !confirm("<?php esc_html_e( 'Are you sure you want to refund this payment?', 'paymentfor-gateway-for-woocommerce' ); ?>") ) {
			return;
		}
		paymentfor_wc_admin_order.refundSettlementCard();
	});
		<?php elseif ( PAYMENTFOR_WC_METHOD_PAYPAY === $payment_method ) : ?>
	$(document).on('click', '#paymentfor-wc-paypay-delete-button', function() {
		if ( !confirm("<?php esc_html_e( 'Are you sure you want to cancel this payment?', 'paymentfor-gateway-for-woocommerce' ); ?>") ) {
			return;
		}
		paymentfor_wc_admin_order.deleteSettlementPayPay();
	});
		<?php endif; ?>
});
</script>
		<?php
	}
}

new Paymentfor_WC_Admin_Order();
