<?php
/**
 * Kodlo Media Manager server-side upload rule validator.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

class Kodlo_Media_Manager_Upload_Validator {

	/** Maximum SVG payload accepted before the sanitizer class is loaded. */
	private const MAX_SVG_BYTES = 2097152;

	/** Filename policy shared with the WordPress filename filter. */
	private Kodlo_Media_Manager_Filename_Policy $filename_policy;

	/** Stores the filename policy used during upload validation. */
	public function __construct( Kodlo_Media_Manager_Filename_Policy $filename_policy ) {
		$this->filename_policy = $filename_policy;
	}

	/**
	 * Validates an uploaded file against configured format, size, name, and dimension rules.
	 *
	 * @param array $file WordPress upload file array.
	 * @return array Upload file array, potentially with an error message.
	 */
	public function validate( array $file ): array {
		if ( ! empty( $file['error'] ) ) {
			return $file;
		}

		$original_filename  = isset( $file['name'] ) && is_scalar( $file['name'] ) ? (string) $file['name'] : '';
		$original_extension = strtolower( pathinfo( $original_filename, PATHINFO_EXTENSION ) );
		$submitted_mime     = isset( $file['type'] ) && is_scalar( $file['type'] ) ? (string) $file['type'] : '';
		$effective_identity = Kodlo_Media_Manager_Upload_Identity::resolve( $file );
		$filename           = $effective_identity['filename'];
		$extension          = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		$rules              = Kodlo_Media_Manager_Rule_Schema::get_rules();
		$rule               = isset( $rules[ $extension ] ) && is_array( $rules[ $extension ] ) ? $rules[ $extension ] : null;
		$is_svg             = 'svg' === $extension || ( is_array( $rule ) && 'image/svg+xml' === strtolower( (string) ( $rule['mime'] ?? '' ) ) );
		$bypasses_policy    = Kodlo_Media_Manager_Upload_Context::bypasses_general_settings_rules();

		$is_dangerous_upload = Kodlo_Media_Manager_Rule_Schema::is_dangerous_format( $original_extension, $submitted_mime )
			|| Kodlo_Media_Manager_Rule_Schema::is_dangerous_format( $extension, $effective_identity['mime'] );
		if ( $is_dangerous_upload ) {
			$blocked_extension = '' !== $extension ? $extension : $original_extension;
			$file['error']      = sprintf(
				// translators: %s: file extension name.
				__( 'The %s format is blocked globally on this site.', 'kodlo-media-manager' ),
				strtoupper( '' !== $blocked_extension ? $blocked_extension : 'file' )
			);
			return $file;
		}

		if ( $is_svg && 'svg' !== $extension ) {
			$file['error'] = __( 'SVG content must use the canonical .svg file extension.', 'kodlo-media-manager' );
			return $file;
		}

		if ( ! $bypasses_policy && is_array( $rule ) && 'blocked' === ( $rule['policy'] ?? '' ) ) {
			$file['error'] = in_array( $extension, array( 'png', 'jpg', 'jpeg', 'jpe' ), true )
				? $this->get_raster_block_message( $extension, $rules )
				: sprintf(
					// translators: %s: file extension name.
					__( 'The %s format is blocked globally on this site.', 'kodlo-media-manager' ),
					strtoupper( $extension )
				);
			return $file;
		}

		if ( $is_svg ) {
			$svg_limit_kb = ! $bypasses_policy && is_array( $rule ) ? absint( $rule['max_size'] ?? 0 ) : 0;
			$file         = $this->sanitize_svg_upload( $file, $svg_limit_kb );
			if ( ! empty( $file['error'] ) ) {
				return $file;
			}
		}

		if ( $bypasses_policy ) {
			return $file;
		}

		$is_media_library = Kodlo_Media_Manager_Upload_Context::is_media_library();

		if ( isset( $rules[ $extension ] ) && 'allowed_ml' === $rules[ $extension ]['policy'] && ! $is_media_library ) {
			$file['error'] = sprintf(
				// translators: %s: file extension name.
				__( 'The %s format is allowed only in the WordPress Media Library.', 'kodlo-media-manager' ),
				strtoupper( $extension )
			);
			return $file;
		}

		if ( $is_media_library ) {
			$file = $this->validate_media_library_rules( $file, $filename, $extension, $rules );
			if ( ! empty( $file['error'] ) ) {
				return $file;
			}
		}

		if ( isset( $rules[ $extension ] )
			&& ( 'allowed_global' === $rules[ $extension ]['policy'] || ( 'allowed_ml' === $rules[ $extension ]['policy'] && $is_media_library ) ) ) {
			$file = $this->validate_limits( $file, $filename, $extension, $rules[ $extension ] );
		}

		return $file;
	}

	/** Validates Media Library format and filename requirements. */
	private function validate_media_library_rules( array $file, string $filename, string $extension, array $rules ): array {
		$allowed_extensions = array();
		foreach ( $rules as $rule_extension => $rule ) {
			if ( in_array( $rule['policy'], array( 'allowed_ml', 'allowed_global' ), true ) ) {
				$allowed_extensions[] = $rule_extension;
			}
		}

		if ( ! in_array( $extension, $allowed_extensions, true ) ) {
			$file['error'] = in_array( $extension, array( 'png', 'jpg', 'jpeg', 'jpe' ), true )
				? $this->get_raster_block_message( $extension, $rules )
				: sprintf(
					// translators: %s: comma-separated list of allowed extensions.
					__( 'Only the following formats are allowed for Media Library: %s', 'kodlo-media-manager' ),
					strtoupper( implode( ', ', $allowed_extensions ) )
				);
			return $file;
		}

		$sanitized_filename = $this->filename_policy->sanitize_for_validation( $filename );
		$regex_pattern      = $this->filename_policy->get_validation_pattern();
		if ( ! $this->filename_policy->matches_regex( $sanitized_filename, $regex_pattern ) ) {
			$file['error'] = __( 'Filename is invalid or does not match the required validation pattern.', 'kodlo-media-manager' );
		}

		return $file;
	}

	/** Enforces the configured size and dimension limits for an active format. */
	private function validate_limits( array $file, string $filename, string $extension, array $rule ): array {
		if ( $rule['max_size'] > 0 ) {
			$upload_size = $this->get_upload_size( $file );
			$limit_bytes = $rule['max_size'] * 1024;
			if ( $upload_size <= 0 ) {
				$file['error'] = sprintf(
					// translators: %s: file extension.
					__( '%s file size could not be verified. Upload blocked for security.', 'kodlo-media-manager' ),
					strtoupper( $extension )
				);
				return $file;
			}

			if ( $upload_size > $limit_bytes ) {
				$file['error'] = sprintf(
					// translators: 1: file name, 2: max size limit in KB.
					__( 'File "%1$s" exceeds the %2$d KB limit.', 'kodlo-media-manager' ),
					$filename,
					$rule['max_size']
				);
				return $file;
			}
		}

		$max_width  = isset( $rule['max_width'] ) ? (int) $rule['max_width'] : 0;
		$max_height = isset( $rule['max_height'] ) ? (int) $rule['max_height'] : 0;
		if ( 0 === $max_width && 0 === $max_height ) {
			return $file;
		}

		$tmp_path = isset( $file['tmp_name'] ) && is_scalar( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		if ( '' === $tmp_path || ! file_exists( $tmp_path ) ) {
			$file['error'] = __( 'Image dimensions could not be verified. Upload blocked for security.', 'kodlo-media-manager' );
			return $file;
		}

		$dimensions = wp_getimagesize( $tmp_path );
		if ( ! $dimensions ) {
			$file['error'] = __( 'Image dimensions could not be verified. Upload blocked for security.', 'kodlo-media-manager' );
			return $file;
		}

		$width  = (int) $dimensions[0];
		$height = (int) $dimensions[1];
		if ( ( $max_width > 0 && $width > $max_width ) || ( $max_height > 0 && $height > $max_height ) ) {
			$file['error'] = sprintf(
				// translators: 1: file name, 2: max width limit in pixels, 3: max height limit in pixels.
				__( 'Image "%1$s" exceeds the allowed dimensions: %2$d × %3$d px (Width × Height).', 'kodlo-media-manager' ),
				$filename,
				$max_width,
				$max_height
			);
		}

		return $file;
	}

	/** Measures the uploaded file, with the submitted size as a fallback. */
	private function get_upload_size( array $file ): int {
		$tmp_path = isset( $file['tmp_name'] ) && is_scalar( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		if ( '' !== $tmp_path && file_exists( $tmp_path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_filesize -- This is the request-owned upload temporary file.
			$real_size = filesize( $tmp_path );
			if ( false !== $real_size ) {
				return (int) $real_size;
			}
		}

		return isset( $file['size'] ) && is_numeric( $file['size'] ) ? max( 0, (int) $file['size'] ) : 0;
	}

	/** Builds the blocked raster message from the currently allowed optimized formats. */
	private function get_raster_block_message( string $extension, array $rules ): string {
		$extension_upper = strtoupper( $extension );
		$is_webp_allowed = isset( $rules['webp'] ) && in_array( $rules['webp']['policy'], array( 'allowed_ml', 'allowed_global' ), true );
		$is_avif_allowed = isset( $rules['avif'] ) && in_array( $rules['avif']['policy'], array( 'allowed_ml', 'allowed_global' ), true );

		if ( $is_webp_allowed && $is_avif_allowed ) {
			return sprintf(
				// translators: %s: file extension.
				__( '%s images are not allowed. This image must be WEBP or AVIF. Convert it to WEBP or AVIF using a converter.', 'kodlo-media-manager' ),
				$extension_upper
			);
		}

		if ( $is_webp_allowed ) {
			return sprintf(
				// translators: %s: file extension.
				__( '%s images are not allowed. This image must be WEBP. Convert it to WEBP using a converter.', 'kodlo-media-manager' ),
				$extension_upper
			);
		}

		if ( $is_avif_allowed ) {
			return sprintf(
				// translators: %s: file extension.
				__( '%s images are not allowed. This image must be AVIF. Convert it to AVIF using a converter.', 'kodlo-media-manager' ),
				$extension_upper
			);
		}

		return sprintf(
			// translators: %s: file extension.
			__( '%s images are not allowed. It is recommended to use optimized images.', 'kodlo-media-manager' ),
			$extension_upper
		);
	}

	/** Sanitizes SVG content before any policy bypass can accept it. */
	private function sanitize_svg_upload( array $file, int $configured_limit_kb = 0 ): array {
		$tmp_path = isset( $file['tmp_name'] ) && is_scalar( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		if ( '' === $tmp_path || ! is_file( $tmp_path ) ) {
			$file['error'] = __( 'SVG sanitization failed. The file contains invalid XML or potential security threats.', 'kodlo-media-manager' );
			return $file;
		}

		$upload_size = $this->get_upload_size( $file );
		$limit_bytes = self::MAX_SVG_BYTES;
		if ( 0 < $configured_limit_kb ) {
			$limit_bytes = min( $limit_bytes, $configured_limit_kb * 1024 );
		}

		if ( 0 >= $upload_size || $upload_size > $limit_bytes ) {
			$file['error'] = sprintf(
				// translators: 1: file name, 2: maximum size in KB.
				__( 'File "%1$s" exceeds the %2$d KB limit.', 'kodlo-media-manager' ),
				isset( $file['name'] ) && is_scalar( $file['name'] ) ? (string) $file['name'] : '',
				(int) floor( $limit_bytes / 1024 )
			);
			return $file;
		}

		if ( ! class_exists( 'DOMDocument' ) ) {
			$file['error'] = __( 'SVG uploads require the PHP DOM/XML extension. Ask the site administrator or hosting provider to enable it.', 'kodlo-media-manager' );
			return $file;
		}

		require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/class-kodlo-media-manager-svg-sanitizer.php';
		$sanitizer = new Kodlo_Media_Manager_SVG_Sanitizer();
		if ( ! $sanitizer->sanitize_file( $tmp_path ) ) {
			$file['error'] = __( 'SVG sanitization failed. The file contains invalid XML or potential security threats.', 'kodlo-media-manager' );
		}

		return $file;
	}
}
