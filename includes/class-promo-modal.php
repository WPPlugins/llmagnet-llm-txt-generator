<?php
/**
 * Promo modal feed (JSON) — a centered popup whose content is driven externally, the
 * same way the news feed (bell drawer) is. Fetched server-side so private URLs/tokens
 * stay off the browser, and so `conditions` can be evaluated against the site.
 *
 * Modals may include `conditions`: outer array is OR (any group matches); each inner
 * array is AND (all conditions in the group). Types:
 *   - `plugin` — WP plugin active / not active.
 *   - `date`   — current date within an (inclusive) start/end range.
 *
 * Each modal may also set `expiresAt` — after that date/time the modal is never returned
 * (inclusive through end of day when given as YYYY-MM-DD).
 *
 * Source resolution (same pattern as the news feed):
 *   1. `LLMAGNET_PROMO_MODAL_JSON_URL` constant in wp-config.php.
 *   2. Default: llmagnet-wp-news (`data/promo-modals.json`).
 *   3. Filter `llmagnet_promo_modal_json_url` returning `''` falls back to the bundled sample.
 *
 *   define( 'LLMAGNET_PROMO_MODAL_JSON_URL', 'https://example.com/promo-modals.json' ); // optional override
 *   define( 'LLMAGNET_PROMO_MODAL_JSON_AUTH_HEADER', 'Bearer …' ); // optional
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Promo modal REST handler
 */
class Promo_Modal {

    /** Raw remote payload (modals unfiltered); conditions run on each request. */
    const CACHE_KEY = 'llmagnet_promo_modal_cache_v1';
    const CACHE_TTL = 1800; // 30 minutes

    /** @var string Default promo modals JSON on llmagnet-wp-news (Vercel). */
    const DEFAULT_FEED_URL = 'https://llmagnet-wp-news.vercel.app/data/promo-modals.json';

    /** Bundled sample when feed URL is explicitly disabled via filter (local dev). */
    const LOCAL_JSON_RELATIVE = 'includes/data/promo-modals.sample.json';

    /**
     * Register REST routes
     *
     * @return void
     */
    public function register_rest_routes() {
        \register_rest_route(
            'llm-analytics/v1',
            '/promo-modal',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ $this, 'rest_get_modals' ],
                'permission_callback' => function () {
                    return \current_user_can( 'manage_options' );
                },
            ]
        );
    }

    /**
     * GET /promo-modal — returns modal JSON (remote+cached or bundled), filtered by
     * conditions for this site with conditions stripped before reaching the browser.
     *
     * @return \WP_REST_Response
     */
    public function rest_get_modals() {
        if ( ! Privacy::is_news_feed_consent_enabled() ) {
            return new \WP_REST_Response(
                [
                    'success'          => false,
                    'consent_required' => true,
                    'configured'       => true,
                    'items'            => [],
                    'error'            => __( 'News and notifications load from an external source only after you approve.', 'llmagnet-llm-txt-generator' ),
                ],
                200
            );
        }

        $url = $this->get_feed_url();

        // Feed URL explicitly disabled → bundled sample (local dev).
        if ( '' === $url ) {
            $stored = $this->read_local_feed();
            if ( null === $stored ) {
                return new \WP_REST_Response(
                    [
                        'success' => false,
                        'error'   => __( 'Promo modal sample file is missing or invalid.', 'llmagnet-llm-txt-generator' ),
                    ],
                    200
                );
            }
            return $this->build_response( $stored, false );
        }

        $cached = \get_transient( $this->cache_key_for_url( $url ) );
        if ( false !== $cached && is_array( $cached ) && isset( $cached['items'] ) && is_array( $cached['items'] ) ) {
            return $this->build_response( $cached, true );
        }

        $args = [
            'timeout'     => 20,
            'user-agent'  => 'LLMagnet/' . ( defined( 'LLMAGNET_AISEO_VERSION' ) ? LLMAGNET_AISEO_VERSION : '1.0' ),
            'headers'     => [
                'Accept' => 'application/json',
            ],
        ];

        if ( \defined( 'LLMAGNET_PROMO_MODAL_JSON_AUTH_HEADER' ) && \LLMAGNET_PROMO_MODAL_JSON_AUTH_HEADER ) {
            $args['headers']['Authorization'] = \LLMAGNET_PROMO_MODAL_JSON_AUTH_HEADER;
        }

        /**
         * Filter remote request args for the promo modal JSON URL.
         *
         * @param array  $args Request args for wp_remote_get.
         * @param string $url  Resolved feed URL.
         */
        $args = \apply_filters( 'llmagnet_promo_modal_remote_request_args', $args, $url );

        $response = \wp_remote_get( \esc_url_raw( $url ), $args );

        if ( \is_wp_error( $response ) ) {
            return new \WP_REST_Response(
                [
                    'success' => false,
                    'error'   => $response->get_error_message(),
                ],
                200
            );
        }

        $code = \wp_remote_retrieve_response_code( $response );
        $body = \wp_remote_retrieve_body( $response );

        if ( $code < 200 || $code >= 300 ) {
            return new \WP_REST_Response(
                [
                    'success' => false,
                    'error'   => sprintf(
                        /* translators: %d HTTP status code */
                        __( 'Remote server returned HTTP %d', 'llmagnet-llm-txt-generator' ),
                        (int) $code
                    ),
                ],
                200
            );
        }

        $stored = $this->parse_feed_body( $body );
        if ( null === $stored ) {
            return new \WP_REST_Response(
                [
                    'success' => false,
                    'error'   => __( 'Invalid JSON in promo modal feed.', 'llmagnet-llm-txt-generator' ),
                ],
                200
            );
        }

        \set_transient( $this->cache_key_for_url( $url ), $stored, self::CACHE_TTL );

        return $this->build_response( $stored, false );
    }

    /**
     * Read + parse the bundled sample JSON.
     *
     * @return array|null Stored structure or null on failure.
     */
    private function read_local_feed() {
        $path = LLMAGNET_AISEO_PLUGIN_DIR . self::LOCAL_JSON_RELATIVE;
        if ( ! is_readable( $path ) ) {
            return null;
        }
        $body = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
        if ( false === $body ) {
            return null;
        }
        return $this->parse_feed_body( $body );
    }

    /**
     * Normalize a raw JSON body into the stored structure.
     *
     * Accepts `modals` (preferred) or `items` (alias) as the array key.
     *
     * @param string $body Raw JSON.
     * @return array|null Stored structure or null on failure.
     */
    private function parse_feed_body( $body ) {
        $decoded = \json_decode( (string) $body, true );
        if ( null === $decoded || JSON_ERROR_NONE !== \json_last_error() || ! is_array( $decoded ) ) {
            return null;
        }

        if ( isset( $decoded['modals'] ) && is_array( $decoded['modals'] ) ) {
            $items = $decoded['modals'];
        } elseif ( isset( $decoded['items'] ) && is_array( $decoded['items'] ) ) {
            $items = $decoded['items'];
        } else {
            return null;
        }

        if ( isset( $decoded['lastUpdated'] ) && is_string( $decoded['lastUpdated'] ) && '' !== $decoded['lastUpdated'] ) {
            $feed_version = $decoded['lastUpdated'];
        } elseif ( isset( $decoded['feedVersion'] ) && is_string( $decoded['feedVersion'] ) && '' !== $decoded['feedVersion'] ) {
            $feed_version = $decoded['feedVersion'];
        } else {
            $feed_version = md5( \wp_json_encode( $items ) );
        }

        return [
            'success'     => true,
            'configured'  => true,
            'feedVersion' => $feed_version,
            'lastUpdated' => isset( $decoded['lastUpdated'] ) && is_string( $decoded['lastUpdated'] ) ? $decoded['lastUpdated'] : '',
            'items'       => $items,
        ];
    }

    /**
     * Apply filters, strip conditions, resolve template vars, return REST response.
     *
     * @param array $stored     Raw cached or fresh structure.
     * @param bool  $from_cache Whether this came from transient.
     * @return \WP_REST_Response
     */
    private function build_response( array $stored, $from_cache ) {
        $raw_items  = isset( $stored['items'] ) && is_array( $stored['items'] ) ? $stored['items'] : [];
        $filtered   = $this->filter_by_conditions( $raw_items );
        $stripped   = $this->strip_conditions( $filtered );
        $for_client = $this->resolve_template_vars_in_items( $stripped );

        $payload = [
            'success'     => true,
            'configured'  => ! empty( $stored['configured'] ),
            'cached'      => $from_cache,
            'feedVersion' => isset( $stored['feedVersion'] ) ? (string) $stored['feedVersion'] : '',
            'lastUpdated' => isset( $stored['lastUpdated'] ) ? (string) $stored['lastUpdated'] : '',
            'items'       => array_values( $for_client ),
        ];

        return new \WP_REST_Response( $payload, 200 );
    }

    /**
     * @param array<int, array<string, mixed>> $items Raw modals.
     * @return array<int, array<string, mixed>>
     */
    private function filter_by_conditions( array $items ) {
        $out = [];
        foreach ( $items as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            if ( ! $this->modal_is_within_expiry( $item ) ) {
                continue;
            }
            if ( $this->matches_conditions( $item ) ) {
                $out[] = $item;
            }
        }
        return $out;
    }

    /**
     * True when the modal has no `expiresAt`, or the current site time is still on/before it.
     *
     * `expiresAt` accepts `YYYY-MM-DD` (inclusive through end of that day in site timezone)
     * or any string strtotime understands.
     *
     * @param array<string, mixed> $item Single modal.
     * @return bool
     */
    private function modal_is_within_expiry( array $item ) {
        if ( ! isset( $item['expiresAt'] ) || ! is_string( $item['expiresAt'] ) ) {
            return true;
        }
        $expires_raw = trim( $item['expiresAt'] );
        if ( '' === $expires_raw ) {
            return true;
        }

        $now = (int) \current_time( 'timestamp' );
        if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $expires_raw ) ) {
            $expires_raw .= ' 23:59:59';
        }
        $expires = strtotime( $expires_raw );
        if ( false === $expires ) {
            return true;
        }

        return $now <= $expires;
    }

    /**
     * @param array<string, mixed> $item Single modal.
     * @return bool
     */
    private function matches_conditions( array $item ) {
        if ( ! isset( $item['conditions'] ) || ! is_array( $item['conditions'] ) ) {
            return true;
        }
        $groups = $item['conditions'];
        if ( 0 === count( $groups ) ) {
            return true;
        }
        // OR across groups; each group is AND of its conditions.
        foreach ( $groups as $group ) {
            if ( is_array( $group ) && $this->group_matches( $group ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * AND within one group.
     *
     * @param array<int, array<string, mixed>> $group List of conditions.
     * @return bool
     */
    private function group_matches( array $group ) {
        if ( 0 === count( $group ) ) {
            return false;
        }
        foreach ( $group as $cond ) {
            if ( ! is_array( $cond ) || ! $this->single_condition_matches( $cond ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<string, mixed> $cond Condition object.
     * @return bool
     */
    private function single_condition_matches( array $cond ) {
        $type = isset( $cond['type'] ) ? (string) $cond['type'] : '';

        if ( 'plugin' === $type ) {
            $plugin   = isset( $cond['plugin'] ) ? (string) $cond['plugin'] : '';
            $operator = isset( $cond['operator'] ) ? (string) $cond['operator'] : '==';
            $active   = $this->is_plugin_active_path( $plugin );
            return '!=' === $operator ? ! $active : $active;
        }

        if ( 'date' === $type ) {
            return $this->date_condition_matches( $cond );
        }

        /**
         * Fires for unknown condition types; default false until extended.
         *
         * @param bool  $matches Default match result.
         * @param array $cond    Condition.
         * @param self  $feed    This instance.
         */
        return (bool) \apply_filters( 'llmagnet_promo_modal_condition_matches', false, $cond, $this );
    }

    /**
     * Inclusive date-range check against the site's current time.
     *
     * `start` / `end` accept `YYYY-MM-DD` (whole-day inclusive) or any strtotime string.
     * Either bound may be omitted for an open-ended range.
     *
     * @param array<string, mixed> $cond Condition object.
     * @return bool
     */
    private function date_condition_matches( array $cond ) {
        $now = (int) \current_time( 'timestamp' );

        if ( isset( $cond['start'] ) && is_string( $cond['start'] ) && '' !== $cond['start'] ) {
            $start = strtotime( $cond['start'] );
            if ( false !== $start && $now < $start ) {
                return false;
            }
        }

        if ( isset( $cond['end'] ) && is_string( $cond['end'] ) && '' !== $cond['end'] ) {
            $end_raw = $cond['end'];
            // Pure date → include the whole day.
            if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_raw ) ) {
                $end_raw .= ' 23:59:59';
            }
            $end = strtotime( $end_raw );
            if ( false !== $end && $now > $end ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Returns true if the given plugin file is active (site-level or network-level).
     *
     * @param string $plugin Relative path e.g. "woocommerce/woocommerce.php"
     * @return bool
     */
    private function is_plugin_active_path( $plugin ) {
        if ( ! is_string( $plugin ) || '' === $plugin ) {
            return false;
        }
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if ( \is_plugin_active( $plugin ) ) {
            return true;
        }
        if ( \is_multisite() && function_exists( 'is_plugin_active_for_network' ) && \is_plugin_active_for_network( $plugin ) ) {
            return true;
        }
        return false;
    }

    /**
     * Resolve `{{VARIABLE}}` placeholders in link/image fields.
     *
     * Supported variables:
     *   {{URL}}        — site base URL (no trailing slash).
     *   {{PLUGIN_URL}} — this plugin's base URL (no trailing slash).
     *
     * Link fields that contained at least one placeholder are considered internal and
     * get a matching boolean (`primaryCtaInternal` / `secondaryCtaInternal`) so the
     * React layer can open them in the same tab.
     *
     * @param array<int, array<string, mixed>> $items Modals (conditions already stripped).
     * @return array<int, array<string, mixed>>
     */
    private function resolve_template_vars_in_items( array $items ) {
        $vars = [
            'URL'        => untrailingslashit( \get_site_url() ),
            'PLUGIN_URL' => untrailingslashit( LLMAGNET_AISEO_PLUGIN_URL ),
        ];

        $pattern = '/\{\{(\w+)\}\}/';

        $resolve = function ( $value ) use ( $vars, $pattern ) {
            if ( ! is_string( $value ) || ! preg_match( $pattern, $value ) ) {
                return [ $value, false ];
            }
            $resolved = preg_replace_callback(
                $pattern,
                function ( $m ) use ( $vars ) {
                    return isset( $vars[ $m[1] ] ) ? $vars[ $m[1] ] : '';
                },
                $value
            );
            return [ is_string( $resolved ) ? $resolved : $value, true ];
        };

        $out = [];
        foreach ( $items as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }

            // Plain string fields: only substitute, no internal flag needed.
            foreach ( [ 'imageSrc', 'imageLink' ] as $field ) {
                if ( isset( $item[ $field ] ) ) {
                    list( $val ) = $resolve( $item[ $field ] );
                    $item[ $field ] = ( 'imageSrc' === $field )
                        ? llmagnet_allowed_image_url( $val )
                        : llmagnet_http_url( $val );
                }
            }

            // CTA objects: substitute url + mark internal.
            foreach ( [ 'primaryCta' => 'primaryCtaInternal', 'secondaryCta' => 'secondaryCtaInternal' ] as $cta_key => $flag ) {
                if ( isset( $item[ $cta_key ] ) && is_array( $item[ $cta_key ] ) && isset( $item[ $cta_key ]['url'] ) ) {
                    list( $val, $internal ) = $resolve( $item[ $cta_key ]['url'] );
                    $item[ $cta_key ]['url'] = llmagnet_http_url( $val );
                    if ( $internal ) {
                        $item[ $flag ] = true;
                    }
                }
            }

            $out[] = $item;
        }
        return $out;
    }

    /**
     * Remove `conditions` from each item before sending to the browser.
     *
     * @param array<int, array<string, mixed>> $items Modals.
     * @return array<int, array<string, mixed>>
     */
    private function strip_conditions( array $items ) {
        $out = [];
        foreach ( $items as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            unset( $item['conditions'] );
            $out[] = $item;
        }
        return $out;
    }

    /**
     * Resolve JSON URL from constant, the default remote feed, or filter.
     * Filter returning '' uses the bundled sample file.
     *
     * @return string
     */
    private function get_feed_url() {
        if ( \defined( 'LLMAGNET_PROMO_MODAL_JSON_URL' ) && \LLMAGNET_PROMO_MODAL_JSON_URL ) {
            $url = (string) \LLMAGNET_PROMO_MODAL_JSON_URL;
        } else {
            $url = self::DEFAULT_FEED_URL;
        }
        /**
         * Filter the promo modal JSON URL. Return '' to use the bundled sample file.
         *
         * @param string $url Default URL.
         */
        $url = \apply_filters( 'llmagnet_promo_modal_json_url', $url );
        return is_string( $url ) ? trim( $url ) : '';
    }

    /**
     * @param string $url Resolved feed URL.
     * @return string
     */
    private function cache_key_for_url( $url ) {
        return self::CACHE_KEY . '_' . md5( (string) $url );
    }
}
