<?php
/**
 * Admin class
 *
 * Admin menu/pages, settings registration, form + core AJAX handlers
 * (generate now / save settings) and admin notices. The image/alt-text
 * AJAX backend, onboarding REST endpoints and React-shell
 * enqueue/payload logic were extracted to class-alt-text-manager.php,
 * class-onboarding.php and class-admin-assets.php (improvement plan
 * P2-1); hook names, AJAX actions and REST routes are unchanged.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Require WooCommerce class for is_active() check
require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-woocommerce.php';
require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-admin-wp-helper.php';
require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-settings-sanitizer.php';

/**
 * Admin class for settings page and admin functionality
 */
class Admin {
    /**
     * Generator instance
     *
     * @var Generator
     */
    private $generator;

    /**
     * Constructor
     *
     * @param Generator $generator Generator instance
     */
    public function __construct(Generator $generator) {
        $this->generator = $generator;

        // Ensure WordPress user functions are available
        if (!function_exists('wp_get_current_user') || !function_exists('current_user_can')) {
            require_once(ABSPATH . 'wp-includes/pluggable.php');
        }

        $this->init();
    }

    /**
     * Initialize admin functionality
     *
     * @return void
     */
    public function init() {
        // Add settings page
        add_action('admin_menu', [$this, 'add_settings_page']);

        // Register settings
        add_action('admin_init', [$this, 'register_settings']);

        // Handle form submissions
        add_action('admin_init', [$this, 'handle_form_submissions']);

        // Add AJAX handler for manual generation
        add_action('wp_ajax_llmagnet_ai_seo_generate_now', [$this, 'ajax_generate_now']);

        // Add AJAX handler for saving settings
        add_action('wp_ajax_llmagnet_ai_seo_save_settings', [$this, 'ajax_save_settings']);

        // Add admin notices
        add_action('admin_notices', [$this, 'admin_notices']);
    }

    /**
     * Add main menu page
     *
     * @return void
     */
    public function add_settings_page() {
        Admin_WP_Helper::register_admin_menus(
            [ $this, 'render_admin_page' ],
            $this->get_menu_icon(),
            26
        );
    }

    /**
     * Dispatch a registry page to its render method.
     *
     * @param array<string, mixed> $page Page definition from Admin_WP_Helper.
     * @return void
     */
    public function render_admin_page( array $page ) {
        $slug = isset( $page['slug'] ) ? (string) $page['slug'] : '';

        switch ( $slug ) {
            case 'llmagnet-ai-seo-pages':
                $this->render_pages_page();
                return;
            case 'llmagnet-ai-seo-bot-analytics':
                $this->render_bot_analytics_page();
                return;
            case 'llmagnet-ai-seo-connections':
                $this->render_connections_page();
                return;
            case 'llmagnet-ai-seo-reports':
                $this->render_reports_page();
                return;
            case 'llmagnet-ai-seo-content-settings':
                $this->render_content_settings_page();
                return;
            case 'llmagnet-ai-seo-agent-ready':
                $this->render_agent_ready_page();
                return;
            case 'llmagnet-ai-seo-mcp':
                $this->render_mcp_page();
                return;
            case 'llmagnet-ai-seo-system-information':
                $this->render_system_information_page();
                return;
            default:
                $this->render_main_page();
        }
    }

    /**
     * Get menu icon SVG
     *
     * @return string
     */
    private function get_menu_icon() {
        // Read SVG from llmagnet-icon.svg file
        $icon_path = LLMAGNET_AISEO_PLUGIN_DIR . 'assets/llmagnet-icon.svg';
        
        if (file_exists($icon_path)) {
            $svg = file_get_contents($icon_path);
            // Replace fill="white" with fill="currentColor" for WordPress admin menu compatibility
            $svg = str_replace('fill="white"', 'fill="currentColor"', $svg);
            return 'data:image/svg+xml;base64,' . base64_encode($svg);
        }
        
        // Fallback to a simple icon if file doesn't exist
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                  <circle cx="10" cy="10" r="8" fill="currentColor" opacity="0.3"/>
                  <circle cx="10" cy="10" r="4" fill="currentColor"/>
                </svg>';
        
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * Handle form submissions
     *
     * @return void
     */
    public function handle_form_submissions() {
        // Handle generate now button from dashboard
        $posted_action = '';
        if ( isset( $_POST['action'] ) && is_scalar( $_POST['action'] ) ) {
            $posted_action = sanitize_key( wp_unslash( $_POST['action'] ) );
        }
        if ('generate_now' === $posted_action &&
            isset($_POST['llmagnet_nonce']) &&
            wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['llmagnet_nonce'])), 'llmagnet_generate_now')) {
            
            if (current_user_can('manage_options')) {
                $result = $this->generator->generate_all();
                
                if ($result) {
                    add_action('admin_notices', function() {
                        echo '<div class="notice notice-success is-dismissible"><p>';
                        echo esc_html__('LLMS.txt generated successfully!', 'llmagnet-llm-txt-generator');
                        echo '</p></div>';
                    });
                } else {
                    add_action('admin_notices', function() {
                        echo '<div class="notice notice-error is-dismissible"><p>';
                        echo esc_html__('Error generating LLMS.txt. Please try again.', 'llmagnet-llm-txt-generator');
                        echo '</p></div>';
                    });
                }
                
                // Redirect to prevent form resubmission
                wp_redirect(admin_url('admin.php?page=llmagnet-ai-seo-optimizer'));
                exit;
            }
        }
    }

    /**
     * Register settings
     *
     * @return void
     */
    public function register_settings() {
        register_setting(
            'llmagnet_ai_seo_settings',
            Generator::OPTION_NAME,
            [$this, 'sanitize_settings']
        );
    }

    /**
     * Sanitize settings (Settings API callback)
     *
     * Delegates to the canonical Settings_Sanitizer so every write path of
     * the main settings option shares one implementation (P2-1.5).
     *
     * @param array $input Settings input
     * @return array
     */
    public function sanitize_settings($input) {
        return Settings_Sanitizer::sanitize($input);
    }

    /**
     * Render main dashboard page
     *
     * @return void
     */
    public function render_main_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Add CSS to hide WordPress admin notices within our app
        ?>
        <style type="text/css">
            /* Hide WordPress admin notices within our dashboard */
            .llmagnet-dashboard-container .notice,
            .llmagnet-dashboard-container .updated,
            .llmagnet-dashboard-container .update-nag,
            .llmagnet-dashboard-container .error,
            .llmagnet-dashboard-container .is-dismissible {
                display: none !important;
            }
            
            /* Hide all admin notices that might appear above our container */
            .wrap > .notice,
            .wrap > .updated,
            .wrap > .update-nag,
            .wrap > .error,
            .wrap > .is-dismissible {
                display: none !important;
            }
        </style>
        
        <div class="llmagnet-dashboard-container">
            <?php $this->render_react_app_mount_placeholder('llms-admin-shell-root'); ?>
        </div>
        
        <!-- Dashboard data is now loaded via wp_localize_script in enqueue_assets() -->
        <?php
    }

    /**
     * Render overview page (for development/testing)
     *
     * @return void
     */
    public function render_overview_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Add CSS to hide WordPress admin notices within our app
        ?>
        <style type="text/css">
            /* Hide WordPress admin notices within our overview */
            .llmagnet-overview-container .notice,
            .llmagnet-overview-container .updated,
            .llmagnet-overview-container .update-nag,
            .llmagnet-overview-container .error,
            .llmagnet-overview-container .is-dismissible {
                display: none !important;
            }
            
            /* Hide all admin notices that might appear above our container */
            .wrap > .notice,
            .wrap > .updated,
            .wrap > .update-nag,
            .wrap > .error,
            .wrap > .is-dismissible {
                display: none !important;
            }
        </style>
        
        <div class="wrap llmagnet-overview-container">
            <?php $this->render_react_app_mount_placeholder('llms-admin-shell-root'); ?>
        </div>
        
        <!-- Overview data is now loaded via wp_localize_script in enqueue_assets() -->
        <?php
    }

    /**
     * HTML inside the React root before JS runs (replaced on mount). No per-page copy.
     *
     * @param string $container_id DOM id for React root.
     * @param string $variant      'default' | 'full' — full uses viewport height.
     * @return void
     */
    private function render_react_app_mount_placeholder($container_id, $variant = 'default') {
        $classes = 'llmagnet-react-shell';
        if ('full' === $variant) {
            $classes .= ' llmagnet-react-shell--full';
        }
        ?>
        <div id="<?php echo esc_attr($container_id); ?>" class="<?php echo esc_attr($classes); ?>">
            <div class="lrs-topbar" aria-hidden="true">
                <div class="lrs-sk lrs-sk-logo"></div>
                <div class="lrs-topbar-right">
                    <div class="lrs-sk lrs-sk-icon"></div>
                    <div class="lrs-sk lrs-sk-chip"></div>
                </div>
            </div>
            <div class="lrs-body" aria-hidden="true">
                <div class="lrs-row">
                    <div class="lrs-sk lrs-card"></div>
                    <div class="lrs-sk lrs-card"></div>
                    <div class="lrs-sk lrs-card"></div>
                    <div class="lrs-sk lrs-card"></div>
                </div>
                <div class="lrs-row lrs-row-charts">
                    <div class="lrs-sk lrs-chart-main"></div>
                    <div class="lrs-sk lrs-chart-side"></div>
                </div>
                <div class="lrs-row">
                    <div class="lrs-sk lrs-fullblock"></div>
                </div>
            </div>
            <span class="screen-reader-text"><?php esc_html_e('Loading…', 'llmagnet-llm-txt-generator'); ?></span>
        </div>
        <script>
        (function () {
            var rootId = <?php echo wp_json_encode( $container_id ); ?>;
            var deadline = Date.now() + 8000;
            function stillPlaceholder() {
                var root = document.getElementById(rootId);
                return !!(root && root.querySelector('.lrs-body'));
            }
            function showShellFailure(reason) {
                var root = document.getElementById(rootId);
                if (!root || !stillPlaceholder()) {
                    return;
                }
                console.error('[LLMagnet] Admin shell failed to mount:', reason);
                root.innerHTML =
                    '<div class="wrap" style="padding:24px;max-width:640px">' +
                    '<p style="margin:0 0 12px;color:#b91c1c;font-weight:600;">' +
                    <?php echo wp_json_encode( __( 'LLMagnet admin UI failed to load.', 'llmagnet-llm-txt-generator' ) ); ?> +
                    '</p>' +
                    '<p style="margin:0 0 16px;color:#374151;font-size:14px;">' +
                    reason +
                    '</p>' +
                    '<button type="button" onclick="location.reload()" style="cursor:pointer;padding:8px 14px;border-radius:6px;border:1px solid #d1d5db;background:#fff;">' +
                    <?php echo wp_json_encode( __( 'Reload page', 'llmagnet-llm-txt-generator' ) ); ?> +
                    '</button></div>';
            }
            window.addEventListener('llmagnet:admin-shell-mounted', function () {
                deadline = 0;
            });
            setTimeout(function () {
                if (deadline && stillPlaceholder()) {
                    showShellFailure(
                        <?php echo wp_json_encode( __( 'The React admin shell script did not start. Check the browser console and that plugin JS assets loaded.', 'llmagnet-llm-txt-generator' ) ); ?>
                    );
                }
            }, 8000);
        })();
        </script>
        <?php
    }

    /**
     * AJAX handler for manual generation
     *
     * @return void
     */
    public function ajax_generate_now() {
        // Check nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'llmagnet_ai_seo_nonce')) {
            wp_send_json_error(['message' => esc_html__('Security check failed.', 'llmagnet-llm-txt-generator')]);
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('You do not have permission to perform this action.', 'llmagnet-llm-txt-generator')]);
        }
        
        // Generate files
        $result = $this->generator->generate_all();
        
        if ($result) {
            wp_send_json_success([
                'message' => esc_html__('LLMS.txt generated successfully!', 'llmagnet-llm-txt-generator'),
                'timestamp' => date_i18n(get_option('date_format') . ' ' . get_option('time_format'), time()),
            ]);
        } else {
            wp_send_json_error([
                'message' => esc_html__('Error generating LLMS.txt. Please check server permissions.', 'llmagnet-llm-txt-generator'),
            ]);
        }
    }

    /**
     * AJAX handler for saving settings
     *
     * @return void
     */
    public function ajax_save_settings() {
        // Check nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'llmagnet_ai_seo_nonce')) {
            wp_send_json_error(['message' => esc_html__('Security check failed.', 'llmagnet-llm-txt-generator')]);
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('You do not have permission to perform this action.', 'llmagnet-llm-txt-generator')]);
        }
        
        // Get settings from POST data
        $settings = isset($_POST['settings']) ? json_decode(sanitize_textarea_field(wp_unslash($_POST['settings'])), true) : [];
        
        if (empty($settings) || !is_array($settings)) {
            wp_send_json_error(['message' => esc_html__('Invalid settings data.', 'llmagnet-llm-txt-generator')]);
        }
        
        // Handle robots_txt_inject as a separate option
        if ( isset( $settings['robots_txt_inject'] ) ) {
            update_option( 'llmagnet_robots_txt_inject', llmagnet_sanitize_bool( $settings['robots_txt_inject'] ) );
        }

        // Sanitize and save settings
        $sanitized_settings = $this->sanitize_settings($settings);
        $result = $this->generator->update_settings($sanitized_settings);
        
        if ($result) {
            wp_send_json_success([
                'message' => esc_html__('Settings saved successfully.', 'llmagnet-llm-txt-generator'),
            ]);
        } else {
            wp_send_json_error([
                'message' => esc_html__('Error saving settings.', 'llmagnet-llm-txt-generator'),
            ]);
        }
    }

    /**
     * Display admin notices
     *
     * @return void
     */
    public function admin_notices() {
        $current_screen = get_current_screen();
        $on_plugin_screen = $current_screen && ! empty( $current_screen->id )
            && false !== strpos( (string) $current_screen->id, 'llmagnet-ai-seo' );

        // Show llms-full.txt file size warning only on LLMagnet screens (guideline 11).
        $llms_full_size_warning = get_option('llmagnet_llms_full_size_warning', null);
        if ($llms_full_size_warning && $on_plugin_screen) {
            ?>
            <div class="notice notice-warning is-dismissible">
                <p>
                    <?php
                    printf(
                        /* translators: %s: file size in MB */
                        esc_html__('llms-full.txt is %sMB. Consider reducing max posts to decrease file size.', 'llmagnet-llm-txt-generator'),
                        esc_html($llms_full_size_warning)
                    );
                    ?>
                </p>
            </div>
            <?php
        }

        // llms.txt coexistence (SEOPress PRO / Yoast / Rank Math / AIOSEO):
        // when another SEO plugin's llms.txt feature is enabled, LLMagnet
        // stands down (no physical file writes, no virtual endpoint) so the
        // two plugins never fight over /llms.txt. Tell the admin who owns it,
        // on our own screens only.
        if ($current_screen && false !== strpos((string) $current_screen->id, 'llmagnet')
            && class_exists(__NAMESPACE__ . '\\Seo_Plugin_Detector')
            && Seo_Plugin_Detector::owns_llms_txt()) {
            $owner = Seo_Plugin_Detector::get_llms_txt_owner_label();
            ?>
            <div class="notice notice-info">
                <p>
                    <?php
                    printf(
                        /* translators: 1: name of the SEO plugin that owns llms.txt (e.g. SEOPress), 2: same plugin name */
                        esc_html__('%1$s is managing your llms.txt file, so LLMagnet is not generating llms.txt or llms-full.txt to avoid serving conflicting content at the same URL. To let LLMagnet manage llms.txt instead, disable the llms.txt feature in %2$s.', 'llmagnet-llm-txt-generator'),
                        esc_html($owner ?? __('Another SEO plugin', 'llmagnet-llm-txt-generator')),
                        esc_html($owner ?? __('that plugin', 'llmagnet-llm-txt-generator'))
                    );
                    ?>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Render analytics page - now redirects to main dashboard
     *
     * @return void
     */
    public function render_analytics_page() {
        // Redirect to the main dashboard
        wp_safe_redirect(admin_url('admin.php?page=llmagnet-ai-seo-optimizer'));
        exit;
    }
    
    /**
     * Render pages analytics page
     *
     * @return void
     */
    public function render_pages_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        ?>
        <div class="llmagnet-pages-container">
            <?php $this->render_react_app_mount_placeholder('llms-admin-shell-root', 'full'); ?>
        </div>
        <?php
    }
    
    /**
     * Render bot analytics page
     *
     * @return void
     */
    public function render_bot_analytics_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        ?>
        <div class="llmagnet-bot-analytics-container">
            <?php $this->render_react_app_mount_placeholder('llms-admin-shell-root'); ?>
        </div>
        <?php
    }

    /**
     * Render products analytics page (WooCommerce only)
     *
     * @return void
     */
    public function render_products_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Double-check WooCommerce is active
        if (!WooCommerce::is_active()) {
            ?>
            <div class="wrap">
                <h1><?php echo esc_html__('Products Analytics', 'llmagnet-llm-txt-generator'); ?></h1>
                <div class="notice notice-warning">
                    <p><?php echo esc_html__('WooCommerce is required for Products Analytics. Please install and activate WooCommerce.', 'llmagnet-llm-txt-generator'); ?></p>
                </div>
            </div>
            <?php
            return;
        }
        
        ?>
        <div class="llmagnet-products-container">
            <?php $this->render_react_app_mount_placeholder('llms-admin-shell-root'); ?>
        </div>
        <?php
    }
    
    /**
     * Render reports page
     *
     * @return void
     */
    public function render_reports_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        ?>
        <div class="llmagnet-reports-container">
            <?php $this->render_react_app_mount_placeholder('llms-admin-shell-root'); ?>
        </div>
        <?php
    }
    
    /**
     * Render content settings page
     *
     * @return void
     */
    public function render_content_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        ?>
        <div class="llmagnet-content-settings-container">
            <?php $this->render_react_app_mount_placeholder('llms-admin-shell-root'); ?>
        </div>
        <?php
    }

    /**
     * Render Schema JSON-LD page
     *
     * @return void
     */
    public function render_schema_jsonld_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="llmagnet-schema-jsonld-container">
            <?php $this->render_react_app_mount_placeholder( 'llms-admin-shell-root' ); ?>
        </div>
        <?php
    }

    /**
     * Render Agent Ready page
     *
     * @return void
     */
    public function render_agent_ready_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="llmagnet-agent-ready-container">
            <?php $this->render_react_app_mount_placeholder( 'llms-admin-shell-root' ); ?>
        </div>
        <?php
    }

    /**
     * Render UCP / Agent commerce page
     *
     * @return void
     */
    public function render_ucp_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="llmagnet-ucp-container">
            <?php $this->render_react_app_mount_placeholder( 'llms-admin-shell-root' ); ?>
        </div>
        <?php
    }

    /**
     * Render MCP & AI page
     *
     * @return void
     */
    public function render_mcp_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="llmagnet-mcp-container">
            <?php $this->render_react_app_mount_placeholder( 'llms-admin-shell-root' ); ?>
        </div>
        <?php
    }

    /**
     * Render Connections page (GA4 + Search Console).
     *
     * @return void
     */
    public function render_connections_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="llmagnet-connections-container">
            <?php $this->render_react_app_mount_placeholder( 'llms-admin-shell-root' ); ?>
        </div>
        <?php
    }

    /**
     * Render system information page
     *
     * @return void
     */
    public function render_system_information_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        ?>
        <div class="llmagnet-system-information-container">
            <?php $this->render_react_app_mount_placeholder('llms-admin-shell-root'); ?>
        </div>
        <?php
    }
}
