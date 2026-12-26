<?php
/**
 * WordPress Core Forms Integration for WPCaptcha.
 *
 * Protects WordPress Login, Registration, Lost Password, and Comment forms.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCaptcha_Integration_WP_Core {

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
	 * Register WordPress core hooks based on enabled settings.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'add_action' ) || ! function_exists( 'add_filter' ) ) {
			return;
		}

		$login_pages_enabled = $this->manager->is_enabled( 'wp_login' )
			|| $this->manager->is_enabled( 'wp_register' )
			|| $this->manager->is_enabled( 'wp_lostpassword' );

		if ( $login_pages_enabled ) {
			add_action( 'login_enqueue_scripts', array( $this, 'enqueue_login_assets' ) );
		}

		if ( $this->manager->is_enabled( 'wp_login' ) ) {
			add_action( 'login_form', array( $this, 'render_login' ) );
			add_filter( 'authenticate', array( $this, 'verify_login' ), 30, 3 );
		}

		if ( $this->manager->is_enabled( 'wp_register' ) ) {
			add_action( 'register_form', array( $this, 'render_register' ) );
			add_filter( 'registration_errors', array( $this, 'verify_register' ), 10, 3 );
		}

		if ( $this->manager->is_enabled( 'wp_lostpassword' ) ) {
			add_action( 'lostpassword_form', array( $this, 'render_lostpassword' ) );
			add_action( 'lostpassword_post', array( $this, 'verify_lostpassword' ), 10, 2 );
		}

		if ( $this->manager->is_enabled( 'wp_comments' ) ) {
			add_action( 'comment_form_after_fields', array( $this, 'render_comment' ) );
			add_action( 'comment_form_logged_in_after', array( $this, 'render_comment' ) );
			add_filter( 'preprocess_comment', array( $this, 'verify_comment' ) );
			add_filter( 'rest_preprocess_comment', array( $this, 'verify_rest_comment' ), 10, 2 );
		}
	}

	/**
	 * Enqueue frontend guard script and styles on wp-login.php pages.
	 *
	 * @return void
	 */
	public function enqueue_login_assets() {
		if ( ! $this->manager->is_active_engine_configured( 'wp_login' ) ) {
			return;
		}
		$needs_assets = ( $this->manager->is_enabled( 'wp_login' ) && ! $this->manager->should_bypass( 'wp_login' ) )
			|| ( $this->manager->is_enabled( 'wp_register' ) && ! $this->manager->should_bypass( 'wp_register' ) )
			|| ( $this->manager->is_enabled( 'wp_lostpassword' ) && ! $this->manager->should_bypass( 'wp_lostpassword' ) );
		if ( ! $needs_assets ) {
			return;
		}
		$this->manager->enqueue_assets();
	}

	/**
	 * Render widget on wp-login.php login form.
	 *
	 * @return void
	 */
	public function render_login() {
		if ( ! $this->manager->is_enabled( 'wp_login' ) ) {
			return;
		}
		echo $this->manager->render_widget(
			array(
				'scene'  => 'wp_login',
				'action' => 'wp_login',
			)
		);
	}

	/**
	 * Verify captcha during WordPress authentication.
	 *
	 * Never breaks WP login when wpcaptcha_verify_token() returns true
	 * (Fail-Open L1 is handled inside Engine Manager).
	 *
	 * @param WP_User|WP_Error|null $user     Authenticated user or error.
	 * @param string                $username Submitted username.
	 * @param string                $password Submitted password.
	 * @return WP_User|WP_Error|null
	 */
	public function verify_login( $user, $username, $password ) {
		if ( ! $this->manager->is_enabled( 'wp_login' ) ) {
			return $user;
		}

		if ( '' === (string) $username && '' === (string) $password ) {
			return $user;
		}

		// Avoid double validation only after WooCommerce integration actually verified this request.
		if ( $this->manager->is_flow_verified( 'login' ) ) {
			return $user;
		}

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $user ) ) {
			return $user;
		}

		$check = $this->manager->verify_request(
			array(
				'scene'  => 'wp_login',
				'action' => 'wp_login',
			)
		);
		if ( true === $check ) {
			return $user;
		}

		return new WP_Error(
			'wpcaptcha_login_failed',
			$this->manager->get_error_message( $check )
		);
	}

	/**
	 * Render widget on wp-login.php registration form.
	 *
	 * @return void
	 */
	public function render_register() {
		if ( ! $this->manager->is_enabled( 'wp_register' ) ) {
			return;
		}
		echo $this->manager->render_widget(
			array(
				'scene'  => 'wp_register',
				'action' => 'wp_register',
			)
		);
	}

	/**
	 * Verify captcha on WordPress user registration.
	 *
	 * @param WP_Error $errors               Registration error bag.
	 * @param string   $sanitized_user_login Username.
	 * @param string   $user_email           Email address.
	 * @return WP_Error
	 */
	public function verify_register( $errors, $sanitized_user_login, $user_email ) {
		if ( ! $this->manager->is_enabled( 'wp_register' ) ) {
			return $errors;
		}

		$check = $this->manager->verify_request(
			array(
				'scene'  => 'wp_register',
				'action' => 'wp_register',
			)
		);
		if ( true !== $check && is_object( $errors ) && method_exists( $errors, 'add' ) ) {
			$errors->add( 'wpcaptcha_register_failed', $this->manager->get_error_message( $check ) );
		}
		return $errors;
	}

	/**
	 * Render widget on wp-login.php lost password form.
	 *
	 * @return void
	 */
	public function render_lostpassword() {
		if ( ! $this->manager->is_enabled( 'wp_lostpassword' ) ) {
			return;
		}
		echo $this->manager->render_widget(
			array(
				'scene'  => 'wp_lostpassword',
				'action' => 'wp_lostpassword',
			)
		);
	}

	/**
	 * Verify captcha on lost password submission.
	 *
	 * @param WP_Error       $errors    Error bag passed by reference.
	 * @param WP_User|false  $user_data Matched user data or false.
	 * @return void
	 */
	public function verify_lostpassword( $errors, $user_data = false ) {
		if ( ! $this->manager->is_enabled( 'wp_lostpassword' ) ) {
			return;
		}

		// Skip only if WooCommerce lost-password integration already verified or rejected this request.
		if ( $this->manager->is_flow_verified( 'lostpassword' ) ) {
			return;
		}
		if (
			is_object( $errors )
			&& method_exists( $errors, 'get_error_codes' )
			&& in_array( 'wpcaptcha_woo_lostpassword_failed', (array) $errors->get_error_codes(), true )
		) {
			return;
		}

		$check = $this->manager->verify_request(
			array(
				'scene'  => 'wp_lostpassword',
				'action' => 'wp_lostpassword',
			)
		);
		if ( true !== $check && is_object( $errors ) && method_exists( $errors, 'add' ) ) {
			$errors->add( 'wpcaptcha_lostpassword_failed', $this->manager->get_error_message( $check ) );
		}
	}

	/**
	 * Render widget inside the WordPress comment form.
	 *
	 * @return void
	 */
	public function render_comment() {
		if ( ! $this->manager->is_enabled( 'wp_comments' ) ) {
			return;
		}
		echo $this->manager->render_widget(
			array(
				'scene'  => 'wp_comments',
				'action' => 'wp_comment',
			)
		);
	}

	/**
	 * Verify captcha on REST API comment submissions without calling wp_die().
	 *
	 * @param array|WP_Error $prepared_comment Prepared comment data.
	 * @param mixed          $request          REST request object.
	 * @return array|WP_Error
	 */
	public function verify_rest_comment( $prepared_comment, $request = null ) {
		if ( ! $this->manager->is_enabled( 'wp_comments' ) ) {
			return $prepared_comment;
		}

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $prepared_comment ) ) {
			return $prepared_comment;
		}

		$check = $this->manager->verify_request(
			array(
				'scene'  => 'wp_comments',
				'action' => 'wp_comment',
			)
		);
		if ( true === $check ) {
			return $prepared_comment;
		}

		return new WP_Error(
			'wpcaptcha_comment_failed',
			$this->manager->get_error_message( $check ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Verify captcha before saving a new comment.
	 *
	 * @param array $commentdata Comment payload.
	 * @return array
	 */
	public function verify_comment( $commentdata ) {
		if ( ! $this->manager->is_enabled( 'wp_comments' ) ) {
			return $commentdata;
		}

		// REST API comments are verified via rest_preprocess_comment returning WP_Error (never HTML wp_die).
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return $commentdata;
		}

		if ( isset( $commentdata['comment_type'] ) && in_array( $commentdata['comment_type'], array( 'pingback', 'trackback' ), true ) ) {
			return $commentdata;
		}

		$check = $this->manager->verify_request(
			array(
				'scene'  => 'wp_comments',
				'action' => 'wp_comment',
			)
		);
		if ( true === $check ) {
			return $commentdata;
		}

		$message = $this->manager->get_error_message( $check );
		if ( function_exists( 'wp_die' ) ) {
			$title = function_exists( '__' ) ? __( '评论验证未通过', 'wpcaptcha' ) : '评论验证未通过';
			wp_die(
				function_exists( 'esc_html' ) ? esc_html( $message ) : htmlspecialchars( $message, ENT_QUOTES, 'UTF-8' ),
				$title,
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}

		return $commentdata;
	}
}
