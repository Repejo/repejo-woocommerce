<?php
/**
 * Removes all plugin data on uninstall. Add every option, meta key and
 * scheduled action the plugin creates here.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'woocommerce_repejo_settings' );
delete_option( 'woocommerce_repejo_swish_settings' );
delete_option( 'woocommerce_repejo_invoice_settings' );
delete_transient( 'repejo_wc_wallet_notice' );
