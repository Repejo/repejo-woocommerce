<?php
/**
 * Development only (mounted by docker-compose, never shipped): stops
 * WooCommerce from cancelling unpaid orders when "Hold stock" runs out while
 * the option repejo_dev_keep_unpaid_orders is "yes", so that only Repejo's
 * payment_session.expired webhook can cancel them. The e2e suite sets it.
 *
 *   wp option update repejo_dev_keep_unpaid_orders yes
 *
 * @package Repejo\WooCommerce
 */

add_filter(
	'woocommerce_cancel_unpaid_order',
	static function ( $cancel ) {
		return 'yes' === get_option( 'repejo_dev_keep_unpaid_orders' ) ? false : $cancel;
	}
);
