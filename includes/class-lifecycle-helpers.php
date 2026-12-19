<?php
/**
 * Lifecycle Email Helpers
 *
 * Centralized helpers for lifecycle email system.
 * Handles recipient resolution.
 *
 * @package LLMagnet
 * @since 1.0.0
 */

namespace LLMagnet\Lifecycle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve the transactional recipient email address
 *
 * Resolution order:
 * 1. llmagnet_report_email (if valid)
 * 2. admin_email (fallback)
 *
 * @return string Email address or empty string
 */
function resolve_transactional_recipient() {
	$recipient = get_option( 'llmagnet_report_email', '' );
	$resolved  = extract_first_valid_email( $recipient );
	if ( ! empty( $resolved ) ) {
		return $resolved;
	}

	$admin_email = get_option( 'admin_email', '' );
	return extract_first_valid_email( $admin_email );
}

/**
 * Extract the first valid email address from a string.
 *
 * Supports comma-separated values in `llmagnet_report_email`.
 *
 * @param string $raw_value Raw email string.
 *
 * @return string
 */
function extract_first_valid_email( $raw_value ) {
	if ( ! is_string( $raw_value ) || '' === trim( $raw_value ) ) {
		return '';
	}

	$candidates = array_map( 'trim', explode( ',', $raw_value ) );

	foreach ( $candidates as $candidate ) {
		$sanitized = sanitize_email( $candidate );
		if ( ! empty( $sanitized ) && is_email( $sanitized ) ) {
			return $sanitized;
		}
	}

	return '';
}
