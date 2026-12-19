<?php
/**
 * Alt text manager.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Image and alt-text helpers used by the admin shell.
 */
class Alt_Text_Manager {

	/**
	 * @param Generator $generator Generator instance.
	 */
	public function __construct( Generator $generator ) {
		do_action( 'llmagnet_alt_text_construct', $generator );
	}

	/**
	 * @return void
	 */
	public function init() {
		do_action( 'llmagnet_alt_text_init' );
	}

	/**
	 * Attachment data for the dashboard's LLM-response image card.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<string, mixed>|null
	 */
	public function get_image_data( $attachment_id ) {
		$url = wp_get_attachment_url( $attachment_id );
		if ( ! $url ) {
			return null;
		}

		$src = wp_get_attachment_image_src( $attachment_id, 'medium' );

		$data = [
			'id'          => $attachment_id,
			'url'         => $url,
			'preview_url' => $src ? $src[0] : $url,
			'width'       => $src ? $src[1] : null,
			'height'      => $src ? $src[2] : null,
		];

		/**
		 * Attachment payload for the LLM-response image.
		 *
		 * @param array<string, mixed> $data          Image data.
		 * @param int                  $attachment_id Attachment ID.
		 */
		return apply_filters( 'llmagnet_alt_text_image_data', $data, $attachment_id );
	}
}
