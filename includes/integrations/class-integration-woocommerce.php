<?php
/**
 * WooCommerce Forms Integration for WPCaptcha.
 *
 * Protects WooCommerce Login, Registration, Lost Password, and Classic Checkout.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCaptcha_Integration_WooCommerce {

	/**
	 * Integration manager reference.
	 *
	 * @var WPCaptcha_Integration_Manager
	 */
	private $manager;

	/**
	 * Constructor.
	 *
	 * @param WPCaptcha_Integration_Manager $manager Manager instance.
	 */
	public function __construct( WPCaptcha_Integration_Manager $manager ) {
		$this->manager = $manager;
	}

	/**
	 * Check if WooCommerce is active and integration is enabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		return class_exists( 'WooCommerce' ) && $this->manager->is_enabled( 'woocommerce' );
	}

	/**
	 * Register WooCommerce hooks when WooCommerce is active.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! $this->is_active() || ! function_exists( 'add_action' ) || ! function_exists( 'add_filter' ) ) {
			return;
		}

		// WooCommerce My Account Login.
		add_action( 'woocommerce_login_form', array( $this, 'render_login' ) );
		add_filter( 'woocommerce_process_login_errors', array( $this, 'verify_login' ), 10, 3 );

		// WooCommerce My Account Registration.
		add_action( 'woocommerce_register_form', array( $this, 'render_register' ) );
		add_filter( 'woocommerce_process_registration_errors', array( $this, 'verify_register' ), 10, 4 );

		// WooCommerce Lost Password (priority 5 runs before WP Core's priority 10).
		add_action( 'woocommerce_lostpassword_form', array( $this, 'render_lostpassword' ) );
		add_action( 'lostpassword_post', array( $this, 'verify_lostpassword' ), 5, 2 );

		// WooCommerce Classic Checkout.
		add_action( 'woocommerce_review_order_before_submit', array( $this, 'render_checkout' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'verify_checkout' ) );
	}

	/**
	 * Render widget in WooCommerce login form.
	 *
	 * @return void
	 */
	public function render_login() {
		if ( ! $this->manager->is_enabled( 'woocommerce' ) ) {
			return;
		}
		echo $this->manager->render_widget(
			array(
				'scene'  => 'woocommerce_login',
				'action' => 'woo_login',
			)
		);
	}

	/**
	 * Verify WooCommerce login submission.
	 *
	 * @param WP_Error $validation_error Existing validation error object.
	 * @param string   $username         Submitted username.
	 * @param string   $password         Submitted password.
	 * @return WP_Error
	 */
	public function verify_login( $validation_error, $username = '', $password = '' ) {
		if ( ! $this->manager->is_enabled( 'woocommerce' ) ) {
			return $validation_error;
		}

		$check = $this->manager->verify_request(
			array(
				'scene'  => 'woocommerce_login',
				'action' => 'woo_login',
			)
		);
		if ( true === $check ) {
			$this->manager->mark_flow_verified( 'login' );
		} elseif ( is_object( $validation_error ) && method_exists( $validation_error, 'add' ) ) {
			$validation_error->add( 'wpcaptcha_woo_login_failed', $this->manager->get_error_message( $check ) );
		}
		return $validation_error;
	}

	/**
	 * Render widget in WooCommerce registration form.
	 *
	 * @return void
	 */
	public function render_register() {
		if ( ! $this->manager->is_enabled( 'woocommerce' ) ) {
			return;
		}
		echo $this->manager->render_widget(
			array(
				'scene'  => 'woocommerce_register',
				'action' => 'woo_register',
			)
		);
	}

	/**
	 * Verify WooCommerce registration submission.
	 *
	 * @param WP_Error $validation_error Existing validation error object.
	 * @param string   $username         Submitted username.
	 * @param string   $password         Submitted password.
	 * @param string   $email            Submitted email.
	 * @return WP_Error
	 */
	public function verify_register( $validation_error, $username = '', $password = '', $email = '' ) {
		if ( ! $this->manager->is_enabled( 'woocommerce' ) ) {
			return $validation_error;
		}

		$check = $this->manager->verify_request(
			array(
				'scene'  => 'woocommerce_register',
				'action' => 'woo_register',
			)
		);
		if ( true !== $check && is_object( $validation_error ) && method_exists( $validation_error, 'add' ) ) {
			$validation_error->add( 'wpcaptcha_woo_register_failed', $this->manager->get_error_message( $check ) );
		}
		return $validation_error;
	}

	/**
	 * Render widget in WooCommerce lost password form.
	 *
	 * @return void
	 */
	public function render_lostpassword() {
		if ( ! $this->manager->is_enabled( 'woocommerce' ) ) {
			return;
		}
		echo $this->manager->render_widget(
			array(
				'scene'  => 'woocommerce_lostpassword',
				'action' => 'woo_lostpassword',
			)
		);
	}

	/**
	 * Verify WooCommerce lost password submission.
	 *
	 * @param WP_Error      $errors    Validation errors bag.
	 * @param WP_User|false $user_data User object or false.
	 * @return void
	 */
	public function verify_lostpassword( $errors, $user_data = false ) {
		if ( ! $this->manager->is_enabled( 'woocommerce' ) ) {
			return;
		}

		if ( ! isset( $_POST['wc_reset_password'] ) ) {
			return;
		}

		$check = $this->manager->verify_request(
			array(
				'scene'  => 'woocommerce_lostpassword',
				'action' => 'woo_lostpassword',
			)
		);
		if ( true === $check ) {
			$this->manager->mark_flow_verified( 'lostpassword' );
		} elseif ( is_object( $errors ) && method_exists( $errors, 'add' ) ) {
			$errors->add( 'wpcaptcha_woo_lostpassword_failed', $this->manager->get_error_message( $check ) );
		}
	}

	/**
	 * Render widget before classic checkout submit button.
	 *
	 * @return void
	 */
	public function render_checkout() {
		if ( ! $this->manager->is_enabled( 'woocommerce' ) ) {
			return;
		}
		echo $this->manager->render_widget(
			array(
				'scene'  => 'woocommerce_checkout',
				'action' => 'woo_checkout',
			)
		);
	}

	/**
	 * Verify captcha during classic WooCommerce checkout submission.
	 *
	 * @return void
	 */
	public function verify_checkout() {
		if ( ! $this->manager->is_enabled( 'woocommerce' ) ) {
			return;
		}

		$check = $this->manager->verify_request(
			array(
				'scene'  => 'woocommerce_checkout',
				'action' => 'woo_checkout',
			)
		);
		if ( true === $check ) {
			return;
		}

		if ( function_exists( 'wc_add_notice' ) ) {
			$notice_text = $this->manager->get_error_message( $check );
			wc_add_notice( $notice_text, 'error' );
		}
	}
}
