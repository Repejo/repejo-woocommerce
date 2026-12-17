<?php
/**
 * The name and address Repejo fetched from the population register for one
 * personnummer. The real values stay on the server (in the WooCommerce
 * session) and go into the order's billing fields when the buyer pays; the
 * browser gets only masked() values.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Address;

use Repejo\WooCommerce\Api\ApiException;
use Repejo\WooCommerce\Company\CompanyFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FetchedAddress {

	public const FIELD = 'repejo_personal_identity_number';

	private const FIELDS = array( 'first_name', 'last_name', 'street', 'postal_code', 'city' );

	/** @var string The personnummer's digits as the buyer typed them. */
	private $personal_number;

	/** @var array<string, string> */
	private $fields;

	/**
	 * @param array<string, string> $fields
	 */
	private function __construct( string $personal_number, array $fields ) {
		$this->personal_number = $personal_number;
		$this->fields          = $fields;
	}

	/**
	 * @param array<string, mixed> $body Repejo's answer to the lookup.
	 * @throws ApiException When the answer lacks a field.
	 */
	public static function from_response( string $typed, array $body ): self {
		$fields = self::fields( $body );
		if ( null === $fields ) {
			throw new ApiException( 200, 'invalid_response' );
		}

		return new self( self::digits( $typed ), $fields );
	}

	/**
	 * @param mixed $stored What to_array() put in the session.
	 */
	public static function from_array( $stored ): ?self {
		if ( ! is_array( $stored ) || ! isset( $stored['personal_number'], $stored['fields'] ) || ! is_array( $stored['fields'] ) ) {
			return null;
		}

		$fields = self::fields( $stored['fields'] );

		return null === $fields ? null : new self( (string) $stored['personal_number'], $fields );
	}

	/**
	 * @return array{personal_number: string, fields: array<string, string>}
	 */
	public function to_array(): array {
		return array(
			'personal_number' => $this->personal_number,
			'fields'          => $this->fields,
		);
	}

	/**
	 * @return array<string, string>
	 */
	public function masked(): array {
		return array_map( array( Mask::class, 'text' ), $this->fields );
	}

	/**
	 * The posted checkout data for the order: the real fetched values in the
	 * billing fields while the posted personnummer is the fetched one and the
	 * buyer does not buy as a company, and never the personnummer itself.
	 * keep is false when the fetched address no longer applies.
	 *
	 * @param array<string, mixed> $data
	 * @return array{data: array<string, mixed>, keep: bool}
	 */
	public static function apply_to_posted( ?self $fetched, array $data ): array {
		$typed = isset( $data[ self::FIELD ] ) && is_scalar( $data[ self::FIELD ] ) ? (string) $data[ self::FIELD ] : '';
		unset( $data[ self::FIELD ] );

		$applies = null !== $fetched
			&& '' !== self::digits( $typed )
			&& self::digits( $typed ) === $fetched->personal_number
			&& empty( $data[ CompanyFields::CHECKBOX ] );

		if ( ! $applies ) {
			return array(
				'data' => $data,
				'keep' => false,
			);
		}

		return array(
			'data' => array_merge(
				$data,
				array(
					'billing_first_name' => $fetched->fields['first_name'],
					'billing_last_name'  => $fetched->fields['last_name'],
					'billing_address_1'  => $fetched->fields['street'],
					'billing_address_2'  => '',
					'billing_postcode'   => $fetched->fields['postal_code'],
					'billing_city'       => $fetched->fields['city'],
					'billing_country'    => 'SE',
				)
			),
			'keep' => true,
		);
	}

	public static function digits( string $typed ): string {
		return (string) preg_replace( '/\D/', '', $typed );
	}

	/**
	 * @param array<string, mixed> $values
	 * @return array<string, string>|null
	 */
	private static function fields( array $values ): ?array {
		$fields = array();
		foreach ( self::FIELDS as $key ) {
			if ( ! isset( $values[ $key ] ) || ! is_string( $values[ $key ] ) || '' === trim( $values[ $key ] ) ) {
				return null;
			}
			$fields[ $key ] = $values[ $key ];
		}

		return $fields;
	}
}
