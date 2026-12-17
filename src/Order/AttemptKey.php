<?php
/**
 * The Idempotency-Key of a payment session request. A retry of a request
 * that created no session (a timeout or a network error) with the same body
 * sends the same key, so Repejo cannot create a second session for it. A new
 * attempt, after a session was created or when the body changed, gets a new
 * key.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AttemptKey {

	/**
	 * The attempt number for the next request. `$unanswered` is the
	 * fingerprint of the last request that created no session, '' when the
	 * last request created one.
	 */
	public static function attempt( int $last_attempt, string $unanswered, string $fingerprint ): int {
		if ( $last_attempt > 0 && '' !== $unanswered && $unanswered === $fingerprint ) {
			return $last_attempt;
		}

		return $last_attempt + 1;
	}

	/**
	 * Repejo answers a key it has seen with another body with 422
	 * idempotency_key_reused, so the whole body decides whether a request is
	 * a retry.
	 *
	 * @param array<string, mixed> $body The payment session request.
	 */
	public static function fingerprint( array $body ): string {
		return hash( 'sha256', (string) json_encode( $body ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
	}

	public static function key( string $order_key, int $attempt ): string {
		return $order_key . '-' . $attempt;
	}
}
