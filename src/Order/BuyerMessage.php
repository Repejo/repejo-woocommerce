<?php
/**
 * What the buyer is told when Repejo refuses to create the payment session,
 * and which checkout field the error belongs to.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BuyerMessage {

	private const SHOP_ERRORS = array(
		'invalid_order_line',
		'unknown_field',
		'invalid_order',
		'too_many_order_lines',
		'invalid_character',
	);

	/**
	 * @return array{message: string, field: string, shop_error: bool}
	 *         shop_error is true when the plugin sent an order Repejo cannot
	 *         take, which the shop has to fix.
	 */
	public static function for_error( string $code ): array {
		switch ( $code ) {
			case 'invalid_payer_phone_number':
				return self::field( 'billing_phone', __( 'Ange ett giltigt telefonnummer.', 'repejo-woocommerce' ) );
			case 'invalid_payer_email':
				return self::field( 'billing_email', __( 'Ange en giltig e-postadress.', 'repejo-woocommerce' ) );
			case 'invalid_payer_invoice_email':
				return self::field( 'billing_email', __( 'Ange en giltig e-postadress för fakturan.', 'repejo-woocommerce' ) );
			case 'payer_invoice_email_required':
				return self::field( 'billing_email', __( 'Ange en e-postadress för fakturan.', 'repejo-woocommerce' ) );
			case 'invalid_payer_organisation_number':
				return self::field( 'repejo_organisation_number', __( 'Organisationsnumret är inte giltigt. Skriv det som NNNNNN-NNNN.', 'repejo-woocommerce' ) );
			case 'payer_organisation_number_required':
				return self::field( 'repejo_organisation_number', __( 'Fyll i organisationsnummer.', 'repejo-woocommerce' ) );
			case 'payer_company_name_required':
				return self::field( 'billing_company', __( 'Fyll i företagsnamn.', 'repejo-woocommerce' ) );
			case 'order_total_mismatch':
				return self::field( '', __( 'Beloppet kunde inte stämmas av. Ladda om sidan och försök igen.', 'repejo-woocommerce' ) );
		}

		if ( in_array( $code, self::SHOP_ERRORS, true ) ) {
			return array(
				'message'    => __( 'Kassan kunde inte skicka ordern till Repejo. Kontakta butiken.', 'repejo-woocommerce' ),
				'field'      => '',
				'shop_error' => true,
			);
		}

		return self::field( '', __( 'Betalningen kunde inte startas. Försök igen om en stund.', 'repejo-woocommerce' ) );
	}

	/**
	 * @return array{message: string, field: string, shop_error: bool}
	 */
	private static function field( string $field, string $message ): array {
		return array(
			'message'    => $message,
			'field'      => $field,
			'shop_error' => false,
		);
	}
}
