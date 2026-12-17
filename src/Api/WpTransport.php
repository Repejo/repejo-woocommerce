<?php
/**
 * Transport over the WordPress HTTP API.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WpTransport implements Transport {

	private const TIMEOUT_SECONDS = 20;

	public function request( string $method, string $url, array $headers, ?string $body ): array {
		$args = array(
			'method'  => $method,
			'headers' => $headers,
			'timeout' => self::TIMEOUT_SECONDS,
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			throw new ApiException( 0, 'network_error', $response->get_error_code() );
		}

		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => (string) wp_remote_retrieve_body( $response ),
		);
	}
}
