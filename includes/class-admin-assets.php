<?php
/**
 * Admin Assets class
 *
 * Admin React shell enqueueing + localize-payload building, extracted
 * verbatim from class-admin.php (improvement plan P2-1.3). Hook names,
 * script handles, payload globals and the
 * llm-analytics/v1/admin-shell/bootstrap REST route are unchanged.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Enqueue logic + window-global payload builders for the React admin shell
 */
class Admin_Assets {
    /**
     * User meta: saved overview star rating (1–5) for the current admin user.
     */
    const OVERVIEW_STAR_RATING_USER_META = 'llmagnet_overview_star_rating';

    /**
     * Generator instance
     *
     * @var Generator
     */
    private $generator;

    /**
     * Analytics instance
     *
     * @var Analytics
     */
    private $analytics;

    /**
     * Alt text manager instance (imageData payload source)
     *
     * @var Alt_Text_Manager
     */
    private $alt_text_manager;

    /**
     * Onboarding instance (onboarding payload source)
     *
     * @var Onboarding
     */
    private $onboarding;

    /**
     * Constructor
     *
     * @param Generator        $generator        Generator instance
     * @param Analytics        $analytics        Analytics instance (optional)
     * @param Alt_Text_Manager $alt_text_manager Alt text manager instance
     * @param Onboarding       $onboarding       Onboarding instance
     */
    public function __construct(Generator $generator, Analytics $analytics = null, Alt_Text_Manager $alt_text_manager = null, Onboarding $onboarding = null) {
        $this->generator        = $generator;
        $this->analytics        = $analytics;
        $this->alt_text_manager = $alt_text_manager ?: new Alt_Text_Manager($generator);
        $this->onboarding       = $onboarding ?: new Onboarding();
    }

    /**
     * Register hooks (same hook names/priorities as the pre-split Admin)
     *
     * @return void
     */
    public function init() {
        // Add admin scripts and styles
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);

        // Register the admin-shell bootstrap REST endpoint
        add_action('rest_api_init', [$this, 'register_rest_routes']);
    }

    /**
     * Register the admin-shell bootstrap REST route.
     *
     * @return void
     */
    public function register_rest_routes(): void {
        register_rest_route( 'llm-analytics/v1', '/admin-shell/bootstrap', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'rest_admin_shell_bootstrap' ],
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
            'args'                => [
                'wp_page' => [
                    'required'          => true,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ] );

        register_rest_route( 'llm-analytics/v1', '/overview/star-rating', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'rest_save_overview_star_rating' ],
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
            'args'                => [
                'rating' => [
                    'required'          => true,
                    'type'              => 'integer',
                    'minimum'           => 1,
                    'maximum'           => 5,
                    'sanitize_callback' => 'absint',
                ],
            ],
        ] );
    }

    /**
     * Enqueue admin assets
     *
     * @param string $hook Current admin page
     * @return void
     */
    public function enqueue_assets($hook) {
        // Registered screens only. Pro may append Reports and other pages
        // through llmagnet_admin_pages before this runs.
        $wp_page = Admin_WP_Helper::wp_page_from_hook( (string) $hook );
        if ( ! $wp_page ) {
            return;
        }

        $this->enqueue_admin_react_shell_styles();
        $this->enqueue_llmagnet_unified_admin_shell( $hook, $wp_page );
    }

    /**
     * Get plugin settings
     *
     * @return array Settings array
     */
    private function get_settings() {
        return $this->generator->get_settings();
    }

    /**
     * Site / install context payload shared by every admin localize payload
     *
     * @return array
     */
    private function get_analytics_data() {
        return [
            'siteDomain'        => wp_parse_url( home_url(), PHP_URL_HOST ),
            'siteUrl'           => home_url(),
            'pluginVersion'     => LLMAGNET_AISEO_VERSION,
            'wordpressVersion'  => get_bloginfo( 'version' ),
            'woocommerceActive' => class_exists( 'WooCommerce' ),
            'siteLanguage'      => get_locale(),
            'installDate'       => get_option( 'llmagnet_install_timestamp', '' ),
            'telemetryOptIn'    => (bool) get_option( 'llmagnet_telemetry_consent', false ),
            'newsFeedConsent'   => (bool) get_option( 'llmagnet_news_feed_consent', false ),
        ];
    }

    /**
     * Enqueue CSS for React mount placeholders and ScreenLoader (skeleton + spinner).
     *
     * @return void
     */
    private function enqueue_admin_react_shell_styles() {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        wp_enqueue_style(
            'llmagnet-admin-react-shell',
            LLMAGNET_AISEO_PLUGIN_URL . 'assets/css/admin-react-shell.css',
            [],
            LLMAGNET_AISEO_VERSION
        );
        wp_add_inline_style('llmagnet-admin-react-shell', '#wpfooter { display: none !important; }');

        // Inject a tiny script that fades out the WP content area before navigating
        // so plugin-page transitions feel smooth instead of abrupt.
        add_action('admin_footer', function () {
            echo '<script id="llmagnet-nav-transition">'
                . '(function(){'
                . 'var s=document.createElement("style");'
                . 's.textContent="#wpcontent,#wpbody-content{transition:opacity .18s ease;}"'
                . '+"html.llmagnet-nav #wpcontent,html.llmagnet-nav #wpbody-content{opacity:0;}";'
                . 'document.head.appendChild(s);'
                . 'document.addEventListener("click",function(e){'
                . 'var a=e.target.closest("a[href]");'
                . 'if(!a||a.hasAttribute("download"))return;'
                . 'var h=a.href||"";'
                . 'if(!h||h===location.href||h.startsWith("javascript:")||h.startsWith("blob:")||h.startsWith("data:")||a.target==="_blank")return;'
                . 'document.documentElement.classList.add("llmagnet-nav");'
                . '},true);'
                . '})();'
                . '</script>' . "\n";
        }, 99);
    }

    /**
     * Build llmagnetDashboardData (shared by enqueue and admin shell REST).
     *
     * @return array
     */
    private function build_llmagnet_dashboard_localize_data(): array {
        // Public URL. The file is served by WordPress, not written under the web root.
        $llms_txt_url = home_url( '/llms.txt' );
        $llms_txt_exists = Llms_Txt_Endpoints::llms_txt_available();

        // Get last generated timestamp
        $last_generated = get_option('llmagnet_last_generated');
        $last_generated_formatted = $last_generated ? 
            date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $last_generated) : 
            null;

        // Get post counts
        $settings = $this->get_settings();
        $posts_count = $this->generator->count_posts_for_export($settings);

        // Included posts replace the old on-disk markdown file count.
        $markdown_count = $posts_count;

        // Get post types
        $public_post_types = get_post_types(['public' => true], 'objects');
        unset($public_post_types['attachment']);

        $post_types_for_js = [];
        foreach ($public_post_types as $post_type) {
            $post_types_for_js[] = [
                'name' => $post_type->name,
                'label' => $post_type->label
            ];
        }

        // Calculate total count of ALL public post types (for AI availability score)
        $post_types_names = array_keys($public_post_types);
        $total_all_post_types = 0;
        if (!empty($post_types_names)) {
            $args = [
                'post_type' => $post_types_names,
                'post_status' => 'publish',
                'posts_per_page' => 1,
                'fields' => 'ids',
            ];
            $query = new \WP_Query($args);
            $total_all_post_types = $query->found_posts;
        }

        // Included posts come from the export query, not from reading llms.txt on disk.
        $items_in_llms = $posts_count;

        // Get image data
        $image_data = null;
        if (!empty($settings['llm_response_image_id'])) {
            $image_data = $this->alt_text_manager->get_image_data($settings['llm_response_image_id']);
        }

        // Get bot visits for the last 30 days
        $bot_visits_30_days = 0;
        if ($this->analytics) {
            $bot_visits_30_days = $this->analytics->get_total_bot_visits_last_days(30);
        }

        // Get bot clicks for the last 30 days
        $bot_clicks_30_days = 0;
        if ($this->analytics) {
            $bot_clicks_30_days = $this->analytics->get_total_bot_clicks_last_days(30);
        }

        // Get visibility score data
        $visibility_score_data = null;
        global $llmagnet_visibility_score;
        if ($llmagnet_visibility_score) {
            $visibility_score_data = $llmagnet_visibility_score->get_score_breakdown(30);
        } else {
            // Create instance if not available globally
            $visibility_score = new Visibility_Score();
            $visibility_score_data = $visibility_score->get_score_breakdown(30);
        }

        $current_user = wp_get_current_user();
        $first_name   = trim( (string) get_user_meta( $current_user->ID, 'first_name', true ) );
        $last_name    = trim( (string) get_user_meta( $current_user->ID, 'last_name', true ) );
        if ( $first_name !== '' && $last_name !== '' ) {
            $onboarding_user_display_name = $first_name . ' ' . $last_name;
        } else {
            $onboarding_user_display_name = $current_user->user_login;
        }

        return [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('llmagnet_ai_seo_nonce'),
            'rootPath' => esc_url( $llms_txt_url ),
            'lastGenerated' => $last_generated_formatted,
            'llmsTxtExists' => $llms_txt_exists,
            'llmsTxtUrl' => $llms_txt_url,
            'postsCount' => $posts_count,
            'markdownCount' => $markdown_count,
            'itemsInLlms' => $items_in_llms,
            'totalAllPostTypes' => $total_all_post_types,
            'botVisits30Days' => $bot_visits_30_days,
            'botClicks30Days' => $bot_clicks_30_days,
            'visibilityScore' => $visibility_score_data,
            'imageCount' => get_option('llmagnet_ai_seo_optimizer_image_count', 0),
            'imagesWithoutAlt' => get_option('llmagnet_ai_seo_optimizer_images_without_alt', []),
            'settings' => $settings,
            'postTypes' => $post_types_for_js,
            'imageData' => $image_data,
            'pluginVersion' => LLMAGNET_AISEO_VERSION,
            'wordpressVersion' => get_bloginfo('version'),
            'pluginUrl' => LLMAGNET_AISEO_PLUGIN_URL,
            'siteName' => get_bloginfo('name'),
            'woocommerce' => WooCommerce::get_localized_data(),
            'llmsFullInfo' => $this->generator->get_llms_full_info(),
            'robotsTxtStatus' => ( new Robots_Txt() )->get_status(),
            'onboarding' => $this->onboarding->build_onboarding_payload(),
            'onboardingUserDisplayName' => $onboarding_user_display_name,
            'analyticsData' => $this->get_analytics_data(),
            'overviewStarRating' => $this->get_overview_star_rating_for_current_user(),
        ];

    }

    /**
     * Saved overview star rating for the current admin user (0 = none).
     *
     * @return int
     */
    private function get_overview_star_rating_for_current_user(): int {
        $user_id = get_current_user_id();
        if ( ! $user_id ) {
            return 0;
        }

        $rating = (int) get_user_meta( $user_id, self::OVERVIEW_STAR_RATING_USER_META, true );
        if ( $rating < 1 || $rating > 5 ) {
            return 0;
        }

        return $rating;
    }

    /**
     * POST /overview/star-rating — persist the admin user's overview star rating.
     *
     * @param \WP_REST_Request $request REST request.
     * @return \WP_REST_Response|\WP_Error
     */
    public function rest_save_overview_star_rating( \WP_REST_Request $request ) {
        $user_id = get_current_user_id();
        if ( ! $user_id ) {
            return new \WP_Error(
                'not_logged_in',
                __( 'You must be logged in to save a rating.', 'llmagnet-llm-txt-generator' ),
                [ 'status' => 401 ]
            );
        }

        $rating = (int) $request->get_param( 'rating' );
        if ( $rating < 1 || $rating > 5 ) {
            return new \WP_Error(
                'invalid_rating',
                __( 'Rating must be between 1 and 5.', 'llmagnet-llm-txt-generator' ),
                [ 'status' => 400 ]
            );
        }

        update_user_meta( $user_id, self::OVERVIEW_STAR_RATING_USER_META, $rating );

        return rest_ensure_response(
            [
                'success' => true,
                'rating'  => $rating,
            ]
        );
    }

    /**
     * Localized globals for a given plugin admin page (merged into window by admin-shell.js).
     *
     * @param string $wp_page Page slug (?page= value).
     * @return array<string, mixed>
     */
    private function get_admin_shell_globals_for_wp_page( string $wp_page ): array {
        $globals = $this->get_page_specific_globals( $wp_page );

        $globals['llmagnetPluginUrl'] = LLMAGNET_AISEO_PLUGIN_URL;
        $globals['llmagnetAdminNav']  = $this->get_shell_nav_items();

        /**
         * Filter shell window globals before they are localized.
         * Extensions may add keys.
         *
         * @param array<string, mixed> $globals Window globals.
         */
        $globals = apply_filters( 'llmagnet_admin_shell_globals', $globals );

        return is_array( $globals ) ? $globals : [];
    }

    /**
     * Admin nav for the shell: array of {id, label, slug}.
     *
     * @return array<int, array<string, mixed>>
     */
    private function get_shell_nav_items(): array {
        if ( method_exists( Admin_WP_Helper::class, 'get_admin_nav_items' ) ) {
            $items = Admin_WP_Helper::get_admin_nav_items();
            return is_array( $items ) ? $items : [];
        }

        $items = apply_filters( 'llmagnet_admin_nav_items', [] );
        return is_array( $items ) ? $items : [];
    }

    /**
     * Page-specific localized payloads (window key => payload).
     *
     * @param string $wp_page Page slug (?page= value).
     * @return array<string, mixed>
     */
    private function get_page_specific_globals( string $wp_page ): array {
        switch ( $wp_page ) {
            case 'llmagnet-ai-seo-optimizer':
            case 'llmagnet-ai-seo-overview':
                return [
                    'llmagnetDashboardData' => $this->build_llmagnet_dashboard_localize_data(),
                ];
            case 'llmagnet-ai-seo-pages':
                return [
                    'llmagnetPagesData' => $this->build_pages_localize_data(),
                ];
            case 'llmagnet-ai-seo-bot-analytics':
                return [
                    'llmagnetBotAnalyticsData' => $this->build_bot_analytics_localize_data(),
                ];
            case 'llmagnet-ai-seo-reports':
                return [
                    'llmagnetReportsData' => $this->build_reports_localize_data(),
                ];
            case 'llmagnet-ai-seo-content-settings':
                return [
                    'llmagnetContentSettingsData' => $this->build_content_settings_localize_data(),
                ];
            case 'llmagnet-ai-seo-system-information':
                return [
                    'llmagnetSystemInfoData' => $this->build_system_information_localize_data(),
                ];
            case 'llmagnet-ai-seo-agent-ready':
                return [
                    'llmagnetAgentReadyData' => $this->build_agent_ready_localize_data(),
                ];
            case 'llmagnet-ai-seo-mcp':
                return [
                    'llmagnetMcpData' => $this->build_mcp_localize_data(),
                ];
            case 'llmagnet-ai-seo-connections':
                return [
                    'llmagnetConnectionsData' => $this->build_connections_localize_data(),
                ];
            default:
                return [];
        }
    }

    /**
     * Pages analytics window payload.
     *
     * @return array
     */
    private function build_pages_localize_data(): array {
        return [
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'nonce'         => wp_create_nonce( 'llmagnet_ai_seo_nonce' ),
            'pluginUrl'     => LLMAGNET_AISEO_PLUGIN_URL,
            'siteName'      => get_bloginfo( 'name' ),
            'analyticsData' => $this->get_analytics_data(),
        ];
    }

    /**
     * Bot analytics window payload.
     *
     * @return array
     */
    private function build_bot_analytics_localize_data(): array {
        return [
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'nonce'         => wp_create_nonce( 'llmagnet_ai_seo_nonce' ),
            'pluginUrl'     => LLMAGNET_AISEO_PLUGIN_URL,
            'siteName'      => get_bloginfo( 'name' ),
            'analyticsData' => $this->get_analytics_data(),
        ];
    }

    /**
     * Reports window payload.
     *
     * @return array
     */
    private function build_reports_localize_data(): array {
        return [
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'nonce'         => wp_create_nonce( 'llmagnet_ai_seo_nonce' ),
            'pluginUrl'     => LLMAGNET_AISEO_PLUGIN_URL,
            'analyticsData' => $this->get_analytics_data(),
        ];
    }

    /**
     * Agent Ready window payload.
     *
     * @return array<string, mixed>
     */
    private function build_agent_ready_localize_data(): array {
        return [
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'nonce'         => wp_create_nonce( 'llmagnet_ai_seo_nonce' ),
            'pluginUrl'     => LLMAGNET_AISEO_PLUGIN_URL,
            'siteName'      => get_bloginfo( 'name' ),
            'analyticsData' => $this->get_analytics_data(),
            'restNamespace' => 'llm-analytics/v1',
        ];
    }

    /**
     * MCP & AI window payload.
     *
     * The page fetches live status from GET /mcp/status on mount; this payload
     * carries the shell-standard keys (telemetry consent, REST namespace).
     *
     * @return array<string, mixed>
     */
    private function build_mcp_localize_data(): array {
        return [
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'nonce'         => wp_create_nonce( 'llmagnet_ai_seo_nonce' ),
            'pluginUrl'     => LLMAGNET_AISEO_PLUGIN_URL,
            'siteName'      => get_bloginfo( 'name' ),
            'analyticsData' => $this->get_analytics_data(),
            'restNamespace' => 'llm-analytics/v1',
        ];
    }

    /**
     * Connections (GA4 + GSC) window payload.
     *
     * @return array
     */
    private function build_connections_localize_data(): array {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $preview_raw = llmagnet_query_key( 'llmagnet_connections_preview' );
        $notice_type = llmagnet_query_key( 'llmagnet_conn_notice' );
        $notice_msg  = llmagnet_query_arg( 'llmagnet_conn_msg' );
        if ( '' !== $notice_msg ) {
            $notice_msg = sanitize_text_field( rawurldecode( $notice_msg ) );
        }
        $pick_source = llmagnet_query_key( 'pick' );

        return [
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'nonce'         => wp_create_nonce( 'llmagnet_ai_seo_nonce' ),
            'pluginUrl'     => LLMAGNET_AISEO_PLUGIN_URL,
            'siteName'      => get_bloginfo( 'name' ),
            'analyticsData' => $this->get_analytics_data(),
            'restNamespace' => 'llm-analytics/v1',
            'connections'   => [
                'oauthConfigured'        => Google_Connections::is_oauth_configured(),
                'oauthMode'              => Google_Connections::oauth_mode(),
                'mockDashboardEnabled'   => Google_Connections::mock_dashboard_enabled(),
                'oauthBlocker'           => Google_Connections::oauth_blocker_message(),
                'previewState'           => Google_Connections::sanitize_preview_state( $preview_raw ),
            ],
            'adminNotice'   => $notice_type && $notice_msg
                ? [ 'type' => $notice_type, 'message' => $notice_msg ]
                : null,
            'pickSource'    => in_array( $pick_source, [ 'ga4', 'gsc' ], true ) ? $pick_source : null,
        ];
    }
    /**
     * Content settings (LLMs.txt) window payload.
     *
     * @return array
     */
    private function build_content_settings_localize_data(): array {
        $settings  = get_option(
            'llmagnet_ai_seo_optimizer_settings',
            [
                'post_types'          => [ 'post', 'page' ],
                'full_content'        => false,
                'days_to_include'     => 0,
                'delete_on_uninstall' => false,
                'include_images'      => false,
            ]
        );

        $post_types_for_js = [];
        $post_types        = get_post_types( [ 'public' => true ], 'objects' );
        foreach ( $post_types as $post_type ) {
            if ( $post_type->name !== 'attachment' ) {
                $post_types_for_js[] = [
                    'name'  => $post_type->name,
                    'label' => $post_type->labels->name,
                ];
            }
        }

        $llms_txt_preview = '';

        $woo_active     = WooCommerce::is_active();
        $llms_full_info = $this->generator->get_llms_full_info();

        return [
            'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
            'nonce'             => wp_create_nonce( 'llmagnet_ai_seo_nonce' ),
            'pluginUrl'         => LLMAGNET_AISEO_PLUGIN_URL,
            'settings'          => $settings,
            'postTypes'         => $post_types_for_js,
            'llmsTxtPreview'    => $llms_txt_preview,
            'llmsTxtUrl'        => home_url( '/llms.txt' ),
            'wooCommerceActive' => $woo_active,
            'llmsFullInfo'      => $llms_full_info,
            'robotsTxtInject'   => (bool) get_option( 'llmagnet_robots_txt_inject', true ),
            'robotsTxtStatus'   => ( new Robots_Txt() )->get_status(),
            'analyticsData'     => $this->get_analytics_data(),
        ];
    }

    /**
     * System information window payload.
     *
     * @return array
     */
    private function build_system_information_localize_data(): array {
        $llms_txt_exists = Llms_Txt_Endpoints::llms_txt_available();
        $last_generated  = get_option( 'llmagnet_last_generated' );
        $last_generated_formatted = $last_generated
            ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last_generated )
            : null;

        $posts_count    = (int) wp_count_posts( 'post' )->publish;
        $pages_count    = (int) wp_count_posts( 'page' )->publish;
        $included_count = $posts_count + $pages_count;

        $image_count = get_option( 'llmagnet_ai_seo_optimizer_image_count', 0 );

        return [
            'wordpressVersion'   => get_bloginfo( 'version' ),
            'pluginVersion'      => LLMAGNET_AISEO_VERSION,
            'pluginUrl'          => LLMAGNET_AISEO_PLUGIN_URL,
            'rootPath'           => esc_url( home_url( '/llms.txt' ) ),
            'llmsTxtExists'      => $llms_txt_exists,
            'postsCount'         => $included_count,
            'markdownCount'      => $included_count,
            'imageCount'         => $image_count,
            'lastGenerated'      => $last_generated_formatted,
            'analyticsData'      => $this->get_analytics_data(),
        ];
    }

    /**
     * Enqueue a single React bundle for all plugin admin pages (persistent shell).
     *
     * @param string $hook    Admin hook.
     * @param string $wp_page Page slug (?page= value).
     * @return void
     */
    private function enqueue_llmagnet_unified_admin_shell( string $hook, string $wp_page ): void {
        $media_pages = [
            'llmagnet-ai-seo-optimizer',
            'llmagnet-ai-seo-overview',
            'llmagnet-ai-seo-reports',
        ];
        if ( in_array( $wp_page, $media_pages, true ) ) {
            wp_enqueue_media();
        }

        $dev_mode = defined( 'LLMAGNET_AISEO_DEV_MODE' ) && LLMAGNET_AISEO_DEV_MODE;

        if ( $dev_mode ) {
            wp_enqueue_script(
                'llmagnet-admin-shell',
                'http://localhost:5173/src/admin-shell-main.tsx',
                [ 'wp-i18n' ],
                LLMAGNET_AISEO_VERSION,
                true
            );
        } else {
            wp_enqueue_style(
                'llmagnet-admin-shell-css',
                LLMAGNET_AISEO_PLUGIN_URL . 'assets/react-build/css/index.css',
                [],
                LLMAGNET_AISEO_VERSION
            );
            wp_enqueue_script(
                'llmagnet-admin-shell',
                LLMAGNET_AISEO_PLUGIN_URL . 'assets/react-build/js/admin-shell.js',
                [ 'wp-i18n' ],
                LLMAGNET_AISEO_VERSION,
                true
            );
            add_filter(
                'script_loader_tag',
                function ( $tag, $handle, $src ) {
                    if ( 'llmagnet-admin-shell' === $handle ) {
                        return '<script type="module" src="' . esc_url( $src ) . '" id="' . esc_attr( $handle ) . '-js"></script>' . "\n";
                    }
                    return $tag;
                },
                10,
                3
            );
        }

        $globals = $this->get_admin_shell_globals_for_wp_page( $wp_page );
        wp_localize_script(
            'llmagnet-admin-shell',
            'llmagnetAdminShell',
            [
                'wpPage'        => $wp_page,
                'globals'       => $globals,
                // Direct plugin URLs for lazy-loaded page bundles. Hosts such as
                // Elementor Cloud serve enqueued scripts via index.php?dynamic_asset=…
                // which breaks relative dynamic import() resolution in ES modules.
                'assetsBaseUrl' => React_Build_Assets::js_base_url(),
                'pageScripts'   => React_Build_Assets::admin_page_scripts(),
                'sharedChunks'  => [
                    'bot-traffic-chart' => React_Build_Assets::js_file_url( 'bot-traffic-chart' ),
                ],
                'version'       => LLMAGNET_AISEO_VERSION,
            ]
        );
        wp_localize_script(
            'llmagnet-admin-shell',
            'wpApiSettings',
            [
                'root'  => esc_url_raw( rest_url() ),
                'nonce' => wp_create_nonce( 'wp_rest' ),
            ]
        );

        // JS translation files for wp.i18n (__()) strings in the bundle
        // (improvement plan P2-4.2; harmless until .json files ship).
        wp_set_script_translations( 'llmagnet-admin-shell', 'llmagnet-llm-txt-generator' );
        // ES modules drop core's inline setLocaleData — inject manually on wp-i18n.
        I18n_Script_Translations::inject_module_translations();
    }

    /**
     * REST: JSON payload for client-side navigation inside the admin shell.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response|\WP_Error
     */
    public function rest_admin_shell_bootstrap( \WP_REST_Request $request ) {
        $wp_page = sanitize_text_field( (string) $request->get_param( 'wp_page' ) );
        if ( ! Admin_WP_Helper::is_plugin_wp_page( $wp_page ) ) {
            return new \WP_Error( 'invalid_page', 'Invalid wp_page', [ 'status' => 400 ] );
        }
        return new \WP_REST_Response(
            [
                'wpPage'        => $wp_page,
                'globals'       => $this->get_admin_shell_globals_for_wp_page( $wp_page ),
                'wpApiSettings' => [
                    'root'  => esc_url_raw( rest_url() ),
                    'nonce' => wp_create_nonce( 'wp_rest' ),
                ],
                'assetsBaseUrl' => React_Build_Assets::js_base_url(),
                'pageScripts'   => React_Build_Assets::admin_page_scripts(),
                'sharedChunks'  => [
                    'bot-traffic-chart' => React_Build_Assets::js_file_url( 'bot-traffic-chart' ),
                ],
                'version'       => LLMAGNET_AISEO_VERSION,
            ],
            200
        );
    }
}
