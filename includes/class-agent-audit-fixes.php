<?php
/**
 * Free-owned Agent-Ready one-click fixes.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applies Free-capable audit fix actions.
 */
class Agent_Audit_Fixes {

	/**
	 * Run one Free-owned fix. Returns null when the action is unknown here.
	 *
	 * @param Agent_Audit $audit  Audit instance.
	 * @param string      $action Fix action id.
	 * @return null|true|\WP_Error
	 */
	public static function apply( Agent_Audit $audit, string $action ) {
		switch ( $action ) {
			case 'enable_robots_ai_rules':
				$audit->set_readiness_toggle( 'robots_ai_rules', true );
				return true;

			case 'enable_content_signal':
				$audit->set_readiness_toggle( 'robots_ai_rules', true );
				$signal            = $audit->robots_txt()->get_content_signal_settings();
				$signal['enabled'] = true;
				update_option( Robots_Txt::OPTION_CONTENT_SIGNAL, $signal, false );
				return true;

			case 'enable_well_known':
				$audit->set_readiness_toggle( 'well_known', true );
				return true;

			case 'regenerate_llms_txt':
				$generator = $audit->generator();
				if ( method_exists( $generator, 'start_batched_generation' ) ) {
					$generator->start_batched_generation();
				} else {
					$generator->generate_all();
				}
				return true;

			case 'generate_llms_full':
				$audit->generator()->generate_llms_full();
				return true;

			case 'enable_markdown_endpoints':
				$audit->set_readiness_toggle( 'markdown_endpoints', true );
				return true;

			case 'enable_link_headers':
				$audit->set_readiness_toggle( 'link_headers', true );
				return true;

			case 'enable_og_fill':
				$audit->set_readiness_toggle( 'og_fill', true );
				return true;

			case 'enable_canonical_fill':
				update_option( Open_Graph::OPTION_CANONICAL_FILL, true, false );
				return true;

			case 'restore_feed_links':
				update_option( Link_Headers::OPTION_RESTORE_FEED_LINKS, true, false );
				add_theme_support( 'automatic-feed-links' );
				return true;

			case 'enable_security_headers':
				$audit->set_readiness_toggle( 'security_headers', true );
				return true;

			case 'enable_hsts':
				$audit->set_readiness_toggle( 'security_headers', true );
				$sh_settings         = Security_Headers::get_settings();
				$sh_settings['hsts'] = true;
				update_option( Security_Headers::OPTION, $sh_settings, false );
				return true;

			case 'enable_csp_report':
				$audit->set_readiness_toggle( 'security_headers', true );
				$sh_settings               = Security_Headers::get_settings();
				$sh_settings['csp_report'] = true;
				update_option( Security_Headers::OPTION, $sh_settings, false );
				Security_Headers::generate_starter_csp();
				return true;

			case 'enable_indexnow':
				if ( IndexNow::handled_externally() ) {
					return new \WP_Error( 'handled_externally', 'IndexNow is already provided by another SEO plugin.', [ 'status' => 400 ] );
				}
				$audit->set_readiness_toggle( 'indexnow', true );
				Agent_Readiness_Options::get_or_create_indexnow_key();
				return true;

			default:
				return null;
		}
	}
}
