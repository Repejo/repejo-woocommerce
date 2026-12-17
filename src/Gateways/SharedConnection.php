<?php
/**
 * The settings row that points the Swish and invoice gateways to the
 * connection in the card gateway's settings.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Gateways;

use Repejo\WooCommerce\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SharedConnection {

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public static function field(): array {
		return array(
			'connection' => array(
				'title'       => __( 'Koppling till Repejo', 'repejo-woocommerce' ),
				'type'        => 'title',
				'description' => sprintf(
					/* translators: %s: link to the card gateway's settings */
					__( 'API-nyckel, checkout, webhook och miljö ställer du in en gång, under %s.', 'repejo-woocommerce' ),
					'<a href="' . esc_url( Admin::settings_url() ) . '">' . esc_html__( 'Repejo – kort', 'repejo-woocommerce' ) . '</a>'
				),
			),
		);
	}
}
