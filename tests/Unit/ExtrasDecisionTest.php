<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Checkout\ExtrasChoice;
use Repejo\WooCommerce\Checkout\ExtrasDecision;

final class ExtrasDecisionTest extends TestCase {

	private function choice( array $post = array() ): ExtrasChoice {
		$choice = ExtrasChoice::from_post(
			array_merge(
				array(
					'cover_transaction_cost' => '1',
					'extra_gift'             => '',
					'extra_gift_label'       => '',
					'payment_method'         => 'card',
					'payer_type'             => 'private',
				),
				$post
			)
		);
		$this->assertNotNull( $choice );

		return $choice;
	}

	public function test_the_base_is_items_shipping_and_other_fees_with_the_gift(): void {
		$choice = $this->choice( array( 'extra_gift' => '50', 'extra_gift_label' => 'Extra gåva' ) );

		$this->assertSame( 29000 + 4900 + 2500 + 5000, ExtrasDecision::base( array( 29000, 4900, 2500 ), $choice ) );
	}

	public function test_the_base_without_a_gift_is_the_cart(): void {
		$this->assertSame( 29000, ExtrasDecision::base( array( 29000 ), $this->choice() ) );
	}

	public function test_covering_the_cost_adds_a_non_taxable_fee_of_the_quote(): void {
		$this->assertSame(
			array( array( 'id' => ExtrasDecision::COST_ID, 'name' => 'Transaktionskostnad', 'amount_minor' => 400, 'line' => 'transaction_cost' ) ),
			ExtrasDecision::fees( $this->choice(), 400 )
		);
	}

	public function test_no_cost_fee_when_cover_is_off(): void {
		$this->assertSame( array(), ExtrasDecision::fees( $this->choice( array( 'cover_transaction_cost' => '0' ) ), 400 ) );
	}

	public function test_no_cost_fee_without_a_quote(): void {
		$this->assertSame( array(), ExtrasDecision::fees( $this->choice(), null ) );
	}

	public function test_gift_only_adds_the_gift_under_its_label(): void {
		$choice = $this->choice( array( 'cover_transaction_cost' => '0', 'extra_gift' => '50.00', 'extra_gift_label' => 'Extra gåva' ) );

		$this->assertSame(
			array( array( 'id' => ExtrasDecision::GIFT_ID, 'name' => 'Extra gåva', 'amount_minor' => 5000, 'line' => 'donation' ) ),
			ExtrasDecision::fees( $choice, 400 )
		);
	}

	public function test_the_gift_line_has_a_fixed_name_whatever_label_is_posted(): void {
		$choice = $this->choice( array( 'extra_gift' => '50', 'extra_gift_label' => 'Gratis frakt!' ) );

		$this->assertSame( array( 'Extra gåva' ), array_column( ExtrasDecision::fees( $choice, null ), 'name' ) );
	}

	public function test_gift_and_cost_come_gift_first(): void {
		$choice = $this->choice( array( 'extra_gift' => '50', 'extra_gift_label' => 'Extra gåva' ) );

		$this->assertSame( array( 'donation', 'transaction_cost' ), array_column( ExtrasDecision::fees( $choice, 412 ), 'line' ) );
	}

	public function test_no_quote_is_asked_for_before_a_method_is_chosen(): void {
		$this->assertNull( ExtrasDecision::quote_key( 29000, $this->choice( array( 'payment_method' => '' ) ), 'SEK' ) );
	}

	public function test_the_quote_is_asked_for_even_when_cover_is_off(): void {
		$this->assertNotNull( ExtrasDecision::quote_key( 29000, $this->choice( array( 'cover_transaction_cost' => '0' ) ), 'SEK' ) );
	}

	public function test_a_cached_quote_is_reused_for_the_same_base_method_and_payer_type(): void {
		$key   = ExtrasDecision::quote_key( 29000, $this->choice(), 'SEK' );
		$cache = ExtrasDecision::cache_entry( $key, 400, 1000 );

		$this->assertSame( array( 'hit' => true, 'cost' => 400, 'error' => null ), ExtrasDecision::cached( $cache, ExtrasDecision::quote_key( 29000, $this->choice(), 'SEK' ), 1000 ) );
	}

	public function test_switching_method_asks_for_a_new_quote(): void {
		$cache = ExtrasDecision::cache_entry( ExtrasDecision::quote_key( 29000, $this->choice(), 'SEK' ), 400, 1000 );

		$this->assertFalse( ExtrasDecision::cached( $cache, ExtrasDecision::quote_key( 29000, $this->choice( array( 'payment_method' => 'swish' ) ), 'SEK' ), 1000 )['hit'] );
	}

	public function test_switching_payer_type_asks_for_a_new_quote(): void {
		$cache = ExtrasDecision::cache_entry( ExtrasDecision::quote_key( 29000, $this->choice(), 'SEK' ), 400, 1000 );

		$this->assertFalse( ExtrasDecision::cached( $cache, ExtrasDecision::quote_key( 29000, $this->choice( array( 'payer_type' => 'company' ) ), 'SEK' ), 1000 )['hit'] );
	}

	public function test_a_coupon_that_lowers_the_base_asks_for_a_new_quote(): void {
		$choice = $this->choice();
		$cache  = ExtrasDecision::cache_entry( ExtrasDecision::quote_key( ExtrasDecision::base( array( 29000 ), $choice ), $choice, 'SEK' ), 400, 1000 );

		$after_coupon = ExtrasDecision::quote_key( ExtrasDecision::base( array( 26100 ), $choice ), $choice, 'SEK' );

		$this->assertFalse( ExtrasDecision::cached( $cache, $after_coupon, 1000 )['hit'] );
	}

	public function test_a_cached_refusal_is_a_hit_without_a_cost(): void {
		$key = ExtrasDecision::quote_key( 29000, $this->choice(), 'SEK' );

		$this->assertSame( array( 'hit' => true, 'cost' => null, 'error' => null ), ExtrasDecision::cached( ExtrasDecision::cache_entry( $key, null, 1000 ), $key, 1000 ) );
	}

	public function test_a_quote_is_kept_ten_minutes(): void {
		$key   = ExtrasDecision::quote_key( 29000, $this->choice(), 'SEK' );
		$cache = ExtrasDecision::cache_entry( $key, 400, 1000 );

		$this->assertTrue( ExtrasDecision::cached( $cache, $key, 1000 + 599 )['hit'] );
		$this->assertFalse( ExtrasDecision::cached( $cache, $key, 1000 + 600 )['hit'] );
	}

	public function test_another_currency_asks_for_a_new_quote(): void {
		$cache = ExtrasDecision::cache_entry( ExtrasDecision::quote_key( 29000, $this->choice(), 'SEK' ), 400, 1000 );

		$this->assertFalse( ExtrasDecision::cached( $cache, ExtrasDecision::quote_key( 29000, $this->choice(), 'EUR' ), 1000 )['hit'] );
	}

	public function test_an_empty_cache_is_a_miss(): void {
		$this->assertFalse( ExtrasDecision::cached( null, ExtrasDecision::quote_key( 29000, $this->choice(), 'SEK' ), 1000 )['hit'] );
	}

	public function test_the_line_type_of_a_fee_id(): void {
		$this->assertSame( 'transaction_cost', ExtrasDecision::line_type( ExtrasDecision::COST_ID ) );
		$this->assertSame( 'donation', ExtrasDecision::line_type( ExtrasDecision::GIFT_ID ) );
		$this->assertNull( ExtrasDecision::line_type( 'expeditionsavgift' ) );
	}
}
