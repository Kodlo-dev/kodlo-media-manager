<?php
/**
 * Kodlo Media Manager upload hook registration and WordPress filter orchestration.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

class Kodlo_Media_Manager_Upload_Handler {

	/** Filename policy used by WordPress and server-side upload validation. */
	private Kodlo_Media_Manager_Filename_Policy $filename_policy;

	/** Server-side rule validator for uploaded files. */
	private Kodlo_Media_Manager_Upload_Validator $upload_validator;

	/** Registers the plugin upload hooks and their shared policy services. */
	public function __construct( ?Kodlo_Media_Manager_Filename_Policy $filename_policy = null ) {
		$this->filename_policy  = $filename_policy ?? new Kodlo_Media_Manager_Filename_Policy();
		$this->upload_validator = new Kodlo_Media_Manager_Upload_Validator( $this->filename_policy );

		add_filter( 'upload_mimes', array( $this, 'extend_upload_mimes' ), 20 );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'validate_filetype_and_ext' ), 10, 4 );
		add_filter( 'sanitize_file_name', array( $this, 'sanitize_filename' ), PHP_INT_MAX );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'filter_upload_rules' ), 10 );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'filter_upload_rules' ), 10 );
		add_filter( 'big_image_size_threshold', array( $this, 'filter_big_image_size_threshold' ), 10, 4 );
		add_filter( 'upload_size_limit', array( $this, 'filter_upload_size_limit' ), 10, 3 );
	}

	/**
	 * Reflects the highest configured format cap in Media Library upload limit displays.
	 *
	 * @param int $size    Current upload size limit in bytes.
	 * @param int $u_bytes PHP upload_max_filesize in bytes.
	 * @param int $p_bytes PHP post_max_size in bytes.
	 * @return int Adjusted size limit in bytes.
	 */
	public function filter_upload_size_limit( int $size, int $u_bytes, int $p_bytes ): int {
		if ( ! Kodlo_Media_Manager_Upload_Context::is_media_library()
			|| Kodlo_Media_Manager_Upload_Context::bypasses_general_settings_rules() ) {
			return $size;
		}

		$rules  = Kodlo_Media_Manager_Rule_Schema::get_rules();
		$max_kb = 0;
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || ! in_array( $rule['policy'] ?? '', array( 'allowed_ml', 'allowed_global' ), true ) ) {
				continue;
			}

			if ( 0 === (int) $rule['max_size'] ) {
				return $size;
			}

			if ( $rule['max_size'] > $max_kb ) {
				$max_kb = $rule['max_size'];
			}
		}

		return 0 === $max_kb ? $size : min( $size, $max_kb * 1024 );
	}

	/**
	 * Adds plugin-managed formats to the allowed MIME map for their configured scope.
	 *
	 * @param array $mimes Current extension-to-MIME map.
	 * @return array Updated MIME map.
	 */
	public function extend_upload_mimes( array $mimes ): array {
		$rules            = Kodlo_Media_Manager_Rule_Schema::get_rules();
		$is_media_library = Kodlo_Media_Manager_Upload_Context::is_media_library();

		foreach ( $rules as $extension => $rule ) {
			$is_allowed = 'allowed_global' === $rule['policy'] || ( 'allowed_ml' === $rule['policy'] && $is_media_library );
			if ( ! $is_allowed ) {
				continue;
			}

			$is_svg_alias = 'image/svg+xml' === strtolower( (string) $rule['mime'] ) && 'svg' !== $extension;
			if ( Kodlo_Media_Manager_Rule_Schema::is_dangerous_format( $extension, $rule['mime'] ) || $is_svg_alias ) {
				continue;
			}

			$mimes[ $extension ] = $rule['mime'];
		}

		return $mimes;
	}

	/**
	 * Restores the canonical SVG type after the internal sanitizer accepts it.
	 *
	 * @param array      $data     Extension, MIME type, and corrected filename values.
	 * @param string     $file     Full path to the file.
	 * @param string     $filename Uploaded filename.
	 * @param array|null $mimes    MIME types keyed by extension regex.
	 * @return array Updated file type data.
	 */
	public function validate_filetype_and_ext( array $data, string $file, string $filename, ?array $mimes = null ): array {
		$extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		$rules     = Kodlo_Media_Manager_Rule_Schema::get_rules();
		$rule      = $rules[ $extension ] ?? null;

		$is_allowed = is_array( $rule )
			&& ( 'allowed_global' === $rule['policy'] || ( 'allowed_ml' === $rule['policy'] && Kodlo_Media_Manager_Upload_Context::is_media_library() ) );
		if ( ! $is_allowed ) {
			return $data;
		}

		if ( 'svg' === $extension && 'image/svg+xml' === strtolower( (string) ( $rule['mime'] ?? '' ) ) ) {
			$data['ext']  = $data['ext'] ?: 'svg';
			$data['type'] = $data['type'] ?: 'image/svg+xml';
		}

		return $data;
	}

	/** Delegates managed filename sanitization to the shared filename policy. */
	public function sanitize_filename( string $filename ): string {
		return $this->filename_policy->sanitize_filename( $filename );
	}

	/** Delegates server-side upload validation to the focused validator. */
	public function filter_upload_rules( array $file ): array {
		return $this->upload_validator->validate( $file );
	}

	/**
	 * Aligns WordPress big-image scaling with configured dimensions for managed formats.
	 *
	 * @param int|bool   $threshold     Current threshold or false when scaling is disabled.
	 * @param array|null $imagesize     Indexed image dimensions.
	 * @param string     $file          Path to the image file.
	 * @param int        $attachment_id Attachment post ID.
	 * @return int|bool Filtered threshold.
	 */
	public function filter_big_image_size_threshold( $threshold, $imagesize = null, $file = '', $attachment_id = 0 ) {
		if ( empty( $file ) || Kodlo_Media_Manager_Upload_Context::bypasses_general_settings_rules() ) {
			return $threshold;
		}

		$extension = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		$rules     = Kodlo_Media_Manager_Rule_Schema::get_rules();
		if ( ! isset( $rules[ $extension ] ) ) {
			return $threshold;
		}

		$rule       = $rules[ $extension ];
		$is_active  = 'allowed_global' === ( $rule['policy'] ?? '' )
			|| ( 'allowed_ml' === ( $rule['policy'] ?? '' ) && Kodlo_Media_Manager_Upload_Context::is_media_library() );
		$max_width  = isset( $rule['max_width'] ) ? (int) $rule['max_width'] : 0;
		$max_height = isset( $rule['max_height'] ) ? (int) $rule['max_height'] : 0;

		if ( ! $is_active || false === $threshold || ( 0 === $max_width && 0 === $max_height ) ) {
			return $threshold;
		}

		$wp_threshold         = 0 < (int) $threshold ? (int) $threshold : 2560;
		$effective_max_width  = 0 < $max_width ? $max_width : $wp_threshold;
		$effective_max_height = 0 < $max_height ? $max_height : $wp_threshold;

		return max( $effective_max_width, $effective_max_height );
	}
}
