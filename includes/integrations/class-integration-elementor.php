<?php
/**
 * Elementor Pro Forms Integration for WPCaptcha.
 *
 * Injects the captcha widget into Elementor Pro forms and validates submissions
 * on elementor_pro/forms/validation.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCaptcha_Integration_Elementor {

	/**
	 * Integration manager reference.
	 *
	 * @var WPCaptcha_Integration_Manager
	 */
	private $manager;

	/**
	 * Whether hooks have already been attached.
	 *
	 * @var bool
	 */
	private $hooks_attached = false;

	/**
	 * Constructor.
	 *
	 * @param WPCaptcha_Integration_Manager $manager Manager instance.
	 */
	public function __construct( WPCaptcha_Integration_Manager $manager ) {
		$this->manager = $manager;
	}

	/**
	 * Check if Elementor Pro is active and integration is enabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		$elementor_ready = ( function_exists( 'did_action' ) && did_action( 'elementor_pro/init' ) > 0 )
			|| class_exists( 'ElementorPro\\Plugin' );

		return $elementor_ready && $this->manager->is_enabled( 'elementor' );
	}

	/**
	 * Register Elementor Pro hooks (or defer until elementor_pro/init).
	 *
	 * @return void
	 */
	public function register() {
		if ( ! $this->manager->is_enabled( 'elementor' ) || ! function_exists( 'add_action' ) || ! function_exists( 'add_filter' ) ) {
			return;
		}

		if ( $this->is_active() ) {
			$this->attach_hooks();
			return;
		}

		add_action( 'elementor_pro/init', array( $this, 'attach_hooks' ) );
	}

	/**
	 * Attach render and validation hooks once Elementor Pro is ready.
	 *
	 * @return void
	 */
	public function attach_hooks() {
		if ( $this->hooks_attached ) {
			return;
		}
		$this->hooks_attached = true;

		add_filter( 'elementor/widget/render_content', array( $this, 'inject_widget' ), 10, 2 );
		add_action( 'elementor_pro/forms/validation', array( $this, 'verify_submission' ), 10, 2 );
	}

	/**
	 * Inject the captcha widget before the submit button in Elementor Pro Form widgets.
	 *
	 * @param string $content Rendered widget HTML.
	 * @param object $widget  Elementor widget instance.
	 * @return string
	 */
	public function inject_widget( $content, $widget ) {
		if ( ! $this->manager->is_enabled( 'elementor' ) ) {
			return $content;
		}

		if ( ! is_object( $widget ) || ! method_exists( $widget, 'get_name' ) ) {
			return $content;
		}

		if ( 'form' !== $widget->get_name() ) {
			return $content;
		}

		if (
			false !== strpos( $content, 'wpcaptcha-box' )
			|| false !== strpos( $content, 'wpcaptcha-container' )
			|| false !== strpos( $content, 'wpcaptcha-widget' )
		) {
			return $content;
		}

		$widget_html = $this->manager->render_widget(
			array(
				'scene'  => 'elementor',
				'action' => 'elementor_form',
			)
		);
		if ( '' === $widget_html ) {
			return $content;
		}

		$field = '<div class="elementor-field-group elementor-column elementor-col-100 wpcaptcha-elementor-field">'
			. $widget_html
			. '</div>';

		$replaced = preg_replace_callback(
			'/(<div\b[^>]*class=["\'][^"\']*elementor-field-type-submit[^"\']*["\'][^>]*>)/i',
			function ( $m ) use ( $field ) {
				return $field . $m[1];
			},
			$content,
			1
		);

		if ( is_string( $replaced ) && $replaced !== $content ) {
			return $replaced;
		}

		return str_replace( '</form>', $field . '</form>', $content );
	}

	/**
	 * Validate captcha on Elementor Pro form submission.
	 *
	 * @param object $record       Elementor Pro Form_Record instance.
	 * @param object $ajax_handler Elementor Pro Ajax_Handler instance.
	 * @return void
	 */
	public function verify_submission( $record, $ajax_handler ) {
		if ( ! $this->manager->is_enabled( 'elementor' ) ) {
			return;
		}
		$check = $this->manager->verify_request(
			array(
				'scene'  => 'elementor',
				'action' => 'elementor_form',
			)
		);
		if ( true === $check ) {
			return;
		}

		$message = $this->manager->get_error_message( $check );

		if ( is_object( $ajax_handler ) && method_exists( $ajax_handler, 'add_error_message' ) ) {
			$ajax_handler->add_error_message( $message );
		}
	}
}
