<?php
/**
 * Maps an order to the body of POST /api/v1/payment_session.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SessionPayloadBuilder {

	public const DEFAULT_EXPIRES_IN = 3600;
	public const MIN_EXPIRES_IN     = 60;

	/**
	 * Seconds until the session expires: the shop's "Hold stock (minutes)"
	 * setting, after which WooCommerce cancels an unpaid order, or one hour
	 * when that setting is empty.
	 *
	 * @param mixed $hold_stock_minutes Value of the woocommerce_hold_stock_minutes option.
	 */
	public static function expires_in( $hold_stock_minutes ): int {
		if ( ! is_numeric( $hold_stock_minutes ) || '' === trim( (string) $hold_stock_minutes ) ) {
			return self::DEFAULT_EXPIRES_IN;
		}

		return max( self::MIN_EXPIRES_IN, (int) round( (float) $hold_stock_minutes * 60 ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function build( OrderSnapshot $order, string $checkout_id, string $success_url, string $cancel_url, int $expires_in = self::DEFAULT_EXPIRES_IN ): array {
		$payload = array(
			'checkout_id'        => $checkout_id,
			'request_type'       => 'subscription',
			'subscription'       => array(
				'amount'   => Money::to_number( $order->total_minor ),
				'currency' => $order->currency,
			),
			'success_url'        => $success_url,
			'cancel_url'         => $cancel_url,
			'payer'              => self::payer( $order ),
			'metadata'           => array(
				'wc_order_id'  => (string) $order->id,
				'wc_order_key' => $order->key,
			),
			'merchant_reference' => $order->number,
			'expires_in'         => $expires_in,
			'order'              => array(
				'external_id' => (string) $order->id,
				'number'      => $order->number,
				'lines'       => array_map( array( self::class, 'line' ), $order->lines ),
			),
		);

		$shipping = self::shipping( $order->shipping );
		if ( null !== $shipping ) {
			$payload['order']['shipping'] = $shipping;
		}

		return $payload;
	}

	/**
	 * @param array{type: string, name: string, sku: string, quantity: int, total_minor: int} $line
	 * @return array<string, mixed>
	 */
	private static function line( array $line ): array {
		$quantity = max( 1, $line['quantity'] );

		$sku = '' === $line['sku'] ? array() : array( 'sku' => $line['sku'] );

		return array_merge(
			array(
				'type' => $line['type'],
				'name' => $line['name'],
			),
			$sku,
			array(
				'quantity'   => $quantity,
				'unit_price' => Money::format( intdiv( $line['total_minor'], $quantity ) ),
				'total'      => Money::format( $line['total_minor'] ),
			)
		);
	}

	/**
	 * @param array<int, array{name: string, total_minor: int}> $lines
	 * @return array{name: string, amount: string}|null
	 */
	private static function shipping( array $lines ): ?array {
		if ( array() === $lines ) {
			return null;
		}

		$names = array_map(
			static function ( array $line ): string {
				return $line['name'];
			},
			$lines
		);
		$total = array_sum(
			array_map(
				static function ( array $line ): int {
					return $line['total_minor'];
				},
				$lines
			)
		);

		return array(
			'name'   => implode( ', ', $names ),
			'amount' => Money::format( $total ),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function payer( OrderSnapshot $order ): array {
		$b       = $order->billing;
		$street  = trim( $b['address_1'] . ' ' . $b['address_2'] );
		$address = array(
			'street'  => $street,
			'zip'     => $b['postcode'],
			'city'    => $b['city'],
			'country' => $b['country'],
		);

		$payer = array(
			'first_name' => $b['first_name'],
			'last_name'  => $b['last_name'],
			'email'      => $b['email'],
		);
		if ( '' !== $b['phone'] ) {
			$payer['phone_number'] = $b['phone'];
		}
		$payer['address_street']  = $address['street'];
		$payer['address_zip']     = $address['zip'];
		$payer['address_city']    = $address['city'];
		$payer['address_country'] = $address['country'];

		if ( $order->is_company ) {
			$payer['payer_type']          = 'company';
			$payer['company_name']        = $b['company'];
			$payer['organisation_number'] = $order->organisation_number;
			$payer['invoice_email']       = $b['email'];
			$payer['invoice_reference']   = trim( $b['first_name'] . ' ' . $b['last_name'] );
			$payer['invoice_address']     = array(
				'street' => $address['street'],
				'zip'    => $address['zip'],
				'city'   => $address['city'],
			);
		}

		return $payer;
	}
}
