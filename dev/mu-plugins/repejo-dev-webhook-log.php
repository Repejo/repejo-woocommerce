<?php
/**
 * Development only (mounted by docker-compose, never shipped): appends every
 * request to the Repejo webhook, with its event headers, to
 * wp-content/repejo-webhooks.log while the option repejo_dev_log_webhooks is
 * "yes".
 *
 *   wp option update repejo_dev_log_webhooks yes
 *
 * @package Repejo\WooCommerce
 */

add_filter(
	'rest_pre_dispatch',
	static function ( $result, $server, $request ) {
		if ( 'yes' === get_option( 'repejo_dev_log_webhooks' ) && '/repejo/v1/webhook' === $request->get_route() ) {
			$line = wp_json_encode(
				array(
					'at'       => gmdate( 'c' ),
					'event_id' => $request->get_header( 'x-repejo-event-id' ),
					'type'     => $request->get_header( 'x-repejo-event-type' ),
					'body'     => json_decode( $request->get_body(), true ),
				)
			);
			file_put_contents( WP_CONTENT_DIR . '/repejo-webhooks.log', $line . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}

		return $result;
	},
	10,
	3
);
