<?php
/**
 * Serialises the updates of one order across requests: the webhook and the
 * thank-you page can learn of the same payment at the same moment.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OrderLock {

	private const WAIT_SECONDS = 15;

	/**
	 * Runs $fn with a fresh copy of the order while holding a MySQL named
	 * lock for it.
	 *
	 * @template T
	 * @param callable(\WC_Order): T $fn
	 * @return T|null Null when the order no longer exists.
	 */
	public static function run( int $order_id, callable $fn ) {
		global $wpdb;

		$name = 'repejo_wc_order_' . $order_id;
		$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::WAIT_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		try {
			self::forget_cached( $order_id );
			$order = wc_get_order( $order_id );

			return $order instanceof \WC_Order ? $fn( $order ) : null;
		} finally {
			if ( '1' === (string) $got ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
	}

	/**
	 * wc_get_order() returns the copy this request loaded earlier, which
	 * misses what another request saved meanwhile.
	 */
	private static function forget_cached( int $order_id ): void {
		if ( class_exists( \Automattic\WooCommerce\Caches\OrderCache::class ) && function_exists( 'wc_get_container' ) ) {
			wc_get_container()->get( \Automattic\WooCommerce\Caches\OrderCache::class )->remove( $order_id );
		}
		wp_cache_delete( $order_id, 'orders' );
		wp_cache_delete( $order_id, 'posts' );
		wp_cache_delete( $order_id, 'post_meta' );
	}
}
