<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Api\ApiException;
use Repejo\WooCommerce\Checkout\Extras;
use Repejo\WooCommerce\Checkout\ExtrasChoice;
use Repejo\WooCommerce\Checkout\ExtrasStore;
use Repejo\WooCommerce\Company\CompanyFields;

final class ExtrasTest extends TestCase {

	private const CART_MINOR = 29000;

	private const POST = array(
		'cover_transaction_cost' => '1',
		'extra_gift'             => '50',
		'extra_gift_label'       => 'Extra gåva',
		'payment_method'         => 'card',
		'payer_type'             => 'private',
	);

	/** @var ExtrasStore */
	private $store;

	/** @var array<int, array{base: int, method: string, payer_type: string}> */
	private $quotes;

	/** @var callable(int, ExtrasChoice): int */
	private $quote;

	/** @var Extras */
	private $extras;

	/** @var int */
	private $now = 1000;

	/** @var bool */
	private $applies = true;

	protected function setUp(): void {
		$this->store  = new class() implements ExtrasStore {
			/** @var array<string, mixed> */
			public $values = array();

			public function get( string $key ) {
				return $this->values[ $key ] ?? null;
			}

			public function set( string $key, $value ): void {
				$this->values[ $key ] = $value;
			}
		};
		$this->quotes = array();
		$this->quote  = static function ( int $base ): int {
			return (int) round( $base * 0.012 );
		};
		$this->extras = $this->extras();
	}

	private function extras(): Extras {
		$extras = null;
		$extras = new Extras(
			$this->store,
			function ( int $base, ExtrasChoice $choice ): int {
				$this->quotes[] = array(
					'base'       => $base,
					'method'     => $choice->payment_method,
					'payer_type' => $choice->payer_type,
				);
				return ( $this->quote )( $base );
			},
			function () use ( &$extras ): int {
				return self::CART_MINOR + array_sum( array_column( $extras->fees( array( self::CART_MINOR ), 'SEK' ), 'amount_minor' ) );
			},
			function (): int {
				return $this->now;
			},
			function (): bool {
				return $this->applies;
			}
		);

		return $extras;
	}

	public function test_a_bad_nonce_is_refused_and_nothing_is_stored(): void {
		$answer = $this->extras->answer( self::POST, false );

		$this->assertSame( 403, $answer['status'] );
		$this->assertSame( array(), $this->store->values );
		$this->assertSame( array(), $this->quotes );
	}

	public function test_stores_the_choice_and_answers_the_new_total_and_the_cost(): void {
		$answer = $this->extras->answer( self::POST, true );

		$this->assertSame( array( 'status' => 200, 'body' => array( 'amount' => '344.08', 'transaction_cost' => '4.08' ) ), $answer );
		$this->assertSame( array( array( 'base' => 34000, 'method' => 'card', 'payer_type' => 'private' ) ), $this->quotes );
		$this->assertSame( 5000, ExtrasChoice::from_session( $this->store->get( Extras::CHOICE_KEY ) )->gift_minor );
	}

	public function test_with_cover_off_the_cost_is_answered_but_not_charged(): void {
		$answer = $this->extras->answer( array_merge( self::POST, array( 'cover_transaction_cost' => '0' ) ), true );

		$this->assertSame( array( 'amount' => '340.00', 'transaction_cost' => '4.08' ), $answer['body'] );
	}

	public function test_before_a_method_is_chosen_there_is_no_cost_and_no_quote(): void {
		$answer = $this->extras->answer( array_merge( self::POST, array( 'payment_method' => '' ) ), true );

		$this->assertSame( array( 'amount' => '340.00', 'transaction_cost' => null ), $answer['body'] );
		$this->assertSame( array(), $this->quotes );
	}

	public function test_repejo_is_asked_again_only_when_base_method_or_payer_type_changes(): void {
		$this->extras->answer( self::POST, true );
		$this->extras->fees( array( self::CART_MINOR ), 'SEK' );
		$this->extras()->answer( self::POST, true );
		$this->extras->answer( array_merge( self::POST, array( 'payment_method' => 'swish' ) ), true );
		$this->extras->answer( array_merge( self::POST, array( 'payment_method' => 'swish', 'extra_gift' => '75' ) ), true );

		$this->assertSame( array( 'card', 'swish', 'swish' ), array_column( $this->quotes, 'method' ) );
		$this->assertSame( array( 34000, 34000, 36500 ), array_column( $this->quotes, 'base' ) );
	}

	public function test_a_quote_older_than_ten_minutes_is_asked_again(): void {
		$this->extras->answer( self::POST, true );
		$this->now += 600;
		$this->extras->answer( self::POST, true );

		$this->assertCount( 2, $this->quotes );
	}

	public function test_a_repejo_error_leaves_the_fee_off_and_reaches_the_caller(): void {
		$this->quote = static function (): int {
			throw new ApiException( 422, 'invalid_payment_method' );
		};

		$answer = $this->extras->answer( self::POST, true );

		$this->assertSame( 422, $answer['status'] );
		$this->assertSame( 'invalid_payment_method', $answer['body']['error'] );
		$this->assertSame( array( 'donation' ), array_column( $this->extras->fees( array( self::CART_MINOR ), 'SEK' ), 'line' ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public function passed_through(): array {
		return array(
			'checkout_not_onetime' => array( 'checkout_not_onetime' ),
			'invalid_payer_type'   => array( 'invalid_payer_type' ),
		);
	}

	/**
	 * @dataProvider passed_through
	 */
	public function test_a_refused_quote_reaches_the_caller_with_its_code( string $code ): void {
		$this->quote = static function () use ( $code ): int {
			throw new ApiException( 422, $code );
		};

		$answer = $this->extras->answer( self::POST, true );

		$this->assertSame( array( 422, $code ), array( $answer['status'], $answer['body']['error'] ) );
	}

	public function test_an_unreachable_repejo_is_a_502(): void {
		$this->quote = static function (): int {
			throw new ApiException( 0, 'http_error' );
		};

		$this->assertSame( 502, $this->extras->answer( self::POST, true )['status'] );
	}

	public function test_a_failed_quote_is_answered_from_the_cache_for_thirty_seconds(): void {
		$this->quote = static function (): int {
			throw new ApiException( 0, 'http_error' );
		};
		$this->extras->answer( self::POST, true );
		$this->now += 29;

		$this->assertSame( 502, $this->extras->answer( self::POST, true )['status'] );
		$this->assertCount( 1, $this->quotes );
	}

	public function test_a_failed_quote_is_asked_again_after_thirty_seconds(): void {
		$this->quote = static function (): int {
			throw new ApiException( 0, 'http_error' );
		};
		$this->extras->answer( self::POST, true );
		$this->now += 30;
		$this->quote = static function (): int {
			return 400;
		};

		$this->assertSame( '4.00', $this->extras->answer( self::POST, true )['body']['transaction_cost'] );
	}

	public function test_a_checkout_without_fee_cover_answers_no_cost(): void {
		$this->quote = static function (): int {
			throw new ApiException( 422, 'transaction_cost_not_allowed' );
		};

		$answer = $this->extras->answer( self::POST, true );

		$this->assertSame( array( 'status' => 200, 'body' => array( 'amount' => '340.00', 'transaction_cost' => null ) ), $answer );
	}

	public function test_a_gift_that_is_not_a_number_is_a_400(): void {
		$this->assertSame( 400, $this->extras->answer( array_merge( self::POST, array( 'extra_gift' => '1e9' ) ), true )['status'] );
	}

	public function test_without_repejos_checkout_page_there_are_no_fees_and_the_choice_is_forgotten(): void {
		$this->extras->answer( self::POST, true );
		$this->applies = false;

		$this->assertSame( array(), $this->extras->fees( array( self::CART_MINOR ), 'SEK' ) );
		$this->assertNull( $this->store->get( Extras::CHOICE_KEY ) );
		$this->assertNull( $this->store->get( Extras::QUOTE_KEY ) );
	}

	/**
	 * The checkout form as checkout-form.js posts it for self::POST.
	 *
	 * @param array<string, string> $override
	 * @return array<string, string>
	 */
	private static function checkout_form( array $override = array() ): array {
		return array_merge(
			array(
				Extras::POSTED_COVER  => '1',
				Extras::POSTED_GIFT   => '50',
				Extras::POSTED_METHOD => 'card',
			),
			$override
		);
	}

	public function test_the_posted_choice_replaces_an_older_stored_one(): void {
		$this->extras->answer( array_merge( self::POST, array( 'extra_gift' => '25', 'cover_transaction_cost' => '0' ) ), true );

		$this->assertSame( array( 'status' => 'ok', 'field' => '' ), $this->extras->take_posted( self::checkout_form() ) );
		$this->assertSame(
			array( 'cover' => true, 'gift_minor' => 5000, 'payment_method' => 'card', 'payer_type' => 'private' ),
			$this->store->get( Extras::CHOICE_KEY )
		);
	}

	public function test_a_posted_method_other_than_the_quoted_one_is_refused_and_taken_for_the_next_quote(): void {
		$this->extras->answer( self::POST, true );

		$this->assertSame( array( 'status' => 'changed', 'field' => Extras::POSTED_METHOD ), $this->extras->take_posted( self::checkout_form( array( Extras::POSTED_METHOD => 'swish_onetime' ) ) ) );
		$this->assertSame( 'swish_onetime', ExtrasChoice::from_session( $this->store->get( Extras::CHOICE_KEY ) )->payment_method );
	}

	public function test_a_posted_payer_type_other_than_the_quoted_one_is_refused(): void {
		$this->extras->answer( self::POST, true );

		$this->assertSame( array( 'status' => 'changed', 'field' => CompanyFields::CHECKBOX ), $this->extras->take_posted( self::checkout_form( array( CompanyFields::CHECKBOX => '1' ) ) ) );
	}

	public function test_another_method_without_a_covered_cost_is_taken(): void {
		$this->extras->answer( array_merge( self::POST, array( 'cover_transaction_cost' => '0' ) ), true );

		$this->assertSame( 'ok', $this->extras->take_posted( self::checkout_form( array( Extras::POSTED_COVER => '0', Extras::POSTED_METHOD => 'swish_onetime' ) ) )['status'] );
	}

	public function test_a_malformed_posted_choice_is_refused_and_keeps_the_stored_one(): void {
		$this->extras->answer( self::POST, true );

		$this->assertSame( 'malformed', $this->extras->take_posted( self::checkout_form( array( Extras::POSTED_GIFT => 'femtio' ) ) )['status'] );
		$this->assertSame( 5000, ExtrasChoice::from_session( $this->store->get( Extras::CHOICE_KEY ) )->gift_minor );
	}

	public function test_a_session_gets_a_limited_number_of_answers(): void {
		for ( $call = 0; $call < Extras::PER_SESSION; $call++ ) {
			$this->assertSame( 200, $this->extras->answer( array_merge( self::POST, array( 'extra_gift' => (string) ( $call + 1 ) ) ), true )['status'] );
		}

		$answer = $this->extras->answer( array_merge( self::POST, array( 'extra_gift' => '999' ) ), true );

		$this->assertSame( array( 429, 'too_many_requests' ), array( $answer['status'], $answer['body']['error'] ) );
		$this->assertSame( Extras::PER_SESSION * 100, ExtrasChoice::from_session( $this->store->get( Extras::CHOICE_KEY ) )->gift_minor );
	}

	public function test_a_malformed_choice_is_a_400_and_keeps_the_stored_one(): void {
		$this->extras->answer( self::POST, true );

		$answer = $this->extras->answer( array_merge( self::POST, array( 'extra_gift' => '-50' ) ), true );

		$this->assertSame( 400, $answer['status'] );
		$this->assertSame( 5000, ExtrasChoice::from_session( $this->store->get( Extras::CHOICE_KEY ) )->gift_minor );
	}
}
