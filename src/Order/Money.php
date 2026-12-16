<?php
/**
 * Amounts as integers in minor units (öre, cent) and the "365.00" decimal
 * strings the Repejo API uses.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Money {

	/**
	 * @param float|int|string $amount An amount in major units, e.g. 290 or "290.50".
	 */
	public static function to_minor( $amount ): int {
		return (int) round( ( (float) $amount ) * 100 );
	}

	public static function format( int $minor ): string {
		$sign     = $minor < 0 ? '-' : '';
		$absolute = abs( $minor );

		return sprintf( '%s%d.%02d', $sign, intdiv( $absolute, 100 ), $absolute % 100 );
	}

	/**
	 * The amount as a JSON number in major units, as the API's
	 * subscription.amount takes it: 365 or 290.5.
	 *
	 * @return int|float
	 */
	public static function to_number( int $minor ) {
		return 0 === $minor % 100 ? intdiv( $minor, 100 ) : $minor / 100;
	}

	/**
	 * Parses a decimal string from the API ("365.00", "365.5", "365") into
	 * minor units, or null when the value is not a decimal number.
	 *
	 * @param mixed $value Value from a decoded JSON body.
	 */
	public static function parse( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value * 100;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^(-?)(\d+)(?:\.(\d{1,2}))?$/', $value, $m ) ) {
			return null;
		}

		$minor = (int) $m[2] * 100 + (int) str_pad( $m[3] ?? '', 2, '0' );

		return '-' === $m[1] ? -$minor : $minor;
	}
}
