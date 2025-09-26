<?php
/**
 * Generator class
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

/**
 * Generator class for creating and updating llms.txt and Markdown files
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

        // Create initial files
        $generator = new self();
        $generator->generate_all();

        // Store default settings if not already set
        if (!get_option(self::OPTION_NAME)) {
            update_option(self::OPTION_NAME, $generator->default_settings);
        }
    }

    /**
     * Plugin deactivation
     *
     * @return void
     */
    public static function deactivate() {
        // Clear scheduled hook
        wp_clear_scheduled_hook('llmagnet_ai_seo_daily_event');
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
            update_option(self::OPTION_NAME, $settings);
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
        return update_option(self::OPTION_NAME, $settings);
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

        // Skip if post is not published
        if ('publish' !== $post->post_status) {
            return;
        }

        // Check if post type is included in settings
        $settings = $this->get_settings();
        if (!in_array($post->post_type, $settings['post_types'], true)) {
            return;
        }

        // Regenerating files for post
        
        // Regenerate files immediately without checking the cooldown period
        $this->generate_all();
    }

    /**
     * Generate all files
     *
     * @return bool
     */
    public function generate_all() {
        // Starting file generation
        
        // Set transient to track last generation time (for informational purposes only)
        set_transient(self::TRANSIENT_NAME, time(), DAY_IN_SECONDS);

        // Initialize WordPress filesystem
        global $wp_filesystem;
        if (!$this->init_filesystem()) {
            return false;
        }

        // Create llms-docs directory if it doesn't exist
        $this->create_llms_docs_directory();

        // Generate llms.txt file
        $llms_txt_content = $this->generate_llms_txt_content();
        
        // Ensure content is properly encoded as UTF-8
        if (!mb_check_encoding($llms_txt_content, 'UTF-8')) {
            $llms_txt_content = mb_convert_encoding($llms_txt_content, 'UTF-8', mb_detect_encoding($llms_txt_content));
        }
        
        // Add UTF-8 BOM to ensure file is recognized as UTF-8
        $llms_txt_content = "\xEF\xBB\xBF" . $llms_txt_content;
        
        $llms_txt_path = $this->get_root_path() . 'llms.txt';
        $result = $wp_filesystem->put_contents($llms_txt_path, $llms_txt_content, FS_CHMOD_FILE);
        
        if (false === $result) {
            return false;
        }

        // Generate Markdown files
        $this->generate_markdown_files();
        
        return true;
    }

    /**
     * Initialize WordPress filesystem
     *
     * @return bool
     */
    private function init_filesystem() {
        global $wp_filesystem;

        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        // Initialize the WP filesystem
        if (false === ($credentials = request_filesystem_credentials('', '', false, false, null))) {
            return false;
        }

        if (!WP_Filesystem($credentials)) {
            request_filesystem_credentials('', '', true, false, null);
            return false;
        }

        return true;
    }

    /**
     * Get WordPress root path
     *
     * @return string
     */
    public function get_root_path() {
        return trailingslashit(ABSPATH);
    }

    /**
     * Create llms-docs directory and .htaccess file
     *
     * @return bool
     */
    private function create_llms_docs_directory() {
        global $wp_filesystem;

        $docs_dir = $this->get_root_path() . 'llms-docs';
        
        // Create directory if it doesn't exist
        if (!$wp_filesystem->exists($docs_dir)) {
            $wp_filesystem->mkdir($docs_dir, FS_CHMOD_DIR);
        }

        // Create .htaccess file to allow crawling
        $htaccess_content = "# Allow LLM crawlers to access this directory\n";
        $htaccess_content .= "<IfModule mod_rewrite.c>\n";
        $htaccess_content .= "RewriteEngine On\n";
        $htaccess_content .= "RewriteRule .* - [L]\n";
        $htaccess_content .= "</IfModule>\n";

        $wp_filesystem->put_contents($docs_dir . '/.htaccess', $htaccess_content, FS_CHMOD_FILE);

        return true;
    }

    /**
     * Generate llms.txt content
     *
     * @return string
     */
    private function generate_llms_txt_content() {
        $site_title = get_bloginfo('name');
        $site_tagline = get_bloginfo('description');
        
        $content = "# What this site is about\n";
        $content .= "*Title:* {$site_title}\n";
        $content .= "*Tagline:* {$site_tagline}\n\n";
        
        // Add key sections
        $content .= "# Key sections\n";
        
        // Add home page
        $content .= "- /   — " . get_bloginfo('name') . "\n";
        
        // Add blog page if exists
        $blog_page_id = get_option('page_for_posts');
        if ($blog_page_id) {
            $blog_page = get_post($blog_page_id);
            $content .= "- " . str_replace(home_url(), '', get_permalink($blog_page_id)) . "   — " . $blog_page->post_title . "\n";
        }
        
        // Get settings to determine which post types to include
        $settings = $this->get_settings();
        $post_types = $settings['post_types'];
        
        // Add important pages and posts from all selected post types
        $added_items = 0;
        $max_items = 15; // Increase the limit to accommodate more content types
        
        // First add top-level pages (for backward compatibility)
        $pages = get_pages([
            'sort_column' => 'menu_order',
            'parent' => 0,
        ]);
        
        foreach ($pages as $page) {
            if ($added_items >= $max_items) {
                break;
            }
            
            if ($page->ID != $blog_page_id && $page->post_parent == 0) {
                $content .= "- " . str_replace(home_url(), '', get_permalink($page->ID)) . "   - " . $page->post_title . "\n";
                $added_items++;
            }
        }
        
        // Now add posts from each selected post type (except 'page' which we already handled)
        foreach ($post_types as $post_type) {
            if ($post_type === 'page') {
                continue; // Skip pages as we've already added them
            }
            
            // Get post type object to display its label
            $post_type_obj = get_post_type_object($post_type);
            if (!$post_type_obj) {
                continue;
            }
            
            // Add post type header
            $content .= "\n## " . $post_type_obj->labels->name . "\n";
            
            // Get recent posts of this type
            $posts = get_posts([
                'post_type' => $post_type,
                'posts_per_page' => 5,
                'orderby' => 'date',
                'order' => 'DESC',
            ]);
            
            if (empty($posts)) {
                $content .= "- No published content\n";
                continue;
            }
            
            foreach ($posts as $post) {
                if ($added_items >= $max_items) {
                    break 2; // Break out of both loops if we've reached the limit
                }
                
                $content .= "- " . str_replace(home_url(), '', get_permalink($post->ID)) . "   - " . $post->post_title . "\n";
                $added_items++;
            }
        }
        
        $content .= "\n# Markdown exports (clean text)\n";
        
        // Get exported Markdown files
        $markdown_files = $this->get_markdown_files();
        foreach ($markdown_files as $file) {
            $content .= "- " . $file . "\n";
        }
        
        // Check if we should include post images (premium feature)
        $settings = $this->get_settings();
        $include_images = !empty($settings['include_images']);
        
        // Only include images if this is a premium user and the setting is enabled
        if ($include_images && $this->is_premium_user()) {
            $content .= "\n# Post Images\n";
            $content .= "# These images are used in the posts on this site\n";
            
            // Track the number of images we've added and images without alt text
            $image_count = 0;
            $images_without_alt = [];
            
            // Get all posts from selected post types
            foreach ($post_types as $post_type) {
                // First, get posts with featured images
                $posts_with_featured_images = get_posts([
                    'post_type' => $post_type,
                    'posts_per_page' => -1,
                    'meta_query' => [
                        [
                            'key' => '_thumbnail_id', // Featured image
                            'compare' => 'EXISTS',
                        ],
                    ],
                ]);
                
                // Process featured images
                foreach ($posts_with_featured_images as $post) {
                    $thumbnail_id = get_post_thumbnail_id($post->ID);
                    if ($thumbnail_id) {
                        $image_url = $this->get_absolute_image_url($thumbnail_id);
                        $image_alt = get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true);
                        $image_caption = wp_get_attachment_caption($thumbnail_id);
                        $image_description = !empty($image_caption) ? $image_caption : (!empty($image_alt) ? $image_alt : $post->post_title);
                        
                        if ($image_url) {
                            $content .= "\n## Featured Image: " . $post->post_title . "\n";
                            $content .= "image: " . $image_url . "\n";
                            $content .= "post: " . str_replace(home_url(), '', get_permalink($post->ID)) . "\n";
                            $content .= "description: " . $image_description . "\n";
                            $image_count++;
                            
                            // Track if this image has no alt text
                            if (empty($image_alt)) {
                                $images_without_alt[] = [
                                    'id' => $thumbnail_id,
                                    'url' => $image_url,
                                    'type' => 'featured',
                                    'post_id' => $post->ID,
                                    'post_title' => $post->post_title,
                                    'preview_url' => wp_get_attachment_image_url($thumbnail_id, 'thumbnail')
                                ];
                            }
                        }
                    }
                }
                
                // Now get all posts to extract content images
                $all_posts = get_posts([
                    'post_type' => $post_type,
                    'posts_per_page' => -1,
                    'post_status' => 'publish',
                ]);
                
                // Process content images
                foreach ($all_posts as $post) {
                    $post_content = $post->post_content;
                    if (!empty($post_content)) {
                        // Extract image URLs using regex (more compatible than DOMDocument)
                        if (preg_match_all('/<img[^>]+src=([\'"])(?<src>.+?)\\1[^>]*>/i', $post_content, $matches)) {
                            foreach ($matches['src'] as $index => $src) {
                                // Get alt text if available
                                $alt = '';
                                if (preg_match('/alt=([\'"])([^\'"]*?)\\1/i', $matches[0][$index], $alt_matches)) {
                                    $alt = $alt_matches[2];
                                }
                                
                                // Skip data URLs or empty sources
                                if (empty($src) || strpos($src, 'data:') === 0) {
                                    continue;
                                }
                                
                                // Make sure URL is absolute
                                if (strpos($src, 'http') !== 0) {
                                    if (strpos($src, '//') === 0) {
                                        $src = 'https:' . $src;
                                    } else {
                                        $src = site_url($src);
                                    }
                                }
                                
                                // Prefer existing alt; if empty, try media-library alt/caption via attachment ID from URL
                                $attachment_id = $this->get_attachment_id_from_url($src) ?: 0;
                                $library_alt = '';
                                if (empty($alt) && $attachment_id) {
                                    $caption = wp_get_attachment_caption($attachment_id);
                                    $stored_alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                                    $library_alt = !empty($caption) ? $caption : $stored_alt;
                                }

                                $final_description = !empty($alt) ? $alt : (!empty($library_alt) ? $library_alt : $post->post_title);

                                $content .= "\n## Content Image: " . $post->post_title . "\n";
                                $content .= "image: " . $src . "\n";
                                $content .= "post: " . str_replace(home_url(), '', get_permalink($post->ID)) . "\n";
                                $content .= "description: " . $final_description . "\n";
                                $image_count++;

                                // Only track as missing alt when both tag alt and media-library alt are empty
                                if (empty($alt) && empty($library_alt)) {
                                    $images_without_alt[] = [
                                        'id' => $attachment_id ?: 0,
                                        'url' => $src,
                                        'type' => 'content',
                                        'post_id' => $post->ID,
                                        'post_title' => $post->post_title,
                                        'preview_url' => $attachment_id ? wp_get_attachment_image_url($attachment_id, 'thumbnail') : $src
                                    ];
                                }
                            }
                        }
                    }
                    
                    // Check for gallery shortcodes
                    if (preg_match_all('/\[gallery[^\]]*ids=([\'"])(?<ids>[0-9,]+)\\1[^\]]*\]/i', $post_content, $matches)) {
                        foreach ($matches['ids'] as $ids_str) {
                            $ids = explode(',', $ids_str);
                            foreach ($ids as $attachment_id) {
                                $image_url = $this->get_absolute_image_url($attachment_id);
                                $image_alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                                $image_caption = wp_get_attachment_caption($attachment_id);
                                $image_description = !empty($image_caption) ? $image_caption : (!empty($image_alt) ? $image_alt : $post->post_title);
                                
                                if ($image_url) {
                                    $content .= "\n## Gallery Image: " . $post->post_title . "\n";
                                    $content .= "image: " . $image_url . "\n";
                                    $content .= "post: " . str_replace(home_url(), '', get_permalink($post->ID)) . "\n";
                                    $content .= "description: " . $image_description . "\n";
                                    $image_count++;
                                    
                                    // Track if this image has no alt text
                                    if (empty($image_alt)) {
                                        $images_without_alt[] = [
                                            'id' => $attachment_id,
                                            'url' => $image_url,
                                            'type' => 'gallery',
                                            'post_id' => $post->ID,
                                            'post_title' => $post->post_title,
                                            'preview_url' => wp_get_attachment_image_url($attachment_id, 'thumbnail')
                                        ];
                                    }
                                }
                            }
                        }
                    }
                    
                    // Check for Gutenberg blocks if the function exists (WP 5.0+)
                    if (function_exists('has_blocks') && function_exists('parse_blocks') && has_blocks($post->post_content)) {
                        $blocks = parse_blocks($post->post_content);
                        foreach ($blocks as $block) {
                            if (isset($block['blockName']) && $block['blockName'] === 'core/gallery' && !empty($block['attrs']['ids'])) {
                                foreach ($block['attrs']['ids'] as $attachment_id) {
                                    $image_url = $this->get_absolute_image_url($attachment_id);
                                    $image_alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                                    $image_caption = wp_get_attachment_caption($attachment_id);
                                    $image_description = !empty($image_caption) ? $image_caption : (!empty($image_alt) ? $image_alt : $post->post_title);
                                    
                                    if ($image_url) {
                                        $content .= "\n## Gallery Image: " . $post->post_title . "\n";
                                        $content .= "image: " . $image_url . "\n";
                                        $content .= "post: " . str_replace(home_url(), '', get_permalink($post->ID)) . "\n";
                                        $content .= "description: " . $image_description . "\n";
                                        $image_count++;
                                        
                                        // Track if this image has no alt text
                                        if (empty($image_alt)) {
                                            $images_without_alt[] = [
                                                'id' => $attachment_id,
                                                'url' => $image_url,
                                                'type' => 'gutenberg-gallery',
                                                'post_id' => $post->ID,
                                                'post_title' => $post->post_title,
                                                'preview_url' => wp_get_attachment_image_url($attachment_id, 'thumbnail')
                                            ];
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
            
            // Store the image count for display in the dashboard
            update_option('llmagnet_ai_seo_optimizer_image_count', $image_count);
            
            // Store images without alt text
            update_option('llmagnet_ai_seo_optimizer_images_without_alt', $images_without_alt);
        }
        
        return $content;
    }

    /**
     * Check if current user has premium access
     * 
     * @return bool True if premium user, false otherwise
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
     * Get attachment ID from URL
     *
     * @param string $url The URL to the image
     * @return int|false Attachment ID or false if not found
     */
    private function get_attachment_id_from_url($url) {
        global $wpdb;
        
        if (empty($url)) {
            return false;
        }
        
        // Normalize URL: remove query string
        $original_url = $url;
        $url = preg_replace('/\?.*/', '', $url);
        
        // 1) Try core helper first
        if (function_exists('attachment_url_to_postid')) {
            $id = attachment_url_to_postid($url);
            if (!empty($id)) {
                return (int) $id;
            }
        }
        
        // 2) Handle resized filenames like -1024x850.png → .png
        $url_without_size = preg_replace('/-\d+x\d+(\.[a-zA-Z0-9]+)$/', '$1', $url);
        if ($url_without_size !== $url && function_exists('attachment_url_to_postid')) {
            $id = attachment_url_to_postid($url_without_size);
            if (!empty($id)) {
                return (int) $id;
            }
        }
        
        // Extract filename(s)
        $parsed = parse_url($url);
        if (!isset($parsed['path'])) {
            return false;
        }
        $filename = basename($parsed['path']);
        $filename_no_size = basename(parse_url($url_without_size, PHP_URL_PATH));
        
        // Helper to query by filename against common locations
        $query_by_filename = function (string $name) use ($wpdb) {
            // _wp_attached_file meta
            $id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s LIMIT 1",
                '%' . $name
            ));
            if (!empty($id)) return $id;
            
            // posts.guid
            $id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND guid LIKE %s LIMIT 1",
                '%' . $name
            ));
            if (!empty($id)) return $id;
            
            // _wp_attachment_metadata scan (expensive but robust)
            $rows = $wpdb->get_results(
                "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attachment_metadata'",
                ARRAY_A
            );
            if (!empty($rows)) {
                foreach ($rows as $row) {
                    $meta = maybe_unserialize($row['meta_value']);
                    if (is_array($meta)) {
                        if (!empty($meta['file']) && strpos($meta['file'], $name) !== false) {
                            return (int) $row['post_id'];
                        }
                        if (!empty($meta['sizes']) && is_array($meta['sizes'])) {
                            foreach ($meta['sizes'] as $size) {
                                if (!empty($size['file']) && $size['file'] === $name) {
                                    return (int) $row['post_id'];
                                }
                            }
                        }
                    }
                }
            }
            return 0;
        };
        
        // 3) Try by exact filename
        $id = $query_by_filename($filename);
        if (!empty($id)) return $id;
        
        // 4) Try by filename without size suffix
        if ($filename_no_size !== $filename) {
            $id = $query_by_filename($filename_no_size);
            if (!empty($id)) return $id;
        }
        
        // Not found
        return false;
    }
    
    /**
     * Get absolute URL for attachment with proper domain
     *
     * @param mixed $input WordPress attachment ID or URL string
     * @return string|false Absolute URL or false if not found
     */
    private function get_absolute_image_url($input) {
        $image_url = '';
        $site_url = get_site_url();
        $upload_dir = wp_get_upload_dir();
        
        // Handle different input types
        if (is_numeric($input)) {
            // Input is an attachment ID
            $image_url = wp_get_attachment_url($input);
        
        if (!$image_url) {
            return false;
        }
        
            // Check if the image URL contains a local development domain
            if (preg_match('/plugin-driver\.local|localhost|127\.0\.0\.1|\.local|test|dev\./', $image_url)) {
                // Get the file path relative to uploads directory
                $file_path = get_attached_file($input);
                if ($file_path) {
                    // Get relative path from uploads directory
                    $relative_path = str_replace($upload_dir['basedir'], '', $file_path);
                    // Construct proper URL with real domain
                    $image_url = $upload_dir['baseurl'] . $relative_path;
                    
                    // Ensure we're using the correct site URL for baseurl
                    if (preg_match('/plugin-driver\.local|localhost|127\.0\.0\.1|\.local|test|dev\./', $upload_dir['baseurl'])) {
                        $parsed_baseurl = parse_url($upload_dir['baseurl']);
                        if ($parsed_baseurl && isset($parsed_baseurl['path'])) {
                            $image_url = $site_url . $parsed_baseurl['path'] . $relative_path;
                        }
                    }
                }
            }
        } else if (is_string($input)) {
            // Input is a URL string
            $image_url = $input;
        } else {
            return false;
        }
        
        // Handle protocol-relative URLs (//example.com/image.jpg)
        if (strpos($image_url, '//') === 0) {
            $image_url = 'https:' . $image_url;
        }
        
        // Handle absolute URLs
        if (preg_match('/^https?:\/\//', $image_url)) {
            // Check for common CDN domains and replace with site URL if needed
            $cdn_patterns = [
                '/wp-content\/uploads/',
                '/wp-includes/',
                '/wp-content\/themes/',
                '/wp-content\/plugins/'
            ];
            
            foreach ($cdn_patterns as $pattern) {
                if (preg_match($pattern, $image_url)) {
                    $parsed_url = parse_url($image_url);
                    $path = isset($parsed_url['path']) ? $parsed_url['path'] : '';
                    
                    // Extract the path after wp-content
                    if (preg_match('/(\/wp-content\/.*)/', $path, $matches)) {
                        $wp_content_path = $matches[1];
                        // Replace the domain with the site URL
                        $image_url = rtrim($site_url, '/') . $wp_content_path;
                    }
                }
            }
            
            return $image_url;
        }
        
        // Handle relative URLs
        if (strpos($image_url, '/') === 0) {
            // Absolute path relative to domain root
            return rtrim($site_url, '/') . $image_url;
        } else {
            // Relative path
        return rtrim($site_url, '/') . '/' . ltrim($image_url, '/');
        }
    }

    /**
     * Get list of Markdown files
     *
     * @return array
     */
    private function get_markdown_files() {
        $files = [];
        $site_url = trailingslashit(get_site_url());
        $docs_url = $site_url . 'llms-docs/';
        
        // Get posts to export
        $posts = $this->get_posts_to_export();
        
        foreach ($posts as $post) {
            $slug = sanitize_title($post->post_name);
            $files[] = $docs_url . $slug . '.md';
        }
        
        return $files;
    }

    /**
     * Get posts to export as Markdown
     *
     * @return array
     */
    public function get_posts_to_export() {
        $settings = $this->get_settings();
        
        // Ensure attachments are not included
        $post_types = $settings['post_types'];
        if (is_array($post_types)) {
            $post_types = array_diff($post_types, ['attachment']);
        }
        
        $args = [
            'post_type' => $post_types,
            'post_status' => 'publish',
            'posts_per_page' => -1,
        ];
        
        // Add date filter if set
        if (!empty($settings['days_to_include']) && $settings['days_to_include'] > 0) {
            $args['date_query'] = [
                'after' => gmdate('Y-m-d', strtotime('-' . $settings['days_to_include'] . ' days')),
            ];
        }
        
        return get_posts($args);
    }

    /**
     * Generate Markdown files for posts
     *
     * @return bool
     */
    private function generate_markdown_files() {
        global $wp_filesystem;
        
        // Get posts to export
        $posts = $this->get_posts_to_export();
        $settings = $this->get_settings();
        $docs_dir = $this->get_root_path() . 'llms-docs/';
        
        // Clear existing files
        $existing_files = glob($docs_dir . '*.md');
        foreach ($existing_files as $file) {
            $wp_filesystem->delete($file);
        }
        
        // Generate new files
        foreach ($posts as $post) {
            $slug = sanitize_title($post->post_name);
            $filename = $docs_dir . $slug . '.md';
            
            // Generate Markdown content
            $content = "# {$post->post_title}\n\n";
            
            // Add post meta
            $content .= "*Published:* " . get_the_date('F j, Y', $post->ID) . "\n";
            $content .= "*URL:* " . get_permalink($post->ID) . "\n\n";
            
            // Add content
            if ($settings['full_content']) {
                $post_content = $post->post_content;
            } else {
                $post_content = $post->post_excerpt ?: wp_trim_words($post->post_content, 55, '...');
            }
            
            // Convert to Markdown
            $content .= $this->html_to_markdown($post_content);
            
            // Ensure content is properly encoded as UTF-8
            if (!mb_check_encoding($content, 'UTF-8')) {
                $content = mb_convert_encoding($content, 'UTF-8', mb_detect_encoding($content));
            }
            
            // Add UTF-8 BOM to ensure file is recognized as UTF-8
            $content = "\xEF\xBB\xBF" . $content;
            
            // Write to file
            $wp_filesystem->put_contents($filename, $content, FS_CHMOD_FILE);
        }
        
        return true;
    }

    /**
     * Convert HTML to Markdown
     *
     * @param string $content HTML content
     * @return string
     */
    private function html_to_markdown($content) {
        // Check if Parsedown exists
        if (class_exists('Parsedown')) {
            // We can't use Parsedown directly for HTML to Markdown conversion
            // This is a simplified conversion
        }
        
        // Simple HTML to Markdown conversion
        $content = $this->simple_html_to_markdown($content);
        
        return $content;
    }

    /**
     * Simple HTML to Markdown conversion
     *
     * @param string $content HTML content
     * @return string
     */
    private function simple_html_to_markdown($content) {
        // Process shortcodes
        $content = do_shortcode($content);
        
        // Strip HTML comments
        $content = preg_replace('/<!--(.|\s)*?-->/', '', $content);
        
        // Fix common special characters issues
        $character_replacements = [
            '&mdash;' => '--', // Em dash
            '&ndash;' => '-', // En dash
            '&rsquo;' => "'", // Right single quote
            '&lsquo;' => "'", // Left single quote
            '&rdquo;' => "\"", // Right double quote
            '&ldquo;' => "\"", // Left double quote
            '&hellip;' => '...', // Ellipsis
            '&bull;' => '*', // Bullet
            '&amp;' => '&', // Ampersand
            '&nbsp;' => ' ', // Non-breaking space
            '&gt;' => '>', // Greater than
            '&lt;' => '<', // Less than
            '&copy;' => '(c)', // Copyright
            '&reg;' => '(r)', // Registered trademark
            '&trade;' => '(tm)', // Trademark
            '&euro;' => 'EUR', // Euro
            '&pound;' => 'GBP', // Pound
            '&yen;' => 'JPY', // Yen
            '&cent;' => 'c', // Cent
            '&#8217;' => "'", // Curly single quote (numeric)
            '&#8211;' => '-', // En dash (numeric)
            '&#8212;' => '--', // Em dash (numeric)
            '&#8230;' => '...', // Ellipsis (numeric)
        ];
        
        // Replace HTML entities with UTF-8 characters
        $content = str_replace(array_keys($character_replacements), array_values($character_replacements), $content);
        
        // Convert headings
        $content = preg_replace('/<h1[^>]*>(.*?)<\/h1>/i', '# $1', $content);
        $content = preg_replace('/<h2[^>]*>(.*?)<\/h2>/i', '## $1', $content);
        $content = preg_replace('/<h3[^>]*>(.*?)<\/h3>/i', '### $1', $content);
        $content = preg_replace('/<h4[^>]*>(.*?)<\/h4>/i', '#### $1', $content);
        $content = preg_replace('/<h5[^>]*>(.*?)<\/h5>/i', '##### $1', $content);
        $content = preg_replace('/<h6[^>]*>(.*?)<\/h6>/i', '###### $1', $content);
        
        // Convert bold and italic
        $content = preg_replace('/<strong[^>]*>(.*?)<\/strong>/i', '**$1**', $content);
        $content = preg_replace('/<b[^>]*>(.*?)<\/b>/i', '**$1**', $content);
        $content = preg_replace('/<em[^>]*>(.*?)<\/em>/i', '*$1*', $content);
        $content = preg_replace('/<i[^>]*>(.*?)<\/i>/i', '*$1*', $content);
        
        // Convert links
        $content = preg_replace('/<a[^>]*href=["\'](.*?)["\'][^>]*>(.*?)<\/a>/i', '[$2]($1)', $content);
        
        // Convert lists
        $content = preg_replace('/<ul[^>]*>(.*?)<\/ul>/is', '$1', $content);
        $content = preg_replace('/<ol[^>]*>(.*?)<\/ol>/is', '$1', $content);
        $content = preg_replace('/<li[^>]*>(.*?)<\/li>/i', '- $1', $content);
        
        // Convert paragraphs and line breaks
        $content = preg_replace('/<p[^>]*>(.*?)<\/p>/i', "$1\n\n", $content);
        $content = preg_replace('/<br[^>]*>/i', "\n", $content);
        
        // Strip remaining HTML tags
        $content = wp_strip_all_tags($content);
        
        // Decode any remaining HTML entities
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        // Clean up whitespace
        $content = preg_replace('/\n\s+\n/', "\n\n", $content);
        $content = preg_replace('/\n{3,}/', "\n\n", $content);
        
        return trim($content);
    }

    /**
     * Check if WordPress root directory is writable
     *
     * @return bool
     */
    public function is_root_writable() {
        global $wp_filesystem;
        
        if (!$this->init_filesystem()) {
            return false;
        }
        
        return $wp_filesystem->is_writable($this->get_root_path());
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
        return $query->found_posts;
    }
} 