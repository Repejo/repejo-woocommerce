<?php
/**
 * Which fee lines the buyer's extras add to the cart, and when the
 * transaction cost must be quoted again. Pure: Extras feeds it the cart and
 * Repejo's quote.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExtrasDecision {

	public const GIFT_ID   = 'repejo-extra-gift';
	public const COST_ID   = 'repejo-transaction-cost';

	public const QUOTE_SECONDS = 600;

	public const FAILED_QUOTE_SECONDS = 30;

	public const LINES = array(
		self::GIFT_ID => 'donation',
		self::COST_ID => 'transaction_cost',
	);

	/**
	 * The amount the transaction cost is computed on: everything the buyer
	 * pays except the cost itself.
	 *
	 * @param int[] $cart_minor Items and shipping including tax, and every other fee.
	 */
	public static function base( array $cart_minor, ExtrasChoice $choice ): int {
		return array_sum( $cart_minor ) + $choice->gift_minor;
	}

	/**
	 * What a quote depends on, or null when there is nothing to quote yet.
	 */
	public static function quote_key( int $base_minor, ExtrasChoice $choice, string $currency ): ?string {
		if ( '' === $choice->payment_method ) {
			return null;
		}

		return implode( '|', array( $base_minor, $currency, $choice->payment_method, $choice->payer_type ) );
	}

	/**
	 * @param int|null $cost_minor The quoted cost, null when Repejo does not allow covering it.
	 * @return array{key: string, cost: int|null, until: int}
	 */
	public static function cache_entry( string $key, ?int $cost_minor, int $now ): array {
		return array(
			'key'   => $key,
			'cost'  => $cost_minor,
			'until' => $now + self::QUOTE_SECONDS,
		);
	}

	/**
	 * A quote Repejo failed to answer, kept briefly so that a buyer who keeps
	 * changing the extras does not ask Repejo again on every change.
	 *
	 * @return array{key: string, cost: null, until: int, error: array{status: int, code: string}}
	 */
	public static function failure_entry( string $key, int $status, string $code, int $now ): array {
		return array(
			'key'   => $key,
			'cost'  => null,
			'until' => $now + self::FAILED_QUOTE_SECONDS,
			'error' => array(
				'status' => $status,
				'code'   => $code,
			),
		);
	}

	/**
	 * @param mixed $stored A cache_entry() or failure_entry() from the session.
	 * @return array{hit: bool, cost: int|null, error: array{status: int, code: string}|null}
	 */
	public static function cached( $stored, string $key, int $now ): array {
		if ( ! is_array( $stored ) || ( $stored['key'] ?? null ) !== $key || (int) ( $stored['until'] ?? 0 ) <= $now ) {
			return array(
				'hit'   => false,
				'cost'  => null,
				'error' => null,
			);
		}

		$error = $stored['error'] ?? null;

		return array(
			'hit'   => true,
			'cost'  => is_int( $stored['cost'] ?? null ) ? $stored['cost'] : null,
			'error' => is_array( $error ) ? array(
				'status' => (int) ( $error['status'] ?? 0 ),
				'code'   => (string) ( $error['code'] ?? '' ),
			) : null,
		);
	}

	/**
	 * @param int|null $cost_minor The quote for the current base and method.
	 * @return array<int, array{id: string, name: string, amount_minor: int, line: string}>
	 */
	public static function fees( ExtrasChoice $choice, ?int $cost_minor ): array {
		$fees = array();
		if ( $choice->gift_minor > 0 ) {
			$fees[] = self::fee( self::GIFT_ID, __( 'Extra gåva', 'repejo-woocommerce' ), $choice->gift_minor );
		}
		if ( $choice->cover && null !== $cost_minor && $cost_minor > 0 ) {
			$fees[] = self::fee( self::COST_ID, __( 'Transaktionskostnad', 'repejo-woocommerce' ), $cost_minor );
		}

		return $fees;
	}

	/**
	 * The Repejo order line type of one of our fees, null for any other fee.
	 */
	public static function line_type( string $fee_id ): ?string {
		return self::LINES[ $fee_id ] ?? null;
	}

	/**
	 * @return array{id: string, name: string, amount_minor: int, line: string}
	 */
	private static function fee( string $id, string $name, int $amount_minor ): array {
		return array(
			'id'           => $id,
			'name'         => $name,
			'amount_minor' => $amount_minor,
			'line'         => self::LINES[ $id ],
		);
	}
}
