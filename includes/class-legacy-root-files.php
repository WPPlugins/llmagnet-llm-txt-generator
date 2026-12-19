<?php
/**
 * One-shot removal of root files older versions wrote.
 *
 * This is the only intentional web-root touch in the plugin, and only to
 * delete llms.txt, llms-full.txt, and llms-docs/ that this plugin created.
 * Current versions serve those documents from transients and never write
 * the site root. A file this plugin did not create is left in place.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Deletes legacy root llms artifacts once, after an upgrade from < 3.6.0.
 */
class Legacy_Root_Files {

    /**
     * Option recording which root files this plugin wrote (pre-3.6.0).
     */
    const ROOT_FILES_OPTION = 'llmagnet_root_llms_files';

    /**
     * Set after this plugin has decided whether a pre-3.6.0 root cleanup
     * is required. Captured before Upgrade_Notice overwrites the stored
     * version, including on requests that cannot delete files.
     */
    const NEEDED_OPTION = 'llmagnet_legacy_root_cleanup_needed';

    /**
     * Set after the one-shot cleanup has finished (or was skipped).
     */
    const DONE_OPTION = 'llmagnet_legacy_root_cleanup_done';

    /**
     * Installed-version option written by Upgrade_Notice.
     */
    const INSTALLED_VERSION_OPTION = 'llmagnet_aiseo_installed_version';

    /**
     * Versions older than this may have written the web root.
     */
    const CLEANUP_BEFORE = '3.6.0';

    /**
     * Root children this cleanup is allowed to remove.
     *
     * @var string[]
     */
    const ALLOWED = [ 'llms.txt', 'llms-full.txt', 'llms-docs' ];

    /**
     * Register the one-shot admin hook.
     *
     * Priority 1 runs before Upgrade_Notice::sync_installed_version()
     * (admin_init priority 5), which replaces the stored version with the
     * current release. Cleanup has to see the pre-upgrade version.
     *
     * @return void
     */
    public static function init(): void {
        add_action( 'admin_init', [ __CLASS__, 'maybe_cleanup' ], 1 );
    }

    /**
     * Delete owned legacy root files once.
     *
     * Fresh installs (empty version option) delete nothing. Upgrades that
     * are already at 3.6.0 or newer delete nothing. Both cases are marked
     * done so this does not run again.
     *
     * @return void
     */
    public static function maybe_cleanup(): void {
        if ( get_option( self::DONE_OPTION ) ) {
            return;
        }

        $stored = get_option( self::INSTALLED_VERSION_OPTION, '' );
        $needed = get_option( self::NEEDED_OPTION, null );
        if ( null === $needed ) {
            $should = is_string( $stored ) && '' !== $stored && version_compare( $stored, self::CLEANUP_BEFORE, '<' );
            update_option( self::NEEDED_OPTION, $should ? 1 : 0, false );
            $needed = $should ? 1 : 0;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( ! $needed ) {
            update_option( self::DONE_OPTION, 1, false );
            return;
        }

        if ( ! self::init_filesystem() ) {
            return;
        }

        global $wp_filesystem;

        self::delete_file_if_ours( $wp_filesystem, 'llms.txt' );
        self::delete_file_if_ours( $wp_filesystem, 'llms-full.txt' );
        self::delete_docs_if_ours( $wp_filesystem );

        if ( self::owned_target_remains( $wp_filesystem ) ) {
            return;
        }

        update_option( self::DONE_OPTION, 1, false );
    }

    /**
     * @return bool
     */
    private static function init_filesystem(): bool {
        global $wp_filesystem;

        if ( $wp_filesystem instanceof \WP_Filesystem_Base ) {
            return true;
        }

        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        return (bool) WP_Filesystem();
    }

    /**
     * Absolute path for an allowlisted root child, or '' when rejected.
     *
     * @param string $name Allowlisted file or directory name.
     * @return string
     */
    private static function absolute_root_child( string $name ): string {
        if ( ! in_array( $name, self::ALLOWED, true ) ) {
            return '';
        }

        $root = wp_normalize_path( trailingslashit( ABSPATH ) );
        $path = wp_normalize_path( $root . $name );
        if ( 0 !== strpos( $path, $root ) || false !== strpos( $name, '..' ) ) {
            return '';
        }

        return $path;
    }

    /**
     * @param \WP_Filesystem_Base $filesystem Filesystem.
     * @param string              $filename   llms.txt or llms-full.txt.
     * @return void
     */
    private static function delete_file_if_ours( $filesystem, string $filename ): void {
        $path = self::absolute_root_child( $filename );
        if ( '' === $path || ! $filesystem->exists( $path ) || $filesystem->is_dir( $path ) ) {
            self::forget_recorded( $filename );
            return;
        }

        if ( ! self::file_is_ours( $filesystem, $filename, $path ) ) {
            return;
        }

        $filesystem->delete( $path );
        if ( ! $filesystem->exists( $path ) ) {
            self::forget_recorded( $filename );
        }
    }

    /**
     * @param \WP_Filesystem_Base $filesystem Filesystem.
     * @return void
     */
    private static function delete_docs_if_ours( $filesystem ): void {
        $path = self::absolute_root_child( 'llms-docs' );
        if ( '' === $path || ! $filesystem->is_dir( $path ) ) {
            self::forget_recorded( 'llms-docs' );
            return;
        }

        if ( ! self::docs_are_ours( $filesystem, $path ) ) {
            return;
        }

        $filesystem->delete( $path, true );
        if ( ! $filesystem->exists( $path ) ) {
            self::forget_recorded( 'llms-docs' );
        }
    }

    /**
     * @param \WP_Filesystem_Base $filesystem Filesystem.
     * @return bool True when an owned target is still on disk.
     */
    private static function owned_target_remains( $filesystem ): bool {
        $txt = self::absolute_root_child( 'llms.txt' );
        if ( '' !== $txt && $filesystem->exists( $txt ) && ! $filesystem->is_dir( $txt ) && self::file_is_ours( $filesystem, 'llms.txt', $txt ) ) {
            return true;
        }

        $full = self::absolute_root_child( 'llms-full.txt' );
        if ( '' !== $full && $filesystem->exists( $full ) && ! $filesystem->is_dir( $full ) && self::file_is_ours( $filesystem, 'llms-full.txt', $full ) ) {
            return true;
        }

        $docs = self::absolute_root_child( 'llms-docs' );
        if ( '' !== $docs && $filesystem->is_dir( $docs ) && self::docs_are_ours( $filesystem, $docs ) ) {
            return true;
        }

        return false;
    }

    /**
     * @param \WP_Filesystem_Base $filesystem Filesystem.
     * @param string              $filename   Root file name.
     * @param string              $path       Absolute path.
     * @return bool
     */
    private static function file_is_ours( $filesystem, string $filename, string $path ): bool {
        $written = get_option( self::ROOT_FILES_OPTION, [] );
        if ( is_array( $written ) && in_array( $filename, $written, true ) ) {
            return true;
        }

        $head = $filesystem->get_contents( $path );
        if ( ! is_string( $head ) ) {
            return false;
        }
        $head = substr( $head, 0, 4096 );
        if ( 0 !== strpos( $head, "\xEF\xBB\xBF" ) ) {
            return false;
        }

        if ( 'llms.txt' === $filename ) {
            return false !== strpos( $head, '**Language:**' )
                && false !== strpos( $head, '**Last Updated:**' );
        }

        if ( 'llms-full.txt' === $filename ) {
            return false !== strpos( $head, 'Complete content index for LLM consumption' );
        }

        return false;
    }

    /**
     * llms-docs/ is ours when the ownership option lists it, when its
     * .htaccess is the one older versions wrote, or when an exported
     * markdown file carries that version's UTF-8 BOM and published line.
     *
     * @param \WP_Filesystem_Base $filesystem Filesystem.
     * @param string              $dir        Absolute llms-docs directory.
     * @return bool
     */
    private static function docs_are_ours( $filesystem, string $dir ): bool {
        $written = get_option( self::ROOT_FILES_OPTION, [] );
        if ( is_array( $written ) && in_array( 'llms-docs', $written, true ) ) {
            return true;
        }

        $htaccess = wp_normalize_path( $dir . '/.htaccess' );
        if ( $filesystem->exists( $htaccess ) ) {
            $body = $filesystem->get_contents( $htaccess );
            if ( is_string( $body ) && false !== strpos( $body, 'Allow LLM crawlers to access this directory' ) ) {
                return true;
            }
        }

        $listing = $filesystem->dirlist( $dir, false, false );
        if ( ! is_array( $listing ) ) {
            return false;
        }

        $checked = 0;
        foreach ( $listing as $item ) {
            $name = isset( $item['name'] ) ? (string) $item['name'] : '';
            if ( '' === $name || '.md' !== strtolower( substr( $name, -3 ) ) ) {
                continue;
            }
            if ( false !== strpos( $name, '/' ) || false !== strpos( $name, '\\' ) || false !== strpos( $name, '..' ) ) {
                continue;
            }

            $checked++;
            if ( $checked > 20 ) {
                break;
            }

            $file = wp_normalize_path( $dir . '/' . $name );
            $head = $filesystem->get_contents( $file );
            if ( ! is_string( $head ) ) {
                continue;
            }
            $head = substr( $head, 0, 4096 );
            if ( 0 === strpos( $head, "\xEF\xBB\xBF" ) && false !== strpos( $head, '*Published:*' ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $filename Allowlisted name.
     * @return void
     */
    private static function forget_recorded( string $filename ): void {
        $written = get_option( self::ROOT_FILES_OPTION, [] );
        if ( ! is_array( $written ) || ! in_array( $filename, $written, true ) ) {
            return;
        }
        $written = array_values( array_diff( $written, [ $filename ] ) );
        update_option( self::ROOT_FILES_OPTION, $written, false );
    }
}
