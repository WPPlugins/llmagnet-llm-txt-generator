<?php
/**
 * Lifecycle Emails Manager
 *
 * Orchestrates triggered lifecycle emails including:
 * - Event-based emails (E-02 on first bot visit)
 * - Time-based emails (E-01 via cron)
 * - Wrapper for all email sends
 * - Deduplication and state management
 *
 * @package LLMagnet
 * @since 1.0.0
 */

namespace LLMagnet\Lifecycle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lifecycle_Emails class
 */
class Lifecycle_Emails {
	/**
	 * Brevo list ID for install-time contact sync.
	 *
	 * @var int
	 */
	const INSTALL_LIST_ID = 10;

	/**
	 * Single event hook used to sync site identity to Brevo.
	 *
	 * @var string
	 */
	const SITE_IDENTITY_SYNC_HOOK = 'llmagnet_brevo_site_identity_sync';

	/**
	 * Contact attribute used for the site URL in Brevo.
	 *
	 * @var string
	 */
	const CONTACT_WEBSITE_ATTRIBUTE = 'WEBSITE';

	/**
	 * Company attribute label for storing the site URL.
	 *
	 * @var string
	 */
	const COMPANY_DOMAIN_ATTRIBUTE_LABEL = 'domain';

	/**
	 * Company attribute label for storing the platform/industry.
	 *
	 * @var string
	 */
	const COMPANY_INDUSTRY_ATTRIBUTE_LABEL = 'industry';

	/**
	 * Company attribute label for onboarding completion flag.
	 *
	 * @var string
	 */
	const COMPANY_ONBOARDING_COMPLETED_ATTRIBUTE_LABEL = 'onboarding_completed';

	/**
	 * Company attribute label for the visibility score.
	 *
	 * @var string
	 */
	const COMPANY_VISIBILITY_SCORE_ATTRIBUTE_LABEL = 'visibility_score';

	/**
	 * Brevo client instance
	 *
	 * @var Brevo_Client
	 */
	private $brevo_client;

	/**
	 * Email state manager
	 *
	 * @var Email_State
	 */
	private $email_state;

	/**
	 * Email log manager
	 *
	 * @var Email_Log
	 */
	private $email_log;

	/**
	 * Analytics instance (if available)
	 *
	 * @var mixed
	 */
	private $analytics;

	/**
	 * Visibility score instance (if available)
	 *
	 * @var mixed
	 */
	private $visibility_score;

	/**
	 * Email definitions
	 *
	 * @var array
	 */
	private $email_definitions = [];

	const LAST_SEND_STATE_KEY = 'lifecycle_last_send_at';

	const SEND_COOLDOWN = DAY_IN_SECONDS;

	/**
	 * Constructor
	 *
	 * @param Brevo_Client $brevo_client Brevo client instance
	 * @param Email_State  $email_state Email state manager
	 * @param Email_Log    $email_log Email log manager
	 * @param mixed        $analytics Optional analytics instance
	 * @param mixed        $visibility_score Optional visibility score instance
	 */
	public function __construct(
		Brevo_Client $brevo_client,
		Email_State $email_state,
		Email_Log $email_log,
		$analytics = null,
		$visibility_score = null
	) {
		$this->brevo_client = $brevo_client;
		$this->email_state = $email_state;
		$this->email_log = $email_log;
		$this->analytics = $analytics;
		$this->visibility_score = $visibility_score;

		$this->setup_email_definitions();
	}

	/**
	 * Initialize hooks for lifecycle emails
	 */
	public function init() {
		// Event-based: First bot visit
		add_action( 'llmagnet_first_bot_visit_detected', [ $this, 'handle_first_bot_visit' ] );

		// Time-based: Cron scan for scheduled emails
		add_action( 'llmagnet_lifecycle_email_scan', [ $this, 'scan_scheduled_emails' ] );

		// Single-event sync for site identity in Brevo.
		add_action( self::SITE_IDENTITY_SYNC_HOOK, [ $this, 'run_site_identity_sync' ] );

		// Company metadata updates.
		add_action( 'llmagnet_onboarding_completed', [ $this, 'handle_onboarding_completed' ] );
		add_action( 'llmagnet_visibility_score_updated', [ $this, 'handle_visibility_score_updated' ] );

		$this->maybe_schedule_site_identity_sync();
	}

	/**
	 * Setup email definitions
	 *
	 * Centralizes template IDs and configuration for all lifecycle emails
	 */
	private function setup_email_definitions() {
		$this->email_definitions = [
			'e01_onboarding_incomplete' => [
				'name'                  => 'E-01: Onboarding Incomplete',
				'template_id_option'    => 'llmagnet_brevo_template_e01',
				'send_once'             => true,
				'type'                  => 'time-based',
				'default_template_id'   => 6, // Will be set from option or fallback
			],
			'e02_first_bot_visit' => [
				'name'                  => 'E-02: First Bot Visit',
				'template_id_option'    => 'llmagnet_brevo_template_e02',
				'send_once'             => true,
				'type'                  => 'event-based',
				'default_template_id'   => 8,
			],
		];
	}

	/**
	 * Get template ID for an email key
	 *
	 * @param string $email_key Email key
	 *
	 * @return int Template ID or 0 if not configured
	 */
	private function get_template_id( $email_key ) {
		if ( ! isset( $this->email_definitions[ $email_key ] ) ) {
			return 0;
		}

		$def = $this->email_definitions[ $email_key ];
		$option_name = isset( $def['template_id_option'] ) ? $def['template_id_option'] : '';

		if ( ! empty( $option_name ) ) {
			$template_id = intval( get_option( $option_name, 0 ) );
			if ( $template_id > 0 ) {
				return $template_id;
			}
		}

		return isset( $def['default_template_id'] ) ? $def['default_template_id'] : 0;
	}

	/**
	 * Public site hostname (no scheme) for lifecycle templates, e.g. linking PAGE_TITLE to PAGE_PATH.
	 *
	 * @return string Host like "example.com", or empty if not parseable.
	 */
	private function get_site_domain_for_lifecycle_email() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return '';
		}
		return strtolower( $host );
	}

	/**
	 * Add DOMAIN to template params (sent on every lifecycle transactional email).
	 *
	 * @param array $payload Existing template parameters.
	 *
	 * @return array
	 */
	private function with_domain_in_lifecycle_payload( array $payload ) {
		$payload['DOMAIN'] = $this->get_site_domain_for_lifecycle_email();
		return $payload;
	}

	/**
	 * Handle first bot visit event
	 *
	 * Called via hook when a bot visit is first detected and logged.
	 *
	 * @param array $visit_data {
	 *     @type string $bot_name Bot name
	 *     @type string $page_path Page path visited
	 *     @type string $page_title Page title
	 *     @type int    $visit_time Timestamp of visit
	 *     @type string $user_agent User agent string
	 * }
	 */
	public function handle_first_bot_visit( array $visit_data ) {
		$this->maybe_send_e02_first_bot_visit( $visit_data );
	}

	/**
	 * Scan for time-based emails that should be sent
	 *
	 * Called via cron hook. Evaluates trigger conditions and sends eligible emails.
	 */
	public function scan_scheduled_emails() {
		if ( ! $this->brevo_lifecycle_allowed() ) {
			return;
		}

		$this->maybe_send_e01_onboarding_incomplete();
	}

	/**
	 * Sync the lifecycle recipient to Brevo once after install.
	 *
	 * @return void
	 */
	public function maybe_sync_install_contact( $force = false ) {
		return $this->sync_site_identity( $force, 'activation' );
	}

	/**
	 * Run a scheduled Brevo site identity sync.
	 *
	 * @return void
	 */
	public function run_site_identity_sync() {
		$this->sync_site_identity( false, 'scheduled' );
	}

	/**
	 * Mark the synced Brevo company as onboarding-complete.
	 *
	 * @return void
	 */
	public function handle_onboarding_completed() {
		if ( ! $this->brevo_lifecycle_allowed() ) {
			return;
		}

		$this->sync_site_identity( true, 'onboarding_completed' );
	}

	/**
	 * Push the current visibility score into the synced Brevo company.
	 *
	 * @param int $score Visibility score.
	 *
	 * @return void
	 */
	public function handle_visibility_score_updated( $score ) {
		if ( ! $this->brevo_lifecycle_allowed() ) {
			return;
		}

		unset( $score );
		$this->sync_site_identity( true, 'visibility_score_update' );
	}

	/**
	 * Schedule a one-off site identity sync when the plugin version
	 * or site identity data changed.
	 *
	 * @return void
	 */
	public function maybe_schedule_site_identity_sync() {
		if ( ! $this->brevo_lifecycle_allowed() || ! $this->should_sync_site_identity() ) {
			return;
		}

		if ( wp_next_scheduled( self::SITE_IDENTITY_SYNC_HOOK ) ) {
			return;
		}

		wp_schedule_single_event(
			time() + MINUTE_IN_SECONDS,
			self::SITE_IDENTITY_SYNC_HOOK
		);
	}

	/**
	 * Sync the site owner contact and company details to Brevo.
	 *
	 * @param bool   $force   Whether to bypass sync guards.
	 * @param string $trigger Trigger source for logging.
	 *
	 * @return array
	 */
	private function sync_site_identity( $force = false, $trigger = 'automatic' ) {
		if ( ! $this->should_sync_site_identity( $force ) ) {
			return [
				'success' => true,
				'skipped' => true,
			];
		}

		$site_identity = $this->get_site_identity_data();
		$recipient = $site_identity['recipient'];
		if ( empty( $recipient ) ) {
			$this->email_log->log_attempt(
				'install_contact_sync',
				'',
				0,
				Email_Log::STATUS_SKIPPED,
				'No valid site owner email for Brevo sync',
				'',
				[
					'trigger' => $trigger,
				]
			);
			return [
				'success'       => false,
				'error_message' => 'No valid site owner email for Brevo sync',
			];
		}

		if ( ! $this->brevo_client->is_configured() ) {
			$this->email_log->log_attempt(
				'install_contact_sync',
				$recipient,
				0,
				Email_Log::STATUS_SKIPPED,
				'Brevo API not configured',
				'',
				[
					'trigger' => $trigger,
				]
			);
			return [
				'success'       => false,
				'error_message' => 'Brevo API key not configured',
			];
		}

		$contact_result = $this->upsert_site_owner_contact( $site_identity );
		if ( ! $contact_result['success'] ) {
			$this->email_log->log_attempt(
				'install_contact_sync',
				$recipient,
				0,
				Email_Log::STATUS_FAILED,
				'Contact sync failed: ' . $contact_result['error_message'],
				'',
				[
					'trigger' => $trigger,
				]
			);
			return $contact_result;
		}

		$this->email_log->log_attempt(
			'install_contact_sync',
			$recipient,
			0,
			Email_Log::STATUS_SUCCESS,
			'',
			isset( $contact_result['provider_id'] ) ? $contact_result['provider_id'] : '',
			[
				'trigger' => $trigger,
			]
		);

		$this->email_state->set( 'brevo_contact_synced', true );
		$this->email_state->set( 'brevo_contact_synced_at', current_time( 'timestamp' ) );
		$this->email_state->set( 'brevo_contact_email', $recipient );
		$this->email_state->set( 'brevo_site_identity_signature', $this->build_site_identity_signature( $site_identity ) );
		$this->email_state->set( 'brevo_site_identity_synced_version', LLMAGNET_AISEO_VERSION );

		return [
			'success' => true,
		];
	}

	/**
	 * Determine if the current site identity still needs a Brevo sync.
	 *
	 * @param bool $force Whether to bypass sync guards.
	 *
	 * @return bool
	 */
	/**
	 * Whether Brevo contact sync and lifecycle emails may run.
	 *
	 * Gated by the separate email consent (`llmagnet_email_consent`).
	 *
	 * @return bool
	 */
	private function brevo_lifecycle_allowed() {
		return class_exists( '\LLMagnet_AI_SEO_Optimizer\Privacy' )
			&& \LLMagnet_AI_SEO_Optimizer\Privacy::is_email_consent_enabled();
	}

	private function should_sync_site_identity( $force = false ) {
		if ( ! $this->brevo_lifecycle_allowed() ) {
			return false;
		}

		if ( $force ) {
			return true;
		}

		$signature = $this->build_site_identity_signature( $this->get_site_identity_data() );
		$stored_signature = (string) $this->email_state->get( 'brevo_site_identity_signature', '' );
		$stored_version = (string) $this->email_state->get( 'brevo_site_identity_synced_version', '' );
		$is_synced = (bool) $this->email_state->get( 'brevo_contact_synced', false );

		return ! (
			$is_synced &&
			$stored_signature === $signature &&
			$stored_version === LLMAGNET_AISEO_VERSION
		);
	}

	/**
	 * Resolve the current site identity payload used for Brevo sync.
	 *
	 * @return array
	 */
	private function get_site_identity_data() {
		return [
			'recipient'  => $this->resolve_site_owner_email(),
			'site_name'  => wp_specialchars_decode( get_bloginfo( 'name' ) ),
			'site_url'   => home_url( '/' ),
			'admin_email'=> sanitize_email( get_option( 'admin_email', '' ) ),
		];
	}

	/**
	 * Resolve the email address of the site owner.
	 *
	 * @return string
	 */
	private function resolve_site_owner_email() {
		$admin_email = sanitize_email( get_option( 'admin_email', '' ) );
		if ( ! empty( $admin_email ) && is_email( $admin_email ) ) {
			return $admin_email;
		}

		return resolve_transactional_recipient();
	}

	/**
	 * Build a stable signature for the current site identity state.
	 *
	 * @param array $site_identity Site identity payload.
	 *
	 * @return string
	 */
	private function build_site_identity_signature( array $site_identity ) {
		return md5( wp_json_encode( $site_identity ) );
	}

	/**
	 * Create or update the Brevo contact for the site owner.
	 *
	 * @param array $site_identity Site identity payload.
	 *
	 * @return array
	 */
	private function upsert_site_owner_contact( array $site_identity ) {
		return $this->brevo_client->upsert_contact( $site_identity['recipient'] );
	}

	/**
	 * E-01: onboarding reminder.
	 *
	 * @return void
	 */
	private function maybe_send_e01_onboarding_incomplete() {
		if ( ! $this->brevo_lifecycle_allowed() ) {
			return;
		}

		$email_key = 'e01_onboarding_incomplete';

		// Check if already sent
		if ( $this->email_state->was_sent( $email_key ) ) {
			return;
		}

		// Get install timestamp
		$install_ts = get_option( 'llmagnet_install_timestamp', 0 );
		if ( ! $install_ts ) {
			// Not yet installed or no timestamp
			return;
		}

		// Check if onboarding is completed
		$onboarding_state = get_option( 'llmagnet_onboarding_state', [] );
		if ( ! empty( $onboarding_state['completed'] ) ) {
			// Onboarding already completed, no need to send
			return;
		}

		// Get recipient
		$recipient = resolve_transactional_recipient();
		if ( empty( $recipient ) ) {
			$this->email_log->log_attempt(
				$email_key,
				'',
				$this->get_template_id( $email_key ),
				Email_Log::STATUS_SKIPPED,
				'No valid recipient'
			);
			return;
		}

		// Prepare payload
		$payload = [
			'SITE_NAME' => wp_specialchars_decode( get_bloginfo( 'name' ) ),
			'ADMIN_URL' => admin_url(),
		];

		// Send email
		$this->send_lifecycle_email( $email_key, $recipient, $payload );
	}

	/**
	 * E-02: Send on first bot visit
	 *
	 * Trigger: Bot visit is detected and logged
	 * Timing: Immediately on event
	 * Send once: Yes
	 *
	 * @param array $visit_data Bot visit data
	 */
	private function maybe_send_e02_first_bot_visit( array $visit_data ) {
		if ( ! $this->brevo_lifecycle_allowed() ) {
			return;
		}

		$email_key = 'e02_first_bot_visit';

		// Check if already sent
		if ( $this->email_state->was_sent( $email_key ) ) {
			return;
		}

		// Get recipient
		$recipient = resolve_transactional_recipient();
		if ( empty( $recipient ) ) {
			$this->email_log->log_attempt(
				$email_key,
				'',
				$this->get_template_id( $email_key ),
				Email_Log::STATUS_SKIPPED,
				'No valid recipient',
				'',
				[]
			);
			return;
		}

		// Prepare payload with visit data (DOMAIN added in send_lifecycle_email for all emails).
		$payload = [
			'SITE_NAME'  => wp_specialchars_decode( get_bloginfo( 'name' ) ),
			'BOT_NAME'   => isset( $visit_data['bot_name'] ) ? $visit_data['bot_name'] : 'AI Bot',
			'PAGE_PATH'  => isset( $visit_data['page_path'] ) ? $visit_data['page_path'] : '/',
			'PAGE_TITLE' => isset( $visit_data['page_title'] ) ? $visit_data['page_title'] : 'Page',
			'ADMIN_URL'  => admin_url(),
		];

		$context = [
			'bot_name' => isset( $visit_data['bot_name'] ) ? $visit_data['bot_name'] : 'unknown',
		];

		// Send email
		$this->send_lifecycle_email( $email_key, $recipient, $payload, [], $context );
	}

	/**
	 * Unified wrapper for sending lifecycle emails
	 *
	 * Handles:
	 * - Recipient validation
	 * - Template ID resolution
	 * - Deduplication
	 * - API call to Brevo
	 * - Logging
	 * - State marking
	 *
	 * @param string $email_key Email identifier (e.g., 'e01_onboarding_incomplete')
	 * @param string $recipient Recipient email address
	 * @param array  $payload Template parameters ({@see with_domain_in_lifecycle_payload()} always adds DOMAIN)
	 * @param array  $tags Optional tags for email categorization
	 * @param array  $context Optional context for logging
	 *
	 * @return array {
	 *     @type bool $success Whether send was successful
	 *     @type string $provider_msg_id Brevo message ID if successful
	 *     @type string $error_code Error code if failed
	 *     @type string $error_message Error message if failed
	 * }
	 */
	public function send_lifecycle_email(
		$email_key,
		$recipient,
		array $payload = [],
		array $tags = [],
		array $context = []
	) {
		$email_key = sanitize_key( $email_key );
		$recipient = sanitize_email( $recipient );

		if ( ! $this->brevo_lifecycle_allowed() ) {
			$this->email_log->log_attempt(
				$email_key,
				$recipient,
				0,
				Email_Log::STATUS_SKIPPED,
				'Telemetry consent is required'
			);
			return [
				'success'             => false,
				'provider_message_id' => '',
				'error_code'          => 'NO_CONSENT',
				'error_message'       => 'Telemetry consent is required',
			];
		}

		// Validate recipient
		if ( ! is_email( $recipient ) ) {
			$this->email_log->log_attempt(
				$email_key,
				$recipient,
				0,
				Email_Log::STATUS_SKIPPED,
				'Invalid recipient email'
			);
			return [
				'success'              => false,
				'provider_message_id'  => '',
				'error_code'           => 'INVALID_RECIPIENT',
				'error_message'        => 'Invalid recipient email address',
			];
		}

		if ( $this->email_state->was_sent( $email_key ) ) {
			$this->email_log->log_attempt(
				$email_key,
				$recipient,
				$this->get_template_id( $email_key ),
				Email_Log::STATUS_SKIPPED,
				'Already sent (dedupe)'
			);
			return [
				'success'              => false,
				'provider_message_id'  => '',
				'error_code'           => 'DEDUPE_SKIP',
				'error_message'        => 'Email already sent',
			];
		}

		$last_send = (int) $this->email_state->get( self::LAST_SEND_STATE_KEY, 0 );
		if ( $last_send > 0 && ( time() - $last_send ) < self::SEND_COOLDOWN ) {
			$this->email_log->log_attempt(
				$email_key,
				$recipient,
				$this->get_template_id( $email_key ),
				Email_Log::STATUS_SKIPPED,
				'Site lifecycle send cap (1 per 24h)'
			);
			return [
				'success'             => false,
				'provider_message_id' => '',
				'error_code'          => 'RATE_LIMITED',
				'error_message'       => 'At most one lifecycle email may be sent per site every 24 hours',
			];
		}

		// Get template ID
		$template_id = $this->get_template_id( $email_key );
		if ( ! $template_id ) {
			$this->email_log->log_attempt(
				$email_key,
				$recipient,
				0,
				Email_Log::STATUS_SKIPPED,
				'Template ID not configured'
			);
			return [
				'success'              => false,
				'provider_message_id'  => '',
				'error_code'           => 'NO_TEMPLATE_ID',
				'error_message'        => 'Template ID not configured for this email',
			];
		}

		// Check if Brevo is configured
		if ( ! $this->brevo_client->is_configured() ) {
			$this->email_log->log_attempt(
				$email_key,
				$recipient,
				$template_id,
				Email_Log::STATUS_SKIPPED,
				'Brevo API not configured'
			);
			return [
				'success'              => false,
				'provider_message_id'  => '',
				'error_code'           => 'BREVO_NOT_CONFIGURED',
				'error_message'        => 'Brevo API key not configured',
			];
		}

		$payload = $this->with_domain_in_lifecycle_payload( $payload );
		$payload['email_key'] = $email_key;

		$result = $this->brevo_client->send_template(
			$recipient,
			$template_id,
			$payload,
			array_merge( [ $email_key ], $tags )
		);

		// Log the attempt
		$status = $result['success'] ? Email_Log::STATUS_SUCCESS : Email_Log::STATUS_FAILED;
		$reason = $result['success'] ? '' : $result['error_message'];

		$this->email_log->log_attempt(
			$email_key,
			$recipient,
			$template_id,
			$status,
			$reason,
			isset( $result['provider_message_id'] ) ? $result['provider_message_id'] : '',
			$context
		);

		// Mark as sent only if successful
		if ( $result['success'] ) {
			$this->email_state->mark_sent(
				$email_key,
				'default',
				[
					'recipient' => $recipient,
					'template_id' => $template_id,
				]
			);
			$this->email_state->set( self::LAST_SEND_STATE_KEY, time() );
		}

		return $result;
	}

	/**
	 * Force-send a lifecycle email for testing purposes
	 *
	 * Bypasses deduplication, was_sent checks, and trigger conditions.
	 * Does NOT mark the email as sent, so it can be triggered again.
	 *
	 * @param string $email_key Email key (e.g. 'e01_onboarding_incomplete')
	 * @param string $recipient Optional override recipient email
	 *
	 * @return array {
	 *     @type bool   $success       Whether send was successful
	 *     @type string $error_code    Error code if failed
	 *     @type string $error_message Error message if failed
	 *     @type string $recipient     Resolved recipient used
	 *     @type array  $payload       Payload sent (always includes DOMAIN)
	 * }
	 */
	public function force_send_test( $email_key, $recipient = '' ) {
		$email_key = sanitize_key( $email_key );

		if ( ! $this->brevo_lifecycle_allowed() ) {
			return [
				'success'       => false,
				'error_code'    => 'NO_CONSENT',
				'error_message' => 'Telemetry consent is required',
				'recipient'     => '',
				'payload'       => [],
			];
		}

		if ( ! isset( $this->email_definitions[ $email_key ] ) ) {
			return [
				'success'       => false,
				'error_code'    => 'UNKNOWN_EMAIL_KEY',
				'error_message' => 'Unknown email key: ' . $email_key,
				'recipient'     => '',
				'payload'       => [],
			];
		}

		// Resolve recipient
		if ( empty( $recipient ) ) {
			$recipient = resolve_transactional_recipient();
		}
		$recipient = sanitize_email( $recipient );

		if ( ! is_email( $recipient ) ) {
			return [
				'success'       => false,
				'error_code'    => 'NO_RECIPIENT',
				'error_message' => 'No valid recipient configured',
				'recipient'     => '',
				'payload'       => [],
			];
		}

		// Build payload per email type (DOMAIN merged for all transactional templates).
		$payload = $this->with_domain_in_lifecycle_payload(
			$this->build_test_payload( $email_key )
		);

		// Validate template
		$template_id = $this->get_template_id( $email_key );
		if ( ! $template_id ) {
			return [
				'success'       => false,
				'error_code'    => 'NO_TEMPLATE_ID',
				'error_message' => 'Template ID not configured for: ' . $email_key,
				'recipient'     => $recipient,
				'payload'       => $payload,
			];
		}

		// Validate Brevo
		if ( ! $this->brevo_client->is_configured() ) {
			return [
				'success'       => false,
				'error_code'    => 'BREVO_NOT_CONFIGURED',
				'error_message' => 'Brevo API key not configured',
				'recipient'     => $recipient,
				'payload'       => $payload,
			];
		}

		// Send — no dedup, no state marking
		$result = $this->brevo_client->send_template(
			$recipient,
			$template_id,
			$payload,
			[ 'test' ]
		);

		$this->email_log->log_attempt(
			$email_key,
			$recipient,
			$template_id,
			$result['success'] ? Email_Log::STATUS_SUCCESS : Email_Log::STATUS_FAILED,
			$result['success'] ? 'test-send' : $result['error_message'],
			isset( $result['provider_message_id'] ) ? $result['provider_message_id'] : '',
			[ 'test' => true ]
		);

		return array_merge( $result, [
			'recipient' => $recipient,
			'payload'   => $payload,
		] );
	}

	/**
	 * Build test payload for a given email key
	 *
	 * @param string $email_key Email key
	 *
	 * @return array
	 */
	private function build_test_payload( $email_key ) {
		$base = [
			'SITE_NAME' => wp_specialchars_decode( get_bloginfo( 'name' ) ),
			'ADMIN_URL' => admin_url(),
		];

		switch ( $email_key ) {
			case 'e02_first_bot_visit':
				return array_merge( $base, [
					'BOT_NAME'   => 'GPTBot',
					'PAGE_PATH'  => '/',
					'PAGE_TITLE' => get_bloginfo( 'name' ),
				] );

			case 'e01_onboarding_incomplete':
			default:
				return $base;
		}
	}
}
