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

require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-local-plan.php';

/**
 * WordPress admin hook / page slug mapping for the React shell.
 */
class Admin_WP_Helper {

	/**
	 * Map WP admin screen hook to ?page= slug for the React admin shell.
	 *
	 * @param string $hook Current admin hook.
	 * @return string|null
	 */
	public static function wp_page_from_hook( string $hook ): ?string {
		$map = [
			'toplevel_page_llmagnet-ai-seo-optimizer'          => 'llmagnet-ai-seo-optimizer',
			'llmagnet_page_llmagnet-ai-seo-overview'           => 'llmagnet-ai-seo-overview',
			'llmagnet_page_llmagnet-ai-seo-pages'              => 'llmagnet-ai-seo-pages',
			'llmagnet_page_llmagnet-ai-seo-products'           => 'llmagnet-ai-seo-products',
			'llmagnet_page_llmagnet-ai-seo-bot-analytics'      => 'llmagnet-ai-seo-bot-analytics',
			'llmagnet_page_llmagnet-ai-seo-reports'            => 'llmagnet-ai-seo-reports',
			'llmagnet_page_llmagnet-ai-seo-content-settings'   => 'llmagnet-ai-seo-content-settings',
			'llmagnet_page_llmagnet-ai-seo-schema-jsonld'      => 'llmagnet-ai-seo-schema-jsonld',
			'llmagnet_page_llmagnet-ai-seo-agent-ready'        => 'llmagnet-ai-seo-agent-ready',
			'llmagnet_page_llmagnet-ai-seo-mcp'                => 'llmagnet-ai-seo-mcp',
			'llmagnet_page_llmagnet-ai-seo-system-information' => 'llmagnet-ai-seo-system-information',
		];
		return $map[ $hook ] ?? null;
	}

	/**
	 * Deep link that opens the details drawer for a post on the plugin's
	 * Pages/Products analytics page (adoption plan Phase 0.3). The React
	 * side reads the `llmagnet_drawer` query param on mount.
	 *
	 * @param int $post_id Post ID.
	 * @return string Admin URL.
	 */
	public static function drawer_url( int $post_id ): string {
		$page = ( 'product' === get_post_type( $post_id ) )
			? 'llmagnet-ai-seo-products'
			: 'llmagnet-ai-seo-pages';

		return add_query_arg(
			[
				'page'            => $page,
				'llmagnet_drawer' => absint( $post_id ),
			],
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Check if the current user has premium access (Freemius), falling back
	 * to an admin-capability check when the SDK is unavailable. Canonical
	 * version of the private helper that used to live in class-admin.php.
	 *
	 * @return bool
	 */
	public static function is_premium_user(): bool {
		return self::can_use_premium_code();
	}

	/**
	 * Whether the site may use premium plugin features (Freemius license or trial).
	 *
	 * @return bool
	 */
	public static function can_use_premium_code(): bool {
		$override = Local_Plan::get_override();
		if ( null !== $override ) {
			return ! empty( $override['is_premium'] );
		}

		if ( function_exists( 'lltg_fs' ) ) {
			return lltg_fs()->can_use_premium_code();
		}

		return current_user_can( 'manage_options' );
	}

	/**
	 * Whether the install matches a Freemius plan (respects local `.env.local` override).
	 *
	 * @param string $plan  Plan slug: free, pro, plus, enterprise.
	 * @param bool   $exact When true, require an exact plan match.
	 * @return bool
	 */
	public static function is_plan( string $plan, bool $exact = false ): bool {
		$override = Local_Plan::get_override();
		if ( null !== $override ) {
			return self::plan_matches( (string) $override['plan_name'], $plan, $exact );
		}

		if ( function_exists( 'lltg_fs' ) ) {
			return lltg_fs()->is_plan( $plan, $exact );
		}

		return false;
	}

	/**
	 * Whether the install is on a commerce-capable plan (Plus/Enterprise or trial).
	 *
	 * @return bool
	 */
	public static function has_commerce_access(): bool {
		$data = self::get_plan_data();
		if ( ! empty( $data['is_trial'] ) ) {
			return true;
		}

		return in_array( $data['plan_name'], [ 'plus', 'enterprise' ], true );
	}

	/**
	 * Whether the install is in a Freemius trial (respects local override).
	 *
	 * @return bool
	 */
	public static function is_trial(): bool {
		return ! empty( self::get_plan_data()['is_trial'] );
	}

	/**
	 * Whether the install has a paid Freemius subscription (respects local override).
	 *
	 * @return bool
	 */
	public static function is_paying(): bool {
		return ! empty( self::get_plan_data()['is_paying'] );
	}

	/**
	 * Whether the site should still be offered a free trial: free plan, not in
	 * trial, not paying, and the trial was never utilized before.
	 *
	 * @return bool
	 */
	public static function is_trial_promo_eligible(): bool {
		$data = self::get_plan_data();

		if ( ! empty( $data['is_trial'] ) || ! empty( $data['is_paying'] ) ) {
			return false;
		}

		if ( 'free' !== ( $data['plan_name'] ?? 'free' ) ) {
			return false;
		}

		if ( ! empty( $data['is_trial_utilized'] ) ) {
			return false;
		}

		return true;
	}

	/**
	 * URL of the in-dashboard pricing page with the trial flow pre-selected.
	 *
	 * @return string
	 */
	public static function trial_url(): string {
		if ( function_exists( 'lltg_fs' ) && null === Local_Plan::get_override() ) {
			$fs = lltg_fs();
			if ( $fs ) {
				return $fs->get_trial_url();
			}
		}

		return admin_url( 'admin.php?page=llmagnet-ai-seo-optimizer-pricing&trial=true' );
	}

	/**
	 * Freemius plan payload shared by the admin localize payloads.
	 *
	 * Canonical version of the identical copies that used to live in
	 * class-admin.php, class-dashboard-widget.php and class-elementor.php
	 * (improvement plan P2-1).
	 *
	 * @return array Plan data including name, title, and status.
	 */
	public static function get_plan_data(): array {
		$override = Local_Plan::get_override();
		if ( null !== $override ) {
			return $override;
		}

		return self::get_freemius_plan_data();
	}

	/**
	 * Raw Freemius plan payload without local override.
	 *
	 * @return array Plan data including name, title, and status.
	 */
	private static function get_freemius_plan_data(): array {
		$plan_data = [
			'is_premium'        => false,
			'plan_name'         => 'free',
			'plan_title'        => 'Free Version',
			'is_paying'         => false,
			'is_trial'          => false,
			'is_trial_utilized' => false,
			'trial_ends'        => null,
		];

		if ( function_exists( 'lltg_fs' ) ) {
			$fs = lltg_fs();

			if ( $fs->is_plan( 'enterprise' ) ) {
				$plan_name  = 'enterprise';
				$plan_title = 'Enterprise Version';
			} elseif ( $fs->is_plan( 'plus' ) ) {
				$plan_name  = 'plus';
				$plan_title = 'Plus Version';
			} elseif ( $fs->is_plan( 'pro' ) ) {
				$plan_name  = 'pro';
				$plan_title = 'Pro Version';
			} else {
				$plan_name  = 'free';
				$plan_title = 'Free Version';
			}

			$trial_ends = null;
			if ( $fs->is_trial() ) {
				$site = $fs->get_site();
				if ( $site && ! empty( $site->trial_ends ) ) {
					// Freemius stores UTC datetimes ("Y-m-d H:i:s"); normalize to ISO 8601 for the JS side.
					$timestamp  = strtotime( $site->trial_ends . ' UTC' );
					$trial_ends = $timestamp ? gmdate( 'c', $timestamp ) : null;
				}
			}

			$plan_data = [
				'is_premium'        => $fs->is_premium(),
				'plan_name'         => $plan_name,
				'plan_title'        => $plan_title,
				'is_paying'         => $fs->is_paying(),
				'is_trial'          => $fs->is_trial(),
				'is_trial_utilized' => $fs->is_trial_utilized(),
				'trial_ends'        => $trial_ends,
			];
		}

		return $plan_data;
	}

	/**
	 * @param string $current Current plan slug.
	 * @param string $plan    Plan slug to test against.
	 * @param bool   $exact   Require exact match.
	 * @return bool
	 */
	private static function plan_matches( string $current, string $plan, bool $exact ): bool {
		if ( $exact ) {
			return $current === $plan;
		}

		$rank = [
			'free'       => 0,
			'pro'        => 1,
			'plus'       => 2,
			'enterprise' => 3,
		];

		$current_rank = $rank[ $current ] ?? 0;
		$plan_rank    = $rank[ $plan ] ?? 0;

		return $current_rank >= $plan_rank;
	}

	/**
	 * Whether the ?page= slug belongs to this plugin admin UI.
	 *
	 * @param string $wp_page Page slug.
	 * @return bool
	 */
	public static function is_plugin_wp_page( string $wp_page ): bool {
		$valid = [
			'llmagnet-ai-seo-optimizer',
			'llmagnet-ai-seo-overview',
			'llmagnet-ai-seo-pages',
			'llmagnet-ai-seo-products',
			'llmagnet-ai-seo-bot-analytics',
			'llmagnet-ai-seo-reports',
			'llmagnet-ai-seo-content-settings',
			'llmagnet-ai-seo-schema-jsonld',
			'llmagnet-ai-seo-agent-ready',
			'llmagnet-ai-seo-mcp',
			'llmagnet-ai-seo-system-information',
		];
		return in_array( $wp_page, $valid, true );
	}
}
