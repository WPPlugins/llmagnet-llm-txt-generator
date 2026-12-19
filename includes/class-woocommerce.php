<?php
/**
 * WooCommerce Integration class
 *
 * Handles WooCommerce detection, hooks, and product tracking
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * WooCommerce detection and product-path helpers.
 *
 * Free uses this for bot-visit exclusion and menu visibility.
 */
class WooCommerce {
    /**
     * Product analytics instance
     *
     * @var Product_Analytics
     */
    private $product_analytics;

    /**
     * Product details instance
     *
     * @var Product_Details
     */
    private $product_details;

    /**
     * Initialize WooCommerce helpers
     *
     * @return void
     */
    public function init() {
        add_action('activated_plugin', [__CLASS__, 'clear_detection_cache']);
        add_action('deactivated_plugin', [__CLASS__, 'clear_detection_cache']);
        add_action('rest_api_init', [$this, 'register_rest_routes']);

        if (!self::is_active()) {
            return;
        }

        add_action('save_post_product', [__CLASS__, 'clear_product_paths_cache']);
        add_action('deleted_post', [__CLASS__, 'maybe_clear_product_paths_cache_on_delete'], 10, 2);
    }

    /**
     * Check if WooCommerce is installed and active
     *
     * @param bool $skip_cache Force fresh detection
     * @return bool
     */
    public static function is_active($skip_cache = false) {
        // Use transient cache for performance (skip in admin for accurate menu display)
        if (!$skip_cache && !is_admin()) {
            $cached = get_transient('llmagnet_woo_active');
            if ($cached !== false) {
                return $cached === 'yes';
            }
        }

        $is_active = false;

        // Check if WooCommerce class exists (most reliable)
        if (class_exists('WooCommerce')) {
            $is_active = true;
        } elseif (class_exists('\WooCommerce')) {
            $is_active = true;
        } elseif (function_exists('WC')) {
            $is_active = true;
        } else {
            // Check active plugins option directly
            $active_plugins = get_option('active_plugins', []);
            $is_active = in_array('woocommerce/woocommerce.php', $active_plugins);
            
            // Also check network plugins for multisite
            if (!$is_active && is_multisite()) {
                $network_plugins = get_site_option('active_sitewide_plugins', []);
                $is_active = isset($network_plugins['woocommerce/woocommerce.php']);
            }
        }

        // Update cache
        set_transient('llmagnet_woo_active', $is_active ? 'yes' : 'no', HOUR_IN_SECONDS);

        return $is_active;
    }

    /**
     * Get WooCommerce version if active
     *
     * @return string|null
     */
    public static function get_version() {
        if (!self::is_active()) {
            return null;
        }

        if (defined('WC_VERSION')) {
            return WC_VERSION;
        }

        if (function_exists('WC') && is_object(WC())) {
            return WC()->version;
        }

        return null;
    }

    /**
     * Clear WooCommerce detection cache
     *
     * @return void
     */
    public static function clear_detection_cache() {
        delete_transient('llmagnet_woo_active');
    }

    /**
     * Clear product paths cache
     *
     * @return void
     */
    public static function clear_product_paths_cache() {
        delete_transient('llmagnet_product_paths');
    }

    /**
     * Clear product paths cache when a product is deleted
     *
     * @param int           $post_id Deleted post ID
     * @param \WP_Post|null $post    Deleted post object (WP 5.5+)
     * @return void
     */
    public static function maybe_clear_product_paths_cache_on_delete($post_id, $post = null) {
        // Only invalidate for products; clear defensively when type is unknown.
        if (!($post instanceof \WP_Post) || 'product' === $post->post_type) {
            self::clear_product_paths_cache();
        }
    }

    /**
     * Get all product paths (cached)
     *
     * @return array
     */
    public static function get_product_paths() {
        if (!self::is_active()) {
            return [];
        }

        $paths = get_transient('llmagnet_product_paths');
        if ($paths !== false) {
            return $paths;
        }

        $products = get_posts([
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
        ]);

        $paths = [];
        foreach ($products as $product_id) {
            $permalink = get_permalink($product_id);
            $path = str_replace(home_url(), '', $permalink);
            $paths[] = strtok($path, '?');
        }

        // Long-lived cache: invalidated by save_post_product / deleted_post,
        // the week-long expiry is only a safety net.
        set_transient('llmagnet_product_paths', $paths, WEEK_IN_SECONDS);

        return $paths;
    }

    /**
     * Check if a URL path is a product page
     *
     * @param string $page_path URL path
     * @return bool|int False or product ID
     */
    public static function is_product_page($page_path) {
        if (!self::is_active()) {
            return false;
        }

        // Normalize path
        $clean_path = strtok($page_path, '?');
        $post_id = url_to_postid(home_url($clean_path));

        if ($post_id > 0 && get_post_type($post_id) === 'product') {
            return $post_id;
        }

        return false;
    }

    /**
     * Get product count
     *
     * @return int
     */
    public static function get_product_count() {
        if (!self::is_active()) {
            return 0;
        }

        $count = wp_count_posts('product');
        return isset($count->publish) ? (int) $count->publish : 0;
    }

    /**
     * Get WooCommerce currency
     *
     * @return string
     */
    public static function get_currency() {
        if (!self::is_active() || !function_exists('get_woocommerce_currency')) {
            return 'USD';
        }
        return get_woocommerce_currency();
    }

    /**
     * Get WooCommerce currency symbol
     *
     * @return string
     */
    public static function get_currency_symbol() {
        if (!self::is_active() || !function_exists('get_woocommerce_currency_symbol')) {
            return '$';
        }
        return get_woocommerce_currency_symbol();
    }

    /**
     * Register REST API routes
     *
     * @return void
     */
    public function register_rest_routes() {
        // Product analytics and details routes register when those classes are loaded.
        if (class_exists(__NAMESPACE__ . '\\Product_Analytics')) {
            $this->product_analytics = new Product_Analytics();
            $this->product_analytics->register_rest_routes();
        }

        if (class_exists(__NAMESPACE__ . '\\Product_Details')) {
            $this->product_details = new Product_Details();
            $this->product_details->register_rest_routes();
        }
    }

    /**
     * Get WooCommerce data for localized script
     *
     * @return array
     */
    public static function get_localized_data() {
        return [
            'active' => self::is_active(),
            'version' => self::get_version(),
            'product_count' => self::get_product_count(),
            'currency' => self::get_currency(),
            'currency_symbol' => self::get_currency_symbol(),
        ];
    }
}
