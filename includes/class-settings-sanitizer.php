<?php
/**
 * Settings Sanitizer class
 *
 * Single canonical sanitizer for the main plugin settings option
 * (Generator::OPTION_NAME / llmagnet_ai_seo_optimizer_settings), used by
 * every write path: the Settings API register_setting() callback and the
 * llmagnet_ai_seo_save_settings AJAX endpoint (improvement plan P2-1.5).
 * Logic is moved verbatim from Admin::sanitize_settings() — no option
 * renames, no semantic changes to accepted values.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Canonical sanitization for the llmagnet_ai_seo_optimizer_settings option
 */
class Settings_Sanitizer {

    /**
     * Sanitize settings
     *
     * @param array $input Settings input
     * @return array
     */
    public static function sanitize($input) {
        $sanitized = [];

        $requested_types = isset($input['post_types']) && is_array($input['post_types'])
            ? array_map('sanitize_text_field', $input['post_types'])
            : ['post', 'page'];

        // Any public post type may be exported. Attachments are excluded because
        // the export pipeline skips them (see Generator).
        $allowed_types = array_values( array_diff( array_keys( get_post_types( [ 'public' => true ] ) ), [ 'attachment' ] ) );
        $sanitized['post_types'] = array_values( array_intersect( $requested_types, $allowed_types ) );
        if ( empty( $sanitized['post_types'] ) ) {
            $sanitized['post_types'] = [ 'post', 'page' ];
        }

        // Sanitize full content checkbox
        $sanitized['full_content'] = isset($input['full_content']) ? llmagnet_sanitize_bool($input['full_content']) : true;

        // Sanitize days to include. 0 means "everything"; never coerce junk to 0.
        $sanitized['days_to_include'] = isset($input['days_to_include'])
            ? llmagnet_positive_int($input['days_to_include'], 365)
            : 365;

        // Sanitize delete on uninstall
        $sanitized['delete_on_uninstall'] = isset($input['delete_on_uninstall'])
            ? llmagnet_sanitize_bool($input['delete_on_uninstall'])
            : false;

        // Sanitize report email
        if (isset($input['report_email']) && is_string($input['report_email'])) {
            $email = sanitize_email($input['report_email']);
            if (!empty($email)) {
                $sanitized['report_email'] = $email;
            }
        }

        $sanitized = apply_filters( 'llmagnet_sanitize_premium_settings', $sanitized, $input );

        // Sanitize LLMs.txt enhancement settings
        $sanitized['llms_txt_custom_intro'] = isset($input['llms_txt_custom_intro'])
            ? sanitize_textarea_field($input['llms_txt_custom_intro'])
            : '';

        $sanitized['llms_txt_show_excerpts'] = isset($input['llms_txt_show_excerpts'])
            ? llmagnet_sanitize_bool($input['llms_txt_show_excerpts'])
            : true;

        $sanitized['llms_txt_excerpt_length'] = isset($input['llms_txt_excerpt_length'])
            ? llmagnet_positive_int($input['llms_txt_excerpt_length'], 150)
            : 150;

        $sanitized['llms_txt_max_per_section'] = isset($input['llms_txt_max_per_section'])
            ? llmagnet_positive_int($input['llms_txt_max_per_section'], 50)
            : 50;

        $sanitized['llms_txt_show_prices'] = isset($input['llms_txt_show_prices'])
            ? llmagnet_sanitize_bool($input['llms_txt_show_prices'])
            : true;

        $sanitized['llms_txt_group_by_type'] = isset($input['llms_txt_group_by_type'])
            ? llmagnet_sanitize_bool($input['llms_txt_group_by_type'])
            : true;

        $sanitized['llms_txt_show_author'] = isset($input['llms_txt_show_author'])
            ? llmagnet_sanitize_bool($input['llms_txt_show_author'])
            : true;

        $sanitized['generate_full'] = isset( $input['generate_full'] )
            ? llmagnet_sanitize_bool( $input['generate_full'] )
            : false;

        $sanitized['llms_full_max_posts'] = isset($input['llms_full_max_posts'])
            ? llmagnet_positive_int($input['llms_full_max_posts'], 200)
            : 200;

        return $sanitized;
    }
}
