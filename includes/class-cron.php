<?php
/**
 * Cron class
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Cron class for scheduled tasks
 */
class Cron {
    /**
     * Generator instance
     *
     * @var Generator
     */
    private $generator;

    /**
     * Visibility Score instance
     *
     * @var Visibility_Score|null
     */
    private $visibility_score;

    /**
     * Constructor
     *
     * @param Generator             $generator        Generator instance.
     * @param Visibility_Score|null $visibility_score Visibility Score instance (optional).
     * @param mixed                 $email_reports    Ignored. Kept so callers that still pass an email-reports instance do not fatal.
     */
    public function __construct(Generator $generator, Visibility_Score $visibility_score = null, $email_reports = null) {
        unset( $email_reports );
        $this->generator = $generator;
        $this->visibility_score = $visibility_score;
        $this->init();
    }

    /**
     * Initialize cron functionality
     *
     * @return void
     */
    public function init() {
        add_action('llmagnet_ai_seo_daily_event', [$this, 'regenerate_virtual_llms']);

        // Add cron hook for daily visibility score calculation
        add_action('llmagnet_visibility_score_daily', [$this, 'calculate_visibility_score']);

        // Per-post score store: backfill listener, stale-on-save invalidation,
        // batch REST endpoint (adoption plan Phase 0.1/0.2). Guarded require so
        // the wiring works regardless of class-main.php integration order;
        // Score_Store::boot() is idempotent.
        if (!class_exists(__NAMESPACE__ . '\\Score_Store')) {
            require_once __DIR__ . '/class-score-store.php';
        }
        Score_Store::boot();

        // Add custom cron schedules
        add_filter('cron_schedules', [$this, 'add_custom_schedules']);

    }

    /**
     * Add custom cron schedules
     *
     * @param array $schedules Existing schedules
     * @return array Modified schedules
     */
    public function add_custom_schedules($schedules) {
        $schedules['monthly'] = [
            'interval' => 30 * DAY_IN_SECONDS,
            'display' => __('Once Monthly', 'llmagnet-llm-txt-generator')
        ];
        $schedules['quarterly'] = [
            'interval' => 90 * DAY_IN_SECONDS,
            'display' => __('Once Quarterly', 'llmagnet-llm-txt-generator')
        ];
        return $schedules;
    }

    /**
     * Calculate visibility score (called by cron)
     *
     * @return void
     */
    public function calculate_visibility_score() {
        if ($this->visibility_score) {
            $this->visibility_score->calculate_and_save_if_changed(30);
        } else {
            // Fallback: create new instance if not provided
            $visibility_score = new Visibility_Score();
            $visibility_score->calculate_and_save_if_changed(30);
        }
    }

    /**
     * Flush the virtual llms caches and rebuild them.
     *
     * @return void
     */
    public function regenerate_virtual_llms() {
        $endpoints = new Llms_Txt_Endpoints($this->generator);
        $endpoints->flush_cache();
        $this->generator->generate_all();
    }

    /**
     * Schedule cron events
     *
     * @return void
     */
    public static function schedule_event() {
        // Schedule daily llms.txt generation
        if (!wp_next_scheduled('llmagnet_ai_seo_daily_event')) {
            wp_schedule_event(time(), 'daily', 'llmagnet_ai_seo_daily_event');
        }
        
        // Schedule daily visibility score calculation
        if (!wp_next_scheduled('llmagnet_visibility_score_daily')) {
            // Schedule for 3:00 AM to avoid conflicts
            $next_run = strtotime('tomorrow 03:00:00');
            wp_schedule_event($next_run, 'daily', 'llmagnet_visibility_score_daily');
        }
        
        // Schedule lifecycle email scan once daily
        if (!wp_next_scheduled('llmagnet_lifecycle_email_scan')) {
            $next_run = strtotime('tomorrow 04:00:00');
            wp_schedule_event($next_run, 'daily', 'llmagnet_lifecycle_email_scan');
        }

        // Schedule daily privacy/data-retention pruning (bot visit + click logs)
        if (!wp_next_scheduled('llmagnet_privacy_data_prune')) {
            $next_run = strtotime('tomorrow 02:30:00');
            wp_schedule_event($next_run, 'daily', 'llmagnet_privacy_data_prune');
        }

        // Schedule hourly per-post score backfill (25 posts/run — see
        // Score_Store::run_backfill(), adoption plan Phase 0.1)
        if (!wp_next_scheduled('llmagnet_score_backfill')) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', 'llmagnet_score_backfill');
        }
    }

    /**
     * Reschedule email reports based on current settings
     *
     * @return void
     */
    public static function reschedule_email_reports() {
        wp_clear_scheduled_hook('llmagnet_scheduled_email_report');
        wp_clear_scheduled_hook('llmagnet_weekly_analytics_report');

        do_action('llmagnet_reschedule_email_reports');
    }

    /**
     * Clear scheduled events
     *
     * @return void
     */
    public static function clear_scheduled_event() {
        wp_clear_scheduled_hook('llmagnet_ai_seo_daily_event');
        wp_clear_scheduled_hook(Generator::BATCH_EVENT);
        wp_clear_scheduled_hook('llmagnet_visibility_score_daily');
        wp_clear_scheduled_hook('llmagnet_scheduled_email_report');
        wp_clear_scheduled_hook('llmagnet_weekly_analytics_report');
        wp_clear_scheduled_hook('llmagnet_lifecycle_email_scan');
        wp_clear_scheduled_hook('llmagnet_brevo_site_identity_sync');
        wp_clear_scheduled_hook('llmagnet_privacy_data_prune');
        wp_clear_scheduled_hook('llmagnet_score_backfill');
    }
} 