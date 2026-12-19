<?php
/**
 * Crawl coverage helpers — never-visited content from bot visit tables.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Shared logic for "never visited in N days" filters on Pages / Products lists.
 */
class Crawl_Coverage {

	/**
	 * REST coverage filter: all traffic (default list behaviour).
	 */
	public const FILTER_ALL = 'all';

	/**
	 * REST coverage filter: zero bot visits in the selected window.
	 */
	public const FILTER_NEVER_VISITED = 'never_visited';

	/**
	 * Sanitize a coverage query param.
	 *
	 * @param mixed $value Raw request value.
	 * @return string
	 */
	public static function sanitize_filter( $value ): string {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		if ( self::FILTER_NEVER_VISITED === $value ) {
			return self::FILTER_NEVER_VISITED;
		}
		return self::FILTER_ALL;
	}

	/**
	 * Normalize a URL path for comparison with wp_llm_bot_visits.page_path.
	 *
	 * @param string $path Path or URL fragment.
	 * @return string
	 */
	public static function normalize_path( string $path ): string {
		$path = trim( $path );
		if ( '' === $path ) {
			return '/';
		}
		$path = strtok( $path, '?' );
		if ( false === $path || '' === $path ) {
			return '/';
		}
		return $path;
	}

	/**
	 * Path variants used when matching stored bot visit rows.
	 *
	 * @param string $path Normalized path.
	 * @return array<int, string>
	 */
	public static function path_variants( string $path ): array {
		$path = self::normalize_path( $path );
		$variants = [ $path, trailingslashit( $path ), untrailingslashit( $path ) ];
		return array_values( array_unique( array_filter( $variants, 'strlen' ) ) );
	}

	/**
	 * Whether a path received at least one bot visit in the window.
	 *
	 * @param string               $path          Normalized path.
	 * @param array<string, true>  $visited_paths Set from get_visited_paths_set().
	 * @return bool
	 */
	public static function is_path_visited( string $path, array $visited_paths ): bool {
		foreach ( self::path_variants( $path ) as $variant ) {
			if ( isset( $visited_paths[ $variant ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Permalink path for a post (no query string, site-relative).
	 *
	 * @param \WP_Post|int $post Post object or ID.
	 * @return string
	 */
	public static function path_from_post( $post ): string {
		$post_id = $post instanceof \WP_Post ? (int) $post->ID : (int) $post;
		$url     = get_permalink( $post_id );
		if ( ! $url ) {
			return '';
		}
		$path = str_replace( home_url(), '', $url );
		return self::normalize_path( $path );
	}

	/**
	 * Published post types shown on the Pages analytics list (never products).
	 *
	 * @return array<int, string>
	 */
	public static function page_list_post_types(): array {
		return [ 'post', 'page' ];
	}

	/**
	 * Distinct normalized paths with bot visits since NOW() - $days.
	 *
	 * @param \wpdb  $wpdb         WordPress DB.
	 * @param string $visits_table Prefixed llm_bot_visits table name.
	 * @param int    $days         Window length.
	 * @return array<string, true> Path => true lookup set.
	 */
	public static function get_visited_paths_set( $wpdb, string $visits_table, int $days ): array {
		$days = max( 1, absint( $days ) );

		$table_exists = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
				WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s',
				DB_NAME,
				$visits_table
			)
		);
		if ( ! $table_exists ) {
			return [];
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name validated by caller prefix.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT TRIM(SUBSTRING_INDEX(page_path, '?', 1)) AS normalized_path
				FROM {$visits_table}
				WHERE page_path IS NOT NULL AND page_path != ''
				AND visit_time >= DATE_SUB(NOW(), INTERVAL %d DAY)",
				$days
			)
		);

		$set = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$path = self::normalize_path( (string) $row );
			if ( '' !== $path ) {
				$set[ $path ] = true;
			}
		}
		return $set;
	}

	/**
	 * Product paths to exclude from the Pages never-visited list when Woo is active.
	 *
	 * @return array<string, true>
	 */
	public static function get_product_path_exclusions(): array {
		if ( ! apply_filters( 'llmagnet_commerce_runtime_available', false )
			|| ! class_exists( __NAMESPACE__ . '\\WooCommerce' )
			|| ! WooCommerce::is_active() ) {
			return [];
		}
		$paths = WooCommerce::get_product_paths();
		$set   = [];
		foreach ( is_array( $paths ) ? $paths : [] as $path ) {
			$normalized = self::normalize_path( (string) $path );
			if ( '' !== $normalized ) {
				$set[ $normalized ] = true;
			}
		}
		return $set;
	}

	/**
	 * Whether a post should appear on the never-visited Pages list.
	 *
	 * @param \WP_Post              $post              Post object.
	 * @param array<string, true>     $visited_paths     Visited paths in window.
	 * @param array<string, true>     $product_paths     Woo product paths to skip.
	 * @param Generator|null          $generator         Export gate (optional).
	 * @return bool
	 */
	public static function is_never_visited_page_candidate(
		\WP_Post $post,
		array $visited_paths,
		array $product_paths = [],
		$generator = null
	): bool {
		if ( 'publish' !== $post->post_status ) {
			return false;
		}
		if ( ! in_array( $post->post_type, self::page_list_post_types(), true ) ) {
			return false;
		}
		if ( post_password_required( $post ) ) {
			return false;
		}

		if ( $generator instanceof Generator && ! $generator->is_post_exportable( $post ) ) {
			return false;
		}

		$path = self::path_from_post( $post );
        if ( '' === $path ) {
            return false;
        }

        foreach ( Crawl_Coverage::path_variants( $path ) as $variant ) {
            if ( isset( $product_paths[ $variant ] ) ) {
                return false;
            }
        }

        return ! self::is_path_visited( $path, $visited_paths );
	}

	/**
	 * Max published posts scanned per never-visited count/list request.
	 *
	 * @return int
	 */
	public static function max_scan_posts(): int {
		return max( 100, (int) apply_filters( 'llmagnet_crawl_coverage_max_scan', 5000 ) );
	}

	/**
	 * Batch size when scanning posts for never-visited pagination.
	 *
	 * @param int $limit Page size.
	 * @return int
	 */
	public static function scan_batch_size( int $limit ): int {
		return max( $limit * 3, 50 );
	}
}
