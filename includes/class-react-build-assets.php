<?php
/**
 * Helpers for Vite-built ES module bundles under assets/react-build/.
 *
 * Elementor Cloud (and similar hosts) rewrite enqueued script URLs to
 * index.php?dynamic_asset=… which breaks relative import() resolution inside
 * ES modules. We force direct /wp-content/plugins/… URLs for our bundles.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * React/Vite asset URL normalization for managed WordPress hosts.
 */
class React_Build_Assets {

	/**
	 * Admin wp_page slug => Vite entry filename (without .js).
	 */
	const ADMIN_PAGE_FILES = [
		'llmagnet-ai-seo-optimizer'        => 'dashboard',
		'llmagnet-ai-seo-overview'         => 'overview',
		'llmagnet-ai-seo-pages'            => 'pages',
		'llmagnet-ai-seo-bot-analytics'    => 'bot-analytics',
		'llmagnet-ai-seo-connections'      => 'connections',
		'llmagnet-ai-seo-content-settings' => 'content-settings',
		'llmagnet-ai-seo-agent-ready'      => 'agent-ready',
		'llmagnet-ai-seo-mcp'              => 'mcp',
		'llmagnet-ai-seo-system-information' => 'system-information',
	];

	/**
	 * Register filters.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'script_loader_src', [ self::class, 'force_direct_module_src' ], 999, 2 );
	}

	/**
	 * Base URL for JS entry/chunk files (trailing slash).
	 *
	 * @return string
	 */
	public static function js_base_url(): string {
		return LLMAGNET_AISEO_PLUGIN_URL . 'assets/react-build/js/';
	}

	/**
	 * Canonical URL for a react-build JS file under assets/react-build/js/.
	 *
	 * @param string $file Filename without directory (e.g. "dashboard" or "bot-traffic-chart.js").
	 * @return string
	 */
	public static function js_file_url( string $file ): string {
		$name = substr( $file, -3 ) === '.js' ? $file : $file . '.js';
		return add_query_arg( 'ver', LLMAGNET_AISEO_VERSION, self::js_base_url() . $name );
	}

	/**
	 * Map plugin admin wp_page slugs to direct entry bundle URLs.
	 *
	 * @return array<string, string>
	 */
	public static function admin_page_scripts(): array {
		$scripts = [];
		foreach ( self::ADMIN_PAGE_FILES as $slug => $file ) {
			$scripts[ $slug ] = self::js_file_url( $file );
		}
		return apply_filters( 'llmagnet_admin_page_scripts', $scripts );
	}

	/**
	 * Replace dynamic_asset proxy URLs with direct plugin file URLs.
	 *
	 * @param string $src    Script src.
	 * @param string $handle Script handle (unused — match by URL path).
	 * @return string
	 */
	public static function force_direct_module_src( string $src, string $handle ): string {
		unset( $handle );

		$canonical = self::canonical_react_build_url( $src );
		return $canonical ?? $src;
	}

	/**
	 * Absolute path to the main plugin file.
	 *
	 * Prefers LLMAGNET_AISEO_PLUGIN_FILE. Falls back to plugin_dir_path via
	 * LLMAGNET_AISEO_PLUGIN_DIR and the plugin basename.
	 *
	 * @return string
	 */
	private static function plugin_main_file(): string {
		if ( defined( 'LLMAGNET_AISEO_PLUGIN_FILE' ) ) {
			$file = LLMAGNET_AISEO_PLUGIN_FILE;
			if ( is_string( $file ) && '' !== $file ) {
				return $file;
			}
		}

		if ( defined( 'LLMAGNET_AISEO_PLUGIN_DIR' ) && defined( 'LLMAGNET_AISEO_PLUGIN_BASENAME' ) ) {
			return LLMAGNET_AISEO_PLUGIN_DIR . basename( LLMAGNET_AISEO_PLUGIN_BASENAME );
		}

		if ( defined( 'LLMAGNET_AISEO_PLUGIN_BASENAME' ) ) {
			return trailingslashit( WP_PLUGIN_DIR ) . LLMAGNET_AISEO_PLUGIN_BASENAME;
		}

		return '';
	}

	/**
	 * URL path of the plugin directory, without a trailing slash.
	 *
	 * @return string
	 */
	private static function plugin_url_path(): string {
		$plugin_file = self::plugin_main_file();
		if ( '' === $plugin_file ) {
			return '';
		}

		$path = wp_parse_url( plugins_url( '', $plugin_file ), PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return '';
		}

		$path      = untrailingslashit( $path );
		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( is_string( $home_path ) && '' !== $home_path && '/' !== $home_path ) {
			$home_path = untrailingslashit( $home_path );
			if ( 0 === strpos( $path, $home_path ) ) {
				$path = substr( $path, strlen( $home_path ) );
			}
		}

		if ( '' === $path ) {
			return '';
		}

		return '/' === $path[0] ? $path : '/' . $path;
	}

	/**
	 * Fragments that identify this plugin's react-build assets in a URL or path.
	 *
	 * @return string[]
	 */
	private static function react_build_markers(): array {
		$markers = [];

		$url_path = self::plugin_url_path();
		if ( '' !== $url_path ) {
			$markers[] = $url_path . '/assets/react-build/';
		}

		if ( defined( 'LLMAGNET_AISEO_PLUGIN_BASENAME' ) ) {
			$folder = dirname( LLMAGNET_AISEO_PLUGIN_BASENAME );
			if ( '.' !== $folder && '' !== $folder ) {
				$markers[] = $folder . '/assets/react-build/';
			}
		}

		return array_values( array_unique( $markers ) );
	}

	/**
	 * @param string $path URL or filesystem-relative path.
	 * @return bool
	 */
	private static function contains_react_build( string $path ): bool {
		foreach ( self::react_build_markers() as $marker ) {
			if ( false !== strpos( $path, $marker ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Make a react-build path site-root relative so home_url() can prefix it.
	 *
	 * @param string $path Matched asset path.
	 * @return string
	 */
	private static function normalize_react_build_path( string $path ): string {
		$base = self::plugin_url_path();
		if ( '' === $base ) {
			return $path;
		}

		$pos = strpos( $path, $base );
		if ( false !== $pos ) {
			return substr( $path, $pos );
		}

		$folder = basename( $base );
		if ( '' !== $folder && 0 === strpos( $path, $folder . '/assets/react-build/' ) ) {
			$parent = dirname( $base );
			if ( '.' !== $parent && '' !== $parent ) {
				return $parent . '/' . ltrim( $path, '/' );
			}
		}

		return $path;
	}

	/**
	 * Resolve a react-build script URL to the canonical direct plugin URL.
	 *
	 * @param string $src Script src (may use dynamic_asset or already be direct).
	 * @return string|null Canonical URL, or null when not our asset.
	 */
	public static function canonical_react_build_url( string $src ): ?string {
		if ( ! self::contains_react_build( $src ) ) {
			return null;
		}

		$path = null;
		$ver  = null;

		if ( strpos( $src, 'dynamic_asset=' ) !== false ) {
			$query = wp_parse_url( $src, PHP_URL_QUERY );
			if ( ! is_string( $query ) ) {
				return null;
			}
			parse_str( $query, $params );
			if ( empty( $params['dynamic_asset'] ) || ! is_string( $params['dynamic_asset'] ) ) {
				return null;
			}
			$path = $params['dynamic_asset'];
			if ( ! empty( $params['ver'] ) ) {
				$ver = (string) $params['ver'];
			}
		} else {
			$base = self::plugin_url_path();
			if ( '' === $base ) {
				return null;
			}
			$pattern = '#(' . preg_quote( $base, '#' ) . '/assets/react-build/[^?\s]+)#';
			if ( preg_match( $pattern, $src, $matches ) ) {
				$path = $matches[1];
				if ( preg_match( '#[?&]ver=([^&]+)#', $src, $ver_match ) ) {
					$ver = $ver_match[1];
				}
			}
		}

		if ( ! is_string( $path ) || ! self::contains_react_build( $path ) ) {
			return null;
		}

		$path = self::normalize_react_build_path( $path );

		$direct = home_url( $path );
		if ( $ver !== null && $ver !== '' ) {
			$direct = add_query_arg( 'ver', $ver, $direct );
		}

		return $direct;
	}
}
