<?php
/**
 * What the buyer is told when the address cannot be fetched. Every message
 * ends by asking them to type the address, which the form still lets them do.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Address;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LookupMessage {

	public const TOO_MANY_LOOKUPS = 'too_many_lookups';

	public static function for_code( string $code ): string {
		switch ( $code ) {
			case 'invalid_personal_identity_number':
				return __( 'Personnumret är inte giltigt. Skriv det som ÅÅÅÅMMDD-NNNN.', 'repejo-woocommerce' );
			case 'person_not_found':
				return __( 'Vi hittade ingen adress för personnumret. Fyll i adressen själv.', 'repejo-woocommerce' );
			case self::TOO_MANY_LOOKUPS:
				return __( 'Du har hämtat adresser för många gånger. Fyll i adressen själv.', 'repejo-woocommerce' );
			case 'address_lookup_rate_limited':
				return __( 'Det går inte att hämta fler adresser just nu. Fyll i adressen själv.', 'repejo-woocommerce' );
		}

		return __( 'Adressen kunde inte hämtas just nu. Fyll i adressen själv.', 'repejo-woocommerce' );
	}
}
