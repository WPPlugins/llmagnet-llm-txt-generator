<?php
/**
 * Generator class
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// The autoloader maps class names to hyphenated file names inconsistently for
// this helper, so require it explicitly to keep it available during activation.
if ( ! class_exists( __NAMESPACE__ . '\\Admin_WP_Helper' ) ) {
    require_once __DIR__ . '/class-admin-wp-helper.php';
}

/**
 * Generator class for building llms.txt and llms-full.txt in memory.
 *
 * Bodies are cached in transients and served per request. This class does
 * not write the web root.
 */
class Generator {
    /**
     * Option name for storing settings
     *
     * @var string
     */
    const OPTION_NAME = 'llmagnet_ai_seo_optimizer_settings';

    /**
     * Transient name for tracking last generation time
     *
     * @var string
     */
    const TRANSIENT_NAME = 'llmagnet_ai_seo_optimizer_last_run';

    /**
     * Option name for the batched-generation cursor state
     *
     * @var string
     */
    const CURSOR_OPTION = 'llmagnet_generation_cursor';

    /**
     * Cron hook used to process one generation batch
     *
     * @var string
     */
    const BATCH_EVENT = 'llmagnet_generation_batch_event';

    /**
     * Default settings
     *
     * @var array
     */
    private $default_settings = [
        'post_types' => ['post', 'page'],
        'full_content' => true,
        'days_to_include' => 365,
        'delete_on_uninstall' => false,
        'llm_response_images' => [], // Array of images: [{'id': 123, 'position': 'after'}, ...]
        // Keep old fields for backward compatibility
        'llm_response_image_id' => 0,
        'llm_response_image_position' => 'after',
        // LLMs.txt enhancement settings
        'llms_txt_custom_intro' => '',
        'llms_txt_show_excerpts' => true,
        'llms_txt_excerpt_length' => 150,
        'llms_txt_max_per_section' => 50,
        'llms_txt_show_prices' => true,
        'llms_txt_group_by_type' => true,
        'llms_txt_show_author' => true,
        // LLMs-full.txt settings
        'generate_full' => false,
        'llms_full_max_posts' => 200,
    ];

    /**
     * Plugin activation
     *
     * @return void
     */
    public static function activate() {
        // Schedule cron job
        if (!wp_next_scheduled('llmagnet_ai_seo_daily_event')) {
            wp_schedule_event(time(), 'daily', 'llmagnet_ai_seo_daily_event');
        }

        // Prime the virtual llms.txt cache.
        $generator = new self();
        $generator->generate_all();

        // Store default settings if not already set (no autoload — can hold image arrays)
        if (!get_option(self::OPTION_NAME)) {
            update_option(self::OPTION_NAME, $generator->default_settings, false);
        }
    }

    /**
     * Plugin deactivation
     *
     * @return void
     */
    public static function deactivate() {
        // Clear scheduled hooks. Root files are not touched here; the
        // one-shot Legacy_Root_Files cleanup is the only root deletion.
        wp_clear_scheduled_hook('llmagnet_ai_seo_daily_event');
        wp_clear_scheduled_hook(self::BATCH_EVENT);
    }

    /**
     * Get plugin settings
     *
     * @return array
     */
    public function get_settings() {
        $settings = get_option(self::OPTION_NAME, $this->default_settings);
        
        // Migrate old ChatGPT-specific field names to universal LLM field names
        $settings = $this->migrate_settings($settings);
        
        return $settings;
    }

    /**
     * Migrate old ChatGPT-specific settings to universal LLM settings
     *
     * @param array $settings Current settings
     * @return array Migrated settings
     */
    private function migrate_settings($settings) {
        $migrated = false;
        
        // Migrate chatgpt_image_id to llm_response_image_id
        if (isset($settings['chatgpt_image_id']) && !isset($settings['llm_response_image_id'])) {
            $settings['llm_response_image_id'] = $settings['chatgpt_image_id'];
            unset($settings['chatgpt_image_id']);
            $migrated = true;
        }
        
        // Migrate chatgpt_image_position to llm_response_image_position
        if (isset($settings['chatgpt_image_position']) && !isset($settings['llm_response_image_position'])) {
            $settings['llm_response_image_position'] = $settings['chatgpt_image_position'];
            unset($settings['chatgpt_image_position']);
            $migrated = true;
        }
        
        // Migrate single image to images array format
        if (!isset($settings['llm_response_images']) || empty($settings['llm_response_images'])) {
            $settings['llm_response_images'] = [];
            
            // If there's an existing single image, migrate it to the array format
            if (!empty($settings['llm_response_image_id'])) {
                $settings['llm_response_images'][] = [
                    'id' => $settings['llm_response_image_id'],
                    'position' => $settings['llm_response_image_position'] ?? 'after'
                ];
                $migrated = true;
            }
        }
        
        // Save migrated settings
        if ($migrated) {
            update_option(self::OPTION_NAME, $settings, false);
        }
        
        return $settings;
    }

    /**
     * Update plugin settings
     *
     * @param array $settings New settings
     * @return bool
     */
    public function update_settings($settings) {
        $existing = get_option(self::OPTION_NAME, []);
        if (maybe_serialize($existing) === maybe_serialize($settings)) {
            return true;
        }
        return update_option(self::OPTION_NAME, $settings, false) !== false;
    }

    /**
     * Check if we should regenerate files
     *
     * @param int     $post_id Post ID
     * @param WP_Post $post    Post object
     * @return void
     */
    public function maybe_regenerate($post_id, $post) {
        // Skip if this is an autosave or revision
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return;
        }

        // A post type that is never exported needs no work either way.
        $settings = $this->get_settings();
        $post_types = $settings['post_types'] ?? [];
        if (!is_array($post_types) || !in_array($post->post_type, $post_types, true)) {
            return;
        }

        // Publishing, updating, or unpublishing a post refreshes the cached
        // documents immediately. llms-full.txt is rebuilt only when that
        // export is turned on.
        $this->regenerate_post($post);
    }

    /**
     * Refresh the cached llms.txt index for a single post change.
     *
     * @param \WP_Post $post Post object
     * @return bool
     */
    public function regenerate_post($post) {
        $this->build_llms_txt();

        if ($this->is_llms_full_enabled()) {
            $this->generate_llms_full();
        }

        set_transient(self::TRANSIENT_NAME, time(), DAY_IN_SECONDS);

        return true;
    }

    /**
     * Build llms.txt and, when enabled, llms-full.txt into transients.
     *
     * @return bool
     */
    public function generate_all() {
        set_transient(self::TRANSIENT_NAME, time(), DAY_IN_SECONDS);

        $this->build_llms_txt();

        if ($this->is_llms_full_enabled()) {
            $this->generate_llms_full();
        }

        /**
         * Fires after the virtual llms.txt (and llms-full.txt, when enabled)
         * caches have been stored.
         */
        do_action('llmagnet_after_generate');

        return true;
    }

    /**
     * Build the llms.txt body and store it in the virtual-file transient.
     *
     * When another SEO plugin owns /llms.txt, the cached body is cleared so
     * this plugin does not keep serving a competing document.
     *
     * @return string Cached body, or '' when this plugin stands down.
     */
    private function build_llms_txt() {
        if ($this->llms_txt_owned_externally()) {
            delete_transient(Llms_Txt_Endpoints::TRANSIENT_LLMS_TXT);
            return '';
        }

        $llms_txt_content = $this->generate_llms_txt_content();

        if (!mb_check_encoding($llms_txt_content, 'UTF-8')) {
            $detected = mb_detect_encoding($llms_txt_content);
            if (is_string($detected) && '' !== $detected) {
                $llms_txt_content = mb_convert_encoding($llms_txt_content, 'UTF-8', $detected);
            }
        }

        set_transient(Llms_Txt_Endpoints::TRANSIENT_LLMS_TXT, $llms_txt_content, DAY_IN_SECONDS);

        return $llms_txt_content;
    }

    /**
     * Rebuild the virtual llms caches.
     *
     * Kept so existing callers of the old batched entry point keep working.
     * Per-post markdown files are no longer written.
     *
     * @return bool
     */
    public function start_batched_generation() {
        delete_option(self::CURSOR_OPTION);
        wp_clear_scheduled_hook(self::BATCH_EVENT);
        return $this->generate_all();
    }

    /**
     * No-op worker for a leftover batch cron event.
     *
     * @return void
     */
    public function process_generation_batch() {
        delete_option(self::CURSOR_OPTION);
    }

    /**
     * Hard ceiling on the number of posts a single generation run may export
     *
     * @return int
     */
    public function get_max_posts_per_generation() {
        /**
         * Filters the maximum number of posts included in a generation run.
         *
         * Safety valve for very large sites.
         *
         * @param int $max_posts Default 1000.
         */
        $max_posts = (int) apply_filters('llmagnet_max_posts_per_generation', 1000);

        return max(1, $max_posts);
    }

    /**
     * Whether another SEO plugin owns /llms.txt output (F2-style coexistence)
     *
     * @return bool
     */
    public function llms_txt_owned_externally(): bool {
        return class_exists(__NAMESPACE__ . '\\Seo_Plugin_Detector')
            && Seo_Plugin_Detector::owns_llms_txt();
    }

    /**
     * Meta query fragment excluding posts opted out of the llms.txt exports
     * via the `_llmagnet_exclude_from_llms` meta (registered in
     * class-post-meta.php — adoption plan §2.1). Absence of the meta means
     * included, so the common case adds no meta rows.
     *
     * @return array
     */
    public function export_exclude_meta_query(): array {
        return $this->get_exclude_meta_query();
    }

    private function get_exclude_meta_query(): array {
        return [
            'relation' => 'OR',
            [
                'key'     => '_llmagnet_exclude_from_llms',
                'compare' => 'NOT EXISTS',
            ],
            [
                'key'     => '_llmagnet_exclude_from_llms',
                'value'   => '1',
                'compare' => '!=',
            ],
        ];
    }

    /**
     * Whether a post may appear in the public exports
     *
     * Mirrors MCP_Tools::is_post_exposable() plus the per-post opt-out, so
     * llms.txt, llms-full.txt, and the `.md` endpoint agree with the MCP
     * content tools about what is public. The queries above already filter
     * on these rules; this is the per-post gate used when a post arrives
     * directly from save_post.
     *
     * @param \WP_Post $post Post object
     * @return bool
     */
    public function is_post_exportable($post): bool {
        if (!$post instanceof \WP_Post) {
            return false;
        }
        if ('publish' !== $post->post_status) {
            return false;
        }
        // Protected content must never reach a public artifact.
        if ('' !== (string) $post->post_password) {
            return false;
        }
        if ('1' === get_post_meta($post->ID, '_llmagnet_exclude_from_llms', true)) {
            return false;
        }

        if (class_exists(__NAMESPACE__ . '\\Seo_Plugin_Detector')
            && Seo_Plugin_Detector::is_post_noindex((int) $post->ID, $post)) {
            return false;
        }

        $post_types = $this->get_settings()['post_types'] ?? [];
        return is_array($post_types) && in_array($post->post_type, $post_types, true);
    }

    /**
     * Build the structured header block for llms.txt
     *
     * @return string
     */
    private function build_header(): string {
        $settings = $this->get_settings();
        $site_name = get_bloginfo('name');
        $intro = !empty($settings['llms_txt_custom_intro']) 
            ? $settings['llms_txt_custom_intro'] 
            : get_bloginfo('description');
        
        $header = "# " . $site_name . "\n\n";
        $header .= "> " . $intro . "\n\n";
        $header .= "**URL:** " . home_url() . "\n";
        $header .= "**Language:** " . get_locale() . "\n";
        $header .= "**Last Updated:** " . current_time('Y-m-d') . "\n\n";
        
        return $header;
    }

    /**
     * Build a content section for a specific post type
     *
     * @param string $post_type The post type to query
     * @param int    $max       Maximum posts to include
     * @return string
     */
    private function build_section(string $post_type, int $max = 50): string {
        $settings = $this->get_settings();
        $show_excerpts = $settings['llms_txt_show_excerpts'] ?? true;
        $excerpt_words = 30;
        
        $post_type_obj = get_post_type_object($post_type);
        $label = $post_type === 'post' 
            ? 'Blog Posts' 
            : ($post_type_obj ? $post_type_obj->labels->name : ucwords(str_replace('_', ' ', $post_type)));
        
        $query = new \WP_Query([
            'post_type'      => $post_type,
            'post_status'    => 'publish',
            'has_password'   => false,
            'posts_per_page' => $max,
            'orderby'        => 'modified',
            'order'          => 'DESC',
            'meta_query'     => $this->get_exclude_meta_query(),
        ]);
        
        if (!$query->have_posts()) {
            return '';
        }
        
        $output = "## $label\n\n";
        
        foreach ($query->posts as $post) {
            if (!$this->is_post_exportable($post)) {
                continue;
            }

            $title = html_entity_decode(get_the_title($post), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $permalink = get_permalink($post);
            $output .= "- [$title]($permalink)";
            
            if ($show_excerpts) {
                $excerpt = get_the_excerpt($post);
                if (empty($excerpt)) {
                    $excerpt = $post->post_content;
                }
                $excerpt = wp_strip_all_tags($excerpt);
                $excerpt = wp_trim_words($excerpt, $excerpt_words, '...');
                $excerpt = html_entity_decode($excerpt, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $output .= ": " . $excerpt;
            }
            
            $output .= "\n";
        }
        
        return $output . "\n";
    }

    /**
     * Build the WooCommerce products section with optional pricing
     *
     * @param int $max Maximum products to include
     * @return string
     */
    private function build_woocommerce_section(int $max = 50): string {
        $settings = $this->get_settings();
        $show_excerpts = $settings['llms_txt_show_excerpts'] ?? true;
        $show_prices = $settings['llms_txt_show_prices'] ?? true;
        $excerpt_words = 30;
        
        $query = new \WP_Query([
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'has_password'   => false,
            'posts_per_page' => $max,
            'orderby'        => 'modified',
            'order'          => 'DESC',
            'meta_query'     => $this->get_exclude_meta_query(),
        ]);
        
        if (!$query->have_posts()) {
            return '';
        }
        
        $output = "## Products\n\n";
        
        foreach ($query->posts as $post) {
            if (!$this->is_post_exportable($post)) {
                continue;
            }

            $title = html_entity_decode(get_the_title($post), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $permalink = get_permalink($post);
            $output .= "- [$title]($permalink)";
            
            $parts = [];
            
            if ($show_excerpts) {
                $excerpt = get_the_excerpt($post);
                if (empty($excerpt)) {
                    $excerpt = $post->post_content;
                }
                $excerpt = wp_strip_all_tags($excerpt);
                $excerpt = wp_trim_words($excerpt, $excerpt_words, '...');
                $excerpt = html_entity_decode($excerpt, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (!empty($excerpt)) {
                    $parts[] = $excerpt;
                }
            }
            
            if ($show_prices) {
                $price = get_post_meta($post->ID, '_price', true);
                if (!empty($price) && is_numeric($price)) {
                    $currency_symbol = function_exists('get_woocommerce_currency_symbol') 
                        ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                        : '$';
                    $parts[] = "Price: " . $currency_symbol . number_format((float)$price, 2);
                }
            }
            
            if (!empty($parts)) {
                $output .= ": " . implode(' | ', $parts);
            }
            
            $output .= "\n";
        }
        
        return $output . "\n";
    }

    /**
     * Build a legacy flat list (for backward compatibility when group_by_type is disabled)
     *
     * @param array $post_types Post types to include
     * @param int   $max        Maximum items
     * @return string
     */
    private function build_legacy_flat_list(array $post_types, int $max = 50): string {
        $settings = $this->get_settings();
        $show_excerpts = $settings['llms_txt_show_excerpts'] ?? true;
        $excerpt_words = 30;
        
        $output = "## Content\n\n";
        
        $query = new \WP_Query([
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'has_password'   => false,
            'posts_per_page' => $max,
            'orderby'        => 'modified',
            'order'          => 'DESC',
            'meta_query'     => $this->get_exclude_meta_query(),
        ]);
        
        foreach ($query->posts as $post) {
            if (!$this->is_post_exportable($post)) {
                continue;
            }

            $title = html_entity_decode(get_the_title($post), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $permalink = get_permalink($post);
            $output .= "- [$title]($permalink)";
            
            if ($show_excerpts) {
                $excerpt = get_the_excerpt($post);
                if (empty($excerpt)) {
                    $excerpt = $post->post_content;
                }
                $excerpt = wp_strip_all_tags($excerpt);
                $excerpt = wp_trim_words($excerpt, $excerpt_words, '...');
                $excerpt = html_entity_decode($excerpt, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $output .= ": " . $excerpt;
            }
            
            $output .= "\n";
        }
        
        return $output . "\n";
    }

    /**
     * Build the about/contact section
     *
     * @return string
     */
    private function build_about(): string {
        $output = "## About\n\n";
        
        $admin_user = get_users(['role' => 'administrator', 'number' => 1]);
        if (!empty($admin_user)) {
            $display_name = $admin_user[0]->display_name;
            if (!empty($display_name)) {
                $output .= "**Author:** " . esc_html($display_name) . "\n";
            }
        }
        
        $contact_page = get_page_by_path('contact');
        if (!$contact_page) {
            $contact_page = get_page_by_path('contact-us');
        }
        
        if ($contact_page) {
            $contact_url = get_permalink($contact_page);
            $output .= "**Contact:** " . esc_url($contact_url) . "\n";
        }
        
        return $output . "\n";
    }

    /**
     * Generate llms.txt content
     *
     * @return string
     */
    public function generate_llms_txt_content() {
        $settings = $this->get_settings();
        $post_types = $settings['post_types'] ?? ['post', 'page'];
        $max_per_section = $settings['llms_txt_max_per_section'] ?? 50;
        $group_by_type = $settings['llms_txt_group_by_type'] ?? true;
        $show_author = $settings['llms_txt_show_author'] ?? true;
        
        $content = $this->build_header();
        
        if ($group_by_type) {
            foreach ($post_types as $post_type) {
                if ($post_type === 'product' && WooCommerce::is_active()) {
                    $content .= $this->build_woocommerce_section($max_per_section);
                } else {
                    $content .= $this->build_section($post_type, $max_per_section);
                }
            }
        } else {
            $content .= $this->build_legacy_flat_list($post_types, $max_per_section);
        }
        
        $content .= "## Markdown Exports\n\n";
        $markdown_files = $this->get_markdown_files();
        foreach ($markdown_files as $file) {
            $content .= "- " . $file . "\n";
        }
        $content .= "\n";
        
        if ($show_author) {
            $content .= $this->build_about();
        }
        
        // Optional image section. A listener may append markdown; nothing is
        // appended when no listener provides a body.
        if (!empty($settings['include_images'])) {
            $content .= (string) apply_filters(
                'llmagnet_llms_txt_images_section',
                '',
                $post_types,
                $this
            );
        }
        
        return $content;
    }

    /**
     * Permalink `.md` URLs for posts included in the index.
     *
     * Uses Markdown_Endpoints::get_md_url(). When markdown endpoints are off
     * that method returns null and the link is omitted.
     *
     * @return array
     */
    private function get_markdown_files() {
        $files = [];
        $endpoints = new Markdown_Endpoints(null, $this);

        foreach ($this->get_posts_to_export() as $post) {
            $url = $endpoints->get_md_url($post);
            if (is_string($url) && '' !== $url) {
                $files[] = $url;
            }
        }

        return $files;
    }

    /**
     * Get posts to export as Markdown
     *
     * Bounded by the `llmagnet_max_posts_per_generation` ceiling. Ordered by
     * ID so batched runs paginate over a stable set.
     *
     * @param int|null $limit  Maximum posts to return (null = up to the ceiling)
     * @param int      $offset Pagination offset for batched runs
     * @return array
     */
    public function get_posts_to_export($limit = null, $offset = 0) {
        $settings = $this->get_settings();
        
        // Ensure attachments are not included
        $post_types = $settings['post_types'];
        if (is_array($post_types)) {
            $post_types = array_diff($post_types, ['attachment']);
        }
        
        $max_posts = $this->get_max_posts_per_generation();
        if (null === $limit || (int) $limit > $max_posts) {
            $limit = $max_posts;
        }
        
        $args = [
            'post_type' => $post_types,
            'post_status' => 'publish',
            // Password-protected posts are never exported.
            'has_password' => false,
            'posts_per_page' => (int) $limit,
            'offset' => max(0, (int) $offset),
            'orderby' => 'ID',
            'order' => 'ASC',
            // Respect the per-post llms.txt exclude toggle (adoption §2.1)
            'meta_query' => $this->get_exclude_meta_query(),
        ];
        
        // Add date filter if set
        if (!empty($settings['days_to_include']) && $settings['days_to_include'] > 0) {
            $args['date_query'] = [
                'after' => gmdate('Y-m-d', strtotime('-' . $settings['days_to_include'] . ' days')),
            ];
        }
        
        $posts = get_posts($args);

        return array_values(array_filter(
            $posts,
            function ($post) {
                return $this->is_post_exportable($post);
            }
        ));
    }

    /**
     * Whether the web root would need to be writable.
     *
     * llms.txt is served from a transient, so generation does not need a
     * writable root. Existing callers (WP-CLI) keep a true result.
     *
     * @return bool
     */
    public function is_root_writable() {
        return true;
    }

    /**
     * Get last generation timestamp
     *
     * @return int|false
     */
    public function get_last_generated_time() {
        return get_transient(self::TRANSIENT_NAME);
    }
    
    /**
     * Build llms-full.txt and store it in the virtual-file transient.
     *
     * Returns false when the setting is off or the body is empty. It does
     * not fail because a paid module is absent.
     *
     * @return bool
     */
    public function generate_llms_full(): bool {
        if ( ! $this->is_llms_full_enabled() ) {
            delete_transient( Llms_Txt_Endpoints::TRANSIENT_LLMS_FULL_TXT );
            delete_option( 'llmagnet_llms_full_post_count' );
            delete_option( 'llmagnet_llms_full_file_size' );
            delete_option( 'llmagnet_llms_full_size_warning' );
            return false;
        }

        $built   = $this->build_llms_full_content();
        $content = isset( $built['content'] ) ? (string) $built['content'] : '';
        if ( '' === trim( $content ) ) {
            return false;
        }

        if ( ! mb_check_encoding( $content, 'UTF-8' ) ) {
            $detected = mb_detect_encoding( $content );
            if ( is_string( $detected ) && '' !== $detected ) {
                $content = mb_convert_encoding( $content, 'UTF-8', $detected );
            }
        }

        set_transient( Llms_Txt_Endpoints::TRANSIENT_LLMS_FULL_TXT, $content, DAY_IN_SECONDS );

        $post_count = isset( $built['post_count'] ) ? (int) $built['post_count'] : 0;
        $file_size  = strlen( $content );
        update_option( 'llmagnet_llms_full_post_count', $post_count, false );
        update_option( 'llmagnet_llms_full_file_size', $file_size, false );

        if ( $file_size > 5 * 1024 * 1024 ) {
            update_option( 'llmagnet_llms_full_size_warning', round( $file_size / ( 1024 * 1024 ), 1 ), false );
        } else {
            delete_option( 'llmagnet_llms_full_size_warning' );
        }

        return true;
    }

    /**
     * Whether settings ask for llms-full.txt.
     *
     * @return bool
     */
    public function is_llms_full_enabled(): bool {
        return Llms_Full::is_enabled( $this->get_settings() );
    }

    /**
     * Build the llms-full.txt body.
     *
     * @return array{content: string, post_count: int}
     */
    public function build_llms_full_content(): array {
        return Llms_Full::build_content( $this->get_settings() );
    }

    /**
     * llms-full.txt size and counts from the transient or stored options.
     *
     * @return array{exists: bool, size: int, size_formatted: string, post_count: int, warning: float|null}
     */
    public function get_llms_full_info(): array {
        $enabled = $this->is_llms_full_enabled();
        $cached  = get_transient( Llms_Txt_Endpoints::TRANSIENT_LLMS_FULL_TXT );
        $size    = 0;
        $exists  = false;

        if ( $enabled && is_string( $cached ) && '' !== $cached ) {
            $exists = true;
            $size   = strlen( $cached );
        } elseif ( $enabled ) {
            $size   = (int) get_option( 'llmagnet_llms_full_file_size', 0 );
            $exists = $size > 0;
        }

        $warning = get_option( 'llmagnet_llms_full_size_warning', null );
        if ( ! $exists ) {
            $warning = null;
        }

        return [
            'exists'         => $exists,
            'size'           => $exists ? $size : 0,
            'size_formatted' => $this->format_file_size( $exists ? $size : 0 ),
            'post_count'     => $exists ? (int) get_option( 'llmagnet_llms_full_post_count', 0 ) : 0,
            'warning'        => $warning,
        ];
    }

    /**
     * Format bytes to human-readable file size
     *
     * @param int $bytes File size in bytes
     * @return string Formatted size string
     */
    private function format_file_size(int $bytes): string {
        if ($bytes >= 1024 * 1024) {
            return round($bytes / (1024 * 1024), 1) . ' MB';
        } elseif ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }

    /**
     * Count posts that will be exported based on current settings
     *
     * @param array $settings Plugin settings
     * @return int Number of posts to export
     */
    public function count_posts_for_export($settings = null) {
        if (null === $settings) {
            $settings = $this->get_settings();
        }
        
        // Ensure attachments are not included
        $post_types = $settings['post_types'];
        if (is_array($post_types)) {
            $post_types = array_diff($post_types, ['attachment']);
        }
        
        $args = [
            'post_type' => $post_types,
            'post_status' => 'publish',
            'has_password' => false,
            'posts_per_page' => -1,
            'fields' => 'ids', // Only get post IDs for better performance
        ];
        
        // Add date filter if set
        if (!empty($settings['days_to_include']) && $settings['days_to_include'] > 0) {
            $args['date_query'] = [
                'after' => gmdate('Y-m-d', strtotime('-' . $settings['days_to_include'] . ' days')),
            ];
        }
        
        $query = new \WP_Query($args);
        $count = 0;
        foreach ($query->posts as $post) {
            if ($this->is_post_exportable($post)) {
                $count++;
            }
        }
        return $count;
    }
} 