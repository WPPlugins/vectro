/**
 * Vectro Admin JS
 *
 * @package Vectro
 *
 * IIFE with strict mode. No global variables, namespaced under vectroData.
 * No external libraries. No alert/confirm/prompt. Inline UI feedback only.
 */

( function ( $ ) {
	'use strict';

	var data  = window.vectroData || {};
	var ajax  = data.ajaxUrl || '';
	var nonce = data.nonce || '';
	var i18n  = data.i18n || {};

	// =========================================================================
	// Helpers
	// =========================================================================

	/**
	 * Show a status message in a .vectro-save-status element.
	 *
	 * Type 'saving': plain text, no colour class, no auto-clear (persists
	 *                until the next showStatus call clears it).
	 * Type 'success': green class, auto-clears after 3 s.
	 * Type 'error': red class, auto-clears after 3 s.
	 *
	 * @param {jQuery} $el   The status span.
	 * @param {string} msg   Text to display.
	 * @param {string} type  'saving', 'success', or 'error'.
	 */
	function showStatus( $el, msg, type ) {
		clearTimeout( $el.data( 'status-timer' ) );
		clearTimeout( $el.data( 'fade-timer' ) );

		// Reset any in-progress fade instantly.
		$el.css( { opacity: 1, transition: 'none' } ).text( msg ).removeClass( 'is-success is-error' );

		if ( 'success' === type || 'error' === type ) {
			$el.addClass( 'success' === type ? 'is-success' : 'is-error' );

			// After 2.5 s, trigger a 0.4 s CSS fade-out, then clear.
			$el.data(
				'status-timer',
				setTimeout(
					function () {
						$el.css( 'transition', 'opacity 0.4s ease' ).css( 'opacity', 0 );
						$el.data(
							'fade-timer',
							setTimeout(
								function () {
									$el.text( '' ).removeClass( 'is-success is-error' ).css( { opacity: '', transition: '' } );
								},
								400
							)
						);
					},
					2500
				)
			);
		}
		// 'saving': text only, no class, no timer. Cleared by the next call.
	}

	/**
	 * Serialise a form to a key/value object.
	 * Array-name checkboxes (name ending in []) are collected as arrays.
	 * Scalar checkboxes default to '0' when unchecked.
	 *
	 * @param  {jQuery} $form
	 * @returns {Object}
	 */
	function serializeForm( $form ) {
		var obj = {};

		// Default scalar checkboxes to '0'; initialise array checkboxes to [].
		// Disabled checkboxes (features deferred to a conflicting plugin) are
		// skipped entirely, so the server keeps their saved value.
		$form.find( 'input[type="checkbox"]:not(:disabled)' ).each(
			function () {
				var name = this.name;
				if ( name.slice( -2 ) === '[]' ) {
					var key = name.slice( 0, -2 );
					if ( ! Array.isArray( obj[ key ] ) ) {
						obj[ key ] = [];
					}
				} else {
					obj[ name ] = '0';
				}
			}
		);

		// Collect checked values. Array-type names go into their array.
		$form.find( 'input[type="checkbox"]:checked:not(:disabled)' ).each(
			function () {
				var name = this.name;
				if ( name.slice( -2 ) === '[]' ) {
					var key = name.slice( 0, -2 );
					if ( ! Array.isArray( obj[ key ] ) ) {
						obj[ key ] = [];
					}
					obj[ key ].push( this.value );
				} else {
					obj[ name ] = this.value;
				}
			}
		);

		// Pick up all other inputs (text, number, select, radio, textarea).
		$.each(
			$form.serializeArray(),
			function ( i, field ) {
				if ( field.name.slice( -2 ) !== '[]' ) {
					obj[ field.name ] = field.value;
				}
			}
		);

		return obj;
	}

	// =========================================================================
	// Module toggles (Dashboard)
	// =========================================================================

	$( document ).on(
		'change',
		'.vectro-module-toggle',
		function () {
			var $cb    = $( this );
			var module = $cb.data( 'module' );
			var state  = $cb.prop( 'checked' );
			var $card  = $cb.closest( '.vectro-module-card' );

			$cb.prop( 'disabled', true );

			$.post(
				ajax,
				{
					action:    'vectro_toggle_module',
					_wpnonce:  nonce,
					module:    module,
					state:     state ? '1' : '0'
				}
			)
			.done(
				function ( res ) {
					if ( res.success ) {
						$card.toggleClass( 'is-active', state );
						$card.find( '.vectro-module-link' ).prop( 'hidden', ! state );

						var $grid  = $( '.vectro-module-grid' );
						var total  = $grid.find( '.vectro-module-card' ).length;
						var active = $grid.find( '.vectro-module-card.is-active' ).length;
						$( '#vectro-stat-active-modules' ).text( active + '/' + total );
					} else {
						$cb.prop( 'checked', ! state );
					}
				}
			)
			.fail(
				function () {
					$cb.prop( 'checked', ! state );
				}
			)
			.always(
				function () {
					$cb.prop( 'disabled', false );
				}
			);
		}
	);

	// =========================================================================
	// Settings forms
	// =========================================================================

	$( document ).on(
		'submit',
		'[id^="vectro-"][id$="-form"]',
		function ( e ) {
			e.preventDefault();

			var $form    = $( this );
			var module   = $form.data( 'module' );
			var $btn     = $form.find( 'button[type="submit"]' );
			var $status  = $form.find( '.vectro-save-status' );
			var original = $btn.text();

			$btn.prop( 'disabled', true ).text( i18n.saving || 'Saving...' );

			$.post(
				ajax,
				{
					action:    'vectro_save_settings',
					_wpnonce:  nonce,
					module:    module,
					settings:  serializeForm( $form )
				}
			)
			.done(
				function ( res ) {
					if ( res.success ) {
						showStatus( $status, i18n.saved || 'Saved.', 'success' );
					} else {
						var msg = ( res.data && res.data.message ) ? res.data.message : ( i18n.error || 'Error.' );
						showStatus( $status, msg, 'error' );
					}
				}
			)
			.fail(
				function () {
					showStatus( $status, i18n.error || 'Error - please try again.', 'error' );
				}
			)
			.always(
				function () {
					$btn.prop( 'disabled', false ).text( original );
				}
			);
		}
	);

	// =========================================================================
	// Auto-save on change (Security, Performance, Maintenance tabs)
	// =========================================================================

	/**
	 * Fire an AJAX save for $form and reflect the result in its status span.
	 * Called by the debounced change listener below.
	 *
	 * @param {jQuery} $form Settings form element.
	 */
	function autoSaveForm( $form ) {
		var module  = $form.data( 'module' );
		var $status = $form.find( '.vectro-save-status' );

		showStatus( $status, i18n.saving || 'Saving...', 'saving' );

		$.post(
			ajax,
			{
				action:   'vectro_save_settings',
				_wpnonce: nonce,
				module:   module,
				settings: serializeForm( $form )
			}
		)
		.done(
			function ( res ) {
				if ( res.success ) {
					showStatus( $status, i18n.saved || 'Saved.', 'success' );
				} else {
					var msg = ( res.data && res.data.message ) ? res.data.message : ( i18n.error || 'Error.' );
					showStatus( $status, msg, 'error' );
				}
			}
		)
		.fail(
			function () {
				showStatus( $status, i18n.error || 'Error - please try again.', 'error' );
			}
		);
	}

	// Per-form debounce timers keyed by form ID.
	var autoSaveTimers = {};

	$( document ).on(
		'change input',
		'[id^="vectro-"][id$="-form"] input:not([type="submit"]), ' +
		'[id^="vectro-"][id$="-form"] select, ' +
		'[id^="vectro-"][id$="-form"] textarea',
		function () {
			var $form  = $( this ).closest( '[id^="vectro-"][id$="-form"]' );
			var formId = $form.attr( 'id' );

			clearTimeout( autoSaveTimers[ formId ] );
			autoSaveTimers[ formId ] = setTimeout(
				function () {
					autoSaveForm( $form );
				},
				600
			);
		}
	);

	// =========================================================================
	// Run Security Scan
	// =========================================================================

	$( document ).on(
		'click',
		'#vectro-run-scan',
		function () {
			var $btn     = $( this );
			var original = $btn.text();
			$btn.prop( 'disabled', true ).text( i18n.running || 'Running...' );

			$.post(
				ajax,
				{
					action:   'vectro_run_scan',
					_wpnonce: nonce
				}
			)
			.done(
				function ( res ) {
					if ( res.success ) {
						window.location.reload();
					} else {
						$btn.prop( 'disabled', false ).text( original );
					}
				}
			)
			.fail(
				function () {
					$btn.prop( 'disabled', false ).text( original );
				}
			);
		}
	);

	// =========================================================================
	// Run Cleanup
	// =========================================================================

	$( document ).on(
		'click',
		'#vectro-run-cleanup',
		function () {
			var $btn     = $( this );
			var $result  = $( '#vectro-cleanup-result' );
			var original = $btn.text();

			$btn.prop( 'disabled', true ).text( i18n.running || 'Running...' );
			$result.hide();

			$.post(
				ajax,
				{
					action:   'vectro_run_cleanup',
					_wpnonce: nonce
				}
			)
			.done(
				function ( res ) {
					if ( res.success && res.data && res.data.results ) {
						var lines    = res.data.results;
						var linesCnt = lines.length;
						var html     = '<ul style="margin:0;padding-left:18px;">';
						for ( var idx = 0; idx < linesCnt; idx++ ) {
							html += '<li>' + $( '<span>' ).text( lines[ idx ] ).html() + '</li>';
						}
						html += '</ul>';
						$result.html( html ).show();
					}
				}
			)
			.fail(
				function () {
					$result.text( i18n.error || 'Error - please try again.' ).show();
				}
			)
			.always(
				function () {
					$btn.prop( 'disabled', false ).text( original );
				}
			);
		}
	);

	// =========================================================================
	// Compat overrides
	// =========================================================================

	$( document ).on(
		'click',
		'.vectro-compat-override',
		function () {
			var $btn     = $( this );
			var feature  = $btn.data( 'feature' );
			var override = $btn.data( 'override' );

			$btn.prop( 'disabled', true );

			$.post(
				ajax,
				{
					action:    'vectro_set_compat_override',
					_wpnonce:  nonce,
					feature:   feature,
					override:  override
				}
			)
			.done(
				function ( res ) {
					if ( res.success ) {
						window.location.reload();
					} else {
						$btn.prop( 'disabled', false );
					}
				}
			)
			.fail(
				function () {
					$btn.prop( 'disabled', false );
				}
			);
		}
	);

	// =========================================================================
	// Clear Logs (two-click inline confirm, no alert())
	// =========================================================================

	$( document ).on(
		'click',
		'#vectro-clear-logs',
		function () {
			var $btn = $( this );
			twoClickConfirm(
				$btn,
				function () {
					$.post( ajax, { action: 'vectro_clear_logs', _wpnonce: nonce } )
					.done(
						function ( res ) {
							if ( res.success ) {
								window.location.reload(); }
						}
					);
				}
			);
		}
	);

	// =========================================================================
	// Clear Debug Log (two-click inline confirm)
	// =========================================================================

	$( document ).on(
		'click',
		'#vectro-clear-debug-log',
		function () {
			var $btn = $( this );
			twoClickConfirm(
				$btn,
				function () {
					$.post( ajax, { action: 'vectro_clear_debug_log', _wpnonce: nonce } )
					.done(
						function ( res ) {
							if ( res.success ) {
								window.location.reload(); }
						}
					);
				}
			);
		}
	);

	// =========================================================================
	// Two-click inline confirm helper
	// =========================================================================

	/**
	 * Replace button text with "Confirm?" on first click; run callback on second.
	 * Reverts automatically after 3 s if not confirmed.
	 *
	 * @param {jQuery}   $btn      Button element.
	 * @param {Function} callback  Action to run on confirmation.
	 */
	function twoClickConfirm( $btn, callback ) {
		if ( $btn.data( 'confirming' ) ) {
			$btn.prop( 'disabled', true );
			callback();
			return;
		}

		$btn.data( 'original', $btn.text() );
		$btn.data( 'confirming', true ).text( 'Confirm?' );

		var timer = setTimeout(
			function () {
				$btn.data( 'confirming', false ).text( $btn.data( 'original' ) );
			},
			3000
		);

		$btn.one(
			'click.cancel',
			function () {
				clearTimeout( timer );
			}
		);
	}

	// =========================================================================
	// Image picker (Media Library) for the maintenance page logo
	// =========================================================================

	$( document ).on(
		'click',
		'.vectro-image-select',
		function ( e ) {
			e.preventDefault();
			if ( ! window.wp || ! window.wp.media ) {
				return;
			}
			var $btn    = $( this );
			var $picker = $btn.closest( '.vectro-image-picker' );
			var frame   = window.wp.media(
				{
					title: $btn.data( 'title' ),
					library: { type: 'image' },
					multiple: false
				}
			);
			frame.on(
				'select',
				function () {
					var att = frame.state().get( 'selection' ).first().toJSON();
					var src = att.sizes && att.sizes.medium ? att.sizes.medium.url : att.url;
					$( '#' + $btn.data( 'target' ) ).val( att.id );
					$picker.find( '.vectro-image-preview' ).empty().append( $( '<img>' ).attr( { src: src, alt: '' } ) );
					$picker.find( '.vectro-image-remove' ).prop( 'hidden', false );
				}
			);
			frame.open();
		}
	);

	$( document ).on(
		'click',
		'.vectro-image-remove',
		function ( e ) {
			e.preventDefault();
			var $btn = $( this );
			$( '#' + $btn.data( 'target' ) ).val( '0' );
			$btn.closest( '.vectro-image-picker' ).find( '.vectro-image-preview' ).empty();
			$btn.prop( 'hidden', true );
		}
	);

} )( jQuery );
