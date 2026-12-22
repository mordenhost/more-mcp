<?php

namespace Mordenhost_MCP\OAuth;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Client_Metadata {

	const MAX_BODY_BYTES = 65536;

	const MAX_REDIRECT_URIS = 20;

	const DEFAULT_NAME = 'MCP Client';

	const AUTH_METHODS = array( 'none', 'client_secret_post' );

	public static function grant_types(): array {
		return array( 'authorization_code', 'refresh_token', Device_Flow::GRANT_TYPE );
	}

	public static function from_json( $raw ) {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return new \WP_Error( 'invalid_request', 'Invalid JSON body.' );
		}
		if ( strlen( $raw ) > self::MAX_BODY_BYTES ) {
			return new \WP_Error( 'invalid_request', 'The registration document is too large.' );
		}
		$body = json_decode( $raw, true );
		if ( ! is_array( $body ) ) {
			return new \WP_Error( 'invalid_request', 'Invalid JSON body.' );
		}
		return self::sanitize( $body );
	}

	public static function sanitize( array $body ) {
		$name = isset( $body['client_name'] ) && is_string( $body['client_name'] ) ? sanitize_text_field( $body['client_name'] ) : '';
		$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 255 ) : substr( $name, 0, 255 );
		if ( '' === $name ) {
			$name = self::DEFAULT_NAME;
		}

		$redirect_uris = array();
		if ( isset( $body['redirect_uris'] ) ) {
			if ( ! is_array( $body['redirect_uris'] ) ) {
				return new \WP_Error( 'invalid_redirect_uri', 'redirect_uris must be a list of URIs.' );
			}
			if ( count( $body['redirect_uris'] ) > self::MAX_REDIRECT_URIS ) {
				return new \WP_Error( 'invalid_redirect_uri', 'Too many redirect URIs (at most ' . self::MAX_REDIRECT_URIS . ').' );
			}
			foreach ( $body['redirect_uris'] as $uri ) {
				$clean = is_string( $uri ) ? esc_url_raw( trim( $uri ) ) : '';
				if ( '' === $clean || ! Loopback::is_acceptable( $clean ) ) {
					return new \WP_Error( 'invalid_redirect_uri', 'Redirect URIs must be localhost or HTTPS.' );
				}
				$redirect_uris[] = $clean;
			}
			$redirect_uris = array_values( array_unique( $redirect_uris ) );
		}

		$grant_types = array();
		if ( isset( $body['grant_types'] ) && is_array( $body['grant_types'] ) ) {
			foreach ( $body['grant_types'] as $grant ) {
				if ( is_string( $grant ) && in_array( $grant, self::grant_types(), true ) && ! in_array( $grant, $grant_types, true ) ) {
					$grant_types[] = $grant;
				}
			}
		}
		if ( empty( $grant_types ) ) {
			$grant_types = array( 'authorization_code' );
		}

		$auth_method = isset( $body['token_endpoint_auth_method'] ) && is_string( $body['token_endpoint_auth_method'] )
			? $body['token_endpoint_auth_method']
			: 'none';
		if ( ! in_array( $auth_method, self::AUTH_METHODS, true ) ) {
			$auth_method = 'none';
		}

		return array(
			'client_name'                => $name,
			'redirect_uris'              => $redirect_uris,
			'grant_types'                => $grant_types,
			'token_endpoint_auth_method' => $auth_method,
		);
	}
}
