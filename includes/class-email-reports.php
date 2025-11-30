<?php
/**
 * Email Reports class for sending monthly LLM bot analytics reports
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

/**
 * Email Reports class for sending monthly LLM bot analytics reports
 */
class Email_Reports {
    /**
     * Analytics instance
     *
     * @var Analytics
     */
    private $analytics;

    /**
     * Constructor
     *
     * @param Analytics $analytics Analytics instance
     */
    public function __construct(Analytics $analytics) {
        $this->analytics = $analytics;
        
        // Register cron action
        add_action('llmagnet_weekly_analytics_report', [$this, 'send_weekly_report']);
    }

    /**
     * Send weekly analytics report
     *
     * @return bool True if email was sent successfully, false otherwise
     */
    public function send_weekly_report() {
        // Get recipient email
        $recipient = $this->get_recipient_email();
        
        // Get report data
        $report_data = $this->get_report_data();
        
        // Get selected template
        $template = get_option('llmagnet_report_template', 'classic');
        
        // Generate email content
        $subject = sprintf(
            __('[%s] LLM Bot Analytics Report - %s', 'llmagnet-llm-txt-generator'),
            get_bloginfo('name'),
            date_i18n('M j, Y')
        );
        
        $content = $this->generate_email_content($report_data, $template);
        
        // Send email
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        $sent = wp_mail($recipient, $subject, $content, $headers);
        
        // Log the attempt
        if ($sent) {
            error_log('LLMagnet analytics report sent to ' . $recipient . ' using template: ' . $template);
        } else {
            error_log('Failed to send LLMagnet analytics report to ' . $recipient);
        }
        
        return $sent;
    }

    /**
     * Get recipient email address
     *
     * @return string
     */
    private function get_recipient_email() {
        // Get from options, fall back to admin email
        $recipient = get_option('llmagnet_report_email', get_bloginfo('admin_email'));
        return $recipient;
    }

    /**
     * Get report data
     *
     * @return array
     */
    private function get_report_data() {
        // Get data for the last week
        $last_week_start = strtotime('-1 week midnight');
        $last_week_end = strtotime('yesterday 23:59:59');
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'llm_bot_visits';
        
        // Get total visits by bot for last week
        $weekly_stats = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT 
                    bot_name, 
                    COUNT(*) as visits 
                FROM 
                    {$table_name} 
                WHERE 
                    visit_time BETWEEN FROM_UNIXTIME(%d) AND FROM_UNIXTIME(%d)
                GROUP BY 
                    bot_name 
                ORDER BY 
                    visits DESC",
                $last_week_start,
                $last_week_end
            ),
            ARRAY_A
        );
        
        // Get daily visits for last week
        $daily_stats = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT 
                    bot_name, 
                    DATE(visit_time) as date, 
                    COUNT(*) as visits 
                FROM 
                    {$table_name} 
                WHERE 
                    visit_time BETWEEN FROM_UNIXTIME(%d) AND FROM_UNIXTIME(%d)
                GROUP BY 
                    bot_name, DATE(visit_time) 
                ORDER BY 
                    date ASC, visits DESC",
                $last_week_start,
                $last_week_end
            ),
            ARRAY_A
        );
        
        // Get all-time totals
        $all_time_stats = $wpdb->get_results(
            "SELECT 
                bot_name, 
                COUNT(*) as visits 
            FROM 
                {$table_name} 
            GROUP BY 
                bot_name 
            ORDER BY 
                visits DESC",
            ARRAY_A
        );
        
        // Format date range for the report
        $start_date = date('Y-m-d', $last_week_start);
        $end_date = date('Y-m-d', $last_week_end);
        $week_range = date_i18n('M j', $last_week_start) . ' - ' . date_i18n('M j, Y', $last_week_end);
        
        return [
            'weekly_stats' => $weekly_stats,
            'daily_stats' => $daily_stats,
            'all_time_stats' => $all_time_stats,
            'period' => [
                'start' => $start_date,
                'end' => $end_date,
                'week_range' => $week_range,
            ],
        ];
    }

    /**
     * Generate email content
     *
     * @param array $data Report data
     * @param string $template Template name
     * @return string
     */
    private function generate_email_content($data, $template = 'classic') {
        // Check if custom template exists
        $template_path = LLMAGNET_AISEO_PLUGIN_DIR . 'templates/email-template.php';
        
        if (file_exists($template_path)) {
            ob_start();
            include $template_path;
            return ob_get_clean();
        }
        
        // Default template
        $site_name = get_bloginfo('name');
        $site_url = get_bloginfo('url');
        $week_range = $data['period']['week_range'];
        
        $content = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <style>
                body {
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
                    line-height: 1.5;
                    color: #333;
                    max-width: 800px;
                    margin: 0 auto;
                    padding: 20px;
                }
                h1, h2, h3 {
                    color: #2271b1;
                }
                .header {
                    background-color: #2271b1;
                    color: white;
                    padding: 20px;
                    border-radius: 5px 5px 0 0;
                    margin-bottom: 20px;
                }
                .footer {
                    margin-top: 30px;
                    padding-top: 20px;
                    border-top: 1px solid #ddd;
                    font-size: 0.8em;
                    color: #666;
                }
                table {
                    width: 100%;
                    border-collapse: collapse;
                    margin: 20px 0;
                }
                th, td {
                    padding: 10px;
                    border: 1px solid #ddd;
                    text-align: left;
                }
                th {
                    background-color: #f5f5f5;
                }
                .summary {
                    background-color: #f9f9f9;
                    padding: 15px;
                    border-radius: 5px;
                    margin: 20px 0;
                }
                .bot-name {
                    font-weight: bold;
                }
                .visits {
                    font-weight: bold;
                    color: #2271b1;
                }
            </style>
        </head>
        <body>
            <div class="header">
                <h1>LLM Bot Analytics Report</h1>
                <p>' . esc_html($site_name) . ' - Week of ' . esc_html($week_range) . '</p>
            </div>
            
            <div class="summary">
                <h2>Weekly Summary</h2>
                <p>This report shows LLM bot visits to your website during the week of ' . esc_html($week_range) . '.</p>
            </div>';
        
        // Weekly stats table
        if (!empty($data['weekly_stats'])) {
            $content .= '
            <h3>Bot Visits for the Week of ' . esc_html($week_range) . '</h3>
            <table>
                <tr>
                    <th>Bot Name</th>
                    <th>Visits</th>
                </tr>';
            
            foreach ($data['weekly_stats'] as $stat) {
                $content .= '
                <tr>
                    <td class="bot-name">' . esc_html($stat['bot_name']) . '</td>
                    <td class="visits">' . esc_html($stat['visits']) . '</td>
                </tr>';
            }
            
            $content .= '
            </table>';
        } else {
            $content .= '<p>No LLM bot visits were recorded for the week of ' . esc_html($week_range) . '.</p>';
        }
        
        // All-time stats
        if (!empty($data['all_time_stats'])) {
            $content .= '
            <h3>All-Time Bot Visits</h3>
            <table>
                <tr>
                    <th>Bot Name</th>
                    <th>Total Visits</th>
                </tr>';
            
            foreach ($data['all_time_stats'] as $stat) {
                $content .= '
                <tr>
                    <td class="bot-name">' . esc_html($stat['bot_name']) . '</td>
                    <td class="visits">' . esc_html($stat['visits']) . '</td>
                </tr>';
            }
            
            $content .= '
            </table>';
        }
        
        $content .= '
            <div class="footer">
                <p>This report was generated by <a href="https://llmagnet.com">LLMagnet AI SEO Optimizer</a>.</p>
                <p>View more detailed analytics in your <a href="' . esc_url(admin_url('admin.php?page=llmagnet-ai-seo-optimizer&tab=analytics')) . '">WordPress dashboard</a>.</p>
            </div>
        </body>
        </html>';
        
        return $content;
    }
}
