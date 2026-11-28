<?php
/**
 * Hooks into WordPress and form plugins. Each form area hooks in only when it is switched on.
 *
 * @package BounceLayer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form integrations.
 */
class BounceLayer_Integrations {

	/**
	 * Registers the hooks for every switched-on form area.
	 */
	public static function init() {
		$on = array( 'BounceLayer_Settings', 'form_enabled' );

		if ( call_user_func( $on, 'wp_register' ) ) {
			add_filter( 'registration_errors', array( __CLASS__, 'wp_register' ), 20, 3 );
			add_filter( 'wpmu_validate_user_signup', array( __CLASS__, 'wp_multisite_signup' ), 20 );
		}
		if ( call_user_func( $on, 'wp_comments' ) ) {
			add_filter( 'preprocess_comment', array( __CLASS__, 'wp_comment' ), 20 );
		}
		if ( call_user_func( $on, 'wp_profile' ) ) {
			add_action( 'user_profile_update_errors', array( __CLASS__, 'wp_profile' ), 20, 3 );
			add_action( 'woocommerce_save_account_details_errors', array( __CLASS__, 'woo_account_details' ), 20, 2 );
		}
		if ( call_user_func( $on, 'woo_checkout' ) ) {
			add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'woo_checkout' ), 20, 2 );
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'woo_block_checkout' ), 20, 2 );
		}
		if ( call_user_func( $on, 'woo_register' ) ) {
			add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'woo_register' ), 20, 3 );
		}
		if ( call_user_func( $on, 'cf7' ) ) {
			add_filter( 'wpcf7_validate_email', array( __CLASS__, 'cf7' ), 20, 2 );
			add_filter( 'wpcf7_validate_email*', array( __CLASS__, 'cf7' ), 20, 2 );
		}
		if ( call_user_func( $on, 'wpforms' ) ) {
			add_action( 'wpforms_process_validate_email', array( __CLASS__, 'wpforms' ), 20, 3 );
		}
		if ( call_user_func( $on, 'gravityforms' ) ) {
			add_filter( 'gform_field_validation', array( __CLASS__, 'gravityforms' ), 20, 4 );
		}
		if ( call_user_func( $on, 'elementor' ) ) {
			add_action( 'elementor_pro/forms/validation/email', array( __CLASS__, 'elementor' ), 20, 3 );
		}
	}

	/**
	 * Returns the block message, or an empty string when the address is allowed.
	 *
	 * @param string $email   Address.
	 * @param string $context Form id.
	 * @return string
	 */
	private static function blocked( $email, $context ) {
		$decision = BounceLayer_Checker::check( $email, $context );
		return 'block' === $decision['action'] ? $decision['message'] : '';
	}

	/**
	 * WordPress registration.
	 *
	 * @param WP_Error $errors Errors.
	 * @param string   $login  Username.
	 * @param string   $email  Address.
	 * @return WP_Error
	 */
	public static function wp_register( $errors, $login, $email ) {
		if ( ! $errors->get_error_code() ) {
			$message = self::blocked( $email, 'wp_register' );
			if ( $message ) {
				$errors->add( 'bouncelayer_email', esc_html( $message ) );
			}
		}
		return $errors;
	}

	/**
	 * Multisite signup.
	 *
	 * @param array $result Signup result with user_email and errors.
	 * @return array
	 */
	public static function wp_multisite_signup( $result ) {
		if ( isset( $result['errors'], $result['user_email'] ) && is_wp_error( $result['errors'] ) && ! $result['errors']->get_error_code() ) {
			$message = self::blocked( $result['user_email'], 'wp_multisite_signup' );
			if ( $message ) {
				$result['errors']->add( 'user_email', esc_html( $message ) );
			}
		}
		return $result;
	}

	/**
	 * Comments from visitors who are not logged in.
	 *
	 * @param array $data Comment data.
	 * @return array
	 */
	public static function wp_comment( $data ) {
		if ( is_user_logged_in() || empty( $data['comment_author_email'] ) ) {
			return $data;
		}
		if ( isset( $data['comment_type'] ) && in_array( $data['comment_type'], array( 'pingback', 'trackback' ), true ) ) {
			return $data;
		}
		$message = self::blocked( $data['comment_author_email'], 'wp_comments' );
		if ( $message ) {
			wp_die(
				esc_html( $message ),
				esc_html__( 'Comment not posted', 'bouncelayer-email-verification' ),
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		return $data;
	}

	/**
	 * Profile email change in wp-admin.
	 *
	 * @param WP_Error $errors Errors.
	 * @param bool     $update True when editing an existing user.
	 * @param object   $user   User data being saved.
	 */
	public static function wp_profile( $errors, $update, $user ) {
		if ( ! $update || empty( $user->ID ) || empty( $user->user_email ) || $errors->get_error_code() ) {
			return;
		}
		$old = get_userdata( $user->ID );
		if ( $old && strtolower( $old->user_email ) === strtolower( $user->user_email ) ) {
			return;
		}
		$message = self::blocked( $user->user_email, 'wp_profile' );
		if ( $message ) {
			$errors->add( 'email', esc_html( $message ), array( 'form-field' => 'email' ) );
		}
	}

	/**
	 * WooCommerce My Account > Account details email change.
	 *
	 * @param WP_Error $errors Errors.
	 * @param object   $user   User data being saved.
	 */
	public static function woo_account_details( $errors, $user ) {
		self::wp_profile( $errors, true, $user );
	}

	/**
	 * WooCommerce classic checkout.
	 *
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Errors.
	 */
	public static function woo_checkout( $data, $errors ) {
		if ( empty( $data['billing_email'] ) || $errors->get_error_code() ) {
			return;
		}
		$message = self::blocked( $data['billing_email'], 'woo_checkout' );
		if ( $message ) {
			$errors->add( 'billing_email_validation', esc_html( $message ), array( 'id' => 'billing_email' ) );
		}
	}

	/**
	 * WooCommerce block checkout (Store API).
	 *
	 * @param WC_Order        $order   Order.
	 * @param WP_REST_Request $request Request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the address is blocked.
	 */
	public static function woo_block_checkout( $order, $request ) {
		$email   = '';
		$billing = $request instanceof WP_REST_Request ? $request->get_param( 'billing_address' ) : null;
		if ( is_array( $billing ) && ! empty( $billing['email'] ) ) {
			$email = $billing['email'];
		} elseif ( is_object( $order ) && method_exists( $order, 'get_billing_email' ) ) {
			$email = $order->get_billing_email();
		}
		if ( '' === $email ) {
			return;
		}
		$message = self::blocked( $email, 'woo_checkout' );
		if ( $message && class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'bouncelayer_email', esc_html( $message ), 400 );
		}
	}

	/**
	 * WooCommerce registration (My Account and "create account" at checkout).
	 *
	 * @param WP_Error $errors   Errors.
	 * @param string   $username Username.
	 * @param string   $email    Address.
	 * @return WP_Error
	 */
	public static function woo_register( $errors, $username, $email ) {
		return self::wp_register( $errors, $username, $email );
	}

	/**
	 * Contact Form 7 email fields.
	 *
	 * @param WPCF7_Validation $result Validation result.
	 * @param WPCF7_FormTag    $tag    Field.
	 * @return WPCF7_Validation
	 */
	public static function cf7( $result, $tag ) {
		if ( method_exists( $result, 'is_valid' ) && ! $result->is_valid( $tag->name ) ) {
			return $result;
		}
		$submission = class_exists( 'WPCF7_Submission' ) ? WPCF7_Submission::get_instance() : null;
		if ( ! $submission ) {
			return $result;
		}
		$value = $submission->get_posted_data( $tag->name );
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return $result;
		}
		$form    = $submission->get_contact_form();
		$message = self::blocked( $value, 'cf7:' . ( $form ? $form->id() : 0 ) );
		if ( $message ) {
			$result->invalidate( $tag, $message );
		}
		return $result;
	}

	/**
	 * WPForms email fields.
	 *
	 * @param int          $field_id     Field id.
	 * @param string|array $field_submit Submitted value (array when confirmation is on).
	 * @param array        $form_data    Form data.
	 */
	public static function wpforms( $field_id, $field_submit, $form_data ) {
		if ( ! function_exists( 'wpforms' ) ) {
			return;
		}
		$form_id = isset( $form_data['id'] ) ? absint( $form_data['id'] ) : 0;
		$process = method_exists( wpforms(), 'get' ) ? wpforms()->get( 'process' ) : wpforms()->process;
		if ( ! $process || ! empty( $process->errors[ $form_id ][ $field_id ] ) ) {
			return;
		}
		$value = is_array( $field_submit ) ? ( isset( $field_submit['primary'] ) ? $field_submit['primary'] : '' ) : $field_submit;
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return;
		}
		$message = self::blocked( $value, 'wpforms:' . $form_id );
		if ( $message ) {
			$process->errors[ $form_id ][ $field_id ] = esc_html( $message );
		}
	}

	/**
	 * Gravity Forms email fields.
	 *
	 * @param array    $result Validation result.
	 * @param mixed    $value  Submitted value.
	 * @param array    $form   Form.
	 * @param GF_Field $field  Field.
	 * @return array
	 */
	public static function gravityforms( $result, $value, $form, $field ) {
		if ( ! is_object( $field ) || 'email' !== $field->type || empty( $result['is_valid'] ) ) {
			return $result;
		}
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return $result;
		}
		$message = self::blocked( $value, 'gravityforms:' . ( isset( $form['id'] ) ? absint( $form['id'] ) : 0 ) );
		if ( $message ) {
			$result['is_valid'] = false;
			$result['message']  = esc_html( $message );
		}
		return $result;
	}

	/**
	 * Elementor Pro form email fields.
	 *
	 * @param array  $field        Field.
	 * @param object $record       Form record.
	 * @param object $ajax_handler Handler used to report errors.
	 */
	public static function elementor( $field, $record, $ajax_handler ) {
		if ( empty( $field['value'] ) || ! is_string( $field['value'] ) || ! is_object( $ajax_handler ) ) {
			return;
		}
		$message = self::blocked( $field['value'], 'elementor' );
		if ( $message ) {
			$ajax_handler->add_error( $field['id'], esc_html( $message ) );
		}
	}
}
