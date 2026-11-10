<?php
/**
 * Kodlo Media Manager atomic site-option lock.
 *
 * Provides token-owned, stale-safe site locks for short concurrent operations
 * without relying on a persistent object cache.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

final class Kodlo_Media_Manager_Option_Lock {

	/** Acquires a token-owned option lock or reports a current owner. */
	public static function acquire( string $option_name, int $ttl ): array {
		$token = wp_generate_uuid4();
		$value = array(
			'token'       => $token,
			'acquired_at' => time(),
		);

		if ( add_option( $option_name, $value, '', false ) ) {
			return array( 'status' => 'acquired', 'token' => $token, 'value' => $value );
		}

		$current_lock = get_option( $option_name, array() );
		if ( ! self::is_valid_lock( $current_lock ) ) {
			return array( 'status' => 'error' );
		}

		$acquired_at = absint( $current_lock['acquired_at'] );
		if ( $acquired_at > time() - max( 1, $ttl ) ) {
			return array( 'status' => 'busy' );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name = %s AND BINARY option_value = BINARY %s",
				$option_name,
				maybe_serialize( $current_lock )
			)
		);
		if ( 1 !== $deleted ) {
			if ( false === $deleted ) {
				return array( 'status' => 'error' );
			}

			wp_cache_delete( $option_name, 'options' );
			$current_lock = get_option( $option_name, array() );
			return array( 'status' => self::is_active_lock( $current_lock, $ttl ) ? 'busy' : 'error' );
		}

		wp_cache_delete( $option_name, 'options' );
		if ( ! add_option( $option_name, $value, '', false ) ) {
			$current_lock = get_option( $option_name, array() );
			return array( 'status' => self::is_active_lock( $current_lock, $ttl ) ? 'busy' : 'error' );
		}

		return array( 'status' => 'acquired', 'token' => $token, 'value' => $value );
	}

	/** Refreshes a lock only while the caller still owns its exact stored value. */
	public static function refresh( string $option_name, array $lock ): array {
		if ( ! is_array( $lock['value'] ?? null ) ) {
			return array( 'status' => 'error' );
		}

		$refreshed_value = array(
			'token'       => wp_generate_uuid4(),
			'acquired_at' => time(),
		);

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options}
				SET option_value = %s
				WHERE option_name = %s AND BINARY option_value = BINARY %s",
				maybe_serialize( $refreshed_value ),
				$option_name,
				maybe_serialize( $lock['value'] )
			)
		);
		if ( false === $updated ) {
			return array( 'status' => 'error' );
		}
		if ( 1 !== $updated ) {
			return array( 'status' => 'conflict' );
		}

		wp_cache_delete( $option_name, 'options' );
		return array( 'status' => 'refreshed', 'token' => $refreshed_value['token'], 'value' => $refreshed_value );
	}

	/** Releases only the exact serialized option value acquired by this owner. */
	public static function release( string $option_name, array $lock ): void {
		if ( ! is_array( $lock['value'] ?? null ) ) {
			return;
		}

		self::delete_if_value_matches( $option_name, $lock['value'] );
	}

	/** Atomically deletes an option only while its serialized value is unchanged. */
	public static function delete_if_value_matches( string $option_name, $expected_value ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name = %s AND BINARY option_value = BINARY %s",
				$option_name,
				maybe_serialize( $expected_value )
			)
		);
		if ( 1 !== $deleted ) {
			return false;
		}

		wp_cache_delete( $option_name, 'options' );
		return true;
	}

	/** Returns whether a stored value has the expected lock shape. */
	private static function is_valid_lock( $lock ): bool {
		return is_array( $lock )
			&& is_string( $lock['token'] ?? null )
			&& '' !== $lock['token']
			&& 0 < absint( $lock['acquired_at'] ?? 0 );
	}

	/** Returns whether a valid lock remains inside its requested lifetime. */
	private static function is_active_lock( $lock, int $ttl ): bool {
		return self::is_valid_lock( $lock )
			&& absint( $lock['acquired_at'] ) > time() - max( 1, $ttl );
	}
}
