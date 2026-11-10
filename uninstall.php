<?php
/**
 * Kodlo Media Manager uninstall cleanup.
 *
 * Removes plugin settings and abandoned upload locks from each affected site
 * only when WordPress permanently deletes the plugin.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Removes Kodlo Media Manager data from the current site. */
function kodlo_media_manager_delete_site_data(): void {
	$option_names = array(
		'kodlo_media_manager_rules',
		'kodlo_media_manager_enable_duplicate_check',
		'kodlo_media_manager_restrict_general_settings',
		'kodlo_media_manager_auto_sanitize',
		'kodlo_media_manager_filename_regex',
		'kodlo_media_manager_notice_dismissed',
	);

	foreach ( $option_names as $option_name ) {
		delete_option( $option_name );
	}

	global $wpdb;
	$lock_name_pattern = $wpdb->esc_like( 'kodlo_media_manager_upload_lock_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall must discover dynamic lock option names before deleting them through the Options API.
	$lock_option_names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$lock_name_pattern
		)
	);

	foreach ( (array) $lock_option_names as $lock_option_name ) {
		if ( is_string( $lock_option_name ) ) {
			delete_option( $lock_option_name );
		}
	}
}

/** Removes plugin data from one site or every site in the current network. */
function kodlo_media_manager_uninstall(): void {
	if ( ! is_multisite() ) {
		kodlo_media_manager_delete_site_data();
		return;
	}

	$sites_per_page = 100;
	$offset         = 0;

	do {
		$site_ids = get_sites(
			array(
				'fields'  => 'ids',
				'number'  => $sites_per_page,
				'offset'  => $offset,
				'orderby' => 'id',
				'order'   => 'ASC',
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			try {
				kodlo_media_manager_delete_site_data();
			} finally {
				restore_current_blog();
			}
		}

		$offset += $sites_per_page;
	} while ( count( $site_ids ) === $sites_per_page );
}

kodlo_media_manager_uninstall();
