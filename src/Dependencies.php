<?php
/**
 * Guards against running without WooCommerce. WordPress 6.5+ enforces the
 * `Requires Plugins` header on activation, but WooCommerce can still be
 * deactivated afterwards (or the site may be on an older WordPress).
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Dependencies {

	public function woocommerce_active(): bool {
		return class_exists( 'WooCommerce' );
	}

	public function register_missing_notice(): void {
		add_action( 'admin_notices', array( $this, 'render_missing_notice' ) );
	}

	public function render_missing_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__(
				'Repejo för WooCommerce kräver att WooCommerce är installerat och aktiverat.',
				'repejo-woocommerce'
			)
		);
	}
}
