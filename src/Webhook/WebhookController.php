<?php
/**
 * POST /wp-json/repejo/v1/webhook: receives Repejo webhook events and updates
 * the order they belong to.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Webhook;

use Repejo\WooCommerce\Log;
use Repejo\WooCommerce\Order\Meta;
use Repejo\WooCommerce\Order\OrderLock;
use Repejo\WooCommerce\Order\OrderUpdater;
use Repejo\WooCommerce\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WebhookController {

	private const NAMESPACE      = 'repejo/v1';
	private const ROUTE          = '/webhook';
	private const KEPT_EVENT_IDS = 50;

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	public function register_route(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle' ),
				// Authenticated by the Repejo-Signature header in handle().
				'permission_callback' => '__return_true',
			)
		);
	}

	public function handle( \WP_REST_Request $request ): \WP_REST_Response {
		$raw = (string) $request->get_body();
		if ( ! SignatureVerifier::verify( $raw, $request->get_header( 'repejo-signature' ), Settings::get( 'webhook_secret' ) ) ) {
			Log::warning( 'Webhook rejected: invalid signature.' );
			return new \WP_REST_Response( array( 'error' => 'invalid_signature' ), 401 );
		}

		$event = json_decode( $raw, true );
		if ( ! is_array( $event ) || ! isset( $event['event_type'] ) || ! is_string( $event['event_type'] ) || ! isset( $event['data'] ) || ! is_array( $event['data'] ) ) {
			Log::warning( 'Webhook rejected: malformed body.' );
			return new \WP_REST_Response( array( 'error' => 'malformed_body' ), 400 );
		}

		$type     = $event['event_type'];
		$data     = $event['data'];
		$event_id = (string) $request->get_header( 'x-repejo-event-id' );

		$order = $this->find_order( $type, $data );
		if ( null === $order ) {
			return $this->ignored( $type, $event_id, 'no matching order' );
		}

		$decision = OrderLock::run(
			$order->get_id(),
			static function ( \WC_Order $order ) use ( $type, $data, $event_id ): ?Decision {
				$seen = $order->get_meta( Meta::EVENT_IDS );
				$seen = is_array( $seen ) ? $seen : array();
				if ( '' !== $event_id && in_array( $event_id, $seen, true ) ) {
					return null;
				}

				$decision = EventMapper::decide( $type, $data, OrderUpdater::state( $order ) );

				if ( '' !== $event_id ) {
					$seen[] = $event_id;
					$order->update_meta_data( Meta::EVENT_IDS, array_slice( $seen, -self::KEPT_EVENT_IDS ) );
				}
				OrderUpdater::apply( $order, $decision );

				return $decision;
			}
		);
		if ( null === $decision ) {
			return $this->ignored( $type, $event_id, sprintf( 'order %d: duplicate event', $order->get_id() ) );
		}

		Log::info(
			sprintf(
				'Webhook %s %s: order %d %s%s.',
				$type,
				$event_id,
				$order->get_id(),
				$decision->action,
				Decision::IGNORE === $decision->action ? ' (' . $decision->message . ')' : ''
			)
		);

		return new \WP_REST_Response( array( 'result' => $decision->result() ), 200 );
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function find_order( string $type, array $data ): ?\WC_Order {
		if ( 0 === strpos( $type, 'receivable.' ) && isset( $data['id'] ) && is_string( $data['id'] ) && '' !== $data['id'] ) {
			$orders = wc_get_orders(
				array(
					'limit'          => 1,
					'payment_method' => array_values( Settings::GATEWAYS ),
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => Meta::RECEIVABLE_ID,
							'value' => $data['id'],
						),
					),
				)
			);
			if ( is_array( $orders ) && isset( $orders[0] ) && $orders[0] instanceof \WC_Order && Settings::is_gateway( (string) $orders[0]->get_payment_method() ) ) {
				return $orders[0];
			}
		}

		$metadata = isset( $data['metadata'] ) && is_array( $data['metadata'] ) ? $data['metadata'] : array();
		$order_id = isset( $metadata['wc_order_id'] ) && is_string( $metadata['wc_order_id'] ) ? absint( $metadata['wc_order_id'] ) : 0;
		if ( 0 === $order_id ) {
			return null;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || ! Settings::is_gateway( (string) $order->get_payment_method() ) ) {
			return null;
		}

		$key = isset( $metadata['wc_order_key'] ) && is_string( $metadata['wc_order_key'] ) ? $metadata['wc_order_key'] : '';
		if ( ! hash_equals( (string) $order->get_order_key(), $key ) ) {
			return null;
		}

		return $order;
	}

	private function ignored( string $type, string $event_id, string $reason ): \WP_REST_Response {
		Log::info( sprintf( 'Webhook %s %s ignored: %s.', $type, $event_id, $reason ) );

		return new \WP_REST_Response( array( 'result' => 'ignored' ), 200 );
	}
}
