<?php
/**
 * A CounterStore in WordPress transients, shared by every visitor.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Address;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TransientStore implements CounterStore {

	public function get( string $key ): ?array {
		$value = get_transient( $key );

		return is_array( $value ) ? $value : null;
	}

	public function set( string $key, array $value, int $ttl ): void {
		set_transient( $key, $value, $ttl );
	}
}
