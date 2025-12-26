<?php
/**
 * Cron class
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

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
     * @param Generator $generator Generator instance
     * @param Visibility_Score|null $visibility_score Visibility Score instance (optional)
     */
    public function __construct(Generator $generator, Visibility_Score $visibility_score = null) {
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
        // Add cron hook for daily generation
        add_action('llmagnet_ai_seo_daily_event', [$this->generator, 'generate_all']);
        
        // Add cron hook for daily visibility score calculation
        add_action('llmagnet_visibility_score_daily', [$this, 'calculate_visibility_score']);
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
    }

    /**
     * Clear scheduled events
     *
     * @return void
     */
    public static function clear_scheduled_event() {
        wp_clear_scheduled_hook('llmagnet_ai_seo_daily_event');
        wp_clear_scheduled_hook('llmagnet_visibility_score_daily');
    }
} 