<?php
/**
 * Kodlo Media Manager duplicate filename AJAX controller.
 *
 * Validates bounded Media Library lookup requests and returns the existing
 * duplicate response contract used by the uploader.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

class Kodlo_Media_Manager_Duplicate_Ajax_Controller {

	private Kodlo_Media_Manager_Duplicate_Lookup $lookup;

	public function __construct( Kodlo_Media_Manager_Duplicate_Lookup $lookup ) {
		$this->lookup = $lookup;

		add_action( 'wp_ajax_kodlo_media_manager_check_duplicate', array( $this, 'check_duplicates' ) );
	}

	/** Handles bounded client-side duplicate lookups for the Media Library uploader. */
	public function check_duplicates(): void {
		$nonce = isset( $_POST['_wpnonce'] ) && is_scalar( $_POST['_wpnonce'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['_wpnonce'] ) )
			: '';
		if ( ! wp_verify_nonce( $nonce, 'kodlo_media_manager_guard_nonce' ) ) {
			wp_send_json_error( array( 'code' => 'nonce_invalid', 'message' => __( 'Invalid nonce.', 'kodlo-media-manager' ) ), 403 );
		}

		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'code' => 'permission_denied', 'message' => __( 'No permission.', 'kodlo-media-manager' ) ), 403 );
		}

		if ( ! isset( $_POST['names'] ) || ! is_array( $_POST['names'] ) ) {
			wp_send_json_error( array( 'code' => 'invalid_param', 'message' => __( 'No valid filenames provided.', 'kodlo-media-manager' ) ), 400 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw_names = array_slice( wp_unslash( $_POST['names'] ), 0, Kodlo_Media_Manager_Duplicate_Lookup::MAX_FILENAMES );
		$normalized_names_by_request = array();
		foreach ( $raw_names as $raw_name ) {
			if ( ! is_scalar( $raw_name ) || 1024 < strlen( (string) $raw_name ) ) {
				continue;
			}

			$requested_name  = (string) $raw_name;
			$normalized_name = sanitize_file_name( $requested_name );
			if ( '' !== $requested_name
				&& '' !== $normalized_name
				&& 255 >= strlen( $normalized_name ) ) {
				$normalized_names_by_request[ $requested_name ] = $normalized_name;
			}
		}
		$names = array_values( array_unique( array_values( $normalized_names_by_request ) ) );

		if ( empty( $names ) ) {
			wp_send_json_error( array( 'code' => 'invalid_param', 'message' => __( 'No valid filenames provided.', 'kodlo-media-manager' ) ), 400 );
		}

		if ( ! (bool) get_option( 'kodlo_media_manager_enable_duplicate_check', 1 ) ) {
			$exists = $this->map_results_to_requested_names(
				$normalized_names_by_request,
				array_fill_keys( $names, false )
			);
			wp_send_json( array( 'success' => true, 'exists' => $exists ), 200 );
		}

		$result = $this->lookup->check_filenames( $names );
		if ( 'ok' !== $result['status'] ) {
			wp_send_json_error(
				array(
					'code'    => 'lookup_failed',
					'message' => __( 'Duplicate filename validation is temporarily unavailable. Please try again.', 'kodlo-media-manager' ),
				),
				503
			);
		}

		$exists = is_array( $result['exists'] ?? null ) ? $result['exists'] : array();
		wp_send_json(
			array(
				'success' => true,
				'exists'  => $this->map_results_to_requested_names( $normalized_names_by_request, $exists ),
			),
			200
		);
	}

	/** Maps canonical lookup results back to the exact bounded request keys. */
	private function map_results_to_requested_names( array $normalized_names_by_request, array $normalized_results ): array {
		$requested_results = array();
		foreach ( $normalized_names_by_request as $requested_name => $normalized_name ) {
			$requested_results[ $requested_name ] = (bool) ( $normalized_results[ $normalized_name ] ?? false );
		}

		return $requested_results;
	}
}
