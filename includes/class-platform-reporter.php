<?php
/**
 * Reports AI bot visits to the site's LLMagnet account, once it is connected
 * (see Platform_Connection).
 *
 * A bot's request is written to a small queue when the page is done (one
 * insert, after the response's status is known) and the queue is sent in
 * signed batches about a minute later from WP-Cron, so no visitor and no bot
 * ever waits on LLMagnet. What is sent per request: the time, the user agent,
 * the path without its query string, the response status, and the bot's IP
 * address, which the platform uses to check the bot is real and then
 * discards. Requests of ordinary visitors are never queued or sent.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue and delivery of bot visits.
 */
class Platform_Reporter {

	/** Table suffix of the queue. */
	const TABLE = 'llmagnet_platform_queue';

	/** WP-Cron hook that sends the queue. */
	const FLUSH_HOOK = 'llmagnet_platform_flush';

	/** Transient that keeps two sends from overlapping. */
	const LOCK = 'llmagnet_platform_flush_lock';

	/** Queued rows per request. With the field limits a batch stays far under the platform's 1 MB. */
	const BATCH_ROWS = 500;

	/** Batches per cron run; the rest waits for the next run. */
	const MAX_BATCHES = 10;

	/** The queue never grows past this; the oldest rows go first. */
	const MAX_ROWS = 20000;

	/** The platform drops visits older than 14 days. */
	const MAX_AGE = 13 * DAY_IN_SECONDS;

	/** Seconds from the first queued visit to its send, and from a failed send to the next try. */
	const FLUSH_DELAY = 60;
	const RETRY_DELAY = 300;

	/** Whether the missing table was already created in this request. */
	private static $table_checked = false;

	/**
	 * Hooks. The queue is only written while the site is connected.
	 *
	 * @return void
	 */
	public function init() {
		add_action( self::FLUSH_HOOK, [ $this, 'flush' ] );
		if ( Platform_Connection::is_active() ) {
			add_action( 'shutdown', [ $this, 'capture' ], 0 );
		}
	}

	/**
	 * The queue's table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Creates the queue table (when the site connects).
	 *
	 * @return bool
	 */
	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				seen_at int(10) unsigned NOT NULL,
				user_agent varchar(400) NOT NULL,
				path varchar(512) NOT NULL,
				status smallint(5) unsigned NOT NULL DEFAULT 0,
				ip varchar(45) NOT NULL DEFAULT '',
				PRIMARY KEY  (id)
			) {$charset};"
		);
		return self::table_exists();
	}

	/**
	 * Whether the queue table is there.
	 *
	 * @return bool
	 */
	private static function table_exists() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Empties the queue.
	 *
	 * @return void
	 */
	public static function clear_queue() {
		global $wpdb;
		if ( ! self::table_exists() ) {
			return;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table name built from $wpdb->prefix.
		$wpdb->query( "DELETE FROM {$table}" );
	}

	/**
	 * Removes the queue table (uninstall).
	 *
	 * @return void
	 */
	public static function drop_table() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name built from $wpdb->prefix.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}

	/**
	 * How many visits wait to be sent.
	 *
	 * @return int
	 */
	public static function queued() {
		global $wpdb;
		if ( ! self::table_exists() ) {
			return 0;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table name built from $wpdb->prefix.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * The current request as a queue row, or null when it is not a bot's.
	 *
	 * @param array $server $_SERVER.
	 * @param int   $status The response status (0 when unknown).
	 * @param int   $now    Unix seconds.
	 * @return array{seen_at:int,user_agent:string,path:string,status:int,ip:string}|null
	 */
	public static function row_for_request( array $server, $status, $now ) {
		$user_agent = Platform_Protocol::clean_text( isset( $server['HTTP_USER_AGENT'] ) ? $server['HTTP_USER_AGENT'] : '', Platform_Protocol::MAX_USER_AGENT );
		if ( ! Platform_Protocol::matches_bot( $user_agent ) ) {
			return null;
		}
		$status = (int) $status;
		return [
			'seen_at'    => (int) $now,
			'user_agent' => $user_agent,
			'path'       => Platform_Protocol::clean_path( isset( $server['REQUEST_URI'] ) ? $server['REQUEST_URI'] : '/' ),
			'status'     => ( $status >= 100 && $status <= 599 ) ? $status : 0,
			'ip'         => Platform_Protocol::client_ip( $server ),
		];
	}

	/**
	 * On shutdown: queues the request if a bot made it. LLMagnet's own
	 * connection check is reported at once instead, so "Check connection" in
	 * the account answers within seconds.
	 *
	 * @return void
	 */
	public function capture() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- read-only; every field is bounded and cleaned in row_for_request().
		$row = self::row_for_request( wp_unslash( $_SERVER ), (int) http_response_code(), time() );
		if ( null === $row ) {
			return;
		}
		if ( Platform_Protocol::is_check( $row['user_agent'] ) ) {
			self::finish_response();
			self::send_check();
			return;
		}
		self::enqueue( $row );
	}

	/**
	 * Hands the response to the visitor before we do anything slow.
	 *
	 * @return void
	 */
	private static function finish_response() {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
	}

	/**
	 * Adds a row to the queue and makes sure a send is scheduled.
	 *
	 * @param array $row From row_for_request().
	 * @return void
	 */
	private static function enqueue( array $row ) {
		global $wpdb;
		$formats  = [ '%d', '%s', '%s', '%d', '%s' ];
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert( self::table(), $row, $formats );
		if ( false === $inserted && ! self::$table_checked ) {
			// The table is made when the site connects; a restored database may lack it.
			self::$table_checked = true;
			if ( self::create_table() ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$inserted = $wpdb->insert( self::table(), $row, $formats );
			}
		}
		$wpdb->suppress_errors( $suppress );
		if ( false !== $inserted && ! wp_next_scheduled( self::FLUSH_HOOK ) ) {
			wp_schedule_single_event( time() + self::FLUSH_DELAY, self::FLUSH_HOOK );
		}
	}

	/**
	 * This site's host name, sent with every batch.
	 *
	 * @return string
	 */
	private static function site() {
		return Platform_Protocol::site_host( home_url() );
	}

	/**
	 * Sends one signed request.
	 *
	 * @param array{endpoint:string,key:string} $credentials Where and with which key.
	 * @param string                            $body        The batch.
	 * @return array{0:string,1:string} Outcome ('ok', 'rejected', 'drop' or 'retry') and a short reason.
	 */
	private static function post( array $credentials, $body ) {
		$response = wp_remote_post(
			$credentials['endpoint'],
			[
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => [
					'Content-Type'                       => 'application/json',
					Platform_Protocol::SIGNATURE_HEADER => Platform_Protocol::sign( $credentials['key'], $body, time() ),
				],
				'user-agent'  => 'LLMagnet-WordPress/' . ( defined( 'LLMAGNET_AISEO_VERSION' ) ? LLMAGNET_AISEO_VERSION : '0' ),
				'body'        => $body,
			]
		);
		if ( is_wp_error( $response ) ) {
			return [ 'retry', 'unreachable' ];
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			return [ 'ok', '' ];
		}
		// The key is no longer accepted (replaced, or the connection was removed in the account).
		if ( 401 === $code || 404 === $code ) {
			return [ 'rejected', 'http_' . $code ];
		}
		// A batch the platform will never take: sending it again cannot help.
		if ( 400 === $code || 413 === $code ) {
			return [ 'drop', 'http_' . $code ];
		}
		return [ 'retry', 'http_' . $code ];
	}

	/**
	 * Reports one test visit, which the platform never counts: it only shows
	 * the account that this site reaches it with a valid key.
	 *
	 * @return string 'ok', 'rejected', 'drop' or 'retry'; 'retry' also when not connected.
	 */
	public static function send_check() {
		$credentials = Platform_Connection::credentials();
		if ( null === $credentials ) {
			return 'retry';
		}
		$body = Platform_Protocol::encode_batch(
			[
				[
					'time'      => gmdate( 'Y-m-d\TH:i:s\Z' ),
					'userAgent' => 'Mozilla/5.0 (compatible; ' . Platform_Protocol::CHECK_TOKEN . '/1.0; +https://llmagnet.com/bot)',
					'path'      => '/',
				],
			],
			self::site()
		);
		list( $outcome, $detail ) = self::post( $credentials, $body );
		Platform_Connection::record_result( 'drop' === $outcome ? 'retry' : $outcome, $detail );
		return $outcome;
	}

	/**
	 * WP-Cron: sends what is queued, oldest first.
	 *
	 * @return void
	 */
	public function flush() {
		global $wpdb;
		$credentials = Platform_Connection::credentials();
		if ( null === $credentials || ! self::table_exists() || get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 2 * MINUTE_IN_SECONDS );
		$table = self::table();
		$retry = 0;

		// Too old for the platform to take, or more than a site that can't reach it should hold on to.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table name built from $wpdb->prefix.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE seen_at < %d", time() - self::MAX_AGE ) );
		$newest = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
		if ( $newest > self::MAX_ROWS ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", $newest - self::MAX_ROWS ) );
		}

		for ( $batch = 0; $batch < self::MAX_BATCHES; $batch++ ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, seen_at, user_agent, path, status, ip FROM {$table} ORDER BY id ASC LIMIT %d", self::BATCH_ROWS ), ARRAY_A );
			if ( empty( $rows ) ) {
				break;
			}
			$last_id = (int) $rows[ count( $rows ) - 1 ]['id'];
			$body    = Platform_Protocol::encode_batch( Platform_Protocol::group_events( $rows ), self::site() );
			list( $outcome, $detail ) = '' === $body ? [ 'drop', 'encode' ] : self::post( $credentials, $body );

			if ( 'ok' === $outcome || 'drop' === $outcome ) {
				// Rows that arrived meanwhile have higher ids and stay.
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", $last_id ) );
				Platform_Connection::record_result( 'ok' === $outcome ? 'ok' : 'retry', $detail );
				continue;
			}
			Platform_Connection::record_result( $outcome, $detail );
			// A refused key is tried again hourly for a day (Platform_Connection::REJECTED_GRACE), then reporting stops.
			$retry = 'rejected' === $outcome ? HOUR_IN_SECONDS : self::RETRY_DELAY;
			break;
		}

		$left = Platform_Connection::is_active() ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) : 0;
		// phpcs:enable
		delete_transient( self::LOCK );
		if ( $left > 0 && ! wp_next_scheduled( self::FLUSH_HOOK ) ) {
			wp_schedule_single_event( time() + ( $retry > 0 ? $retry : self::FLUSH_DELAY ), self::FLUSH_HOOK );
		}
	}
}
