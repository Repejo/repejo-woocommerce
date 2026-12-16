<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Order\BuyerMessage;

final class BuyerMessageTest extends TestCase {

	/**
	 * @dataProvider field_errors
	 */
	public function test_a_rejected_payer_field_points_at_its_checkout_field( string $code, string $field, string $message ): void {
		$this->assertSame( array( 'message' => $message, 'field' => $field, 'shop_error' => false ), BuyerMessage::for_error( $code ) );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public function field_errors(): array {
		return array(
			'phone'                        => array( 'invalid_payer_phone_number', 'billing_phone', 'Ange ett giltigt telefonnummer.' ),
			'email'                        => array( 'invalid_payer_email', 'billing_email', 'Ange en giltig e-postadress.' ),
			'invoice email'                => array( 'invalid_payer_invoice_email', 'billing_email', 'Ange en giltig e-postadress för fakturan.' ),
			'missing invoice email'        => array( 'payer_invoice_email_required', 'billing_email', 'Ange en e-postadress för fakturan.' ),
			'organisation number'          => array( 'invalid_payer_organisation_number', 'repejo_organisation_number', 'Organisationsnumret är inte giltigt. Skriv det som NNNNNN-NNNN.' ),
			'missing organisation number'  => array( 'payer_organisation_number_required', 'repejo_organisation_number', 'Fyll i organisationsnummer.' ),
			'missing company name'         => array( 'payer_company_name_required', 'billing_company', 'Fyll i företagsnamn.' ),
		);
	}

	/**
	 * @dataProvider shop_errors
	 */
	public function test_an_order_the_shop_sent_wrong_tells_the_buyer_to_contact_the_shop( string $code ): void {
		$this->assertSame(
			array( 'message' => 'Kassan kunde inte skicka ordern till Repejo. Kontakta butiken.', 'field' => '', 'shop_error' => true ),
			BuyerMessage::for_error( $code )
		);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function shop_errors(): array {
		return array(
			'invalid_order_line'   => array( 'invalid_order_line' ),
			'unknown_field'        => array( 'unknown_field' ),
			'invalid_order'        => array( 'invalid_order' ),
			'too_many_order_lines' => array( 'too_many_order_lines' ),
			'invalid_character'    => array( 'invalid_character' ),
		);
	}

	public function test_a_total_mismatch_asks_for_a_reload(): void {
		$this->assertSame( 'Beloppet kunde inte stämmas av. Ladda om sidan och försök igen.', BuyerMessage::for_error( 'order_total_mismatch' )['message'] );
	}

	public function test_anything_else_asks_to_try_again_later(): void {
		$this->assertSame(
			array( 'message' => 'Betalningen kunde inte startas. Försök igen om en stund.', 'field' => '', 'shop_error' => false ),
			BuyerMessage::for_error( 'http_error' )
		);
	}
}
