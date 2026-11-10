/**
 * Kodlo Media Manager - Client-Side Upload Guard
 *
 * Intercepts files added to the WordPress media uploader queue (Plupload).
 * Enforces extension filters, file size limits, custom name sanitization,
 * and duplicate file checks before files are sent to the server.
 */

( function( $ ) {
	'use strict';

	if ( typeof KODLO_MEDIA_MANAGER_DATA === 'undefined' ) {
		return;
	}

	var DIMENSION_CHECK_CONCURRENCY = 4;
	var DIMENSION_CHECK_TIMEOUT     = 10000;
	var DUPLICATE_CHECK_BATCH_SIZE  = 50;
	var DUPLICATE_CHECK_TIMEOUT     = 15000;
	var activeDialog               = null;
	var dialogCounter              = 0;

	/**
	 * Makes a POST request expecting JSON response.
	 *
	 * @param {Object} data Query parameters.
	 * @returns {Promise}
	 */
	function postJSON( data ) {
		return $.ajax( {
			url: KODLO_MEDIA_MANAGER_DATA.ajax,
			type: 'POST',
			data: data,
			dataType: 'json',
			timeout: DUPLICATE_CHECK_TIMEOUT
		} );
	}

	/**
	 * Transliterates Cyrillic characters to Latin equivalents.
	 *
	 * @param {string} input Input string.
	 * @returns {string} Transliterated string.
	 */
	function transliterateCyrillic( input ) {
		var mapping = {
			'а': 'a', 'б': 'b', 'в': 'v', 'г': 'g', 'ґ': 'g', 'д': 'd', 'е': 'e', 'є': 'ye',
			'ж': 'zh', 'з': 'z', 'и': 'y', 'і': 'i', 'ї': 'yi', 'й': 'y', 'к': 'k', 'л': 'l',
			'м': 'm', 'н': 'n', 'о': 'o', 'п': 'p', 'р': 'r', 'с': 's', 'т': 't', 'у': 'u',
			'ф': 'f', 'х': 'kh', 'ц': 'ts', 'ч': 'ch', 'ш': 'sh', 'щ': 'shch', 'ь': '',
			'ю': 'yu', 'я': 'ya', 'ы': 'y', 'э': 'e', 'ё': 'yo', 'ъ': '',
			'А': 'A', 'Б': 'B', 'В': 'V', 'Г': 'G', 'Ґ': 'G', 'Д': 'D', 'Е': 'E', 'Є': 'Ye',
			'Ж': 'Zh', 'З': 'Z', 'И': 'Y', 'І': 'I', 'Ї': 'Yi', 'Й': 'Y', 'К': 'K', 'Л': 'L',
			'М': 'M', 'Н': 'N', 'О': 'O', 'П': 'P', 'Р': 'R', 'С': 'S', 'Т': 'T', 'У': 'U',
			'Ф': 'F', 'Х': 'Kh', 'Ц': 'Ts', 'Ч': 'Ch', 'Ш': 'Sh', 'Щ': 'Shch', 'Ь': '',
			'Ю': 'Yu', 'Я': 'Ya', 'Ы': 'Y', 'Э': 'E', 'Ё': 'Yo', 'Ъ': ''
		};

		return String( input ).split( '' ).map( function( char ) {
			return mapping[ char ] !== undefined ? mapping[ char ] : char;
		} ).join( '' );
	}

	/**
	 * Applies the active WordPress locale's accent conversions in the browser.
	 *
	 * @param {string} input Input string.
	 * @returns {string} ASCII-normalized string.
	 */
	function removeFilenameAccents( input ) {
		var accentMap = KODLO_MEDIA_MANAGER_DATA.filenameAccentMap || {};
		var normalized = String( input ).split( '' ).map( function( character ) {
			return Object.prototype.hasOwnProperty.call( accentMap, character ) ? accentMap[ character ] : character;
		} ).join( '' );

		try {
			return normalized.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
		} catch ( error ) {
			return normalized;
		}
	}

	/**
	 * Builds the configured filename regex without allowing an invalid pattern
	 * to stop the complete uploader guard script.
	 *
	 * @returns {RegExp|null}
	 */
	function getFilenameRegex() {
		try {
			return new RegExp( KODLO_MEDIA_MANAGER_DATA.filenameRegex );
		} catch ( error ) {
			return null;
		}
	}

	/**
	 * Sanitizes file names to lowercase, latin characters, hyphens, and underscores.
	 *
	 * @param {string} name Original filename.
	 * @returns {string} Sanitized filename.
	 */
	function sanitizeName( name ) {
		var parts = String( name || '' ).split( '.' );
		if ( parts.length < 2 ) {
			return String( name || '' );
		}

		var extension = parts.pop().toLowerCase();
		var base      = parts.join( '.' );

		// Check if the original filename already matches the regex pattern.
		var regexSource = KODLO_MEDIA_MANAGER_DATA.filenameRegex;
		var basePattern = getFilenameRegex();
		if ( basePattern && basePattern.test( name ) ) {
			return name;
		}

		if ( ! KODLO_MEDIA_MANAGER_DATA.autoSanitize ) {
			return name;
		}

		base = removeFilenameAccents( transliterateCyrillic( base ) );

		// Convert case.
		var allowsUppercase = /[A-Z]/.test( regexSource );
		var allowsLowercase = /[a-z]/.test( regexSource );
		if ( allowsLowercase && ! allowsUppercase ) {
			base = base.toLowerCase();
		} else if ( ! allowsLowercase && allowsUppercase ) {
			base = base.toUpperCase();
		} else {
			base = base.toLowerCase();
		}

		// Detect word separator and replace spaces.
		var allowsHyphen     = false;
		var allowsUnderscore = false;

		var matches = regexSource.match( /\[([^\]]+)\]/g );
		if ( matches ) {
			var allowedCharacters = '';
			matches.forEach( function( characterClassMatch ) {
				allowedCharacters += characterClassMatch.slice( 1, -1 );
			} );
			var basenameCharacterClass = matches[ 0 ].slice( 1, -1 );
			allowsHyphen = basenameCharacterClass.indexOf( '\\-' ) !== -1 ||
				basenameCharacterClass.charAt( 0 ) === '-' ||
				basenameCharacterClass.charAt( basenameCharacterClass.length - 1 ) === '-';
			allowsUnderscore = allowedCharacters.indexOf( '_' ) !== -1;
		} else {
			allowsHyphen     = regexSource.indexOf( '-' ) !== -1;
			allowsUnderscore = regexSource.indexOf( '_' ) !== -1;
		}

		if ( allowsHyphen && allowsUnderscore ) {
			base = base.replace( /\s+/g, '-' );
		} else if ( allowsUnderscore ) {
			base = base.replace( /\s+/g, '_' );
		} else if ( allowsHyphen ) {
			base = base.replace( /\s+/g, '-' );
		} else {
			base = base.replace( /\s+/g, '' );
		}

		// Strip characters not in the allowed regex character class.
		if ( matches ) {
			var sanitizationCharacterClass = matches[ 0 ].slice( 1, -1 );
			try {
				var disallowedCharacterPattern = new RegExp( '[^' + sanitizationCharacterClass + ']+', 'g' );
				base = base.replace( disallowedCharacterPattern, '' );
			} catch ( error ) {
				base = base.replace( /[^a-z0-9_-]+/g, '' );
			}
		} else {
			base = base.replace( /[^a-z0-9_-]+/g, '' );
		}

		// Collapse repeated separators and strip leading/trailing ones.
		if ( allowsHyphen && allowsUnderscore ) {
			base = base.replace( /[-_]{2,}/g, '-' ).replace( /^[-_]+|[-_]+$/g, '' );
		} else if ( allowsUnderscore ) {
			base = base.replace( /_{2,}/g, '_' ).replace( /^_+|_+$/g, '' );
		} else if ( allowsHyphen ) {
			base = base.replace( /-{2,}/g, '-' ).replace( /^-+|-+$/g, '' );
		}

		if ( ! base ) {
			base = 'untitled';
		}

		return base + '.' + extension;
	}

	/**
	 * Extracts extension from file name.
	 *
	 * @param {string} name Filename.
	 * @returns {string} File extension in lowercase.
	 */
	function getExtension( name ) {
		name  = String( name || '' );
		var dotPosition = name.lastIndexOf( '.' );
		return dotPosition === -1 ? '' : name.slice( dotPosition + 1 ).toLowerCase();
	}

	/**
	 * Checks if an extension is permitted in the Media Library.
	 *
	 * @param {string} extension File extension.
	 * @returns {boolean} True if allowed.
	 */
	function isAllowedExtension( extension ) {
		var rule = KODLO_MEDIA_MANAGER_DATA.rules[ extension ];
		if ( ! rule ) {
			return false;
		}
		return rule.policy === 'allowed_ml' || rule.policy === 'allowed_global';
	}

	/**
	 * Returns the appropriate i18n block message for a given extension.
	 * For png/jpg, suggests converting to webp/avif if those formats are allowed.
	 * For other extensions, returns the generic blocked format message.
	 *
	 * @param {string} extension File extension in lowercase.
	 * @returns {string} Translated message string.
	 */
	function getBlockMessage( extension ) {
		var isWebp = isAllowedExtension( 'webp' );
		var isAvif = isAllowedExtension( 'avif' );

		if ( extension === 'png' ) {
			if ( isWebp && isAvif ) { return KODLO_MEDIA_MANAGER_DATA.i18n.pngWebpAvifBlocked; }
			if ( isWebp )           { return KODLO_MEDIA_MANAGER_DATA.i18n.pngWebpBlocked; }
			if ( isAvif )           { return KODLO_MEDIA_MANAGER_DATA.i18n.pngAvifBlocked; }
			return KODLO_MEDIA_MANAGER_DATA.i18n.pngOptimizedOnly;
		}

		if ( [ 'jpg', 'jpeg', 'jpe' ].indexOf( extension ) !== -1 ) {
			if ( isWebp && isAvif ) { return KODLO_MEDIA_MANAGER_DATA.i18n.jpgWebpAvifBlocked; }
			if ( isWebp )           { return KODLO_MEDIA_MANAGER_DATA.i18n.jpgWebpBlocked; }
			if ( isAvif )           { return KODLO_MEDIA_MANAGER_DATA.i18n.jpgAvifBlocked; }
			return KODLO_MEDIA_MANAGER_DATA.i18n.jpgOptimizedOnly;
		}

		return KODLO_MEDIA_MANAGER_DATA.i18n.formatBlocked.replace( '%s', extension.toUpperCase() );
	}

	/**
	 * Validates that a file format is not globally blocked.
	 * Returns an error message string, or null if the format is not blocked.
	 *
	 * @param {string} extension File extension.
	 * @param {Object} rule Rule configuration object.
	 * @returns {string|null}
	 */
	function validateBlockedFormat( extension, rule ) {
		if ( ! rule || rule.policy !== 'blocked' ) {
			return null;
		}
		return getBlockMessage( extension );
	}

	/**
	 * Validates that a file format is allowed in the Media Library.
	 * Returns an error message string, or null if the format is allowed.
	 *
	 * @param {string} extension File extension.
	 * @returns {string|null}
	 */
	function validateAllowedFormat( extension ) {
		if ( isAllowedExtension( extension ) ) {
			return null;
		}
		if ( extension === 'png' || [ 'jpg', 'jpeg', 'jpe' ].indexOf( extension ) !== -1 ) {
			return getBlockMessage( extension );
		}
		return KODLO_MEDIA_MANAGER_DATA.i18n.onlyAllowed;
	}

	/**
	 * Validates that filename matches the configured regex pattern.
	 * Returns an error message string, or null if valid.
	 *
	 * @param {Object} file Plupload file object.
	 * @returns {string|null}
	 */
	function validateFilename( file ) {
		var pattern = getFilenameRegex();
		return pattern && pattern.test( file.name ) ? null : KODLO_MEDIA_MANAGER_DATA.i18n.invalidName;
	}

	/**
	 * Validates that file size is within the configured limit.
	 * Returns an error message string, or null if within limit.
	 *
	 * @param {Object} file Plupload file object.
	 * @param {Object} rule Rule configuration object.
	 * @returns {string|null}
	 */
	function validateFileSize( file, rule ) {
		if ( ! rule || ! ( rule.max_size > 0 ) ) {
			return null;
		}
		if ( file.size > rule.max_size * 1024 ) {
			return KODLO_MEDIA_MANAGER_DATA.i18n.tooBig
				.replace( '%1$s', file.name )
				.replace( '%2$d', rule.max_size );
		}
		return null;
	}

	/**
	 * Checks image dimensions against the configured limits.
	 *
	 * @param {Object} uploader Plupload instance.
	 * @param {Object} file Plupload file object.
	 * @param {Object} rule Rule configuration object.
	 * @returns {Promise|null} Promise settled after validation, or null when no check is needed.
	 */
	function checkDimensionsAsync( uploader, file, rule ) {
		var maxWidth  = rule ? parseInt( rule.max_width, 10 ) : 0;
		var maxHeight = rule ? parseInt( rule.max_height, 10 ) : 0;
		var source;

		if ( maxWidth <= 0 && maxHeight <= 0 ) {
			return null;
		}

		try {
			source = file.getSource();
		} catch ( error ) {
			return null;
		}

		var rawFile = source && source.getSource ? source.getSource() : null;
		if ( ! rawFile || typeof File === 'undefined' || ! ( rawFile instanceof File )
			|| typeof rawFile.type !== 'string' || rawFile.type.indexOf( 'image/' ) !== 0 ) {
			return null;
		}

		return enqueueDimensionCheck( uploader, function() {
			var deferred = $.Deferred();
			var imageUrl;
			var image = new Image();
			var settled = false;
			var timeoutId;

			function finish() {
				if ( settled ) {
					return;
				}
				settled = true;
				clearTimeout( timeoutId );
				image.onload  = null;
				image.onerror = null;
				if ( imageUrl ) {
					try {
						URL.revokeObjectURL( imageUrl );
					} catch ( error ) {}
				}
				deferred.resolve();
			}

			image.onload = function() {
				if ( ( maxWidth > 0 && image.width > maxWidth ) || ( maxHeight > 0 && image.height > maxHeight ) ) {
					if ( rejectFile( uploader, file ) ) {
						window.alert(
							KODLO_MEDIA_MANAGER_DATA.i18n.tooWideOrHigh
								.replace( '%1$s', file.name )
								.replace( '%2$d', maxWidth )
								.replace( '%3$d', maxHeight )
						);
					}
				}
				finish();
			};
			image.onerror = finish;

			try {
				imageUrl = URL.createObjectURL( rawFile );
				timeoutId = setTimeout( finish, DIMENSION_CHECK_TIMEOUT );
				image.src = imageUrl;
			} catch ( error ) {
				finish();
			}

			return deferred.promise();
		} );
	}

	/**
	 * Queues a dimension inspection without creating an unbounded number of images.
	 *
	 * @param {Object}   uploader Plupload instance.
	 * @param {Function} inspect Starts one image inspection and returns its promise.
	 * @returns {Promise} Promise settled after the queued inspection completes.
	 */
	function enqueueDimensionCheck( uploader, inspect ) {
		var queueState = uploader.__kodlo_media_manager_dimension_queue;
		var deferred   = $.Deferred();

		if ( ! queueState ) {
			queueState = { active: 0, pending: [] };
			uploader.__kodlo_media_manager_dimension_queue = queueState;
		}

		queueState.pending.push( { deferred: deferred, inspect: inspect } );
		drainDimensionQueue( uploader );

		return deferred.promise();
	}

	/**
	 * Starts queued dimension inspections up to the configured concurrency limit.
	 *
	 * @param {Object} uploader Plupload instance.
	 */
	function drainDimensionQueue( uploader ) {
		var queueState = uploader.__kodlo_media_manager_dimension_queue;
		if ( ! queueState ) {
			return;
		}

		while ( queueState.active < DIMENSION_CHECK_CONCURRENCY && queueState.pending.length > 0 ) {
			( function( queuedCheck ) {
				var inspection;
				queueState.active++;

				try {
					inspection = queuedCheck.inspect();
				} catch ( error ) {
					inspection = null;
				}

				if ( ! inspection || typeof inspection.always !== 'function' ) {
					queueState.active--;
					queuedCheck.deferred.resolve();
					drainDimensionQueue( uploader );
					return;
				}

				inspection.always( function() {
					queueState.active--;
					queuedCheck.deferred.resolve();
					drainDimensionQueue( uploader );
				} );
			} )( queueState.pending.shift() );
		}
	}

	/**
	 * Sends a single batch AJAX request to check if any of the given filenames already exist.
	 * Returns a promise resolving to an object keyed by filename with boolean values.
	 *
	 * @param {string[]} names Array of sanitized filenames.
	 * @returns {Promise}
	 */
	function checkDuplicateBatch( names ) {
		return postJSON( {
			action: 'kodlo_media_manager_check_duplicate',
			names: names,
			_wpnonce: KODLO_MEDIA_MANAGER_DATA.nonce
		} );
	}

	/**
	 * Returns a complete boolean result map from a successful duplicate response.
	 *
	 * @param {Object}   response     Parsed AJAX response.
	 * @param {Object[]} requestFiles Files covered by the request.
	 * @returns {Object|null} Validated result map, or null for an invalid response.
	 */
	function getDuplicateResultMap( response, requestFiles ) {
		if ( ! response || response.success !== true ) {
			return null;
		}

		var exists = response.exists;
		if ( ! exists && response.data ) {
			exists = response.data.exists;
		}
		if ( Object.prototype.toString.call( exists ) !== '[object Object]' ) {
			return null;
		}

		for ( var index = 0; index < requestFiles.length; index++ ) {
			var filename = requestFiles[ index ].name;
			if ( ! Object.prototype.hasOwnProperty.call( exists, filename ) || typeof exists[ filename ] !== 'boolean' ) {
				return null;
			}
		}

		return exists;
	}

	/**
	 * Renders a custom styled modal overlay for warnings.
	 *
	 * @param {string} title Warning header.
	 * @param {string} text Detailed instruction.
	 */
	function showModal( title, text ) {
		if ( activeDialog ) {
			activeDialog.title.text( title || '' );
			activeDialog.description.text( text || '' );
			activeDialog.button.trigger( 'focus' );
			return;
		}

		dialogCounter++;
		var titleId       = 'kodlo-media-manager-upload-dialog-title-' + dialogCounter;
		var descriptionId = 'kodlo-media-manager-upload-dialog-description-' + dialogCounter;
		var previousFocus = document.activeElement;
		var overlay       = $( '<div class="kodlo-media-manager-upload-dialog-overlay"></div>' );
		var dialog        = $(
			'<div class="kodlo-media-manager-upload-dialog wp-core-ui" role="dialog" aria-modal="true"></div>'
		)
			.attr( 'aria-labelledby', titleId )
			.attr( 'aria-describedby', descriptionId );
		var heading = $( '<h2 class="kodlo-media-manager-upload-dialog__title"></h2>' )
			.attr( 'id', titleId )
			.text( title || '' );
		var description = $( '<p class="kodlo-media-manager-upload-dialog__description"></p>' )
			.attr( 'id', descriptionId )
			.text( text || '' );
		var actions = $( '<div class="kodlo-media-manager-upload-dialog__actions"></div>' );
		var button      = $( '<button type="button" class="button button-primary button-large"></button>' )
			.text( KODLO_MEDIA_MANAGER_DATA.i18n.ok || 'OK' );

		function closeDialog() {
			if ( ! activeDialog ) {
				return;
			}
			$( document ).off( 'keydown.kodloMediaManagerDialog' );
			activeDialog.overlay.remove();
			activeDialog = null;

			var focusStillExists = ! document.documentElement || document.documentElement.contains( previousFocus );
			if ( previousFocus && focusStillExists && typeof previousFocus.focus === 'function' ) {
				try {
					previousFocus.focus();
				} catch ( error ) {}
			}
		}

		button.on( 'click', closeDialog );
		overlay.on( 'click', function( event ) {
			if ( event.target === event.currentTarget ) {
				closeDialog();
			}
		} );
		$( document ).off( 'keydown.kodloMediaManagerDialog' ).on( 'keydown.kodloMediaManagerDialog', function( event ) {
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				closeDialog();
			} else if ( event.key === 'Tab' ) {
				event.preventDefault();
				button.trigger( 'focus' );
			}
		} );

		actions.append( button );
		dialog.append( heading, description, actions );
		overlay.append( dialog );
		$( 'body' ).append( overlay );
		activeDialog = {
			button: button,
			description: description,
			overlay: overlay,
			title: heading
		};
		button.trigger( 'focus' );
	}

	/**
	 * Configures Plupload settings filters.
	 *
	 * @param {Object} uploader Plupload instance.
	 */
	function applyUploaderFilters( uploader ) {
		if ( ! uploader || ! uploader.settings ) {
			return;
		}

		var allowedExtensions = ( KODLO_MEDIA_MANAGER_DATA.allowedExts || [] ).join( ',' );
		uploader.settings.filters = uploader.settings.filters || {};
		uploader.settings.filters.mime_types = [
			{
				title: KODLO_MEDIA_MANAGER_DATA.i18n.filterTitle || 'Allowed Files',
				extensions: allowedExtensions
			}
		];

		try {
			uploader.refresh();
		} catch ( error ) {}
	}

	/**
	 * Removes a rejected file once, even when concurrent checks reject it.
	 *
	 * @param {Object} uploader Plupload instance.
	 * @param {Object} file Plupload file object.
	 * @returns {boolean} True when the file was newly rejected.
	 */
	function rejectFile( uploader, file ) {
		if ( file.__kodlo_media_manager_rejected ) {
			return false;
		}
		file.__kodlo_media_manager_rejected = true;
		uploader.removeFile( file );
		return true;
	}

	/**
	 * Starts one shared validation barrier for an uploader batch.
	 *
	 * @param {Object}    uploader   Plupload instance.
	 * @param {Promise[]} validations Pending validation promises.
	 */
	function waitForValidations( uploader, validations ) {
		if ( validations.length === 0 ) {
			return;
		}

		var validationState = uploader.__kodlo_media_manager_validation_state;
		if ( ! validationState ) {
			validationState = { pending: 0, resume: false };
			uploader.__kodlo_media_manager_validation_state = validationState;
		}

		var uploaderWasStarted = isUploaderStarted( uploader );
		validationState.pending++;
		validationState.resume = validationState.resume || uploaderWasStarted;
		if ( uploaderWasStarted ) {
			try {
				uploader.stop();
			} catch ( error ) {}
		}

		var settledValidations = validations.map( function( validation ) {
			var settled = $.Deferred();
			validation.always( function() {
				settled.resolve();
			} );
			return settled.promise();
		} );

		$.when.apply( $, settledValidations ).always( function() {
			validationState.pending--;
			if ( validationState.pending > 0 ) {
				return;
			}

			var shouldResume = validationState.resume;
			validationState.resume = false;
			if ( shouldResume && ! isUploaderStarted( uploader ) ) {
				try {
					uploader.start();
				} catch ( error ) {}
			}
		} );
	}

	/**
	 * Reports whether the Plupload instance is currently uploading.
	 *
	 * @param {Object} uploader Plupload instance.
	 * @returns {boolean} True while the uploader is started.
	 */
	function isUploaderStarted( uploader ) {
		return typeof plupload !== 'undefined' && uploader.state === plupload.STARTED;
	}

	/**
	 * Adds duplicate lookups to the validation batch in bounded requests.
	 *
	 * @param {Object}    uploader    Plupload instance.
	 * @param {Object[]}  files       Files eligible for duplicate validation.
	 * @param {Promise[]} validations Batch validation promises.
	 */
	function addDuplicateChecks( uploader, files, validations ) {
		var failureShown = false;

		function rejectUnavailableFiles( requestFiles ) {
			requestFiles.forEach( function( file ) {
				rejectFile( uploader, file );
			} );
			if ( ! failureShown ) {
				failureShown = true;
				showModal(
					KODLO_MEDIA_MANAGER_DATA.i18n.validationTitle,
					KODLO_MEDIA_MANAGER_DATA.i18n.duplicateUnavailable
				);
			}
		}

		for ( var offset = 0; offset < files.length; offset += DUPLICATE_CHECK_BATCH_SIZE ) {
			( function( requestFiles ) {
				var names = requestFiles.map( function( file ) {
					return file.name;
				} );
				var request;

				try {
					request = checkDuplicateBatch( names );
				} catch ( error ) {
					rejectUnavailableFiles( requestFiles );
					return;
				}

				request.done( function( response ) {
					var exists = getDuplicateResultMap( response, requestFiles );
					if ( ! exists ) {
						rejectUnavailableFiles( requestFiles );
						return;
					}

					requestFiles.forEach( function( file ) {
						if ( exists[ file.name ] && rejectFile( uploader, file ) ) {
							window.alert( KODLO_MEDIA_MANAGER_DATA.i18n.dupBlocked.replace( '%s', file.name ) );
						}
					} );
				} );
				request.fail( function() {
					rejectUnavailableFiles( requestFiles );
				} );
				validations.push( request );
			} )( files.slice( offset, offset + DUPLICATE_CHECK_BATCH_SIZE ) );
		}
	}

	/**
	 * Attaches validation filters to Plupload instance.
	 *
	 * @param {Object} uploader Plupload instance.
	 */
	function attachGuards( uploader ) {
		if ( ! uploader || uploader.__kodlo_media_manager_bound ) {
			return;
		}
		uploader.__kodlo_media_manager_bound = true;

		applyUploaderFilters( uploader );

		uploader.bind( 'FilesAdded', function( activeUploader, files ) {
			var pendingDuplicateCheck = [];
			var validations           = [];

			( files || [] ).forEach( function( file ) {
				var extension = getExtension( file.name );
				var rule      = KODLO_MEDIA_MANAGER_DATA.rules[ extension ];

				// Check if blocked globally.
				var blockedMessage = validateBlockedFormat( extension, rule );
				if ( blockedMessage ) {
					rejectFile( activeUploader, file );
					showModal( KODLO_MEDIA_MANAGER_DATA.i18n.blockTitle, blockedMessage );
					return;
				}

				// Check if allowed in the Media Library.
				var notAllowedMessage = validateAllowedFormat( extension );
				if ( notAllowedMessage ) {
					rejectFile( activeUploader, file );
					if ( extension === 'png' || [ 'jpg', 'jpeg', 'jpe' ].indexOf( extension ) !== -1 ) {
						showModal( KODLO_MEDIA_MANAGER_DATA.i18n.blockTitle, notAllowedMessage );
					} else {
						window.alert( notAllowedMessage );
					}
					return;
				}

				// Apply auto-sanitization if configured.
				var sanitizedName = sanitizeName( file.name );
				if ( sanitizedName !== file.name ) {
					try {
						file.name = sanitizedName;
					} catch ( error ) {}
				}

				// Validate filename against the configured regex pattern.
				var nameError = validateFilename( file );
				if ( nameError ) {
					rejectFile( activeUploader, file );
					window.alert( nameError );
					return;
				}

				// Check file size limit.
				var sizeError = validateFileSize( file, rule );
				if ( sizeError ) {
					rejectFile( activeUploader, file );
					window.alert( sizeError );
					return;
				}

				// Collect asynchronous dimension checks behind one uploader barrier.
				var dimensionCheck = checkDimensionsAsync( activeUploader, file, rule );
				if ( dimensionCheck ) {
					validations.push( dimensionCheck );
				}

				// Collect for batch duplicate check.
				if ( KODLO_MEDIA_MANAGER_DATA.enableDuplicateCheck ) {
					pendingDuplicateCheck.push( file );
				}
			} );

			// Add bounded duplicate requests to the same uploader validation barrier.
			if ( pendingDuplicateCheck.length > 0 ) {
				addDuplicateChecks( activeUploader, pendingDuplicateCheck, validations );
			}

			waitForValidations( activeUploader, validations );
		} );

		uploader.bind( 'BeforeUpload', function( activeUploader ) {
			var validationState = activeUploader.__kodlo_media_manager_validation_state;
			if ( ! validationState || validationState.pending <= 0 ) {
				return true;
			}

			validationState.resume = true;
			try {
				activeUploader.stop();
			} catch ( error ) {}
			return false;
		} );

		// Fallback for upload errors to intercept blocked types nicely.
		uploader.bind( 'Error', function( activeUploader, uploadError ) {
			if ( ! uploadError || ! uploadError.file ) {
				return;
			}
			var extension = getExtension( uploadError.file.name );
			var rule      = KODLO_MEDIA_MANAGER_DATA.rules[ extension ];
			if ( rule && rule.policy === 'blocked' ) {
				showModal( KODLO_MEDIA_MANAGER_DATA.i18n.blockTitle, getBlockMessage( extension ) );
			}
		} );
	}

	/**
	 * Tries to find wp.Uploader queue and bind hooks.
	 *
	 * @returns {boolean} True if successfully bound.
	 */
	function tryBind() {
		if ( window.wp && wp.Uploader && wp.Uploader.queue && wp.Uploader.queue.uploader ) {
			attachGuards( wp.Uploader.queue.uploader );
			return true;
		}
		return false;
	}

	$( function() {
		if ( ! tryBind() ) {
			// Schedule bind attempts with increasing delays instead of fixed-interval polling.
			[ 100, 300, 700, 1500, 3000 ].forEach( function( delay ) {
				setTimeout( tryBind, delay );
			} );
		}

		$( document ).on( 'uploader:ready', function() {
			tryBind();
		} );

	} );
} )( jQuery );
