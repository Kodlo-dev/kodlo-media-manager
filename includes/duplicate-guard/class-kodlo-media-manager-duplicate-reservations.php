<?php
/**
 * Kodlo Media Manager short-lived duplicate upload reservations.
 *
 * Uses atomic site options to prevent two plugin-managed upload requests from
 * claiming the same filename between the Media Library lookup and attachment
 * metadata creation. No attachment index is stored.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

final class Kodlo_Media_Manager_Duplicate_Reservations {

	private const LOCK_PREFIX = 'kodlo_media_manager_upload_lock_';
	private const LOCK_TTL = 300;

	/**
	 * Acquires one hashed site-local filename lock.
	 *
	 * @return array{status: string, lock?: array<string, mixed>}
	 */
	public function acquire( string $basename ): array {
		$lock = Kodlo_Media_Manager_Option_Lock::acquire( $this->get_option_name( $basename ), self::LOCK_TTL );
		if ( 'acquired' === $lock['status'] ) {
			return array( 'status' => 'acquired', 'lock' => $lock );
		}

		return array( 'status' => 'busy' === $lock['status'] ? 'duplicate' : 'error' );
	}

	/** Releases only the filename lock owned by the supplied request. */
	public function release( string $basename, array $lock ): void {
		Kodlo_Media_Manager_Option_Lock::release( $this->get_option_name( $basename ), $lock );
	}

	/** Refreshes one filename lock and confirms that this request still owns it. */
	public function refresh( string $basename, array $lock ): array {
		$refreshed = Kodlo_Media_Manager_Option_Lock::refresh( $this->get_option_name( $basename ), $lock );
		if ( 'refreshed' === $refreshed['status'] ) {
			return array( 'status' => 'refreshed', 'lock' => $refreshed );
		}

		return array( 'status' => 'conflict' === $refreshed['status'] ? 'duplicate' : 'error' );
	}

	/** Returns a bounded option name without storing the original filename. */
	private function get_option_name( string $basename ): string {
		return self::LOCK_PREFIX . hash( 'sha256', $basename );
	}
}
