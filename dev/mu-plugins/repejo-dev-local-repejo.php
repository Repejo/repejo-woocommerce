<?php
/**
 * Development only (mounted by docker-compose, never shipped): points the
 * plugin at a Repejo dev server on the host machine while the option
 * repejo_dev_repejo_port is set. The browser loads the element from
 * localhost:<port>; WordPress in Docker calls the API on
 * host.docker.internal:<port>.
 *
 *   wp option update repejo_dev_repejo_port 4123
 *
 * @package Repejo\WooCommerce
 */

$repejo_dev_port = (string) get_option( 'repejo_dev_repejo_port', '' );
if ( '' !== $repejo_dev_port ) {
	add_filter(
		'repejo_wc_host',
		static function () use ( $repejo_dev_port ) {
			return 'localhost:' . $repejo_dev_port;
		}
	);
	add_filter(
		'repejo_wc_api_base_url',
		static function () use ( $repejo_dev_port ) {
			return 'http://host.docker.internal:' . $repejo_dev_port;
		}
	);
}
