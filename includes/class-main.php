<?php
/**
 * Main plugin class
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

// Explicitly require classes that might not be autoloaded correctly
require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-analytics.php';
require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-email-reports.php';
require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-visibility-score.php';
require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-attribution.php';
require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-product-analytics.php';
require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-woocommerce.php';

/**
 * Main plugin class
 */
class Main {
    /**
     * Admin instance
     *
     * @var Admin
     */
    private $admin;

    /**
     * Generator instance
     *
     * @var Generator
     */
    private $generator;

    /**
     * Cron instance
     *
     * @var Cron
     */
    private $cron;
    
    /**
     * Analytics instance
     *
     * @var Analytics
     */
    private $analytics;
    
    /**
     * Email Reports instance
     *
     * @var Email_Reports
     */
    private $email_reports;

    /**
     * Visibility Score instance
     *
     * @var Visibility_Score
     */
    private $visibility_score;

    /**
     * WooCommerce integration instance
     *
     * @var WooCommerce
     */
    private $woocommerce;

    /**
     * Initialize the plugin
     *
     * @return void
     */
    public function init() {
        // Initialize components
        $this->init_components();

        // Setup hooks
        $this->setup_hooks();
    }



    /**
     * Initialize plugin components
     *
     * @return void
     */
    private function init_components() {
        // Initialize generator
        $this->generator = new Generator();
        
        // Initialize analytics first so it can be used by Admin
        $this->analytics = new Analytics();
        $this->analytics->init();
        
        // Initialize admin with the analytics instance
        if (is_admin()) {
            $this->admin = new Admin($this->generator, $this->analytics);
        }

        // Initialize cron with visibility score instance
        $this->visibility_score = new Visibility_Score();
        $this->visibility_score->init();
        
        // Initialize cron with generator and visibility score
        $this->cron = new Cron($this->generator, $this->visibility_score);
        
        // Initialize email reports
        $this->email_reports = new Email_Reports($this->analytics);
        
        // Make the email reports instance globally accessible
        global $llmagnet_email_reports;
        $llmagnet_email_reports = $this->email_reports;
        
        // Make the main plugin instance globally accessible
        global $llmagnet_plugin;
        $llmagnet_plugin = $this;
        
        // Make the visibility score instance globally accessible
        global $llmagnet_visibility_score;
        $llmagnet_visibility_score = $this->visibility_score;

        // Initialize WooCommerce integration
        $this->woocommerce = new WooCommerce();
        $this->woocommerce->init();

        // Make the WooCommerce instance globally accessible
        global $llmagnet_woocommerce;
        $llmagnet_woocommerce = $this->woocommerce;
    }

    /**
     * Setup plugin hooks
     *
     * @return void
     */
    private function setup_hooks() {
        // Post save hook to regenerate files
        add_action('save_post', [$this->generator, 'maybe_regenerate'], 10, 2);
        
        // Post update hook to regenerate files
        add_action('post_updated', [$this->generator, 'maybe_regenerate'], 10, 2);
        
        // Register WP-CLI commands if available
        if (defined('WP_CLI') && WP_CLI) {
            $this->register_cli_commands();
        }
    }

    /**
     * Register WP-CLI commands
     *
     * @return void
     */
    private function register_cli_commands() {
        \WP_CLI::add_command('llmagnet-ai-seo', new CLI($this->generator));
    }
} 