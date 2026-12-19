<?php
/**
 * Google Analytics Admin / Data API and Search Console API client for Connections.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Live Google API calls for GA4 + GSC Connections.
 */
class Google_Connections_Api {

	const RANGE_DAYS = 28;

	/** sessionSource substrings treated as AI / assistant referrers. */
	const AI_SOURCE_PATTERNS = [
		'chatgpt',
		'openai',
		'perplexity',
		'claude',
		'anthropic',
		'gemini',
		'copilot',
		'bing.com/chat',
		'you.com',
		'phind',
		'poe.com',
		'meta.ai',
	];

	/**
	 * List selectable properties/sites for a connected source.
	 *
	 * @param string $source ga4|gsc.
	 * @return array<int, array{id: string, name: string}>|\WP_Error
	 */
	public static function list_properties( string $source ) {
		if ( Google_Connections::SOURCE_GA4 === $source ) {
			return self::list_ga4_properties( $source );
		}

		return self::list_gsc_sites( $source );
	}

	/**
	 * Build GA4 dashboard metrics block for the UI.
	 *
	 * @param string $source   ga4.
	 * @param string $property Property resource name (properties/123).
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function fetch_ga4_dashboard( string $source, string $property ) {
		$property = self::normalize_ga4_property( $property );
		if ( is_wp_error( $property ) ) {
			return $property;
		}

		$ranges = self::date_ranges();
		$ai_filter = self::ai_source_dimension_filter();

		$current_total = self::run_ga4_report(
			$source,
			$property,
			[
				'dateRanges'      => [ $ranges['current'] ],
				'metrics'         => [ [ 'name' => 'sessions' ] ],
				'dimensionFilter' => $ai_filter,
			]
		);
		if ( is_wp_error( $current_total ) ) {
			return $current_total;
		}

		$prior_total = self::run_ga4_report(
			$source,
			$property,
			[
				'dateRanges'      => [ $ranges['prior'] ],
				'metrics'         => [ [ 'name' => 'sessions' ] ],
				'dimensionFilter' => $ai_filter,
			]
		);
		if ( is_wp_error( $prior_total ) ) {
			return $prior_total;
		}

		$top_source = self::run_ga4_report(
			$source,
			$property,
			[
				'dateRanges'      => [ $ranges['current'] ],
				'dimensions'      => [ [ 'name' => 'sessionSource' ] ],
				'metrics'         => [ [ 'name' => 'sessions' ] ],
				'dimensionFilter' => $ai_filter,
				'orderBys'        => [
					[
						'desc' => true,
						'metric' => [ 'metricName' => 'sessions' ],
					],
				],
				'limit'           => 5,
			]
		);
		if ( is_wp_error( $top_source ) ) {
			return $top_source;
		}

		$series_ai = self::run_ga4_report(
			$source,
			$property,
			[
				'dateRanges'      => [ $ranges['current'] ],
				'dimensions'      => [ [ 'name' => 'date' ] ],
				'metrics'         => [ [ 'name' => 'sessions' ] ],
				'dimensionFilter' => $ai_filter,
				'orderBys'        => [
					[
						'dimension' => [ 'dimensionName' => 'date' ],
					],
				],
			]
		);
		if ( is_wp_error( $series_ai ) ) {
			return $series_ai;
		}

		$series_other = self::run_ga4_report(
			$source,
			$property,
			[
				'dateRanges'      => [ $ranges['current'] ],
				'dimensions'      => [ [ 'name' => 'date' ] ],
				'metrics'         => [ [ 'name' => 'sessions' ] ],
				'dimensionFilter' => self::referral_not_ai_dimension_filter(),
				'orderBys'        => [
					[
						'dimension' => [ 'dimensionName' => 'date' ],
					],
				],
			]
		);
		if ( is_wp_error( $series_other ) ) {
			return $series_other;
		}

		$landing = self::run_ga4_report(
			$source,
			$property,
			[
				'dateRanges'      => [ $ranges['current'] ],
				'dimensions'      => [ [ 'name' => 'landingPagePlusQueryString' ] ],
				'metrics'         => [ [ 'name' => 'sessions' ] ],
				'dimensionFilter' => $ai_filter,
				'orderBys'        => [
					[
						'desc'   => true,
						'metric' => [ 'metricName' => 'sessions' ],
					],
				],
				'limit'           => 4,
			]
		);
		if ( is_wp_error( $landing ) ) {
			return $landing;
		}

		$ai_sessions      = self::metric_total( $current_total );
		$prior_ai         = self::metric_total( $prior_total );
		$top_rows         = self::report_rows( $top_source );
		$top_label        = self::humanize_session_source( $top_rows[0]['sessionSource'] ?? '' );
		$top_sessions     = (int) ( $top_rows[0]['sessions'] ?? 0 );
		$top_share        = $ai_sessions > 0 ? round( ( $top_sessions / $ai_sessions ) * 100 ) : 0;

		return [
			'kpis' => [
				'ai_referrals'  => [
					'value' => $ai_sessions,
					'delta' => self::format_delta( $ai_sessions, $prior_ai ),
				],
				'top_ai_source' => [
					'value' => $top_label !== '' ? $top_label : '—',
					'note'  => $ai_sessions > 0 && $top_label !== ''
						/* translators: %d: percent share of AI sessions from top source */
						? sprintf( __( '%d%% of AI sessions', 'llmagnet-llm-txt-generator' ), $top_share )
						: '',
				],
			],
			'series'          => self::merge_series( $series_ai, $series_other ),
			'landing_pages'   => self::map_landing_pages( $landing ),
		];
	}

	/**
	 * Build GSC dashboard metrics block for the UI.
	 *
	 * @param string $source  gsc.
	 * @param string $site_url Search Console site URL.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function fetch_gsc_dashboard( string $source, string $site_url ) {
		$ranges = self::date_ranges();

		$current = self::run_gsc_query(
			$source,
			$site_url,
			[
				'startDate'  => $ranges['current']['startDate'],
				'endDate'    => $ranges['current']['endDate'],
				'rowLimit'   => 250,
			]
		);
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$prior = self::run_gsc_query(
			$source,
			$site_url,
			[
				'startDate' => $ranges['prior']['startDate'],
				'endDate'   => $ranges['prior']['endDate'],
				'rowLimit'  => 250,
			]
		);
		if ( is_wp_error( $prior ) ) {
			return $prior;
		}

		$queries = self::run_gsc_query(
			$source,
			$site_url,
			[
				'startDate'  => $ranges['current']['startDate'],
				'endDate'    => $ranges['current']['endDate'],
				'dimensions' => [ 'query' ],
				'rowLimit'   => 10,
			]
		);
		if ( is_wp_error( $queries ) ) {
			return $queries;
		}

		$clicks      = self::gsc_total( $current, 'clicks' );
		$prior_click = self::gsc_total( $prior, 'clicks' );
		$avg_pos     = self::gsc_weighted_position( $current );
		$prior_pos   = self::gsc_weighted_position( $prior );

		return [
			'kpis' => [
				'clicks' => [
					'value' => $clicks,
					'delta' => self::format_delta( $clicks, $prior_click ),
				],
				'avg_position' => [
					'value' => round( $avg_pos, 1 ),
					'delta' => self::format_position_delta( $avg_pos, $prior_pos ),
				],
			],
			'queries' => self::map_gsc_queries( $queries ),
		];
	}

	/**
	 * @param string $source ga4.
	 * @return array<int, array{id: string, name: string}>|\WP_Error
	 */
	private static function list_ga4_properties( string $source ) {
		$items   = [];
		$page    = '';
		$attempt = 0;

		do {
			++$attempt;
			$url = 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries';
			$query = [ 'pageSize' => 200 ];
			if ( $page !== '' ) {
				$query['pageToken'] = $page;
			}
			$url = add_query_arg( $query, $url );

			$response = self::google_request( $source, 'GET', $url );
			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$summaries = isset( $response['accountSummaries'] ) && is_array( $response['accountSummaries'] )
				? $response['accountSummaries']
				: [];

			foreach ( $summaries as $summary ) {
				if ( ! is_array( $summary ) || empty( $summary['propertySummaries'] ) ) {
					continue;
				}
				foreach ( (array) $summary['propertySummaries'] as $property ) {
					if ( ! is_array( $property ) || empty( $property['property'] ) ) {
						continue;
					}
					$id   = (string) $property['property'];
					$name = isset( $property['displayName'] ) ? (string) $property['displayName'] : $id;
					$items[] = [
						'id'   => $id,
						'name' => $name,
					];
				}
			}

			$page = isset( $response['nextPageToken'] ) ? (string) $response['nextPageToken'] : '';
		} while ( $page !== '' && $attempt < 20 );

		if ( $items === [] ) {
			return new \WP_Error(
				'llmagnet_google_no_ga4_properties',
				__( 'No GA4 properties were found for this Google account.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 404 ]
			);
		}

		usort(
			$items,
			static function ( array $a, array $b ): int {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		return $items;
	}

	/**
	 * @param string $source gsc.
	 * @return array<int, array{id: string, name: string}>|\WP_Error
	 */
	private static function list_gsc_sites( string $source ) {
		$response = self::google_request( $source, 'GET', 'https://www.googleapis.com/webmasters/v3/sites' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$entries = isset( $response['siteEntry'] ) && is_array( $response['siteEntry'] )
			? $response['siteEntry']
			: [];
		$items   = [];

		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['siteUrl'] ) ) {
				continue;
			}
			$site = (string) $entry['siteUrl'];
			$items[] = [
				'id'   => $site,
				'name' => $site,
			];
		}

		if ( $items === [] ) {
			return new \WP_Error(
				'llmagnet_google_no_gsc_sites',
				__( 'No Search Console sites were found for this Google account.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 404 ]
			);
		}

		usort(
			$items,
			static function ( array $a, array $b ): int {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		return $items;
	}

	/**
	 * @param string               $source ga4|gsc.
	 * @param string               $method HTTP method.
	 * @param string               $url    Full URL.
	 * @param array<string, mixed> $body   Optional JSON body.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function google_request( string $source, string $method, string $url, array $body = [] ) {
		$token = Google_Connections_Tokens::get_valid_access_token( $source );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$args = [
			'method'  => $method,
			'timeout' => 30,
			'headers' => [
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
			],
		];

		if ( $body !== [] ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                     = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code >= 400 ) {
			$msg = self::google_error_message( $data, $code );
			return new \WP_Error( 'llmagnet_google_api_error', $msg, [ 'status' => $code ] );
		}

		return is_array( $data ) ? $data : [];
	}

	/**
	 * @param string               $source ga4.
	 * @param string               $property Property resource name.
	 * @param array<string, mixed> $payload runReport body.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function run_ga4_report( string $source, string $property, array $payload ) {
		$url = 'https://analyticsdata.googleapis.com/v1beta/' . $property . ':runReport';
		return self::google_request( $source, 'POST', $url, $payload );
	}

	/**
	 * @param string               $source   gsc.
	 * @param string               $site_url Site URL from Search Console.
	 * @param array<string, mixed> $payload  searchAnalytics.query body.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function run_gsc_query( string $source, string $site_url, array $payload ) {
		$encoded = rawurlencode( $site_url );
		$url     = 'https://www.googleapis.com/webmasters/v3/sites/' . $encoded . '/searchAnalytics/query';
		return self::google_request( $source, 'POST', $url, $payload );
	}

	/**
	 * @return array{current: array{startDate: string, endDate: string}, prior: array{startDate: string, endDate: string}}
	 */
	private static function date_ranges(): array {
		$end_ts    = time();
		$start_ts  = strtotime( '-' . ( self::RANGE_DAYS - 1 ) . ' days', $end_ts );
		$prior_end = strtotime( '-' . self::RANGE_DAYS . ' days', $end_ts );
		$prior_start = strtotime( '-' . ( ( 2 * self::RANGE_DAYS ) - 1 ) . ' days', $end_ts );

		return [
			'current' => [
				'startDate' => gmdate( 'Y-m-d', $start_ts ),
				'endDate'   => gmdate( 'Y-m-d', $end_ts ),
			],
			'prior'   => [
				'startDate' => gmdate( 'Y-m-d', $prior_start ),
				'endDate'   => gmdate( 'Y-m-d', $prior_end ),
			],
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function ai_source_dimension_filter(): array {
		$expressions = [];
		foreach ( self::AI_SOURCE_PATTERNS as $pattern ) {
			$expressions[] = [
				'filter' => [
					'fieldName'    => 'sessionSource',
					'stringFilter' => [
						'matchType' => 'CONTAINS',
						'value'     => $pattern,
						'caseSensitive' => false,
					],
				],
			];
		}

		return [
			'orGroup' => [
				'expressions' => $expressions,
			],
		];
	}

	/**
	 * Referral sessions excluding AI assistant sources.
	 *
	 * @return array<string, mixed>
	 */
	private static function referral_not_ai_dimension_filter(): array {
		return [
			'andGroup' => [
				'expressions' => [
					[
						'filter' => [
							'fieldName'    => 'sessionMedium',
							'stringFilter' => [
								'matchType' => 'EXACT',
								'value'     => 'referral',
							],
						],
					],
					[
						'notExpression' => self::ai_source_dimension_filter(),
					],
				],
			],
		];
	}

	/**
	 * @param array<string, mixed> $report GA4 runReport response.
	 * @return int
	 */
	private static function metric_total( array $report ): int {
		$rows = $report['rows'] ?? [];
		if ( ! is_array( $rows ) || $rows === [] ) {
			return 0;
		}
		$value = $rows[0]['metricValues'][0]['value'] ?? 0;
		return (int) round( (float) $value );
	}

	/**
	 * @param array<string, mixed> $report GA4 runReport response.
	 * @return array<int, array<string, string>>
	 */
	private static function report_rows( array $report ): array {
		$headers = [];
		foreach ( (array) ( $report['dimensionHeaders'] ?? [] ) as $header ) {
			if ( is_array( $header ) && ! empty( $header['name'] ) ) {
				$headers[] = (string) $header['name'];
			}
		}

		$rows = [];
		foreach ( (array) ( $report['rows'] ?? [] ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$item = [];
			foreach ( (array) ( $row['dimensionValues'] ?? [] ) as $idx => $dim ) {
				$key = $headers[ $idx ] ?? 'dimension_' . $idx;
				$item[ $key ] = is_array( $dim ) ? (string) ( $dim['value'] ?? '' ) : '';
			}
			foreach ( (array) ( $row['metricValues'] ?? [] ) as $idx => $metric ) {
				$item[ 'metric_' . $idx ] = is_array( $metric ) ? (string) ( $metric['value'] ?? '0' ) : '0';
			}
			if ( isset( $row['metricValues'][0]['value'] ) ) {
				$item['sessions'] = (string) $row['metricValues'][0]['value'];
			}
			$rows[] = $item;
		}

		return $rows;
	}

	/**
	 * @param array<string, mixed> $ai_report    AI sessions by date.
	 * @param array<string, mixed> $other_report Other referral sessions by date.
	 * @return array<int, array{date: string, ai: int, other: int}>
	 */
	private static function merge_series( array $ai_report, array $other_report ): array {
		$ai_rows    = self::report_rows( $ai_report );
		$other_rows = self::report_rows( $other_report );
		$other_map  = [];

		foreach ( $other_rows as $row ) {
			$date = $row['date'] ?? '';
			if ( $date !== '' ) {
				$other_map[ $date ] = (int) round( (float) ( $row['sessions'] ?? 0 ) );
			}
		}

		$series = [];
		foreach ( $ai_rows as $row ) {
			$raw_date = $row['date'] ?? '';
			if ( $raw_date === '' ) {
				continue;
			}
			$iso = strlen( $raw_date ) === 8
				? substr( $raw_date, 0, 4 ) . '-' . substr( $raw_date, 4, 2 ) . '-' . substr( $raw_date, 6, 2 )
				: $raw_date;
			$series[] = [
				'date'  => $iso,
				'ai'    => (int) round( (float) ( $row['sessions'] ?? 0 ) ),
				'other' => $other_map[ $raw_date ] ?? 0,
			];
		}

		return $series;
	}

	/**
	 * @param array<string, mixed> $report GA4 landing page report.
	 * @return array<int, array{path: string, sessions: int}>
	 */
	private static function map_landing_pages( array $report ): array {
		$pages = [];
		foreach ( self::report_rows( $report ) as $row ) {
			$path = $row['landingPagePlusQueryString'] ?? '';
			if ( $path === '' ) {
				continue;
			}
			$pages[] = [
				'path'     => $path,
				'sessions' => (int) round( (float) ( $row['sessions'] ?? 0 ) ),
			];
		}
		return $pages;
	}

	/**
	 * @param array<string, mixed> $report GSC searchAnalytics response.
	 * @return int|float
	 */
	private static function gsc_total( array $report, string $field ) {
		$total = 0;
		foreach ( (array) ( $report['rows'] ?? [] ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$total += (float) ( $row[ $field ] ?? 0 );
		}
		return 'clicks' === $field ? (int) round( $total ) : $total;
	}

	/**
	 * @param array<string, mixed> $report GSC searchAnalytics response.
	 * @return float
	 */
	private static function gsc_weighted_position( array $report ): float {
		$impressions = 0.0;
		$weighted    = 0.0;
		foreach ( (array) ( $report['rows'] ?? [] ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$imp = (float) ( $row['impressions'] ?? 0 );
			$pos = (float) ( $row['position'] ?? 0 );
			$impressions += $imp;
			$weighted    += ( $pos * $imp );
		}
		return $impressions > 0 ? $weighted / $impressions : 0.0;
	}

	/**
	 * @param array<string, mixed> $report GSC query report.
	 * @return array<int, array{query: string, clicks: int, impressions: int, position: float, note: string}>
	 */
	private static function map_gsc_queries( array $report ): array {
		$queries = [];
		foreach ( (array) ( $report['rows'] ?? [] ) as $row ) {
			if ( ! is_array( $row ) || empty( $row['keys'][0] ) ) {
				continue;
			}
			$queries[] = [
				'query'       => (string) $row['keys'][0],
				'clicks'      => (int) round( (float) ( $row['clicks'] ?? 0 ) ),
				'impressions' => (int) round( (float) ( $row['impressions'] ?? 0 ) ),
				'position'    => round( (float) ( $row['position'] ?? 0 ), 1 ),
				'note'        => '',
			];
		}
		return $queries;
	}

	/**
	 * @param int|float $current Current period metric.
	 * @param int|float $prior   Prior period metric.
	 * @return string
	 */
	private static function format_delta( $current, $prior ): string {
		$current = (float) $current;
		$prior   = (float) $prior;
		if ( $prior <= 0 ) {
			return $current > 0
				? __( 'new vs prior period', 'llmagnet-llm-txt-generator' )
				: __( 'flat vs prior period', 'llmagnet-llm-txt-generator' );
		}
		$pct = round( ( ( $current - $prior ) / $prior ) * 100 );
		if ( 0 === $pct ) {
			return __( 'flat vs prior period', 'llmagnet-llm-txt-generator' );
		}
		return sprintf(
			/* translators: %d: signed percent change vs prior period */
			__( '%+d%% vs prior period', 'llmagnet-llm-txt-generator' ),
			$pct
		);
	}

	/**
	 * @param float $current Current avg position.
	 * @param float $prior   Prior avg position.
	 * @return string
	 */
	private static function format_position_delta( float $current, float $prior ): string {
		if ( $prior <= 0 ) {
			return '';
		}
		$delta = round( $prior - $current, 1 );
		if ( abs( $delta ) < 0.05 ) {
			return __( 'flat vs prior period', 'llmagnet-llm-txt-generator' );
		}
		return sprintf(
			/* translators: %s: signed position improvement (lower is better) */
			__( '%+s vs prior period', 'llmagnet-llm-txt-generator' ),
			(string) $delta
		);
	}

	/**
	 * @param mixed $data API error JSON.
	 * @param int   $code HTTP status.
	 * @return string
	 */
	private static function google_error_message( $data, int $code ): string {
		if ( is_array( $data ) ) {
			if ( ! empty( $data['error']['message'] ) ) {
				return (string) $data['error']['message'];
			}
			if ( ! empty( $data['error_description'] ) ) {
				return (string) $data['error_description'];
			}
			if ( ! empty( $data['message'] ) ) {
				return (string) $data['message'];
			}
		}

		return sprintf(
			/* translators: %d: HTTP status code from Google API */
			__( 'Google API request failed (HTTP %d).', 'llmagnet-llm-txt-generator' ),
			$code
		);
	}

	/**
	 * @param string $property Raw property id.
	 * @return string|\WP_Error
	 */
	private static function normalize_ga4_property( string $property ) {
		$property = trim( $property );
		if ( $property === '' ) {
			return new \WP_Error(
				'llmagnet_google_property_required',
				__( 'GA4 property is not selected.', 'llmagnet-llm-txt-generator' ),
				[ 'status' => 400 ]
			);
		}
		if ( str_starts_with( $property, 'properties/' ) ) {
			return $property;
		}
		if ( ctype_digit( $property ) ) {
			return 'properties/' . $property;
		}
		return new \WP_Error(
			'llmagnet_google_property_invalid',
			__( 'GA4 property id is invalid.', 'llmagnet-llm-txt-generator' ),
			[ 'status' => 400 ]
		);
	}

	/**
	 * @param string $source sessionSource dimension value.
	 * @return string
	 */
	private static function humanize_session_source( string $source ): string {
		$source = strtolower( trim( $source ) );
		if ( $source === '' ) {
			return '';
		}
		if ( str_contains( $source, 'chatgpt' ) || str_contains( $source, 'openai' ) ) {
			return 'ChatGPT';
		}
		if ( str_contains( $source, 'perplexity' ) ) {
			return 'Perplexity';
		}
		if ( str_contains( $source, 'claude' ) || str_contains( $source, 'anthropic' ) ) {
			return 'Claude';
		}
		if ( str_contains( $source, 'gemini' ) ) {
			return 'Gemini';
		}
		if ( str_contains( $source, 'copilot' ) ) {
			return 'Copilot';
		}
		return ucwords( str_replace( [ '.', '-', '_' ], ' ', $source ) );
	}
}
