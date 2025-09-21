<?php
/**
 * Admin class
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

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
     * Analytics instance
     *
     * @var Analytics
     */
    private $analytics;

    /**
     * Constructor
     *
     * @param Generator $generator Generator instance
     * @param Analytics $analytics Analytics instance (optional)
     */
    public function __construct(Generator $generator, Analytics $analytics = null) {
        $this->generator = $generator;
        $this->analytics = $analytics;
        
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
        
        // Add admin scripts and styles
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        
        // Add AJAX handler for manual generation
        add_action('wp_ajax_llmagnet_ai_seo_generate_now', [$this, 'ajax_generate_now']);
        
        // Add AJAX handler for saving settings
        add_action('wp_ajax_llmagnet_ai_seo_save_settings', [$this, 'ajax_save_settings']);
        
        // Add AJAX handler for media upload
        add_action('wp_ajax_llmagnet_ai_seo_upload_image', [$this, 'ajax_upload_image']);
        
        // Add admin notices
        add_action('admin_notices', [$this, 'admin_notices']);
    }

    /**
     * Add main menu page
     *
     * @return void
     */
    public function add_settings_page() {
        // Get SVG icon
        $icon_svg = $this->get_menu_icon();
        
        // Add main menu page
        add_menu_page(
            esc_html__('LLMagnet AI SEO', 'llmagnet-llm-txt-generator'), // Page title
            esc_html__('LLMagnet', 'llmagnet-llm-txt-generator'),        // Menu title
            'manage_options',                                             // Capability
            'llmagnet-ai-seo-optimizer',                                 // Menu slug
            [$this, 'render_main_page'],                                // Callback
            $icon_svg,                                                   // Icon
            100                                                          // Position (higher number = lower in menu, after Settings=80)
        );
        
        // Add submenu pages
        add_submenu_page(
            'llmagnet-ai-seo-optimizer',                                // Parent slug
            esc_html__('Dashboard', 'llmagnet-llm-txt-generator'),      // Page title
            esc_html__('Dashboard', 'llmagnet-llm-txt-generator'),      // Menu title
            'manage_options',                                            // Capability
            'llmagnet-ai-seo-optimizer',                                // Menu slug (same as parent for main page)
            [$this, 'render_main_page']                                 // Callback
        );
        
        // Analytics page removed - functionality integrated into main dashboard
        
        // Settings page removed - all functionality moved to main dashboard
        // add_submenu_page(
        //     'llmagnet-ai-seo-optimizer',                                // Parent slug
        //     esc_html__('Settings', 'llmagnet-llm-txt-generator'),       // Page title
        //     esc_html__('Settings', 'llmagnet-llm-txt-generator'),       // Menu title
        //     'manage_options',                                            // Capability
        //     'llmagnet-ai-seo-settings',                                 // Menu slug
        //     [$this, 'render_settings_page']                             // Callback
        // );
    }

    /**
     * Get menu icon SVG
     *
     * @return string
     */
    private function get_menu_icon() {
        // Simple, clean target/bullseye icon
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                  <!-- Outer ring (filled with low opacity) -->
                  <circle cx="10" cy="10" r="9" fill="currentColor" opacity="0.15"/>
                  
                  <!-- Middle ring (filled with medium opacity) -->
                  <circle cx="10" cy="10" r="6" fill="currentColor" opacity="0.3"/>
                  
                  <!-- Inner ring (filled with high opacity) -->
                  <circle cx="10" cy="10" r="3" fill="currentColor" opacity="0.6"/>
                  
                  <!-- Bullseye center (solid fill) -->
                  <circle cx="10" cy="10" r="1.5" fill="currentColor"/>
                  
                  <!-- Simple crosshair -->
                  <line x1="10" y1="0" x2="10" y2="20" stroke="currentColor" stroke-width="1"/>
                  <line x1="0" y1="10" x2="20" y2="10" stroke="currentColor" stroke-width="1"/>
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
        if (isset($_POST['action']) && $_POST['action'] === 'generate_now' && 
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
                        echo esc_html__('Error generating LLMS.txt. Please check server permissions.', 'llmagnet-llm-txt-generator');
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
     * Sanitize settings
     *
     * @param array $input Settings input
     * @return array
     */
    public function sanitize_settings($input) {
        $sanitized = [];
        
        // Sanitize post types
        $sanitized['post_types'] = isset($input['post_types']) && is_array($input['post_types']) 
            ? array_map('sanitize_text_field', $input['post_types']) 
            : ['post', 'page'];
        
        // Sanitize full content checkbox
        $sanitized['full_content'] = isset($input['full_content']) ? (bool) $input['full_content'] : true;
        
        // Sanitize days to include
        $sanitized['days_to_include'] = isset($input['days_to_include']) 
            ? absint($input['days_to_include']) 
            : 365;
        
        // Sanitize delete on uninstall
        $sanitized['delete_on_uninstall'] = isset($input['delete_on_uninstall']) 
            ? (bool) $input['delete_on_uninstall'] 
            : false;
            
        // Sanitize report email
        if (isset($input['report_email'])) {
            $email = sanitize_email($input['report_email']);
            if (!empty($email)) {
                $sanitized['report_email'] = $email;
            }
        }
        
        // Sanitize image settings (premium feature)
        if ($this->is_premium_user()) {
            // Handle new multiple images format
            if (isset($input['llm_response_images']) && is_array($input['llm_response_images'])) {
                $sanitized_images = [];
                foreach ($input['llm_response_images'] as $image) {
                    if (is_array($image) && isset($image['id']) && isset($image['position'])) {
                        $sanitized_images[] = [
                            'id' => absint($image['id']),
                            'position' => in_array($image['position'], ['before', 'after']) ? $image['position'] : 'after'
                        ];
                    }
                }
                $sanitized['llm_response_images'] = $sanitized_images;
            }
            
            // Keep backward compatibility with single image format
            $sanitized['llm_response_image_id'] = isset($input['llm_response_image_id']) 
                ? absint($input['llm_response_image_id']) 
                : 0;
            $sanitized['llm_response_image_position'] = isset($input['llm_response_image_position']) 
                ? sanitize_text_field($input['llm_response_image_position']) 
                : 'after';
        }
        
        return $sanitized;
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
        
        // Get current status
        $is_writable = $this->generator->is_root_writable();
        $last_generated = $this->generator->get_last_generated_time();
        $settings = $this->generator->get_settings();
        $llms_txt_path = $this->generator->get_root_path() . 'llms.txt';
        $llms_txt_exists = file_exists($llms_txt_path);
        $llms_txt_url = home_url('/llms.txt');
        $llms_txt_size = $llms_txt_exists ? size_format(filesize($llms_txt_path)) : null;
        
        // Count exported files
        $posts_count = count($this->generator->get_posts_to_export());
        $docs_dir = $this->generator->get_root_path() . 'llms-docs';
        $markdown_files = $llms_txt_exists && is_dir($docs_dir) ? glob($docs_dir . '/*.md') : [];
        $markdown_count = count($markdown_files);
        
        // Get all public post types except attachments
        $public_post_types = get_post_types(['public' => true], 'objects');
        unset($public_post_types['attachment']);
        
        $post_types_for_js = [];
        foreach ($public_post_types as $post_type) {
            $post_types_for_js[] = [
                'name' => $post_type->name,
                'label' => $post_type->labels->name,
            ];
        }
        
        // Get image data if available (legacy single image support)
        $image_data = null;
        if (!empty($settings['llm_response_image_id'])) {
            $image_url = $this->get_absolute_image_url($settings['llm_response_image_id']);
            $image_src = wp_get_attachment_image_src($settings['llm_response_image_id'], 'medium');
            if ($image_url) {
                $image_data = [
                    'id' => $settings['llm_response_image_id'],
                    'url' => $image_url,
                    'preview_url' => $image_src ? $this->fix_image_url($image_src[0]) : $image_url,
                    'width' => $image_src ? $image_src[1] : null,
                    'height' => $image_src ? $image_src[2] : null,
                ];
            }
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
        
        <div class="wrap llmagnet-dashboard-container">
            <div id="llms-txt-dashboard-app" style="min-height: 500px;">
                <h1><?php echo esc_html__('LLMagnet Dashboard', 'llmagnet-llm-txt-generator'); ?></h1>
                <p><?php echo esc_html__('Loading dashboard...', 'llmagnet-llm-txt-generator'); ?></p>
                <p><?php echo esc_html__('If this message persists, there may be an issue with the JavaScript application.', 'llmagnet-llm-txt-generator'); ?></p>
            </div>
        </div>
        
        <!-- Dashboard data is now loaded via wp_localize_script in enqueue_assets() -->
        <?php
    }

    /**
     * Render settings page - REMOVED (all functionality moved to main dashboard)
     *
     * @return void
     */
    /*
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Add a more specific container with a wrapper and fallback content
        echo '<div class="wrap">';
        echo '<div id="llms-txt-app" style="min-height: 500px;">';
        
        // Fallback content that will be replaced by React if it loads successfully
        echo '<h1>' . esc_html__('LLMS.txt Settings', 'llmagnet-llm-txt-generator') . '</h1>';
        echo '<p>' . esc_html__('Loading application...', 'llmagnet-llm-txt-generator') . '</p>';
        echo '<p>' . esc_html__('If this message persists, there may be an issue with the JavaScript application. Please check your browser console for errors.', 'llmagnet-llm-txt-generator') . '</p>';
        
        // Add a simple status box as fallback
        $is_writable = $this->generator->is_root_writable();
    */
    /*    
        $last_generated = $this->generator->get_last_generated_time();
        
        echo '<div style="background: white; border: 1px solid #ccd0d4; padding: 15px; margin: 20px 0;">';
        echo '<h2>' . esc_html__('LLMS.txt Status', 'llmagnet-llm-txt-generator') . '</h2>';
        echo '<p><strong>' . esc_html__('Root Directory:', 'llmagnet-llm-txt-generator') . '</strong> ' . esc_html($this->generator->get_root_path());
    */
    /*
        if ($is_writable) {
            echo ' <span style=\"color: green; font-weight: bold;\">' . esc_html__('(Writable)', 'llmagnet-llm-txt-generator') . '</span>';
        } else {
            echo ' <span style=\"color: red; font-weight: bold;\">' . esc_html__('(Not Writable)', 'llmagnet-llm-txt-generator') . '</span>';
        }
        echo '</p>';
        echo '<p><strong>' . esc_html__('Last Generated:', 'llmagnet-llm-txt-generator') . '</strong> ';
        if ($last_generated) {
            echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $last_generated));
        } else {
            echo esc_html__('Never', 'llmagnet-llm-txt-generator');
        }
        echo '</p>';
        echo '</div>';
        
        echo '</div>'; // Close app container
        echo '</div>'; // Close wrap
    }
    */

    /**
     * Enqueue admin assets
     *
     * @param string $hook Current admin page
     * @return void
     */
    public function enqueue_assets($hook) {
        // Only load on our plugin pages
        if (!in_array($hook, [
            'toplevel_page_llmagnet-ai-seo-optimizer'  // Main dashboard page
            // 'llmagnet_page_llmagnet-ai-seo-settings'    // Settings page removed
        ])) {
            return;
        }
        
        // Load dashboard React app on main page
        if ($hook === 'toplevel_page_llmagnet-ai-seo-optimizer') {
            // Enqueue WordPress media library
            wp_enqueue_media();
            
            $dev_mode = defined('LLMAGNET_AISEO_DEV_MODE') && LLMAGNET_AISEO_DEV_MODE;
            
            if ($dev_mode) {
                // Development mode - load from Vite dev server
                wp_enqueue_script(
                    'llmagnet-dashboard',
                    'http://localhost:5173/src/dashboard-main.tsx',
                    [],
                    LLMAGNET_AISEO_VERSION,
                    true
                );
            } else {
                // Production mode - load built assets
                wp_enqueue_style(
                    'llmagnet-dashboard-css',
                    LLMAGNET_AISEO_PLUGIN_URL . 'assets/react-build/css/index.css',
                    [],
                    LLMAGNET_AISEO_VERSION
                );
                
                // Load the main React chunk first (contains React, ReactDOM, and shared components)
                wp_enqueue_script(
                    'llmagnet-dashboard-deps',
                    LLMAGNET_AISEO_PLUGIN_URL . 'assets/react-build/js/index-fcf113da.js',
                    [],
                    LLMAGNET_AISEO_VERSION,
                    true
                );
                
                // Then load the dashboard app (depends on the main chunk)
                wp_enqueue_script(
                    'llmagnet-dashboard',
                    LLMAGNET_AISEO_PLUGIN_URL . 'assets/react-build/js/dashboard.js',
                    ['llmagnet-dashboard-deps'],
                    LLMAGNET_AISEO_VERSION,
                    true
                );
                
                // Add module type for ES6 imports
                add_filter('script_loader_tag', function($tag, $handle, $src) {
                    if ($handle === 'llmagnet-dashboard' || $handle === 'llmagnet-dashboard-deps') {
                        return '<script type="module" src="' . esc_url($src) . '" id="' . $handle . '-js"></script>' . "\n";
                    }
                    return $tag;
                }, 10, 3);
                
                // Get dashboard data
                $plan_data = $this->get_plan_data();
                $root_path = $this->generator->get_root_path();
                $is_writable = wp_is_writable($root_path);
                
                // Log plan data for debugging
                error_log('LLMagnet Plan Data: ' . wp_json_encode($plan_data));
                
                // Get LLMS.txt status
                $llms_txt_path = trailingslashit($root_path) . 'llms.txt';
                $llms_txt_exists = file_exists($llms_txt_path);
                $llms_txt_url = home_url('/llms.txt');
                $llms_txt_size = $llms_txt_exists ? $this->format_bytes(filesize($llms_txt_path)) : null;
                
                // Get last generated timestamp
                $last_generated = get_option('llmagnet_last_generated');
                $last_generated_formatted = $last_generated ? 
                    date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $last_generated) : 
                    null;
                
                // Get post counts
                $settings = $this->get_settings();
                $posts_count = $this->generator->count_posts_for_export($settings);
                
                // Get markdown files count
                $markdown_dir = trailingslashit($root_path) . 'llms-docs';
                $markdown_count = 0;
                if (is_dir($markdown_dir)) {
                    $markdown_files = glob($markdown_dir . '/*.md');
                    $markdown_count = count($markdown_files);
                }
                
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
                
                // Get image data
                $image_data = null;
                if (!empty($settings['llm_response_image_id'])) {
                    $image_data = $this->get_image_data($settings['llm_response_image_id']);
                }
                
                // Debug: Output all dashboard data to PHP error log
                $dashboard_data = [
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('llmagnet_ai_seo_nonce'),
                    'rootPath' => esc_html($root_path),
                    'isWritable' => $is_writable,
                    'lastGenerated' => $last_generated_formatted,
                    'llmsTxtExists' => $llms_txt_exists,
                    'llmsTxtUrl' => $llms_txt_url,
                    'llmsTxtSize' => $llms_txt_size,
                    'postsCount' => $posts_count,
                    'markdownCount' => $markdown_count,
                    'settings' => $settings,
                    'postTypes' => $post_types_for_js,
                    'isPremium' => $plan_data['is_premium'],
                    'planData' => $plan_data,
                    'imageData' => $image_data,
                    'pluginVersion' => LLMAGNET_AISEO_VERSION,
                    'wordpressVersion' => get_bloginfo('version'),
                    'pluginUrl' => LLMAGNET_AISEO_PLUGIN_URL,
                ];
                error_log('LLMagnet Dashboard Data: ' . wp_json_encode($dashboard_data));
                
                // Localize the script with dashboard data
                wp_localize_script('llmagnet-dashboard', 'llmagnetDashboardData', [
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('llmagnet_ai_seo_nonce'),
                    'rootPath' => esc_html($root_path),
                    'isWritable' => $is_writable,
                    'lastGenerated' => $last_generated_formatted,
                    'llmsTxtExists' => $llms_txt_exists,
                    'llmsTxtUrl' => $llms_txt_url,
                    'llmsTxtSize' => $llms_txt_size,
                    'postsCount' => $posts_count,
                    'markdownCount' => $markdown_count,
                    'settings' => $settings,
                    'postTypes' => $post_types_for_js,
                    'isPremium' => $plan_data['is_premium'],
                    'planData' => $plan_data,
                    'imageData' => $image_data,
                    'pluginVersion' => LLMAGNET_AISEO_VERSION,
                    'wordpressVersion' => get_bloginfo('version'),
                    'pluginUrl' => LLMAGNET_AISEO_PLUGIN_URL,
                ]);
                
                // Add WordPress REST API settings with nonce for REST API calls
                wp_localize_script('llmagnet-dashboard', 'wpApiSettings', [
                    'root' => esc_url_raw(rest_url()),
                    'nonce' => wp_create_nonce('wp_rest')
                ]);
            }
        }
        
        // Settings page removed - React app no longer needed here
        if (false && $hook === 'llmagnet_page_llmagnet-ai-seo-settings') {
            // Enqueue WordPress media library for image selection
            wp_enqueue_media();
            
            // Check if we're in development mode (using Vite server)
            $dev_mode = defined('LLMAGNET_AISEO_DEV_MODE') && LLMAGNET_AISEO_DEV_MODE;
            
            if ($dev_mode) {
            // Development mode - load from Vite dev server
            wp_enqueue_script(
                'llmagnet-ai-seo-admin',
                'http://localhost:5173/src/main.tsx',
                [],
                LLMAGNET_AISEO_VERSION,
                true
            );
        } else {
            // Production mode - directly load built assets without relying on manifest.json
            
            // Enqueue CSS
            wp_enqueue_style(
                'llmagnet-ai-seo-admin',
                LLMAGNET_AISEO_PLUGIN_URL . 'assets/react-build/css/index.css',
                [],
                LLMAGNET_AISEO_VERSION
            );
            
            // Enqueue additional CSS for image selector
            wp_enqueue_style(
                'llmagnet-ai-seo-image-selector',
                LLMAGNET_AISEO_PLUGIN_URL . 'assets/image-selector.css',
                ['llmagnet-ai-seo-admin'],
                LLMAGNET_AISEO_VERSION
            );
            
            // Enqueue JS
            wp_enqueue_script(
                'llmagnet-ai-seo-admin',
                LLMAGNET_AISEO_PLUGIN_URL . 'assets/react-build/js/index.js',
                [],
                LLMAGNET_AISEO_VERSION,
                true
            );
        }
        
        // Get all public post types except attachments
        $public_post_types = get_post_types(['public' => true], 'objects');
        unset($public_post_types['attachment']);
        
        $post_types_for_js = [];
        foreach ($public_post_types as $post_type) {
            $post_types_for_js[] = [
                'name' => $post_type->name,
                'label' => $post_type->labels->name,
            ];
        }
        
        // Get current settings and add image data if available
        $settings = $this->generator->get_settings();
        $image_data = null;
        if (!empty($settings['llm_response_image_id'])) {
            $image_url = wp_get_attachment_url($settings['llm_response_image_id']);
            $image_src = wp_get_attachment_image_src($settings['llm_response_image_id'], 'medium');
            if ($image_url) {
                $image_data = [
                    'id' => $settings['llm_response_image_id'],
                    'url' => $image_url,
                    'preview_url' => $image_src ? $image_src[0] : $image_url,
                    'width' => $image_src ? $image_src[1] : null,
                    'height' => $image_src ? $image_src[2] : null,
                ];
            }
        }

        // Pass data to JavaScript
        wp_localize_script('llmagnet-ai-seo-admin', 'llmagnetLlmsTxtAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('llmagnet_ai_seo_nonce'),
            'rootPath' => esc_html($this->generator->get_root_path()),
            'isWritable' => $this->generator->is_root_writable(),
            'lastGenerated' => $this->generator->get_last_generated_time() ? 
                date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $this->generator->get_last_generated_time()) : 
                null,
            'settings' => $settings,
            'postTypes' => $post_types_for_js,
            'pluginUrl' => LLMAGNET_AISEO_PLUGIN_URL,
            'isPremium' => $this->is_premium_user(),
            'imageData' => $image_data,
        ]);
        }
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
        // Check if root directory is writable and we're on the settings page
        $current_screen = get_current_screen();
        if (!$this->generator->is_root_writable() && $current_screen && 'settings_page_llmagnet-ai-seo-optimizer' === $current_screen->id) {
            ?>
            <div class="notice notice-error">
                <p>
                    <?php 
                    echo wp_kses(
                        sprintf(
                            /* translators: %s: WordPress root directory path */
                            __('LLMS.txt Generator cannot write to your WordPress root directory (%s). Please check file permissions.', 'llmagnet-llm-txt-generator'),
                            '<code>' . esc_html($this->generator->get_root_path()) . '</code>'
                        ),
                        [
                            'code' => [],
                        ]
                    );
                    ?>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Check if user has premium access
     *
     * @return bool
     */
    private function is_premium_user() {
        // Check if Freemius is available and user has premium access
        if (function_exists('lltg_fs')) {
            $fs = lltg_fs();
            return $fs->can_use_premium_code();
        }
        
        // Fallback to admin check if Freemius is not available
        return current_user_can('manage_options');
    }
    
    /**
     * Get Freemius plan information
     * 
     * @return array Plan data including name, title, and status
     */
    private function get_plan_data() {
        $plan_data = [
            'is_premium' => false,
            'plan_name' => 'free',
            'plan_title' => 'Free Version',
            'is_paying' => false,
            'is_trial' => false
        ];
        
        if (function_exists('lltg_fs')) {
            $fs = lltg_fs();
            
            // Determine plan name and title
            if ($fs->is_plan('enterprise')) {
                $plan_name = 'enterprise';
                $plan_title = 'Enterprise Version';
            } elseif ($fs->is_plan('pro')) {
                $plan_name = 'pro';
                $plan_title = 'Pro Version';
            } else {
                $plan_name = 'free';
                $plan_title = 'Free Version';
            }
            
            $plan_data = [
                'is_premium' => $fs->is_premium(),
                'plan_name' => $plan_name,
                'plan_title' => $plan_title,
                'is_paying' => $fs->is_paying(),
                'is_trial' => $fs->is_trial()
            ];
            
            // Log detailed plan information for debugging
            error_log('Freemius Plan Debug: ' . 
                ' is_free_plan: ' . ($fs->is_free_plan() ? 'true' : 'false') .
                ' is_paying: ' . ($fs->is_paying() ? 'true' : 'false') .
                ' is_premium: ' . ($fs->is_premium() ? 'true' : 'false') .
                ' is_trial: ' . ($fs->is_trial() ? 'true' : 'false') .
                ' plan: ' . $plan_name
            );
        }
        
        return $plan_data;
    }

    /**
     * AJAX handler for image upload
     *
     * @return void
     */
    public function ajax_upload_image() {
        // Check nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'llmagnet_ai_seo_nonce')) {
            wp_send_json_error(['message' => esc_html__('Security check failed.', 'llmagnet-llm-txt-generator')]);
        }
        
        // Check permissions
        if (!current_user_can('upload_files')) {
            wp_send_json_error(['message' => esc_html__('You do not have permission to upload files.', 'llmagnet-llm-txt-generator')]);
        }
        
        // Check premium status
        if (!$this->is_premium_user()) {
            wp_send_json_error(['message' => esc_html__('This feature is available for premium users only.', 'llmagnet-llm-txt-generator')]);
        }
        
        // Check if file was uploaded
        if (empty($_FILES['image'])) {
            wp_send_json_error(['message' => esc_html__('No image file uploaded.', 'llmagnet-llm-txt-generator')]);
        }
        
        // Handle the upload
        $uploaded_file = $_FILES['image'];
        
        // Validate file type
        $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($uploaded_file['type'], $allowed_types)) {
            wp_send_json_error(['message' => esc_html__('Invalid file type. Please upload an image file.', 'llmagnet-llm-txt-generator')]);
        }
        
        // Use WordPress media upload functionality
        if (!function_exists('wp_handle_upload')) {
            require_once(ABSPATH . 'wp-admin/includes/file.php');
        }
        
        $upload_overrides = [
            'test_form' => false,
        ];
        
        $movefile = wp_handle_upload($uploaded_file, $upload_overrides);
        
        if ($movefile && !isset($movefile['error'])) {
            // Create attachment
            $attachment = [
                'post_mime_type' => $movefile['type'],
                'post_title' => sanitize_file_name(pathinfo($movefile['file'], PATHINFO_FILENAME)),
                'post_content' => '',
                'post_status' => 'inherit'
            ];
            
            $attachment_id = wp_insert_attachment($attachment, $movefile['file']);
            
            if (!is_wp_error($attachment_id)) {
                // Generate metadata
                if (!function_exists('wp_generate_attachment_metadata')) {
                    require_once(ABSPATH . 'wp-admin/includes/image.php');
                }
                
                $attachment_data = wp_generate_attachment_metadata($attachment_id, $movefile['file']);
                wp_update_attachment_metadata($attachment_id, $attachment_data);
                
                // Get image data with absolute URLs
                $image_url = $this->get_absolute_image_url($attachment_id);
                $image_data = wp_get_attachment_image_src($attachment_id, 'medium');
                $preview_url = $image_data ? $this->fix_image_url($image_data[0]) : $image_url;
                
                wp_send_json_success([
                    'message' => esc_html__('Image uploaded successfully.', 'llmagnet-llm-txt-generator'),
                    'attachment_id' => $attachment_id,
                    'url' => $image_url,
                    'preview_url' => $preview_url,
                    'width' => $image_data ? $image_data[1] : null,
                    'height' => $image_data ? $image_data[2] : null,
                ]);
            } else {
                wp_send_json_error(['message' => esc_html__('Failed to create attachment.', 'llmagnet-llm-txt-generator')]);
            }
        } else {
            wp_send_json_error(['message' => $movefile['error'] ?? esc_html__('Upload failed.', 'llmagnet-llm-txt-generator')]);
        }
    }

    /**
     * Get absolute URL for attachment with proper domain
     *
     * @param int $attachment_id WordPress attachment ID
     * @return string|false Absolute URL or false if not found
     */
    private function get_absolute_image_url($attachment_id) {
        // Get the attachment URL using WordPress function
        $image_url = wp_get_attachment_url($attachment_id);
        
        if (!$image_url) {
            return false;
        }
        
        return $this->fix_image_url($image_url);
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
     * Get image data for attachment
     *
     * @param int $attachment_id Attachment ID
     * @return array|null Image data or null if not found
     */
    private function get_image_data($attachment_id) {
        $url = wp_get_attachment_url($attachment_id);
        if (!$url) {
            return null;
        }
        
        $image_data = wp_get_attachment_image_src($attachment_id, 'medium');
        $preview_url = $image_data ? $this->fix_image_url($image_data[0]) : $url;
        
        return [
            'id' => $attachment_id,
            'url' => $this->fix_image_url($url),
            'preview_url' => $preview_url,
            'width' => $image_data ? $image_data[1] : null,
            'height' => $image_data ? $image_data[2] : null,
        ];
    }
    
    /**
     * Format bytes to human readable format
     *
     * @param int $bytes File size in bytes
     * @return string Formatted file size
     */
    private function format_bytes($bytes) {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        } else {
            return $bytes . ' bytes';
        }
    }
    
    /**
     * Fix image URL to use proper domain instead of local development URLs
     *
     * @param string $image_url Original image URL
     * @return string Fixed image URL
     */
    private function fix_image_url($image_url) {
        // Get upload directory information for more reliable URL construction
        $upload_dir = wp_get_upload_dir();
        $site_url = get_site_url();
        
        // If URL is already absolute (starts with http:// or https://), check for local domains
        if (preg_match('/^https?:\/\//', $image_url)) {
            // Check if the image URL contains a local development domain
            if (preg_match('/plugin-driver\.local|localhost|127\.0\.0\.1|\.local/', $image_url)) {
                // Replace the domain part with the actual site domain
                $parsed_image = parse_url($image_url);
                if ($parsed_image && isset($parsed_image['path'])) {
                    // Check if this is an uploads path
                    $uploads_path = parse_url($upload_dir['baseurl'], PHP_URL_PATH);
                    if ($uploads_path && strpos($parsed_image['path'], $uploads_path) === 0) {
                        // Reconstruct URL using proper baseurl
                        $relative_path = substr($parsed_image['path'], strlen($uploads_path));
                        
                        // Ensure baseurl uses correct domain
                        if (preg_match('/plugin-driver\.local|localhost|127\.0\.0\.1|\.local/', $upload_dir['baseurl'])) {
                            $image_url = $site_url . $uploads_path . $relative_path;
                        } else {
                            $image_url = $upload_dir['baseurl'] . $relative_path;
                        }
                    } else {
                        // General path replacement
                        $image_url = $site_url . $parsed_image['path'];
                    }
                    
                    // Add query string if exists
                    if (isset($parsed_image['query'])) {
                        $image_url .= '?' . $parsed_image['query'];
                    }
                }
            }
            
            return $image_url;
        }
        
        // If URL is relative, make it absolute using site URL
        return rtrim($site_url, '/') . '/' . ltrim($image_url, '/');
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
} 