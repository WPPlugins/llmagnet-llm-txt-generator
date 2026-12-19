<?php
/**
 * Privacy & data governance.
 *
 * Centralizes the plugin's GDPR / privacy compliance layer:
 * - Usage analytics (Mixpanel) opt-in — separate from email consent.
 * - Email consent for lifecycle messages (Brevo via api.llmagnet.com).
 * - News/promo remote-feed opt-in (off by default).
 * - Data-retention setting + daily pruning of the bot analytics tables.
 * - WordPress personal data exporters/erasers for consent and email-log data.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy class
 */
class Privacy {
	/**
	 * Option storing the telemetry (Mixpanel usage analytics) opt-in consent.
	 * Default: off. Also gates Brevo contact sync and lifecycle emails.
	 *
	 * @var string
	 */
	const TELEMETRY_OPTION = 'llmagnet_telemetry_consent';

	/**
	 * Option storing consent to product emails (Brevo via api.llmagnet.com).
	 * Separate from Mixpanel usage analytics.
	 *
	 * @var string
	 */
	const EMAIL_OPTION = 'llmagnet_email_consent';

	/**
	 * Option storing consent to fetch product news / promo JSON from llmagnet-wp-news.
	 * Default: off. No remote GET until an administrator approves.
	 *
	 * @var string
	 */
	const NEWS_FEED_OPTION = 'llmagnet_news_feed_consent';

	/**
	 * Option storing the analytics data-retention window in days. 0 = keep forever.
	 *
	 * @var string
	 */
	const RETENTION_OPTION = 'llmagnet_data_retention_days';

	/**
	 * Cron hook for the daily analytics-pruning task.
	 *
	 * @var string
	 */
	const PRUNE_CRON_HOOK = 'llmagnet_privacy_data_prune';

	/**
	 * Default retention window (days) for bot visit / click logs.
	 *
	 * @var int
	 */
	const DEFAULT_RETENTION_DAYS = 365;

	/**
	 * Allowed retention values (days). 0 disables pruning.
	 *
	 * @var array
	 */
	const ALLOWED_RETENTION_DAYS = [ 0, 30, 90, 180, 365 ];

	/**
	 * Rows deleted per DELETE statement while pruning.
	 *
	 * @var int
	 */
	const PRUNE_BATCH_SIZE = 5000;

	/**
	 * Max DELETE batches per table per cron run (bounds long-running queries).
	 *
	 * @var int
	 */
	const PRUNE_MAX_BATCHES = 10;

	/**
	 * Initialize hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'init', [ $this, 'register_settings' ] );
		add_action( 'rest_api_init', [ $this, 'register_rest_routes' ] );
		add_filter( 'wp_privacy_personal_data_exporters', [ $this, 'register_exporter' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ $this, 'register_eraser' ] );

		// Pruning callback + self-healing schedule (activation hooks don't re-run on upgrades).
		add_action( self::PRUNE_CRON_HOOK, [ $this, 'prune_analytics_tables' ] );
		add_action( 'init', [ $this, 'maybe_schedule_prune_event' ] );

	}

	/* ---------------------------------------------------------------------
	 * Consent / settings accessors
	 * ------------------------------------------------------------------ */

	/**
	 * Whether the site owner has opted in to Mixpanel usage analytics.
	 *
	 * @return bool
	 */
	public static function is_telemetry_enabled() {
		return (bool) get_option( self::TELEMETRY_OPTION, false );
	}

	/**
	 * Whether the site owner has opted in to product emails.
	 *
	 * @return bool
	 */
	public static function is_email_consent_enabled() {
		return (bool) get_option( self::EMAIL_OPTION, false );
	}

	/**
	 * Whether the site owner has opted in to the remote news / promo feeds.
	 *
	 * @return bool
	 */
	public static function is_news_feed_consent_enabled() {
		return (bool) get_option( self::NEWS_FEED_OPTION, false );
	}

	/**
	 * Persist the telemetry opt-in choice (option stored with autoload off).
	 *
	 * @param bool $enabled Whether telemetry is allowed.
	 *
	 * @return void
	 */
	public static function set_telemetry_enabled( $enabled ) {
		$value = $enabled ? 1 : 0;
		if ( false === add_option( self::TELEMETRY_OPTION, $value, '', 'no' ) ) {
			update_option( self::TELEMETRY_OPTION, $value );
		}
	}

	/**
	 * Persist news / promo remote-feed consent (option stored with autoload off).
	 *
	 * @param bool $enabled Whether remote news and promo feeds may be fetched.
	 * @return void
	 */
	public static function set_news_feed_consent_enabled( $enabled ) {
		$value = $enabled ? 1 : 0;
		if ( false === add_option( self::NEWS_FEED_OPTION, $value, '', 'no' ) ) {
			update_option( self::NEWS_FEED_OPTION, $value );
		}
	}

	/**
	 * Persist the email opt-in choice. Opt-out unsubscribes the admin email.
	 *
	 * @param bool $enabled Whether product emails are allowed.
	 * @return void
	 */
	public static function set_email_consent_enabled( $enabled ) {
		$was   = self::is_email_consent_enabled();
		$value = $enabled ? 1 : 0;
		if ( false === add_option( self::EMAIL_OPTION, $value, '', 'no' ) ) {
			update_option( self::EMAIL_OPTION, $value );
		}

		if ( $enabled && ! $was ) {
			if ( ! wp_next_scheduled( 'llmagnet_brevo_site_identity_sync' ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'llmagnet_brevo_site_identity_sync' );
			}
		} elseif ( ! $enabled && $was ) {
			self::unsubscribe_lifecycle_contact();
		}
	}

	/**
	 * Ask the lifecycle broker to unsubscribe the site-owner email.
	 *
	 * @return void
	 */
	public static function unsubscribe_lifecycle_contact() {
		if ( ! class_exists( '\LLMagnet\Lifecycle\Brevo_Client' ) ) {
			return;
		}
		$email = sanitize_email( get_option( 'admin_email', '' ) );
		if ( ! is_email( $email ) ) {
			return;
		}
		$client = new \LLMagnet\Lifecycle\Brevo_Client();
		$client->unsubscribe_contact( $email );
	}

	/**
	 * Current retention window in days (0 = keep forever).
	 *
	 * @return int
	 */
	public static function get_retention_days() {
		$days = get_option( self::RETENTION_OPTION, null );
		if ( null === $days || false === $days ) {
			return self::DEFAULT_RETENTION_DAYS;
		}
		return max( 0, intval( $days ) );
	}

	/**
	 * Sanitize a retention-days value. Malformed input never becomes 0 (keep forever).
	 *
	 * @param mixed $value Raw input.
	 * @return int Allowed day count, or the currently stored value when input is not an integer.
	 */
	public static function sanitize_retention_days( $value ) {
		if ( ! is_numeric( $value ) || (string) (int) $value !== trim( (string) $value ) ) {
			return (int) get_option( self::RETENTION_OPTION, self::DEFAULT_RETENTION_DAYS );
		}

		$days = (int) $value;
		return in_array( $days, self::ALLOWED_RETENTION_DAYS, true ) ? $days : self::DEFAULT_RETENTION_DAYS;
	}

	/**
	 * Persist the retention window (option stored with autoload off).
	 *
	 * @param int $days Retention window in days; must be in ALLOWED_RETENTION_DAYS.
	 *
	 * @return bool Whether the value was accepted.
	 */
	public static function set_retention_days( $days ) {
		$days = self::sanitize_retention_days( $days );
		if ( ! in_array( $days, self::ALLOWED_RETENTION_DAYS, true ) ) {
			return false;
		}
		if ( false === add_option( self::RETENTION_OPTION, $days, '', 'no' ) ) {
			update_option( self::RETENTION_OPTION, $days );
		}
		return true;
	}

	/**
	 * Register options via the Settings API (sanitization + REST schema).
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'llmagnet_privacy',
			self::TELEMETRY_OPTION,
			[
				'type'              => 'boolean',
				'description'       => __( 'Allow LLMagnet to collect Mixpanel usage analytics from the admin dashboard.', 'llmagnet-llm-txt-generator' ),
				'sanitize_callback' => function ( $value ) {
					return rest_sanitize_boolean( $value ) ? 1 : 0;
				},
				'default'           => 0,
				'show_in_rest'      => false,
			]
		);

		register_setting(
			'llmagnet_privacy',
			self::EMAIL_OPTION,
			[
				'type'              => 'boolean',
				'description'       => __( 'Allow LLMagnet to email the site administrator about setup and first AI bot visits.', 'llmagnet-llm-txt-generator' ),
				'sanitize_callback' => function ( $value ) {
					return rest_sanitize_boolean( $value ) ? 1 : 0;
				},
				'default'           => 0,
				'show_in_rest'      => false,
			]
		);

		register_setting(
			'llmagnet_privacy',
			self::NEWS_FEED_OPTION,
			[
				'type'              => 'boolean',
				'description'       => __( 'Allow LLMagnet to load product news and notifications from an external feed.', 'llmagnet-llm-txt-generator' ),
				'sanitize_callback' => function ( $value ) {
					return rest_sanitize_boolean( $value ) ? 1 : 0;
				},
				'default'           => 0,
				'show_in_rest'      => false,
			]
		);

		register_setting(
			'llmagnet_privacy',
			self::RETENTION_OPTION,
			[
				'type'              => 'integer',
				'description'       => __( 'Number of days to retain AI bot visit and click logs (0 keeps them forever).', 'llmagnet-llm-txt-generator' ),
				'sanitize_callback' => [ __CLASS__, 'sanitize_retention_days' ],
				'default'           => self::DEFAULT_RETENTION_DAYS,
				'show_in_rest'      => false,
			]
		);

	}

	/* ---------------------------------------------------------------------
	 * REST endpoints (used by the onboarding wizard + future settings UI)
	 * ------------------------------------------------------------------ */

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		register_rest_route( 'llm-analytics/v1', '/privacy/settings', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'rest_get_settings' ],
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
		] );

		register_rest_route( 'llm-analytics/v1', '/privacy/settings', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_update_settings' ],
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
			'args'                => [
				'telemetry_enabled'    => [
					'required' => false,
					'type'     => 'boolean',
				],
				'email_enabled'        => [
					'required' => false,
					'type'     => 'boolean',
				],
				'news_feed_enabled'    => [
					'required' => false,
					'type'     => 'boolean',
				],
				'retention_days'       => [
					'required'          => false,
					'type'              => 'integer',
					'sanitize_callback' => [ __CLASS__, 'sanitize_retention_days' ],
					'validate_callback' => function ( $param ) {
						return in_array( self::sanitize_retention_days( $param ), self::ALLOWED_RETENTION_DAYS, true );
					},
				],
			],
		] );
	}

	/**
	 * GET /privacy/settings
	 *
	 * @return \WP_REST_Response
	 */
	public function rest_get_settings() {
		return new \WP_REST_Response( $this->get_settings_payload(), 200 );
	}

	/**
	 * POST /privacy/settings — partial update of privacy settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response
	 */
	public function rest_update_settings( \WP_REST_Request $request ) {
		if ( null !== $request->get_param( 'telemetry_enabled' ) ) {
			$enabled = rest_sanitize_boolean( $request->get_param( 'telemetry_enabled' ) );
			self::set_telemetry_enabled( $enabled );
		}

		if ( null !== $request->get_param( 'email_enabled' ) ) {
			self::set_email_consent_enabled( rest_sanitize_boolean( $request->get_param( 'email_enabled' ) ) );
		}

		if ( null !== $request->get_param( 'news_feed_enabled' ) ) {
			self::set_news_feed_consent_enabled( rest_sanitize_boolean( $request->get_param( 'news_feed_enabled' ) ) );
		}

		if ( null !== $request->get_param( 'retention_days' ) ) {
			self::set_retention_days( self::sanitize_retention_days( $request->get_param( 'retention_days' ) ) );
		}

		/**
		 * Extra privacy fields (e.g. Pro attribution) persist themselves here.
		 *
		 * @param \WP_REST_Request $request Request.
		 */
		do_action( 'llmagnet_privacy_settings_updated', $request );

		return new \WP_REST_Response(
			array_merge( [ 'success' => true ], $this->get_settings_payload() ),
			200
		);
	}

	/**
	 * Current privacy settings payload.
	 *
	 * @return array
	 */
	private function get_settings_payload() {
		$payload = [
			'telemetry_enabled' => self::is_telemetry_enabled(),
			'email_enabled'     => self::is_email_consent_enabled(),
			'news_feed_enabled' => self::is_news_feed_consent_enabled(),
			'retention_days'    => self::get_retention_days(),
		];

		/**
		 * Filter the privacy settings payload returned by REST.
		 *
		 * @param array $payload Settings.
		 */
		return apply_filters( 'llmagnet_privacy_settings', $payload );
	}

	/* ---------------------------------------------------------------------
	 * Data retention: daily pruning of analytics tables
	 * ------------------------------------------------------------------ */

	/**
	 * Ensure the daily prune event is scheduled (self-healing for upgrades).
	 *
	 * @return void
	 */
	public function maybe_schedule_prune_event() {
		if ( wp_next_scheduled( self::PRUNE_CRON_HOOK ) ) {
			return;
		}
		wp_schedule_event( strtotime( 'tomorrow 02:30:00' ), 'daily', self::PRUNE_CRON_HOOK );
	}

	/**
	 * Delete bot visit / page click rows older than the retention window.
	 *
	 * Runs daily via cron. Deletes in bounded batches to avoid long table locks
	 * on large sites.
	 *
	 * @return int Total rows deleted.
	 */
	public function prune_analytics_tables() {
		$days = self::get_retention_days();
		if ( $days <= 0 ) {
			return 0;
		}

		global $wpdb;

		// Internal whitelist: table/column names are never user input.
		$targets = [
			[
				'table'  => $wpdb->prefix . 'llm_bot_visits',
				'column' => 'visit_time',
			],
			[
				'table'  => $wpdb->prefix . 'llm_bot_page_clicks',
				'column' => 'click_time',
			],
		];

		$total_deleted = 0;

		foreach ( $targets as $target ) {
			if ( ! $this->table_exists( $target['table'] ) ) {
				continue;
			}

			for ( $batch = 0; $batch < self::PRUNE_MAX_BATCHES; $batch++ ) {
				$deleted = $wpdb->query(
					$wpdb->prepare(
						"DELETE FROM {$target['table']} WHERE {$target['column']} < DATE_SUB(NOW(), INTERVAL %d DAY) LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$days,
						self::PRUNE_BATCH_SIZE
					)
				);

				if ( ! $deleted ) {
					break;
				}

				$total_deleted += intval( $deleted );

				if ( intval( $deleted ) < self::PRUNE_BATCH_SIZE ) {
					break;
				}
			}
		}

		return $total_deleted;
	}

	/**
	 * Check whether a table exists.
	 *
	 * @param string $table Fully prefixed table name.
	 *
	 * @return bool
	 */
	private function table_exists( $table ) {
		global $wpdb;

		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s',
				DB_NAME,
				$table
			)
		);
	}

	/**
	 * Register a personal-data exporter.
	 *
	 * @param array $exporters Existing exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['llmagnet-consent'] = [
			'exporter_friendly_name' => __( 'LLMagnet consent and email log', 'llmagnet-llm-txt-generator' ),
			'callback'               => [ $this, 'export_personal_data' ],
		];
		return $exporters;
	}

	/**
	 * Register a personal-data eraser.
	 *
	 * @param array $erasers Existing erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['llmagnet-consent'] = [
			'eraser_friendly_name' => __( 'LLMagnet consent and email log', 'llmagnet-llm-txt-generator' ),
			'callback'             => [ $this, 'erase_personal_data' ],
		];
		return $erasers;
	}

	/**
	 * Export consent flags and lifecycle email-log rows for an email address.
	 *
	 * @param string $email_address Email being exported.
	 * @return array
	 */
	public function export_personal_data( $email_address ) {
		$data = [];
		$admin = sanitize_email( get_option( 'admin_email', '' ) );
		if ( is_email( $email_address ) && strtolower( $admin ) === strtolower( $email_address ) ) {
			$data[] = [
				'name'  => __( 'Usage analytics consent', 'llmagnet-llm-txt-generator' ),
				'value' => self::is_telemetry_enabled() ? 'yes' : 'no',
			];
			$data[] = [
				'name'  => __( 'Product email consent', 'llmagnet-llm-txt-generator' ),
				'value' => self::is_email_consent_enabled() ? 'yes' : 'no',
			];
			$data[] = [
				'name'  => __( 'News and notification feed consent', 'llmagnet-llm-txt-generator' ),
				'value' => self::is_news_feed_consent_enabled() ? 'yes' : 'no',
			];
			$data[] = [
				'name'  => __( 'WordPress admin email', 'llmagnet-llm-txt-generator' ),
				'value' => $admin,
			];
		}

		$log = get_option( 'llmagnet_lifecycle_email_log', [] );
		if ( is_array( $log ) ) {
			foreach ( $log as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$row_email = isset( $row['email'] ) ? sanitize_email( (string) $row['email'] ) : '';
				if ( $row_email && strtolower( $row_email ) === strtolower( $email_address ) ) {
					$data[] = [
						'name'  => __( 'Lifecycle email log entry', 'llmagnet-llm-txt-generator' ),
						'value' => wp_json_encode( $row ),
					];
				}
			}
		}

		return [
			'data' => [
				[
					'group_id'    => 'llmagnet-consent',
					'group_label' => __( 'LLMagnet', 'llmagnet-llm-txt-generator' ),
					'item_id'     => 'llmagnet-consent',
					'data'        => $data,
				],
			],
			'done' => true,
		];
	}

	/**
	 * Erase lifecycle email log/state for an email and revoke email consent.
	 *
	 * @param string $email_address Email being erased.
	 * @return array
	 */
	public function erase_personal_data( $email_address ) {
		$items_removed  = false;
		$admin          = sanitize_email( get_option( 'admin_email', '' ) );
		$is_admin_email = is_email( $email_address ) && strtolower( $admin ) === strtolower( $email_address );

		$log = get_option( 'llmagnet_lifecycle_email_log', [] );
		if ( is_array( $log ) ) {
			$kept = [];
			foreach ( $log as $row ) {
				$row_email = ( is_array( $row ) && isset( $row['email'] ) ) ? sanitize_email( (string) $row['email'] ) : '';
				if ( $row_email && strtolower( $row_email ) === strtolower( $email_address ) ) {
					$items_removed = true;
					continue;
				}
				$kept[] = $row;
			}
			if ( $items_removed ) {
				update_option( 'llmagnet_lifecycle_email_log', $kept, false );
			}
		}

		if ( $is_admin_email && self::is_email_consent_enabled() ) {
			self::set_email_consent_enabled( false );
			$items_removed = true;
		}

		return [
			'items_removed'  => $items_removed,
			'items_retained' => false,
			'messages'       => [],
			'done'           => true,
		];
	}
}
