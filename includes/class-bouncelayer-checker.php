<?php
/**
 * Decides whether an address is allowed: lists, cache, rate limit, API, rules.
 *
 * @package BounceLayer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The decision pipeline. It fails open: if the service can't answer, the address is allowed.
 */
class BounceLayer_Checker {

	const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Decisions already made in this request, keyed by address.
	 *
	 * @var array
	 */
	private static $memo = array();

	/**
	 * Checks one address.
	 *
	 * @param string $email   Address.
	 * @param string $context Form id, for filters.
	 * @param bool   $test    True for the admin test tool: skips the admin, cache and rate-limit shortcuts.
	 * @return array { action, reason, message, suggestion, status, credits_used }
	 */
	public static function check( $email, $context = 'custom', $test = false ) {
		$email = strtolower( trim( (string) $email ) );

		if ( '' === $email ) {
			return self::decision( 'allow', 'empty' );
		}
		if ( ! $test && isset( self::$memo[ $email ] ) ) {
			return self::$memo[ $email ];
		}

		$settings = BounceLayer_Settings::get();

		$should = true;
		if ( ! $test && ! empty( $settings['skip_admin'] ) && current_user_can( 'manage_options' ) ) {
			$should = false;
		}
		/**
		 * Filters whether an address is checked at all.
		 *
		 * @param bool   $should  True to check.
		 * @param string $email   Address.
		 * @param string $context Form id.
		 */
		if ( ! apply_filters( 'bouncelayer_should_check', $should, $email, $context ) ) {
			return self::decision( 'allow', 'skipped' );
		}

		$decision = self::decide( $email, $settings, $test );

		/**
		 * Filters the final decision for an address.
		 *
		 * @param array  $decision Decision array.
		 * @param string $email    Address.
		 * @param string $context  Form id.
		 */
		$decision = apply_filters( 'bouncelayer_decision', $decision, $email, $context );

		if ( ! $test ) {
			BounceLayer_Settings::bump( 'checked' );
			if ( 'block' === $decision['action'] ) {
				BounceLayer_Settings::bump( 'blocked' );
			}
			self::$memo[ $email ] = $decision;
		}
		return $decision;
	}

	/**
	 * The rules, in order.
	 *
	 * @param string $email    Normalised address.
	 * @param array  $settings Settings.
	 * @param bool   $test     Admin test mode.
	 * @return array
	 */
	private static function decide( $email, $settings, $test ) {
		if ( ! is_email( $email ) ) {
			return self::decision( 'block', 'invalid' );
		}
		$domain = substr( strrchr( $email, '@' ), 1 );

		$own = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( $own && self::domain_matches( $domain, preg_replace( '/^www\./', '', strtolower( $own ) ) ) ) {
			return self::decision( 'allow', 'own_domain' );
		}
		if ( self::listed( $email, $domain, $settings['allowlist'] ) ) {
			return self::decision( 'allow', 'allowlist' );
		}
		if ( self::listed( $email, $domain, $settings['blocklist'] ) ) {
			return self::decision( 'block', 'blocklist' );
		}

		$cache_key = 'bouncelayer_c_' . md5( $email );
		$result    = $test ? false : get_transient( $cache_key );
		$credits   = 0;

		if ( false === $result ) {
			if ( '' === BounceLayer_Settings::api_key() ) {
				return self::decision( 'allow', 'no_key' );
			}
			if ( ! $test && self::rate_limited( (int) $settings['ip_limit'] ) ) {
				return self::decision( 'allow', 'rate_limited' );
			}

			$response = BounceLayer_API::verify( $email, (int) $settings['timeout'] );
			$code     = $response['code'];

			if ( 402 === $code ) {
				BounceLayer_Settings::set_notice( 'no_credits' );
				return self::decision( 'allow', 'no_credits' );
			}
			if ( 401 === $code || 403 === $code ) {
				BounceLayer_Settings::set_notice( 'bad_key' );
				return self::decision( 'allow', 'bad_key' );
			}
			if ( 200 !== $code || empty( $response['data']['result'] ) ) {
				return self::decision( 'allow', 'service_unavailable' );
			}

			if ( get_option( BounceLayer_Settings::NOTICE ) ) {
				delete_option( BounceLayer_Settings::NOTICE );
			}
			$raw     = $response['data']['result'];
			$credits = isset( $response['data']['credits_used'] ) ? (int) $response['data']['credits_used'] : 0;
			$result  = array(
				'status'     => isset( $raw['status'] ) ? sanitize_key( $raw['status'] ) : 'unknown',
				'suggestion' => isset( $raw['did_you_mean'] ) ? sanitize_email( $raw['did_you_mean'] ) : '',
				'free'       => ! empty( $raw['is_free_provider'] ),
			);
			if ( 'unknown' !== $result['status'] ) {
				set_transient( $cache_key, $result, self::CACHE_TTL );
			}
		}

		$decision                 = self::apply_rules( $email, $result, $settings['block'] );
		$decision['credits_used'] = $credits;
		return $decision;
	}

	/**
	 * Maps an API result to allow or block.
	 *
	 * @param string $email  Address.
	 * @param array  $result { status, suggestion, free }.
	 * @param array  $block  Which results to block.
	 * @return array
	 */
	public static function apply_rules( $email, $result, $block ) {
		$status     = $result['status'];
		$suggestion = $result['suggestion'];

		if ( 'valid' !== $status && ! empty( $block['typo'] ) && $suggestion && $suggestion !== $email ) {
			return self::decision( 'block', 'typo', $status, $suggestion );
		}
		if ( 'invalid' === $status ) {
			return self::decision( 'block', 'invalid', $status );
		}
		if ( in_array( $status, array( 'disposable', 'do_not_mail', 'catch_all' ), true ) && ! empty( $block[ $status ] ) ) {
			return self::decision( 'block', $status, $status );
		}
		if ( ! empty( $result['free'] ) && ! empty( $block['free'] ) && 'unknown' !== $status ) {
			return self::decision( 'block', 'free', $status );
		}
		return self::decision( 'allow', $status, $status );
	}

	/**
	 * Builds a decision array.
	 *
	 * @param string $action     "allow" or "block".
	 * @param string $reason     Reason id.
	 * @param string $status     API status, if any.
	 * @param string $suggestion Suggested address, if any.
	 * @return array
	 */
	private static function decision( $action, $reason, $status = '', $suggestion = '' ) {
		return array(
			'action'       => $action,
			'reason'       => $reason,
			'status'       => $status,
			'suggestion'   => $suggestion,
			'message'      => 'block' === $action ? BounceLayer_Settings::message( $reason, $suggestion ) : '',
			'credits_used' => 0,
		);
	}

	/**
	 * Whether an address or its domain is on a list (one entry per line).
	 *
	 * @param string $email  Address.
	 * @param string $domain Domain.
	 * @param string $entries List text.
	 * @return bool
	 */
	private static function listed( $email, $domain, $entries ) {
		foreach ( preg_split( '/[\r\n,]+/', strtolower( (string) $entries ) ) as $entry ) {
			$entry = ltrim( trim( $entry ), '@' );
			if ( '' === $entry ) {
				continue;
			}
			if ( false !== strpos( $entry, '@' ) ? $entry === $email : self::domain_matches( $domain, $entry ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * True when $domain is $base or a subdomain of it.
	 *
	 * @param string $domain Domain to test.
	 * @param string $base   Listed domain.
	 * @return bool
	 */
	private static function domain_matches( $domain, $base ) {
		return $domain === $base || substr( $domain, -strlen( '.' . $base ) ) === '.' . $base;
	}

	/**
	 * Counts API checks per visitor IP so a bot can't spend the site's credits.
	 *
	 * @param int $limit Checks allowed per 10 minutes; 0 for no limit.
	 * @return bool True when over the limit.
	 */
	private static function rate_limited( $limit ) {
		if ( $limit <= 0 || empty( $_SERVER['REMOTE_ADDR'] ) ) {
			return false;
		}
		$ip    = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		$key   = 'bouncelayer_rl_' . md5( $ip . wp_salt( 'nonce' ) );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return true;
		}
		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
		return false;
	}
}
