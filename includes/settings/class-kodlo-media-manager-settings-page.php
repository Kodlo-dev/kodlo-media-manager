<?php
/**
 * Kodlo Media Manager settings registration and page rendering.
 *
 * This class adds the plugin fields and upload-rules editor to the standard
 * WordPress Media Settings screen.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

final class Kodlo_Media_Manager_Settings_Page {

	/** Registers the Media Settings hooks. */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/** Registers plugin settings, sections, and fields. */
	public function register_settings(): void {
		register_setting(
			'media',
			'kodlo_media_manager_rules',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Kodlo_Media_Manager_Rule_Schema', 'sanitize_rules' ),
				'default'           => Kodlo_Media_Manager_Rule_Schema::get_default_rules(),
			)
		);

		register_setting(
			'media',
			'kodlo_media_manager_enable_duplicate_check',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( 'Kodlo_Media_Manager_Rule_Schema', 'sanitize_checkbox' ),
				'default'           => 1,
			)
		);

		register_setting(
			'media',
			'kodlo_media_manager_restrict_general_settings',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( 'Kodlo_Media_Manager_Rule_Schema', 'sanitize_checkbox' ),
				'default'           => 0,
			)
		);

		register_setting(
			'media',
			'kodlo_media_manager_auto_sanitize',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( 'Kodlo_Media_Manager_Rule_Schema', 'sanitize_checkbox' ),
				'default'           => 1,
			)
		);

		register_setting(
			'media',
			'kodlo_media_manager_filename_regex',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Kodlo_Media_Manager_Rule_Schema', 'sanitize_filename_regex' ),
				'default'           => Kodlo_Media_Manager_Rule_Schema::get_default_filename_regex(),
			)
		);

		add_settings_section(
			'kodlo_media_manager_section',
			__( 'Media Manager Settings', 'kodlo-media-manager' ),
			array( $this, 'render_section_description' ),
			'media',
			array(
				'before_section' => '<div id="kodlo_media_manager_section" class="%s">',
				'after_section'  => '</div>',
				'section_class'  => 'kodlo-media-manager-settings-section',
			)
		);

		add_settings_field(
			'kodlo_media_manager_enable_duplicate_check_field',
			__( 'Duplicate Filenames Check', 'kodlo-media-manager' ),
			array( $this, 'render_enable_duplicate_check_checkbox' ),
			'media',
			'kodlo_media_manager_section'
		);

		add_settings_field(
			'kodlo_media_manager_restrict_general_settings_field',
			__( 'General Settings Page Uploads', 'kodlo-media-manager' ),
			array( $this, 'render_restrict_general_settings_checkbox' ),
			'media',
			'kodlo_media_manager_section'
		);

		add_settings_field(
			'kodlo_media_manager_filename_regex_field',
			__( 'Filename Regex Pattern', 'kodlo-media-manager' ),
			array( $this, 'render_filename_regex_input' ),
			'media',
			'kodlo_media_manager_section'
		);

		$stored_regex          = get_option( 'kodlo_media_manager_filename_regex', '' );
		$stored_regex          = is_string( $stored_regex ) ? $stored_regex : '';
		$is_default_regex      = '' === $stored_regex || Kodlo_Media_Manager_Rule_Schema::get_default_filename_regex() === $stored_regex;
		$auto_sanitize_allowed = ! $is_default_regex && Kodlo_Media_Manager_Rule_Schema::supports_filename_auto_sanitization( $stored_regex );
		$row_class             = 'kodlo-media-manager-auto-sanitize-row' . ( $auto_sanitize_allowed ? '' : ' kodlo-media-manager-hidden' );

		add_settings_field(
			'kodlo_media_manager_auto_sanitize_field',
			__( 'Auto-Sanitize Filenames', 'kodlo-media-manager' ),
			array( $this, 'render_auto_sanitize_checkbox' ),
			'media',
			'kodlo_media_manager_section',
			array( 'class' => $row_class )
		);
	}

	/**
	 * Renders the section introduction and upload-rules editor.
	 *
	 * @param array<string, mixed> $section WordPress Settings API section data.
	 */
	public function render_section_description( array $section = array() ): void {
		echo '<p>' . esc_html__( 'Configure the allowed formats, policies, and file size limits for WordPress uploads.', 'kodlo-media-manager' ) . '</p>';
		$this->render_rules_table();
	}

	/** Renders the upload-rules editor. */
	private function render_rules_table(): void {
		$rules      = Kodlo_Media_Manager_Rule_Schema::get_rules();
		$row_count  = count( $rules );
		$has_images = false;

		foreach ( $rules as $rule ) {
			$mime_type = $rule['mime'] ?? '';
			if ( 0 === strpos( $mime_type, 'image/' ) && 'image/svg+xml' !== $mime_type ) {
				$has_images = true;
				break;
			}
		}

		$table_class = $has_images
			? 'kodlo-media-manager-rules-table'
			: 'kodlo-media-manager-rules-table kodlo-media-manager-hide-dimensions';
		$suggestions = Kodlo_Media_Manager_Rule_Schema::get_mime_type_suggestions();
		?>
		<div class="kodlo-media-manager-settings-wrapper">
			<datalist id="kodlo-media-manager-extension-suggestions">
				<?php foreach ( array_keys( $suggestions ) as $suggested_extension ) : ?>
					<option value="<?php echo esc_attr( $suggested_extension ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<datalist id="kodlo-media-manager-mime-suggestions">
				<?php foreach ( array_unique( array_values( $suggestions ) ) as $suggested_mime_type ) : ?>
					<option value="<?php echo esc_attr( $suggested_mime_type ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<table class="<?php echo esc_attr( $table_class ); ?>">
				<thead>
					<tr>
						<th class="kodlo-media-manager-col-extension"><?php esc_html_e( 'Extension', 'kodlo-media-manager' ); ?></th>
						<th class="kodlo-media-manager-col-mime"><?php esc_html_e( 'MIME Type', 'kodlo-media-manager' ); ?></th>
						<th class="kodlo-media-manager-col-policy"><?php esc_html_e( 'Upload Policy', 'kodlo-media-manager' ); ?></th>
						<th class="kodlo-media-manager-col-size"><?php esc_html_e( 'Max Size (kb)', 'kodlo-media-manager' ); ?></th>
						<th class="kodlo-media-manager-col-dimensions"><?php esc_html_e( 'Max Dim (px)', 'kodlo-media-manager' ); ?></th>
						<th class="kodlo-media-manager-col-actions"><?php esc_html_e( 'Actions', 'kodlo-media-manager' ); ?></th>
					</tr>
				</thead>
				<tbody id="kodlo-media-manager-rules-body" data-row-count="<?php echo esc_attr( $row_count ); ?>">
					<?php
					$index = 0;
					foreach ( $rules as $rule ) :
						$extension       = $rule['ext'] ?? '';
						$mime_type       = $rule['mime'] ?? '';
						$policy          = $rule['policy'] ?? 'allowed_ml';
						$max_size        = (int) ( $rule['max_size'] ?? 0 );
						$max_width       = (int) ( $rule['max_width'] ?? 0 );
						$max_height      = (int) ( $rule['max_height'] ?? 0 );
						$max_size_value   = $max_size > 0 ? $max_size : '';
						$max_width_value  = $max_width > 0 ? $max_width : '';
						$max_height_value = $max_height > 0 ? $max_height : '';
						$is_raster_image  = 0 === strpos( $mime_type, 'image/' ) && 'image/svg+xml' !== $mime_type;
						$dimension_class  = 'kodlo-media-manager-dimension-fields' . ( $is_raster_image ? '' : ' kodlo-media-manager-hidden' );
						$not_image_class  = 'kodlo-media-manager-not-image-label' . ( $is_raster_image ? ' kodlo-media-manager-hidden' : '' );
						$is_blocked        = 'blocked' === $policy;
						$disabled_class    = $is_blocked ? ' kodlo-media-manager-input-disabled' : '';
						$max_width_label   = __( 'Max Dim (px)', 'kodlo-media-manager' ) . ': ' . __( 'W', 'kodlo-media-manager' );
						$max_height_label  = __( 'Max Dim (px)', 'kodlo-media-manager' ) . ': ' . __( 'H', 'kodlo-media-manager' );
						?>
						<tr>
							<td class="kodlo-media-manager-col-extension" data-col-name="<?php esc_attr_e( 'Extension', 'kodlo-media-manager' ); ?>">
								<input
									type="text"
									name="kodlo_media_manager_rules[<?php echo esc_attr( $index ); ?>][ext]"
									value="<?php echo esc_attr( $extension ); ?>"
									aria-label="<?php esc_attr_e( 'Extension', 'kodlo-media-manager' ); ?>"
									class="kodlo-media-manager-extension-input"
									list="kodlo-media-manager-extension-suggestions"
								/>
							</td>
							<td class="kodlo-media-manager-col-mime" data-col-name="<?php esc_attr_e( 'MIME Type', 'kodlo-media-manager' ); ?>">
								<input
									type="text"
									name="kodlo_media_manager_rules[<?php echo esc_attr( $index ); ?>][mime]"
									value="<?php echo esc_attr( $mime_type ); ?>"
									aria-label="<?php esc_attr_e( 'MIME Type', 'kodlo-media-manager' ); ?>"
									list="kodlo-media-manager-mime-suggestions"
								/>
							</td>
							<td class="kodlo-media-manager-col-policy" data-col-name="<?php esc_attr_e( 'Upload Policy', 'kodlo-media-manager' ); ?>">
								<select
									name="kodlo_media_manager_rules[<?php echo esc_attr( $index ); ?>][policy]"
									aria-label="<?php esc_attr_e( 'Upload Policy', 'kodlo-media-manager' ); ?>"
								>
									<option value="allowed_ml" <?php selected( $policy, 'allowed_ml' ); ?>>
										<?php esc_html_e( 'Allowed (Media Library Only)', 'kodlo-media-manager' ); ?>
									</option>
									<option value="allowed_global" <?php selected( $policy, 'allowed_global' ); ?>>
										<?php esc_html_e( 'Allowed (Globally)', 'kodlo-media-manager' ); ?>
									</option>
									<option value="blocked" <?php selected( $policy, 'blocked' ); ?>>
										<?php esc_html_e( 'Blocked (Globally)', 'kodlo-media-manager' ); ?>
									</option>
								</select>
							</td>
							<td class="kodlo-media-manager-col-size" data-col-name="<?php esc_attr_e( 'Max Size (kb)', 'kodlo-media-manager' ); ?>">
								<input
									type="number"
									name="kodlo_media_manager_rules[<?php echo esc_attr( $index ); ?>][max_size]"
									value="<?php echo esc_attr( $max_size_value ); ?>"
									min="0"
									placeholder="<?php esc_attr_e( 'No limit', 'kodlo-media-manager' ); ?>"
									aria-label="<?php esc_attr_e( 'Max Size (kb)', 'kodlo-media-manager' ); ?>"
									class="<?php echo esc_attr( $disabled_class ); ?>"
									<?php disabled( $is_blocked ); ?>
								/>
							</td>
							<td class="kodlo-media-manager-col-dimensions" data-col-name="<?php esc_attr_e( 'Max Dim (px)', 'kodlo-media-manager' ); ?>">
								<div class="<?php echo esc_attr( $dimension_class ); ?>">
									<input
										type="number"
										name="kodlo_media_manager_rules[<?php echo esc_attr( $index ); ?>][max_width]"
										value="<?php echo esc_attr( $max_width_value ); ?>"
										min="0"
										placeholder="<?php esc_attr_e( 'W', 'kodlo-media-manager' ); ?>"
										aria-label="<?php echo esc_attr( $max_width_label ); ?>"
										class="kodlo-media-manager-dimension-input<?php echo esc_attr( $disabled_class ); ?>"
										<?php disabled( $is_blocked ); ?>
									/>
									<span class="kodlo-media-manager-dimension-separator" aria-hidden="true">&times;</span>
									<input
										type="number"
										name="kodlo_media_manager_rules[<?php echo esc_attr( $index ); ?>][max_height]"
										value="<?php echo esc_attr( $max_height_value ); ?>"
										min="0"
										placeholder="<?php esc_attr_e( 'H', 'kodlo-media-manager' ); ?>"
										aria-label="<?php echo esc_attr( $max_height_label ); ?>"
										class="kodlo-media-manager-dimension-input<?php echo esc_attr( $disabled_class ); ?>"
										<?php disabled( $is_blocked ); ?>
									/>
								</div>
								<span class="<?php echo esc_attr( $not_image_class ); ?>"><?php esc_html_e( 'Not an image', 'kodlo-media-manager' ); ?></span>
							</td>
							<td class="kodlo-media-manager-col-actions" data-col-name="<?php esc_attr_e( 'Actions', 'kodlo-media-manager' ); ?>">
								<button
									type="button"
									class="kodlo-media-manager-delete-rule button-link"
									title="<?php esc_attr_e( 'Delete', 'kodlo-media-manager' ); ?>"
									aria-label="<?php esc_attr_e( 'Delete', 'kodlo-media-manager' ); ?>"
								>
									<span class="dashicons dashicons-no" aria-hidden="true"></span>
								</button>
							</td>
						</tr>
						<?php
						$index++;
					endforeach;
					?>
				</tbody>
			</table>
			<div class="kodlo-media-manager-rules-actions">
				<button type="button" id="kodlo-media-manager-add-rule" class="button button-secondary">
					<?php esc_html_e( 'Add New Rule', 'kodlo-media-manager' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the duplicate filename guard setting.
	 *
	 * @param array<string, mixed> $arguments WordPress Settings API field data.
	 */
	public function render_enable_duplicate_check_checkbox( array $arguments = array() ): void {
		$value = get_option( 'kodlo_media_manager_enable_duplicate_check', 1 );
		?>
		<label for="kodlo_media_manager_enable_duplicate_check">
			<input
				type="checkbox"
				id="kodlo_media_manager_enable_duplicate_check"
				name="kodlo_media_manager_enable_duplicate_check"
				value="1"
				<?php checked( $value, 1 ); ?>
			/>
			<?php esc_html_e( 'Enable duplicate filename checking during uploads.', 'kodlo-media-manager' ); ?>
		</label>
		<?php
	}

	/**
	 * Renders the General Settings upload restriction setting.
	 *
	 * @param array<string, mixed> $arguments WordPress Settings API field data.
	 */
	public function render_restrict_general_settings_checkbox( array $arguments = array() ): void {
		$value = get_option( 'kodlo_media_manager_restrict_general_settings', 0 );
		?>
		<label for="kodlo_media_manager_restrict_general_settings">
			<input
				type="checkbox"
				id="kodlo_media_manager_restrict_general_settings"
				name="kodlo_media_manager_restrict_general_settings"
				value="1"
				<?php checked( $value, 1 ); ?>
			/>
			<?php
			esc_html_e(
				'Apply plugin upload restrictions on the WordPress General Settings page (e.g., site icon uploads).',
				'kodlo-media-manager'
			);
			?>
		</label>
		<?php
	}

	/**
	 * Renders the filename auto-sanitization setting.
	 *
	 * @param array<string, mixed> $arguments WordPress Settings API field data.
	 */
	public function render_auto_sanitize_checkbox( array $arguments = array() ): void {
		$stored_regex          = get_option( 'kodlo_media_manager_filename_regex', '' );
		$stored_regex          = is_string( $stored_regex ) ? $stored_regex : '';
		$is_default_regex      = '' === $stored_regex || Kodlo_Media_Manager_Rule_Schema::get_default_filename_regex() === $stored_regex;
		$auto_sanitize_allowed = ! $is_default_regex && Kodlo_Media_Manager_Rule_Schema::supports_filename_auto_sanitization( $stored_regex );
		$value                 = $auto_sanitize_allowed ? get_option( 'kodlo_media_manager_auto_sanitize', 1 ) : 0;
		?>
		<label for="kodlo_media_manager_auto_sanitize">
			<input
				type="checkbox"
				id="kodlo_media_manager_auto_sanitize"
				name="kodlo_media_manager_auto_sanitize"
				value="1"
				<?php checked( $value, 1 ); ?>
				<?php disabled( ! $auto_sanitize_allowed ); ?>
			/>
			<?php
			esc_html_e(
				'Automatically adjust filenames to match the regular expression by removing disallowed characters and formatting.',
				'kodlo-media-manager'
			);
			?>
		</label>
		<?php
	}

	/**
	 * Renders the custom filename pattern setting.
	 *
	 * @param array<string, mixed> $arguments WordPress Settings API field data.
	 */
	public function render_filename_regex_input( array $arguments = array() ): void {
		$value = get_option( 'kodlo_media_manager_filename_regex', '' );
		?>
		<input
			type="text"
			id="kodlo_media_manager_filename_regex"
			name="kodlo_media_manager_filename_regex"
			value="<?php echo esc_attr( $value ); ?>"
			class="regular-text"
			placeholder="^[a-zA-Z0-9_\.-]+\.[a-zA-Z0-9]+$"
		/>
		<p class="description">
			<?php esc_html_e( 'Regular expression (without delimiters) to validate uploaded filenames.', 'kodlo-media-manager' ); ?>
		</p>
		<?php
	}
}
