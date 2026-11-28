<?php
/**
 * Stored settings, the API key and simple counters.
 *
 * @package BounceLayer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the plugin's options.
 */
class BounceLayer_Settings {

	const OPTION   = 'bouncelayer_settings';
	const KEY      = 'bouncelayer_api_key';
	const STATS    = 'bouncelayer_stats';
	const NOTICE   = 'bouncelayer_notice';
	const ACTIVATE = 'bouncelayer_activated';

	/**
	 * Form areas the plugin can protect: id => label.
	 *
	 * @return array
	 */
	public static function forms() {
		return array(
			'wp_register'  => __( 'WordPress registration', 'bouncelayer-email-verification' ),
			'wp_comments'  => __( 'Comments', 'bouncelayer-email-verification' ),
			'wp_profile'   => __( 'Profile email change', 'bouncelayer-email-verification' ),
			'woo_checkout' => __( 'WooCommerce checkout (classic and block)', 'bouncelayer-email-verification' ),
			'woo_register' => __( 'WooCommerce My Account registration', 'bouncelayer-email-verification' ),
			'cf7'          => __( 'Contact Form 7', 'bouncelayer-email-verification' ),
			'wpforms'      => __( 'WPForms', 'bouncelayer-email-verification' ),
			'gravityforms' => __( 'Gravity Forms', 'bouncelayer-email-verification' ),
			'elementor'    => __( 'Elementor Pro forms', 'bouncelayer-email-verification' ),
		);
	}

	/**
	 * Results that can be blocked: id => label. Invalid addresses are always blocked.
	 *
	 * @return array
	 */
	public static function rules() {
		return array(
			'disposable'  => __( 'Throwaway (disposable) addresses', 'bouncelayer-email-verification' ),
			'typo'        => __( 'Likely typos, with a suggested fix', 'bouncelayer-email-verification' ),
			'do_not_mail' => __( 'Risky addresses (role or flagged, such as info@)', 'bouncelayer-email-verification' ),
			'catch_all'   => __( 'Catch-all domains (mailbox cannot be confirmed)', 'bouncelayer-email-verification' ),
			'free'        => __( 'Free providers such as Gmail (for business-only forms)', 'bouncelayer-email-verification' ),
		);
	}

	/**
	 * Default visitor messages, keyed by reason.
	 *
	 * @return array
	 */
	public static function default_messages() {
		return array(
			'invalid'     => __( 'Please check your email address. We could not find that mailbox.', 'bouncelayer-email-verification' ),
			/* translators: %s: the suggested email address. */
			'typo'        => __( 'Did you mean %s?', 'bouncelayer-email-verification' ),
			'disposable'  => __( 'Please use a permanent email address. Temporary inboxes are not accepted.', 'bouncelayer-email-verification' ),
			'do_not_mail' => __( 'Please use your personal email address.', 'bouncelayer-email-verification' ),
			'catch_all'   => __( 'Please use your personal email address.', 'bouncelayer-email-verification' ),
			'free'        => __( 'Please use your work email address.', 'bouncelayer-email-verification' ),
			'blocklist'   => __( 'This email address cannot be used here.', 'bouncelayer-email-verification' ),
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		// Form ids are listed here without labels so this runs before translations load.
		return array(
			'forms'      => array(
				'wp_register'  => 1,
				'wp_comments'  => 0,
				'wp_profile'   => 1,
				'woo_checkout' => 1,
				'woo_register' => 1,
				'cf7'          => 1,
				'wpforms'      => 1,
				'gravityforms' => 1,
				'elementor'    => 1,
			),
			'block'      => array(
				'disposable'  => 1,
				'typo'        => 1,
				'do_not_mail' => 0,
				'catch_all'   => 0,
				'free'        => 0,
			),
			'allowlist'  => '',
			'blocklist'  => '',
			'messages'   => array(),
			'timeout'    => 5,
			'skip_admin' => 1,
			'ip_limit'   => 20,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$defaults = self::defaults();
		$settings = array_merge( $defaults, $saved );
		foreach ( array( 'forms', 'block' ) as $group ) {
			$settings[ $group ] = array_merge( $defaults[ $group ], is_array( $settings[ $group ] ) ? $settings[ $group ] : array() );
		}
		return $settings;
	}

	/**
	 * Visitor message for a reason, after the owner's edits and the filter.
	 *
	 * @param string $reason     Reason id.
	 * @param string $suggestion Suggested address, for typos.
	 * @return string
	 */
	public static function message( $reason, $suggestion = '' ) {
		$settings = self::get();
		$defaults = self::default_messages();
		$text     = '';
		if ( ! empty( $settings['messages'][ $reason ] ) ) {
			$text = $settings['messages'][ $reason ];
		} elseif ( isset( $defaults[ $reason ] ) ) {
			$text = $defaults[ $reason ];
		} else {
			$text = $defaults['invalid'];
		}
		if ( 'typo' === $reason ) {
			$text = str_replace( array( '{suggestion}', '%s' ), $suggestion, $text );
		}
		/**
		 * Filters the message a visitor sees when an address is blocked.
		 *
		 * @param string $text       Message.
		 * @param string $reason     Reason id.
		 * @param string $suggestion Suggested address, if any.
		 */
		return (string) apply_filters( 'bouncelayer_message', $text, $reason, $suggestion );
	}

	/**
	 * Whether a form area is switched on.
	 *
	 * @param string $form Form id.
	 * @return bool
	 */
	public static function form_enabled( $form ) {
		$settings = self::get();
		return ! empty( $settings['forms'][ $form ] );
	}

	/**
	 * The stored API key.
	 *
	 * @return string
	 */
	public static function api_key() {
		return (string) get_option( self::KEY, '' );
	}

	/**
	 * Saves the API key (not autoloaded).
	 *
	 * @param string $key API key.
	 */
	public static function set_api_key( $key ) {
		delete_option( self::KEY );
		if ( '' !== $key ) {
			add_option( self::KEY, $key, '', false );
		}
	}

	/**
	 * Adds to this month's counters.
	 *
	 * @param string $field "checked" or "blocked".
	 */
	public static function bump( $field ) {
		$month = gmdate( 'Y-m' );
		$stats = get_option( self::STATS, array() );
		if ( ! is_array( $stats ) || ! isset( $stats['month'] ) || $stats['month'] !== $month ) {
			$stats = array(
				'month'   => $month,
				'checked' => 0,
				'blocked' => 0,
			);
		}
		$stats[ $field ] = isset( $stats[ $field ] ) ? (int) $stats[ $field ] + 1 : 1;
		update_option( self::STATS, $stats, false );
	}

	/**
	 * This month's counters.
	 *
	 * @return array
	 */
	public static function stats() {
		$stats = get_option( self::STATS, array() );
		if ( ! is_array( $stats ) || ! isset( $stats['month'] ) || gmdate( 'Y-m' ) !== $stats['month'] ) {
			return array(
				'checked' => 0,
				'blocked' => 0,
			);
		}
		return array(
			'checked' => (int) $stats['checked'],
			'blocked' => (int) $stats['blocked'],
		);
	}

	/**
	 * Records a problem the admin should see ("no_credits" or "bad_key").
	 *
	 * @param string $code Notice code.
	 */
	public static function set_notice( $code ) {
		if ( get_option( self::NOTICE ) !== $code ) {
			update_option( self::NOTICE, $code, false );
		}
	}

	/**
	 * Runs on activation.
	 */
	public static function activate() {
		add_option( self::OPTION, self::defaults(), '', false );
		set_transient( self::ACTIVATE, 1, 30 );
	}
}
