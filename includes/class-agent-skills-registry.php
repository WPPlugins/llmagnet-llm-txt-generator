<?php
/**
 * Public agent-skills registry (agent-readiness-spec §4.2)
 *
 * Single source of truth for the site's PUBLIC, no-auth agent skills,
 * consumed by several surfaces so they can never disagree:
 *
 * 1. WebMCP tools (`navigator.modelContext`, Feature 4 — Phase E)
 * 2. `/.well-known/agent-card.json` skills (Feature 3.1)
 * 3. `/.well-known/agent-skills/index.json` — the Agent Skills discovery
 *    index (Cloudflare RFC draft v0.2.0), plus the `skill-md` artifact it
 *    points at. The index carries a SHA-256 digest of the artifact, which
 *    clients are required to verify; both are computed from
 *    {@see Agent_Skills_Registry::get_skill_md_content()} so they cannot drift.
 *
 * This registry is intentionally SEPARATE from MCP_Tools (dependency D7):
 * MCP_Tools is the authed JSON-RPC server surface; this registry describes
 * the public, anonymous front-end surface. The content-exposure semantics
 * MUST match MCP_Tools' content tools (`get_content_markdown` /
 * `search_content`): only published, public-post-type, llms.txt-included,
 * non-password-protected content is ever served, and the
 * `_llmagnet_exclude_from_llms` per-post exclusion is respected. Skill
 * descriptions below restate those rules so agents reading the published
 * indices get the same contract the executors enforce.
 *
 * ## Skill entry shape
 *
 * - `id`           (string) snake_case skill id (doubles as the WebMCP tool name).
 * - `title`        (string) Human-readable title.
 * - `description`  (string) Agent-facing description (imperative, parameter docs).
 * - `input_schema` (array)  JSON Schema for arguments.
 * - `surfaces`     (array)  [ 'webmcp' => bool, 'card' => bool ].
 * - `endpoint`     (array)  [ 'type' => 'rest', 'method' => 'GET'|'POST', 'route' => string, 'url' => string ].
 * - `auth`         (string) 'none' — all public skills are anonymous.
 *
 * NOTE: the backing public REST routes (`llm-analytics/v1/public/*`) are
 * implemented in Phase E (Lane E3, task E3-5). Until they land, this
 * registry describes the contract; the well-known indices published from it
 * are accurate as to names/semantics and the endpoints go live at E3.
 *
 * Extend via the `llmagnet_agent_skills` filter.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Registry of public agent skills (WebMCP / agent-card / agent-skills).
 */
class Agent_Skills_Registry {

    /**
     * REST namespace + prefix for the public, no-auth routes (Phase E3-5).
     */
    const PUBLIC_REST_BASE = 'llm-analytics/v1/public';

    /**
     * Index schema URI for Agent Skills discovery v0.2.0.
     *
     * Clients match this as an opaque identifier to decide how to parse the
     * index, and are told to refuse indexes whose `$schema` they do not
     * recognise — so it must be exact.
     *
     * @see https://github.com/cloudflare/agent-skills-discovery-rfc
     */
    const DISCOVERY_SCHEMA = 'https://schemas.agentskills.io/discovery/0.2.0/schema.json';

    /**
     * Name of the bundled skill-md artifact.
     */
    const SKILL_MD_NAME = 'fetch-content-as-markdown';

    /**
     * Root-relative path of the discovery index.
     */
    const DISCOVERY_INDEX_PATH = '.well-known/agent-skills/index.json';

    /**
     * Root-relative path the bare directory is also served at, so a client (or
     * a human) hitting the directory rather than the index still gets it.
     */
    const DISCOVERY_ALIAS_PATH = '.well-known/agent-skills';

    /**
     * Cached, filtered skills.
     *
     * @var array<string, array>|null
     */
    private $skills;

    /**
     * All skill definitions keyed by skill id, after the `llmagnet_agent_skills` filter.
     *
     * @return array<string, array>
     */
    public function get_skills(): array {
        if ( null !== $this->skills ) {
            return $this->skills;
        }

        $skills = $this->build_skills();

        /**
         * Filter the public agent-skills registry.
         *
         * @param array                 $skills   Skill definitions keyed by skill id.
         * @param Agent_Skills_Registry $registry Registry instance.
         */
        $skills = apply_filters( 'llmagnet_agent_skills', $skills, $this );

        $this->skills = is_array( $skills ) ? $skills : [];
        return $this->skills;
    }

    /**
     * Skills exposed on a given surface
     *
     * @param string $surface 'webmcp' | 'card'.
     * @return array<string, array>
     */
    public function get_skills_for_surface( string $surface ): array {
        $skills = [];
        foreach ( $this->get_skills() as $id => $skill ) {
            if ( ! empty( $skill['surfaces'][ $surface ] ) ) {
                $skills[ $id ] = $skill;
            }
        }
        return $skills;
    }

    /**
     * Default auto-derived skill set (spec §4.3)
     *
     * @return array<string, array>
     */
    private function build_skills(): array {
        $skills = [];

        $skills['search_site'] = [
            'id'           => 'search_site',
            'title'        => __( 'Search Site Content', 'llmagnet-llm-txt-generator' ),
            'description'  => 'Search this site\'s published content by keyword. Pass the search terms in "q". Returns matching posts/pages with title, URL, excerpt, and content type. Only published, public content included in the site\'s llms.txt settings is searched. Use it to find relevant pages before fetching them with get_page_content.',
            'input_schema' => [
                'type'                 => 'object',
                'properties'           => [
                    'q' => [
                        'type'        => 'string',
                        'description' => 'Search keywords.',
                    ],
                ],
                'required'             => [ 'q' ],
                'additionalProperties' => false,
            ],
            'surfaces'     => [ 'webmcp' => true, 'card' => true ],
            'endpoint'     => $this->endpoint( 'GET', 'search' ),
            'auth'         => 'none',
        ];

        $skills['get_page_content'] = [
            'id'           => 'get_page_content',
            'title'        => __( 'Get Page Content as Markdown', 'llmagnet-llm-txt-generator' ),
            'description'  => 'Fetch a page of this site as clean markdown — title, metadata, and body with HTML removed. Pass the page URL in "url". Only published, public, non-password-protected content is served; pages excluded from llms.txt are not available. Use it to actually read the site\'s content.',
            'input_schema' => [
                'type'                 => 'object',
                'properties'           => [
                    'url' => [
                        'type'        => 'string',
                        'description' => 'Full URL of the page on this site.',
                    ],
                ],
                'required'             => [ 'url' ],
                'additionalProperties' => false,
            ],
            'surfaces'     => [ 'webmcp' => true, 'card' => true ],
            'endpoint'     => $this->endpoint( 'GET', 'content' ),
            'auth'         => 'none',
        ];

        $skills['list_recent_content'] = [
            'id'           => 'list_recent_content',
            'title'        => __( 'List Recent Content', 'llmagnet-llm-txt-generator' ),
            'description'  => 'List this site\'s most recently published content. Optionally filter by post type with "type" and cap the result count with "limit" (max 20). Returns title, URL, date, and type for each item. Only published, public content is listed.',
            'input_schema' => [
                'type'                 => 'object',
                'properties'           => [
                    'type'  => [
                        'type'        => 'string',
                        'description' => 'Post type to filter by (e.g. "post", "page", "product"). Omit for all types.',
                    ],
                    'limit' => [
                        'type'        => 'integer',
                        'description' => 'Maximum number of items to return (1–20).',
                        'minimum'     => 1,
                        'maximum'     => 20,
                    ],
                ],
                'additionalProperties' => false,
            ],
            'surfaces'     => [ 'webmcp' => true, 'card' => true ],
            'endpoint'     => $this->endpoint( 'GET', 'recent' ),
            'auth'         => 'none',
        ];

        $skills['get_site_info'] = [
            'id'           => 'get_site_info',
            'title'        => __( 'Get Site Information', 'llmagnet-llm-txt-generator' ),
            'description'  => 'Get basic machine-readable facts about this site: name, tagline, language, llms.txt URL, and feed URLs. Takes no arguments. Call it first to orient yourself before using the content skills.',
            'input_schema' => [
                'type'                 => 'object',
                'properties'           => new \stdClass(),
                'additionalProperties' => false,
            ],
            'surfaces'     => [ 'webmcp' => true, 'card' => true ],
            'endpoint'     => $this->endpoint( 'GET', 'site-info' ),
            'auth'         => 'none',
        ];

        return $skills;
    }

    // ── Agent Skills discovery (skill-md artifacts) ────────────────────────────

    /**
     * Root-relative path of the bundled SKILL.md artifact
     *
     * The RFC's convention for a `skill-md` entry is
     * `/.well-known/agent-skills/{name}/SKILL.md`.
     *
     * @return string
     */
    public static function get_skill_md_path(): string {
        return '.well-known/agent-skills/' . self::SKILL_MD_NAME . '/SKILL.md';
    }

    /**
     * Absolute URL of the bundled SKILL.md artifact
     *
     * @return string
     */
    public static function get_skill_md_url(): string {
        return home_url( '/' . self::get_skill_md_path() );
    }

    /**
     * The markdown-access endpoints this site currently serves
     *
     * Each entry is only listed when the endpoint behind it actually resolves.
     * A skill that documents an endpoint the agent then gets a 404 from is
     * worse than a skill that stays quiet about it.
     *
     * @return array<int, array{label: string, line: string}>
     */
    private function get_documented_endpoints(): array {
        $home     = trailingslashit( home_url( '/' ) );
        $sections = [];

        if ( class_exists( __NAMESPACE__ . '\\Llms_Txt_Endpoints' ) && Llms_Txt_Endpoints::llms_txt_available() ) {
            $sections[] = [
                'label' => 'llms.txt',
                'line'  => "- `{$home}llms.txt` — a curated index of this site's most important pages, one line per entry with a short description. Start here to see what exists.",
            ];
        }

        if ( class_exists( __NAMESPACE__ . '\\Llms_Txt_Endpoints' ) && Llms_Txt_Endpoints::llms_full_txt_available() ) {
            $sections[] = [
                'label' => 'llms-full.txt',
                'line'  => "- `{$home}llms-full.txt` — every published post and page concatenated into one plain-text file, entries separated by `---`. Use this when you want the whole corpus in a single fetch.",
            ];
        }

        if ( class_exists( __NAMESPACE__ . '\\Markdown_Endpoints' ) && Markdown_Endpoints::is_enabled() ) {
            $sections[] = [
                'label' => 'per-page .md URLs',
                'line'  => "- `<page-url>.md` — the Markdown source of any single published page, at its normal URL with `.md` appended (e.g. `{$home}about.md`). Prefer this over fetching and stripping the HTML version of a specific page.",
            ];
        }

        return $sections;
    }

    /**
     * The bundled SKILL.md body
     *
     * Single source of truth: the digest published in the index is the hash of
     * this exact string, so the served artifact and its advertised digest can
     * never drift apart.
     *
     * @return string
     */
    public function get_skill_md_content(): string {
        $site_name  = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $skill_name = self::SKILL_MD_NAME;
        $endpoints  = $this->get_documented_endpoints();

        if ( [] === $endpoints ) {
            return '';
        }

        $bullets = implode( "\n", array_column( $endpoints, 'line' ) );

        $body  = "---\n";
        $body .= "name: {$skill_name}\n";
        $body .= 'description: Use this when you need content from ' . $site_name
            . " as clean Markdown instead of parsing HTML — to summarise a page, answer a question about the site, or index it. Documents the machine-readable content endpoints this site exposes. No authentication required.\n";
        $body .= "---\n\n";
        $body .= "# Reading {$site_name} as Markdown\n\n";
        $body .= "This site publishes its content as Markdown alongside every normal HTML page. The Markdown is generated from the same source and refreshed when a page is saved, so it is never staler than the page itself.\n\n";
        $body .= "## Endpoints\n\n";
        $body .= $bullets . "\n\n";
        $body .= "## Notes\n\n";
        $body .= "- All of these are plain unauthenticated `GET` requests, served as `text/plain` or `text/markdown`.\n";
        $body .= "- Only published, public content appears. Drafts, private posts and password-protected pages are never exposed, and individual pages can be excluded by the site owner.\n";
        $body .= "- Start from the index rather than guessing URLs: it tells you what exists before you fetch anything.\n";

        return $body;
    }

    /**
     * SHA-256 digest of the bundled SKILL.md, in the RFC's `sha256:{hex}` form
     *
     * Clients are required to verify a downloaded artifact against this, and
     * may use it to skip re-downloading unchanged skills.
     *
     * @return string
     */
    public function get_skill_md_digest(): string {
        return 'sha256:' . hash( 'sha256', $this->get_skill_md_content() );
    }

    /**
     * The Agent Skills discovery index (RFC draft v0.2.0)
     *
     * Returns null when there is nothing to advertise — no content endpoint is
     * live, so an index would describe a skill that cannot be used.
     *
     * @return array<string, mixed>|null
     */
    public function get_discovery_index(): ?array {
        $skill_md = $this->get_skill_md_content();
        if ( '' === $skill_md ) {
            return null;
        }

        $labels      = array_column( $this->get_documented_endpoints(), 'label' );
        $description = 'Fetch this site\'s content as Markdown via ' . $this->human_join( $labels ) . '.';

        $index = [
            '$schema' => self::DISCOVERY_SCHEMA,
            'skills'  => [
                [
                    'name'        => self::SKILL_MD_NAME,
                    'description' => $description,
                    'type'        => 'skill-md',
                    'url'         => self::get_skill_md_url(),
                    'digest'      => $this->get_skill_md_digest(),
                ],
            ],
        ];

        /**
         * Filter the Agent Skills discovery index before it is served.
         *
         * Added entries must follow the v0.2.0 entry shape (name, description,
         * type, url, digest) — clients reject artifacts whose digest does not
         * match the bytes they downloaded.
         *
         * @param array                 $index    Discovery index.
         * @param Agent_Skills_Registry $registry Registry instance.
         */
        $index = apply_filters( 'llmagnet_agent_skills_discovery_index', $index, $this );

        return is_array( $index ) ? $index : null;
    }

    /**
     * Join a list as "a", "a and b", or "a, b, and c"
     *
     * @param array<int, string> $items Items.
     * @return string
     */
    private function human_join( array $items ): string {
        $items = array_values( array_filter( $items ) );
        $count = count( $items );

        if ( $count < 2 ) {
            return implode( '', $items );
        }
        if ( 2 === $count ) {
            return $items[0] . ' and ' . $items[1];
        }

        $last = array_pop( $items );

        return implode( ', ', $items ) . ', and ' . $last;
    }

    /**
     * Endpoint descriptor for a public REST route
     *
     * @param string $method HTTP method.
     * @param string $slug   Route slug under PUBLIC_REST_BASE.
     * @return array{type: string, method: string, route: string, url: string}
     */
    private function endpoint( string $method, string $slug ): array {
        $route = self::PUBLIC_REST_BASE . '/' . $slug;
        return [
            'type'   => 'rest',
            'method' => $method,
            'route'  => $route,
            'url'    => rest_url( $route ),
        ];
    }
}
