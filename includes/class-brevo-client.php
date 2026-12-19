<?php
/**
 * First-party lifecycle client.
 *
 * Posts contact and event payloads to api.llmagnet.com. The vendor Brevo key
 * stays on that server — this plugin never ships or stores it.
 *
 * @package LLMagnet
 */

namespace LLMagnet\Lifecycle;

use LLMagnet_AI_SEO_Optimizer\Privacy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Brevo_Client class
 */
class Brevo_Client {

	const API_BASE_URL = 'https://api.llmagnet.com/lifecycle';

	const REQUEST_TIMEOUT = 15;

	/**
	 * Whether email consent is on (required before any outbound request).
	 *
	 * @return bool
	 */
	public function is_configured() {
		return class_exists( Privacy::class ) && Privacy::is_email_consent_enabled();
	}

	/**
	 * Unsubscribe the site-owner contact. Allowed after consent is revoked.
	 *
	 * @param string $email Contact email address.
	 * @return array
	 */
	public function unsubscribe_contact( $email ) {
		$payload          = $this->allowed_payload( $email );
		$payload['event'] = 'unsubscribe';
		return $this->post_lifecycle( 'event', $payload, true );
	}

	/**
	 * Create or update the site-owner contact via the first-party broker.
	 *
	 * @param string $email            Contact email address.
	 * @param array  $attributes       Unused (payload is allowlisted).
	 * @param array  $list_ids         Unused.
	 * @param array  $unlink_list_ids  Unused.
	 *
	 * @return array
	 */
	public function upsert_contact( $email, array $attributes = [], array $list_ids = [], array $unlink_list_ids = [] ) {
		unset( $attributes, $list_ids, $unlink_list_ids );
		return $this->post_lifecycle( 'contact', $this->allowed_payload( $email ) );
	}

	/**
	 * Send a lifecycle event (maps to a vendor email on the broker).
	 *
	 * @param string $to          Recipient email address.
	 * @param int    $template_id Unused locally; broker maps the event key.
	 * @param array  $params      May include email_key / event.
	 * @param array  $tags        First tag is used as the event key when set.
	 *
	 * @return array
	 */
	public function send_template( $to, $template_id, array $params = [], array $tags = [] ) {
		unset( $template_id );
		$event = '';
		if ( ! empty( $params['email_key'] ) && is_string( $params['email_key'] ) ) {
			$event = sanitize_key( $params['email_key'] );
		} elseif ( ! empty( $tags[0] ) && is_string( $tags[0] ) ) {
			$event = sanitize_key( $tags[0] );
		}
		if ( '' === $event ) {
			$event = 'lifecycle_email';
		}

		$payload          = $this->allowed_payload( $to );
		$payload['event'] = $event;

		return $this->post_lifecycle( 'event', $payload );
	}

	/**
	 * Documented-only fields from the readme Brevo section.
	 *
	 * @param string $email Recipient / admin email.
	 * @return array
	 */
	private function allowed_payload( $email ) {
		$email = sanitize_email( $email );
		$onboarding = get_option( 'llmagnet_onboarding_state', [] );
		$score      = get_option( 'llmagnet_visibility_score', [] );

		return [
			'email'                 => $email,
			'site_name'             => wp_specialchars_decode( get_bloginfo( 'name' ) ),
			'site_url'              => home_url( '/' ),
			'plugin_version'        => defined( 'LLMAGNET_AISEO_VERSION' ) ? LLMAGNET_AISEO_VERSION : '',
			'onboarding_completed'  => ! empty( $onboarding['completed'] ),
			'visibility_score'      => isset( $score['score'] ) ? intval( $score['score'] ) : 0,
			'plan_name'             => 'free',
		];
	}

	/**
	 * POST to /lifecycle/{contact|event}.
	 *
	 * @param string $path    contact|event.
	 * @param array  $payload Allowlisted body.
	 * @return array
	 */
	private function post_lifecycle( $path, array $payload, $force = false ) {
		if ( ! $force && ! $this->is_configured() ) {
			return $this->error_response( 'NO_CONSENT', 'Email consent is required before contacting the lifecycle service.' );
		}

		$email = isset( $payload['email'] ) ? sanitize_email( $payload['email'] ) : '';
		if ( ! is_email( $email ) ) {
			return $this->error_response( 'INVALID_EMAIL', 'Invalid email address' );
		}

		$url = self::API_BASE_URL . '/' . $path;

		$response = wp_remote_post(
			$url,
			[
				'timeout'     => self::REQUEST_TIMEOUT,
				'redirection' => 5,
				'headers'     => [
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				],
				'body'        => wp_json_encode( $payload ),
			]
		);

		if ( is_wp_error( $response ) ) {
			return $this->error_response( 'NETWORK_ERROR', $response->get_error_message() );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status >= 400 ) {
			$message = is_array( $data ) && isset( $data['message'] ) ? (string) $data['message'] : ( 'HTTP ' . $status );
			return $this->error_response( 'API_ERROR_' . $status, $message );
		}

		$provider_id = '';
		if ( is_array( $data ) && isset( $data['id'] ) ) {
			$provider_id = (string) $data['id'];
		} elseif ( is_array( $data ) && isset( $data['messageId'] ) ) {
			$provider_id = (string) $data['messageId'];
		}

		return [
			'success'             => true,
			'provider_message_id' => $provider_id,
			'provider_id'         => $provider_id,
			'error_code'          => '',
			'error_message'       => '',
			'data'                => is_array( $data ) ? $data : [],
		];
	}

	/**
	 * @param string $error_code    Error code.
	 * @param string $error_message Error message.
	 * @return array
	 */
	private function error_response( $error_code = '', $error_message = '' ) {
		return [
			'success'             => false,
			'provider_message_id' => '',
			'provider_id'         => '',
			'error_code'          => $error_code,
			'error_message'       => $error_message,
			'data'                => [],
		];
	}
}
