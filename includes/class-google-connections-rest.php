<?php
/**
 * Admin REST for the Connections page (GA4 + GSC).
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST endpoints consumed by the Connections React page.
 */
class Google_Connections_REST {

	const REST_NAMESPACE = 'llm-analytics/v1';

	/**
	 * Hook route registration.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'rest_api_init', [ $this, 'register_rest_routes' ] );
	}

	/**
	 * Register /connections/* routes.
	 *
	 * @return void
	 */
	public function register_rest_routes(): void {
		$permission = static function () {
			return current_user_can( 'manage_options' );
		};

		register_rest_route(
			self::REST_NAMESPACE,
			'/connections/status',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_status' ],
				'permission_callback' => $permission,
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/connections/dashboard',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_dashboard' ],
				'permission_callback' => $permission,
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/connections/oauth/start',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_start_oauth' ],
				'permission_callback' => $permission,
				'args'                => [
					'source' => [
						'required' => true,
						'type'     => 'string',
						'enum'     => [ Google_Connections::SOURCE_GA4, Google_Connections::SOURCE_GSC ],
					],
				],
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/connections/disconnect',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_disconnect' ],
				'permission_callback' => $permission,
				'args'                => [
					'source' => [
						'required' => true,
						'type'     => 'string',
						'enum'     => [ Google_Connections::SOURCE_GA4, Google_Connections::SOURCE_GSC ],
					],
				],
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/connections/property',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_set_property' ],
				'permission_callback' => $permission,
				'args'                => [
					'source' => [
						'required' => true,
						'type'     => 'string',
						'enum'     => [ Google_Connections::SOURCE_GA4, Google_Connections::SOURCE_GSC ],
					],
					'property_id' => [
						'required' => true,
						'type'     => 'string',
					],
					'property_name' => [
						'required' => true,
						'type'     => 'string',
					],
				],
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/connections/sync',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_sync_dashboard' ],
				'permission_callback' => $permission,
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/connections/properties',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_list_properties' ],
				'permission_callback' => $permission,
				'args'                => [
					'source' => [
						'required' => true,
						'type'     => 'string',
						'enum'     => [ Google_Connections::SOURCE_GA4, Google_Connections::SOURCE_GSC ],
					],
				],
			]
		);
	}

	/**
	 * @return \WP_REST_Response
	 */
	public function rest_get_status(): \WP_REST_Response {
		return rest_ensure_response( Google_Connections::get_status() );
	}

	/**
	 * @return \WP_REST_Response
	 */
	public function rest_get_dashboard(): \WP_REST_Response {
		return rest_ensure_response( Google_Connections::get_dashboard() );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_start_oauth( \WP_REST_Request $request ) {
		$result = Google_Connections::start_oauth( (string) $request->get_param( 'source' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_disconnect( \WP_REST_Request $request ) {
		$result = Google_Connections::disconnect( (string) $request->get_param( 'source' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( [ 'success' => true ] );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_set_property( \WP_REST_Request $request ) {
		$result = Google_Connections::set_property(
			(string) $request->get_param( 'source' ),
			(string) $request->get_param( 'property_id' ),
			(string) $request->get_param( 'property_name' )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( Google_Connections::get_status() );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_sync_dashboard( \WP_REST_Request $request ) {
		unset( $request );
		$result = Google_Connections_Sync::sync_all();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_list_properties( \WP_REST_Request $request ) {
		$source = (string) $request->get_param( 'source' );
		$items  = Google_Connections::list_properties( $source );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		return rest_ensure_response(
			[
				'items' => $items,
			]
		);
	}
}
