<?php
/**
 * Kodlo Media Manager duplicate filename guard orchestration.
 *
 * Checks Media Library metadata directly, coordinates short-lived upload locks,
 * and validates WordPress's final filename before the temporary file is moved.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

class Kodlo_Media_Manager_Duplicate_Guard {

	private Kodlo_Media_Manager_Duplicate_Lookup $lookup;
	private Kodlo_Media_Manager_Duplicate_Reservations $duplicate_reservations;
	private Kodlo_Media_Manager_Filename_Policy $filename_policy;

	/** @var array<string, array{basename: string, lock: array<string, mixed>, moved: bool}> */
	private array $reservations = array();

	/** @var array<string, string> */
	private array $late_upload_errors = array();

	/** @var array<string, mixed> */
	private array $previous_upload_error_handlers = array();

	/** @var array<string, bool> */
	private array $managed_uploads = array();

	public function __construct(
		Kodlo_Media_Manager_Duplicate_Lookup $lookup,
		Kodlo_Media_Manager_Duplicate_Reservations $duplicate_reservations,
		?Kodlo_Media_Manager_Filename_Policy $filename_policy = null
	) {
		$this->lookup                 = $lookup;
		$this->duplicate_reservations = $duplicate_reservations;
		$this->filename_policy        = $filename_policy ?? new Kodlo_Media_Manager_Filename_Policy();

		add_filter( 'wp_handle_upload_prefilter', array( $this, 'reserve_upload_filename' ), PHP_INT_MAX );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'reserve_upload_filename' ), PHP_INT_MAX );
		add_filter( 'wp_handle_upload_overrides', array( $this, 'install_upload_error_handler' ), PHP_INT_MAX, 2 );
		add_filter( 'wp_handle_sideload_overrides', array( $this, 'install_upload_error_handler' ), PHP_INT_MAX, 2 );
		add_filter( 'pre_move_uploaded_file', array( $this, 'reserve_final_upload_filename' ), PHP_INT_MAX, 4 );
		add_filter( 'wp_handle_upload', array( $this, 'mark_moved_upload' ), PHP_INT_MIN, 2 );
		add_action( 'added_post_meta', array( $this, 'complete_attachment_reservation' ), 10, 4 );
		add_action( 'updated_post_meta', array( $this, 'complete_attachment_reservation' ), 10, 4 );
		add_action( 'shutdown', array( $this, 'release_unmoved_reservations' ) );
	}

	/** Checks and reserves the accepted filename after regular upload policy validation. */
	public function reserve_upload_filename( array $file ): array {
		if ( ! $this->should_manage_upload() || ! empty( $file['error'] ) ) {
			return $file;
		}

		$key = $this->get_upload_key( $file );
		$this->managed_uploads[ $key ] = true;
		if ( ! (bool) get_option( 'kodlo_media_manager_enable_duplicate_check', 1 ) ) {
			return $file;
		}

		// Resolve again at the final prefilter priority because earlier callbacks may change the upload identity.
		$upload_identity = Kodlo_Media_Manager_Upload_Identity::resolve( $file );
		$basename        = $this->lookup->normalize_basename( sanitize_file_name( $upload_identity['filename'] ) );
		if ( '' === $basename ) {
			$file['error'] = __( 'Duplicate filename validation could not verify this upload. Please try again.', 'kodlo-media-manager' );
			return $file;
		}

		$reservation = $this->reserve_available_basename( $basename );
		if ( 'acquired' !== $reservation['status'] ) {
			$file['error'] = 'duplicate' === $reservation['status']
				? $this->get_duplicate_message( $basename )
				: __( 'Duplicate filename validation is temporarily unavailable. Please try the upload again.', 'kodlo-media-manager' );
			return $file;
		}

		$this->store_reservation( $key, $basename, $reservation['lock'] );

		return $file;
	}

	/** Installs a request-local error wrapper for managed Media Library uploads. */
	public function install_upload_error_handler( $overrides, array $file ) {
		$key = $this->get_upload_key( $file );
		if ( ! isset( $this->managed_uploads[ $key ] ) ) {
			return $overrides;
		}

		$overrides = is_array( $overrides ) ? $overrides : array();
		$this->previous_upload_error_handlers[ $key ] = $overrides['upload_error_handler'] ?? 'wp_handle_upload_error';
		$overrides['upload_error_handler']            = array( $this, 'handle_upload_error' );
		return $overrides;
	}

	/** Rechecks and reserves WordPress's final basename before file movement. */
	public function reserve_final_upload_filename( $move_result, array $file, string $new_file, string $type ) {
		$key = $this->get_upload_key( $file );
		if ( ! isset( $this->managed_uploads[ $key ] ) ) {
			return $move_result;
		}

		$basename = $this->lookup->normalize_basename( $new_file );
		if ( '' === $basename ) {
			return $this->block_upload_move(
				$file,
				$key,
				__( 'Duplicate filename validation could not verify the final upload name. Please try again.', 'kodlo-media-manager' )
			);
		}

		$regex_pattern = $this->filename_policy->get_validation_pattern();
		if ( ! $this->filename_policy->matches_regex( $basename, $regex_pattern ) ) {
			return $this->block_upload_move(
				$file,
				$key,
				__( 'Filename is invalid or does not match the required validation pattern.', 'kodlo-media-manager' )
			);
		}

		if ( ! isset( $this->reservations[ $key ] ) ) {
			return $move_result;
		}

		$current = $this->reservations[ $key ];
		if ( $basename === $current['basename'] ) {
			$ownership = $this->duplicate_reservations->refresh( $basename, $current['lock'] );
			if ( 'refreshed' !== $ownership['status'] ) {
				$message = 'duplicate' === $ownership['status']
					? $this->get_duplicate_message( $basename )
					: __( 'Duplicate filename validation is temporarily unavailable. Please try again.', 'kodlo-media-manager' );
				return $this->block_upload_move( $file, $key, $message );
			}

			$this->reservations[ $key ]['lock'] = $ownership['lock'];
			$lookup = $this->lookup->filename_exists( $basename );
			if ( 'ok' === $lookup['status'] && ! $lookup['exists'] ) {
				return $move_result;
			}

			$message = 'ok' === $lookup['status']
				? $this->get_duplicate_message( $basename )
				: __( 'Duplicate filename validation is temporarily unavailable. Please try again.', 'kodlo-media-manager' );
			return $this->block_upload_move( $file, $key, $message );
		}

		$final_reservation = $this->reserve_available_basename( $basename );
		if ( 'acquired' !== $final_reservation['status'] ) {
			$message = 'duplicate' === $final_reservation['status']
				? $this->get_duplicate_message( $basename )
				: __( 'Duplicate filename validation is temporarily unavailable. Please try again.', 'kodlo-media-manager' );
			return $this->block_upload_move( $file, $key, $message );
		}

		$this->release_reservation( $key );
		$this->store_reservation( $key, $basename, $final_reservation['lock'] );
		return $move_result;
	}

	/** Marks the matching filename lock after WordPress moves a file. */
	public function mark_moved_upload( array $upload, string $context ): array {
		$upload_path = isset( $upload['file'] ) && is_scalar( $upload['file'] )
			? wp_normalize_path( (string) $upload['file'] )
			: '';
		$basename = $this->lookup->normalize_basename( $upload_path );
		foreach ( $this->reservations as &$reservation ) {
			if ( $basename === $reservation['basename'] ) {
				$reservation['moved'] = true;
				break;
			}
		}
		unset( $reservation );

		return $upload;
	}

	/** Releases a completed upload lock when WordPress stores its attached path. */
	public function complete_attachment_reservation( int $meta_id, int $attachment_id, string $meta_key, $meta_value ): void {
		if ( '_wp_attached_file' !== $meta_key
			|| ! is_scalar( $meta_value )
			|| 'attachment' !== get_post_type( $attachment_id ) ) {
			return;
		}

		$basename = $this->lookup->normalize_basename( (string) $meta_value );
		foreach ( $this->reservations as $key => $reservation ) {
			if ( $reservation['moved'] && $basename === $reservation['basename'] ) {
				$this->release_reservation( $key );
				$this->clear_upload_state( $key );
				return;
			}
		}
	}

	/** Returns a friendly late validation failure and preserves prior handlers otherwise. */
	public function handle_upload_error( array &$file, string $message ): array {
		$key              = $this->get_upload_key( $file );
		$late_error       = $this->late_upload_errors[ $key ] ?? '';
		$previous_handler = $this->previous_upload_error_handlers[ $key ] ?? 'wp_handle_upload_error';

		$this->release_reservation( $key );
		$this->clear_upload_state( $key );
		if ( '' !== $late_error ) {
			return array( 'error' => $late_error );
		}

		if ( is_callable( $previous_handler ) && array( $this, 'handle_upload_error' ) !== $previous_handler ) {
			return call_user_func_array( $previous_handler, array( &$file, $message ) );
		}

		return array( 'error' => $message );
	}

	/** Releases only locks whose files were never moved into uploads. */
	public function release_unmoved_reservations(): void {
		foreach ( $this->reservations as $key => $reservation ) {
			if ( ! $reservation['moved'] ) {
				$this->release_reservation( $key );
			}
		}
	}

	/** Atomically reserves a basename only while it remains absent from the library. */
	private function reserve_available_basename( string $basename ): array {
		$lookup = $this->lookup->filename_exists( $basename );
		if ( 'ok' !== $lookup['status'] ) {
			return array( 'status' => 'error' );
		}
		if ( $lookup['exists'] ) {
			return array( 'status' => 'duplicate' );
		}

		$reservation = $this->duplicate_reservations->acquire( $basename );
		if ( 'acquired' !== $reservation['status'] ) {
			return $reservation;
		}

		$confirmation = $this->lookup->filename_exists( $basename );
		if ( 'ok' === $confirmation['status'] && ! $confirmation['exists'] ) {
			return $reservation;
		}

		$this->duplicate_reservations->release( $basename, $reservation['lock'] );
		return array( 'status' => 'ok' === $confirmation['status'] ? 'duplicate' : 'error' );
	}

	/** Returns whether the plugin owns final filename validation for this upload. */
	private function should_manage_upload(): bool {
		return Kodlo_Media_Manager_Upload_Context::is_media_library()
			&& ! Kodlo_Media_Manager_Upload_Context::bypasses_general_settings_rules();
	}

	/** Makes a rejected native upload fail safely before WordPress stores it. */
	private function block_upload_move( array $file, string $key, string $message ): bool {
		$this->release_reservation( $key );
		$this->late_upload_errors[ $key ] = $message;

		$tmp_path = isset( $file['tmp_name'] ) && is_scalar( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		if ( '' !== $tmp_path && ( file_exists( $tmp_path ) || is_uploaded_file( $tmp_path ) ) ) {
			wp_delete_file( $tmp_path );
		}

		return false;
	}

	/** Releases an owned filename lock without affecting another request. */
	private function release_reservation( string $key ): void {
		if ( ! isset( $this->reservations[ $key ] ) ) {
			return;
		}

		$reservation = $this->reservations[ $key ];
		$this->duplicate_reservations->release( $reservation['basename'], $reservation['lock'] );
		unset( $this->reservations[ $key ] );
	}

	/** Stores the consistent request-local state for one owned filename. */
	private function store_reservation( string $key, string $basename, array $lock ): void {
		$this->reservations[ $key ] = array(
			'basename' => $basename,
			'lock'     => $lock,
			'moved'    => false,
		);
	}

	/** Removes request-local state after an upload succeeds or fails. */
	private function clear_upload_state( string $key ): void {
		unset(
			$this->reservations[ $key ],
			$this->managed_uploads[ $key ],
			$this->late_upload_errors[ $key ],
			$this->previous_upload_error_handlers[ $key ]
		);
	}

	/** Returns a stable request-local key for one upload. */
	private function get_upload_key( array $file ): string {
		$tmp_path = isset( $file['tmp_name'] ) && is_scalar( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		return '' !== $tmp_path ? $tmp_path : $this->lookup->normalize_basename( $this->get_submitted_filename( $file ) );
	}

	/** Returns a warning-free scalar filename from a WordPress upload array. */
	private function get_submitted_filename( array $file ): string {
		return isset( $file['name'] ) && is_scalar( $file['name'] ) ? (string) $file['name'] : '';
	}

	/** Returns the public duplicate rejection message. */
	private function get_duplicate_message( string $filename ): string {
		return sprintf(
			// translators: %s: file name.
			__( 'Duplicate filename detected: "%s" already exists in the Media Library. Please reuse the existing file or delete/rename it first.', 'kodlo-media-manager' ),
			$filename
		);
	}
}
