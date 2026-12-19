<?php
/**
 * Virtual /llms.txt and /llms-full.txt endpoints
 *
 * These documents are built per request and cached in transients. The
 * Well_Known router is the primary delivery path. A physical file at the
 * same URL, if some other plugin created one, is served as-is and this
 * provider is not called.
 *
 * `X-Robots-Tag: noindex` is deliberately NOT sent: these files exist to be
 * discovered by crawlers and agents.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Serves llms.txt and llms-full.txt from WordPress transients.
 */
class Llms_Txt_Endpoints {

    /**
     * Root-relative path of the llms.txt index.
     */
    const PATH_LLMS_TXT = 'llms.txt';

    /**
     * Root-relative path of the full-content dump.
     */
    const PATH_LLMS_FULL_TXT = 'llms-full.txt';

    /**
     * Transient caching the generated llms.txt body.
     */
    const TRANSIENT_LLMS_TXT = 'llmagnet_virtual_llms_txt';

    /**
     * Transient caching the generated llms-full.txt body.
     */
    const TRANSIENT_LLMS_FULL_TXT = 'llmagnet_virtual_llms_full_txt';

    /**
     * Generator instance (owns both content builders).
     *
     * @var Generator|null
     */
    private $generator;

    /**
     * @param Generator|null $generator Generator instance.
     */
    public function __construct( $generator = null ) {
        $this->generator = $generator instanceof Generator ? $generator : null;
    }

    /**
     * Wire hooks.
     *
     * @return void
     */
    public function init(): void {
        add_action( 'llmagnet_register_well_known_providers', [ $this, 'register_providers' ] );

        // Generator::regenerate_post() replaces the cached bodies on save.
        // The daily cron flushes and rebuilds; do not flush again afterwards.
    }

    /**
     * Register both root-level providers on the well-known router.
     *
     * Stands down entirely when another SEO plugin owns llms.txt (SEOPress
     * PRO, Yoast, Rank Math, AIOSEO): the router serves at template_redirect
     * priority 0 via a raw-request-URI fallback and exits, which would
     * intercept /llms.txt before the owning plugin could serve its own
     * version. Not registering also drops our ^llms\.txt$ rewrite rule (the
     * router's rules-hash check flushes automatically), so the owner's rule
     * is restored on the next request.
     *
     * @return void
     */
    public function register_providers(): void {
        if ( self::owned_externally() ) {
            return;
        }

        Well_Known::register(
            self::PATH_LLMS_TXT,
            [ $this, 'render_llms_txt' ],
            'text/plain; charset=utf-8',
            [ 'noindex' => false ]
        );

        Well_Known::register(
            self::PATH_LLMS_FULL_TXT,
            [ $this, 'render_llms_full_txt' ],
            'text/plain; charset=utf-8',
            [ 'noindex' => false ]
        );
    }

    /**
     * Whether /llms.txt resolves to something on this site.
     *
     * True when another plugin owns the URL, or when this plugin's settings
     * include post types and a cached body exists (or can be built). Never
     * checks the web root.
     *
     * @return bool
     */
    public static function llms_txt_available(): bool {
        if ( self::owned_externally() ) {
            return true;
        }

        if ( ! self::virtual_enabled() ) {
            return false;
        }

        $cached = get_transient( self::TRANSIENT_LLMS_TXT );
        if ( is_string( $cached ) && '' !== trim( $cached ) ) {
            return true;
        }

        $settings = get_option( Generator::OPTION_NAME, [] );
        return is_array( $settings ) && ! empty( $settings['post_types'] );
    }

    /**
     * Whether /llms-full.txt resolves to something on this site.
     *
     * False when generate_full is off, even if a stale transient remains.
     * The request handler returns 404 in that case.
     *
     * @return bool
     */
    public static function llms_full_txt_available(): bool {
        if ( self::owned_externally() || ! self::virtual_enabled() ) {
            return false;
        }

        $settings = get_option( Generator::OPTION_NAME, [] );
        if ( ! is_array( $settings ) || empty( $settings['generate_full'] ) ) {
            return false;
        }

        $cached = get_transient( self::TRANSIENT_LLMS_FULL_TXT );
        if ( is_string( $cached ) && '' !== trim( $cached ) ) {
            return true;
        }

        return true;
    }

    /**
     * Provider callback for /llms.txt.
     *
     * @return string|null Body, or null to decline.
     */
    public function render_llms_txt() {
        if ( ! self::virtual_enabled() ) {
            return null;
        }

        $cached = get_transient( self::TRANSIENT_LLMS_TXT );
        if ( is_string( $cached ) && '' !== $cached ) {
            return $cached;
        }

        $content = (string) $this->generator()->generate_llms_txt_content();
        if ( '' === trim( $content ) ) {
            return null;
        }

        set_transient( self::TRANSIENT_LLMS_TXT, $content, DAY_IN_SECONDS );

        return $content;
    }

    /**
     * Provider callback for /llms-full.txt.
     *
     * @return string|null Body, or null to decline.
     */
    public function render_llms_full_txt() {
        if ( ! self::virtual_enabled() || ! $this->generator()->is_llms_full_enabled() ) {
            return null;
        }

        $cached = get_transient( self::TRANSIENT_LLMS_FULL_TXT );
        if ( is_string( $cached ) && '' !== $cached ) {
            return $cached;
        }

        if ( ! $this->generator()->generate_llms_full() ) {
            return null;
        }

        $cached = get_transient( self::TRANSIENT_LLMS_FULL_TXT );
        return ( is_string( $cached ) && '' !== $cached ) ? $cached : null;
    }

    /**
     * Drop both cached bodies.
     *
     * @return void
     */
    public function flush_cache(): void {
        delete_transient( self::TRANSIENT_LLMS_TXT );
        delete_transient( self::TRANSIENT_LLMS_FULL_TXT );
    }

    /**
     * Whether another SEO plugin owns /llms.txt output.
     *
     * @return bool
     */
    private static function owned_externally(): bool {
        return class_exists( __NAMESPACE__ . '\\Seo_Plugin_Detector' )
            && Seo_Plugin_Detector::owns_llms_txt();
    }

    /**
     * Whether this plugin may serve llms.txt and llms-full.txt.
     *
     * @return bool
     */
    private static function virtual_enabled(): bool {
        /**
         * Filters whether llms.txt and llms-full.txt are served from WordPress.
         *
         * Set to false to decline both URLs.
         *
         * @param bool $enabled Default true.
         */
        return (bool) apply_filters( 'llmagnet_virtual_llms_txt_enabled', true );
    }

    /**
     * @return Generator
     */
    private function generator(): Generator {
        if ( ! $this->generator instanceof Generator ) {
            $this->generator = new Generator();
        }
        return $this->generator;
    }
}
