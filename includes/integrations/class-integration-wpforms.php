<?php
/**
 * WPForms Integration for WPCaptcha.
 *
 * Injects the captcha widget before the submit button and validates on submission.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCaptcha_Integration_WPForms {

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
	 * Check if WPForms is active and integration is enabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		return function_exists( 'wpforms' ) && $this->manager->is_enabled( 'wpforms' );
	}

	/**
	 * Register WPForms hooks.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! $this->is_active() || ! function_exists( 'add_action' ) ) {
			return;
		}

		add_action( 'wpforms_display_submit_before', array( $this, 'render_widget' ), 10, 1 );
		add_action( 'wpforms_process_validate', array( $this, 'verify_submission' ), 10, 3 );
	}

	/**
	 * Render captcha widget before the WPForms submit button.
	 *
	 * @param array $form_data WPForms form configuration array.
	 * @return void
	 */
	public function render_widget( $form_data = array() ) {
		if ( $this->is_form_excluded( $form_data ) ) {
			return;
		}

		$widget = $this->manager->render_widget(
			array(
				'scene'     => 'wpforms',
				'action'    => 'wpforms_submit',
				'form_data' => $form_data,
			)
		);
		if ( '' === $widget ) {
			return;
		}

		echo '<div class="wpforms-field wpcaptcha-wpforms-field">' . $widget . '</div>';
	}

	/**
	 * Validate captcha when a WPForms form is submitted.
	 *
	 * @param array $fields    Submitted form fields.
	 * @param array $entry     Raw entry payload.
	 * @param array $form_data WPForms form configuration array.
	 * @return void
	 */
	public function verify_submission( $fields, $entry, $form_data ) {
		if ( $this->is_form_excluded( $form_data ) ) {
			return;
		}

		$check = $this->manager->verify_request(
			array(
				'scene'     => 'wpforms',
				'action'    => 'wpforms_submit',
				'form_data' => $form_data,
			)
		);
		if ( true === $check ) {
			return;
		}

		$form_id = isset( $form_data['id'] ) ? (int) $form_data['id'] : 0;
		$message = $this->manager->get_error_message( $check );

		if ( function_exists( 'wpforms' ) ) {
			$instance = wpforms();
			if ( is_object( $instance ) && isset( $instance->process ) && is_object( $instance->process ) ) {
				if ( ! isset( $instance->process->errors ) || ! is_array( $instance->process->errors ) ) {
					$instance->process->errors = array();
				}
				if ( ! isset( $instance->process->errors[ $form_id ] ) || ! is_array( $instance->process->errors[ $form_id ] ) ) {
					$instance->process->errors[ $form_id ] = array();
				}
				$instance->process->errors[ $form_id ]['footer'] = $message;
			}
		}
	}

	/**
	 * Check whether a specific WPForms form ID is excluded via filter.
	 *
	 * @param array $form_data WPForms form data.
	 * @return bool
	 */
	private function is_form_excluded( $form_data ) {
		$form_id = isset( $form_data['id'] ) ? (int) $form_data['id'] : 0;
		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'wpcaptcha_wpforms_exclude_form', false, $form_id, $form_data );
		}
		return false;
	}
}
