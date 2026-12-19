<?php
/**
 * Small helpers extracted from Admin to keep class-admin.php maintainable.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress admin hook / page slug mapping for the React shell.
 */
class Admin_WP_Helper {

	/**
	 * Admin screens shipped with this plugin. Other code may append screens through llmagnet_admin_pages.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_admin_pages(): array {
		$parent = 'llmagnet-ai-seo-optimizer';
		$pages  = array(
			array(
				'slug'        => $parent,
				'page_title'  => __( 'LLMagnet AI SEO', 'llmagnet-llm-txt-generator' ),
				'menu_title'  => __( 'LLMagnet', 'llmagnet-llm-txt-generator' ),
				'capability'  => 'manage_options',
				'parent_slug' => '',
				'nav'         => false,
				'nav_id'      => 'llmagnet',
				'nav_label'   => __( 'LLMagnet', 'llmagnet-llm-txt-generator' ),
			),
			array(
				'slug'        => $parent,
				'page_title'  => __( 'Dashboard', 'llmagnet-llm-txt-generator' ),
				'menu_title'  => __( 'Dashboard', 'llmagnet-llm-txt-generator' ),
				'capability'  => 'manage_options',
				'parent_slug' => $parent,
				'nav'         => true,
				'nav_id'      => 'overview',
				'nav_label'   => __( 'Overview', 'llmagnet-llm-txt-generator' ),
			),
			array(
				'slug'        => 'llmagnet-ai-seo-pages',
				'page_title'  => __( 'Pages', 'llmagnet-llm-txt-generator' ),
				'menu_title'  => __( 'Pages', 'llmagnet-llm-txt-generator' ),
				'capability'  => 'manage_options',
				'parent_slug' => $parent,
				'nav'         => true,
				'nav_id'      => 'pages',
				'nav_label'   => __( 'Pages', 'llmagnet-llm-txt-generator' ),
			),
			array(
				'slug'        => 'llmagnet-ai-seo-bot-analytics',
				'page_title'  => __( 'Bot Analytics', 'llmagnet-llm-txt-generator' ),
				'menu_title'  => __( 'Bot Analytics', 'llmagnet-llm-txt-generator' ),
				'capability'  => 'manage_options',
				'parent_slug' => $parent,
				'nav'         => true,
				'nav_id'      => 'bot-analytics',
				'nav_label'   => __( 'Bot Analytics', 'llmagnet-llm-txt-generator' ),
			),
			array(
				'slug'        => 'llmagnet-ai-seo-connections',
				'page_title'  => __( 'GA4 & Search Console', 'llmagnet-llm-txt-generator' ),
				'menu_title'  => __( 'GA4 & Search Console', 'llmagnet-llm-txt-generator' ),
				'capability'  => 'manage_options',
				'parent_slug' => $parent,
				'nav'         => true,
				'nav_id'      => 'connections',
				'nav_label'   => __( 'GA4 & Search Console', 'llmagnet-llm-txt-generator' ),
			),
			array(
				'slug'        => 'llmagnet-ai-seo-content-settings',
				'page_title'  => __( 'LLMs.txt', 'llmagnet-llm-txt-generator' ),
				'menu_title'  => __( 'LLMs.txt', 'llmagnet-llm-txt-generator' ),
				'capability'  => 'manage_options',
				'parent_slug' => $parent,
				'nav'         => true,
				'nav_id'      => 'llms-txt',
				'nav_label'   => __( 'LLMs.txt', 'llmagnet-llm-txt-generator' ),
			),
			array(
				'slug'        => 'llmagnet-ai-seo-agent-ready',
				'page_title'  => __( 'Agent Ready', 'llmagnet-llm-txt-generator' ),
				'menu_title'  => __( 'Agent Ready', 'llmagnet-llm-txt-generator' ),
				'capability'  => 'manage_options',
				'parent_slug' => $parent,
				'nav'         => true,
				'nav_id'      => 'agent-ready',
				'nav_label'   => __( 'Agent Ready', 'llmagnet-llm-txt-generator' ),
			),
			array(
				'slug'        => 'llmagnet-ai-seo-mcp',
				'page_title'  => __( 'MCP & AI', 'llmagnet-llm-txt-generator' ),
				'menu_title'  => __( 'MCP & AI', 'llmagnet-llm-txt-generator' ),
				'capability'  => 'manage_options',
				'parent_slug' => $parent,
				'nav'         => true,
				'nav_id'      => 'mcp',
				'nav_label'   => __( 'MCP & AI', 'llmagnet-llm-txt-generator' ),
			),
			array(
				'slug'        => 'llmagnet-ai-seo-system-information',
				'page_title'  => __( 'Settings', 'llmagnet-llm-txt-generator' ),
				'menu_title'  => __( 'Settings', 'llmagnet-llm-txt-generator' ),
				'capability'  => 'manage_options',
				'parent_slug' => $parent,
				'nav'         => false,
				'nav_id'      => 'settings',
				'nav_label'   => __( 'Settings', 'llmagnet-llm-txt-generator' ),
			),
		);

		/**
		 * Admin menu registry. Listeners may append screens.
		 *
		 * @param array<int, array<string, mixed>> $pages Page definitions.
		 */
		return apply_filters( 'llmagnet_admin_pages', $pages );
	}

	/**
	 * In-app nav items for pages flagged nav=true.
	 *
	 * @return array<int, array{id: string, label: string, slug: string}>
	 */
	public static function get_admin_nav_items(): array {
		$items = array();
		foreach ( self::admin_page_list() as $page ) {
			if ( empty( $page['nav'] ) ) {
				continue;
			}
			$items[] = array(
				'id'    => isset( $page['nav_id'] ) ? (string) $page['nav_id'] : '',
				'label' => isset( $page['nav_label'] ) ? (string) $page['nav_label'] : '',
				'slug'  => isset( $page['slug'] ) ? (string) $page['slug'] : '',
			);
		}

		/**
		 * In-app navigation derived from the admin page registry.
		 *
		 * @param array<int, array{id: string, label: string, slug: string}> $items Nav items.
		 */
		return apply_filters( 'llmagnet_admin_nav_items', $items );
	}

	/**
	 * Register WordPress menus from get_admin_pages().
	 *
	 * Call this from admin_menu instead of a hardcoded add_menu_page list.
	 * The callback receives the page array. Top-level icon and position match
	 * the existing LLMagnet menu (position 26).
	 *
	 * @param callable $callback Render callback.
	 * @param string   $icon     Menu icon URL or data URI.
	 * @param int      $position Menu position.
	 * @return void
	 */
	public static function register_admin_menus( $callback, $icon = '', $position = 26 ) {
		foreach ( self::admin_page_list() as $page ) {
			$slug = isset( $page['slug'] ) ? (string) $page['slug'] : '';
			if ( '' === $slug ) {
				continue;
			}

			$page_title = isset( $page['page_title'] ) ? (string) $page['page_title'] : '';
			$menu_title = isset( $page['menu_title'] ) ? (string) $page['menu_title'] : '';
			$capability = isset( $page['capability'] ) ? (string) $page['capability'] : 'manage_options';
			$parent     = isset( $page['parent_slug'] ) ? (string) $page['parent_slug'] : '';
			$render     = static function () use ( $callback, $page ) {
				if ( is_callable( $callback ) ) {
					call_user_func( $callback, $page );
				}
			};

			if ( '' === $parent ) {
				add_menu_page(
					$page_title,
					$menu_title,
					$capability,
					$slug,
					$render,
					$icon,
					(int) $position
				);
				continue;
			}

			add_submenu_page(
				$parent,
				$page_title,
				$menu_title,
				$capability,
				$slug,
				$render
			);
		}
	}

	/**
	 * Map WP admin screen hook to ?page= slug for the React admin shell.
	 *
	 * @param string $hook Current admin hook.
	 * @return string|null
	 */
	public static function wp_page_from_hook( string $hook ): ?string {
		foreach ( self::admin_page_list() as $page ) {
			$slug = isset( $page['slug'] ) ? (string) $page['slug'] : '';
			if ( '' === $slug ) {
				continue;
			}
			$parent   = isset( $page['parent_slug'] ) ? (string) $page['parent_slug'] : '';
			$expected = ( '' === $parent )
				? 'toplevel_page_' . $slug
				: 'llmagnet_page_' . $slug;
			if ( $hook === $expected ) {
				return $slug;
			}
		}
		return null;
	}

	/**
	 * Deep link that opens the details drawer for a post on the Pages screen.
	 * The React side reads the `llmagnet_drawer` query param on mount.
	 *
	 * @param int $post_id Post ID.
	 * @return string Admin URL.
	 */
	public static function drawer_url( int $post_id ): string {
		$page = 'llmagnet-ai-seo-pages';
		if ( 'product' === get_post_type( $post_id ) && self::is_plugin_wp_page( 'llmagnet-ai-seo-products' ) ) {
			$page = 'llmagnet-ai-seo-products';
		}

		return add_query_arg(
			array(
				'page'            => $page,
				'llmagnet_drawer' => absint( $post_id ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Plan payload shared by admin localize calls.
	 *
	 * This plugin returns an empty array. Listeners may replace it.
	 *
	 * @return array
	 */
	public static function get_plan_data(): array {
		return apply_filters( 'llmagnet_plan_data', array() );
	}

	/**
	 * Whether the ?page= slug belongs to this plugin admin UI.
	 *
	 * @param string $wp_page Page slug.
	 * @return bool
	 */
	public static function is_plugin_wp_page( string $wp_page ): bool {
		foreach ( self::admin_page_list() as $page ) {
			if ( isset( $page['slug'] ) && (string) $page['slug'] === $wp_page ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Filtered page list, always an array of page arrays.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function admin_page_list(): array {
		$pages = self::get_admin_pages();
		if ( ! is_array( $pages ) ) {
			return array();
		}

		$list = array();
		foreach ( $pages as $page ) {
			if ( is_array( $page ) ) {
				$list[] = $page;
			}
		}
		return $list;
	}
}
