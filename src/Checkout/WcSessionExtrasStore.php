<?php
/**
 * An ExtrasStore in the buyer's WooCommerce session.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WcSessionExtrasStore implements ExtrasStore {

	public function get( string $key ) {
		return WC()->session ? WC()->session->get( $key ) : null;
	}

	public function set( string $key, $value ): void {
		if ( WC()->session ) {
			WC()->session->set( $key, $value );
		}
	}
}
