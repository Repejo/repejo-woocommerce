<?php
/**
 * Verifies the Repejo-Signature header: "sha256=<hex>", an HMAC-SHA256 of the
 * raw request body made with the webhook endpoint's secret key.
 *
 * Repejo signs only the body, and retries the same body for about twelve
 * days, so there is no timestamp to bound. A replayed delivery is harmless:
 * the handler deduplicates on X-Repejo-Event-ID and every action is idempotent.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Webhook;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SignatureVerifier {

	public static function sign( string $raw_body, string $secret ): string {
		return 'sha256=' . hash_hmac( 'sha256', $raw_body, $secret );
	}

	public static function verify( string $raw_body, ?string $header, string $secret ): bool {
		if ( '' === $secret || null === $header ) {
			return false;
		}

		$header = trim( $header );
		if ( ! preg_match( '/^sha256=[0-9a-f]{64}$/', $header ) ) {
			return false;
		}

		return hash_equals( self::sign( $raw_body, $secret ), $header );
	}
}
