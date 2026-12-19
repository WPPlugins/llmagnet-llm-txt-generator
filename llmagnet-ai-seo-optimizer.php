<?php
/**
 * LLMagnet AI SEO Optimizer
 *
 * @package           LLMagnet_AI_SEO_Optimizer
 * @author            llmagnet
 * @copyright         2025
 * @license           GPL-2.0-or-later
 *
 * Human-readable TypeScript/React source ships in this plugin under src/. See readme.txt → Source code.
 *
 * @wordpress-plugin
 * Plugin Name:       LLMagnet AI SEO Optimizer
 * Plugin URI:        https://llmagnet.com/
 * Description:       Automatically creates and maintains an llms.txt file and associated Markdown files for LLM crawlers.
 * Version:           3.7.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            llmagnet
 * Author URI:        https://llmagnet.com/
 * Text Domain:       llmagnet-llm-txt-generator
 * Domain Path:       /languages
 * License:           GPL v2 or later
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

// Define plugin constants
define('LLMAGNET_AISEO_VERSION', '3.7.1');
define('LLMAGNET_AISEO_PLUGIN_FILE', __FILE__);
define('LLMAGNET_AISEO_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('LLMAGNET_AISEO_PLUGIN_URL', plugin_dir_url(__FILE__));
define('LLMAGNET_AISEO_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Development mode - set to true when developing with Vite
define('LLMAGNET_AISEO_DEV_MODE', false);

// Custom error handling removed for production compliance

/**
 * Unified, debug-gated logger.
 *
 * Writes to the PHP error log only when WP_DEBUG is enabled, so production sites
 * stay quiet. Use this instead of bare error_log() for plugin diagnostics.
 *
 * @param string $message Message to log.
 * @return void
 */
if ( ! function_exists( 'llmagnet_aiseo_debug_log' ) ) {
    function llmagnet_aiseo_debug_log( $message ) {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated behind WP_DEBUG.
            error_log( is_string( $message ) ? $message : wp_json_encode( $message ) );
        }
    }
}

/**
 * Read a scalar query argument without TypeError on array values (PHP 8).
 *
 * @param string $key     Query key.
 * @param string $default Fallback.
 * @return string
 */
function llmagnet_query_arg( $key, $default = '' ) {
    if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return $default;
    }
    return sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) );
}

/**
 * Read a scalar query argument as a sanitize_key() value.
 *
 * @param string $key     Query key.
 * @param string $default Fallback.
 * @return string
 */
function llmagnet_query_key( $key, $default = '' ) {
    if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return $default;
    }
    return sanitize_key( wp_unslash( (string) $_GET[ $key ] ) );
}

/**
 * Boolean sanitizer that treats the string "false" as false.
 *
 * @param mixed $value Raw input.
 * @return bool
 */
function llmagnet_sanitize_bool( $value ) {
    return (bool) rest_sanitize_boolean( $value );
}

/**
 * Positive integer sanitizer. Invalid or zero input uses $default (0 often means "all").
 *
 * @param mixed $value   Raw input.
 * @param int   $default Fallback.
 * @return int
 */
function llmagnet_positive_int( $value, $default ) {
    if ( ! is_numeric( $value ) ) {
        return (int) $default;
    }
    $n = absint( $value );
    return $n > 0 ? $n : (int) $default;
}

/**
 * Allow only http/https URLs (blocks javascript: and data:).
 *
 * @param mixed $url Raw URL.
 * @return string
 */
function llmagnet_http_url( $url ) {
    if ( ! is_string( $url ) || '' === $url ) {
        return '';
    }
    $url = trim( $url );
    if ( preg_match( '#^(javascript|data|vbscript):#i', $url ) ) {
        return '';
    }
    return (string) esc_url_raw( $url, [ 'http', 'https' ] );
}

/**
 * http/https image URL limited to documented remote hosts.
 *
 * @param mixed $url Raw URL.
 * @return string
 */
function llmagnet_allowed_image_url( $url ) {
    $url = llmagnet_http_url( $url );
    if ( '' === $url ) {
        return '';
    }
    $host = wp_parse_url( $url, PHP_URL_HOST );
    if ( ! is_string( $host ) || '' === $host ) {
        return '';
    }
    $host     = strtolower( $host );
    $suffixes = [
        'llmagnet.com',
        'vercel.app',
        'vercel-storage.com',
    ];
    /**
     * Host suffixes allowed for news/promo images.
     *
     * @param string[] $suffixes Host suffixes.
     */
    $suffixes = apply_filters( 'llmagnet_allowed_image_hosts', $suffixes );
    foreach ( $suffixes as $suffix ) {
        $suffix = strtolower( (string) $suffix );
        if ( $host === $suffix || substr( $host, -strlen( '.' . $suffix ) ) === '.' . $suffix ) {
            return $url;
        }
    }
    return '';
}

/**
 * Simple autoloader for plugin classes to avoid using composer
 */
spl_autoload_register(function ($class) {
    // Project-specific namespace prefix
    $prefix = 'LLMagnet_AI_SEO_Optimizer\\';

    // Base directory for the namespace prefix
    $base_dir = LLMAGNET_AISEO_PLUGIN_DIR . 'includes/';

    // Does the class use the namespace prefix?
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        // No, move to the next registered autoloader
        return;
    }

    // Get the relative class name
    $relative_class = substr($class, $len);

    // Replace the namespace prefix with the base directory, replace namespace
    // separators with directory separators, append with .php
    // Add 'class-' prefix and convert to lowercase for WordPress naming convention.
    // Underscores in class names map to hyphens in file names (e.g.
    // Admin_WP_Helper => class-admin-wp-helper.php).
    $file = $base_dir . 'class-' . strtolower(str_replace(['\\', '_'], ['/', '-'], $relative_class)) . '.php';

    // If the file exists, require it
    if (file_exists($file)) {
        require $file;
    } else {
        // Try without lowercase conversion as a fallback
        $file_alt = $base_dir . 'class-' . str_replace('\\', '/', $relative_class) . '.php';
        if (file_exists($file_alt)) {
            require $file_alt;
        } else {
            // File not found - handled silently in production
        }
    }
});

// Check if all required files exist
$required_files = [
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-main.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-generator.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-admin-wp-helper.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-admin.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-cron.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-cli.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-analytics.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-visibility-score.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-lifecycle-helpers.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-secret-store.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-brevo-client.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-filesystem-helper.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-email-state.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-email-log.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-lifecycle-emails.php',
    LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-page-details.php',
];

$missing_files = [];
foreach ($required_files as $file) {
    if (!file_exists($file)) {
        $missing_files[] = $file;
    }
}

if (!empty($missing_files)) {
    if (!function_exists('deactivate_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    
    deactivate_plugins(plugin_basename(__FILE__));
    
    add_action('admin_notices', function() use ($missing_files) {
        echo '<div class="error"><p><strong>LLMagnet AI SEO Optimizer Error:</strong> The following required files are missing:<br>';
        foreach ($missing_files as $file) {
            echo esc_html($file) . '<br>';
        }
        echo 'Please reinstall the plugin.</p></div>';
    });
    
    return; // Stop execution
}

// Include the main plugin class
require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-main.php';

// Initialize the plugin
function llmagnet_ai_seo_init() {
    try {
        $plugin = new LLMagnet_AI_SEO_Optimizer\Main();
        $plugin->init();
    } catch (Exception $e) {
        // Error handled via admin notices and plugin deactivation
        
        if (!function_exists('deactivate_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        
        deactivate_plugins(plugin_basename(__FILE__));
        
        add_action('admin_notices', function() use ($e) {
            echo '<div class="error"><p><strong>LLMagnet AI SEO Optimizer Error:</strong> ' . esc_html($e->getMessage()) . '</p></div>';
        });
    }
}
add_action('init', 'llmagnet_ai_seo_init');

// Textdomain: WP.org language packs auto-load (WP 4.6+); bundled /languages
// translations are loaded via load_plugin_textdomain() in Main::init() (P2-4.4).

/**
 * Send the activating administrator to the plugin screen once.
 *
 * @return void
 */
function llmagnet_aiseo_maybe_activation_redirect() {
    if ( ! get_transient( 'llmagnet_activation_redirect' ) ) {
        return;
    }

    // Ajax and network admin fire first. Leave the transient so the next
    // site-admin page load can still redirect.
    if ( wp_doing_ajax() || is_network_admin() ) {
        return;
    }

    if ( ! current_user_can( 'manage_options' ) ) {
        delete_transient( 'llmagnet_activation_redirect' );
        return;
    }

    $bulk_activation = isset( $_GET['activate-multi'] )
        ? sanitize_text_field( wp_unslash( $_GET['activate-multi'] ) )
        : null;
    if ( null !== $bulk_activation ) {
        delete_transient( 'llmagnet_activation_redirect' );
        return;
    }

    delete_transient( 'llmagnet_activation_redirect' );
    wp_safe_redirect( admin_url( 'admin.php?page=llmagnet-ai-seo-optimizer' ) );
    exit;
}
add_action( 'admin_init', 'llmagnet_aiseo_maybe_activation_redirect' );

// Register activation hook
register_activation_hook(__FILE__, function() {
    try {
        // Create database table for LLM bot visits
        LLMagnet_AI_SEO_Optimizer\Analytics::create_db_table();
        
        // Run migration to add new columns if needed
        LLMagnet_AI_SEO_Optimizer\Analytics::migrate_db_table();
        
        // Create database table for visibility scores
        LLMagnet_AI_SEO_Optimizer\Visibility_Score::create_db_table();
        
        // Activate generator
        LLMagnet_AI_SEO_Optimizer\Generator::activate();
        
        // Schedule daily visibility score calculation
        LLMagnet_AI_SEO_Optimizer\Cron::schedule_event();

        if (!get_option('llmagnet_install_timestamp')) {
            update_option('llmagnet_install_timestamp', time());
        }

        require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-lifecycle-helpers.php';
        require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-secret-store.php';
        require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-brevo-client.php';
        require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-email-state.php';
        require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-email-log.php';
        require_once LLMAGNET_AISEO_PLUGIN_DIR . 'includes/class-lifecycle-emails.php';

        // Lifecycle contact sync runs only after explicit telemetry opt-in.

        set_transient( 'llmagnet_activation_redirect', '1', 30 );
    } catch (Exception $e) {
        wp_die('Error activating LLMagnet AI SEO Optimizer: ' . esc_html($e->getMessage()));
    }
});

// Register deactivation hook
register_deactivation_hook(__FILE__, function() {
    // Clear scheduled cron jobs
    wp_clear_scheduled_hook('llmagnet_weekly_analytics_report');
    
    // Clear all scheduled events from Cron class
    LLMagnet_AI_SEO_Optimizer\Cron::clear_scheduled_event();

    // Pending AI bot visit reports (queued again on the next bot visit after reactivation).
    wp_clear_scheduled_hook('llmagnet_platform_flush');
    
    // Run generator deactivation
    LLMagnet_AI_SEO_Optimizer\Generator::deactivate();
});
