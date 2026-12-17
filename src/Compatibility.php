<?php
/**
 * Declares which WooCommerce features this plugin is compatible with, so
 * WooCommerce does not flag it as incompatible in wp-admin.
 *
 * - custom_order_tables: High-Performance Order Storage (HPOS). Always access
 *   orders through wc_get_order() / WC_Order, never through post meta.
 * - cart_checkout_blocks: the block-based Cart and Checkout. Declared
 *   incompatible: only the classic (shortcode) checkout is supported, so
 *   WooCommerce warns before a merchant switches to the block checkout.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Compatibility {

	public static function declare(): void {
		$utils = '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil';
		if ( ! class_exists( $utils ) ) {
			return;
		}

		$utils::declare_compatibility( 'custom_order_tables', REPEJO_WC_FILE, true );
		$utils::declare_compatibility( 'cart_checkout_blocks', REPEJO_WC_FILE, false );
	}
}
