<?php
/**
 * Local-only plan override for development and QA.
 *
 * Reads plugin-root `.env.local` (gitignored). Never active on production
 * unless LLMAGNET_LOCAL_DEV=true is set explicitly.
 *
 * @package LLMagnet_AI_SEO_Optimizer
 */

namespace LLMagnet_AI_SEO_Optimizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses `.env.local` and exposes a plan payload for Admin_WP_Helper.
 */
class Local_Plan {

	/** @var array<string, string>|null */
	private static $env = null;

	/** @var array<string, mixed>|null|false */
	private static $override = false;

	/** @var list<string> */
	private const VALID_PLANS = [ 'free', 'pro', 'plus', 'enterprise' ];

	/**
	 * Whether a local plan override is active.
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		return null !== self::get_override();
	}

	/**
	 * Plan payload matching Admin_WP_Helper::get_plan_data() shape, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_override(): ?array {
		if ( false !== self::$override ) {
			return self::$override;
		}

		self::$override = null;

		if ( ! self::is_local_dev_enabled() ) {
			return null;
		}

		$plan = strtolower( self::env_value( 'LLMAGNET_PLAN', '' ) );
		if ( ! in_array( $plan, self::VALID_PLANS, true ) ) {
			return null;
		}

		$is_trial  = self::env_bool( 'LLMAGNET_IS_TRIAL', false );
		$is_paying = self::env_bool(
			'LLMAGNET_IS_PAYING',
			in_array( $plan, [ 'pro', 'plus', 'enterprise' ], true ) && ! $is_trial
		);

		$trial_ends = null;
		if ( $is_trial ) {
			$days_left  = (int) self::env_value( 'LLMAGNET_TRIAL_DAYS_LEFT', '14' );
			$trial_ends = gmdate( 'c', time() + ( max( 0, $days_left ) * DAY_IN_SECONDS ) );
		}

		self::$override = [
			'is_premium' => 'free' !== $plan || $is_trial,
			'plan_name'  => $plan,
			'plan_title' => self::plan_title( $plan ),
			'is_paying'  => $is_paying,
			'is_trial'   => $is_trial,
			'trial_ends' => $trial_ends,
			'_local_override' => true,
		];

		return self::$override;
	}

	/**
	 * @param string $plan Plan slug.
	 * @return string
	 */
	private static function plan_title( string $plan ): string {
		$titles = [
			'free'       => 'Free Version',
			'pro'        => 'Pro Version',
			'plus'       => 'Plus Version',
			'enterprise' => 'Enterprise Version',
		];

		return $titles[ $plan ] ?? 'Free Version';
	}

	/**
	 * @return bool
	 */
	private static function is_local_dev_enabled(): bool {
		return self::env_bool( 'LLMAGNET_LOCAL_DEV', false );
	}

	/**
	 * @param string $key Env key.
	 * @param string $default Default when missing.
	 * @return string
	 */
	private static function env_value( string $key, string $default = '' ): string {
		$env = self::load_env();
		return $env[ $key ] ?? $default;
	}

	/**
	 * @param string $key Env key.
	 * @param bool   $default Default when missing.
	 * @return bool
	 */
	private static function env_bool( string $key, bool $default = false ): bool {
		$value = self::env_value( $key, '' );
		if ( '' === $value ) {
			return $default;
		}

		return in_array( strtolower( $value ), [ '1', 'true', 'yes', 'on' ], true );
	}

	/**
	 * @return array<string, string>
	 */
	private static function load_env(): array {
		if ( null !== self::$env ) {
			return self::$env;
		}

		self::$env = [];

		if ( ! defined( 'LLMAGNET_AISEO_PLUGIN_DIR' ) ) {
			return self::$env;
		}

		$file = LLMAGNET_AISEO_PLUGIN_DIR . '.env.local';
		if ( ! is_readable( $file ) ) {
			return self::$env;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local dev file only.
		$contents = file_get_contents( $file );
		if ( false === $contents ) {
			return self::$env;
		}

		foreach ( preg_split( '/\R/', $contents ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}

			$equals = strpos( $line, '=' );
			if ( false === $equals ) {
				continue;
			}

			$key   = trim( substr( $line, 0, $equals ) );
			$value = trim( substr( $line, $equals + 1 ) );
			$value = trim( $value, " \t\"'" );

			if ( '' !== $key ) {
				self::$env[ $key ] = $value;
			}
		}

		return self::$env;
	}
}
