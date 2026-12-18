<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Checkout\ExtrasChoice;

final class ExtrasChoiceTest extends TestCase {

	private const POST = array(
		'cover_transaction_cost' => '1',
		'extra_gift'             => '50',
		'extra_gift_label'       => 'Extra gåva',
		'payment_method'         => 'swish',
		'payer_type'             => 'company',
	);

	public function test_reads_the_posted_choice(): void {
		$choice = ExtrasChoice::from_post( self::POST );

		$this->assertSame(
			array(
				'cover'          => true,
				'gift_minor'     => 5000,
				'payment_method' => 'swish',
				'payer_type'     => 'company',
			),
			$choice->to_array()
		);
	}

	public function test_an_empty_gift_and_method_mean_none(): void {
		$choice = ExtrasChoice::from_post( array_merge( self::POST, array( 'extra_gift' => '', 'extra_gift_label' => '', 'payment_method' => '' ) ) );

		$this->assertSame( 0, $choice->gift_minor );
		$this->assertSame( '', $choice->payment_method );
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function refused(): array {
		return array(
			'cover not 0 or 1'        => array( array( 'cover_transaction_cost' => 'yes' ) ),
			'cover missing'           => array( array( 'cover_transaction_cost' => null ) ),
			'gift not a number'       => array( array( 'extra_gift' => 'femtio' ) ),
			'gift negative'           => array( array( 'extra_gift' => '-50' ) ),
			'gift zero'               => array( array( 'extra_gift' => '0' ) ),
			'gift above 1 000 000'    => array( array( 'extra_gift' => '1000000.01' ) ),
			'gift past an integer'    => array( array( 'extra_gift' => '99999999999999999999' ) ),
			'gift as an array'        => array( array( 'extra_gift' => array( '50' ) ) ),
			'method not a method key' => array( array( 'payment_method' => 'card<script>' ) ),
			'unknown payer type'      => array( array( 'payer_type' => 'association' ) ),
		);
	}

	/**
	 * @dataProvider refused
	 * @param array<string, mixed> $override
	 */
	public function test_refuses_a_malformed_post( array $override ): void {
		$post = array_merge( self::POST, $override );
		$post = array_filter(
			$post,
			static function ( $value ): bool {
				return null !== $value;
			}
		);

		$this->assertNull( ExtrasChoice::from_post( $post ) );
	}

	public function test_takes_a_gift_of_1_000_000(): void {
		$this->assertSame( 100000000, ExtrasChoice::from_post( array_merge( self::POST, array( 'extra_gift' => '1000000' ) ) )->gift_minor );
	}

	public function test_round_trips_through_the_session(): void {
		$choice = ExtrasChoice::from_post( self::POST );

		$this->assertSame( $choice->to_array(), ExtrasChoice::from_session( $choice->to_array() )->to_array() );
	}

	public function test_nothing_in_the_session_is_no_extras(): void {
		$choice = ExtrasChoice::from_session( null );

		$this->assertFalse( $choice->cover );
		$this->assertSame( 0, $choice->gift_minor );
		$this->assertSame( '', $choice->payment_method );
	}
}
