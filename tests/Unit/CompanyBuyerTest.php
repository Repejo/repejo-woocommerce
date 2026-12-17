<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Company\CompanyFields;

final class CompanyBuyerTest extends TestCase {

	public function test_the_ticked_box_on_the_placed_order_makes_the_buyer_a_company(): void {
		$this->assertTrue( CompanyFields::buyer_is_company( array( 'repejo_is_company' => '1' ) ) );
		$this->assertFalse( CompanyFields::buyer_is_company( array( 'billing_company' => 'Bolaget AB' ) ) );
	}

	public function test_the_ticked_box_in_an_order_review_refresh_makes_the_buyer_a_company(): void {
		$this->assertTrue(
			CompanyFields::buyer_is_company( array( 'post_data' => 'billing_first_name=Anna&repejo_is_company=1&billing_company=Bolaget+AB' ) )
		);
		$this->assertFalse(
			CompanyFields::buyer_is_company( array( 'post_data' => 'billing_first_name=Anna&billing_company=Bolaget+AB' ) )
		);
	}

	public function test_a_page_load_without_a_posted_form_is_not_a_company(): void {
		$this->assertFalse( CompanyFields::buyer_is_company( array() ) );
	}
}
