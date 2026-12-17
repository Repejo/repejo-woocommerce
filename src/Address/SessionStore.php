<?php
/**
 * A CounterStore in the buyer's WooCommerce session.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Address;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SessionStore implements CounterStore {

	/** @var \WC_Session */
	private $session;

	public function __construct( \WC_Session $session ) {
		$this->session = $session;
	}

	public function get( string $key ): ?array {
		$value = $this->session->get( $key );

		return is_array( $value ) ? $value : null;
	}

	public function set( string $key, array $value, int $ttl ): void {
		$this->session->set( $key, $value );
	}
}
