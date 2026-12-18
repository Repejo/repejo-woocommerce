<?php
/**
 * How many address lookups a buyer may make: PER_SESSION per WooCommerce
 * session, and PER_IP per IP address in an hour that starts at that
 * address's first lookup. PER_IP is a ceiling high enough for many buyers
 * behind one NAT. The address is kept only as a hash.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Address;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LookupLimits {

	public const PER_SESSION = 5;
	public const PER_IP      = 500;
	public const IP_WINDOW   = 3600;
	public const SESSION_KEY = 'repejo_address_lookups';

	/** @var CounterStore */
	private $session;

	/** @var CounterStore */
	private $ips;

	/** @var int */
	private $now;

	public function __construct( CounterStore $session, CounterStore $ips, int $now ) {
		$this->session = $session;
		$this->ips     = $ips;
		$this->now     = $now;
	}

	/**
	 * Counts one lookup and answers true, or answers false and counts nothing
	 * when the session or the IP address has used its lookups.
	 */
	public function take( string $ip ): bool {
		$session_count = (int) ( $this->session->get( self::SESSION_KEY )['count'] ?? 0 );

		$ip_key   = 'repejo_address_ip_' . md5( $ip );
		$ip_entry = $this->ips->get( $ip_key );
		if ( null === $ip_entry || (int) ( $ip_entry['until'] ?? 0 ) <= $this->now ) {
			$ip_entry = array(
				'count' => 0,
				'until' => $this->now + self::IP_WINDOW,
			);
		}

		if ( $session_count >= self::PER_SESSION || $ip_entry['count'] >= self::PER_IP ) {
			return false;
		}

		$this->session->set( self::SESSION_KEY, array( 'count' => $session_count + 1 ), 0 );
		$this->ips->set(
			$ip_key,
			array(
				'count' => $ip_entry['count'] + 1,
				'until' => $ip_entry['until'],
			),
			$ip_entry['until'] - $this->now
		);

		return true;
	}
}
