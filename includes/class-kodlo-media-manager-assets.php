<?php
/**
 * Kodlo Media Manager admin asset registration and localization.
 *
 * This class handles registering and enqueueing the required plugin
 * stylesheets and JavaScript files. It localizes backend translation
 * variables and dynamic validation parameters into client scripts.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

class Kodlo_Media_Manager_Assets {

	/**
	 * Initializes dashboard assets injection hooks.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ), 100 );
	}

	/**
	 * Registers, configures, and enqueues stylesheets and JS logic.
	 *
	 * @param string $hook_suffix Current administrator page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook_suffix = '' ): void {
		$can_upload = current_user_can( 'upload_files' );
		$can_manage = current_user_can( 'manage_options' );
		if ( ! $can_upload && ! $can_manage ) {
			return;
		}

		global $pagenow;

		if ( $can_manage && ! (bool) get_option( 'kodlo_media_manager_notice_dismissed', 0 ) ) {
			wp_enqueue_script(
				'kodlo-media-manager-notice-js',
				KODLO_MEDIA_MANAGER_PLUGIN_URL . 'assets/js/kodlo-media-manager-notice.js',
				array( 'jquery' ),
				KODLO_MEDIA_MANAGER_VERSION,
				true
			);
			wp_localize_script(
				'kodlo-media-manager-notice-js',
				'KODLO_MEDIA_MANAGER_NOTICE',
				array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'kodlo_media_manager_dismiss_nonce' ),
				)
			);
		}

		// Enqueue settings page assets.
		if ( $can_manage && 'options-media.php' === $pagenow ) {
			wp_enqueue_style(
				'kodlo-media-manager-settings-css',
				KODLO_MEDIA_MANAGER_PLUGIN_URL . 'assets/css/kodlo-media-manager-settings.css',
				array(),
				KODLO_MEDIA_MANAGER_VERSION
			);

			wp_enqueue_script(
				'kodlo-media-manager-settings-js',
				KODLO_MEDIA_MANAGER_PLUGIN_URL . 'assets/js/kodlo-media-manager-settings.js',
				array( 'jquery' ),
				KODLO_MEDIA_MANAGER_VERSION,
				true
			);

			$suggestions = Kodlo_Media_Manager_Rule_Schema::get_mime_type_suggestions();

			wp_localize_script(
				'kodlo-media-manager-settings-js',
				'kodlo_media_manager_settings_data',
				array(
					'suggestions' => $suggestions,
					'dangerous'   => array(
						'exts'  => Kodlo_Media_Manager_Rule_Schema::get_dangerous_extensions(),
						'mimes' => Kodlo_Media_Manager_Rule_Schema::get_dangerous_mime_types(),
					),
					'i18n'        => array(
						'extLabel'        => __( 'Extension', 'kodlo-media-manager' ),
						'mimeLabel'       => __( 'MIME Type', 'kodlo-media-manager' ),
						'policyLabel'     => __( 'Upload Policy', 'kodlo-media-manager' ),
						'sizeLabel'       => __( 'Max Size (kb)', 'kodlo-media-manager' ),
						'dimLabel'        => __( 'Max Dim (px)', 'kodlo-media-manager' ),
						'actionsLabel'    => __( 'Actions', 'kodlo-media-manager' ),
						'allowedMl'       => __( 'Allowed (Media Library Only)', 'kodlo-media-manager' ),
						'allowedGlobal'   => __( 'Allowed (Globally)', 'kodlo-media-manager' ),
						'blockedGlobal'   => __( 'Blocked (Globally)', 'kodlo-media-manager' ),
						'noLimit'         => __( 'No limit', 'kodlo-media-manager' ),
						'widthLabel'      => __( 'W', 'kodlo-media-manager' ),
						'heightLabel'     => __( 'H', 'kodlo-media-manager' ),
						'deleteLabel'     => __( 'Delete', 'kodlo-media-manager' ),
						'extPlaceholder'  => __( 'e.g. svg', 'kodlo-media-manager' ),
						'mimePlaceholder' => __( 'e.g. image/svg+xml', 'kodlo-media-manager' ),
						'notImage'        => __( 'Not an image', 'kodlo-media-manager' ),
						'dupRule'         => __( 'This extension is already defined in another rule.', 'kodlo-media-manager' ),
						'dangerousRule'   => __( 'This file format is insecure and cannot be allowed for uploads.', 'kodlo-media-manager' ),
					),
				)
			);
		}

		if ( ! $can_upload ) {
			return;
		}

		if ( ! (bool) get_option( 'kodlo_media_manager_restrict_general_settings', 0 )
			&& $can_manage
			&& 'options-general.php' === $pagenow ) {
			return;
		}

		// Attach the guard only where WordPress or another component already loaded the media UI.
		if ( ! wp_script_is( 'media-views', 'enqueued' ) ) {
			return;
		}

		wp_register_script(
			'kodlo-media-manager-js',
			KODLO_MEDIA_MANAGER_PLUGIN_URL . 'assets/js/kodlo-media-manager.js',
			array( 'jquery', 'media-views' ),
			KODLO_MEDIA_MANAGER_VERSION,
			true
		);

		wp_enqueue_style(
			'kodlo-media-manager-uploader-css',
			KODLO_MEDIA_MANAGER_PLUGIN_URL . 'assets/css/kodlo-media-manager-uploader.css',
			array(),
			KODLO_MEDIA_MANAGER_VERSION
		);

		// Get active rules list.
		$rules              = Kodlo_Media_Manager_Rule_Schema::get_rules();
		$allowed_extensions = array();
		foreach ( $rules as $extension => $rule ) {
			if ( is_array( $rule )
				&& in_array( $rule['policy'] ?? '', array( 'allowed_ml', 'allowed_global' ), true )
				&& ! ( 'image/svg+xml' === strtolower( (string) ( $rule['mime'] ?? '' ) ) && 'svg' !== $extension ) ) {
				$allowed_extensions[] = $extension;
			}
		}

		$stored_regex   = get_option( 'kodlo_media_manager_filename_regex', '' );
		$filename_regex = is_string( $stored_regex ) ? $stored_regex : '';
		$default_regex  = Kodlo_Media_Manager_Rule_Schema::get_default_filename_regex();
		if ( ! Kodlo_Media_Manager_Rule_Schema::is_safe_filename_regex( $filename_regex ) ) {
			$filename_regex = $default_regex;
		}

		// Pass options and translated strings to Javascript.
		wp_localize_script(
			'kodlo-media-manager-js',
			'KODLO_MEDIA_MANAGER_DATA',
			array(
				'ajax'                 => admin_url( 'admin-ajax.php' ),
				'nonce'                => wp_create_nonce( 'kodlo_media_manager_guard_nonce' ),
				'rules'                => $rules,
				'allowedExts'          => $allowed_extensions,
				'enableDuplicateCheck' => (bool) get_option( 'kodlo_media_manager_enable_duplicate_check', 1 ),
				'autoSanitize'         => $default_regex === $filename_regex
					|| ( Kodlo_Media_Manager_Rule_Schema::supports_filename_auto_sanitization( $filename_regex )
						&& (bool) get_option( 'kodlo_media_manager_auto_sanitize', 1 ) ),
				'filenameRegex'        => $filename_regex,
				'filenameAccentMap'    => $this->get_filename_accent_map(),
				'i18n'                 => array(
					'ok'                 => __( 'OK', 'kodlo-media-manager' ),
					'filterTitle'        => __( 'Allowed Files', 'kodlo-media-manager' ),
					'blockTitle'         => __( 'File Format Blocked', 'kodlo-media-manager' ),
					'validationTitle'    => __( 'Upload Validation Unavailable', 'kodlo-media-manager' ),
					'duplicateUnavailable' => __(
						'Duplicate filename validation is temporarily unavailable. Please try the upload again.',
						'kodlo-media-manager'
					),
					'pngWebpAvifBlocked' => __(
						'PNG images are not allowed. This image must be WEBP or AVIF. Convert it to WEBP or AVIF using a converter.',
						'kodlo-media-manager'
					),
					'pngWebpBlocked'     => __(
						'PNG images are not allowed. This image must be WEBP. Convert it to WEBP using a converter.',
						'kodlo-media-manager'
					),
					'pngAvifBlocked'     => __(
						'PNG images are not allowed. This image must be AVIF. Convert it to AVIF using a converter.',
						'kodlo-media-manager'
					),
					'pngOptimizedOnly'   => __( 'PNG images are not allowed. It is recommended to use optimized images.', 'kodlo-media-manager' ),
					'jpgWebpAvifBlocked' => __(
						'JPG/JPEG images are not allowed. This image must be WEBP or AVIF. Convert it to WEBP or AVIF using a converter.',
						'kodlo-media-manager'
					),
					'jpgWebpBlocked'     => __(
						'JPG/JPEG images are not allowed. This image must be WEBP. Convert it to WEBP using a converter.',
						'kodlo-media-manager'
					),
					'jpgAvifBlocked'     => __(
						'JPG/JPEG images are not allowed. This image must be AVIF. Convert it to AVIF using a converter.',
						'kodlo-media-manager'
					),
					'jpgOptimizedOnly'   => __( 'JPG/JPEG images are not allowed. It is recommended to use optimized images.', 'kodlo-media-manager' ),
					// translators: %s: file extension name.
					'formatBlocked'      => __( 'The %s format is blocked globally on this site.', 'kodlo-media-manager' ),
					'onlyAllowed'        => __( 'Only the configured formats are allowed.', 'kodlo-media-manager' ),
					'invalidName'        => __( 'Filename is invalid or does not match the required validation pattern.', 'kodlo-media-manager' ),
					// translators: 1: file name, 2: max size limit in KB.
					'tooBig'             => __( 'File "%1$s" exceeds the %2$d KB limit.', 'kodlo-media-manager' ),
					// translators: 1: file name, 2: max width limit in pixels, 3: max height limit in pixels.
					'tooWideOrHigh'      => __( 'Image "%1$s" exceeds the allowed dimensions: %2$d × %3$d px (Width × Height).', 'kodlo-media-manager' ),
					// translators: %s: file name.
					'dupBlocked'         => __(
						'Duplicate filename detected: "%s" already exists in the Media Library. Please reuse the existing file or delete/rename it first.',
						'kodlo-media-manager'
					),
				),
			)
		);

		wp_enqueue_script( 'kodlo-media-manager-js' );
	}

	/**
	 * Builds the browser map from the active locale's WordPress accent rules.
	 *
	 * @return array<string, string>
	 */
	private function get_filename_accent_map(): array {
		static $accent_map = null;

		if ( is_array( $accent_map ) ) {
			return $accent_map;
		}

		$characters = array();
		foreach ( array( array( 0x00A0, 0x0259 ), array( 0x1E9E, 0x1EF9 ) ) as $range ) {
			for ( $codepoint = $range[0]; $codepoint <= $range[1]; ++$codepoint ) {
				$characters[] = html_entity_decode( '&#x' . dechex( $codepoint ) . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		$characters[] = '€';

		$replacements = explode( '|', remove_accents( implode( '|', $characters ) ) );
		if ( count( $characters ) !== count( $replacements ) ) {
			return array();
		}

		$accent_map = array();
		foreach ( $characters as $index => $character ) {
			$replacement = $replacements[ $index ];
			if ( $character !== $replacement && 1 === preg_match( '/^[\x00-\x7F]*$/D', $replacement ) ) {
				$accent_map[ $character ] = $replacement;
			}
		}

		return $accent_map;
	}
}
