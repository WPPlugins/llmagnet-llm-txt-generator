<?php
/**
 * Robots.txt integration class
 *
 * Virtual robots.txt only. The plugin never writes a physical robots.txt.
 *
 * 1. Legacy llms.txt reference (`llms-txt:` directive) — appended via the
 *    `robots_txt` filter when the site is public and no other plugin owns
 *    robots.txt output.
 *
 * 2. Agent Rules managed block — named AI-crawler allow/deny groups +
 *    Content-Signal + Sitemap line, contained between sentinel comments:
 *
 *        # BEGIN LLMagnet Agent Rules
 *        ...
 *        # END LLMagnet Agent Rules
 *
 *    Replace-not-append on the virtual file: every render strips any
 *    existing sentinel block, then appends a fresh one when the feature is
 *    enabled. A physical robots.txt is read for status only. get_status()
 *    returns `manual_block` so an admin can paste the same text in.
 *
 *    Gated by Agent_Readiness_Options::is_feature_enabled('robots_ai_rules')
 *    (default OFF). When Seo_Plugin_Detector::owns_robots() reports another
 *    plugin owns robots.txt output, the filter path stays out of the file.
 *
 *    Bot list is sourced from Bot_Registry. The final directives list is
 *    filterable via `llmagnet_ai_bot_directives`.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( __NAMESPACE__ . '\\Bot_Registry' ) ) {
    require_once __DIR__ . '/class-bot-registry.php';
}

class Robots_Txt {

    /**
     * Sentinel opening the managed agent-rules block.
     */
    const AGENT_BLOCK_BEGIN = '# BEGIN LLMagnet Agent Rules';

    /**
     * Sentinel closing the managed agent-rules block.
     */
    const AGENT_BLOCK_END = '# END LLMagnet Agent Rules';

    /**
     * Per-bot allow/deny map option. Shape: directive key => 'allow'|'deny'.
     * Missing keys default to 'allow' (we are a visibility plugin — blocking
     * is opt-in per bot). Autoload off (written with update_option(..., false)).
     */
    const OPTION_AI_BOTS = 'llmagnet_robots_ai_bots';

    /**
     * Content-Signal switches option (D3-3 / spec F2 + open question OD-1).
     *
     * Shape: [ 'enabled' => bool, 'search' => bool, 'ai_input' => bool, 'ai_train' => bool ].
     *
     * OD-1 resolution (conservative default, recorded 2026-06-12): the ENTIRE
     * Content-Signal block defaults OFF ('enabled' => false) — no signal is
     * emitted until the user explicitly enables it. When enabled, the UI
     * defaults are search=yes, ai-input=yes, ai-train=no (the most
     * conservative stance for rights holders). Revisit if product decides
     * visibility-first (ai-train=yes) instead.
     */
    const OPTION_CONTENT_SIGNAL = 'llmagnet_robots_content_signal';

    /**
     * Bot_Registry canonical name => published robots.txt User-agent tokens.
     *
     * Only registry bots present in this map produce directives, and only
     * while they remain in Bot_Registry::get_bots() — drop a bot from the
     * registry and its robots.txt group disappears too (dependency D5).
     *
     * @var array<string, string[]>
     */
    private const REGISTRY_ROBOTS_TOKENS = [
        'ChatGPT'           => [ 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User' ],
        'Claude'            => [ 'ClaudeBot', 'Claude-User', 'Claude-SearchBot' ],
        'Gemini'            => [ 'Google-Extended' ],
        'Perplexity'        => [ 'PerplexityBot', 'Perplexity-User' ],
        'Llama'             => [ 'meta-externalagent' ],
        'Mistral'           => [ 'MistralAI-User' ],
        // Phase D gate: former SUPPLEMENTAL_ROBOTS_TOKENS entries, absorbed
        // into Bot_Registry under the same canonical names (registry tail =
        // same robots.txt group order, same policy option keys).
        'Applebot-Extended' => [ 'Applebot-Extended' ],
        'Bytespider'        => [ 'Bytespider' ],
        'CCBot'             => [ 'CCBot' ],
        'Amazonbot'         => [ 'Amazonbot' ],
        'Cohere'            => [ 'cohere-ai' ],
    ];

    /**
     * Initialize hooks
     *
     * @return void
     */
    public function init(): void {
        if ( get_option( 'llmagnet_robots_txt_inject', true ) ) {
            add_filter( 'robots_txt', [ $this, 'inject_via_filter' ], 10, 2 );
        }

        // Agent Rules managed block (F2). Always hooked at a later priority
        // (after every other robots_txt contributor has run, so the
        // strip/re-append and "Sitemap: present?" checks see the final
        // output); the callback self-gates on the feature toggle and on
        // SEO-plugin robots ownership.
        add_filter( 'robots_txt', [ $this, 'inject_agent_rules_via_filter' ], 20, 2 );

        add_action( 'rest_api_init', [ $this, 'register_rest_routes' ] );
    }

    /**
     * Register REST API routes
     *
     * @return void
     */
    public function register_rest_routes(): void {
        register_rest_route( 'llm-analytics/v1', '/robots-status', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'rest_get_status' ],
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
        ] );

        register_rest_route( 'llm-analytics/v1', '/robots-inject', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'rest_enable_virtual_inject' ],
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
        ] );
    }

    /**
     * Turn on the virtual llms.txt line in robots.txt.
     *
     * Does not write a file. A physical robots.txt is left untouched and the
     * response carries manual_block for the admin to paste.
     *
     * @return \WP_REST_Response
     */
    public function rest_enable_virtual_inject(): \WP_REST_Response {
        if ( ! get_option( 'llmagnet_robots_txt_inject', true ) ) {
            update_option( 'llmagnet_robots_txt_inject', true );
        }

        if ( ! has_filter( 'robots_txt', [ $this, 'inject_via_filter' ] ) ) {
            add_filter( 'robots_txt', [ $this, 'inject_via_filter' ], 10, 2 );
        }

        $status  = $this->get_status();
        $virtual = empty( $status['has_physical_file'] );

        return new \WP_REST_Response(
            [
                'success' => $virtual && ! empty( $status['has_llms_reference'] ),
                'status'  => $status,
            ],
            200
        );
    }

    /**
     * REST callback: get robots.txt status
     *
     * @return \WP_REST_Response
     */
    public function rest_get_status(): \WP_REST_Response {
        return new \WP_REST_Response( $this->get_status(), 200 );
    }

    /**
     * WordPress filter callback — append llms-txt directive to virtual robots.txt
     *
     * @param string $output Current robots.txt content
     * @param bool   $public Whether the site is public
     * @return string
     */
    public function inject_via_filter( string $output, bool $public ): string {
        if ( ! $public ) {
            return $output;
        }

        // Coexistence (F2): when an SEO plugin owns robots.txt output (e.g.
        // SEOPress PRO's robots.txt editor, which replaces the entire virtual
        // file), appending our line either duplicates or contradicts theirs
        // depending on filter order. Same rule as the agent-rules block:
        // stay out of the filter and leave robots.txt to its owner.
        if ( $this->robots_owned_externally() ) {
            return $output;
        }

        $llms_url = home_url( '/llms.txt' );

        if ( strpos( $output, 'llms.txt' ) === false ) {
            $output .= "\n# LLMagnet AI Visibility\nllms-txt: " . esc_url( $llms_url ) . "\n";
        }

        return $output;
    }

    // ── Agent Rules managed block ──────────────────────────────────────────────

    /**
     * Whether the robots.txt AI rules feature is enabled
     *
     * Defaults OFF per Agent_Readiness_Options (every agent-readiness
     * feature ships disabled).
     *
     * @return bool
     */
    public function agent_rules_enabled(): bool {
        return class_exists( __NAMESPACE__ . '\\Agent_Readiness_Options' )
            && Agent_Readiness_Options::is_feature_enabled( 'robots_ai_rules' );
    }

    /**
     * Whether another plugin owns robots.txt output (F2 coexistence)
     *
     * @return bool
     */
    public function robots_owned_externally(): bool {
        return class_exists( __NAMESPACE__ . '\\Seo_Plugin_Detector' )
            && Seo_Plugin_Detector::owns_robots();
    }

    /**
     * WordPress filter callback — manage the agent-rules sentinel block in virtual robots.txt
     *
     * Replace-not-append: any pre-existing sentinel block is stripped first,
     * then a fresh block is appended only when the feature is enabled, the
     * site is public, and no other plugin owns robots.txt output. Running
     * the filter twice therefore never duplicates, and disabling the toggle
     * removes exactly the managed block.
     *
     * @param string $output Current robots.txt content.
     * @param bool   $public Whether the site is public.
     * @return string
     */
    public function inject_agent_rules_via_filter( string $output, bool $public ): string {
        $output = $this->strip_agent_block( $output );

        if ( ! $public || ! $this->agent_rules_enabled() ) {
            return $output;
        }

        // When another plugin owns robots.txt output, leave the virtual file
        // alone. A physical robots.txt is never written; get_status() returns
        // manual_block for the admin to paste.
        if ( $this->robots_owned_externally() ) {
            return $output;
        }

        return rtrim( $output ) . "\n\n" . $this->build_agent_rules_block( $output ) . "\n";
    }

    /**
     * Build the managed sentinel block body
     *
     * @param string $context_output The robots.txt content the block will be
     *                               appended to (already stripped of any
     *                               previous managed block) — used to decide
     *                               whether a Sitemap: line is needed.
     * @return string Block including BEGIN/END sentinels, no trailing newline.
     */
    public function build_agent_rules_block( string $context_output = '' ): string {
        $lines = [ self::AGENT_BLOCK_BEGIN ];

        // Content-Signal (D3-3) — entire block defaults OFF per OD-1 resolution.
        //
        // The directive is emitted INSIDE each user-agent group, not once
        // after them: a blank line terminates a record in robots.txt, so a
        // Content-Signal line sitting on its own belongs to no group and
        // parsers are free to ignore it. It is deliberately not put under
        // `User-agent: *` either — that group belongs to WordPress core and
        // whichever SEO plugin is installed, and adding a second `*` group
        // would be fighting them for it.
        $content_signal = $this->get_content_signal_line();

        // Per-bot allow/deny groups (D3-2, sourced from Bot_Registry — D5).
        foreach ( $this->get_agent_directives() as $directive ) {
            if ( empty( $directive['tokens'] ) || ! is_array( $directive['tokens'] ) ) {
                continue;
            }
            foreach ( $directive['tokens'] as $token ) {
                $lines[] = 'User-agent: ' . $token;
            }
            $lines[] = ( isset( $directive['policy'] ) && 'deny' === $directive['policy'] ) ? 'Disallow: /' : 'Allow: /';
            if ( '' !== $content_signal ) {
                $lines[] = $content_signal;
            }
            $lines[] = '';
        }

        // Sitemap reference (D3-5) — only when absent everywhere else.
        if ( false === stripos( $context_output, 'sitemap:' ) ) {
            $lines[] = 'Sitemap: ' . $this->get_sitemap_url();
            $lines[] = '';
        }

        // Schemamap reference (F6.2 — FA-4): listed while the schemamap
        // endpoint is live. Comment-prefixed because `schemamap:` is not a
        // robots.txt directive any parser is required to understand.
        if ( class_exists( __NAMESPACE__ . '\\Schemamap' ) && Schemamap::is_enabled() ) {
            $lines[] = '# Schemamap: ' . home_url( '/' . Schemamap::PATH );
            $lines[] = '';
        }

        while ( '' === end( $lines ) ) {
            array_pop( $lines );
        }
        $lines[] = self::AGENT_BLOCK_END;

        return implode( "\n", $lines );
    }

    /**
     * Directives list: which bots get a robots.txt group and with what policy
     *
     * Sourced from Bot_Registry (dependency D5): registry bot names are
     * mapped to their published User-agent tokens; a registry bot with no
     * known robots token is skipped, and a bot removed from the registry
     * disappears here too.
     *
     * Filterable via `llmagnet_ai_bot_directives` (spec F2) so the list can
     * be corrected without a release.
     *
     * @return array<string, array{bot: ?string, tokens: string[], policy: string}>
     */
    public function get_agent_directives(): array {
        $policies   = get_option( self::OPTION_AI_BOTS, [] );
        $policies   = is_array( $policies ) ? $policies : [];
        $policy_for = static function ( string $key ) use ( $policies ): string {
            return ( isset( $policies[ $key ] ) && 'deny' === $policies[ $key ] ) ? 'deny' : 'allow';
        };

        $directives = [];

        foreach ( array_keys( Bot_Registry::get_bots() ) as $bot_name ) {
            if ( empty( self::REGISTRY_ROBOTS_TOKENS[ $bot_name ] ) ) {
                continue;
            }
            $directives[ $bot_name ] = [
                'bot'    => $bot_name,
                'tokens' => self::REGISTRY_ROBOTS_TOKENS[ $bot_name ],
                'policy' => $policy_for( $bot_name ),
            ];
        }

        /**
         * Filter the robots.txt agent directives list.
         *
         * @param array $directives Directive entries keyed by bot/crawler name:
         *                          [ 'bot' => ?string, 'tokens' => string[], 'policy' => 'allow'|'deny' ].
         */
        $directives = apply_filters( 'llmagnet_ai_bot_directives', $directives );

        return is_array( $directives ) ? $directives : [];
    }

    /**
     * Content-Signal switch settings merged over defaults
     *
     * OD-1 conservative resolution: 'enabled' defaults false (no signal is
     * emitted at all until the user turns it on); once enabled the switch
     * defaults are search=yes, ai-input=yes, ai-train=no.
     *
     * @return array{enabled: bool, search: bool, ai_input: bool, ai_train: bool}
     */
    public function get_content_signal_settings(): array {
        $defaults = [
            'enabled'  => false,
            'search'   => true,
            'ai_input' => true,
            'ai_train' => false,
        ];

        $stored = get_option( self::OPTION_CONTENT_SIGNAL, [] );
        if ( ! is_array( $stored ) ) {
            return $defaults;
        }

        $settings = [];
        foreach ( $defaults as $key => $default ) {
            $settings[ $key ] = array_key_exists( $key, $stored ) ? (bool) $stored[ $key ] : $default;
        }

        return $settings;
    }

    /**
     * The Content-Signal directive line, or '' when none should be emitted
     *
     * Proposed spec: https://contentsignals.org/ —
     * `Content-Signal: search=yes, ai-input=yes, ai-train=no`
     *
     * @return string
     */
    public function get_content_signal_line(): string {
        $signal = $this->get_content_signal_settings();
        if ( empty( $signal['enabled'] ) ) {
            return '';
        }

        return sprintf(
            'Content-Signal: search=%s, ai-input=%s, ai-train=%s',
            $signal['search'] ? 'yes' : 'no',
            $signal['ai_input'] ? 'yes' : 'no',
            $signal['ai_train'] ? 'yes' : 'no'
        );
    }

    /**
     * Sitemap URL to reference from the managed block.
     *
     * Prefers Yoast, Rank Math, or All in One SEO when their helpers exist.
     * Otherwise uses core get_sitemap_url( 'index' ), then /wp-sitemap.xml.
     *
     * @return string
     */
    public function get_sitemap_url(): string {
        $seo = $this->seo_plugin_sitemap_url();
        if ( '' !== $seo ) {
            return $seo;
        }

        if ( function_exists( 'get_sitemap_url' ) ) {
            $core = get_sitemap_url( 'index' );
            if ( is_string( $core ) && '' !== $core ) {
                return $core;
            }
        }

        return home_url( '/wp-sitemap.xml' );
    }

    /**
     * Sitemap index URL from an active SEO plugin, or ''.
     *
     * @return string
     */
    private function seo_plugin_sitemap_url(): string {
        if ( function_exists( 'wpseo_xml_sitemaps_enabled' ) && class_exists( 'WPSEO_Sitemaps_Router' ) ) {
            $url = \WPSEO_Sitemaps_Router::get_base_url( 'sitemap_index.xml' );
            if ( is_string( $url ) && '' !== $url ) {
                return $url;
            }
        }

        if ( function_exists( 'rank_math' ) && class_exists( '\RankMath\Sitemap\Router' ) ) {
            $url = \RankMath\Sitemap\Router::get_base_url( 'sitemap_index.xml' );
            if ( is_string( $url ) && '' !== $url ) {
                return $url;
            }
        }

        if ( function_exists( 'aioseo' ) ) {
            $plugin = aioseo();
            if ( is_object( $plugin )
                && isset( $plugin->sitemap->helpers )
                && is_object( $plugin->sitemap->helpers )
                && method_exists( $plugin->sitemap->helpers, 'getUrl' ) ) {
                $url = $plugin->sitemap->helpers->getUrl( 'general' );
                if ( is_string( $url ) && '' !== $url ) {
                    return $url;
                }
            }
        }

        return '';
    }

    /**
     * Strip every managed sentinel block (and any dangling opener) from content
     *
     * @param string $content robots.txt content.
     * @return string
     */
    private function strip_agent_block( string $content ): string {
        $begin = preg_quote( self::AGENT_BLOCK_BEGIN, '/' );
        $end   = preg_quote( self::AGENT_BLOCK_END, '/' );

        // Complete blocks (lazy match handles multiple occurrences).
        $stripped = preg_replace( '/\h*' . $begin . '.*?' . $end . '\h*\R?/s', '', $content );
        if ( is_string( $stripped ) ) {
            $content = $stripped;
        }

        // Dangling opener with no closer (corrupted manual edit): strip to EOF.
        $stripped = preg_replace( '/\h*' . $begin . '(?:(?!' . $end . ').)*$/s', '', $content );
        if ( is_string( $stripped ) ) {
            $content = $stripped;
        }

        return $content;
    }

    /**
     * Copy-paste robots.txt snippet for a physical file this plugin will not write.
     *
     * @return string
     */
    private function manual_block_text(): string {
        $lines   = [];
        $lines[] = '# LLMagnet AI Visibility';
        $lines[] = 'llms-txt: ' . esc_url_raw( home_url( '/llms.txt' ) );
        if ( $this->agent_rules_enabled() ) {
            $lines[] = '';
            $lines[] = $this->build_agent_rules_block( '' );
        }
        return implode( "\n", $lines ) . "\n";
    }

    /**
     * Get current robots.txt status.
     *
     * Reads a physical robots.txt when one exists and returns manual_block
     * for the admin to paste. Does not write the file.
     *
     * @return array{has_physical_file: bool, has_llms_reference: bool, injection_method: string, robots_txt_url: string, manual_block: string, agent_rules: array}
     */
    public function get_status(): array {
        $physical_path      = ABSPATH . 'robots.txt';
        $has_physical       = file_exists( $physical_path );
        $has_reference      = false;
        $physical_has_block = false;

        if ( $has_physical ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- read-only status check of an existing robots.txt.
            $content = file_get_contents( $physical_path );
            if ( is_string( $content ) ) {
                $has_reference      = strpos( $content, 'llms.txt' ) !== false;
                $physical_has_block = strpos( $content, self::AGENT_BLOCK_BEGIN ) !== false;
            }
        } else {
            $virtual       = apply_filters( 'robots_txt', '', (bool) get_option( 'blog_public' ) );
            $has_reference = strpos( $virtual, 'llms.txt' ) !== false;
        }

        $inject_enabled = get_option( 'llmagnet_robots_txt_inject', true );

        $owned_externally = $this->robots_owned_externally();
        $owner_label      = null;
        if ( $owned_externally && class_exists( __NAMESPACE__ . '\\Seo_Plugin_Detector' ) ) {
            $owner_label = Seo_Plugin_Detector::get_owner_label( 'robots_txt' );
        }

        if ( $has_physical ) {
            $injection_method = 'manual';
        } elseif ( $inject_enabled ) {
            $injection_method = 'filter';
        } else {
            $injection_method = 'none';
        }

        return [
            'has_physical_file'  => $has_physical,
            'has_llms_reference' => $has_reference,
            'injection_method'   => $injection_method,
            'robots_txt_url'     => home_url( '/robots.txt' ),
            'manual_block'       => $has_physical ? $this->manual_block_text() : '',
            'agent_rules'        => [
                'enabled'            => $this->agent_rules_enabled(),
                'seo_robots_owner'   => $owner_label,
                // Filter path is active only when nothing else owns robots
                // and there is no physical file (a physical file bypasses
                // the robots_txt filter entirely).
                'filter_active'      => $this->agent_rules_enabled() && ! $owned_externally && ! $has_physical,
                'physical_has_block' => $physical_has_block,
                'content_signal'     => $this->get_content_signal_settings(),
                'sitemap_url'        => $this->get_sitemap_url(),
                'directives'         => $this->get_agent_directives(),
            ],
        ];
    }
}
