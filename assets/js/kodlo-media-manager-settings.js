/**
 * Kodlo Media Manager - Settings Screen Logic
 *
 * Manages the dynamic file rule builder table, suggestions datalists,
 * policy toggles, dimension visibility, and duplicate checks.
 */

jQuery( document ).ready( function( $ ) {
	'use strict';

	if ( typeof kodlo_media_manager_settings_data === 'undefined' || $( '#kodlo-media-manager-add-rule' ).length === 0 ) {
		return;
	}

	var suggestions = kodlo_media_manager_settings_data.suggestions || {};

	// Cached DOM references.
	var $rulesBody            = $( '#kodlo-media-manager-rules-body' );
	var $extensionSuggestions = $( '#kodlo-media-manager-extension-suggestions' );
	var $mimeSuggestions      = $( '#kodlo-media-manager-mime-suggestions' );
	var $rulesTable           = $( '.kodlo-media-manager-rules-table' );

	/**
	 * Returns a debounced version of fn that fires after delay ms of inactivity.
	 *
	 * @param {Function} fn    Function to debounce.
	 * @param {number}   delay Milliseconds.
	 * @returns {Function}
	 */
	function debounce( fn, delay ) {
		var timer;
		return function() {
			var context       = this;
			var argumentsList = arguments;
			clearTimeout( timer );
			timer = setTimeout( function() {
				fn.apply( context, argumentsList );
			}, delay );
		};
	}

	function escapeHtml( value ) {
		return String( value ).replace( /[&<>"']/g, function( char ) {
			return {
				'&': '&amp;',
				'<': '&lt;',
				'>': '&gt;',
				'"': '&quot;',
				"'": '&#039;'
			}[ char ];
		} );
	}

	// Update extension suggestions in the datalist to omit already added rules,
	// and optionally filter by the current row's MIME type (backward compatibility).
	function updateExtensionDatalist( currentInput ) {
		if ( $extensionSuggestions.length === 0 ) {
			return;
		}
		$extensionSuggestions.empty();

		var usedExtensions = {};
		$rulesBody.find( 'input[name$="[ext]"]' ).each( function() {
			if ( currentInput && this === currentInput ) {
				return;
			}
			var extensionValue = $( this ).val().trim().toLowerCase();
			if ( extensionValue ) {
				usedExtensions[ extensionValue ] = true;
			}
		} );

		var mimeFilter = '';
		if ( currentInput ) {
			var $row = $( currentInput ).closest( 'tr' );
			mimeFilter = $row.find( '.kodlo-media-manager-col-mime input' ).val().trim().toLowerCase();
		}

		Object.keys( suggestions ).forEach( function( suggestedExtension ) {
			if ( usedExtensions[ suggestedExtension ] ) {
				return;
			}
			if ( mimeFilter && suggestions[ suggestedExtension ].toLowerCase() !== mimeFilter ) {
				return;
			}
			$extensionSuggestions.append( $( '<option>' ).attr( 'value', suggestedExtension ) );
		} );
	}

	// Update MIME type suggestions in the datalist.
	// If an extension is specified in the same row, only suggest matching MIME types (symmetric mapping).
	function updateMimeDatalist( currentInput ) {
		if ( $mimeSuggestions.length === 0 ) {
			return;
		}
		$mimeSuggestions.empty();

		var extensionFilter = '';
		if ( currentInput ) {
			var $row = $( currentInput ).closest( 'tr' );
			extensionFilter = $row.find( '.kodlo-media-manager-col-extension input' ).val().trim().toLowerCase();
		}

		var mimeSuggestions = [];
		if ( extensionFilter && suggestions[ extensionFilter ] ) {
			mimeSuggestions.push( suggestions[ extensionFilter ] );
		} else {
			var seen = {};
			Object.keys( suggestions ).forEach( function( suggestedExtension ) {
				var mime = suggestions[ suggestedExtension ];
				if ( ! seen[ mime ] ) {
					seen[ mime ] = true;
					mimeSuggestions.push( mime );
				}
			} );
		}

		mimeSuggestions.forEach( function( suggestedMimeType ) {
			$mimeSuggestions.append( $( '<option>' ).attr( 'value', suggestedMimeType ) );
		} );
	}

	// Validate all rules for duplicates and dangerous types.
	function validateRules() {
		var extensionCounts = {};
		var extensionInputs = $rulesBody.find( 'input[name$="[ext]"]' );

		extensionInputs.each( function() {
			var extensionValue = $( this ).val().trim().toLowerCase();
			if ( extensionValue ) {
				extensionCounts[ extensionValue ] = ( extensionCounts[ extensionValue ] || 0 ) + 1;
			}
		} );

		var dangerous      = kodlo_media_manager_settings_data.dangerous || { exts: [], mimes: [] };
		var dangerousExtensions = dangerous.exts || [];
		var dangerousMimes = dangerous.mimes || [];

		var duplicateRuleMessage = kodlo_media_manager_settings_data.i18n.dupRule ||
			'This extension is already defined in another rule.';
		var dangerousRuleMessage = kodlo_media_manager_settings_data.i18n.dangerousRule ||
			'This file format is insecure and cannot be allowed for uploads.';

		extensionInputs.each( function() {
			var extensionValue = $( this ).val().trim().toLowerCase();
			if ( extensionValue ) {
				if ( dangerousExtensions.indexOf( extensionValue ) !== -1 ) {
					this.setCustomValidity( dangerousRuleMessage );
					return;
				}
				if ( extensionCounts[ extensionValue ] > 1 ) {
					this.setCustomValidity( duplicateRuleMessage );
					return;
				}
			}
			this.setCustomValidity( '' );
		} );

		$rulesBody.find( 'input[name$="[mime]"]' ).each( function() {
			var mimeValue = $( this ).val().trim().toLowerCase();
			if ( mimeValue ) {
				var isDangerous = false;
				for ( var mimeIndex = 0; mimeIndex < dangerousMimes.length; mimeIndex++ ) {
					if ( mimeValue.indexOf( dangerousMimes[ mimeIndex ] ) !== -1 ) {
						isDangerous = true;
						break;
					}
				}
				if ( isDangerous ) {
					this.setCustomValidity( dangerousRuleMessage );
					return;
				}
			}
			this.setCustomValidity( '' );
		} );
	}

	// Debounced versions for input event handlers.
	var debouncedValidate            = debounce( validateRules, 150 );
	var debouncedUpdateExtensionList = debounce( updateExtensionDatalist, 150 );
	var debouncedUpdateMimeList      = debounce( updateMimeDatalist, 150 );

	// Add dynamic file rule row to the table.
	$( document ).on( 'click', '#kodlo-media-manager-add-rule', function( event ) {
		event.preventDefault();

		var rowCounter = parseInt( $rulesBody.attr( 'data-row-count' ), 10 ) || 0;
		rowCounter++;
		$rulesBody.attr( 'data-row-count', rowCounter );

		// Retrieve localized labels with fallbacks.
		var extensionLabel  = escapeHtml( kodlo_media_manager_settings_data.i18n.extLabel || 'Extension' );
		var mimeLabel       = escapeHtml( kodlo_media_manager_settings_data.i18n.mimeLabel || 'MIME Type' );
		var policyLabel     = escapeHtml( kodlo_media_manager_settings_data.i18n.policyLabel || 'Upload Policy' );
		var sizeLabel       = escapeHtml( kodlo_media_manager_settings_data.i18n.sizeLabel || 'Max Size (kb)' );
		var dimLabel        = escapeHtml( kodlo_media_manager_settings_data.i18n.dimLabel || 'Max Dim (px)' );
		var actionsLabel    = escapeHtml( kodlo_media_manager_settings_data.i18n.actionsLabel || 'Actions' );
		var allowedMl       = escapeHtml( kodlo_media_manager_settings_data.i18n.allowedMl || 'Allowed (Media Library Only)' );
		var allowedGlobal   = escapeHtml( kodlo_media_manager_settings_data.i18n.allowedGlobal || 'Allowed (Globally)' );
		var blockedGlobal   = escapeHtml( kodlo_media_manager_settings_data.i18n.blockedGlobal || 'Blocked (Globally)' );
		var noLimit         = escapeHtml( kodlo_media_manager_settings_data.i18n.noLimit || 'No limit' );
		var widthLabel      = escapeHtml( kodlo_media_manager_settings_data.i18n.widthLabel || 'W' );
		var heightLabel     = escapeHtml( kodlo_media_manager_settings_data.i18n.heightLabel || 'H' );
		var deleteLabel     = escapeHtml( kodlo_media_manager_settings_data.i18n.deleteLabel || 'Delete' );
		var extensionPlaceholder = escapeHtml( kodlo_media_manager_settings_data.i18n.extPlaceholder || 'e.g. svg' );
		var mimePlaceholder = escapeHtml( kodlo_media_manager_settings_data.i18n.mimePlaceholder || 'e.g. image/svg+xml' );
		var notImageText    = escapeHtml( kodlo_media_manager_settings_data.i18n.notImage || 'Not an image' );
		var widthAriaLabel  = dimLabel + ': ' + widthLabel;
		var heightAriaLabel = dimLabel + ': ' + heightLabel;

		var rowHtml = '<tr class="kodlo-media-manager-hide-row-dimensions">' +
			'<td class="kodlo-media-manager-col-extension" data-col-name="' + extensionLabel + '">' +
				'<input type="text" name="kodlo_media_manager_rules[' + rowCounter + '][ext]" value="" ' +
					'placeholder="' + extensionPlaceholder + '" aria-label="' + extensionLabel + '" ' +
					'class="kodlo-media-manager-extension-input" list="kodlo-media-manager-extension-suggestions" />' +
			'</td>' +
			'<td class="kodlo-media-manager-col-mime" data-col-name="' + mimeLabel + '">' +
				'<input type="text" name="kodlo_media_manager_rules[' + rowCounter + '][mime]" value="" ' +
					'placeholder="' + mimePlaceholder + '" aria-label="' + mimeLabel + '" ' +
					'list="kodlo-media-manager-mime-suggestions" />' +
			'</td>' +
			'<td class="kodlo-media-manager-col-policy" data-col-name="' + policyLabel + '">' +
				'<select name="kodlo_media_manager_rules[' + rowCounter + '][policy]" ' +
					'aria-label="' + policyLabel + '">' +
					'<option value="allowed_ml">' + allowedMl + '</option>' +
					'<option value="allowed_global">' + allowedGlobal + '</option>' +
					'<option value="blocked">' + blockedGlobal + '</option>' +
				'</select>' +
			'</td>' +
			'<td class="kodlo-media-manager-col-size" data-col-name="' + sizeLabel + '">' +
				'<input type="number" name="kodlo_media_manager_rules[' + rowCounter + '][max_size]" ' +
					'value="" min="0" placeholder="' + noLimit + '" aria-label="' + sizeLabel + '" />' +
			'</td>' +
			'<td class="kodlo-media-manager-col-dimensions" data-col-name="' + dimLabel + '">' +
				'<div class="kodlo-media-manager-dimension-fields kodlo-media-manager-hidden">' +
					'<input type="number" name="kodlo_media_manager_rules[' + rowCounter + '][max_width]" ' +
						'value="" min="0" placeholder="' + widthLabel + '" aria-label="' + widthAriaLabel + '" ' +
						'class="kodlo-media-manager-dimension-input" />' +
					'<span class="kodlo-media-manager-dimension-separator" aria-hidden="true">&times;</span>' +
					'<input type="number" name="kodlo_media_manager_rules[' + rowCounter + '][max_height]" ' +
						'value="" min="0" placeholder="' + heightLabel + '" aria-label="' + heightAriaLabel + '" ' +
						'class="kodlo-media-manager-dimension-input" />' +
				'</div>' +
				'<span class="kodlo-media-manager-not-image-label">' + notImageText + '</span>' +
			'</td>' +
			'<td class="kodlo-media-manager-col-actions" data-col-name="' + actionsLabel + '">' +
				'<button type="button" class="kodlo-media-manager-delete-rule button-link" ' +
					'title="' + deleteLabel + '" aria-label="' + deleteLabel + '">' +
					'<span class="dashicons dashicons-no" aria-hidden="true"></span>' +
				'</button>' +
			'</td>' +
		'</tr>';

		$rulesBody.append( rowHtml );
		var $newRow = $rulesBody.find( 'tr' ).last();
		toggleRowDimensions( $newRow );
		toggleRowPolicy( $newRow );
		toggleRowDimensionsVisibility( $newRow );
		toggleDimensionsColumn();
		validateRules();
		updateExtensionDatalist();
		updateMimeDatalist();
		$newRow.find( 'input[name$="[ext]"]' ).trigger( 'focus' );
	} );

	// Delete file rule row from the table.
	$( document ).on( 'click', '#kodlo-media-manager-rules-body .kodlo-media-manager-delete-rule', function( event ) {
		event.preventDefault();

		var $row         = $( this ).closest( 'tr' );
		var $focusTarget = $row.next( 'tr' ).find( '.kodlo-media-manager-delete-rule' ).first();

		if ( $focusTarget.length === 0 ) {
			$focusTarget = $row.prev( 'tr' ).find( '.kodlo-media-manager-delete-rule' ).first();
		}
		if ( $focusTarget.length === 0 ) {
			$focusTarget = $( '#kodlo-media-manager-add-rule' );
		}

		$row.remove();
		toggleDimensionsColumn();
		validateRules();
		updateExtensionDatalist();
		updateMimeDatalist();
		$focusTarget.trigger( 'focus' );
	} );

	// Restrict extension input to lowercase alphanumeric characters, validate duplicates, and auto-populate MIME type.
	$( document ).on( 'input change', '#kodlo-media-manager-rules-body input[name$="[ext]"]', function() {
		var extensionValue = $( this ).val().toLowerCase().replace( /[^a-z0-9]/g, '' );
		$( this ).val( extensionValue );

		var $row       = $( this ).closest( 'tr' );
		var $mimeInput = $row.find( '.kodlo-media-manager-col-mime input' );
		if ( $mimeInput.val().trim() === '' && suggestions && suggestions[ extensionValue ] ) {
			$mimeInput.val( suggestions[ extensionValue ] );
			toggleRowDimensions( $row );
			toggleRowDimensionsVisibility( $row );
			toggleDimensionsColumn();
		}

		debouncedValidate();
		debouncedUpdateExtensionList.call( this, this );
		debouncedUpdateMimeList.call( this, this );
	} );

	$( document ).on( 'focus', '#kodlo-media-manager-rules-body input[name$="[ext]"]', function() {
		updateExtensionDatalist( this );
	} );

	$( document ).on( 'blur', '#kodlo-media-manager-rules-body input[name$="[ext]"]', function() {
		validateRules();
		updateExtensionDatalist();
		if ( ! this.checkValidity() ) {
			this.reportValidity();
		}
	} );

	$( document ).on( 'focus', '#kodlo-media-manager-rules-body input[name$="[mime]"]', function() {
		updateMimeDatalist( this );
	} );

	$( document ).on( 'blur', '#kodlo-media-manager-rules-body input[name$="[mime]"]', function() {
		validateRules();
		updateMimeDatalist();
		if ( ! this.checkValidity() ) {
			this.reportValidity();
		}
	} );

	// Toggle dimension fields and validate when MIME input changes.
	// Also handles reverse auto-population of extension when only one match exists.
	$( document ).on( 'input change', '#kodlo-media-manager-rules-body input[name$="[mime]"]', function() {
		var $row = $( this ).closest( 'tr' );
		toggleRowDimensions( $row );
		toggleRowDimensionsVisibility( $row );
		toggleDimensionsColumn();

		// Reverse auto-populate extension if it is empty and only one extension matches this MIME type.
		var $extensionInput = $row.find( '.kodlo-media-manager-col-extension input' );
		if ( $extensionInput.val().trim() === '' ) {
			var mimeValue = $( this ).val().trim().toLowerCase();
			if ( mimeValue && suggestions ) {
				var matchingExtensions = [];
				Object.keys( suggestions ).forEach( function( extension ) {
					if ( suggestions[ extension ].toLowerCase() === mimeValue ) {
						matchingExtensions.push( extension );
					}
				} );
				if ( matchingExtensions.length === 1 ) {
					$extensionInput.val( matchingExtensions[ 0 ] );
					validateRules();
					updateExtensionDatalist( $extensionInput[ 0 ] );
				}
			}
		}

		debouncedValidate();
	} );

	// Toggle dimension fields visibility helper.
	function toggleRowDimensions( $row ) {
		var mime             = $row.find( '.kodlo-media-manager-col-mime input' ).val() || '';
		var isRasterImage    = mime.indexOf( 'image/' ) === 0 && mime !== 'image/svg+xml';
		var $dimensionFields = $row.find( '.kodlo-media-manager-dimension-fields' );
		var $notImageLabel   = $row.find( '.kodlo-media-manager-not-image-label' );
		if ( isRasterImage ) {
			$dimensionFields.removeClass( 'kodlo-media-manager-hidden' );
			$notImageLabel.addClass( 'kodlo-media-manager-hidden' );
		} else {
			$dimensionFields.addClass( 'kodlo-media-manager-hidden' ).find( 'input' ).val( '' );
			$notImageLabel.removeClass( 'kodlo-media-manager-hidden' );
		}
	}

	// Toggle row dimensions visibility on mobile helper.
	function toggleRowDimensionsVisibility( $row ) {
		var mime          = $row.find( '.kodlo-media-manager-col-mime input' ).val() || '';
		var isRasterImage = mime.indexOf( 'image/' ) === 0 && mime !== 'image/svg+xml';
		var maxWidth      = parseInt( $row.find( 'input[name$="[max_width]"]' ).val(), 10 ) || 0;
		var maxHeight     = parseInt( $row.find( 'input[name$="[max_height]"]' ).val(), 10 ) || 0;

		if ( ! isRasterImage || ( maxWidth === 0 && maxHeight === 0 ) ) {
			$row.addClass( 'kodlo-media-manager-hide-row-dimensions' );
		} else {
			$row.removeClass( 'kodlo-media-manager-hide-row-dimensions' );
		}
	}

	// Toggle disable status of fields based on policy.
	function toggleRowPolicy( $row ) {
		var policy           = $row.find( '.kodlo-media-manager-col-policy select' ).val() || 'allowed_ml';
		var isBlocked        = ( policy === 'blocked' );
		var $sizeInput       = $row.find( '.kodlo-media-manager-col-size input' );
		var $dimensionInputs = $row.find( '.kodlo-media-manager-dimension-fields input' );
		if ( isBlocked ) {
			$sizeInput.prop( 'disabled', true ).addClass( 'kodlo-media-manager-input-disabled' );
			$dimensionInputs.prop( 'disabled', true ).addClass( 'kodlo-media-manager-input-disabled' );
		} else {
			$sizeInput.prop( 'disabled', false ).removeClass( 'kodlo-media-manager-input-disabled' );
			$dimensionInputs.prop( 'disabled', false ).removeClass( 'kodlo-media-manager-input-disabled' );
		}
	}

	// Toggle entire dimensions column visibility helper.
	function toggleDimensionsColumn() {
		var hasImages = false;
		$rulesBody.find( 'tr' ).each( function() {
			var mime = $( this ).find( '.kodlo-media-manager-col-mime input' ).val() || '';
			if ( mime.indexOf( 'image/' ) === 0 && mime !== 'image/svg+xml' ) {
				hasImages = true;
				return false;
			}
		} );
		if ( hasImages ) {
			$rulesTable.removeClass( 'kodlo-media-manager-hide-dimensions' );
		} else {
			$rulesTable.addClass( 'kodlo-media-manager-hide-dimensions' );
		}
	}

	// Toggle row dimensions visibility on mobile when W or H changes.
	$( document ).on(
		'input',
		'#kodlo-media-manager-rules-body input[name$="[max_width]"], ' +
			'#kodlo-media-manager-rules-body input[name$="[max_height]"]',
		function() {
			toggleRowDimensionsVisibility( $( this ).closest( 'tr' ) );
		}
	);

	// Toggle disabled state when policy option changes.
	$( document ).on( 'change', '#kodlo-media-manager-rules-body select[name$="[policy]"]', function() {
		toggleRowPolicy( $( this ).closest( 'tr' ) );
	} );

	// Enable disabled inputs on form submission so they are sent to PHP and saved.
	$rulesBody.closest( 'form' ).on( 'submit', function() {
		$rulesBody.find( ':disabled' ).prop( 'disabled', false );
	} );

	// Toggle Auto-Sanitize Filenames row visibility based on Filename Regex Pattern value.
	var $regexInput       = $( '#kodlo_media_manager_filename_regex' );
	var $sanitizeRow      = $( '.kodlo-media-manager-auto-sanitize-row' );
	var $sanitizeCheckbox = $( '#kodlo_media_manager_auto_sanitize' );
	var defaultRegex      = '^[a-zA-Z0-9_\\.-]+\\.[a-zA-Z0-9]+$';

	/** Returns the positive character class from a supported `[...] +` expression. */
	function getAutoSanitizeCharacterClass( expression ) {
		var characterClassMatch = String( expression || '' ).match( /^\[([^\]]+)\]\+$/ );
		return characterClassMatch ? characterClassMatch[ 1 ] : null;
	}

	/** Mirrors the server's deterministic ASCII character-class restriction. */
	function supportsAutoSanitizeCharacterClass( characterClass ) {
		return Boolean(
			characterClass &&
			characterClass.charAt( 0 ) !== '^' &&
			/^(?:[A-Za-z0-9_.-]|\\[.-])+$/.test( characterClass )
		);
	}

	/** Mirrors the simple positive-class grammar supported by the PHP filename policy. */
	function supportsFilenameAutoSanitization( pattern ) {
		if ( typeof pattern !== 'string' || pattern.charAt( 0 ) !== '^' || pattern.slice( -1 ) !== '$' ) {
			return false;
		}

		var patternBody = pattern.slice( 1, -1 );
		var dotPosition = patternBody.lastIndexOf( '\\.' );
		if ( dotPosition === -1 ) {
			return false;
		}

		var basenameExpression  = patternBody.slice( 0, dotPosition );
		var extensionExpression = patternBody.slice( dotPosition + 2 );
		var basenameClass       = getAutoSanitizeCharacterClass( basenameExpression );
		if ( ! supportsAutoSanitizeCharacterClass( basenameClass ) ) {
			return false;
		}

		var extensionClass = getAutoSanitizeCharacterClass( extensionExpression );
		return extensionClass === null
			? /^[A-Za-z0-9]+$/.test( extensionExpression )
			: supportsAutoSanitizeCharacterClass( extensionClass );
	}

	function toggleAutoSanitizeRow() {
		var regexValue            = $regexInput.val().trim();
		var autoSanitizeSupported = regexValue !== '' && regexValue !== defaultRegex &&
			supportsFilenameAutoSanitization( regexValue );

		if ( ! autoSanitizeSupported ) {
			$sanitizeRow.addClass( 'kodlo-media-manager-hidden' ).hide();
			$sanitizeCheckbox.prop( 'checked', false ).prop( 'disabled', true );
		} else {
			$sanitizeRow.removeClass( 'kodlo-media-manager-hidden' ).show();
			$sanitizeCheckbox.prop( 'disabled', false );
		}
	}

	if ( $regexInput.length > 0 ) {
		toggleAutoSanitizeRow();
		$regexInput.on( 'input change', toggleAutoSanitizeRow );
	}

	// Run toggle check on load.
	$rulesBody.find( 'tr' ).each( function() {
		toggleRowDimensions( $( this ) );
		toggleRowPolicy( $( this ) );
		toggleRowDimensionsVisibility( $( this ) );
	} );
	toggleDimensionsColumn();
	validateRules();
	updateExtensionDatalist();
	updateMimeDatalist();
} );
