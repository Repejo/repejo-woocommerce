<?php
/**
 * Development only (mounted by docker-compose, never shipped): emulates WP
 * Rocket's "Load JavaScript deferred" by adding defer to every script tag
 * while the cookie repejo_defer=1 is set.
 *
 * @package Repejo\WooCommerce
 */

add_filter(
	'script_loader_tag',
	static function ( $tag ) {
		if ( empty( $_COOKIE['repejo_defer'] ) || is_admin() ) {
			return $tag;
		}

		return preg_replace_callback(
			'/<script\b[^>]*\bsrc=[^>]*>/',
			static function ( $m ) {
				return preg_match( '/\s(defer|type="module")/', $m[0] ) ? $m[0] : str_replace( '<script', '<script defer', $m[0] );
			},
			$tag
		);
	},
	999
);
