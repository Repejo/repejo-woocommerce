<?php
/**
 * Where Extras keeps the buyer's choice and the last quote: the
 * WooCommerce session.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface ExtrasStore {

	/**
	 * @return mixed The stored value, null when none.
	 */
	public function get( string $key );

	/**
	 * @param mixed $value
	 */
	public function set( string $key, $value ): void;
}
