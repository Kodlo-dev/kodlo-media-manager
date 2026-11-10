<?php
/**
 * Kodlo Media Manager duplicate filename lookup service.
 *
 * Checks each normalized filename directly against Media Library attachment
 * metadata without maintaining a derived index or persistent result cache.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

final class Kodlo_Media_Manager_Duplicate_Lookup {

	public const MAX_FILENAMES = 50;

	/**
	 * Checks each distinct filename in a separate Media Library query.
	 *
	 * @param string[] $filenames Normalized filenames to check.
	 * @return array{status: string, exists?: array<string, bool>, error?: string}
	 */
	public function check_filenames( array $filenames ): array {
		if ( count( $filenames ) > self::MAX_FILENAMES ) {
			return array( 'status' => 'error', 'error' => 'too_many_filenames' );
		}

		$results = array();
		foreach ( array_unique( $filenames ) as $filename ) {
			$basename = $this->normalize_basename( $filename );
			if ( '' === $basename ) {
				return array( 'status' => 'error', 'error' => 'invalid_basename' );
			}

			$result = $this->filename_exists( $basename );
			if ( 'ok' !== $result['status'] ) {
				return array( 'status' => 'error', 'error' => (string) ( $result['error'] ?? 'lookup_failed' ) );
			}

			$results[ $basename ] = $result['exists'];
		}

		return array( 'status' => 'ok', 'exists' => $results );
	}

	/**
	 * Checks one exact basename against attachment `_wp_attached_file` metadata.
	 *
	 * @return array{status: string, exists: bool, error?: string}
	 */
	public function filename_exists( string $filename ): array {
		global $wpdb;

		$basename = $this->normalize_basename( $filename );
		if ( '' === $basename ) {
			return array( 'status' => 'error', 'exists' => false, 'error' => 'invalid_basename' );
		}

		$path_suffix      = '%/' . $wpdb->esc_like( $basename );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$attachment_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT pm.post_id
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s AND p.post_type = %s
					AND (BINARY pm.meta_value = BINARY %s OR BINARY pm.meta_value LIKE BINARY %s)
				LIMIT 1",
				'_wp_attached_file',
				'attachment',
				$basename,
				$path_suffix
			)
		);

		if ( '' !== $wpdb->last_error ) {
			return array( 'status' => 'error', 'exists' => false, 'error' => 'lookup_failed' );
		}

		return array( 'status' => 'ok', 'exists' => null !== $attachment_id );
	}

	/** Converts a filename or path to a validated exact basename. */
	public function normalize_basename( $filename ): string {
		if ( ! is_string( $filename ) || str_contains( $filename, "\0" ) ) {
			return '';
		}

		$basename = wp_basename( str_replace( '\\', '/', $filename ) );
		if ( in_array( $basename, array( '', '.', '..' ), true )
			|| 255 < strlen( $basename )
			|| 1 === preg_match( '/[\x00-\x1F\x7F]/', $basename ) ) {
			return '';
		}

		return $basename;
	}
}
