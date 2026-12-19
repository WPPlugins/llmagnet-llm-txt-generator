<?php
/**
 * The site's connection to an LLMagnet account (app.llmagnet.com): where the
 * plugin reports AI bot visits, and the key it signs them with.
 *
 * Nothing is sent anywhere until an administrator connects, by pasting a
 * connection code from their LLMagnet account or by approving the setup there
 * (which calls the connect route with their WordPress login). Disconnecting
 * deletes the key and whatever was still waiting to be sent.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the connection and serves its admin REST routes.
 */
class Platform_Connection {

	const REST_NAMESPACE = 'llm-analytics/v1';

	/** Autoloaded: read on every front-end request to know whether to report. Holds the endpoint and the encrypted key. */
	const OPTION = 'llmagnet_platform_connection';

	/** Not autoloaded: when the last report went out and what went wrong, for the admin screen. */
	const STATS_OPTION = 'llmagnet_platform_stats';

	/** How long the platform may keep refusing our key before we stop reporting. */
	const REJECTED_GRACE = DAY_IN_SECONDS;

	/** Reads once per request. */
	private static $cached = false;

	/**
	 * Hook route registration.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'rest_api_init', [ $this, 'register_rest_routes' ] );
	}

	/**
	 * Hosts a connection code may point at.
	 *
	 * @return string[]
	 */
	public static function allowed_hosts() {
		/**
		 * Filters the hosts this site may report AI bot visits to.
		 *
		 * @param string[] $hosts "host" or "host:port" entries.
		 */
		$hosts = apply_filters( 'llmagnet_platform_allowed_hosts', Platform_Protocol::DEFAULT_HOSTS );
		return is_array( $hosts ) ? array_values( array_filter( $hosts, 'is_string' ) ) : Platform_Protocol::DEFAULT_HOSTS;
	}

	/**
	 * The stored connection, or null.
	 *
	 * @return array{endpoint:string,key:string,connected_at:int,state:string}|null
	 */
	public static function get() {
		if ( false !== self::$cached ) {
			return self::$cached;
		}
		$stored       = get_option( self::OPTION );
		self::$cached = ( is_array( $stored ) && ! empty( $stored['endpoint'] ) && ! empty( $stored['key'] ) ) ? [
			'endpoint'     => (string) $stored['endpoint'],
			'key'          => (string) $stored['key'],
			'connected_at' => isset( $stored['connected_at'] ) ? (int) $stored['connected_at'] : 0,
			'state'        => ( isset( $stored['state'] ) && 'rejected' === $stored['state'] ) ? 'rejected' : 'connected',
		] : null;
		return self::$cached;
	}

	/**
	 * Whether bot visits are being reported.
	 *
	 * @return bool
	 */
	public static function is_active() {
		$connection = self::get();
		return null !== $connection && 'connected' === $connection['state'];
	}

	/**
	 * Where to send and the key to sign with, or null when not reporting.
	 *
	 * @return array{endpoint:string,key:string}|null
	 */
	public static function credentials() {
		$connection = self::get();
		if ( null === $connection || 'connected' !== $connection['state'] ) {
			return null;
		}
		// Checked again here: the option could have been edited since it was saved.
		if ( ! Platform_Protocol::is_allowed_endpoint( $connection['endpoint'], self::allowed_hosts() ) ) {
			return null;
		}
		$key = Secret_Store::decrypt_from_option_value( $connection['key'] );
		return '' === $key ? null : [
			'endpoint' => $connection['endpoint'],
			'key'      => $key,
		];
	}

	/**
	 * Connects the site with a connection code, then reports a test visit so
	 * the LLMagnet account sees the connection at once.
	 *
	 * @param mixed $code The code.
	 * @return true|\WP_Error
	 */
	public static function connect( $code ) {
		$parsed = Platform_Protocol::parse_code( $code, self::allowed_hosts() );
		if ( null === $parsed ) {
			return new \WP_Error( 'llmagnet_invalid_code', __( 'This is not a connection code from LLMagnet. Copy it again from the AI bots tab in your LLMagnet account.', 'llmagnet-llm-txt-generator' ), [ 'status' => 400 ] );
		}
		$encrypted = Secret_Store::encrypt_to_option_value( $parsed['key'] );
		if ( false === $encrypted ) {
			return new \WP_Error( 'llmagnet_cannot_store', __( 'This server cannot store the connection securely (OpenSSL is missing).', 'llmagnet-llm-txt-generator' ), [ 'status' => 500 ] );
		}
		if ( ! Platform_Reporter::create_table() ) {
			return new \WP_Error( 'llmagnet_cannot_store', __( 'The database table for pending reports could not be created.', 'llmagnet-llm-txt-generator' ), [ 'status' => 500 ] );
		}
		Platform_Reporter::clear_queue();
		update_option(
			self::OPTION,
			[
				'endpoint'     => $parsed['endpoint'],
				'key'          => $encrypted,
				'connected_at' => time(),
				'state'        => 'connected',
			],
			true
		);
		delete_option( self::STATS_OPTION );
		self::$cached = false;

		$sent = Platform_Reporter::send_check();
		if ( 'rejected' === $sent ) {
			self::disconnect();
			return new \WP_Error( 'llmagnet_code_rejected', __( 'LLMagnet did not accept this code. It may have been replaced: copy the current one from the AI bots tab in your LLMagnet account.', 'llmagnet-llm-txt-generator' ), [ 'status' => 400 ] );
		}
		return true;
	}

	/**
	 * Deletes the connection, its key and everything still waiting to be sent.
	 *
	 * @return void
	 */
	public static function disconnect() {
		delete_option( self::OPTION );
		delete_option( self::STATS_OPTION );
		self::$cached = false;
		Platform_Reporter::clear_queue();
		wp_clear_scheduled_hook( Platform_Reporter::FLUSH_HOOK );
	}

	/**
	 * Notes the outcome of a report. A key the platform keeps refusing for a
	 * day stops the reporting: the connection was removed on the other side.
	 *
	 * @param string $outcome 'ok', 'rejected' or 'retry'.
	 * @param string $detail  Short reason, shown on the admin screen.
	 * @return void
	 */
	public static function record_result( $outcome, $detail = '' ) {
		$stats = get_option( self::STATS_OPTION );
		$stats = is_array( $stats ) ? $stats : [];
		$now   = time();
		if ( 'ok' === $outcome ) {
			$stats = [ 'last_sent_at' => $now ];
		} else {
			$stats['last_error']    = $detail;
			$stats['last_error_at'] = $now;
			if ( 'rejected' === $outcome ) {
				if ( empty( $stats['rejected_since'] ) ) {
					$stats['rejected_since'] = $now;
				} elseif ( $now - (int) $stats['rejected_since'] >= self::REJECTED_GRACE ) {
					self::mark_rejected();
				}
			} else {
				unset( $stats['rejected_since'] );
			}
		}
		update_option( self::STATS_OPTION, $stats, false );
	}

	/**
	 * Stops reporting while keeping the record, so the admin screen can say why.
	 *
	 * @return void
	 */
	private static function mark_rejected() {
		$stored = get_option( self::OPTION );
		if ( is_array( $stored ) ) {
			$stored['state'] = 'rejected';
			update_option( self::OPTION, $stored, true );
		}
		self::$cached = false;
		Platform_Reporter::clear_queue();
		wp_clear_scheduled_hook( Platform_Reporter::FLUSH_HOOK );
	}

	/**
	 * Whether this site serves pages from a page cache. A bot that gets a
	 * cached page never reaches WordPress, so its visit is not counted here.
	 *
	 * @return bool
	 */
	public static function has_page_cache() {
		$cached = ( defined( 'WP_CACHE' ) && WP_CACHE ) || ( defined( 'WP_CONTENT_DIR' ) && file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ) );
		/**
		 * Filters whether the site is treated as serving cached pages (a host's
		 * own cache is invisible to WordPress).
		 *
		 * @param bool $cached Detected value.
		 */
		return (bool) apply_filters( 'llmagnet_platform_page_cache', $cached );
	}

	/**
	 * What the admin screen and the LLMagnet account may know. Never the key.
	 *
	 * @return array<string,mixed>
	 */
	public static function status() {
		$connection = self::get();
		$stats      = get_option( self::STATS_OPTION );
		$stats      = is_array( $stats ) ? $stats : [];
		$host       = '';
		if ( null !== $connection ) {
			$host = (string) wp_parse_url( $connection['endpoint'], PHP_URL_HOST );
		}
		return [
			'supported'   => true,
			'version'     => defined( 'LLMAGNET_AISEO_VERSION' ) ? LLMAGNET_AISEO_VERSION : '',
			'connected'   => null !== $connection && 'connected' === $connection['state'],
			'state'       => null === $connection ? 'none' : $connection['state'],
			'host'        => $host,
			'connectedAt' => null !== $connection ? $connection['connected_at'] : 0,
			'lastSentAt'  => isset( $stats['last_sent_at'] ) ? (int) $stats['last_sent_at'] : 0,
			'lastError'   => isset( $stats['last_error'] ) ? (string) $stats['last_error'] : '',
			'queued'      => null !== $connection ? Platform_Reporter::queued() : 0,
			'pageCache'   => self::has_page_cache(),
		];
	}

	/**
	 * Register /platform/* routes (administrators only).
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		$permission = static function () {
			return current_user_can( 'manage_options' );
		};

		register_rest_route(
			self::REST_NAMESPACE,
			'/platform/status',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_status' ],
				'permission_callback' => $permission,
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/platform/connect',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_connect' ],
				'permission_callback' => $permission,
				'args'                => [
					'code' => [
						'required' => true,
						'type'     => 'string',
					],
				],
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/platform/disconnect',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_disconnect' ],
				'permission_callback' => $permission,
			]
		);
	}

	/**
	 * GET /platform/status
	 *
	 * @return \WP_REST_Response
	 */
	public function rest_status() {
		return rest_ensure_response( self::status() );
	}

	/**
	 * POST /platform/connect { code }
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_connect( \WP_REST_Request $request ) {
		$result = self::connect( $request->get_param( 'code' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( self::status() );
	}

	/**
	 * POST /platform/disconnect
	 *
	 * @return \WP_REST_Response
	 */
	public function rest_disconnect() {
		self::disconnect();
		return rest_ensure_response( self::status() );
	}
}
