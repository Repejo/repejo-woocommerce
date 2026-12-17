<?php
/**
 * Masks a fetched name or address part for the browser, the same way the
 * Repejo checkout does: up to 4 characters all hidden, up to 8 the first and
 * last shown, longer the first two and last two shown.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Address;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Mask {

	public static function text( string $text ): string {
		$length = mb_strlen( $text, 'UTF-8' );

		if ( $length <= 4 ) {
			return str_repeat( '*', $length );
		}

		$shown = $length <= 8 ? 1 : 2;

		return mb_substr( $text, 0, $shown, 'UTF-8' )
			. str_repeat( '*', $length - 2 * $shown )
			. mb_substr( $text, -$shown, null, 'UTF-8' );
	}
}
