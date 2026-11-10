<?php
/**
 * Plugin Name: Kodlo Media Manager
 * Description: Enforce custom format, size, and naming rules for uploads to keep your WordPress media library clean, organized, and consistent.
 * Version:     1.8.8
 * Author:      Kodlo
 * Author URI:  https://kodlo.dev/
 * License:     GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: kodlo-media-manager
 * Domain Path: /languages
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Tested up to:      7.1
 *
 * ==============================================================================
 * Main loader file for Kodlo Media Manager.
 *
 * This file serves as the main plugin bootstrap. It defines core constants,
 * loads the required classes, and initializes the plugin services.
 * ==============================================================================
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

// Define core plugin constants.
define( 'KODLO_MEDIA_MANAGER_VERSION', '1.8.8' );
define( 'KODLO_MEDIA_MANAGER_FILE', __FILE__ );
define( 'KODLO_MEDIA_MANAGER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KODLO_MEDIA_MANAGER_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'KODLO_MEDIA_MANAGER_MINIMUM_PHP_VERSION', '7.4' );
define( 'KODLO_MEDIA_MANAGER_MINIMUM_WORDPRESS_VERSION', '6.6' );

/**
 * Add Settings link on the Plugins list page.
 *
 * @param array $links Current plugin list page action links.
 * @return array Modified list of action links.
 */
function kodlo_media_manager_add_settings_link( array $links ): array {
	$settings_url  = admin_url( 'options-media.php#kodlo_media_manager_section' );
	$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'kodlo-media-manager' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}

/**
 * Add "View details" link in the plugin row meta next to version and author.
 *
 * @param array  $plugin_meta Current row meta links.
 * @param string $plugin_file Path to the plugin file relative to the plugins directory.
 * @return array Modified row meta links.
 */
function kodlo_media_manager_plugin_row_meta( array $plugin_meta, string $plugin_file ): array {
	if ( plugin_basename( KODLO_MEDIA_MANAGER_FILE ) === $plugin_file ) {
		$has_details = false;
		foreach ( $plugin_meta as $meta ) {
			if ( str_contains( $meta, 'plugin-information' ) || str_contains( $meta, 'open-plugin-details-modal' ) ) {
				$has_details = true;
				break;
			}
		}
		if ( ! $has_details ) {
			add_thickbox();
			$details_url   = self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=kodlo-media-manager&TB_iframe=true&width=600&height=550' );
			$plugin_meta[] = sprintf(
				'<a href="%s" class="thickbox open-plugin-details-modal" aria-label="%s">%s</a>',
				esc_url( $details_url ),
				esc_attr__( 'More information about Kodlo Media Manager', 'kodlo-media-manager' ),
				esc_html__( 'View details', 'kodlo-media-manager' )
			);
		}
	}
	return $plugin_meta;
}

/**
 * Returns unmet runtime requirements.
 *
 * @return string[] Human-readable requirement errors.
 */
function kodlo_media_manager_get_requirement_errors(): array {
	global $wp_version;

	$errors = array();

	if ( version_compare( PHP_VERSION, KODLO_MEDIA_MANAGER_MINIMUM_PHP_VERSION, '<' ) ) {
		$errors[] = sprintf(
			/* translators: 1: required PHP version, 2: detected PHP version. */
			__( 'Kodlo Media Manager requires PHP %1$s or newer. Detected version: %2$s.', 'kodlo-media-manager' ),
			KODLO_MEDIA_MANAGER_MINIMUM_PHP_VERSION,
			PHP_VERSION
		);
	}

	if ( ! isset( $wp_version ) || version_compare( (string) $wp_version, KODLO_MEDIA_MANAGER_MINIMUM_WORDPRESS_VERSION, '<' ) ) {
		$errors[] = sprintf(
			/* translators: 1: required WordPress version, 2: detected WordPress version. */
			__( 'Kodlo Media Manager requires WordPress %1$s or newer. Detected version: %2$s.', 'kodlo-media-manager' ),
			KODLO_MEDIA_MANAGER_MINIMUM_WORDPRESS_VERSION,
			isset( $wp_version ) ? (string) $wp_version : __( 'unknown', 'kodlo-media-manager' )
		);
	}

	return $errors;
}

/** Returns whether the current runtime satisfies the plugin minimums. */
function kodlo_media_manager_meets_requirements(): bool {
	global $wp_version;

	return version_compare( PHP_VERSION, KODLO_MEDIA_MANAGER_MINIMUM_PHP_VERSION, '>=' )
		&& isset( $wp_version )
		&& version_compare( (string) $wp_version, KODLO_MEDIA_MANAGER_MINIMUM_WORDPRESS_VERSION, '>=' );
}

/** Displays runtime requirement errors to plugin administrators. */
function kodlo_media_manager_admin_requirements_notice(): void {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	foreach ( kodlo_media_manager_get_requirement_errors() as $error ) {
		echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
	}
}

/** Loads the plugin only when its runtime requirements are met. */
function kodlo_media_manager_bootstrap(): void {
	if ( ! kodlo_media_manager_meets_requirements() ) {
		return;
	}

	add_filter( 'plugin_action_links_' . plugin_basename( KODLO_MEDIA_MANAGER_FILE ), 'kodlo_media_manager_add_settings_link' );
	add_filter( 'plugin_row_meta', 'kodlo_media_manager_plugin_row_meta', 10, 2 );

	require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/settings/class-kodlo-media-manager-rule-schema.php';
	require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/upload/class-kodlo-media-manager-upload-context.php';
	require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/upload/class-kodlo-media-manager-filename-policy.php';
	require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/upload/class-kodlo-media-manager-upload-identity.php';
	require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/upload/class-kodlo-media-manager-upload-validator.php';
	require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/storage/class-kodlo-media-manager-option-lock.php';
	require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/duplicate-guard/class-kodlo-media-manager-duplicate-lookup.php';
	require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/duplicate-guard/class-kodlo-media-manager-duplicate-reservations.php';
	require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/duplicate-guard/class-kodlo-media-manager-duplicate-guard.php';
	require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/class-kodlo-media-manager-upload-handler.php';

	$duplicate_lookup       = new Kodlo_Media_Manager_Duplicate_Lookup();
	$duplicate_reservations = new Kodlo_Media_Manager_Duplicate_Reservations();
	$filename_policy        = new Kodlo_Media_Manager_Filename_Policy();
	new Kodlo_Media_Manager_Duplicate_Guard( $duplicate_lookup, $duplicate_reservations, $filename_policy );
	new Kodlo_Media_Manager_Upload_Handler( $filename_policy );

	if ( is_admin() ) {
		require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/settings/class-kodlo-media-manager-settings-page.php';
		require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/admin/class-kodlo-media-manager-install-notice.php';
		require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/duplicate-guard/class-kodlo-media-manager-duplicate-ajax-controller.php';
		require_once KODLO_MEDIA_MANAGER_PLUGIN_DIR . 'includes/class-kodlo-media-manager-assets.php';

		new Kodlo_Media_Manager_Duplicate_Ajax_Controller( $duplicate_lookup );
		new Kodlo_Media_Manager_Settings_Page();
		new Kodlo_Media_Manager_Install_Notice();
		new Kodlo_Media_Manager_Assets();
	}
}

add_action( 'admin_notices', 'kodlo_media_manager_admin_requirements_notice', 10, 0 );
add_action( 'network_admin_notices', 'kodlo_media_manager_admin_requirements_notice', 10, 0 );
add_action( 'plugins_loaded', 'kodlo_media_manager_bootstrap', 20, 0 );
