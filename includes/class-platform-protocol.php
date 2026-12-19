<?php
/**
 * What this plugin and the LLMagnet platform (app.llmagnet.com) agree on when
 * the plugin reports AI bot visits: the connection code, the request
 * signature, which requests are a bot's, the address a bot is checked by, and
 * the shape of a batch.
 *
 * Pure functions on purpose (no WordPress calls), so they are tested without
 * a site.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The reporting protocol, as static helpers.
 */
class Platform_Protocol {

	/** A connection code starts with this; the rest is base64url JSON. */
	const CODE_PREFIX = 'lmc_';

	/** Header carrying "t=<unix seconds>,v1=<hex HMAC-SHA256 of "<t>.<body>">". */
	const SIGNATURE_HEADER = 'x-llmagnet-signature';

	/** The user agent of LLMagnet's own connection check: reported at once, never counted. */
	const CHECK_TOKEN = 'LLMagnet-Verify';

	/** Hosts a connection code may point at. Extended by the llmagnet_platform_allowed_hosts filter. */
	const DEFAULT_HOSTS = [ 'app.llmagnet.com' ];

	/** Longest user agent and path we keep (the platform bounds every field too). */
	const MAX_USER_AGENT = 400;
	const MAX_PATH       = 512;

	/**
	 * Every bot the platform counts, as one case-insensitive pattern (the same
	 * list its other integrations ship with). A request that matches none is
	 * never reported.
	 */
	const BOT_PATTERN = 'Google-GeminiNotebook|meta-externalfetcher|meta-externalagent|MistralAI-Training|Google-NotebookLM|Claude-SearchBot|Perplexity-User|meta-webindexer|MistralAI-Index|LLMagnet-Verify|Amzn-SearchBot|MistralAI-User|OAI-SearchBot|PerplexityBot|DuckAssistBot|ChatGPT-User|Google-Agent|Claude-User|OAI-AdsBot|Bytespider|ClaudeBot|Googlebot|Amazonbot|Amzn-User|cohere-ai|Applebot|bingbot|GPTBot|CCBot';

	/**
	 * Cloudflare's published ranges (cloudflare.com/ips). A request from one of
	 * them came through Cloudflare, so the visitor's address is in
	 * CF-Connecting-IP, a header only Cloudflare can set on such a request.
	 */
	const CLOUDFLARE_RANGES = [
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	];

	/**
	 * Reads a connection code: where to send, and the key to sign with.
	 *
	 * @param mixed    $code          What the user pasted.
	 * @param string[] $allowed_hosts Hosts ("host" or "host:port") the endpoint may be on.
	 * @return array{endpoint:string,key:string}|null Null when it is not a code of ours.
	 */
	public static function parse_code( $code, array $allowed_hosts ) {
		$code = is_string( $code ) ? trim( $code ) : '';
		if ( 0 !== strpos( $code, self::CODE_PREFIX ) || strlen( $code ) > 4096 ) {
			return null;
		}
		$encoded = strtr( substr( $code, strlen( self::CODE_PREFIX ) ), '-_', '+/' );
		if ( '' === $encoded || ! preg_match( '#^[A-Za-z0-9+/]+$#', $encoded ) ) {
			return null;
		}
		$json = base64_decode( $encoded . str_repeat( '=', ( 4 - strlen( $encoded ) % 4 ) % 4 ), true );
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		if ( ! is_array( $data ) || ! isset( $data['v'], $data['endpoint'], $data['key'] ) || 1 !== (int) $data['v'] ) {
			return null;
		}
		if ( ! is_string( $data['endpoint'] ) || ! is_string( $data['key'] ) ) {
			return null;
		}
		if ( ! preg_match( '/^lmb_[A-Za-z0-9_-]{20,200}$/', $data['key'] ) ) {
			return null;
		}
		if ( ! self::is_allowed_endpoint( $data['endpoint'], $allowed_hosts ) ) {
			return null;
		}
		return [
			'endpoint' => $data['endpoint'],
			'key'      => $data['key'],
		];
	}

	/**
	 * Whether a URL is one of the platform's ingest addresses. Bot visits (with
	 * the bot's address) are sent there, so nothing else is ever accepted.
	 *
	 * @param mixed    $endpoint      The URL.
	 * @param string[] $allowed_hosts Hosts ("host" or "host:port").
	 * @return bool
	 */
	public static function is_allowed_endpoint( $endpoint, array $allowed_hosts ) {
		if ( ! is_string( $endpoint ) || strlen( $endpoint ) > 512 ) {
			return false;
		}
		$parts = parse_url( $endpoint ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure helper, no WordPress loaded in tests.
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || empty( $parts['path'] ) ) {
			return false;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return false;
		}
		$host      = strtolower( $parts['host'] );
		$authority = isset( $parts['port'] ) ? $host . ':' . $parts['port'] : $host;
		$allowed   = array_map( 'strtolower', array_filter( $allowed_hosts, 'is_string' ) );
		if ( ! in_array( $authority, $allowed, true ) ) {
			return false;
		}
		// Plain http only to this machine, for development.
		$local = in_array( $host, [ 'localhost', '127.0.0.1' ], true );
		if ( 'https' !== $parts['scheme'] && ! ( $local && 'http' === $parts['scheme'] ) ) {
			return false;
		}
		return 1 === preg_match( '#^/api/ingest/bot-logs/[A-Za-z0-9_-]{1,64}$#', $parts['path'] );
	}

	/**
	 * The signature header's value for a body.
	 *
	 * @param string $key       The connection's key.
	 * @param string $body      The exact body sent.
	 * @param int    $timestamp Unix seconds, now.
	 * @return string
	 */
	public static function sign( $key, $body, $timestamp ) {
		$timestamp = (int) $timestamp;
		return 't=' . $timestamp . ',v1=' . hash_hmac( 'sha256', $timestamp . '.' . $body, (string) $key );
	}

	/**
	 * Whether a user agent is a bot the platform counts (or its connection check).
	 *
	 * @param mixed $user_agent The request's User-Agent.
	 * @return bool
	 */
	public static function matches_bot( $user_agent ) {
		return is_string( $user_agent ) && '' !== $user_agent && 1 === preg_match( '/' . self::BOT_PATTERN . '/i', $user_agent );
	}

	/**
	 * Whether a user agent is LLMagnet's own connection check.
	 *
	 * @param mixed $user_agent The request's User-Agent.
	 * @return bool
	 */
	public static function is_check( $user_agent ) {
		return is_string( $user_agent ) && false !== stripos( $user_agent, self::CHECK_TOKEN );
	}

	/**
	 * A header value as one bounded line of text.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Longest length kept, in characters.
	 * @return string
	 */
	public static function clean_text( $value, $max ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $value ) );
		if ( function_exists( 'mb_substr' ) ) {
			return (string) mb_substr( $value, 0, $max, 'UTF-8' );
		}
		return substr( $value, 0, $max );
	}

	/**
	 * The requested path without its query string: what a visitor asked for,
	 * never what they typed into a search box or a form.
	 *
	 * @param mixed $request_uri REQUEST_URI.
	 * @return string Always starts with "/".
	 */
	public static function clean_path( $request_uri ) {
		$path = is_string( $request_uri ) ? $request_uri : '';
		// An absolute URL (a proxy request line): keep its path.
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://[^/?\#]*(.*)$#i', $path, $match ) ) {
			$path = $match[1];
		}
		$cut = strcspn( $path, '?#' );
		$path = self::clean_text( substr( $path, 0, $cut ), self::MAX_PATH );
		return ( '' === $path || '/' !== $path[0] ) ? '/' . $path : $path;
	}

	/**
	 * A valid IP address, or ''. An IPv4 address written as IPv6 (::ffff:1.2.3.4) is returned as IPv4.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function valid_ip( $value ) {
		$ip = is_string( $value ) ? trim( $value ) : '';
		if ( 0 === stripos( $ip, '::ffff:' ) && false !== filter_var( substr( $ip, 7 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$ip = substr( $ip, 7 );
		}
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Whether an address is a public one (not private, loopback or reserved).
	 *
	 * @param string $ip A valid IP address.
	 * @return bool
	 */
	public static function is_public_ip( $ip ) {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Whether an address is inside a CIDR range.
	 *
	 * @param string $ip   A valid IP address.
	 * @param string $cidr e.g. "104.16.0.0/13" or "2606:4700::/32".
	 * @return bool
	 */
	public static function ip_in_cidr( $ip, $cidr ) {
		$parts   = explode( '/', (string) $cidr, 2 );
		$address = @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- returns false on bad input; the warning is noise.
		$network = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $address || false === $network || strlen( $address ) !== strlen( $network ) ) {
			return false;
		}
		$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $network ) * 8;
		if ( $bits < 0 || $bits > strlen( $network ) * 8 ) {
			return false;
		}
		$bytes = intdiv( $bits, 8 );
		if ( $bytes > 0 && substr( $address, 0, $bytes ) !== substr( $network, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		return ( ord( $address[ $bytes ] ) & $mask ) === ( ord( $network[ $bytes ] ) & $mask );
	}

	/**
	 * The address the request really came from, for the platform to check the
	 * bot by, or '' when we can't say. A forwarded header is believed only when
	 * the connection itself came from something that sets it honestly:
	 *
	 * - Cloudflare (the connection is from its ranges): CF-Connecting-IP.
	 * - A proxy on this machine or network (nginx in front of Apache, a load
	 *   balancer): the last public address in X-Forwarded-For, the one that
	 *   proxy added. Earlier entries are whatever the client sent.
	 *
	 * A wrong guess would make a real bot look faked, so when unsure the answer
	 * is '' and the platform shows the bot as "not checked".
	 *
	 * @param array $server $_SERVER.
	 * @return string
	 */
	public static function client_ip( array $server ) {
		$remote = self::valid_ip( isset( $server['REMOTE_ADDR'] ) ? $server['REMOTE_ADDR'] : '' );
		if ( '' === $remote ) {
			return '';
		}
		foreach ( self::CLOUDFLARE_RANGES as $range ) {
			if ( self::ip_in_cidr( $remote, $range ) ) {
				$visitor = self::valid_ip( isset( $server['HTTP_CF_CONNECTING_IP'] ) ? $server['HTTP_CF_CONNECTING_IP'] : '' );
				return ( '' !== $visitor && self::is_public_ip( $visitor ) ) ? $visitor : '';
			}
		}
		if ( self::is_public_ip( $remote ) ) {
			return $remote;
		}
		$forwarded = isset( $server['HTTP_X_FORWARDED_FOR'] ) && is_string( $server['HTTP_X_FORWARDED_FOR'] ) ? explode( ',', $server['HTTP_X_FORWARDED_FOR'] ) : [];
		foreach ( array_reverse( $forwarded ) as $entry ) {
			$candidate = self::valid_ip( $entry );
			if ( '' !== $candidate && self::is_public_ip( $candidate ) ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * Queued requests as the events of one batch: identical requests of the same
	 * minute become one event with a count.
	 *
	 * @param array<int,array<string,mixed>> $rows Each: seen_at (unix), user_agent, path, status, ip.
	 * @return array<int,array<string,mixed>>
	 */
	public static function group_events( array $rows ) {
		$groups = [];
		foreach ( $rows as $row ) {
			$seen_at    = isset( $row['seen_at'] ) ? (int) $row['seen_at'] : 0;
			$user_agent = isset( $row['user_agent'] ) ? (string) $row['user_agent'] : '';
			if ( $seen_at <= 0 || '' === $user_agent ) {
				continue;
			}
			$path   = isset( $row['path'] ) ? (string) $row['path'] : '/';
			$status = isset( $row['status'] ) ? (int) $row['status'] : 0;
			$ip     = isset( $row['ip'] ) ? (string) $row['ip'] : '';
			$key    = intdiv( $seen_at, 60 ) . "\n" . $user_agent . "\n" . $path . "\n" . $status . "\n" . $ip;
			if ( isset( $groups[ $key ] ) ) {
				++$groups[ $key ]['count'];
				continue;
			}
			$event = [
				'time'      => gmdate( 'Y-m-d\TH:i:s\Z', $seen_at ),
				'userAgent' => $user_agent,
				'path'      => $path,
			];
			if ( $status >= 100 && $status <= 599 ) {
				$event['status'] = $status;
			}
			if ( '' !== $ip ) {
				$event['ip'] = $ip;
			}
			$event['count'] = 1;
			$groups[ $key ] = $event;
		}
		return array_values( $groups );
	}

	/**
	 * A site's host name from its address, lower case, without a port: the
	 * domain the reported paths belong to. '' when the address has none.
	 *
	 * @param mixed $url The site's address (home_url()).
	 * @return string
	 */
	public static function site_host( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}
		$host = parse_url( false === strpos( $url, '://' ) ? 'https://' . $url : $url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure helper, also run without WordPress.
		$host = is_string( $host ) ? strtolower( $host ) : '';
		return ( '' !== $host && strlen( $host ) <= 253 && 1 === preg_match( '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host ) ) ? $host : '';
	}

	/**
	 * The request body for a list of events.
	 *
	 * @param array<int,array<string,mixed>> $events From group_events().
	 * @param string                         $site   The site's host name (site_host()), so the account knows which
	 *                                               domain the paths are on. Left out when ''.
	 * @return string '' when it can't be encoded.
	 */
	public static function encode_batch( array $events, $site = '' ) {
		$batch = [];
		if ( is_string( $site ) && '' !== $site ) {
			$batch['site'] = $site;
		}
		$batch['events'] = array_values( $events );
		$json            = json_encode( $batch, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- pure helper; the flags are the point.
		return is_string( $json ) ? $json : '';
	}
}
