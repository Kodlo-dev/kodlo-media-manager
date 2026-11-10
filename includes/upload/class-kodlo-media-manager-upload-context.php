<?php
/**
 * Kodlo Media Manager upload request context detection.
 *
 * Identifies native Media Library requests and the privileged General Settings
 * upload flow shared by the server-side policy and duplicate guard.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

class Kodlo_Media_Manager_Upload_Context {

	/** Returns whether verified General Settings uploads bypass plugin policies. */
	public static function bypasses_general_settings_rules(): bool {
		return ! (bool) get_option( 'kodlo_media_manager_restrict_general_settings', 0 )
			&& self::is_general_settings();
	}

	/**
	 * Returns whether the current request belongs to the WordPress Media Library.
	 *
	 * Native detection covers the wp-admin media screens, the core upload-attachment
	 * AJAX action, and the wp/v2/media REST endpoint. Site code may extend or narrow
	 * it through the kodlo_media_manager_is_media_library_request filter.
	 */
	public static function is_media_library(): bool {
		$is_rest_request  = defined( 'REST_REQUEST' ) && REST_REQUEST;
		$rest_route       = $is_rest_request ? self::get_rest_route() : '';
		$is_media_library = $is_rest_request
			? 1 === preg_match( '#(?:^|/)wp/v2/media(?:/|$)#', $rest_route )
			: self::is_native_admin_upload();

		/**
		 * Filters whether the current request is treated as a Media Library upload.
		 *
		 * A Media Library request may store formats set to "Allowed (Media Library Only)"
		 * and always runs the configured format, filename, size, dimension, and
		 * Duplicate Guard rules. Dangerous formats and formats set to "Blocked
		 * (Globally)" stay blocked, and the General Settings exemption is decided
		 * separately.
		 *
		 * Return true only for an authenticated upload flow whose caller has been
		 * verified, for example by route, capability, and calling code. The filter runs
		 * several times per request, including outside uploads, so callbacks must be
		 * inexpensive and free of side effects.
		 *
		 * @since 1.8.8
		 *
		 * @param bool   $is_media_library Whether the request matches a native Media Library
		 *                                 upload context.
		 * @param string $rest_route       Current REST route, such as '/wp/v2/media', or the
		 *                                 request path when WordPress has not resolved the
		 *                                 route. Empty outside REST requests.
		 */
		return (bool) apply_filters( 'kodlo_media_manager_is_media_library_request', $is_media_library, $rest_route );
	}

	/** Returns whether a site administrator is uploading from General Settings. */
	public static function is_general_settings(): bool {
		// WordPress verifies this nonce before the upload prefilter executes.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_REQUEST['action'] ) && is_scalar( $_REQUEST['action'] )
			? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) )
			: '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = isset( $_REQUEST['_wpnonce'] ) && is_scalar( $_REQUEST['_wpnonce'] )
			? sanitize_text_field( wp_unslash( (string) $_REQUEST['_wpnonce'] ) )
			: '';
		if ( ! wp_doing_ajax() || 'upload-attachment' !== $action || ! current_user_can( 'manage_options' )
			|| ! wp_verify_nonce( $nonce, 'media-form' ) ) {
			return false;
		}

		$referer       = isset( $_SERVER['HTTP_REFERER'] ) && is_scalar( $_SERVER['HTTP_REFERER'] )
			? esc_url_raw( wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) )
			: '';
		$referer_host  = strtolower( (string) wp_parse_url( $referer, PHP_URL_HOST ) );
		$admin_host    = strtolower( (string) wp_parse_url( admin_url(), PHP_URL_HOST ) );
		$referer_path  = untrailingslashit( (string) wp_parse_url( $referer, PHP_URL_PATH ) );
		$settings_path = '/wp-admin/options-general.php';

		return '' !== $referer_host
			&& hash_equals( $admin_host, $referer_host )
			&& $settings_path === substr( $referer_path, -strlen( $settings_path ) );
	}

	/** Returns the current REST route, falling back to the request path. */
	private static function get_rest_route(): string {
		global $wp;
		$route = is_object( $wp ) && isset( $wp->query_vars['rest_route'] )
			? (string) $wp->query_vars['rest_route']
			: '';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only REST route classification; WordPress authenticates and authorizes the endpoint.
		if ( '' === $route && isset( $_GET['rest_route'] ) && is_scalar( $_GET['rest_route'] ) ) {
			$route = sanitize_text_field( wp_unslash( (string) $_GET['rest_route'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' === $route ) {
			$request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_scalar( $_SERVER['REQUEST_URI'] )
				? esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) )
				: '';
			$route       = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		}

		return $route;
	}

	/** Returns whether a native wp-admin media screen or core attachment AJAX upload is running. */
	private static function is_native_admin_upload(): bool {
		if ( ! is_admin() ) {
			return false;
		}

		// WordPress verifies the media-form nonce in wp_ajax_upload_attachment().
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only core AJAX action classification; no authorization or mutation occurs here.
		$action = isset( $_REQUEST['action'] ) && is_scalar( $_REQUEST['action'] )
			? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( wp_doing_ajax() && 'upload-attachment' === $action ) {
			return true;
		}

		global $pagenow;
		return in_array( $pagenow, array( 'upload.php', 'media-new.php', 'async-upload.php' ), true );
	}
}
