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
				'lines'       => array_map( array( self::class, 'line' ), self::absorb_rounding( $order ) ),
			),
		);

		$shipping = self::shipping( $order->shipping );
		if ( null !== $shipping ) {
			$payload['order']['shipping'] = $shipping;
		}

		if ( '' !== $order->payment_method && in_array( 'transaction_cost', array_column( $order->lines, 'type' ), true ) ) {
			$payload['payment_method']          = array( 'type' => $order->payment_method );
			$payload['allowed_payment_methods'] = array( $order->payment_method );
		}

		return $payload;
	}

	/**
	 * The lines with WooCommerce's tax rounding residue moved onto the
	 * largest line, so that the line totals plus shipping equal the order
	 * total to the öre. The transaction cost never takes it: Repejo checks
	 * that line against its own price. A gap larger than one öre per line is
	 * not rounding and is left for Repejo to refuse.
	 *
	 * @return array<int, array{type: string, name: string, sku: string, quantity: int, subtotal_minor: int, total_minor: int}>
	 */
	private static function absorb_rounding( OrderSnapshot $order ): array {
		$lines = $order->lines;
		$sum   = 0;
		foreach ( $lines as $line ) {
			$sum += $line['total_minor'];
		}
		foreach ( $order->shipping as $line ) {
			$sum += $line['total_minor'];
		}

		$residue = $order->total_minor - $sum;
		if ( 0 === $residue || abs( $residue ) > count( $lines ) + count( $order->shipping ) ) {
			return $lines;
		}

		$largest = null;
		foreach ( $lines as $index => $line ) {
			if ( 'transaction_cost' === $line['type'] ) {
				continue;
			}
			if ( null === $largest || $line['total_minor'] > $lines[ $largest ]['total_minor'] ) {
				$largest = $index;
			}
		}
		if ( null === $largest || $lines[ $largest ]['total_minor'] + $residue < 0 ) {
			return $lines;
		}

		$lines[ $largest ]['total_minor'] += $residue;

		return $lines;
	}

	/**
	 * A line's unit_price is the list price per unit before discounts and its
	 * total what the buyer pays for the line. A negative fee is a discount
	 * line.
	 *
	 * @param array{type: string, name: string, sku: string, quantity: int, subtotal_minor: int, total_minor: int} $line
	 * @return array<string, mixed>
	 */
	private static function line( array $line ): array {
		$quantity = max( 1, $line['quantity'] );
		$type     = 'fee' === $line['type'] && $line['total_minor'] < 0 ? 'discount' : $line['type'];

		$sku = '' === $line['sku'] ? array() : array( 'sku' => $line['sku'] );

		return array_merge(
			array(
				'type' => $type,
				'name' => self::text( $line['name'] ),
			),
			$sku,
			array(
				'quantity'   => $quantity,
				'unit_price' => Money::format( (int) round( abs( $line['subtotal_minor'] ) / $quantity ) ),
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
			'name'   => self::text( implode( ', ', $names ) ),
			'amount' => Money::format( $total ),
		);
	}

	/**
	 * Repejo takes 1 to 255 characters for a line or shipping name.
	 */
	private static function text( string $text ): string {
		return mb_substr( trim( $text ), 0, 255 );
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
