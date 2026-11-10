<?php
/**
 * Kodlo Media Manager filename sanitization and validation policy.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

class Kodlo_Media_Manager_Filename_Policy {

	private bool $normalizing_for_validation = false;

	/**
	 * Restricts managed upload names according to the configured filename pattern.
	 *
	 * @param string $filename Original filename.
	 * @return string Sanitized filename.
	 */
	public function sanitize_filename( string $filename ): string {
		if ( $this->normalizing_for_validation ) {
			return $filename;
		}

		return $this->apply_policy( $filename );
	}

	/** Applies the WordPress baseline once before server-side filename validation. */
	public function sanitize_for_validation( string $filename ): string {
		$this->normalizing_for_validation = true;

		try {
			$wordpress_filename = sanitize_file_name( $filename );
		} finally {
			$this->normalizing_for_validation = false;
		}

		return $this->apply_policy( $wordpress_filename );
	}

	/** Applies the configured policy to a WordPress-normalized filename. */
	private function apply_policy( string $filename ): string {
		$extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		$rules     = Kodlo_Media_Manager_Rule_Schema::get_rules();

		if ( ! isset( $rules[ $extension ] ) || ! Kodlo_Media_Manager_Upload_Context::is_media_library() ) {
			return $filename;
		}

		if ( Kodlo_Media_Manager_Upload_Context::bypasses_general_settings_rules() ) {
			return $filename;
		}

		$regex_pattern = $this->get_validation_pattern();
		if ( $this->matches_regex( $filename, $regex_pattern ) ) {
			return $filename;
		}

		$is_default_regex = Kodlo_Media_Manager_Rule_Schema::get_default_filename_regex() === $regex_pattern;
		$is_supported      = Kodlo_Media_Manager_Rule_Schema::supports_filename_auto_sanitization( $regex_pattern );
		if ( ! $is_supported || ( ! $is_default_regex && ! (bool) get_option( 'kodlo_media_manager_auto_sanitize', 1 ) ) ) {
			return $filename;
		}

		$name = $this->transliterate_cyrillic( remove_accents( pathinfo( $filename, PATHINFO_FILENAME ) ) );
		$name = $this->convert_case_for_pattern( $name, $regex_pattern );

		$character_classes = array();
		preg_match_all( '/\[([^\]]+)\]/', $regex_pattern, $character_classes );
		$allows_hyphen     = $this->pattern_allows_hyphen( $regex_pattern, $character_classes );
		$allows_underscore = $this->pattern_allows_underscore( $regex_pattern, $character_classes );

		if ( $allows_hyphen ) {
			$name = str_replace( ' ', '-', $name );
		} elseif ( $allows_underscore ) {
			$name = str_replace( ' ', '_', $name );
		} else {
			$name = str_replace( ' ', '', $name );
		}

		if ( ! empty( $character_classes[1] ) ) {
			$base_class    = $character_classes[1][0];
			$strip_pattern = '~[^' . str_replace( '~', '\\~', $base_class ) . ']+~';
			$name          = preg_replace( $strip_pattern, '', $name );
		} else {
			$name = preg_replace( '/[^a-z0-9_-]+/', '', $name );
		}

		$name = $this->normalize_separators( (string) $name, $allows_hyphen, $allows_underscore );
		if ( '' === $name || 255 < strlen( $name . '.' . $extension ) ) {
			$name = 'untitled';
		}

		return $name . '.' . $extension;
	}

	/** Returns the configured safe pattern or the plugin default. */
	public function get_validation_pattern(): string {
		$stored_regex  = get_option( 'kodlo_media_manager_filename_regex', '' );
		$regex_pattern = is_string( $stored_regex ) ? $stored_regex : '';

		return Kodlo_Media_Manager_Rule_Schema::is_safe_filename_regex( $regex_pattern )
			? $regex_pattern
			: Kodlo_Media_Manager_Rule_Schema::get_default_filename_regex();
	}

	/** Runs a bounded match against an approved filename pattern. */
	public function matches_regex( string $filename, string $regex_pattern ): bool {
		if ( 255 < strlen( $filename ) || ! Kodlo_Media_Manager_Rule_Schema::is_safe_filename_regex( $regex_pattern ) ) {
			return false;
		}

		$pattern = '~(*LIMIT_MATCH=100000)(*LIMIT_RECURSION=10000)' . str_replace( '~', '\\~', $regex_pattern ) . '~D';
		return 1 === preg_match( $pattern, $filename );
	}

	/** Applies the case convention expressed by a filename pattern. */
	private function convert_case_for_pattern( string $name, string $regex_pattern ): string {
		$allows_uppercase = (bool) preg_match( '/[A-Z]/', $regex_pattern );
		$allows_lowercase = (bool) preg_match( '/[a-z]/', $regex_pattern );

		if ( $allows_lowercase && ! $allows_uppercase ) {
			return strtolower( $name );
		}

		if ( ! $allows_lowercase && $allows_uppercase ) {
			return strtoupper( $name );
		}

		return strtolower( $name );
	}

	/** Detects whether a pattern permits hyphen separators. */
	private function pattern_allows_hyphen( string $regex_pattern, array $character_classes ): bool {
		if ( ! empty( $character_classes[1] ) ) {
			$basename_class = $character_classes[1][0];
			return str_starts_with( $basename_class, '-' )
				|| str_ends_with( $basename_class, '-' )
				|| false !== strpos( $basename_class, '\\-' );
		}

		return false !== strpos( $regex_pattern, '-' );
	}

	/** Detects whether a pattern permits underscore separators. */
	private function pattern_allows_underscore( string $regex_pattern, array $character_classes ): bool {
		if ( ! empty( $character_classes[1] ) ) {
			return false !== strpos( implode( '', $character_classes[1] ), '_' );
		}

		return false !== strpos( $regex_pattern, '_' );
	}

	/** Collapses and trims separators permitted by the filename pattern. */
	private function normalize_separators( string $name, bool $allows_hyphen, bool $allows_underscore ): string {
		if ( $allows_hyphen && $allows_underscore ) {
			return trim( (string) preg_replace( '/[-_]{2,}/', '-', $name ), '-_' );
		}

		if ( $allows_underscore ) {
			return trim( (string) preg_replace( '/_{2,}/', '_', $name ), '_' );
		}

		if ( $allows_hyphen ) {
			return trim( (string) preg_replace( '/-{2,}/', '-', $name ), '-' );
		}

		return $name;
	}

	/** Transliterates the Ukrainian and Russian Cyrillic letters supported by the uploader. */
	private function transliterate_cyrillic( string $name ): string {
		return strtr(
			$name,
			array(
				'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'ґ' => 'g', 'д' => 'd', 'е' => 'e', 'є' => 'ye',
				'ж' => 'zh', 'з' => 'z', 'и' => 'y', 'і' => 'i', 'ї' => 'yi', 'й' => 'y', 'к' => 'k', 'л' => 'l',
				'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
				'ф' => 'f', 'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ь' => '',
				'ю' => 'yu', 'я' => 'ya', 'ы' => 'y', 'э' => 'e', 'ё' => 'yo', 'ъ' => '',
				'А' => 'A', 'Б' => 'B', 'В' => 'V', 'Г' => 'G', 'Ґ' => 'G', 'Д' => 'D', 'Е' => 'E', 'Є' => 'Ye',
				'Ж' => 'Zh', 'З' => 'Z', 'И' => 'Y', 'І' => 'I', 'Ї' => 'Yi', 'Й' => 'Y', 'К' => 'K', 'Л' => 'L',
				'М' => 'M', 'Н' => 'N', 'О' => 'O', 'П' => 'P', 'Р' => 'R', 'С' => 'S', 'Т' => 'T', 'У' => 'U',
				'Ф' => 'F', 'Х' => 'Kh', 'Ц' => 'Ts', 'Ч' => 'Ch', 'Ш' => 'Sh', 'Щ' => 'Shch', 'Ь' => '',
				'Ю' => 'Yu', 'Я' => 'Ya', 'Ы' => 'Y', 'Э' => 'E', 'Ё' => 'Yo', 'Ъ' => '',
			)
		);
	}
}
