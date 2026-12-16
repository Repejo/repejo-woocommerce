<?php
/**
 * Sends one HTTP request. Kept behind an interface so the client can be
 * tested without WordPress.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Transport {

	/**
	 * @param array<string, string> $headers
	 * @return array{status: int, body: string}
	 * @throws ApiException When the request cannot be sent (network, timeout).
	 */
	public function request( string $method, string $url, array $headers, ?string $body ): array;
}
