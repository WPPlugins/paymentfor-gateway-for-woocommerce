<?php
/**
 * Paymentfor Gateway for WooCommerce class.
 *
 * @package Paymentfor Gateway for WooCommerce
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Paymentfor_WC class.
 *
 * Main plugin class that initializes and manages the Paymentfor payment gateway.
 *
 * @since 1.0.0
 */
class Paymentfor_WC {

	/**
	 * Instance of this class.
	 *
	 * @var object
	 */
	protected static $instance = null;

	/**
	 * WP_Error object.
	 *
	 * @var WP_Error
	 */
	public $error;

	/**
	 * Constructor.
	 */
	public function __construct() {

		$this->error = new WP_Error();

		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		add_action( 'admin_init', array( $this, 'admin_init' ) );
		add_action( 'plugins_loaded', array( $this, 'plugins_loaded' ) );

		register_activation_hook( PAYMENTFOR_WC_PLUGIN_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( PAYMENTFOR_WC_PLUGIN_FILE, array( $this, 'deactivate' ) );

		do_action( 'paymentfor_wc_loaded' );
	}

	/**
	 * Return an instance of this class.
	 */
	public static function get_instance() {

		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Load plugin textdomain.
	 *
	 * Only loads the bundled translation files as a fallback
	 * if automatic translations from WordPress.org are not available.
	 */
	public function load_textdomain() {

		if ( ! is_textdomain_loaded( 'paymentfor-gateway-for-woocommerce' ) ) {
			load_plugin_textdomain(
				'paymentfor-gateway-for-woocommerce',
				false,
				plugin_basename( dirname( PAYMENTFOR_WC_PLUGIN_FILE ) ) . '/languages'
			);
		}
	}

	/**
	 * This function is hooked into admin_init to affect admin only.
	 */
	public function admin_init() {

		if ( ! is_plugin_active( PAYMENTFOR_WC_PLUGIN_BASENAME ) ) {
			return;
		}

		include_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-admin-order.php';
	}

	/**
	 * Initial processing.
	 */
	public function plugins_loaded() {

		if ( ! defined( 'WC_VERSION' ) ) {
			return;
		}

		include_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/paymentfor-wc-functions.php';
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-logger.php';
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-exception.php';
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-connection.php';
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-status-checker.php';
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-payment-logger.php';
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-payment-gateway.php';
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-payment-gateway-cvs.php';
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-payment-gateway-paypay.php';
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-payment-gateway-subscriptions.php';
		require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-myaccount.php';

		add_filter( 'woocommerce_payment_gateways', array( $this, 'add_gateways' ) );
		add_filter( 'plugin_action_links_' . PAYMENTFOR_WC_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );
		if ( version_compare( WC_VERSION, '3.4', '<' ) ) {
			add_filter( 'woocommerce_get_sections_checkout', array( $this, 'get_sections_checkout' ) );
		}
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_scripts' ) );
		add_action( 'admin_print_styles', array( $this, 'admin_styles' ) );
	}

	/**
	 * Enqueue admin scripts.
	 */
	public function admin_scripts() {

		$screen    = get_current_screen();
		$screen_id = ( $screen ) ? $screen->id : '';

		switch ( $screen_id ) {
			case 'woocommerce_page_wc-settings':
				wp_enqueue_script( 'paymentfor-wc_admin_scripts', plugins_url( 'assets/js/paymentfor-wc-admin.js', PAYMENTFOR_WC_PLUGIN_FILE ), array(), PAYMENTFOR_WC_VERSION, true );

				$admin_cvs_params          = array();
				$admin_cvs_params['label'] = array(
					'amount_from' => __( 'Total Amount (From:)', 'paymentfor-gateway-for-woocommerce' ),
					'amount_to'   => __( 'Total Amount (To:)', 'paymentfor-gateway-for-woocommerce' ),
					'fee'         => __( 'Settlement fee (tax included)', 'paymentfor-gateway-for-woocommerce' ),
					'insert_row'  => __( 'Insert row', 'paymentfor-gateway-for-woocommerce' ),
					'remove_row'  => __( 'Remove selected row(s)', 'paymentfor-gateway-for-woocommerce' ),
				);
				$settings                  = get_option( PAYMENTFOR_WC_SETTINGS_CVS, array() );
				if ( isset( $settings['settlement_fee'] ) && 'yes' === $settings['settlement_fee'] ) {
					$admin_cvs_params['fees'] = get_option( 'paymentfor-wc_cvs_settlement_fees', array() );
				}
				wp_enqueue_script( 'paymentfor-wc_admin_cvs_scripts', plugins_url( 'assets/js/paymentfor-wc-admin-cvs.js', PAYMENTFOR_WC_PLUGIN_FILE ), array(), PAYMENTFOR_WC_VERSION, true );
				wp_localize_script( 'paymentfor-wc_admin_cvs_scripts', 'paymentfor_wc_admin_cvs_params', apply_filters( 'paymentfor_wc_cvs_admin_params', $admin_cvs_params ) );
				break;
			case 'shop_order':
			case 'woocommerce_page_wc-orders':
				wp_enqueue_script( 'jquery-ui-dialog' );
				break;
		}
	}

	/**
	 * Enqueue admin styles.
	 */
	public function admin_styles() {

		$screen    = get_current_screen();
		$screen_id = ( $screen ) ? $screen->id : '';

		wp_enqueue_style( 'paymentfor-wc-admin-styles', plugins_url( 'assets/css/paymentfor-wc-admin.css', PAYMENTFOR_WC_PLUGIN_FILE ), array(), PAYMENTFOR_WC_VERSION );

		if ( 'shop_order' === $screen_id || 'woocommerce_page_wc-orders' === $screen_id ) {
			wp_enqueue_style(
				'jquery-ui-paymentfor-wc',
				plugins_url( 'assets/css/jquery-ui.min.css', PAYMENTFOR_WC_PLUGIN_FILE ),
				array(),
				PAYMENTFOR_WC_VERSION
			);
		}
	}

	/**
	 * Run when plugin is activated.
	 */
	public function activate() {

		// Deactivate this plugin if WooCommerce is not active to prevent errors.
		if ( ! in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) && ! is_plugin_active_for_network( 'woocommerce/woocommerce.php' ) ) {
			deactivate_plugins( PAYMENTFOR_WC_PLUGIN_BASENAME );
		} else {
			require_once PAYMENTFOR_WC_PLUGIN_DIR . '/includes/class-paymentfor-wc-install.php';
			Paymentfor_WC_Install::create_tables();
		}
	}

	/**
	 * Run when plugin is deactivated.
	 */
	public function deactivate() {
	}

	/**
	 * Add the gateways to WooCommerce.
	 *
	 * @param mixed $methods Gateways.
	 * @return mixed
	 */
	public function add_gateways( $methods ) {

		if ( class_exists( 'WC_Subscriptions_Order' ) && function_exists( 'wcs_create_renewal_order' ) ) {
			$methods[] = 'WC_Gateway_Paymentfor_WC_Subscriptions';
		} else {
			$methods[] = 'WC_Gateway_Paymentfor_WC';
		}
		$methods[] = 'WC_Gateway_Paymentfor_WC_CVS';
		$methods[] = 'WC_Gateway_Paymentfor_WC_PayPay';

		return $methods;
	}

	/**
	 * Adds plugin action links.
	 *
	 * @param mixed $links Plugin Action links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {

		$plugin_links = array(
			'<a href="admin.php?page=wc-settings&tab=checkout&section=paymentfor-wc">' . esc_html__( 'Settings', 'paymentfor-gateway-for-woocommerce' ) . '</a>',
		);

		return array_merge( $plugin_links, $links );
	}

	/**
	 * Modifies the order of the gateways displayed in admin.
	 *
	 * @param mixed $sections Gateways.
	 * @return mixed
	 */
	public function get_sections_checkout( $sections ) {

		unset( $sections['paymentfor-wc'] );
		$sections['paymentfor-wc'] = __( 'Paymentfor', 'paymentfor-gateway-for-woocommerce' );

		return $sections;
	}
}
