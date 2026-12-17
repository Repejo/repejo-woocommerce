<?php
/**
 * Where LookupLimits keeps a count: the WooCommerce session or a transient.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Address;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface CounterStore {

	/**
	 * @return array<string, int>|null
	 */
	public function get( string $key ): ?array;

	/**
	 * @param array<string, int> $value
	 * @param int                $ttl Seconds to keep it; 0 for as long as the store lives.
	 */
	public function set( string $key, array $value, int $ttl ): void;
}
