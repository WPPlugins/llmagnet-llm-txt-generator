<?php
/**
 * Live GA4 + GSC dashboard sync.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Orchestrates Connections live sync and dashboard cache.
 */
class Google_Connections_Sync {

	const CACHE_OPTION = 'llmagnet_google_connections_dashboard_cache';

	const ERROR_OPTION = 'llmagnet_google_connections_sync_error';

	const CRON_HOOK = 'llmagnet_google_connections_sync';

	const CRON_SCHEDULE = 'twicedaily';

	/**
	 * Whether live Google API calls should run (property lists + metrics).
	 *
	 * Default: on when at least one source is fully connected and mock dashboard is off.
	 * Override with LLMAGNET_CONNECTIONS_LIVE_SYNC or llmagnet_connections_live_sync_enabled.
	 *
	 * @return bool
	 */
	public static function uses_live_data(): bool {
		if ( Google_Connections::mock_dashboard_enabled() ) {
			return false;
		}

		if ( defined( 'LLMAGNET_CONNECTIONS_LIVE_SYNC' ) ) {
			return (bool) LLMAGNET_CONNECTIONS_LIVE_SYNC;
		}

		if ( has_filter( 'llmagnet_connections_live_sync_enabled' ) ) {
			return (bool) apply_filters( 'llmagnet_connections_live_sync_enabled', false );
		}

		return Google_Connections::has_live_ready_source();
	}

	/**
	 * Queue a near-term cron sync without blocking admin REST responses.
	 *
	 * @return void
	 */
	public static function request_background_sync(): void {
		if ( ! self::uses_live_data() ) {
			return;
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 1, self::CRON_HOOK );
		}

		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Back-compat alias for uses_live_data().
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		return self::uses_live_data();
	}

	/**
	 * Register cron handler.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( self::CRON_HOOK, [ self::class, 'run_scheduled_sync' ] );
	}

	/**
	 * Schedule sync when live data is active.
	 *
	 * @return void
	 */
	public static function schedule_if_needed(): void {
		if ( ! self::uses_live_data() ) {
			self::unschedule();
			return;
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::CRON_SCHEDULE, self::CRON_HOOK );
		}
	}

	/**
	 * Clear scheduled sync jobs.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Cron entry point.
	 *
	 * @return void
	 */
	public static function run_scheduled_sync(): void {
		if ( ! self::uses_live_data() ) {
			return;
		}

		$result = self::sync_all();
		if ( is_wp_error( $result ) ) {
			do_action( 'llmagnet_google_connections_sync_failed', $result );
		}
	}

	/**
	 * Return cached dashboard payload when present.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_cached_dashboard(): ?array {
		$raw = get_option( self::CACHE_OPTION, null );
		return is_array( $raw ) ? $raw : null;
	}

	/**
	 * Last sync error message for admin status.
	 *
	 * @return string|null
	 */
	public static function get_last_error(): ?string {
		$raw = get_option( self::ERROR_OPTION, '' );
		return is_string( $raw ) && $raw !== '' ? $raw : null;
	}

	/**
	 * Sync all connected sources into the dashboard cache.
	 *
	 * @return array<string, mixed>|\WP_Error Dashboard payload written to cache.
	 */
	public static function sync_all() {
		if ( ! self::uses_live_data() ) {
			return new \WP_Error(
				'llmagnet_google_live_sync_disabled',
				__( 'Live GA4/GSC sync is inactive. Connect a source, choose a property, and ensure mock dashboard mode is off.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 403 ]
			);
		}

		$status  = Google_Connections::get_status();
		$ga4_on  = ! empty( $status['ga4']['connected'] );
		$gsc_on  = ! empty( $status['gsc']['connected'] );
		$payload = [
			'is_mock'    => false,
			'range_days' => Google_Connections_Api::RANGE_DAYS,
			'ga4_active' => $ga4_on,
			'gsc_active' => $gsc_on,
			'synced_at'  => gmdate( 'c' ),
		];
		$errors  = [];

		if ( $ga4_on ) {
			$ga4 = Google_Connections_Api::fetch_ga4_dashboard(
				Google_Connections::SOURCE_GA4,
				(string) $status['ga4']['property_id']
			);
			if ( is_wp_error( $ga4 ) ) {
				$errors['ga4'] = $ga4->get_error_message();
			} else {
				$payload['ga4'] = $ga4;
				Google_Connections::touch_last_sync( Google_Connections::SOURCE_GA4 );
			}
		}

		if ( $gsc_on ) {
			$gsc = Google_Connections_Api::fetch_gsc_dashboard(
				Google_Connections::SOURCE_GSC,
				(string) $status['gsc']['property_id']
			);
			if ( is_wp_error( $gsc ) ) {
				$errors['gsc'] = $gsc->get_error_message();
			} else {
				$payload['gsc'] = $gsc;
				Google_Connections::touch_last_sync( Google_Connections::SOURCE_GSC );
			}
		}

		if ( $errors !== [] ) {
			$message = implode(
				' ',
				array_map(
					static function ( string $source, string $msg ): string {
						return strtoupper( $source ) . ': ' . $msg;
					},
					array_keys( $errors ),
					array_values( $errors )
				)
			);
			update_option( self::ERROR_OPTION, $message, false );

			if ( empty( $payload['ga4'] ) && empty( $payload['gsc'] ) ) {
				return new \WP_Error(
					'llmagnet_google_live_sync_failed',
					$message,
					[ 'status' => 502, 'errors' => $errors ]
				);
			}

			$payload['message'] = $message;
		} else {
			delete_option( self::ERROR_OPTION );
		}

		update_option( self::CACHE_OPTION, $payload, false );
		self::schedule_if_needed();

		return $payload;
	}

	/**
	 * Clear cached dashboard metrics and sync errors.
	 *
	 * @return void
	 */
	public static function clear_cache(): void {
		delete_option( self::CACHE_OPTION );
		delete_option( self::ERROR_OPTION );
	}
}
