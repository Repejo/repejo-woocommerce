<?php
/**
 * Unit tests cover the classes that do not call WordPress or WooCommerce.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

require dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}
