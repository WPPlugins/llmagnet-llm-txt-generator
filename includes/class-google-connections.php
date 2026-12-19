<?php
/**
 * Google Analytics 4 + Search Console connection state and OAuth helpers.
 *
 * Production installs use the LLMagnet OAuth broker (api.llmagnet.com) so merchants
 * never configure Google client credentials. Direct Google OAuth remains available
 * when LLMAGNET_GOOGLE_CLIENT_ID and LLMAGNET_GOOGLE_CLIENT_SECRET are defined (local QA).
 *
 * Dashboard panels may use mock data until credentials and live API sync land.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persists GA4 / GSC connection metadata and encrypted refresh tokens.
 */
class Google_Connections {

	const OPTION = 'llmagnet_google_connections';

	const MOCK_OPTION = 'llmagnet_connections_mock_dashboard';

	const OAUTH_STATE_TRANSIENT_PREFIX = 'llmagnet_google_oauth_state_';

	const OAUTH_STATE_TTL = 600;

	const BROKER_CLIENT_HEADER = 'llmagnet-wp';

	const SOURCE_GA4 = 'ga4';

	const SOURCE_GSC = 'gsc';

	/** Google OAuth scopes per source (read-only). */
	const SCOPES = [
		self::SOURCE_GA4 => 'https://www.googleapis.com/auth/analytics.readonly',
		self::SOURCE_GSC => 'https://www.googleapis.com/auth/webmasters.readonly',
	];

	/**
	 * Whether this site uses direct Google OAuth (local dev / QA).
	 *
	 * @return bool
	 */
	public static function uses_direct_oauth(): bool {
		return defined( 'LLMAGNET_GOOGLE_CLIENT_ID' ) && LLMAGNET_GOOGLE_CLIENT_ID
			&& defined( 'LLMAGNET_GOOGLE_CLIENT_SECRET' ) && LLMAGNET_GOOGLE_CLIENT_SECRET;
	}

	/**
	 * Whether the LLMagnet broker may handle OAuth for this install.
	 *
	 * @return bool
	 */
	public static function broker_oauth_available(): bool {
		return (bool) apply_filters( 'llmagnet_google_broker_oauth_enabled', true );
	}

	/**
	 * Active OAuth mode for status / UI.
	 *
	 * @return string broker|direct
	 */
	public static function oauth_mode(): string {
		return self::uses_direct_oauth() ? 'direct' : 'broker';
	}

	/**
	 * Whether Connect can start (broker default, or direct credentials present).
	 *
	 * @return bool
	 */
	public static function is_oauth_configured(): bool {
		if ( self::uses_direct_oauth() ) {
			return true;
		}
		if ( self::direct_oauth_dev_requested() ) {
			return false;
		}
		return self::broker_oauth_available();
	}

	/**
	 * OAuth client ID from wp-config or filter.
	 *
	 * @return string
	 */
	public static function oauth_client_id(): string {
		if ( defined( 'LLMAGNET_GOOGLE_CLIENT_ID' ) && LLMAGNET_GOOGLE_CLIENT_ID ) {
			return (string) LLMAGNET_GOOGLE_CLIENT_ID;
		}
		$filtered = apply_filters( 'llmagnet_google_oauth_client_id', '' );
		if ( is_string( $filtered ) && $filtered !== '' ) {
			return $filtered;
		}
		$stored = get_option( 'llmagnet_google_oauth_client_id', '' );
		return is_string( $stored ) ? $stored : '';
	}

	/**
	 * OAuth client secret from wp-config or filter.
	 *
	 * @return string
	 */
	public static function oauth_client_secret(): string {
		if ( defined( 'LLMAGNET_GOOGLE_CLIENT_SECRET' ) && LLMAGNET_GOOGLE_CLIENT_SECRET ) {
			return (string) LLMAGNET_GOOGLE_CLIENT_SECRET;
		}
		$filtered = apply_filters( 'llmagnet_google_oauth_client_secret', '' );
		if ( is_string( $filtered ) && $filtered !== '' ) {
			return $filtered;
		}
		$stored = get_option( 'llmagnet_google_oauth_client_secret', '' );
		return is_string( $stored ) ? $stored : '';
	}

	/**
	 * Whether dashboard panels should serve mock/sample series.
	 *
	 * @return bool
	 */
	public static function mock_dashboard_enabled(): bool {
		if ( defined( 'LLMAGNET_CONNECTIONS_MOCK_DASHBOARD' ) ) {
			return (bool) LLMAGNET_CONNECTIONS_MOCK_DASHBOARD;
		}
		return (bool) get_option( self::MOCK_OPTION, false );
	}

	/**
	 * Admin URL used as Google OAuth redirect URI (direct dev mode only).
	 *
	 * @return string
	 */
	public static function oauth_redirect_uri(): string {
		return add_query_arg(
			[
				'page'         => 'llmagnet-ai-seo-connections',
				'google_oauth' => '1',
			],
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Broker OAuth base URLs, tried in order for start (first) and exchange (all).
	 *
	 * @return string[]
	 */
	public static function default_broker_base_urls(): array {
		return [
			'https://api.llmagnet.com',
			'https://llmagnet-api-server.vercel.app',
		];
	}

	/**
	 * Connection status for the admin UI.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_status(): array {
		$data = self::load();

		return [
			'oauth_configured'       => self::is_oauth_configured(),
			'oauth_mode'             => self::oauth_mode(),
			'mock_dashboard_enabled' => self::mock_dashboard_enabled(),
			'live_sync_enabled'      => Google_Connections_Sync::uses_live_data(),
			'sync_error'             => Google_Connections_Sync::get_last_error(),
			'oauth_blocker'          => self::oauth_blocker_message(),
			'ga4'                    => self::format_source_status( self::SOURCE_GA4, $data ),
			'gsc'                    => self::format_source_status( self::SOURCE_GSC, $data ),
		];
	}

	/**
	 * Whether at least one source is fully connected with a property selected.
	 *
	 * Used by live sync without calling get_status() (avoids recursion).
	 *
	 * @return bool
	 */
	public static function has_live_ready_source(): bool {
		$data = self::load();
		foreach ( [ self::SOURCE_GA4, self::SOURCE_GSC ] as $source ) {
			$row = isset( $data[ $source ] ) && is_array( $data[ $source ] ) ? $data[ $source ] : [];
			if (
				! empty( $row['connected'] )
				&& empty( $row['pending_pick'] )
				&& ! empty( $row['property_id'] )
			) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Human-readable blocker when Connect cannot start.
	 *
	 * @return string|null
	 */
	public static function oauth_blocker_message(): ?string {
		if ( self::uses_direct_oauth() ) {
			return null;
		}
		if ( self::direct_oauth_dev_requested() ) {
			return __(
				'Local direct Google OAuth requires LLMAGNET_GOOGLE_CLIENT_ID and LLMAGNET_GOOGLE_CLIENT_SECRET in wp-config. Production sites use LLMagnet secure Google Connect automatically — no merchant credentials needed.',
				'llmagnet-llm-txt-generator'
			);
		}
		if ( ! self::broker_oauth_available() ) {
			return __(
				'LLMagnet secure Google Connect is temporarily unavailable. Try again in a few minutes.',
				'llmagnet-llm-txt-generator'
			);
		}
		return null;
	}

	/**
	 * HTTPS wp-admin URL passed to the broker as return_url (API appends llmagnet_oauth=1&ticket…).
	 *
	 * @return string
	 */
	public static function broker_oauth_return_url(): string {
		return add_query_arg(
			[
				'page'   => 'llmagnet-ai-seo-connections',
				'action' => 'oauth_callback',
			],
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Begin OAuth — returns start_url for browser navigation.
	 *
	 * Broker: navigate to api …/oauth/google/start (API 302s to Google).
	 * Direct dev: Google OAuth URL when LLMAGNET_GOOGLE_CLIENT_* are set.
	 *
	 * @param string $source ga4|gsc.
	 * @return array|\WP_Error { start_url, source, mode }.
	 */
	public static function start_oauth( string $source ) {
		$source = self::normalize_source( $source );
		if ( is_wp_error( $source ) ) {
			return $source;
		}

		if ( ! self::is_oauth_configured() ) {
			return new \WP_Error(
				'llmagnet_google_oauth_unconfigured',
				self::oauth_blocker_message(),
				[ 'status' => 503 ]
			);
		}

		$state = wp_generate_password( 32, false, false );
		set_transient(
			self::OAUTH_STATE_TRANSIENT_PREFIX . $state,
			[
				'source'  => $source,
				'user_id' => get_current_user_id(),
				'created' => time(),
				'mode'    => self::uses_direct_oauth() ? 'direct' : 'broker',
			],
			self::OAUTH_STATE_TTL
		);

		if ( self::uses_direct_oauth() ) {
			$params = [
				'client_id'     => self::oauth_client_id(),
				'redirect_uri'  => self::oauth_redirect_uri(),
				'response_type' => 'code',
				'scope'         => self::SCOPES[ $source ],
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => $state,
			];

			return [
				'start_url' => add_query_arg( $params, 'https://accounts.google.com/o/oauth2/v2/auth' ),
				'source'    => $source,
				'mode'      => 'direct',
			];
		}

		$start_url = self::build_broker_start_url( $source, $state );
		if ( is_wp_error( $start_url ) ) {
			return $start_url;
		}

		return [
			'start_url' => $start_url,
			'source'    => $source,
			'mode'      => 'broker',
		];
	}

	/**
	 * Handle OAuth return redirects (broker ticket or direct Google code).
	 *
	 * @return void
	 */
	public static function maybe_handle_oauth_callback(): void {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'llmagnet-ai-seo-connections' !== llmagnet_query_arg( 'page' ) ) {
			return;
		}

		$llmagnet_oauth = llmagnet_query_arg( 'llmagnet_oauth' );

		if ( '1' === $llmagnet_oauth ) {
			self::handle_broker_oauth_return();
			return;
		}

		$google_oauth = llmagnet_query_arg( 'google_oauth' );
		if ( '' === $google_oauth ) {
			return;
		}

		self::handle_direct_oauth_return();
	}

	/**
	 * Disconnect a source.
	 *
	 * @param string $source ga4|gsc.
	 * @return true|\WP_Error
	 */
	public static function disconnect( string $source ) {
		$source = self::normalize_source( $source );
		if ( is_wp_error( $source ) ) {
			return $source;
		}

		$data = self::load();
		unset( $data[ $source ] );
		self::save( $data );
		Google_Connections_Sync::clear_cache();
		Google_Connections_Sync::schedule_if_needed();
		return true;
	}

	/**
	 * Save selected property / site after OAuth.
	 *
	 * @param string $source ga4|gsc.
	 * @param string $property_id Property or site resource name.
	 * @param string $property_name Display label.
	 * @return true|\WP_Error
	 */
	public static function set_property( string $source, string $property_id, string $property_name ) {
		$source = self::normalize_source( $source );
		if ( is_wp_error( $source ) ) {
			return $source;
		}

		$property_id   = sanitize_text_field( $property_id );
		$property_name = sanitize_text_field( $property_name );
		if ( $property_id === '' || $property_name === '' ) {
			return new \WP_Error(
				'llmagnet_google_property_required',
				__( 'Property ID and display name are required.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 400 ]
			);
		}

		$data = self::load();
		if ( empty( $data[ $source ]['connected'] ) ) {
			return new \WP_Error(
				'llmagnet_google_not_connected',
				__( 'Connect the source before choosing a property.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 400 ]
			);
		}

		$data[ $source ]['property_id']   = $property_id;
		$data[ $source ]['property_name'] = $property_name;
		$data[ $source ]['pending_pick']  = false;
		$data[ $source ]['last_sync']     = gmdate( 'c' );
		self::save( $data );
		Google_Connections_Sync::schedule_if_needed();
		Google_Connections_Sync::request_background_sync();

		return true;
	}

	/**
	 * List selectable properties for a connected source.
	 *
	 * @param string $source ga4|gsc.
	 * @return array<int, array{id: string, name: string}>|\WP_Error
	 */
	public static function list_properties( string $source ) {
		$source = self::normalize_source( $source );
		if ( is_wp_error( $source ) ) {
			return $source;
		}

		$data = self::load();
		if ( empty( $data[ $source ]['connected'] ) || empty( $data[ $source ]['tokens_enc'] ) ) {
			return new \WP_Error(
				'llmagnet_google_not_connected',
				__( 'Connect the source before listing properties.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 400 ]
			);
		}

		return Google_Connections_Api::list_properties( $source );
	}

	/**
	 * Dashboard payload (mock or placeholder live).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_dashboard(): array {
		$status = self::get_status();
		$ga4_on = ! empty( $status['ga4']['connected'] ) && empty( $status['ga4']['pending_pick'] );
		$gsc_on = ! empty( $status['gsc']['connected'] ) && empty( $status['gsc']['pending_pick'] );

		if ( self::mock_dashboard_enabled() || ! self::is_oauth_configured() ) {
			return self::mock_dashboard_payload( $ga4_on, $gsc_on );
		}

		if ( Google_Connections_Sync::uses_live_data() ) {
			$cached = Google_Connections_Sync::get_cached_dashboard();
			if ( is_array( $cached ) ) {
				return $cached;
			}

			$sync_error = Google_Connections_Sync::get_last_error();
			return [
				'is_mock'    => false,
				'ga4_active' => $ga4_on,
				'gsc_active' => $gsc_on,
				'message'    => $sync_error
					? $sync_error
					: __( 'No live metrics cached yet. Use Refresh dashboard to sync from Google.', 'llmagnet-llm-txt-generator' ),
			];
		}

		return [
			'is_mock'    => false,
			'ga4_active' => $ga4_on,
			'gsc_active' => $gsc_on,
			'message'    => __( 'Connect GA4 or Search Console and choose a property to load live metrics. Mock dashboard mode is off.', 'llmagnet-llm-txt-generator' ),
		];
	}

	/**
	 * Update last_sync timestamp for a source after a successful metrics pull.
	 *
	 * @param string $source ga4|gsc.
	 * @return void
	 */
	public static function touch_last_sync( string $source ): void {
		$source = self::normalize_source( $source );
		if ( is_wp_error( $source ) ) {
			return;
		}

		$data = self::load();
		if ( empty( $data[ $source ]['connected'] ) ) {
			return;
		}

		$data[ $source ]['last_sync'] = gmdate( 'c' );
		self::save( $data );
	}

	/**
	 * Sanitize QA preview override from the admin URL.
	 *
	 * @param string $raw empty|partial|full.
	 * @return string|null
	 */
	public static function sanitize_preview_state( string $raw ): ?string {
		$allowed = [ 'empty', 'partial', 'full' ];
		return in_array( $raw, $allowed, true ) ? $raw : null;
	}

	/**
	 * Whether direct Google OAuth is forced without credentials (dev escape hatch opt-in).
	 *
	 * @return bool
	 */
	private static function direct_oauth_dev_requested(): bool {
		if ( defined( 'LLMAGNET_GOOGLE_OAUTH_DIRECT' ) && LLMAGNET_GOOGLE_OAUTH_DIRECT ) {
			return true;
		}
		return (bool) apply_filters( 'llmagnet_google_oauth_force_direct', false );
	}

	/**
	 * Build broker /oauth/google/start URL for browser navigation (API responds 302 to Google).
	 *
	 * @param string $source ga4|gsc.
	 * @param string $state  CSRF state token.
	 * @return string|\WP_Error Broker start URL.
	 */
	private static function build_broker_start_url( string $source, string $state ) {
		$site_url   = home_url( '/' );
		$return_url = self::broker_oauth_return_url();

		$return_check = self::validate_broker_return_url( $return_url );
		if ( is_wp_error( $return_check ) ) {
			return $return_check;
		}

		$params = [
			'source'     => $source,
			'site_url'   => $site_url,
			'return_url' => $return_url,
			'state'      => $state,
		];

		$bases = apply_filters( 'llmagnet_google_oauth_broker_bases', self::default_broker_base_urls() );
		$base  = 'https://api.llmagnet.com';
		if ( is_array( $bases ) ) {
			foreach ( $bases as $candidate ) {
				if ( is_string( $candidate ) && $candidate !== '' ) {
					$base = untrailingslashit( $candidate );
					break;
				}
			}
		}

		return add_query_arg( $params, trailingslashit( $base ) . 'oauth/google/start' );
	}

	/**
	 * Validate broker return_url: HTTPS, same origin, under /wp-admin/.
	 *
	 * @param string $return_url Admin callback URL sent to the broker.
	 * @return true|\WP_Error
	 */
	private static function validate_broker_return_url( string $return_url ) {
		$parsed = wp_parse_url( $return_url );
		if ( ! is_array( $parsed ) || empty( $parsed['host'] ) || empty( $parsed['path'] ) ) {
			return new \WP_Error(
				'llmagnet_google_return_url_invalid',
				__( 'Invalid OAuth return URL for this site.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 500 ]
			);
		}

		$home_scheme    = wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );
		$requires_https = 'https' === $home_scheme || ( function_exists( 'is_ssl' ) && is_ssl() );
		if ( $requires_https && ( $parsed['scheme'] ?? '' ) !== 'https' ) {
			return new \WP_Error(
				'llmagnet_google_return_url_not_https',
				__( 'Google Connect requires HTTPS for the WordPress admin return URL.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 500 ]
			);
		}

		if ( ! str_contains( $parsed['path'], '/wp-admin/' ) ) {
			return new \WP_Error(
				'llmagnet_google_return_url_not_admin',
				__( 'Google Connect return URL must be under wp-admin.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 500 ]
			);
		}

		$site_host   = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$admin_host  = wp_parse_url( admin_url(), PHP_URL_HOST );
		$return_host = $parsed['host'];
		if ( ! is_string( $site_host ) || ! is_string( $admin_host ) || $return_host !== $site_host || $return_host !== $admin_host ) {
			return new \WP_Error(
				'llmagnet_google_return_url_origin',
				__( 'Google Connect return URL must match this WordPress site origin.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 500 ]
			);
		}

		return true;
	}

	/**
	 * Complete broker OAuth after redirect with llmagnet_oauth=1&ticket&source&state.
	 *
	 * @return void
	 */
	private static function handle_broker_oauth_return(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$error = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : '';
		if ( $error !== '' ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$error_description = isset( $_GET['error_description'] )
				? sanitize_text_field( wp_unslash( $_GET['error_description'] ) )
				: '';
			$message             = $error_description !== ''
				? $error_description
				: sprintf(
					/* translators: %s: OAuth error code from broker */
					__( 'Google sign-in was cancelled or failed (%s).', 'llmagnet-llm-txt-generator' ),
					$error
				);
			self::redirect_with_notice( 'error', $message );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ticket = isset( $_GET['ticket'] ) ? sanitize_text_field( wp_unslash( $_GET['ticket'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state  = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$return_source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '';

		if ( $ticket === '' || $state === '' || $return_source === '' ) {
			self::redirect_with_notice( 'error', __( 'Missing OAuth response from LLMagnet Connect.', 'llmagnet-llm-txt-generator' ) );
		}

		$pending = get_transient( self::OAUTH_STATE_TRANSIENT_PREFIX . $state );
		delete_transient( self::OAUTH_STATE_TRANSIENT_PREFIX . $state );

		if ( ! is_array( $pending ) || empty( $pending['source'] ) || (int) ( $pending['user_id'] ?? 0 ) !== get_current_user_id() ) {
			self::redirect_with_notice( 'error', __( 'OAuth session expired. Try connecting again.', 'llmagnet-llm-txt-generator' ) );
		}

		$source = self::normalize_source( (string) $pending['source'] );
		if ( is_wp_error( $source ) ) {
			self::redirect_with_notice( 'error', $source->get_error_message() );
		}

		if ( $return_source !== $source ) {
			self::redirect_with_notice( 'error', __( 'OAuth source mismatch. Try connecting again.', 'llmagnet-llm-txt-generator' ) );
		}

		$tokens = self::exchange_broker_ticket( $ticket );
		if ( is_wp_error( $tokens ) ) {
			self::redirect_with_notice( 'error', $tokens->get_error_message() );
		}

		self::finalize_oauth_connection( $source, $tokens );
	}

	/**
	 * Complete direct Google OAuth after redirect with an authorization code.
	 *
	 * @return void
	 */
	private static function handle_direct_oauth_return(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$error = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : '';
		if ( $error !== '' ) {
			self::redirect_with_notice(
				'error',
				sprintf(
					/* translators: %s: Google OAuth error code */
					__( 'Google sign-in was cancelled or failed (%s).', 'llmagnet-llm-txt-generator' ),
					$error
				)
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';

		if ( $code === '' || $state === '' ) {
			self::redirect_with_notice( 'error', __( 'Missing OAuth response from Google.', 'llmagnet-llm-txt-generator' ) );
		}

		$pending = get_transient( self::OAUTH_STATE_TRANSIENT_PREFIX . $state );
		delete_transient( self::OAUTH_STATE_TRANSIENT_PREFIX . $state );

		if ( ! is_array( $pending ) || empty( $pending['source'] ) || (int) ( $pending['user_id'] ?? 0 ) !== get_current_user_id() ) {
			self::redirect_with_notice( 'error', __( 'OAuth session expired. Try connecting again.', 'llmagnet-llm-txt-generator' ) );
		}

		$source = self::normalize_source( (string) $pending['source'] );
		if ( is_wp_error( $source ) ) {
			self::redirect_with_notice( 'error', $source->get_error_message() );
		}

		$tokens = self::exchange_code_for_tokens( $code );
		if ( is_wp_error( $tokens ) ) {
			self::redirect_with_notice( 'error', $tokens->get_error_message() );
		}

		self::finalize_oauth_connection( $source, $tokens );
	}

	/**
	 * Persist encrypted tokens and redirect to property picker.
	 *
	 * @param string               $source ga4|gsc.
	 * @param array<string, mixed> $tokens Token payload.
	 * @return never
	 */
	private static function finalize_oauth_connection( string $source, array $tokens ): void {
		if ( ! isset( $tokens['created_at'] ) ) {
			$tokens['created_at'] = time();
		}
		if ( ! isset( $tokens['expires_at'] ) && ! empty( $tokens['expires_in'] ) ) {
			$tokens['expires_at'] = (int) $tokens['created_at'] + (int) $tokens['expires_in'];
		}

		$data            = self::load();
		$data[ $source ] = [
			'connected'     => true,
			'property_id'   => '',
			'property_name' => '',
			'tokens_enc'    => self::encrypt_tokens( $tokens ),
			'connected_at'  => gmdate( 'c' ),
			'last_sync'     => null,
			'pending_pick'  => true,
		];
		self::save( $data );

		// Open the property picker without a banner — the modal is the next step.
		self::redirect_to_connections( [ 'pick' => $source ] );
	}

	/**
	 * @param string $source ga4|gsc.
	 * @param array<string, mixed> $data Stored option payload.
	 * @return array<string, mixed>
	 */
	private static function format_source_status( string $source, array $data ): array {
		$row = isset( $data[ $source ] ) && is_array( $data[ $source ] ) ? $data[ $source ] : [];

		$connected = ! empty( $row['connected'] );
		$pending   = ! empty( $row['pending_pick'] );

		return [
			'connected'     => $connected && ! $pending,
			'pending_pick'  => $connected && $pending,
			'property_id'   => isset( $row['property_id'] ) ? (string) $row['property_id'] : '',
			'property_name' => isset( $row['property_name'] ) ? (string) $row['property_name'] : '',
			'last_sync'     => isset( $row['last_sync'] ) ? (string) $row['last_sync'] : null,
			'connected_at'  => isset( $row['connected_at'] ) ? (string) $row['connected_at'] : null,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function load(): array {
		$raw = get_option( self::OPTION, [] );
		return is_array( $raw ) ? $raw : [];
	}

	/**
	 * @param array<string, mixed> $data Connection payload.
	 * @return void
	 */
	private static function save( array $data ): void {
		update_option( self::OPTION, $data, false );
	}

	/**
	 * Exchange broker one-time ticket for Google tokens via api.llmagnet.com.
	 *
	 * @param string $ticket One-time ticket from broker redirect.
	 * @return array|\WP_Error Token payload.
	 */
	private static function exchange_broker_ticket( string $ticket ) {
		$ticket = trim( $ticket );
		if ( $ticket === '' ) {
			return new \WP_Error(
				'llmagnet_google_ticket_required',
				__( 'Missing OAuth ticket.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 400 ]
			);
		}

		$endpoints = apply_filters( 'llmagnet_google_oauth_broker_bases', self::default_broker_base_urls() );
		$body      = wp_json_encode( [ 'ticket' => $ticket ] );
		$last_msg  = __( 'Could not exchange OAuth ticket for tokens.', 'llmagnet-llm-txt-generator' );

		foreach ( (array) $endpoints as $base ) {
			if ( ! is_string( $base ) || $base === '' ) {
				continue;
			}

			$response = wp_remote_post(
				trailingslashit( untrailingslashit( $base ) ) . 'oauth/google/exchange',
				[
					'timeout' => 20,
					'headers' => [
						'Content-Type' => 'application/json',
						'Accept'       => 'application/json',
						'X-LLM-Client' => self::BROKER_CLIENT_HEADER,
					],
					'body'    => $body,
				]
			);

			if ( is_wp_error( $response ) ) {
				$last_msg = $response->get_error_message();
				continue;
			}

			$code_http = (int) wp_remote_retrieve_response_code( $response );
			$decoded   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( $code_http >= 400 || ! is_array( $decoded ) || empty( $decoded['access_token'] ) ) {
				if ( is_array( $decoded ) && ! empty( $decoded['error'] ) ) {
					$last_msg = is_string( $decoded['error'] ) ? $decoded['error'] : $last_msg;
				} elseif ( is_array( $decoded ) && ! empty( $decoded['message'] ) ) {
					$last_msg = (string) $decoded['message'];
				}
				continue;
			}

			return $decoded;
		}

		return new \WP_Error( 'llmagnet_google_broker_exchange', $last_msg, [ 'status' => 502 ] );
	}

	/**
	 * @param string $code Authorization code.
	 * @return array|\WP_Error Token payload from Google.
	 */
	private static function exchange_code_for_tokens( string $code ) {
		$response = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			[
				'timeout' => 20,
				'body'    => [
					'code'          => $code,
					'client_id'     => self::oauth_client_id(),
					'client_secret' => self::oauth_client_secret(),
					'redirect_uri'  => self::oauth_redirect_uri(),
					'grant_type'    => 'authorization_code',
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
				: __( 'Could not exchange OAuth code for tokens.', 'llmagnet-llm-txt-generator' );
			return new \WP_Error( 'llmagnet_google_token_exchange', $msg, [ 'status' => 502 ] );
		}

		return $body;
	}

	/**
	 * @param array<string, mixed> $tokens Raw Google token response.
	 * @return string|false Encrypted JSON blob.
	 */
	private static function encrypt_tokens( array $tokens ) {
		return Secret_Store::encrypt_to_option_value( wp_json_encode( $tokens ) );
	}

	/**
	 * Redirect back to the Connections admin screen.
	 *
	 * @param array<string, string> $extra Query args.
	 * @return never
	 */
	private static function redirect_to_connections( array $extra = [] ): void {
		$args = array_merge(
			[
				'page' => 'llmagnet-ai-seo-connections',
			],
			$extra
		);
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * @param string $type success|error.
	 * @param string $message Admin notice text.
	 * @param array<string, string> $extra Query args.
	 * @return never
	 */
	private static function redirect_with_notice( string $type, string $message, array $extra = [] ): void {
		self::redirect_to_connections(
			array_merge(
				[
					'llmagnet_conn_notice' => $type,
					'llmagnet_conn_msg'    => rawurlencode( $message ),
				],
				$extra
			)
		);
	}

	/**
	 * @param string $source Raw source slug.
	 * @return string|\WP_Error
	 */
	private static function normalize_source( string $source ) {
		$source = strtolower( sanitize_key( $source ) );
		if ( ! in_array( $source, [ self::SOURCE_GA4, self::SOURCE_GSC ], true ) ) {
			return new \WP_Error(
				'llmagnet_google_invalid_source',
				__( 'Unknown connection source.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 400 ]
			);
		}
		return $source;
	}

	/**
	 * Sample dashboard used behind LLMAGNET_CONNECTIONS_MOCK_DASHBOARD.
	 *
	 * @param bool $ga4_on GA4 connected.
	 * @param bool $gsc_on GSC connected.
	 * @return array<string, mixed>
	 */
	private static function mock_dashboard_payload( bool $ga4_on, bool $gsc_on ): array {
		$payload = [
			'is_mock'    => true,
			'range_days' => 28,
			'ga4_active' => $ga4_on,
			'gsc_active' => $gsc_on,
		];

		if ( $ga4_on ) {
			$payload['ga4'] = [
				'kpis' => [
					'ai_referrals'  => [ 'value' => 1284, 'delta' => '+18% vs prior' ],
					'top_ai_source' => [ 'value' => 'ChatGPT', 'note' => '42% of AI sessions' ],
				],
				'series' => [
					[ 'date' => '2026-08-14', 'ai' => 32, 'other' => 18 ],
					[ 'date' => '2026-08-21', 'ai' => 38, 'other' => 20 ],
					[ 'date' => '2026-08-28', 'ai' => 44, 'other' => 19 ],
					[ 'date' => '2026-09-04', 'ai' => 52, 'other' => 22 ],
				],
				'landing_pages' => [
					[ 'path' => '/pricing', 'sessions' => 312 ],
					[ 'path' => '/blog/ai-visibility', 'sessions' => 198 ],
					[ 'path' => '/docs/llms-txt', 'sessions' => 141 ],
					[ 'path' => '/products/widget', 'sessions' => 96 ],
				],
			];
		}

		if ( $gsc_on ) {
			$payload['gsc'] = [
				'kpis' => [
					'clicks'       => [ 'value' => 6902, 'delta' => '+9%' ],
					'avg_position' => [ 'value' => 14.2, 'delta' => '+1.1' ],
				],
				'queries' => [
					[
						'query'       => 'llms.txt wordpress',
						'clicks'      => 420,
						'impressions' => 6100,
						'position'    => 8.4,
						'note'        => 'AI overview',
					],
					[
						'query'       => 'ai bot analytics',
						'clicks'      => 188,
						'impressions' => 2400,
						'position'    => 12.1,
						'note'        => '',
					],
					[
						'query'       => 'woocommerce ucp',
						'clicks'      => 96,
						'impressions' => 1100,
						'position'    => 19.0,
						'note'        => 'AI overview',
					],
					[
						'query'       => 'schema json-ld seo',
						'clicks'      => 71,
						'impressions' => 980,
						'position'    => 15.3,
						'note'        => '',
					],
				],
			];
		}

		return $payload;
	}
}
