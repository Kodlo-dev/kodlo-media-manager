<?php
/**
 * Kodlo Media Manager effective upload filename and MIME resolver.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

final class Kodlo_Media_Manager_Upload_Identity {

	/**
	 * Resolves the filename and MIME type WordPress will use after file inspection.
	 *
	 * @param array $file WordPress upload file array.
	 * @return array{filename: string, mime: string}
	 */
	public static function resolve( array $file ): array {
		$filename = isset( $file['name'] ) && is_scalar( $file['name'] ) ? (string) $file['name'] : '';
		$mime     = isset( $file['type'] ) && is_scalar( $file['type'] ) ? (string) $file['type'] : '';
		$identity = array(
			'filename' => $filename,
			'mime'     => $mime,
		);
		$tmp_path = isset( $file['tmp_name'] ) && is_scalar( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';

		if ( '' === $tmp_path || '' === $filename || ! function_exists( 'wp_check_filetype_and_ext' ) ) {
			return $identity;
		}

		$detected_type = wp_check_filetype_and_ext( $tmp_path, $filename );
		if ( ! is_array( $detected_type ) ) {
			return $identity;
		}

		if ( isset( $detected_type['proper_filename'] ) && is_string( $detected_type['proper_filename'] )
			&& '' !== $detected_type['proper_filename'] ) {
			$identity['filename'] = $detected_type['proper_filename'];
		}
		if ( isset( $detected_type['type'] ) && is_string( $detected_type['type'] ) && '' !== $detected_type['type'] ) {
			$identity['mime'] = $detected_type['type'];
		}

		return $identity;
	}
}
