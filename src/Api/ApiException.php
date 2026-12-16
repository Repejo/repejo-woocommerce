<?php
/**
 * A failed Repejo API call. The message never holds the request body or the
 * token, so it is safe to log.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ApiException extends \RuntimeException {

	/** @var int HTTP status, 0 when no response arrived. */
	private $status;

	/** @var string The API's error code, e.g. "order_total_mismatch". */
	private $error_code;

	public function __construct( int $status, string $error_code, string $detail = '' ) {
		parent::__construct( trim( sprintf( 'Repejo API %d %s %s', $status, $error_code, $detail ) ) );
		$this->status     = $status;
		$this->error_code = $error_code;
	}

	public function status(): int {
		return $this->status;
	}

	public function error_code(): string {
		return $this->error_code;
	}
}
