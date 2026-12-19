<?php
/**
 * llms-full.txt content builder.
 *
 * The body is assembled per request (or when the Generator refreshes its
 * cache) and stored in a transient. Nothing here writes the web root.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Builds the llms-full.txt body from published, exportable posts.
 */
class Llms_Full {

    /**
     * Boot hook for Main.
     *
     * Delivery is registered by Llms_Txt_Endpoints and the body is stored by
     * Generator. This method is side-effect free so Main can always call it.
     *
     * @return void
     */
    public static function init(): void {
    }

    /**
     * Whether settings ask for llms-full.txt.
     *
     * @param array $settings Plugin settings.
     * @return bool
     */
    public static function is_enabled( array $settings ): bool {
        return ! empty( $settings['generate_full'] );
    }

    /**
     * Build the llms-full.txt body.
     *
     * @param array $settings Plugin settings.
     * @return array{content: string, post_count: int}
     */
    public static function build_content( array $settings ): array {
        $generator  = new Generator();
        $post_types = isset( $settings['post_types'] ) && is_array( $settings['post_types'] )
            ? $settings['post_types']
            : [ 'post', 'page' ];
        $max_posts  = isset( $settings['llms_full_max_posts'] ) ? (int) $settings['llms_full_max_posts'] : 200;
        if ( $max_posts < 1 ) {
            $max_posts = 200;
        }

        $query = new \WP_Query(
            [
                'post_type'              => $post_types,
                'post_status'            => 'publish',
                'has_password'           => false,
                'posts_per_page'         => $max_posts,
                'orderby'                => 'modified',
                'order'                  => 'DESC',
                'meta_query'             => $generator->export_exclude_meta_query(),
                'no_found_rows'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]
        );

        $blocks     = '';
        $post_count = 0;
        foreach ( $query->posts as $post ) {
            if ( ! $post instanceof \WP_Post ) {
                continue;
            }
            $block = self::build_post_block( $post, $generator );
            if ( '' === $block ) {
                continue;
            }
            $blocks .= $block;
            $post_count++;
        }

        return [
            'content'    => self::build_header( $post_count ) . $blocks,
            'post_count' => $post_count,
        ];
    }

    /**
     * @param int $post_count Included posts.
     * @return string
     */
    private static function build_header( int $post_count ): string {
        $header  = '# ' . get_bloginfo( 'name' ) . " — Full Content\n\n";
        $header .= "> Complete content index for LLM consumption\n";
        $header .= '> Generated: ' . current_time( 'Y-m-d' ) . ' | Posts: ' . $post_count . "\n\n";
        $header .= "---\n\n";
        return $header;
    }

    /**
     * @param \WP_Post  $post      Post.
     * @param Generator $generator Export gate.
     * @return string
     */
    private static function build_post_block( \WP_Post $post, Generator $generator ): string {
        if ( ! $generator->is_post_exportable( $post ) ) {
            return '';
        }

        $raw  = apply_filters( 'the_content', $post->post_content );
        $text = wp_strip_all_tags( $raw );
        $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

        return '## ' . get_the_title( $post ) . "\n"
            . 'URL: ' . get_permalink( $post ) . "\n"
            . 'Type: ' . $post->post_type . "\n"
            . 'Modified: ' . get_the_modified_date( 'Y-m-d', $post ) . "\n\n"
            . trim( $text ) . "\n\n---\n\n";
    }
}
