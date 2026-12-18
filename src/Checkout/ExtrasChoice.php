<?php
/**
 * What the buyer chose in the checkout's extras: cover the transaction
 * cost, an extra gift, the payment method and whether they buy as a company.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Checkout;

use Repejo\WooCommerce\Order\Money;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExtrasChoice {

	public const PAYER_TYPES = array( 'private', 'company' );

	/** @var bool */
	public $cover;

	/** @var int The extra gift in minor units, 0 for none. */
	public $gift_minor;

	/** @var string */
	public $gift_label;

	/** @var string A Repejo payment method, "" before the buyer chose one. */
	public $payment_method;

	/** @var string "private" or "company". */
	public $payer_type;

	private function __construct( bool $cover, int $gift_minor, string $gift_label, string $payment_method, string $payer_type ) {
		$this->cover          = $cover;
		$this->gift_minor     = $gift_minor;
		$this->gift_label     = $gift_label;
		$this->payment_method = $payment_method;
		$this->payer_type     = $payer_type;
	}

	public static function none(): self {
		return new self( false, 0, '', '', 'private' );
	}

	/**
	 * The choice from the repejo_extras form fields, or null when a field is
	 * malformed.
	 *
	 * @param array<string, mixed> $post Unslashed request body.
	 */
	public static function from_post( array $post ): ?self {
		$cover  = $post['cover_transaction_cost'] ?? null;
		$gift   = $post['extra_gift'] ?? '';
		$label  = $post['extra_gift_label'] ?? '';
		$method = $post['payment_method'] ?? '';
		$payer  = $post['payer_type'] ?? null;

		if ( ! in_array( $cover, array( '0', '1' ), true ) || ! is_string( $gift ) || ! is_string( $label ) || ! is_string( $method ) || ! in_array( $payer, self::PAYER_TYPES, true ) ) {
			return null;
		}
		if ( '' !== $method && ! self::valid_method( $method ) ) {
			return null;
		}

		$gift_minor = 0;
		$label      = trim( $label );
		if ( '' !== trim( $gift ) ) {
			$gift_minor = Money::parse( trim( $gift ) );
			if ( null === $gift_minor || $gift_minor <= 0 || '' === $label ) {
				return null;
			}
		}

		return new self( '1' === $cover, $gift_minor, 0 === $gift_minor ? '' : mb_substr( $label, 0, 255 ), $method, $payer );
	}

	public static function valid_method( string $method ): bool {
		return 1 === preg_match( '/^[a-z_]{1,40}$/', $method );
	}

	/**
	 * @param mixed $stored What to_array() stored in the WooCommerce session.
	 */
	public static function from_session( $stored ): self {
		if ( ! is_array( $stored ) ) {
			return self::none();
		}

		return new self(
			true === ( $stored['cover'] ?? null ),
			(int) ( $stored['gift_minor'] ?? 0 ),
			(string) ( $stored['gift_label'] ?? '' ),
			(string) ( $stored['payment_method'] ?? '' ),
			(string) ( $stored['payer_type'] ?? 'private' )
		);
	}

	/**
	 * @return array{cover: bool, gift_minor: int, gift_label: string, payment_method: string, payer_type: string}
	 */
	public function to_array(): array {
		return array(
			'cover'          => $this->cover,
			'gift_minor'     => $this->gift_minor,
			'gift_label'     => $this->gift_label,
			'payment_method' => $this->payment_method,
			'payer_type'     => $this->payer_type,
		);
	}
}
