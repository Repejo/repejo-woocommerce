<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Address\CounterStore;
use Repejo\WooCommerce\Address\LookupLimits;

final class LookupLimitsTest extends TestCase {

	private function store(): CounterStore {
		return new class() implements CounterStore {
			/** @var array<string, array{value: array<string, int>, ttl: int}> */
			public $values = array();

			public function get( string $key ): ?array {
				return isset( $this->values[ $key ] ) ? $this->values[ $key ]['value'] : null;
			}

			public function set( string $key, array $value, int $ttl ): void {
				$this->values[ $key ] = array(
					'value' => $value,
					'ttl'   => $ttl,
				);
			}
		};
	}

	public function test_allows_five_lookups_per_session(): void {
		$session = $this->store();
		$ips     = $this->store();

		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertTrue( ( new LookupLimits( $session, $ips, 1000 + $i ) )->take( '203.0.113.' . $i ) );
		}

		$this->assertFalse( ( new LookupLimits( $session, $ips, 1010 ) )->take( '203.0.113.99' ) );
	}

	public function test_fifty_buyers_behind_one_address_each_get_their_lookups(): void {
		$ips = $this->store();

		for ( $buyer = 0; $buyer < 50; $buyer++ ) {
			$session = $this->store();
			for ( $i = 0; $i < LookupLimits::PER_SESSION; $i++ ) {
				$this->assertTrue( ( new LookupLimits( $session, $ips, 1000 ) )->take( '203.0.113.7' ) );
			}
		}
	}

	public function test_allows_per_ip_lookups_per_ip_in_an_hour(): void {
		$ips = $this->store();

		for ( $i = 0; $i < LookupLimits::PER_IP; $i++ ) {
			$this->assertTrue( ( new LookupLimits( $this->store(), $ips, 1000 + $i ) )->take( '203.0.113.7' ) );
		}

		$this->assertFalse( ( new LookupLimits( $this->store(), $ips, 1100 ) )->take( '203.0.113.7' ) );
		$this->assertTrue( ( new LookupLimits( $this->store(), $ips, 1100 ) )->take( '203.0.113.8' ) );
	}

	public function test_the_ip_window_ends_an_hour_after_its_first_lookup(): void {
		$ips = $this->store();

		for ( $i = 0; $i < LookupLimits::PER_IP; $i++ ) {
			( new LookupLimits( $this->store(), $ips, 1000 + $i ) )->take( '203.0.113.7' );
		}

		$this->assertFalse( ( new LookupLimits( $this->store(), $ips, 1000 + 3599 ) )->take( '203.0.113.7' ) );
		$this->assertTrue( ( new LookupLimits( $this->store(), $ips, 1000 + 3600 ) )->take( '203.0.113.7' ) );
	}

	public function test_keeps_the_ip_count_only_until_its_window_ends(): void {
		$ips = $this->store();

		( new LookupLimits( $this->store(), $ips, 1000 ) )->take( '203.0.113.7' );
		( new LookupLimits( $this->store(), $ips, 1600 ) )->take( '203.0.113.7' );

		$entry = array_values( $ips->values )[0];
		$this->assertSame( 2, $entry['value']['count'] );
		$this->assertSame( 3000, $entry['ttl'] );
	}

	public function test_a_refused_lookup_is_not_counted(): void {
		$session = $this->store();
		$ips     = $this->store();

		for ( $i = 0; $i < LookupLimits::PER_IP; $i++ ) {
			( new LookupLimits( $this->store(), $ips, 1000 ) )->take( '203.0.113.7' );
		}

		$this->assertFalse( ( new LookupLimits( $session, $ips, 1000 ) )->take( '203.0.113.7' ) );
		$this->assertNull( $session->get( LookupLimits::SESSION_KEY ) );
	}

	public function test_does_not_keep_the_ip_address_itself(): void {
		$ips = $this->store();

		( new LookupLimits( $this->store(), $ips, 1000 ) )->take( '203.0.113.7' );

		$this->assertStringNotContainsString( '203.0.113.7', (string) array_keys( $ips->values )[0] );
	}
}
