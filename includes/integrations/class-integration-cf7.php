<?php
/**
 * Contact Form 7 Integration for WPCaptcha.
 *
 * Registers the [wpcaptcha] form tag, supports optional auto-injection,
 * and validates submissions via wpcf7_validate.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCaptcha_Integration_CF7 {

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
	 * Check if Contact Form 7 is active and integration is enabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		return defined( 'WPCF7_VERSION' ) && $this->manager->is_enabled( 'cf7' );
	}

	/**
	 * Check whether automatic widget injection is enabled for CF7 forms.
	 *
	 * @return bool
	 */
	public function is_auto_inject_enabled() {
		$settings = $this->manager->get_settings();
		if ( isset( $settings['cf7_auto_inject'] ) ) {
			return (bool) $settings['cf7_auto_inject'];
		}
		return true;
	}

	/**
	 * Register Contact Form 7 hooks.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! $this->is_active() || ! function_exists( 'add_action' ) || ! function_exists( 'add_filter' ) ) {
			return;
		}

		add_action( 'wpcf7_init', array( $this, 'register_form_tag' ) );
		add_filter( 'wpcf7_form_elements', array( $this, 'maybe_auto_inject' ), 20 );
		add_filter( 'wpcf7_validate', array( $this, 'verify_submission' ), 20, 2 );
	}

	/**
	 * Register the [wpcaptcha] form tag with Contact Form 7.
	 *
	 * @return void
	 */
	public function register_form_tag() {
		if ( ! function_exists( 'wpcf7_add_form_tag' ) ) {
			return;
		}

		wpcf7_add_form_tag(
			array( 'wpcaptcha', 'wpcaptcha*' ),
			array( $this, 'render_form_tag' ),
			array( 'name-attr' => true )
		);
	}

	/**
	 * Render callback for the [wpcaptcha] form tag.
	 *
	 * @param object|array $tag CF7 form tag object.
	 * @return string
	 */
	public function render_form_tag( $tag ) {
		$name = 'wpcaptcha';
		if ( is_object( $tag ) && ! empty( $tag->name ) ) {
			$name = (string) $tag->name;
		} elseif ( is_array( $tag ) && ! empty( $tag['name'] ) ) {
			$name = (string) $tag['name'];
		}

		$name_esc = function_exists( 'esc_attr' ) ? esc_attr( $name ) : htmlspecialchars( $name, ENT_QUOTES, 'UTF-8' );
		$widget   = $this->manager->render_widget(
			array(
				'scene'  => 'cf7',
				'action' => 'cf7_submit',
			)
		);

		if ( '' === $widget ) {
			return '';
		}

		return '<span class="wpcf7-form-control-wrap" data-name="' . $name_esc . '">' . $widget . '</span>';
	}

	/**
	 * Automatically inject the widget before the submit button if not already present.
	 *
	 * @param string $html Rendered CF7 form elements HTML.
	 * @return string
	 */
	public function maybe_auto_inject( $html ) {
		if ( ! $this->manager->is_enabled( 'cf7' ) || ! $this->is_auto_inject_enabled() ) {
			return $html;
		}

		if (
			false !== strpos( $html, 'wpcaptcha-box' )
			|| false !== strpos( $html, 'wpcaptcha-container' )
			|| false !== strpos( $html, 'wpcaptcha-widget' )
			|| false !== strpos( $html, 'wpcaptcha_context' )
		) {
			return $html;
		}

		$widget = $this->manager->render_widget(
			array(
				'scene'  => 'cf7',
				'action' => 'cf7_submit',
			)
		);
		if ( '' === $widget ) {
			return $html;
		}

		$wrap = '<div class="wpcaptcha-cf7-auto">' . $widget . '</div>';

		$replaced = preg_replace_callback(
			'/(<(?:input|button)\b[^>]*\btype=["\']submit["\'][^>]*>)/i',
			function ( $m ) use ( $wrap ) {
				return $wrap . $m[1];
			},
			$html,
			1
		);

		if ( is_string( $replaced ) && $replaced !== $html ) {
			return $replaced;
		}

		return $html . $wrap;
	}

	/**
	 * Validate captcha on Contact Form 7 submission.
	 *
	 * @param object $result WPCF7_Validation instance.
	 * @param array  $tags   List of form tags in the submitted form.
	 * @return object
	 */
	public function verify_submission( $result, $tags = array() ) {
		if ( ! $this->manager->is_enabled( 'cf7' ) ) {
			return $result;
		}
		$target_tag = $this->find_captcha_tag( $tags );

		if ( null === $target_tag && ! $this->is_auto_inject_enabled() ) {
			return $result;
		}

		$check = $this->manager->verify_request(
			array(
				'scene'  => 'cf7',
				'action' => 'cf7_submit',
			)
		);
		if ( true === $check ) {
			return $result;
		}

		if ( is_object( $result ) && method_exists( $result, 'invalidate' ) ) {
			$invalid_target = null !== $target_tag ? $target_tag : $this->fallback_tag( $tags );
			$result->invalidate( $invalid_target, $this->manager->get_error_message( $check ) );
		}

		return $result;
	}

	/**
	 * Locate an explicit [wpcaptcha] tag among form tags.
	 *
	 * @param array $tags Form tags.
	 * @return object|array|null
	 */
	private function find_captcha_tag( $tags ) {
		if ( ! is_array( $tags ) ) {
			return null;
		}

		foreach ( $tags as $tag ) {
			$basetype = '';
			if ( is_object( $tag ) && isset( $tag->basetype ) ) {
				$basetype = (string) $tag->basetype;
			} elseif ( is_array( $tag ) && isset( $tag['basetype'] ) ) {
				$basetype = (string) $tag['basetype'];
			}

			if ( 'wpcaptcha' === $basetype ) {
				return $tag;
			}
		}

		return null;
	}

	/**
	 * Provide a fallback tag descriptor when auto-injected without an explicit tag.
	 *
	 * @param array $tags Form tags.
	 * @return object|array
	 */
	private function fallback_tag( $tags ) {
		if ( is_array( $tags ) && ! empty( $tags ) ) {
			return reset( $tags );
		}

		$stub       = new stdClass();
		$stub->name = 'wpcaptcha';
		$stub->type = 'wpcaptcha';
		return $stub;
	}
}
