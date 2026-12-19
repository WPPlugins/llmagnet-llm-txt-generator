<?php
/**
 * Uninstall cleanup.
 *
 * Removes plugin options, transients, scheduled events, post meta, and — when
 * the delete-on-uninstall setting is enabled — analytics tables. Generated
 * files in the site root and uploads are left in place.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// WordPress defines ABSPATH before loading this file. The privacy class
// exits unless that constant is set, so load it only after the guard above.
$llmagnet_privacy_file = __DIR__ . '/includes/class-privacy.php';
if ( is_readable( $llmagnet_privacy_file ) ) {
    require_once $llmagnet_privacy_file;
}

// unsubscribe_lifecycle_contact() returns immediately unless this class is loaded.
$llmagnet_brevo_file = __DIR__ . '/includes/class-brevo-client.php';
if ( is_readable( $llmagnet_brevo_file ) ) {
    require_once $llmagnet_brevo_file;
}

unset( $llmagnet_privacy_file, $llmagnet_brevo_file );

/**
 * Delete this plugin's data for the current site.
 *
 * Options, transients, and tables are per-site. Callers on multisite switch
 * the blog before invoking this. Does not delete files in the site root.
 *
 * @return void
 */
function llmagnet_aiseo_uninstall_current_site() {
	global $wpdb;

	if ( class_exists( 'LLMagnet_AI_SEO_Optimizer\\Privacy' )
		&& \LLMagnet_AI_SEO_Optimizer\Privacy::is_email_consent_enabled() ) {
		\LLMagnet_AI_SEO_Optimizer\Privacy::unsubscribe_lifecycle_contact();
	}

	// Get plugin settings before the option itself is deleted.
	$settings = get_option( 'llmagnet_ai_seo_optimizer_settings', array() );

// Delete plugin options.
$options = array(
    // Core.
    'llmagnet_ai_seo_optimizer_settings',
    'llmagnet_brevo_api_key_enc',

    // MCP (mcp-ai-spec §9 / §B4).
    'llmagnet_mcp_api_token',   // Legacy WP-CLI token.
    'llmagnet_mcp_settings',    // enabled / access_mode / bridge_abilities.
    'llmagnet_mcp_tokens',      // Managed token records (hashes only).
    'llmagnet_mcp_activity',    // Activity ring buffer.

    // MCP OAuth 2.1 authorization server (class-mcp-oauth / class-mcp-tokens).
    'llmagnet_mcp_oauth_clients', // Dynamic client registration (DCR) records.
    'llmagnet_mcp_oauth_grants',  // Issued authorization grants (hashes only).

    // Per-post score store (adoption plan Phase 0).
    'llmagnet_score_priority_queue',

    // Agent-readiness (agent-readiness spec Phase 0).
    'llmagnet_agent_readiness',
    'llmagnet_agent_card',
    'llmagnet_agent_headers',
    'llmagnet_agent_audit_last',
    'llmagnet_agent_audit_history',
    'llmagnet_indexnow_key',
    'llmagnet_well_known_rules_hash',

    // Agent-readiness Phase D (Lane D3): robots AI rules + well-known providers.
    'llmagnet_robots_ai_bots',
    'llmagnet_robots_content_signal',
    'llmagnet_security_txt_expires',

    // Agent-readiness Phase E (Lane E3): WebMCP add-to-cart opt-in.
    'llmagnet_webmcp_add_to_cart',

    // Phase F (Lane F-A): markdown endpoints, discovery, OG, security
    // headers, IndexNow.
    'llmagnet_markdown_conneg',       // F5 Accept-negotiation opt-in.
    'llmagnet_restore_feed_links',    // F6.3 feed-link restoration.
    'llmagnet_schemamap_cache',       // F6.2 generated schemamap entries.
    'llmagnet_canonical_fill',        // F7 canonical fill opt-in.
    'llmagnet_meta_description_fill', // F7 meta-description fill opt-in.
    'llmagnet_security_headers',      // F8.1 per-header flags + csp_policy.
    'llmagnet_indexnow_queue',        // F8.2 pending ping queue.
    'llmagnet_indexnow_log',          // F8.2 last-20 ping log.

    // Consent + lifecycle (must not survive reinstall without a new opt-in).
    'llmagnet_telemetry_consent',
    'llmagnet_email_consent',
    'llmagnet_news_feed_consent',
    'llmagnet_data_retention_days',
    'llmagnet_lifecycle_email_log',
    'llmagnet_lifecycle_email_state',
    'llmagnet_onboarding_state',
    'llmagnet_report_email',
    'llmagnet_install_timestamp',
    'llmagnet_llms_full_size_warning',
    // LLMagnet account connection (endpoint + encrypted key) and its send log.
    'llmagnet_platform_connection',
    'llmagnet_platform_stats',
);
foreach ( $options as $option ) {
    delete_option( $option );
}

delete_transient( 'llmagnet_ai_seo_optimizer_last_run' );
delete_transient( 'llmagnet_seo_plugins_active' );
delete_transient( 'llmagnet_glance_visits_30d' ); // Dashboard At a Glance cache (Lane D1).
delete_transient( 'llmagnet_admin_bar_site_score' ); // Admin-bar site score cache (Lane F-B).
delete_transient( 'llmagnet_activation_redirect' );

// Clear cron hooks (normally cleared on deactivation; belt and braces).
wp_clear_scheduled_hook( 'llmagnet_score_backfill' );
wp_clear_scheduled_hook( 'llmagnet_agent_audit_weekly' ); // Lane E3 (Agent-Ready audit).
wp_clear_scheduled_hook( 'llmagnet_indexnow_ping' ); // Lane F-A (debounced IndexNow single event).
wp_clear_scheduled_hook( 'llmagnet_platform_flush' ); // Pending AI bot visit reports.
delete_transient( 'llmagnet_platform_flush_lock' );

// The queue of bot visits not yet reported: a send buffer, not site data, so it
// goes regardless of the "delete data on uninstall" setting.
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- prefixed table name only.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}llmagnet_platform_queue" );

if ( ! empty( $settings['delete_on_uninstall'] ) ) {
    foreach ( array(
        $wpdb->prefix . 'llm_bot_visits',
        $wpdb->prefix . 'llm_bot_clicks',
        $wpdb->prefix . 'llm_bot_page_clicks',
        $wpdb->prefix . 'llm_visibility_scores',
    ) as $table ) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- prefixed table names only.
        $wpdb->query( "DROP TABLE IF EXISTS {$table}" );
    }
}

// Plugin post meta (score store + llms.txt exclude toggle + publish nudge).
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s, %s, %s)",
        '_llmagnet_score',
        '_llmagnet_score_updated',
        '_llmagnet_exclude_from_llms',
        '_llmagnet_publish_nudge'
    )
);

// Publish-nudge per-user ring buffer (Lane F-B).
delete_metadata( 'user', 0, 'llmagnet_nudge_shown_posts', '', true );

// MCP transients (dynamic per-IP keys: brute-force + anonymous rate limit).
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( '_transient_llmagnet_mcp_fail_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_llmagnet_mcp_fail_' ) . '%',
        $wpdb->esc_like( '_transient_llmagnet_mcp_anon_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_llmagnet_mcp_anon_' ) . '%'
    )
);

// WebMCP public-route per-IP rate-limit transients (Lane E3; 60s TTL, self-expire).
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( '_transient_llmagnet_pubrl_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_llmagnet_pubrl_' ) . '%'
    )
);

// OAuth authorization-code (short-lived) + DCR register rate-limit transients
// (class-mcp-oauth; dynamic per-code / per-IP keys).
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( '_transient_llmagnet_oauth_code_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_llmagnet_oauth_code_' ) . '%',
        $wpdb->esc_like( '_transient_llmagnet_oauth_reg_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_llmagnet_oauth_reg_' ) . '%'
    )
);
}

if ( is_multisite() ) {
	$llmagnet_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $llmagnet_site_ids as $llmagnet_site_id ) {
		switch_to_blog( (int) $llmagnet_site_id );
		llmagnet_aiseo_uninstall_current_site();
		restore_current_blog();
	}
} else {
	llmagnet_aiseo_uninstall_current_site();
}
