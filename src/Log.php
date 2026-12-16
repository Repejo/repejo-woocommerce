<?php
/**
 * Writes to the WooCommerce log under the source "repejo" (WooCommerce →
 * Status → Logs). Messages hold ids and codes only: never personal data,
 * request bodies, tokens or secrets.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Log {

	private const CONTEXT = array( 'source' => 'repejo' );

	public static function info( string $message ): void {
		wc_get_logger()->info( $message, self::CONTEXT );
	}

	public static function warning( string $message ): void {
		wc_get_logger()->warning( $message, self::CONTEXT );
	}

	public static function error( string $message ): void {
		wc_get_logger()->error( $message, self::CONTEXT );
	}
}
