<?php
/**
 * JSON-LD pointer to the markdown alternate
 *
 * Adds an `encoding` / `MediaObject` field naming the current page's `.md`
 * URL, so an agent reading structured data learns the page has a clean
 * markdown representation without having to guess the `.md` convention.
 *
 * The field is contributed to whichever graph is already on the page rather
 * than printed as a competing block:
 *
 * 1. Yoast SEO — injected into the first schema piece Yoast produces for the
 *    page via its documented `wpseo_schema_article` / `wpseo_schema_webpage`
 *    filters. Yoast already declares type, url, title and dates, so the
 *    pointer is the only genuinely new fact we have to add.
 * 2. Rank Math — injected into the first page-level entity of its graph via
 *    the `rank_math/json_ld` filter.
 * 3. LLMagnet's own graph — added to a page-level node (or as one) through
 *    `llmagnet_schema_output_graph_nodes`, used when no SEO plugin owns
 *    JSON-LD and Schema_Jsonld prints our wizard graph.
 * 4. Standalone minimal block — last resort, for the SEO plugins we have no
 *    injection hook into (All in One SEO, SEOPress, The SEO Framework) and
 *    for pages where nothing above produced a graph.
 *
 * Exactly one of the four runs per request: each path sets $injected and the
 * later paths check it, so the pointer is never emitted twice.
 *
 * Self-gating: the pointer needs a markdown URL, and
 * Markdown_Endpoints::get_md_url() returns null whenever the
 * `markdown_endpoints` feature is off, the post is not exposable, or the site
 * runs plain permalinks. Nothing is registered or printed in those cases.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( __NAMESPACE__ . '\\Markdown_Endpoints' ) ) {
    require_once __DIR__ . '/class-markdown-endpoints.php';
}

/**
 * Contributes the markdown-alternate pointer to whatever JSON-LD graph exists.
 */
class Markdown_Schema_Pointer {

    /**
     * Schema.org types that represent "the current page" and can therefore
     * carry the encoding pointer.
     *
     * @var string[]
     */
    private const PAGE_TYPES = [
        'Article',
        'BlogPosting',
        'NewsArticle',
        'TechArticle',
        'WebPage',
        'ItemPage',
        'AboutPage',
        'ContactPage',
        'CollectionPage',
        'FAQPage',
        'Product',
    ];

    /**
     * Whether the pointer has already been contributed on this request.
     *
     * @var bool
     */
    private $injected = false;

    /**
     * Markdown endpoints component (source of the `.md` URL).
     *
     * @var Markdown_Endpoints|null
     */
    private $markdown_endpoints;

    /**
     * @param Markdown_Endpoints|null $markdown_endpoints Markdown endpoints component.
     */
    public function __construct( $markdown_endpoints = null ) {
        $this->markdown_endpoints = $markdown_endpoints instanceof Markdown_Endpoints ? $markdown_endpoints : null;
    }

    /**
     * Wire hooks.
     *
     * The SEO-plugin filters are registered unconditionally rather than
     * behind a `defined( 'WPSEO_VERSION' )` style check. Plugin load order is
     * not dependency-aware, so a constant test at this point can run before
     * the other plugin's files have loaded and silently skip registration for
     * the whole request. If the plugin is absent its filters simply never
     * fire, which costs nothing.
     *
     * @return void
     */
    public function init(): void {
        add_filter( 'wpseo_schema_article', [ $this, 'inject_into_yoast_piece' ] );
        add_filter( 'wpseo_schema_webpage', [ $this, 'inject_into_yoast_piece' ] );
        add_filter( 'rank_math/json_ld', [ $this, 'inject_into_rank_math_graph' ], 20, 2 );
        add_filter( 'llmagnet_schema_output_graph_nodes', [ $this, 'inject_into_own_graph' ] );

        // Priority 100: after Schema_Jsonld's own output (99) and after both
        // Yoast's and Rank Math's head output, so $injected is settled.
        add_action( 'wp_head', [ $this, 'output_fallback' ], 100 );
    }

    /**
     * Yoast filter callback: add the pointer to its Article / WebPage piece.
     *
     * Yoast emits both an Article and a WebPage piece for a post, so the
     * first piece to reach us wins and the second is left untouched — that
     * keeps the pointer on a page-level node without assuming which piece
     * types Yoast produces for a given post type.
     *
     * @param mixed $data Yoast schema piece.
     * @return mixed
     */
    public function inject_into_yoast_piece( $data ) {
        if ( $this->injected || ! is_array( $data ) ) {
            return $data;
        }

        $encoding = $this->get_encoding_field();
        if ( null === $encoding ) {
            return $data;
        }

        $data['encoding'] = $encoding;
        $this->injected   = true;

        return $data;
    }

    /**
     * Rank Math filter callback: add the pointer to its first page-level entity.
     *
     * @param mixed $data   Rank Math graph entities, keyed by entity name.
     * @param mixed $jsonld Rank Math JsonLD instance (unused).
     * @return mixed
     */
    public function inject_into_rank_math_graph( $data, $jsonld = null ) {
        if ( $this->injected || ! is_array( $data ) ) {
            return $data;
        }

        $encoding = $this->get_encoding_field();
        if ( null === $encoding ) {
            return $data;
        }

        foreach ( $data as $key => $entity ) {
            if ( ! is_array( $entity ) || ! $this->is_page_level_node( $entity ) ) {
                continue;
            }

            $data[ $key ]['encoding'] = $encoding;
            $this->injected           = true;
            break;
        }

        return $data;
    }

    /**
     * llmagnet_schema_output_graph_nodes filter: carry the pointer in our own graph.
     *
     * Prefers an existing page-level node so nothing is duplicated. Our graph
     * is largely site-level (Organization, WebSite, FAQPage…), so when it has
     * no page-level node one is appended for the pointer to live on.
     *
     * @param mixed $nodes Graph nodes.
     * @return mixed
     */
    public function inject_into_own_graph( $nodes ) {
        if ( $this->injected || ! is_array( $nodes ) ) {
            return $nodes;
        }

        $encoding = $this->get_encoding_field();
        if ( null === $encoding ) {
            return $nodes;
        }

        foreach ( $nodes as $key => $node ) {
            if ( ! is_array( $node ) || ! $this->is_page_level_node( $node ) ) {
                continue;
            }

            $nodes[ $key ]['encoding'] = $encoding;
            $this->injected            = true;

            return $nodes;
        }

        $nodes[]        = $this->build_standalone_node( $encoding );
        $this->injected = true;

        return $nodes;
    }

    /**
     * wp_head: print a minimal standalone block when nothing else took the pointer.
     *
     * Reached on sites running an SEO plugin we have no injection hook into
     * (All in One SEO, SEOPress, The SEO Framework) and on pages where no
     * graph was produced at all. The block is deliberately minimal and
     * carries no `@id`, so it cannot collide with another plugin's graph.
     *
     * @return void
     */
    public function output_fallback(): void {
        if ( $this->injected || is_admin() ) {
            return;
        }

        $encoding = $this->get_encoding_field();
        if ( null === $encoding ) {
            return;
        }

        $node = array_merge(
            [ '@context' => 'https://schema.org' ],
            $this->build_standalone_node( $encoding )
        );

        // JSON_HEX_TAG escapes < and > so a title containing a literal
        // "</script>" cannot break out of the surrounding script tag.
        $json = wp_json_encode( $node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG );
        if ( ! is_string( $json ) ) {
            return;
        }

        $this->injected = true;

        echo "\n<!-- LLMagnet markdown alternate -->\n<script type=\"application/ld+json\">";
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- application/json body.
        echo "</script>\n";
    }

    // ── Internals ──────────────────────────────────────────────────────────────

    /**
     * The encoding / MediaObject field for the current request.
     *
     * @return array<string, string>|null Null when this page has no markdown alternate.
     */
    private function get_encoding_field(): ?array {
        if ( is_admin() || ! is_singular() ) {
            return null;
        }

        $md_url = $this->markdown_endpoints()->get_md_url( get_queried_object() );
        if ( null === $md_url ) {
            return null;
        }

        return [
            '@type'          => 'MediaObject',
            'contentUrl'     => $md_url,
            'encodingFormat' => 'text/markdown',
        ];
    }

    /**
     * Whether a graph node describes the current page (and can hold the pointer).
     *
     * @param array $node Schema.org node.
     * @return bool
     */
    private function is_page_level_node( array $node ): bool {
        if ( ! isset( $node['@type'] ) ) {
            return false;
        }

        $types = is_array( $node['@type'] ) ? $node['@type'] : [ $node['@type'] ];

        return [] !== array_intersect( $types, self::PAGE_TYPES );
    }

    /**
     * Minimal page node carrying the pointer, for the graph-append and
     * standalone-block paths.
     *
     * @param array $encoding Encoding field.
     * @return array<string, mixed>
     */
    private function build_standalone_node( array $encoding ): array {
        $post = get_queried_object();
        if ( ! $post instanceof \WP_Post ) {
            return [
                '@type'    => 'WebPage',
                'url'      => home_url( '/' ),
                'encoding' => $encoding,
            ];
        }

        $is_article = ( 'post' === $post->post_type );
        $title      = html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

        $node = [
            '@type'         => $is_article ? 'Article' : 'WebPage',
            'url'           => get_permalink( $post ),
            'datePublished' => get_the_date( 'c', $post ),
            'dateModified'  => get_the_modified_date( 'c', $post ),
            'encoding'      => $encoding,
        ];

        $node[ $is_article ? 'headline' : 'name' ] = $title;

        return $node;
    }

    /**
     * @return Markdown_Endpoints
     */
    private function markdown_endpoints(): Markdown_Endpoints {
        if ( ! $this->markdown_endpoints instanceof Markdown_Endpoints ) {
            $this->markdown_endpoints = new Markdown_Endpoints();
        }
        return $this->markdown_endpoints;
    }
}
