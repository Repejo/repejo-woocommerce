<?php
/**
 * Swedish organisationsnummer: ten digits written NNNNNN-NNNN whose last digit
 * is a Luhn check digit.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Company;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OrganisationNumber {

	/**
	 * Returns the number written NNNNNN-NNNN, or null when the input is not a
	 * valid organisationsnummer. Spaces and a missing dash are accepted.
	 */
	public static function normalize( string $input ): ?string {
		$compact = preg_replace( '/\s+/', '', $input );
		if ( ! is_string( $compact ) || ! preg_match( '/^(\d{6})-?(\d{4})$/', $compact, $m ) ) {
			return null;
		}

		$digits = $m[1] . $m[2];
		if ( ! self::luhn_valid( $digits ) ) {
			return null;
		}

		return $m[1] . '-' . $m[2];
	}

	public const WRONG_FORMAT = 'wrong_format';

	public const WRONG_CHECK_DIGIT = 'wrong_check_digit';

	/**
	 * Why the input is not a valid organisationsnummer, or null when it is.
	 */
	public static function problem( string $input ): ?string {
		$compact = preg_replace( '/\s+/', '', $input );
		if ( ! is_string( $compact ) || ! preg_match( '/^(\d{6})-?(\d{4})$/', $compact ) ) {
			return self::WRONG_FORMAT;
		}

		return null === self::normalize( $input ) ? self::WRONG_CHECK_DIGIT : null;
	}

	public static function is_valid( string $input ): bool {
		return null !== self::normalize( $input );
	}

	private static function luhn_valid( string $digits ): bool {
		$sum    = 0;
		$length = strlen( $digits );
		for ( $i = 0; $i < $length; $i++ ) {
			$digit = (int) $digits[ $length - 1 - $i ];
			if ( 1 === $i % 2 ) {
				$digit *= 2;
				if ( $digit > 9 ) {
					$digit -= 9;
				}
			}
			$sum += $digit;
		}

		return 0 === $sum % 10;
	}
}
