<?php
/**
 * Builds an OrderSnapshot from a WC_Order.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OrderSnapshotFactory {

	public static function from_order( \WC_Order $order ): OrderSnapshot {
		$lines = array();

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();

			/**
			 * The Repejo line type of an order item: "product" or "donation".
			 *
			 * @param string                 $type  Default "product".
			 * @param \WC_Order_Item_Product $item  The order item.
			 * @param \WC_Order              $order The order.
			 */
			$type = (string) apply_filters( 'repejo_wc_line_type', 'product', $item, $order );

			$lines[] = array(
				'type'           => 'donation' === $type ? 'donation' : 'product',
				'name'           => $item->get_name(),
				'sku'            => $product ? (string) $product->get_sku() : '',
				'quantity'       => (int) $item->get_quantity(),
				'subtotal_minor' => Money::to_minor( (float) $item->get_subtotal() + (float) $item->get_subtotal_tax() ),
				'total_minor'    => Money::to_minor( (float) $item->get_total() + (float) $item->get_total_tax() ),
			);
		}

		foreach ( $order->get_items( 'fee' ) as $fee ) {
			if ( ! $fee instanceof \WC_Order_Item_Fee ) {
				continue;
			}
			$total   = Money::to_minor( (float) $fee->get_total() + (float) $fee->get_total_tax() );
			$lines[] = array(
				'type'           => 'fee',
				'name'           => $fee->get_name(),
				'sku'            => '',
				'quantity'       => 1,
				'subtotal_minor' => $total,
				'total_minor'    => $total,
			);
		}

		$shipping = array();
		foreach ( $order->get_items( 'shipping' ) as $line ) {
			if ( ! $line instanceof \WC_Order_Item_Shipping ) {
				continue;
			}
			$shipping[] = array(
				'name'        => $line->get_name(),
				'total_minor' => Money::to_minor( (float) $line->get_total() + (float) $line->get_total_tax() ),
			);
		}

		return new OrderSnapshot(
			(int) $order->get_id(),
			(string) $order->get_order_key(),
			(string) $order->get_order_number(),
			(string) $order->get_currency(),
			Money::to_minor( $order->get_total() ),
			array(
				'first_name' => (string) $order->get_billing_first_name(),
				'last_name'  => (string) $order->get_billing_last_name(),
				'email'      => (string) $order->get_billing_email(),
				'phone'      => (string) $order->get_billing_phone(),
				'address_1'  => (string) $order->get_billing_address_1(),
				'address_2'  => (string) $order->get_billing_address_2(),
				'postcode'   => (string) $order->get_billing_postcode(),
				'city'       => (string) $order->get_billing_city(),
				'country'    => (string) $order->get_billing_country(),
				'company'    => (string) $order->get_billing_company(),
			),
			'yes' === $order->get_meta( Meta::IS_COMPANY ),
			(string) $order->get_meta( Meta::ORGANISATION_NUMBER ),
			$lines,
			$shipping
		);
	}
}
