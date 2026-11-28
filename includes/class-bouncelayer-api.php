<?php
/**
 * Calls to the BounceLayer API. This is the only place the plugin makes HTTP requests.
 *
 * @package BounceLayer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin wrapper around wp_remote_request.
 */
class BounceLayer_API {

	/**
	 * Sends a request to the API.
	 *
	 * @param string $method  HTTP method.
	 * @param string $path    Path under /api/v1, for example "/credits".
	 * @param array  $body    JSON body, or null.
	 * @param int    $timeout Seconds to wait.
	 * @param string $key     API key; defaults to the saved key.
	 * @return array { code: int (0 on network error), data: array|null }
	 */
	public static function request( $method, $path, $body = null, $timeout = 5, $key = null ) {
		if ( null === $key ) {
			$key = BounceLayer_Settings::api_key();
		}
		if ( '' === $key ) {
			return array(
				'code' => 401,
				'data' => null,
			);
		}

		$args = array(
			'method'     => $method,
			'timeout'    => max( 1, min( 10, (int) $timeout ) ),
			'user-agent' => 'BounceLayer-WordPress/' . BOUNCELAYER_VERSION . '; WordPress/' . get_bloginfo( 'version' ),
			'headers'    => array(
				'X-API-Key'            => $key,
				'Accept'               => 'application/json',
				'X-BounceLayer-Client' => 'wordpress/' . BOUNCELAYER_VERSION,
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$response = wp_remote_request( BOUNCELAYER_API_BASE . $path, $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'code' => 0,
				'data' => null,
			);
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'data' => is_array( $data ) ? $data : null,
		);
	}

	/**
	 * Verifies one address. Costs 1 credit unless the result is unknown.
	 *
	 * @param string $email   Address.
	 * @param int    $timeout Seconds to wait.
	 * @return array
	 */
	public static function verify( $email, $timeout ) {
		return self::request( 'POST', '/verify/single', array( 'email' => $email ), $timeout );
	}

	/**
	 * Reads the credit balance (free). Used to test a key.
	 *
	 * @param string $key Optional key to test instead of the saved one.
	 * @return array
	 */
	public static function credits( $key = null ) {
		return self::request( 'GET', '/credits', null, 10, $key );
	}
}
