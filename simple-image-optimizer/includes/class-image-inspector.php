<?php
namespace Sendix\ImageOptimizer;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data: HTTP boundaries JSON-encode them, HTML views escape them, and logs render via textContent.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Local handles, bounded streaming and PHP-FPM permissions are required; remote WP_Filesystem transports cannot provide these guarantees.

defined( 'ABSPATH' ) || exit;

/** Reads container headers without decoding pixels (also used by the read-only simulation). */
final class ImageInspector {
	public function inspect( string $path, array $settings ): array {
		clearstatcache( true, $path );
		$size       = @getimagesize( $path );
		$mime       = is_array( $size ) ? ( $size['mime'] ?? '' ) : '';
		$extensions = array(
			'image/jpeg' => array( 'jpg', 'jpeg', 'jpe' ),
			'image/png'  => array( 'png' ),
			'image/webp' => array( 'webp' ),
		);
		$ext        = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( ! isset( $extensions[ $mime ] ) || ! in_array( $ext, $extensions[ $mime ], true ) ) {
			throw new \RuntimeException( __( 'Unrecognized or corrupted image, or incompatible extension.', 'simple-image-optimizer' ) );
		}
		$bytes = @filesize( $path );
		if ( false === $bytes || $bytes < 12 ) {
			throw new \RuntimeException( __( 'Empty or unreadable image.', 'simple-image-optimizer' ) );
		}
		$orientation = $this->container( $path, $mime, $bytes );
		$width       = (int) $size[0];
		$height      = (int) $size[1];
		if ( $orientation >= 5 ) {
			[ $width, $height ] = array( $height, $width );
		}
		$scale = min( 1, $settings['max_height'] / max( 1, $height ) );
		if ( $settings['max_width'] > 0 ) {
			$scale = min( $scale, $settings['max_width'] / max( 1, $width ) );
		}
		return array(
			'mime'          => $mime,
			'width'         => $width,
			'height'        => $height,
			'raw_width'     => (int) $size[0],
			'raw_height'    => (int) $size[1],
			'orientation'   => $orientation,
			'target_width'  => max( 1, (int) round( $width * $scale ) ),
			'target_height' => max( 1, (int) round( $height * $scale ) ),
			'eligible'      => $scale < 1,
			'bytes'         => (int) $bytes,
			'estimate'      => (int) round( $bytes * ( 1 - $scale * $scale ) * 0.7 ),
		);
	}

	private function container( string $path, string $mime, int $bytes ): int {
		$handle = @fopen( $path, 'rb' );
		if ( false === $handle ) {
			throw new \RuntimeException( __( 'Cannot read the image.', 'simple-image-optimizer' ) );
		}
		$orientation = 1;
		try {
			if ( 'image/jpeg' === $mime ) {
				fseek( $handle, -2, SEEK_END );
				if ( "\xff\xd9" !== fread( $handle, 2 ) ) {
					throw new \RuntimeException( __( 'Truncated JPEG or invalid end of file.', 'simple-image-optimizer' ) );
				}
				rewind( $handle );
				if ( "\xff\xd8" !== fread( $handle, 2 ) ) {
					throw new \RuntimeException( __( 'Invalid JPEG header.', 'simple-image-optimizer' ) );
				}
				// JPEG segment lengths are 16-bit; EXIF parsing stays bounded.
				while ( ftell( $handle ) < $bytes - 2 ) {
					if ( "\xff" !== fread( $handle, 1 ) ) {
						throw new \RuntimeException( __( 'Invalid JPEG structure.', 'simple-image-optimizer' ) );
					}
					do {
						$marker = fread( $handle, 1 );
					} while ( "\xff" === $marker );
					if ( "\xda" === $marker || "\xd9" === $marker ) {
						break;
					}
					$raw = fread( $handle, 2 );
					if ( strlen( $raw ) !== 2 ) {
						throw new \RuntimeException( __( 'Truncated JPEG segment.', 'simple-image-optimizer' ) );
					}
					$length = unpack( 'n', $raw )[1] - 2;
					if ( $length < 0 || ftell( $handle ) + $length > $bytes ) {
						throw new \RuntimeException( __( 'Invalid JPEG segment length.', 'simple-image-optimizer' ) );
					}
					if ( "\xe2" === $marker ) {
						$data = fread( $handle, $length );
						if ( str_starts_with( $data, "MPF\0" ) ) {
							throw new ImageException( 'multipage', __( 'Multipage JPEG skipped.', 'simple-image-optimizer' ) ); }
					} elseif ( "\xe1" === $marker ) {
						$data = fread( $handle, $length );
						if ( str_starts_with( $data, "Exif\0\0" ) ) {
							$orientation = $this->tiffOrientation( substr( $data, 6 ) );
						}
					} else {
						fseek( $handle, $length, SEEK_CUR );
					}
				}
			} elseif ( 'image/png' === $mime ) {
				fseek( $handle, 8 );
				$ended = false;
				while ( ftell( $handle ) + 12 <= $bytes ) {
					$header = fread( $handle, 8 );
					$length = unpack( 'N', substr( $header, 0, 4 ) )[1];
					$type   = substr( $header, 4, 4 );
					if ( ftell( $handle ) + $length + 4 > $bytes ) {
						throw new \RuntimeException( __( 'Truncated PNG.', 'simple-image-optimizer' ) );
					}
					if ( 'acTL' === $type ) {
						throw new ImageException( 'animated', __( 'Animated PNG skipped.', 'simple-image-optimizer' ) );
					}
					if ( 'eXIf' === $type && $length <= 65536 ) {
						$orientation = $this->tiffOrientation( fread( $handle, $length ) );
					} else {
						fseek( $handle, $length, SEEK_CUR );
					}
					fseek( $handle, 4, SEEK_CUR );
					if ( 'IEND' === $type ) {
						$ended = true;
						break; }
				}
				if ( ! $ended ) {
					throw new \RuntimeException( __( 'Missing PNG end marker.', 'simple-image-optimizer' ) );
				}
			} else {
				$header = fread( $handle, 12 );
				if ( 'RIFF' !== substr( $header, 0, 4 ) || 'WEBP' !== substr( $header, 8, 4 ) || unpack( 'V', substr( $header, 4, 4 ) )[1] + 8 !== $bytes ) {
					throw new \RuntimeException( __( 'Invalid or truncated WebP container.', 'simple-image-optimizer' ) );
				}
				while ( ftell( $handle ) + 8 <= $bytes ) {
					$header = fread( $handle, 8 );
					$type   = substr( $header, 0, 4 );
					$length = unpack( 'V', substr( $header, 4, 4 ) )[1];
					$padded = $length + ( $length % 2 );
					if ( ftell( $handle ) + $padded > $bytes ) {
						throw new \RuntimeException( __( 'Truncated WebP chunk.', 'simple-image-optimizer' ) );
					}
					if ( in_array( $type, array( 'ANIM', 'ANMF' ), true ) ) {
						throw new ImageException( 'animated', __( 'Animated WebP skipped.', 'simple-image-optimizer' ) );
					}
					if ( 'EXIF' === $type && $length <= 65536 ) {
						$data        = fread( $handle, $length );
						$orientation = $this->tiffOrientation( str_starts_with( $data, "Exif\0\0" ) ? substr( $data, 6 ) : $data );
						fseek( $handle, $length % 2, SEEK_CUR );
					} else {
						fseek( $handle, $padded, SEEK_CUR );
					}
				}
			}
		} finally {
			fclose( $handle );
		}
		return $orientation;
	}

	private function tiffOrientation( string $data ): int {
		$length = strlen( $data );
		if ( $length < 8 || ! in_array( substr( $data, 0, 2 ), array( 'II', 'MM' ), true ) ) {
			throw new \RuntimeException( __( 'Invalid EXIF metadata.', 'simple-image-optimizer' ) );
		}
		$short = 'II' === substr( $data, 0, 2 ) ? 'v' : 'n';
		$long  = 'v' === $short ? 'V' : 'N';
		if ( 42 !== unpack( $short, substr( $data, 2, 2 ) )[1] ) {
			throw new \RuntimeException( __( 'Invalid EXIF signature.', 'simple-image-optimizer' ) ); }
		$offset = unpack( $long, substr( $data, 4, 4 ) )[1];
		if ( $offset + 2 > $length ) {
			throw new \RuntimeException( __( 'Invalid EXIF offset.', 'simple-image-optimizer' ) );
		}
		$count = unpack( $short, substr( $data, $offset, 2 ) )[1];
		for ( $i = 0; $i < min( $count, 4096 ); $i++ ) {
			$entry = $offset + 2 + $i * 12;
			if ( $entry + 12 > $length ) {
				throw new \RuntimeException( __( 'Truncated EXIF table.', 'simple-image-optimizer' ) );
			}
			if ( 274 === unpack( $short, substr( $data, $entry, 2 ) )[1] ) {
				if ( 3 !== unpack( $short, substr( $data, $entry + 2, 2 ) )[1] || 1 !== unpack( $long, substr( $data, $entry + 4, 4 ) )[1] ) {
					throw new \RuntimeException( __( 'Invalid EXIF Orientation type.', 'simple-image-optimizer' ) );
				}
				$orientation = unpack( $short, substr( $data, $entry + 8, 2 ) )[1];
				if ( $orientation < 1 || $orientation > 8 ) {
					throw new \RuntimeException( __( 'Invalid EXIF orientation.', 'simple-image-optimizer' ) );
				}
				return $orientation;
			}
		}
		return 1;
	}
}
