<?php
/**
 * One-click updates from wp-admin via the Plugin Update Checker library,
 * pointed at this plugin's GitHub Releases. The release workflow attaches the
 * built zip as a release asset; PUC serves it as a normal plugin update.
 *
 * PUC is bundled by the release build (Composer). If it is absent (e.g. a
 * plain git checkout for development) updates are simply disabled — the
 * plugin still works.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Updater {

	/**
	 * Public GitHub repository that hosts the releases.
	 */
	private const GITHUB_REPO = 'https://github.com/Repejo/repejo-woocommerce';

	public function register(): void {
		add_action( 'init', array( $this, 'boot' ) );
	}

	public function boot(): void {
		$checker = $this->build_checker();
		if ( null === $checker ) {
			return;
		}

		$checker->setBranch( 'main' );

		$api = method_exists( $checker, 'getVcsApi' ) ? $checker->getVcsApi() : null;
		if ( $api && method_exists( $api, 'enableReleaseAssets' ) ) {
			$api->enableReleaseAssets();
		}
	}

	/**
	 * @return object|null PUC update checker instance, or null if unavailable.
	 */
	private function build_checker() {
		$factory = 'YahnisElsts\\PluginUpdateChecker\\v5\\PucFactory';
		if ( ! class_exists( $factory ) ) {
			return null;
		}

		return $factory::buildUpdateChecker(
			self::GITHUB_REPO,
			REPEJO_WC_FILE,
			REPEJO_WC_SLUG
		);
	}
}
