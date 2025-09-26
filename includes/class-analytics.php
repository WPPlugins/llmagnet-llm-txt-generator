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
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'llm_bot_visits';
    }

    /**
     * Initialize analytics functionality
     *
     * @return void
     */
    public function init() {
        // Add hook to detect and log LLM bot visits
        add_action('init', [$this, 'detect_and_log_llm_bot'], 1);
        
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
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            bot_name varchar(100) NOT NULL,
            user_agent longtext NOT NULL,
            visit_time datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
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
            $result = $this->log_bot_visit($bot_name, $user_agent);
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
     * @return bool True if successful, false otherwise
     */
    private function log_bot_visit($bot_name, $user_agent) {
        global $wpdb;
        
        $result = $wpdb->insert(
            $this->table_name,
            [
                'bot_name' => $bot_name,
                'user_agent' => $user_agent,
            ],
            ['%s', '%s']
        );
        
        if ($result === false) {
            error_log('LLM Bot Database Insert Failed: ' . $wpdb->last_error);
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
            $where_clause = " WHERE DATE(visit_time) >= %s AND DATE(visit_time) <= %s ";
            $prepare_args = [$start_date, $end_date];
        }
        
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
        
        return rest_ensure_response([
            'email' => $email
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
        
        $email = sanitize_email($params['email']);
        
        if (!is_email($email)) {
            return rest_ensure_response([
                'success' => false,
                'message' => 'Invalid email address.'
            ]);
        }
        
        $result = update_option('llmagnet_report_email', $email);
        
        return rest_ensure_response([
            'success' => $result,
            'message' => $result ? 'Email address updated successfully.' : 'Failed to update email address.'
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
}
