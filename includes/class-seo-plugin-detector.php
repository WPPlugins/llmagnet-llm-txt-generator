<?php
/**
 * SEO / feature plugin detector
 *
 * Detects Yoast SEO, Rank Math, All in One SEO, SEOPress, and The SEO
 * Framework and exposes per-capability ownership queries so LLMagnet
 * never double-emits what another plugin already owns
 * (agent-readiness-spec Phase 0.4).
 *
 * Capabilities: titles, meta_description, canonical, open_graph, sitemap,
 * robots_txt, breadcrumb_schema, indexnow, llms_txt.
 *
 * Consumed by:
 * - Agent-Ready audit (F1): mark checks "handled by {plugin}" instead of fail.
 * - OG / canonical verify-or-fill (F7): never emit when a plugin owns it.
 * - robots.txt AI rules (F2): coexistence mode when robots.txt is owned.
 * - IndexNow (F8): auto-disable when Rank Math / AIOSEO IndexNow is active.
 *
 * Detection results are cached in a transient (same approach as
 * `llmagnet_woo_active`) and invalidated on plugin (de)activation. The
 * capability map is filterable via `llmagnet_seo_plugin_capabilities`.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Detector for SEO plugins and their capability ownership
 */
class Seo_Plugin_Detector {

    /**
     * Transient caching the list of active SEO plugin slugs.
     */
    const TRANSIENT = 'llmagnet_seo_plugins_active';

    /**
     * Known capability keys.
     *
     * @var string[]
     */
    const CAPABILITIES = [
        'titles',
        'meta_description',
        'canonical',
        'open_graph',
        'sitemap',
        'robots_txt',
        'breadcrumb_schema',
        'json_ld',
        'indexnow',
        'llms_txt',
    ];

    /**
     * Plugin slugs in ownership-priority order with display labels.
     *
     * When several SEO plugins are active (rare but possible), the first
     * active one in this order is reported as the capability owner.
     *
     * @var array<string, string>
     */
    private static $plugins = [
        'yoast'    => 'Yoast SEO',
        'rankmath' => 'Rank Math SEO',
        'aioseo'   => 'All in One SEO',
        'seopress' => 'SEOPress',
        'tsf'      => 'The SEO Framework',
    ];

    /**
     * Initialize cache-invalidation hooks
     *
     * Optional but recommended: keeps the transient honest when plugins are
     * switched on/off without waiting for expiry.
     *
     * @return void
     */
    public function init(): void {
        add_action( 'activated_plugin', [ __CLASS__, 'clear_detection_cache' ] );
        add_action( 'deactivated_plugin', [ __CLASS__, 'clear_detection_cache' ] );
    }

    /**
     * Get active SEO plugins as slug => label
     *
     * @param bool $skip_cache Force fresh detection.
     * @return array<string, string>
     */
    public static function get_active( bool $skip_cache = false ): array {
        if ( ! $skip_cache ) {
            $cached = get_transient( self::TRANSIENT );
            if ( is_array( $cached ) ) {
                return array_intersect_key( self::$plugins, array_flip( $cached ) );
            }
        }

        $active = [];
        foreach ( array_keys( self::$plugins ) as $slug ) {
            if ( self::detect( $slug ) ) {
                $active[] = $slug;
            }
        }

        set_transient( self::TRANSIENT, $active, HOUR_IN_SECONDS );

        return array_intersect_key( self::$plugins, array_flip( $active ) );
    }

    /**
     * Whether a specific SEO plugin is active
     *
     * @param string $slug Plugin slug (yoast|rankmath|aioseo|seopress|tsf).
     * @return bool
     */
    public static function is_active( string $slug ): bool {
        $active = self::get_active();
        return isset( $active[ $slug ] );
    }

    /**
     * Whether any of the known SEO plugins is active
     *
     * @return bool
     */
    public static function any_active(): bool {
        return [] !== self::get_active();
    }

    /**
     * Uncached detection by class/function/constant existence
     *
     * @param string $slug Plugin slug.
     * @return bool
     */
    public static function detect( string $slug ): bool {
        switch ( $slug ) {
            case 'yoast':
                return defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' );
            case 'rankmath':
                return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
            case 'aioseo':
                return defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' );
            case 'seopress':
                return defined( 'SEOPRESS_VERSION' ) || function_exists( 'seopress_init' );
            case 'tsf':
                return defined( 'THE_SEO_FRAMEWORK_VERSION' ) || function_exists( 'tsf' ) || function_exists( 'the_seo_framework' );
            default:
                return false;
        }
    }

    /**
     * Capability map: plugin slug => capability => bool
     *
     * Built per call (cheap array work) so dynamic bits — premium editions,
     * optional modules — reflect the current install. Filterable via
     * `llmagnet_seo_plugin_capabilities` so the map can be corrected
     * without a release.
     *
     * @return array<string, array<string, bool>>
     */
    public static function get_capability_map(): array {
        $map = [
            'yoast' => [
                'titles'            => true,
                'meta_description'  => true,
                'canonical'         => true,
                'open_graph'        => true,
                'sitemap'           => true,
                'robots_txt'        => false, // File editor only (manual tool) — no managed output.
                'breadcrumb_schema' => true,
                'json_ld'           => true,
                'indexnow'          => defined( 'WPSEO_PREMIUM_VERSION' ),
                'llms_txt'          => self::yoast_llms_txt_enabled(),
            ],
            'rankmath' => [
                'titles'            => true,
                'meta_description'  => true,
                'canonical'         => true,
                'open_graph'        => true,
                'sitemap'           => true,
                'robots_txt'        => true, // Edits virtual robots.txt output.
                'breadcrumb_schema' => true,
                'json_ld'           => true,
                'indexnow'          => self::rankmath_instant_indexing_active(),
                'llms_txt'          => self::rankmath_llms_txt_enabled(),
            ],
            'aioseo' => [
                'titles'            => true,
                'meta_description'  => true,
                'canonical'         => true,
                'open_graph'        => true,
                'sitemap'           => true,
                'robots_txt'        => true, // Robots.txt editor hooks the robots_txt filter.
                'breadcrumb_schema' => true,
                'json_ld'           => true,
                'indexnow'          => class_exists( '\AIOSEO\Plugin\Addons\IndexNow\IndexNow' ) || function_exists( 'aioseo_index_now' ),
                'llms_txt'          => self::aioseo_llms_txt_enabled(),
            ],
            'seopress' => [
                'titles'            => true,
                'meta_description'  => true,
                'canonical'         => true,
                'open_graph'        => true,
                'sitemap'           => true,
                'robots_txt'        => defined( 'SEOPRESS_PRO_VERSION' ), // robots.txt editor is Pro.
                'breadcrumb_schema' => defined( 'SEOPRESS_PRO_VERSION' ),
                'json_ld'           => true,
                'indexnow'          => false,
                'llms_txt'          => self::seopress_llms_txt_enabled(),
            ],
            'tsf' => [
                'titles'            => true,
                'meta_description'  => true,
                'canonical'         => true,
                'open_graph'        => true,
                'sitemap'           => true,
                'robots_txt'        => false,
                'breadcrumb_schema' => false,
                'json_ld'           => true,
                'indexnow'          => false,
                'llms_txt'          => false,
            ],
        ];

        /**
         * Filter the per-plugin capability ownership map.
         *
         * @param array $map plugin slug => [ capability => bool ].
         */
        $filtered = apply_filters( 'llmagnet_seo_plugin_capabilities', $map );

        return is_array( $filtered ) ? $filtered : $map;
    }

    /**
     * Which active plugin owns a capability
     *
     * @param string $capability One of self::CAPABILITIES.
     * @return string|false Owning plugin slug, or false when unowned.
     */
    public static function owns( string $capability ) {
        $active = self::get_active();
        if ( [] === $active ) {
            return false;
        }

        $map = self::get_capability_map();

        foreach ( array_keys( $active ) as $slug ) {
            if ( ! empty( $map[ $slug ][ $capability ] ) ) {
                return $slug;
            }
        }

        return false;
    }

    /**
     * Human-readable label of the plugin owning a capability
     *
     * For audit findings: "handled by {plugin}".
     *
     * @param string $capability One of self::CAPABILITIES.
     * @return string|null Plugin label, or null when unowned.
     */
    public static function get_owner_label( string $capability ): ?string {
        $slug = self::owns( $capability );
        return false !== $slug && isset( self::$plugins[ $slug ] ) ? self::$plugins[ $slug ] : null;
    }

    /**
     * Whether another plugin owns robots.txt output
     *
     * @return bool
     */
    public static function owns_robots(): bool {
        return false !== self::owns( 'robots_txt' );
    }

    /**
     * Whether another plugin owns the XML sitemap
     *
     * @return bool
     */
    public static function owns_sitemap(): bool {
        return false !== self::owns( 'sitemap' );
    }

    /**
     * Whether another plugin owns Open Graph tags
     *
     * @return bool
     */
    public static function owns_og(): bool {
        return false !== self::owns( 'open_graph' );
    }

    /**
     * Whether another plugin owns rel="canonical"
     *
     * @return bool
     */
    public static function owns_canonical(): bool {
        return false !== self::owns( 'canonical' );
    }

    /**
     * Whether another plugin owns document titles
     *
     * @return bool
     */
    public static function owns_titles(): bool {
        return false !== self::owns( 'titles' );
    }

    /**
     * Whether another plugin owns the meta description
     *
     * @return bool
     */
    public static function owns_meta_description(): bool {
        return false !== self::owns( 'meta_description' );
    }

    /**
     * Whether another plugin owns BreadcrumbList schema
     *
     * @return bool
     */
    public static function owns_breadcrumb_schema(): bool {
        return false !== self::owns( 'breadcrumb_schema' );
    }

    /**
     * Whether another plugin owns JSON-LD / Schema.org output
     *
     * @return bool
     */
    public static function owns_json_ld(): bool {
        return false !== self::owns( 'json_ld' );
    }

    /**
     * Human-readable label of the plugin owning JSON-LD output
     *
     * @return string|null
     */
    public static function get_json_ld_owner_label(): ?string {
        return self::get_owner_label( 'json_ld' );
    }

    /**
     * Whether another plugin owns IndexNow pinging
     *
     * @return bool
     */
    public static function owns_indexnow(): bool {
        return false !== self::owns( 'indexnow' );
    }

    /**
     * Whether another plugin owns /llms.txt output
     *
     * True when a detected SEO plugin has its own llms.txt feature ENABLED
     * (not merely available): SEOPress PRO (virtual, rewrite-based), Yoast
     * (physical file, opt-in toggle), Rank Math (virtual, module), or AIOSEO
     * (physical file, on by default). When owned, LLMagnet must neither write
     * physical llms.txt / llms-full.txt files (they shadow virtual
     * implementations at the web-server level) nor serve its own virtual
     * fallback (it would intercept the request before the owner can).
     *
     * @return bool
     */
    public static function owns_llms_txt(): bool {
        return false !== self::owns( 'llms_txt' );
    }

    /**
     * Human-readable label of the plugin owning llms.txt output
     *
     * @return string|null
     */
    public static function get_llms_txt_owner_label(): ?string {
        return self::get_owner_label( 'llms_txt' );
    }

    /**
     * Whether a post should be excluded from LLMagnet exports because an
     * active SEO plugin marks it noindex (Yoast, Rank Math, AIOSEO, SEOPress,
     * The SEO Framework). Mirrors each plugin's per-post robots setting and,
     * when unset, the post-type default for that plugin.
     *
     * Filterable via `llmagnet_is_post_noindex`.
     *
     * @param int          $post_id Post ID.
     * @param \WP_Post|null $post    Optional post object (avoids a lookup).
     * @return bool True when the post must not appear in llms.txt / llms-full /
     *              llms-docs or MCP markdown tools.
     */
    public static function is_post_noindex( int $post_id, $post = null ): bool {
        if ( $post_id <= 0 ) {
            return true;
        }

        if ( ! $post instanceof \WP_Post ) {
            $post = get_post( $post_id );
        }
        if ( ! $post instanceof \WP_Post ) {
            return true;
        }

        // Site-wide "discourage search engines" — treat as noindex for exports.
        if ( '0' === (string) get_option( 'blog_public' ) ) {
            return true;
        }

        $noindex = false;

        foreach ( array_keys( self::get_active() ) as $slug ) {
            if ( self::plugin_marks_post_noindex( $slug, $post_id, $post ) ) {
                $noindex = true;
                break;
            }
        }

        /**
         * Filter whether a post is treated as noindex for LLMagnet exports.
         *
         * @param bool     $noindex Whether the post is noindex.
         * @param int      $post_id Post ID.
         * @param \WP_Post $post    Post object.
         */
        return (bool) apply_filters( 'llmagnet_is_post_noindex', $noindex, $post_id, $post );
    }

    /**
     * Per-plugin noindex check for one post.
     *
     * @param string   $slug    Plugin slug from self::$plugins.
     * @param int      $post_id Post ID.
     * @param \WP_Post $post    Post object.
     * @return bool
     */
    private static function plugin_marks_post_noindex( string $slug, int $post_id, \WP_Post $post ): bool {
        switch ( $slug ) {
            case 'yoast':
                return self::yoast_post_is_noindex( $post_id, $post );
            case 'rankmath':
                return self::rankmath_post_is_noindex( $post_id, $post );
            case 'aioseo':
                return self::aioseo_post_is_noindex( $post_id, $post );
            case 'seopress':
                return self::seopress_post_is_noindex( $post_id, $post );
            case 'tsf':
                return self::tsf_post_is_noindex( $post_id, $post );
            default:
                return false;
        }
    }

    /**
     * Yoast SEO noindex for a post (explicit meta, then post-type default).
     *
     * @param int      $post_id Post ID.
     * @param \WP_Post $post    Post object.
     * @return bool
     */
    private static function yoast_post_is_noindex( int $post_id, \WP_Post $post ): bool {
        if ( ! self::detect( 'yoast' ) ) {
            return false;
        }

        if ( class_exists( 'WPSEO_Meta' ) && method_exists( 'WPSEO_Meta', 'get_value' ) ) {
            $explicit = \WPSEO_Meta::get_value( 'meta-robots-noindex', $post_id );
            if ( '1' === (string) $explicit ) {
                return true;
            }
            if ( '2' === (string) $explicit ) {
                return false;
            }
        } else {
            $explicit = get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true );
            if ( '1' === (string) $explicit ) {
                return true;
            }
            if ( '2' === (string) $explicit ) {
                return false;
            }
        }

        if ( class_exists( 'WPSEO_Options' ) && method_exists( 'WPSEO_Options', 'get' ) ) {
            return (bool) \WPSEO_Options::get( 'noindex-' . $post->post_type, false );
        }

        return false;
    }

    /**
     * Rank Math noindex for a post.
     *
     * @param int      $post_id Post ID.
     * @param \WP_Post $post    Post object.
     * @return bool
     */
    private static function rankmath_post_is_noindex( int $post_id, \WP_Post $post ): bool {
        if ( ! self::detect( 'rankmath' ) ) {
            return false;
        }

        $robots = get_post_meta( $post_id, 'rank_math_robots', true );
        if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
            return true;
        }
        if ( is_string( $robots ) && false !== stripos( $robots, 'noindex' ) ) {
            return true;
        }

        if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'get_post_meta' ) ) {
            $robots = \RankMath\Helper::get_post_meta( 'robots', $post_id );
            if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
                return true;
            }
        }

        if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'get_settings' ) ) {
            $key = 'titles.pt_' . $post->post_type . '_robots';
            $default = \RankMath\Helper::get_settings( $key );
            if ( is_array( $default ) && in_array( 'noindex', $default, true ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * All in One SEO noindex for a post.
     *
     * @param int      $post_id Post ID.
     * @param \WP_Post $post    Post object.
     * @return bool
     */
    private static function aioseo_post_is_noindex( int $post_id, \WP_Post $post ): bool {
        if ( ! self::detect( 'aioseo' ) ) {
            return false;
        }

        if ( function_exists( 'aioseo' ) ) {
            try {
                $meta = aioseo()->meta->metaData->getMetaData( $post_id );
                if ( is_object( $meta ) ) {
                    if ( ! empty( $meta->robots_noindex ) ) {
                        return true;
                    }
                    if ( isset( $meta->robots_noindex ) && false === $meta->robots_noindex ) {
                        return false;
                    }
                }
            } catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- fall through to meta/default.
                // Options/meta API shape changed.
            }
        }

        $explicit = get_post_meta( $post_id, '_aioseo_robots_noindex', true );
        if ( '' !== $explicit && null !== $explicit ) {
            return (bool) $explicit;
        }

        return false;
    }

    /**
     * SEOPress noindex for a post (`_seopress_robots_index` = yes means noindex).
     *
     * @param int      $post_id Post ID.
     * @param \WP_Post $post    Post object.
     * @return bool
     */
    private static function seopress_post_is_noindex( int $post_id, \WP_Post $post ): bool {
        if ( ! self::detect( 'seopress' ) ) {
            return false;
        }

        $index = get_post_meta( $post_id, '_seopress_robots_index', true );
        if ( 'yes' === $index ) {
            return true;
        }
        if ( 'no' === $index ) {
            return false;
        }

        $global = get_option( 'seopress_titles_option_name', [] );
        if ( is_array( $global ) ) {
            $key = 'seopress_robots_index_' . $post->post_type;
            if ( ! empty( $global[ $key ] ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The SEO Framework noindex for a post.
     *
     * @param int      $post_id Post ID.
     * @param \WP_Post $post    Post object.
     * @return bool
     */
    private static function tsf_post_is_noindex( int $post_id, \WP_Post $post ): bool {
        if ( ! self::detect( 'tsf' ) ) {
            return false;
        }

        if ( function_exists( 'the_seo_framework' ) ) {
            $tsf = the_seo_framework();
            if ( is_object( $tsf ) && method_exists( $tsf, 'is_post_noindex' ) ) {
                return (bool) $tsf->is_post_noindex( $post_id );
            }
        }

        if ( function_exists( 'tsf' ) ) {
            $tsf = tsf();
            if ( is_object( $tsf ) && method_exists( $tsf, 'is_post_noindex' ) ) {
                return (bool) $tsf->is_post_noindex( $post_id );
            }
        }

        return false;
    }

    /**
     * Clear the cached detection result
     *
     * @return void
     */
    public static function clear_detection_cache(): void {
        delete_transient( self::TRANSIENT );
    }

    /**
     * Whether Rank Math's Instant Indexing (IndexNow) module is enabled
     *
     * Falls back to true when Rank Math is active but the helper is
     * unavailable (older versions bundle the module).
     *
     * @return bool
     */
    private static function rankmath_instant_indexing_active(): bool {
        if ( ! self::detect( 'rankmath' ) ) {
            return false;
        }

        if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) ) {
            return (bool) \RankMath\Helper::is_module_active( 'instant-indexing' );
        }

        return true;
    }

    /**
     * Whether Yoast SEO's llms.txt feature is enabled
     *
     * Site Features → LLMS.txt toggle, stored as `enable_llms_txt` in the
     * `wpseo` option. Off by default, so absence of the helper means off.
     *
     * @return bool
     */
    private static function yoast_llms_txt_enabled(): bool {
        if ( ! self::detect( 'yoast' ) ) {
            return false;
        }

        if ( class_exists( 'WPSEO_Options' ) && method_exists( 'WPSEO_Options', 'get' ) ) {
            return (bool) \WPSEO_Options::get( 'enable_llms_txt', false );
        }

        return false;
    }

    /**
     * Whether Rank Math's "LLMS Txt" module is enabled
     *
     * Module slug `llms-txt` (Rank Math ≥ 1.0.245); serves /llms.txt
     * virtually. Off by default, so absence of the helper means off.
     *
     * @return bool
     */
    private static function rankmath_llms_txt_enabled(): bool {
        if ( ! self::detect( 'rankmath' ) ) {
            return false;
        }

        if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) ) {
            return (bool) \RankMath\Helper::is_module_active( 'llms-txt' );
        }

        return false;
    }

    /**
     * Whether AIOSEO's llms.txt feature is enabled
     *
     * `aioseo()->options->sitemap->llms->enable` — ON by default, and AIOSEO
     * writes a physical llms.txt into the web root. Falls back to true when
     * the options object is unavailable (matches the plugin's default).
     *
     * @return bool
     */
    private static function aioseo_llms_txt_enabled(): bool {
        if ( ! self::detect( 'aioseo' ) ) {
            return false;
        }

        if ( function_exists( 'aioseo' ) ) {
            try {
                $options = aioseo()->options;
                if ( is_object( $options ) && isset( $options->sitemap->llms->enable ) ) {
                    return (bool) $options->sitemap->llms->enable;
                }
            } catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- fall through to the default.
                // Options API shape changed — fall back to the plugin default.
            }
        }

        return true;
    }

    /**
     * Whether SEOPress serves /llms.txt on this install
     *
     * Serving is a PRO feature (Agent Readiness, SEOPress ≥ 9.8), gated by
     * the `toggle-llms` key of the `seopress_toggle` option — which SEOPress
     * defaults to '1' (enabled). Free-only installs never serve llms.txt.
     *
     * @return bool
     */
    private static function seopress_llms_txt_enabled(): bool {
        if ( ! defined( 'SEOPRESS_PRO_VERSION' ) ) {
            return false;
        }

        $toggles = get_option( 'seopress_toggle', [] );
        if ( is_array( $toggles ) && array_key_exists( 'toggle-llms', $toggles ) ) {
            return ! empty( $toggles['toggle-llms'] );
        }

        // Key absent: SEOPress treats the toggle as enabled by default.
        return true;
    }
}
