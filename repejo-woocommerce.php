<?php
/**
 * Plugin Name:          Repejo för WooCommerce
 * Plugin URI:           https://github.com/Repejo/repejo-woocommerce
 * Description:          Kopplar ihop WooCommerce med Repejo.
 * Version:              0.1.0
 * Requires PHP:         7.4
 * Requires at least:    6.5
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.2
 * Author:               Repejo
 * Author URI:           https://repejo.se
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          repejo-woocommerce
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'REPEJO_WC_VERSION', '0.1.0' );
define( 'REPEJO_WC_FILE', __FILE__ );
define( 'REPEJO_WC_DIR', plugin_dir_path( __FILE__ ) );
define( 'REPEJO_WC_URL', plugin_dir_url( __FILE__ ) );
define( 'REPEJO_WC_SLUG', 'repejo-woocommerce' );

/**
 * Minimal PSR-4 autoloader for the Repejo\WooCommerce namespace.
 */
spl_autoload_register(
	static function ( string $class ): void {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		$path     = REPEJO_WC_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

// Optional Composer autoload (bundled by the release workflow, e.g. Plugin Update Checker).
if ( is_readable( REPEJO_WC_DIR . 'vendor/autoload.php' ) ) {
	require REPEJO_WC_DIR . 'vendor/autoload.php';
}

/**
 * Declare compatibility with WooCommerce features. Must run before WooCommerce
 * initialises, so it cannot wait for plugins_loaded.
 */
add_action(
	'before_woocommerce_init',
	static function (): void {
		Compatibility::declare();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		( new Plugin() )->boot();
	}
);
