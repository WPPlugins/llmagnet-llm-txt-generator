<?php
/**
 * Decrypt and refresh Google OAuth tokens stored by Google_Connections.
 *
 * Live GA4/GSC API calls need a valid access_token. Direct dev OAuth can refresh
 * via Google token endpoint when LLMAGNET_GOOGLE_CLIENT_* are set. Production
 * broker OAuth still needs a broker refresh endpoint (see Google_Connections_Sync).
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Token access layer for Connections live sync.
 */
class Google_Connections_Tokens {

	const TOKEN_REFRESH_BUFFER = 300;

	/**
	 * Read decrypted token payload for a connected source.
	 *
	 * @param string $source ga4|gsc.
	 * @return array<string, mixed>|null
	 */
	public static function get_tokens( string $source ): ?array {
		$data = get_option( Google_Connections::OPTION, [] );
		if ( ! is_array( $data ) || empty( $data[ $source ]['tokens_enc'] ) ) {
			return null;
		}

		$plain = Secret_Store::decrypt_from_option_value( (string) $data[ $source ]['tokens_enc'] );
		if ( $plain === '' ) {
			return null;
		}

		$decoded = json_decode( $plain, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Persist refreshed token payload back to the connection option.
	 *
	 * @param string               $source ga4|gsc.
	 * @param array<string, mixed> $tokens Token payload.
	 * @return bool
	 */
	public static function save_tokens( string $source, array $tokens ): bool {
		$data = get_option( Google_Connections::OPTION, [] );
		if ( ! is_array( $data ) || empty( $data[ $source ]['connected'] ) ) {
			return false;
		}

		$encrypted = Secret_Store::encrypt_to_option_value( wp_json_encode( $tokens ) );
		if ( false === $encrypted ) {
			return false;
		}

		$data[ $source ]['tokens_enc'] = $encrypted;
		return update_option( Google_Connections::OPTION, $data, false );
	}

	/**
	 * Return a valid access token, refreshing when expired (direct OAuth only today).
	 *
	 * @param string $source ga4|gsc.
	 * @return string|\WP_Error Access token.
	 */
	public static function get_valid_access_token( string $source ) {
		$tokens = self::get_tokens( $source );
		if ( ! is_array( $tokens ) || empty( $tokens['access_token'] ) ) {
			return new \WP_Error(
				'llmagnet_google_tokens_missing',
				__( 'Google tokens are missing for this connection.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 400 ]
			);
		}

		if ( ! self::token_expired( $tokens ) ) {
			return (string) $tokens['access_token'];
		}

		if ( Google_Connections::uses_direct_oauth() ) {
			return self::refresh_direct_tokens( $source, $tokens );
		}

		return self::refresh_broker_tokens( $source, $tokens );
	}

	/**
	 * @param array<string, mixed> $tokens Token payload.
	 * @return bool
	 */
	private static function token_expired( array $tokens ): bool {
		if ( empty( $tokens['expires_at'] ) && ! empty( $tokens['expires_in'] ) ) {
			$created    = isset( $tokens['created_at'] ) ? (int) $tokens['created_at'] : time();
			$expires_at = $created + (int) $tokens['expires_in'];
		} else {
			$expires_at = isset( $tokens['expires_at'] ) ? (int) $tokens['expires_at'] : 0;
		}

		if ( $expires_at <= 0 ) {
			return false;
		}

		return time() >= ( $expires_at - self::TOKEN_REFRESH_BUFFER );
	}

	/**
	 * Refresh tokens via Google OAuth token endpoint (direct dev mode).
	 *
	 * @param string               $source ga4|gsc.
	 * @param array<string, mixed> $tokens Existing token payload.
	 * @return string|\WP_Error
	 */
	private static function refresh_direct_tokens( string $source, array $tokens ) {
		if ( empty( $tokens['refresh_token'] ) ) {
			return new \WP_Error(
				'llmagnet_google_refresh_token_missing',
				__( 'Reconnect Google to refresh expired tokens.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 400 ]
			);
		}

		$response = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			[
				'timeout' => 20,
				'body'    => [
					'client_id'     => Google_Connections::oauth_client_id(),
					'client_secret' => Google_Connections::oauth_client_secret(),
					'refresh_token' => (string) $tokens['refresh_token'],
					'grant_type'    => 'refresh_token',
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code_http = (int) wp_remote_retrieve_response_code( $response );
		$body      = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code_http >= 400 || ! is_array( $body ) || empty( $body['access_token'] ) ) {
			$msg = is_array( $body ) && ! empty( $body['error_description'] )
				? (string) $body['error_description']
				: __( 'Could not refresh Google OAuth tokens.', 'llmagnet-llm-txt-generator' );
			return new \WP_Error( 'llmagnet_google_token_refresh', $msg, [ 'status' => 502 ] );
		}

		$merged = array_merge(
			$tokens,
			$body,
			[
				'created_at' => time(),
				'expires_at' => time() + (int) ( $body['expires_in'] ?? 3600 ),
			]
		);

		if ( empty( $merged['refresh_token'] ) && ! empty( $tokens['refresh_token'] ) ) {
			$merged['refresh_token'] = $tokens['refresh_token'];
		}

		if ( ! self::save_tokens( $source, $merged ) ) {
			return new \WP_Error(
				'llmagnet_google_token_persist',
				__( 'Refreshed tokens could not be saved.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 500 ]
			);
		}

		return (string) $merged['access_token'];
	}

	/**
	 * Refresh tokens via LLMagnet broker (api.llmagnet.com) when access expires.
	 *
	 * @param string               $source ga4|gsc.
	 * @param array<string, mixed> $tokens Existing token payload.
	 * @return string|\WP_Error
	 */
	private static function refresh_broker_tokens( string $source, array $tokens ) {
		if ( empty( $tokens['refresh_token'] ) ) {
			return new \WP_Error(
				'llmagnet_google_refresh_token_missing',
				__( 'Google access expired. Disconnect and reconnect Search Console / GA4 to continue.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 400 ]
			);
		}

		$body = wp_json_encode(
			[
				'refresh_token' => (string) $tokens['refresh_token'],
				'source'        => $source,
				'site_url'      => home_url( '/' ),
			]
		);

		$endpoints  = apply_filters( 'llmagnet_google_oauth_broker_bases', Google_Connections::default_broker_base_urls() );
		$broker_404 = true;
		$last_msg   = __(
			'Google access expired and the LLMagnet broker refresh endpoint is not available yet. Disconnect and reconnect, or use direct OAuth (LLMAGNET_GOOGLE_CLIENT_ID / LLMAGNET_GOOGLE_CLIENT_SECRET) for development testing.',
			'llmagnet-llm-txt-generator'
		);

		foreach ( (array) $endpoints as $base ) {
			if ( ! is_string( $base ) || $base === '' ) {
				continue;
			}

			$response = wp_remote_post(
				trailingslashit( untrailingslashit( $base ) ) . 'oauth/google/refresh',
				[
					'timeout' => 20,
					'headers' => [
						'Content-Type' => 'application/json',
						'Accept'       => 'application/json',
						'X-LLM-Client' => Google_Connections::BROKER_CLIENT_HEADER,
					],
					'body'    => $body,
				]
			);

			if ( is_wp_error( $response ) ) {
				$last_msg = $response->get_error_message();
				continue;
			}

			$code_http = (int) wp_remote_retrieve_response_code( $response );
			if ( 404 === $code_http ) {
				continue;
			}
			$broker_404 = false;

			$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( $code_http >= 400 || ! is_array( $decoded ) || empty( $decoded['access_token'] ) ) {
				if ( is_array( $decoded ) && ! empty( $decoded['message'] ) ) {
					$last_msg = (string) $decoded['message'];
				} elseif ( is_array( $decoded ) && ! empty( $decoded['error'] ) ) {
					$last_msg = is_string( $decoded['error'] ) ? $decoded['error'] : $last_msg;
				}
				continue;
			}

			$merged = array_merge(
				$tokens,
				$decoded,
				[
					'created_at' => time(),
					'expires_at' => time() + (int) ( $decoded['expires_in'] ?? 3600 ),
				]
			);
			if ( empty( $merged['refresh_token'] ) && ! empty( $tokens['refresh_token'] ) ) {
				$merged['refresh_token'] = $tokens['refresh_token'];
			}

			if ( ! self::save_tokens( $source, $merged ) ) {
				return new \WP_Error(
					'llmagnet_google_token_persist',
					__( 'Refreshed tokens could not be saved.', 'llmagnet-llm-txt-generator' ),
					[ 'status' => 500 ]
				);
			}

			return (string) $merged['access_token'];
		}

		if ( $broker_404 ) {
			return new \WP_Error(
				'llmagnet_google_broker_refresh_unavailable',
				$last_msg,
				[ 'status' => 502, 'broker_refresh' => 'missing' ]
			);
		}

		return new \WP_Error( 'llmagnet_google_broker_refresh', $last_msg, [ 'status' => 502 ] );
	}
}
