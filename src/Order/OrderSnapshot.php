<?php
/**
 * The parts of a WooCommerce order that a Repejo payment session needs, as
 * plain values. Built from a WC_Order by OrderSnapshotFactory, so the mapping
 * to the API payload can be tested without WooCommerce.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OrderSnapshot {

	/** @var int */
	public $id;

	/** @var string */
	public $key;

	/** @var string */
	public $number;

	/** @var string */
	public $currency;

	/** @var int Order total in minor units. */
	public $total_minor;

	/**
	 * Billing fields: first_name, last_name, email, phone, address_1,
	 * address_2, postcode, city, country, company.
	 *
	 * @var array<string, string>
	 */
	public $billing;

	/** @var bool */
	public $is_company;

	/** @var string Normalized NNNNNN-NNNN, empty for a private buyer. */
	public $organisation_number;

	/**
	 * Each line: type (product|donation|fee|transaction_cost), name, sku, quantity,
	 * subtotal_minor (including tax, before discounts) and total_minor
	 * (including tax, after discounts).
	 *
	 * @var array<int, array{type: string, name: string, sku: string, quantity: int, subtotal_minor: int, total_minor: int}>
	 */
	public $lines;

	/**
	 * Each shipping line: name, total_minor (including tax).
	 *
	 * @var array<int, array{name: string, total_minor: int}>
	 */
	public $shipping;

	/** @var string The Repejo payment method the buyer chose, "" when none was posted. */
	public $payment_method;

	/**
	 * @param array<string, string>                                                                         $billing  Billing fields.
	 * @param array<int, array{type: string, name: string, sku: string, quantity: int, subtotal_minor: int, total_minor: int}> $lines Item and fee lines.
	 * @param array<int, array{name: string, total_minor: int}>                                            $shipping Shipping lines.
	 */
	public function __construct(
		int $id,
		string $key,
		string $number,
		string $currency,
		int $total_minor,
		array $billing,
		bool $is_company,
		string $organisation_number,
		array $lines,
		array $shipping,
		string $payment_method = ''
	) {
		$this->id                  = $id;
		$this->key                 = $key;
		$this->number              = $number;
		$this->currency            = $currency;
		$this->total_minor         = $total_minor;
		$this->billing             = $billing;
		$this->is_company          = $is_company;
		$this->organisation_number = $organisation_number;
		$this->lines               = $lines;
		$this->shipping            = $shipping;
		$this->payment_method      = $payment_method;
	}
}
