<?php
/**
 * Analytics class for tracking LLM bot visits
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

/**
 * Analytics class for tracking LLM bot visits
 */
class Analytics {
    /**
     * Table name for storing LLM bot visits
     *
     * @var string
     */
    private $table_name;

    /**
     * Table name for storing LLM bot clicks/referrals
     *
     * @var string
     */
    private $clicks_table_name;
    
    /**
     * Table name for storing LLM bot page clicks
     *
     * @var string
     */
    private $page_clicks_table_name;

    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'llm_bot_visits';
        $this->clicks_table_name = $wpdb->prefix . 'llm_bot_clicks';
        $this->page_clicks_table_name = $wpdb->prefix . 'llm_bot_page_clicks';
    }

    /**
     * Initialize analytics functionality
     *
     * @return void
     */
    public function init() {
        // Add hook to detect and log LLM bot visits
        add_action('init', [$this, 'detect_and_log_llm_bot'], 1);
        
        // Add multiple hooks to ensure bot clicks are detected on frontend
        // Use wp hook which runs very early
        add_action('wp', [$this, 'detect_and_log_bot_clicks'], 1);
        // Also use init hook as backup
        add_action('init', [$this, 'detect_and_log_bot_clicks'], 1);
        
        // Add a test function to verify hooks are working
        add_action('wp_footer', function() {
            // Get the current user agent
            $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'Unknown';
            
            // Call the bot detection directly
            $bot_name = $this->identify_llm_bot($user_agent);
            
            $this->detect_and_log_llm_bot();

            // echo '<div style="position: fixed; bottom: 0; left: 0; right: 0; background: #ff5722; color: #fff; padding: 10px; z-index: 9999; font-family: monospace;">';
            // echo 'HOOK TEST: Analytics class initialized. Current time: ' . current_time('mysql');
            // echo '<br>DIRECT TEST: detect_and_log_llm_bot should have been called on init hook.';
            // echo '<br>USER AGENT: ' . esc_html($user_agent);
            // echo '<br>BOT DETECTION TEST: ' . ($bot_name ? '<strong>Bot detected: ' . esc_html($bot_name) . '</strong>' : 'No bot detected');
            // echo '<br><button onclick="this.parentNode.style.height=\'auto\'" style="background:#fff; color:#ff5722; border:none; padding:5px 10px; margin-top:5px; cursor:pointer; border-radius:3px;">Show More</button>';
            // echo '</div>';
            
            
            // Force a direct call to the function for testing
            // echo '<script>
            //     console.log("Forcing direct call to detect_and_log_llm_bot");
            //     fetch("?llm_test=1&time=' . time() . '");
            // </script>';
        });
        
        // Add a direct test endpoint
        if (isset($_GET['llm_test'])) {
            // This bypasses the normal WordPress flow
            $this->detect_and_log_llm_bot();
            if (!headers_sent()) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => 'Test completed']);
                exit;
            }
        }
        
        // Register REST API endpoints
        add_action('rest_api_init', [$this, 'register_rest_routes']);
    }

    /**
     * Create the database table on plugin activation
     *
     * @return void
     */
    public static function create_db_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'llm_bot_visits';
        $clicks_table_name = $wpdb->prefix . 'llm_bot_clicks';
        $charset_collate = $wpdb->get_charset_collate();

        // Create bot visits table
        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            bot_name varchar(100) NOT NULL,
            user_agent longtext NOT NULL,
            page_path varchar(500) DEFAULT NULL,
            page_title varchar(500) DEFAULT NULL,
            visit_time datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY  (id),
            KEY page_path (page_path(191))
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        
        // Migrate existing table to add new columns if they don't exist
        self::migrate_db_table();
        
        // Create bot clicks summary table - tracks total clicks per bot
        $sql_clicks = "CREATE TABLE $clicks_table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            bot_name varchar(100) NOT NULL UNIQUE,
            clicks_30_days int DEFAULT 0,
            total_clicks int DEFAULT 0,
            last_click_time datetime,
            PRIMARY KEY  (id),
            UNIQUE KEY bot_name (bot_name)
        ) $charset_collate;";
        
        dbDelta($sql_clicks);
        
        // Create page clicks table - tracks clicks per page
        $page_clicks_table_name = $wpdb->prefix . 'llm_bot_page_clicks';
        $sql_page_clicks = "CREATE TABLE $page_clicks_table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            page_path varchar(500) NOT NULL,
            bot_name varchar(100) NOT NULL,
            click_time datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY  (id),
            KEY page_path (page_path(191)),
            KEY bot_name (bot_name)
        ) $charset_collate;";
        
        dbDelta($sql_page_clicks);
        
        // Pre-populate with known bot names
        self::populate_bot_names_table();
    }

    /**
     * Migrate database table to add new columns if they don't exist
     *
     * @return void
     */
    public static function migrate_db_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'llm_bot_visits';
        $page_clicks_table_name = $wpdb->prefix . 'llm_bot_page_clicks';
        
        // Check if page_path column exists
        $column_exists = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS 
                WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'page_path'",
                DB_NAME,
                $table_name
            )
        );
        
        if (empty($column_exists)) {
            // Add page_path column
            $wpdb->query("ALTER TABLE $table_name ADD COLUMN page_path varchar(500) DEFAULT NULL AFTER user_agent");
            $wpdb->query("ALTER TABLE $table_name ADD INDEX page_path (page_path(191))");
        }
        
        // Check if page_title column exists
        $title_column_exists = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS 
                WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'page_title'",
                DB_NAME,
                $table_name
            )
        );
        
        if (empty($title_column_exists)) {
            // Add page_title column
            $wpdb->query("ALTER TABLE $table_name ADD COLUMN page_title varchar(500) DEFAULT NULL AFTER page_path");
        }
        
        // Create page clicks table if it doesn't exist
        $page_clicks_exists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES 
                WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
                DB_NAME,
                $page_clicks_table_name
            )
        );
        
        if (!$page_clicks_exists) {
            $charset_collate = $wpdb->get_charset_collate();
            $sql_page_clicks = "CREATE TABLE $page_clicks_table_name (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                page_path varchar(500) NOT NULL,
                bot_name varchar(100) NOT NULL,
                click_time datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
                PRIMARY KEY  (id),
                KEY page_path (page_path(191)),
                KEY bot_name (bot_name)
            ) $charset_collate;";
            
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql_page_clicks);
        }
    }

    /**
     * Populate the bot clicks table with known bot names
     *
     * @return void
     */
    public static function populate_bot_names_table() {
        global $wpdb;
        $clicks_table_name = $wpdb->prefix . 'llm_bot_clicks';
        
        $bot_names = [
            'ChatGPT',
            'OpenAI',
            'Gemini',
            'Bard',
            'Copilot',
            'Perplexity',
            'Claude',
            'Writesonic',
            'Copy.ai',
            'DeepSeek',
            'Nimble',
            'iAsk',
            'Aitastic',
            'BNNgpt',
            'Chat-GPT.org',
            'Hugging Face',
        ];
        
        foreach ($bot_names as $bot_name) {
            // Check if bot already exists
            $existing = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM $clicks_table_name WHERE bot_name = %s",
                    $bot_name
                )
            );
            
            // If not exists, insert it
            if (!$existing) {
                $wpdb->insert(
                    $clicks_table_name,
                    [
                        'bot_name' => $bot_name,
                        'clicks_30_days' => 0,
                        'total_clicks' => 0,
                    ],
                    ['%s', '%d', '%d']
                );
            }
        }
    }

    /**
     * Detect and log LLM bot visits
     *
     * @return void
     */
    public function detect_and_log_llm_bot() {
        // DIRECT DEBUG OUTPUT - will show on all pages regardless of hooks
        echo '<!-- LLM BOT DETECTION FUNCTION CALLED -->';
        
        // Check if we're in a test context
        $is_test = isset($_GET['llm_test']);
        
        // Skip if in admin area or AJAX request (unless it's a test)
        if (!$is_test && (is_admin() || wp_doing_ajax() || wp_doing_cron())) {
            echo '<!-- SKIPPED: Admin/AJAX/Cron request -->';
            return;
        }

        // Check if user agent exists
        if (!isset($_SERVER['HTTP_USER_AGENT'])) {
            echo '<!-- SKIPPED: No User Agent -->';
            return;
        }

        $user_agent = sanitize_text_field($_SERVER['HTTP_USER_AGENT']);
        $bot_name = $this->identify_llm_bot($user_agent);
        
        // DIRECT DEBUG OUTPUT - will show on all pages
        echo '<!-- USER AGENT: ' . esc_html($user_agent) . ' -->';
        echo '<!-- BOT DETECTED: ' . ($bot_name ? esc_html($bot_name) : 'NONE') . ' -->';
        
        // // Add direct output to page body
        // echo '<div id="llm-bot-debug" style="position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); background: rgba(0,0,0,0.8); color: #fff; padding: 20px; z-index: 99999; font-family: monospace; border-radius: 10px; box-shadow: 0 0 20px rgba(0,0,0,0.5); max-width: 80%;">';
        // echo '<h3 style="margin-top: 0; color: #ff5722;">LLM Bot Detection Debug</h3>';
        // echo '<p><strong>Function called:</strong> detect_and_log_llm_bot()</p>';
        // echo '<p><strong>User Agent:</strong> ' . esc_html($user_agent) . '</p>';
        // echo '<p><strong>Bot Detected:</strong> ' . ($bot_name ? '<span style="color: #4caf50; font-weight: bold;">' . esc_html($bot_name) . '</span>' : '<span style="color: #f44336;">None</span>') . '</p>';
        // echo '<p><strong>Time:</strong> ' . current_time('mysql') . '</p>';
        // echo '<button onclick="document.getElementById(\'llm-bot-debug\').style.display=\'none\'" style="background: #ff5722; color: white; border: none; padding: 5px 10px; cursor: pointer; border-radius: 3px;">Close</button>';
        // echo '</div>';
        
        // Also log to error log for headless requests
        error_log('LLM Bot Detection Function Called: ' . ($bot_name ? 'Bot detected: ' . $bot_name : 'No bot detected') . ' | User Agent: ' . $user_agent);

        if ($bot_name) {
            // Get current page path - preserve Hebrew characters by URL decoding first
            $page_path = '';
            if (isset($_SERVER['REQUEST_URI'])) {
                // URL decode to convert %XX encoded characters (including Hebrew) to actual characters
                $page_path = urldecode($_SERVER['REQUEST_URI']);
                // Remove any script tags or dangerous HTML but preserve Hebrew
                $page_path = wp_strip_all_tags($page_path);
                // Escape special SQL characters
                $page_path = esc_sql($page_path);
            }
            
            // Get page title if available
            $page_title = '';
            if (function_exists('get_the_title') && !is_admin()) {
                global $post;
                if (isset($post) && $post instanceof \WP_Post) {
                    $page_title = get_the_title($post->ID);
                }
            }
            
            $result = $this->log_bot_visit($bot_name, $user_agent, $page_path, $page_title);
            echo '<!-- DATABASE INSERT: ' . ($result ? 'SUCCESS' : 'FAILED') . ' -->';
        }
    }

    /**
     * Identify LLM bot from user agent
     *
     * @param string $user_agent User agent string
     * @return string|false Bot name or false if not an LLM bot
     */
    private function identify_llm_bot($user_agent) {
        // Define patterns for known LLM bots
        $bot_patterns = [
            'ChatGPT' => '/ChatGPT|ChatGPT-User|GPTBot|OpenAI|GPT-4/i',
            'Claude' => '/Claude|Anthropic|ClaudeBot/i',
            'Bard' => '/Bard|Google-Extended|GoogleBot-Extended/i',
            'Gemini' => '/Gemini|GeminiBot|Gemini-User/i',
            'Bing' => '/BingBot|BingChat|Sydney/i',
            'Perplexity' => '/Perplexity|PerplexityBot/i',
            'Cohere' => '/Cohere|CohereBot/i',
            'Llama' => '/Llama|Meta-Llama|LlamaBot/i',
            'Mistral' => '/Mistral|MistralAI/i',
            'Grok' => '/Grok|GrokBot|xAI|X-AI/i',
            'DeepSeek' => '/DeepSeek|DeepSeekBot|DeepSeekAI/i',
            'Other LLM' => '/LLM|AI Bot|AI-Bot|AIBot|AI Crawler|AICrawler/i',
        ];

        foreach ($bot_patterns as $bot => $pattern) {
            if (preg_match($pattern, $user_agent)) {
                return $bot;
            }
        }

        return false;
    }

    /**
     * Log bot visit to database
     *
     * @param string $bot_name Bot name
     * @param string $user_agent User agent string
     * @param string $page_path Page path/URL
     * @param string $page_title Page title
     * @return bool True if successful, false otherwise
     */
    private function log_bot_visit($bot_name, $user_agent, $page_path = '', $page_title = '') {
        global $wpdb;
        $is_first_bot_visit = ! (bool) $wpdb->get_var( "SELECT id FROM {$this->table_name} LIMIT 1" );
        
        // Sanitize page path - use wp_strip_all_tags to preserve Hebrew/Unicode characters
        // Don't use sanitize_text_field as it can corrupt non-ASCII characters
        $page_path = wp_strip_all_tags($page_path);
        
        // Sanitize page title - preserve Hebrew/Unicode characters
        $page_title = wp_strip_all_tags($page_title);
        
        // Limit length to fit database column using multibyte-safe functions
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($page_path, 'UTF-8') > 500) {
                $page_path = mb_substr($page_path, 0, 500, 'UTF-8');
            }
            if (mb_strlen($page_title, 'UTF-8') > 500) {
                $page_title = mb_substr($page_title, 0, 500, 'UTF-8');
            }
        } else {
            // Fallback for systems without mbstring
            if (strlen($page_path) > 500) {
                $page_path = substr($page_path, 0, 500);
            }
            if (strlen($page_title) > 500) {
                $page_title = substr($page_title, 0, 500);
            }
        }
        
        $result = $wpdb->insert(
            $this->table_name,
            [
                'bot_name' => $bot_name,
                'user_agent' => $user_agent,
                'page_path' => $page_path,
                'page_title' => $page_title,
            ],
            ['%s', '%s', '%s', '%s']
        );
        
        if ($result === false) {
            error_log('LLM Bot Database Insert Failed: ' . $wpdb->last_error);
        } elseif ($is_first_bot_visit) {
            do_action(
                'llmagnet_first_bot_visit_detected',
                [
                    'bot_name'   => $bot_name,
                    'page_path'  => $page_path,
                    'page_title' => $page_title,
                    'visit_time' => current_time('timestamp'),
                    'user_agent' => $user_agent,
                ]
            );
        }
        
        return $result !== false;
    }

    /**
     * Register REST API routes
     *
     * @return void
     */
    public function register_rest_routes() {
        register_rest_route('llm-analytics/v1', '/stats', [
            'methods' => 'GET',
            'callback' => [$this, 'get_bot_stats'],
            'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);
        
        // Add endpoint for sending immediate email report
        register_rest_route('llm-analytics/v1', '/send-report', [
            'methods' => 'POST',
            'callback' => [$this, 'send_immediate_report'],
            'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);
        
        // Add endpoint for getting report email
        register_rest_route('llm-analytics/v1', '/report-email', [
            'methods' => 'GET',
            'callback' => [$this, 'get_report_email'],
            'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);
        
        // Add endpoint for updating report email
        register_rest_route('llm-analytics/v1', '/report-email', [
            'methods' => 'POST',
            'callback' => [$this, 'update_report_email'],
            'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);
        
        // Add endpoint for testing bot detection
        register_rest_route('llm-analytics/v1', '/test-bot-detection', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_test_bot_detection'],
            'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);
        
        // Add endpoint for getting bot stats table data
        register_rest_route('llm-analytics/v1', '/bot-stats-table', [
            'methods' => 'GET',
            'callback' => [$this, 'get_bot_stats_table_response'],
            'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);
        
        // Add endpoint for getting page stats
        register_rest_route('llm-analytics/v1', '/page-stats', [
            'methods' => 'GET',
            'callback' => [$this, 'get_page_stats_response'],
            'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);
    }
    
    /**
     * REST endpoint response for bot stats table
     *
     * @return \WP_REST_Response
     */
    public function get_bot_stats_table_response() {
        $bot_stats = $this->get_bot_stats_for_table();
        return rest_ensure_response($bot_stats);
    }
    
    /**
     * Send an immediate analytics report via email
     *
     * @param \WP_REST_Request $request REST API request
     * @return \WP_REST_Response
     */
    public function send_immediate_report($request) {
        // Get the Email_Reports class instance
        global $llmagnet_email_reports;
        
        if (!isset($llmagnet_email_reports) || !is_object($llmagnet_email_reports)) {
            // Try to get the instance from the main plugin
            global $llmagnet_plugin;
            if (isset($llmagnet_plugin) && is_object($llmagnet_plugin) && isset($llmagnet_plugin->email_reports)) {
                $llmagnet_email_reports = $llmagnet_plugin->email_reports;
            } else {
                // Create a new instance if not available
                $llmagnet_email_reports = new \LLMagnet_AI_SEO_Optimizer\Email_Reports($this);
            }
        }
        
        // Check if the method exists
        if (!method_exists($llmagnet_email_reports, 'send_weekly_report')) {
            return rest_ensure_response([
                'success' => false,
                'message' => 'Email report functionality is not available.'
            ]);
        }
        
        // Send the report
        $result = $llmagnet_email_reports->send_weekly_report();
        
        if ($result === false) {
            return rest_ensure_response([
                'success' => false,
                'message' => 'Failed to send email report. Please check your email settings.'
            ]);
        }
        
        return rest_ensure_response([
            'success' => true,
            'message' => 'Analytics report has been sent successfully.'
        ]);
    }

    /**
     * Get bot visit statistics
     *
     * @param \WP_REST_Request $request REST API request
     * @return \WP_REST_Response
     */
    public function get_bot_stats($request) {
        global $wpdb;
        
        // Get date range parameters
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        
        $where_clause = "";
        $prepare_args = [];
        
        // Add date filtering if parameters are provided
        if ($start_date && $end_date) {
            // Add 1 day buffer to end_date to account for timezone differences
            $end_date_adjusted = date('Y-m-d', strtotime($end_date . ' +1 day'));
            $where_clause = " WHERE DATE(visit_time) >= %s AND DATE(visit_time) <= %s ";
            $prepare_args = [$start_date, $end_date_adjusted];
        }
        
        // If no args, query without WHERE clause
        if (empty($prepare_args)) {
            $query = "SELECT 
                bot_name, 
                DATE(visit_time) as date, 
                COUNT(*) as visits 
            FROM 
                {$this->table_name} 
            GROUP BY 
                bot_name, DATE(visit_time) 
            ORDER BY 
                date DESC, visits DESC";
        } else {
            $query = $wpdb->prepare(
                "SELECT 
                    bot_name, 
                    DATE(visit_time) as date, 
                    COUNT(*) as visits 
                FROM 
                    {$this->table_name} 
                {$where_clause}
                GROUP BY 
                    bot_name, DATE(visit_time) 
                ORDER BY 
                    date DESC, visits DESC",
                $prepare_args
            );
        }
        
        $stats = $wpdb->get_results($query, ARRAY_A);

        return rest_ensure_response($stats);
    }

    /**
     * Get total bot visits by bot name
     *
     * @return array
     */
    public function get_total_bot_visits() {
        global $wpdb;
        
        $stats = $wpdb->get_results(
            "SELECT 
                bot_name, 
                COUNT(*) as total_visits 
            FROM 
                {$this->table_name} 
            GROUP BY 
                bot_name 
            ORDER BY 
                total_visits DESC",
            ARRAY_A
        );

        return $stats;
    }

    /**
     * Get the report email address
     *
     * @param \WP_REST_Request $request REST API request
     * @return \WP_REST_Response
     */
    public function get_report_email($request) {
        $email = get_option('llmagnet_report_email', get_bloginfo('admin_email'));
        $template = get_option('llmagnet_report_template', 'classic');
        $frequency = get_option('llmagnet_report_frequency', 'weekly');
        $send_time = get_option('llmagnet_report_send_time', '09:00');
        $company_logo = get_option('llmagnet_report_company_logo', null);
        
        return rest_ensure_response([
            'email' => $email,
            'template' => $template,
            'frequency' => $frequency,
            'send_time' => $send_time,
            'company_logo' => $company_logo
        ]);
    }
    
    /**
     * Update the report email address
     *
     * @param \WP_REST_Request $request REST API request
     * @return \WP_REST_Response
     */
    public function update_report_email($request) {
        $params = $request->get_json_params();
        
        if (!isset($params['email'])) {
            return rest_ensure_response([
                'success' => false,
                'message' => 'Email address is required.'
            ]);
        }
        
        // Handle multiple emails separated by commas
        $email_input = sanitize_text_field($params['email']);
        $emails = array_map('trim', explode(',', $email_input));
        $valid_emails = [];
        
        foreach ($emails as $email) {
            $sanitized = sanitize_email($email);
            if (is_email($sanitized)) {
                $valid_emails[] = $sanitized;
            }
        }
        
        if (empty($valid_emails)) {
            return rest_ensure_response([
                'success' => false,
                'message' => 'At least one valid email address is required.'
            ]);
        }
        
        // Store emails as comma-separated string
        $result = update_option('llmagnet_report_email', implode(', ', $valid_emails));
        
        // Save template if provided
        if (isset($params['template'])) {
            $template = sanitize_text_field($params['template']);
            $allowed_templates = ['classic', 'minimal', 'professional'];
            if (in_array($template, $allowed_templates)) {
                update_option('llmagnet_report_template', $template);
            }
        }
        
        // Save frequency if provided
        if (isset($params['frequency'])) {
            $frequency = sanitize_text_field($params['frequency']);
            $allowed_frequencies = ['daily', 'weekly', 'monthly', 'quarterly'];
            if (in_array($frequency, $allowed_frequencies)) {
                update_option('llmagnet_report_frequency', $frequency);
            }
        }
        
        // Save send time if provided
        if (isset($params['send_time'])) {
            $send_time = sanitize_text_field($params['send_time']);
            // Validate time format (HH:MM)
            if (preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $send_time)) {
                update_option('llmagnet_report_send_time', $send_time);
            }
        }
        
        // Save company logo if provided (Enterprise only)
        if (isset($params['company_logo'])) {
            if ($params['company_logo'] === null) {
                delete_option('llmagnet_report_company_logo');
            } else {
                $logo_data = [
                    'id' => absint($params['company_logo']['id'] ?? 0),
                    'url' => esc_url_raw($params['company_logo']['url'] ?? '')
                ];
                if ($logo_data['id'] > 0 && !empty($logo_data['url'])) {
                    update_option('llmagnet_report_company_logo', $logo_data);
                }
            }
        }
        
        // Reschedule email reports if frequency or time changed
        if (isset($params['frequency']) || isset($params['send_time'])) {
            if (class_exists('\\LLMagnet_AI_SEO_Optimizer\\Cron')) {
                \LLMagnet_AI_SEO_Optimizer\Cron::reschedule_email_reports();
            }
        }
        
        return rest_ensure_response([
            'success' => true,
            'message' => 'Settings updated successfully.'
        ]);
    }
    
    /**
     * Test if a user agent is detected as an LLM bot
     * For debugging and verification purposes
     *
     * @param string $user_agent User agent string to test
     * @return array Result with detection status and bot name if detected
     */
    public function test_bot_detection($user_agent) {
        $bot_name = $this->identify_llm_bot($user_agent);
        
        return [
            'user_agent' => $user_agent,
            'is_bot' => $bot_name !== false,
            'bot_name' => $bot_name ?: 'Not detected',
        ];
    }
    
    /**
     * REST API handler for testing bot detection
     *
     * @param \WP_REST_Request $request REST API request
     * @return \WP_REST_Response
     */
    public function rest_test_bot_detection($request) {
        $params = $request->get_json_params();
        
        if (!isset($params['user_agent']) || empty($params['user_agent'])) {
            return rest_ensure_response([
                'success' => false,
                'message' => 'User agent is required.',
                'result' => null
            ]);
        }
        
        $user_agent = sanitize_text_field($params['user_agent']);
        $result = $this->test_bot_detection($user_agent);
        
        return rest_ensure_response([
            'success' => true,
            'message' => $result['is_bot'] ? 'Bot detected: ' . $result['bot_name'] : 'No bot detected.',
            'result' => $result
        ]);
    }
    
    /**
     * Get bot visits for the last X days
     *
     * @param int $days Number of days
     * @return array
     */
    public function get_recent_bot_visits($days = 30) {
        global $wpdb;
        
        $stats = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT 
                    bot_name, 
                    DATE(visit_time) as date, 
                    COUNT(*) as visits 
                FROM 
                    {$this->table_name} 
                WHERE 
                    visit_time >= DATE_SUB(NOW(), INTERVAL %d DAY)
                GROUP BY 
                    bot_name, DATE(visit_time) 
                ORDER BY 
                    date DESC, visits DESC",
                $days
            ),
            ARRAY_A
        );

        return $stats;
    }

    /**
     * Get total bot visits for the last X days (all bots combined)
     *
     * @param int $days Number of days
     * @return int Total number of bot visits
     */
    public function get_total_bot_visits_last_days($days = 30) {
        global $wpdb;
        
        $result = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) 
                FROM {$this->table_name} 
                WHERE visit_time >= DATE_SUB(NOW(), INTERVAL %d DAY)",
                $days
            )
        );

        return intval($result);
    }

    /**
     * Map of known LLM bot sources and their regex patterns
     *
     * @return array
     */
    private function get_llm_bot_patterns() {
        return [
            'ChatGPT' => '.*chatgpt\.com.*',
            'OpenAI' => '.*openai\.com.*',
            'Gemini' => '.*gemini\.google\.com.*',
            'Bard' => '.*bard\.google\.com.*',
            'Copilot' => '.*copilot\.microsoft\.com.*|.*edgepilot.*|.*edgeservices.*',
            'Perplexity' => '.*perplexity.*',
            'Claude' => '.*claude\.ai.*',
            'Writesonic' => '.*writesonic\.com.*',
            'Copy.ai' => '.*copy\.ai.*',
            'DeepSeek' => '.*deepseek\.com.*',
            'Nimble' => '.*nimble\.ai.*',
            'iAsk' => '.*iask\.ai.*',
            'Aitastic' => '.*aitastic\.app.*',
            'BNNgpt' => '.*bnngpt\.com.*',
            'Chat-GPT.org' => '.*chat-gpt\.org.*',
            'Hugging Face' => '.*huggingface\.co.*',
        ];
    }

    /**
     * Detect and log bot clicks from UTM parameters
     *
     * @return void
     */
    public function detect_and_log_bot_clicks() {
        // Allow both frontend and admin - we want to track all clicks
        // Only skip AJAX requests to avoid logging bot checks
        if (defined('DOING_AJAX') && DOING_AJAX) {
            return;
        }

        // Get UTM parameters
        $utm_source = isset($_GET['utm_source']) ? sanitize_text_field($_GET['utm_source']) : '';
        
        // Log all requests with utm_source for debugging
        if (!empty($utm_source)) {
            error_log('LLM Bot Click Detected - UTM Source: ' . $utm_source);
        }

        // If no utm_source, don't log
        if (empty($utm_source)) {
            return;
        }

        // Get other UTM parameters
        $utm_medium = isset($_GET['utm_medium']) ? sanitize_text_field($_GET['utm_medium']) : '';
        $utm_campaign = isset($_GET['utm_campaign']) ? sanitize_text_field($_GET['utm_campaign']) : '';
        $utm_content = isset($_GET['utm_content']) ? sanitize_text_field($_GET['utm_content']) : '';

        // Check if this utm_source matches any of our known LLM bot sources
        $llm_bot_patterns = $this->get_llm_bot_patterns();
        $matched_bot = null;

        foreach ($llm_bot_patterns as $bot_name => $pattern) {
            if (preg_match('/' . $pattern . '/i', $utm_source)) {
                $matched_bot = $bot_name;
                error_log('LLM Bot Matched: ' . $bot_name . ' for UTM: ' . $utm_source);
                break;
            }
        }

        // If matched, log the click
        if ($matched_bot) {
            // Get current page path for click tracking - preserve Hebrew/Unicode characters
            $page_path = '';
            if (isset($_SERVER['REQUEST_URI'])) {
                $page_path = urldecode($_SERVER['REQUEST_URI']);
                $page_path = wp_strip_all_tags($page_path);
            }
            error_log('Logging bot click for: ' . $matched_bot . ' on page: ' . $page_path);
            $this->log_bot_click($matched_bot, $utm_source, $utm_medium, $utm_campaign, $utm_content, $page_path);
        } else {
            error_log('No bot match found for UTM: ' . $utm_source);
        }
    }

    /**
     * Log bot click to database
     *
     * @param string $bot_source Matched bot source
     * @param string $utm_source UTM source parameter
     * @param string $utm_medium UTM medium parameter
     * @param string $utm_campaign UTM campaign parameter
     * @param string $utm_content UTM content parameter
     * @param string $page_path Page path where click occurred
     * @return bool True if successful, false otherwise
     */
    private function log_bot_click($bot_source, $utm_source, $utm_medium = '', $utm_campaign = '', $utm_content = '', $page_path = '') {
        global $wpdb;
        
        error_log('Database Update - Bot: ' . $bot_source . ', Table: ' . $this->clicks_table_name);
        
        // Update the summary table - increment clicks_30_days and total_clicks
        $result = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$this->clicks_table_name} 
                SET clicks_30_days = clicks_30_days + 1, 
                    total_clicks = total_clicks + 1,
                    last_click_time = NOW()
                WHERE bot_name = %s",
                $bot_source
            )
        );
        
        error_log('Update Result: ' . ($result !== false ? 'Success' : 'Failed'));
        
        if ($result === false) {
            error_log('LLM Bot Click Database Update Failed: ' . $wpdb->last_error);
            error_log('Attempted to update bot: ' . $bot_source);
        } elseif ($result === 0) {
            error_log('Warning: Update affected 0 rows. Bot name might not exist: ' . $bot_source);
            // Try to show what's in the table
            $existing = $wpdb->get_results("SELECT bot_name FROM {$this->clicks_table_name} LIMIT 5");
            error_log('Existing bots in table: ' . print_r($existing, true));
        }
        
        // Also log page-level click if page_path is provided
        if (!empty($page_path)) {
            // Use wp_strip_all_tags instead of sanitize_text_field to preserve Hebrew/Unicode
            $page_path = wp_strip_all_tags($page_path);
            
            // Normalize page_path by removing query parameters (utm_source, utm_medium, etc.)
            // This ensures clicks are matched correctly to pages regardless of UTM parameters
            $normalized_click_path = strtok($page_path, '?');
            
            // Remove common UTM and tracking parameters from the path
            // But keep the base path intact - use multibyte-safe functions
            if (function_exists('mb_strlen') && mb_strlen($normalized_click_path, 'UTF-8') > 500) {
                $normalized_click_path = mb_substr($normalized_click_path, 0, 500, 'UTF-8');
            } elseif (strlen($normalized_click_path) > 500) {
                $normalized_click_path = substr($normalized_click_path, 0, 500);
            }
            
            $page_click_result = $wpdb->insert(
                $this->page_clicks_table_name,
                [
                    'page_path' => $normalized_click_path,
                    'bot_name' => $bot_source,
                ],
                ['%s', '%s']
            );
            
            if ($page_click_result === false) {
                error_log('LLM Bot Page Click Database Insert Failed: ' . $wpdb->last_error);
            }
        }
        
        return $result !== false;
    }

    /**
     * Get total bot clicks for the last X days (all bots combined)
     *
     * @param int $days Number of days
     * @return int Total number of bot clicks
     */
    public function get_total_bot_clicks_last_days($days = 30) {
        global $wpdb;
        
        // For now, we're tracking clicks_30_days, so just sum all bots' 30-day clicks
        $result = $wpdb->get_var(
            "SELECT SUM(clicks_30_days) FROM {$this->clicks_table_name}"
        );

        return intval($result);
    }

    /**
     * Get bot statistics for table view - visits, clicks, CTR, and trend data
     *
     * @return array Array of bot stats with impressions, clicks, CTR, and trend
     */
    public function get_bot_stats_for_table() {
        global $wpdb;
        
        $bot_stats = [];
        
        // Get all bots from clicks table
        $bots = $wpdb->get_results(
            "SELECT bot_name, clicks_30_days FROM {$this->clicks_table_name} ORDER BY clicks_30_days DESC"
        );
        
        foreach ($bots as $bot) {
            // Get visits for this bot (last 30 days)
            $visits_30 = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$this->table_name} 
                    WHERE bot_name = %s AND visit_time >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
                    $bot->bot_name
                )
            );
            
            // Get visits for previous 30 days (60-30 days ago)
            $visits_previous = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$this->table_name} 
                    WHERE bot_name = %s AND visit_time >= DATE_SUB(NOW(), INTERVAL 60 DAY) 
                    AND visit_time < DATE_SUB(NOW(), INTERVAL 30 DAY)",
                    $bot->bot_name
                )
            );
            
            // Calculate trend percentage
            $trend = 0;
            if ($visits_previous > 0) {
                $trend = (($visits_30 - $visits_previous) / $visits_previous) * 100;
            } elseif ($visits_30 > 0) {
                $trend = 100; // New bot with visits
            }
            
            // Calculate CTR
            $ctr = $visits_30 > 0 ? ($bot->clicks_30_days / $visits_30) * 100 : 0;
            
            $bot_stats[] = [
                'bot_name' => $bot->bot_name,
                'impressions' => intval($visits_30),
                'clicks' => intval($bot->clicks_30_days),
                'ctr' => round($ctr, 2),
                'trend' => round($trend, 1),
            ];
        }
        
        // Sort by impressions descending
        usort($bot_stats, function($a, $b) {
            return $b['impressions'] - $a['impressions'];
        });
        
        return $bot_stats;
    }
    
    /**
     * REST endpoint response for page stats
     *
     * @return \WP_REST_Response
     */
    public function get_page_stats_response() {
        try {
            $page_stats = $this->get_page_stats();
            return rest_ensure_response($page_stats);
        } catch (\Exception $e) {
            error_log('Error in get_page_stats_response: ' . $e->getMessage());
            return rest_ensure_response([
                'error' => true,
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], 500);
        }
    }
    
    /**
     * Get page statistics - pages that received bot traffic
     *
     * @return array Array of page stats with path, title, URL, visits, clicks, CTR, and bots
     */
    public function get_page_stats() {
        global $wpdb;
        
        // Ensure table exists (run migration if needed)
        self::migrate_db_table();
        
        // Check if page_clicks_table exists, if not create it
        $page_clicks_table_name = $wpdb->prefix . 'llm_bot_page_clicks';
        $page_clicks_exists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES 
                WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
                DB_NAME,
                $page_clicks_table_name
            )
        );
        
        if (!$page_clicks_exists) {
            // Table doesn't exist, try to create it
            error_log('Page clicks table does not exist, attempting to create: ' . $page_clicks_table_name);
            $charset_collate = $wpdb->get_charset_collate();
            $sql_page_clicks = "CREATE TABLE $page_clicks_table_name (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                page_path varchar(500) NOT NULL,
                bot_name varchar(100) NOT NULL,
                click_time datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
                PRIMARY KEY  (id),
                KEY page_path (page_path(191)),
                KEY bot_name (bot_name)
            ) $charset_collate;";
            
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql_page_clicks);
        }
        
        // Get all unique pages that have received bot visits
        // Normalize page_path by removing query parameters for grouping
        $pages = $wpdb->get_results(
            "SELECT 
                TRIM(SUBSTRING_INDEX(page_path, '?', 1)) as normalized_path,
                page_path as original_path,
                MAX(page_title) as page_title,
                COUNT(*) as bot_visits,
                GROUP_CONCAT(DISTINCT bot_name) as bots
            FROM {$this->table_name}
            WHERE page_path IS NOT NULL AND page_path != ''
            GROUP BY normalized_path
            ORDER BY bot_visits DESC",
            ARRAY_A
        );
        
        if ($wpdb->last_error) {
            error_log('Database error in get_page_stats: ' . $wpdb->last_error);
            throw new \Exception('Database error: ' . $wpdb->last_error);
        }
        
        $page_stats = [];
        $site_url = home_url();
        
        // Get product paths to exclude when WooCommerce is active
        $product_paths = [];
        if (class_exists('LLMagnet_AI_SEO_Optimizer\\WooCommerce') && WooCommerce::is_active()) {
            $product_paths = WooCommerce::get_product_paths();
        }
        
        foreach ($pages as $page) {
            $normalized_path = $page['normalized_path'];
            $original_path = $page['original_path'];
            $page_title = $page['page_title'] ?: basename($normalized_path);
            $bot_visits = intval($page['bot_visits']);
            
            // Skip product pages when WooCommerce is active
            if (!empty($product_paths) && in_array($normalized_path, $product_paths)) {
                continue;
            }
            
            // Get full URL using normalized path
            $page_url = $site_url . $normalized_path;
            
            // Parse bots list
            $bots_list = !empty($page['bots']) ? explode(',', $page['bots']) : [];
            $bots_list = array_unique($bots_list);
            
            // Get clicks for this specific normalized page path only
            // Match both normalized paths (new format) and paths with query params (old format)
            // This ensures backward compatibility with existing data
            $clicks = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$this->page_clicks_table_name} 
                    WHERE page_path = %s 
                    OR TRIM(SUBSTRING_INDEX(page_path, '?', 1)) = %s",
                    $normalized_path,
                    $normalized_path
                )
            );
            $clicks = intval($clicks);
            
            // Calculate CTR
            $ctr = $bot_visits > 0 ? ($clicks / $bot_visits) * 100 : 0;
            
            $page_stats[] = [
                'page_path' => $normalized_path,
                'page_title' => $page_title,
                'page_url' => $page_url,
                'bot_visits' => $bot_visits,
                'clicks' => $clicks,
                'ctr' => round($ctr, 2),
                'bots' => $bots_list,
            ];
        }
        
        return $page_stats;
    }
}
