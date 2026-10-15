<?php
namespace Sendix\ImageOptimizer;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data: HTTP boundaries JSON-encode them, HTML views escape them, and logs render via textContent.

defined( 'ABSPATH' ) || exit;

/** Stable reasons keep processing decisions independent of the translated message. */
final class ImageException extends \RuntimeException {
	public string $reason;

	public function __construct( string $reason, string $message ) {
		$this->reason = $reason;
		parent::__construct( $message );
	}
}
