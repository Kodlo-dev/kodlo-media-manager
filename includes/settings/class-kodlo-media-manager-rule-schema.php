<?php
/**
 * Kodlo Media Manager upload rule schema and option validation.
 *
 * This class owns upload-rule defaults, dangerous format detection, filename
 * pattern validation, stored rule access, and MIME suggestion loading.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

final class Kodlo_Media_Manager_Rule_Schema {

	private const DEFAULT_FILENAME_REGEX = '^[a-zA-Z0-9_\.-]+\.[a-zA-Z0-9]+$';
	private const MAX_FILENAME_REGEX_LENGTH = 200;
	private const MAX_RULE_COUNT = 100;
	private const MAX_EXTENSION_LENGTH = 20;
	private const MAX_MIME_LENGTH = 127;
	private const MAX_FILE_SIZE_KB = 2097152;
	private const MAX_IMAGE_DIMENSION = 100000;

	/** @var array<string, string>|null */
	private static ?array $mime_type_suggestions = null;

	/** @var mixed Raw rules option used to invalidate the request-local sanitized cache. */
	private static $cached_rules_option;

	/** @var array<string, array<string, mixed>>|null */
	private static ?array $cached_rules = null;

	private static bool $rules_cache_initialized = false;

	/**
	 * Returns the list of blacklisted file extensions.
	 *
	 * @return string[]
	 */
	public static function get_dangerous_extensions(): array {
		return array(
			'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'pht', 'phtm', 'phtml', 'phar',
			'js', 'jsp', 'asp', 'aspx', 'axd', 'asmx', 'ashx', 'cgi', 'shtm', 'shtml',
			'pl', 'py', 'sh', 'bash', 'cmd', 'bat', 'exe', 'msi', 'com',
			'vbs', 'vbe', 'scr', 'hta', 'html', 'htm', 'xhtml', 'htaccess',
			'config', 'conf', 'ini', 'svgz',
		);
	}

	/**
	 * Returns the list of blacklisted MIME types.
	 *
	 * @return string[]
	 */
	public static function get_dangerous_mime_types(): array {
		return array(
			'text/html',
			'text/javascript',
			'application/javascript',
			'application/x-javascript',
			'application/x-php',
			'text/x-php',
			'application/x-httpd-php',
			'application/x-httpd-php-source',
			'application/php',
			'application/x-perl',
			'text/x-perl',
			'text/x-python',
			'text/x-shellscript',
			'application/x-msdownload',
			'application/x-msdos-program',
			'application/x-executable',
			'application/x-sh',
			'application/x-csh',
			'application/hta',
		);
	}

	/**
	 * Checks whether a file extension or MIME type is dangerous.
	 *
	 * @param string $extension File extension.
	 * @param string $mime_type MIME type.
	 * @return bool True when the format is blacklisted.
	 */
	public static function is_dangerous_format( string $extension, string $mime_type ): bool {
		static $dangerous_extensions = null;
		static $dangerous_mime_types = null;

		if ( null === $dangerous_extensions ) {
			$dangerous_extensions = self::get_dangerous_extensions();
			$dangerous_mime_types  = self::get_dangerous_mime_types();
		}

		$extension = strtolower( trim( $extension ) );
		$mime_type = strtolower( trim( $mime_type ) );

		if ( in_array( $extension, $dangerous_extensions, true )
			|| 1 === preg_match( '/^php[0-9]*$/', $extension ) ) {
			return true;
		}

		foreach ( $dangerous_mime_types as $dangerous_mime_type ) {
			if ( false !== strpos( $mime_type, $dangerous_mime_type ) ) {
				return true;
			}
		}

		return false;
	}

	/** Returns the canonical filename validation pattern. */
	public static function get_default_filename_regex(): string {
		return self::DEFAULT_FILENAME_REGEX;
	}

	/** Checks whether a filename pattern is safe in both PHP and JavaScript. */
	public static function is_safe_filename_regex( string $pattern ): bool {
		if ( '' === $pattern || strlen( $pattern ) > self::MAX_FILENAME_REGEX_LENGTH ) {
			return false;
		}

		if ( '^' !== $pattern[0] || '$' !== substr( $pattern, -1 ) ) {
			return false;
		}

		// Groups, alternation, backreferences, and engine-specific escapes are outside the shared safe subset.
		if ( preg_match( '/[()|\x00-\x1F\x7F]/', $pattern )
			|| preg_match( '/\[[^\]]*\[/', $pattern )
			|| preg_match( '/\\\\(?:[0-9]|(?![dDsSwWbB])[A-Za-z])/', $pattern )
			|| preg_match( '/(?:[*+?]|\{\d+(?:,\d*)?\})\s*(?:[*+?]|\{)/', $pattern ) ) {
			return false;
		}

		if ( preg_match_all( '/\{(\d+)(?:,(\d*))?\}/', $pattern, $quantifiers, PREG_SET_ORDER ) ) {
			foreach ( $quantifiers as $quantifier ) {
				$minimum = absint( $quantifier[1] );
				$maximum = isset( $quantifier[2] ) && '' !== $quantifier[2] ? absint( $quantifier[2] ) : $minimum;
				if ( $minimum > 255 || $maximum > 255 || $maximum < $minimum ) {
					return false;
				}
			}
		}

		if ( self::has_ambiguous_variable_quantifiers( $pattern ) ) {
			return false;
		}

		$test_pattern = '~(*LIMIT_MATCH=100000)(*LIMIT_RECURSION=10000)' . str_replace( '~', '\\~', $pattern ) . '~D';
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Scoped compile check for an administrator-supplied PCRE pattern; restored in finally.
		set_error_handler( static fn(): bool => true );
		try {
			return false !== preg_match( $test_pattern, '' );
		} finally {
			restore_error_handler();
		}
	}

	/** Returns whether the filename auto-sanitizer can deterministically build this pattern. */
	public static function supports_filename_auto_sanitization( string $pattern ): bool {
		if ( ! self::is_safe_filename_regex( $pattern ) ) {
			return false;
		}

		$pattern_body  = substr( $pattern, 1, -1 );
		$dot_position  = strrpos( $pattern_body, '\\.' );
		if ( false === $dot_position ) {
			return false;
		}

		$basename_expression  = substr( $pattern_body, 0, $dot_position );
		$extension_expression = substr( $pattern_body, $dot_position + 2 );
		$basename_class       = self::get_auto_sanitize_character_class( $basename_expression );
		if ( null === $basename_class || ! self::is_supported_auto_sanitize_class( $basename_class ) ) {
			return false;
		}

		$extension_class = self::get_auto_sanitize_character_class( $extension_expression );
		return null === $extension_class
			? 1 === preg_match( '/^[A-Za-z0-9]+$/D', $extension_expression )
			: self::is_supported_auto_sanitize_class( $extension_class );
	}

	/** Rejects ambiguous adjacent repetitions that can stall JavaScript matching. */
	private static function has_ambiguous_variable_quantifiers( string $pattern ): bool {
		$body                    = substr( $pattern, 1, -1 );
		$body_length             = strlen( $body );
		$has_variable_quantifier = false;
		$has_safe_separator      = false;
		$variable_count          = 0;

		for ( $offset = 0; $offset < $body_length; ) {
			$is_safe_separator = false;
			$character         = $body[ $offset ];

			if ( '\\' === $character ) {
				if ( $offset + 1 >= $body_length ) {
					return true;
				}

				$is_safe_separator = in_array( $body[ $offset + 1 ], array( '.', '-', '_' ), true );
				$offset += 2;
			} elseif ( '[' === $character ) {
				$offset++;
				$closed = false;
				while ( $offset < $body_length ) {
					if ( '\\' === $body[ $offset ] ) {
						$offset += 2;
						continue;
					}

					if ( ']' === $body[ $offset ] ) {
						$closed = true;
						$offset++;
						break;
					}
					$offset++;
				}

				if ( ! $closed ) {
					return true;
				}
			} else {
				$is_safe_separator = in_array( $character, array( '-', '_' ), true );
				$offset++;
			}

			$is_variable_quantifier = false;
			if ( $offset < $body_length && in_array( $body[ $offset ], array( '*', '+', '?' ), true ) ) {
				$is_variable_quantifier = true;
				$offset++;
			} elseif ( $offset < $body_length && '{' === $body[ $offset ]
				&& preg_match( '/^\{(\d+)(?:,(\d*))?\}/', substr( $body, $offset ), $quantifier ) ) {
				$minimum = absint( $quantifier[1] );
				$has_range = array_key_exists( 2, $quantifier );
				$maximum = $has_range && '' !== $quantifier[2] ? absint( $quantifier[2] ) : null;
				$is_variable_quantifier = $has_range && ( null === $maximum || $minimum !== $maximum );
				$offset += strlen( $quantifier[0] );
			}

			if ( $is_variable_quantifier ) {
				$variable_count++;
				if ( 8 < $variable_count || ( $has_variable_quantifier && ! $has_safe_separator ) ) {
					return true;
				}

				$has_variable_quantifier = true;
				$has_safe_separator      = false;
			} elseif ( $has_variable_quantifier && $is_safe_separator ) {
				$has_safe_separator = true;
			}
		}

		return false;
	}

	/**
	 * Returns the default file upload validation rules.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_default_rules(): array {
		return array(
			'svg'   => array(
				'ext'        => 'svg',
				'mime'       => 'image/svg+xml',
				'policy'     => 'allowed_ml',
				'max_size'   => 50,
				'max_width'  => 0,
				'max_height' => 0,
			),
			'webp'  => array(
				'ext'        => 'webp',
				'mime'       => 'image/webp',
				'policy'     => 'allowed_ml',
				'max_size'   => 250,
				'max_width'  => 2560,
				'max_height' => 2560,
			),
			'avif'  => array(
				'ext'        => 'avif',
				'mime'       => 'image/avif',
				'policy'     => 'allowed_ml',
				'max_size'   => 250,
				'max_width'  => 2560,
				'max_height' => 2560,
			),
			'mp4'   => array(
				'ext'        => 'mp4',
				'mime'       => 'video/mp4',
				'policy'     => 'allowed_ml',
				'max_size'   => 10240,
				'max_width'  => 0,
				'max_height' => 0,
			),
			'webm'  => array(
				'ext'        => 'webm',
				'mime'       => 'video/webm',
				'policy'     => 'allowed_ml',
				'max_size'   => 10240,
				'max_width'  => 0,
				'max_height' => 0,
			),
			'pdf'   => array(
				'ext'        => 'pdf',
				'mime'       => 'application/pdf',
				'policy'     => 'allowed_ml',
				'max_size'   => 10240,
				'max_width'  => 0,
				'max_height' => 0,
			),
			'docx'  => array(
				'ext'        => 'docx',
				'mime'       => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'policy'     => 'allowed_ml',
				'max_size'   => 2048,
				'max_width'  => 0,
				'max_height' => 0,
			),
			'woff2' => array(
				'ext'        => 'woff2',
				'mime'       => 'font/woff2',
				'policy'     => 'allowed_ml',
				'max_size'   => 150,
				'max_width'  => 0,
				'max_height' => 0,
			),
			'zip'   => array(
				'ext'        => 'zip',
				'mime'       => 'application/zip',
				'policy'     => 'allowed_global',
				'max_size'   => 20480,
				'max_width'  => 0,
				'max_height' => 0,
			),
			'jpg'   => array(
				'ext'        => 'jpg',
				'mime'       => 'image/jpeg',
				'policy'     => 'blocked',
				'max_size'   => 0,
				'max_width'  => 0,
				'max_height' => 0,
			),
			'jpeg'  => array(
				'ext'        => 'jpeg',
				'mime'       => 'image/jpeg',
				'policy'     => 'blocked',
				'max_size'   => 0,
				'max_width'  => 0,
				'max_height' => 0,
			),
			'png'   => array(
				'ext'        => 'png',
				'mime'       => 'image/png',
				'policy'     => 'blocked',
				'max_size'   => 0,
				'max_width'  => 0,
				'max_height' => 0,
			),
		);
	}

	/**
	 * Retrieves current active rules or falls back to defaults.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_rules(): array {
		$rules_option = get_option( 'kodlo_media_manager_rules' );
		if ( self::$rules_cache_initialized && self::$cached_rules_option === $rules_option ) {
			return self::$cached_rules ?? array();
		}

		self::$cached_rules_option   = $rules_option;
		self::$cached_rules          = is_array( $rules_option ) ? self::sanitize_rules( $rules_option ) : self::get_default_rules();
		self::$rules_cache_initialized = true;
		return self::$cached_rules;
	}

	/**
	 * Loads and caches extension-to-MIME suggestions for the current request.
	 *
	 * @return array<string, string>
	 */
	public static function get_mime_type_suggestions(): array {
		if ( null !== self::$mime_type_suggestions ) {
			return self::$mime_type_suggestions;
		}

		self::$mime_type_suggestions = array();
		$suggestions_file = KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'assets/data/kodlo-media-manager-mime-type-suggestions.json';
		if ( ! is_readable( $suggestions_file ) ) {
			return self::$mime_type_suggestions;
		}

		$decoded_suggestions = wp_json_file_decode( $suggestions_file, array( 'associative' => true ) );
		if ( ! is_array( $decoded_suggestions ) ) {
			return self::$mime_type_suggestions;
		}

		foreach ( $decoded_suggestions as $extension => $mime_type ) {
			if ( is_string( $extension ) && '' !== $extension && is_string( $mime_type ) && '' !== $mime_type ) {
				self::$mime_type_suggestions[ $extension ] = $mime_type;
			}
		}

		return self::$mime_type_suggestions;
	}

	/**
	 * Sanitizes and validates the submitted upload rules.
	 *
	 * @param mixed $input Raw settings input.
	 * @return array<string, array<string, mixed>>
	 */
	public static function sanitize_rules( $input ): array {
		$sanitized = array();
		if ( ! is_array( $input ) ) {
			$current_rules = get_option( 'kodlo_media_manager_rules' );
			return is_array( $current_rules ) ? self::sanitize_rules( $current_rules ) : self::get_default_rules();
		}

		foreach ( array_slice( $input, 0, self::MAX_RULE_COUNT ) as $row ) {
			if ( ! is_array( $row )
				|| ! isset( $row['ext'], $row['mime'] )
				|| ! is_scalar( $row['ext'] )
				|| ! is_scalar( $row['mime'] ) ) {
				continue;
			}

			$extension = strtolower( preg_replace( '/[^a-z0-9]/i', '', substr( (string) $row['ext'], 0, self::MAX_EXTENSION_LENGTH ) ) );
			if ( '' === $extension ) {
				continue;
			}

			$mime_type = strtolower( sanitize_text_field( substr( (string) $row['mime'], 0, self::MAX_MIME_LENGTH ) ) );
			if ( ! preg_match( '/^[a-z0-9\-+.]+\/[a-z0-9\-+.]+$/i', $mime_type ) ) {
				continue;
			}

			if ( ( 'svg' === $extension && 'image/svg+xml' !== $mime_type )
				|| ( 'image/svg+xml' === $mime_type && 'svg' !== $extension ) ) {
				continue;
			}

			if ( self::is_dangerous_format( $extension, $mime_type ) ) {
				continue;
			}

			$policy = isset( $row['policy'] ) && is_scalar( $row['policy'] ) ? sanitize_key( (string) $row['policy'] ) : 'allowed_ml';
			if ( ! in_array( $policy, array( 'allowed_ml', 'allowed_global', 'blocked' ), true ) ) {
				$policy = 'allowed_ml';
			}

			$max_size = isset( $row['max_size'] ) && is_scalar( $row['max_size'] ) && '' !== $row['max_size']
				? min( absint( $row['max_size'] ), self::MAX_FILE_SIZE_KB )
				: 0;
			$max_width = isset( $row['max_width'] ) && is_scalar( $row['max_width'] ) && '' !== $row['max_width']
				? min( absint( $row['max_width'] ), self::MAX_IMAGE_DIMENSION )
				: 0;
			$max_height = isset( $row['max_height'] ) && is_scalar( $row['max_height'] ) && '' !== $row['max_height']
				? min( absint( $row['max_height'] ), self::MAX_IMAGE_DIMENSION )
				: 0;

			$sanitized[ $extension ] = array(
				'ext'        => $extension,
				'mime'       => $mime_type,
				'policy'     => $policy,
				'max_size'   => $max_size,
				'max_width'  => $max_width,
				'max_height' => $max_height,
			);
		}

		return $sanitized;
	}

	/** Converts a submitted checkbox value to a strict boolean. */
	public static function sanitize_checkbox( $value ): bool {
		return in_array( $value, array( true, 1, '1', 'on' ), true );
	}

	/**
	 * Sanitizes a filename pattern and restores a safe default when invalid.
	 *
	 * @param mixed $value Submitted filename pattern.
	 */
	public static function sanitize_filename_regex( $value ): string {
		$default_regex = self::DEFAULT_FILENAME_REGEX;
		$value = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';

		if ( '' === $value ) {
			update_option( 'kodlo_media_manager_auto_sanitize', 0 );
			return $default_regex;
		}

		if ( ! self::is_safe_filename_regex( $value ) ) {
			add_settings_error(
				'kodlo_media_manager_filename_regex',
				'kodlo_media_manager_filename_regex_invalid',
				__( 'The filename pattern uses unsupported or unsafe regular-expression syntax. The default pattern was restored.', 'kodlo-media-manager' )
			);
			return $default_regex;
		}

		if ( $default_regex === $value ) {
			update_option( 'kodlo_media_manager_auto_sanitize', 0 );
		} elseif ( ! self::supports_filename_auto_sanitization( $value ) ) {
			update_option( 'kodlo_media_manager_auto_sanitize', 0 );
			add_settings_error(
				'kodlo_media_manager_filename_regex',
				'kodlo_media_manager_filename_regex_auto_sanitize_disabled',
				__( 'The filename pattern was saved, but automatic filename adjustment was disabled because this pattern cannot be generated deterministically.', 'kodlo-media-manager' ),
				'warning'
			);
		}

		return $value;
	}

	/** Extracts a positive `[...] +` character class used by the auto-sanitizer. */
	private static function get_auto_sanitize_character_class( string $expression ): ?string {
		if ( ! str_starts_with( $expression, '[' ) || ! str_ends_with( $expression, ']+' ) ) {
			return null;
		}

		return substr( $expression, 1, -2 );
	}

	/** Restricts generated filename classes to the ASCII subset implemented by PHP and JavaScript. */
	private static function is_supported_auto_sanitize_class( string $character_class ): bool {
		if ( '' === $character_class || str_starts_with( $character_class, '^' ) ) {
			return false;
		}

		return 1 === preg_match( '/^(?:[A-Za-z0-9_.-]|\\\\[.-])+$/D', $character_class );
	}
}
