<?php
namespace Sendix\ImageOptimizer;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data: HTTP boundaries JSON-encode them, HTML views escape them, and logs render via textContent.

defined( 'ABSPATH' ) || exit;

final class Settings {
	public static function defaults(): array {
		return array(
			'max_height'  => 1920,
			'max_width'   => 0,
			'quality'     => 85,
			'batch_size'  => 5,
			'auto_upload' => false,
			'thumbnails'  => false,
			'backup'      => false,
			'scope'       => 'library',
		);
	}

	public static function get(): array {
		return array_merge( self::defaults(), (array) get_option( 'sio_settings', array() ) );
	}

	public static function sanitize( array $input ): array {
		$out = self::defaults();
		foreach ( array(
			'max_height' => array( 1, 20000 ),
			'max_width'  => array( 0, 20000 ),
			'quality'    => array( 1, 100 ),
			'batch_size' => array( 1, 20 ),
		) as $key => $range ) {
			if ( isset( $input[ $key ] ) && ! is_scalar( $input[ $key ] ) ) {
				/* translators: %s: setting key. */
				throw new \RuntimeException( sprintf( __( 'Invalid setting: %s.', 'simple-image-optimizer' ), $key ), 400 );
			}
			$value = filter_var( $input[ $key ] ?? $out[ $key ], FILTER_VALIDATE_INT );
			if ( false === $value || $value < $range[0] || $value > $range[1] ) {
				/* translators: %s: setting key. */
				throw new \RuntimeException( sprintf( __( 'Value out of range: %s.', 'simple-image-optimizer' ), $key ), 400 );
			}
			$out[ $key ] = $value;
		}
		foreach ( array( 'auto_upload', 'thumbnails', 'backup' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) && in_array( $input[ $key ], array( true, 1, '1', 'on' ), true );
		}
		$scope = $input['scope'] ?? 'library';
		if ( ! in_array( $scope, array( 'library', 'orphans' ), true ) ) {
			throw new \RuntimeException( __( 'Invalid scope.', 'simple-image-optimizer' ) );
		}
		$out['scope'] = $scope;
		if ( $out['backup'] ) {
			Environment::requireBackups(); }
		return $out;
	}

	public static function hash( array $settings ): string {
		return hash( 'sha256', wp_json_encode( array_intersect_key( $settings, array_flip( array( 'max_height', 'max_width', 'quality' ) ) ) ) );
	}
}
