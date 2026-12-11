/**
 * DANGO System Utilities — Frontend Posting (the writer's studio).
 *
 * The cover image uploads as soon as it is chosen, so saving is quick; the
 * server decides every status, this script only asks.
 */
( function () {
	'use strict';

	var C = window.dangoFp;
	if ( ! C ) {
		return;
	}
	var T = C.i18n;

	function post( data ) {
		data.append( 'nonce', C.nonce );
		return fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: data } ).then( function ( r ) {
			return r.json().catch( function () {
				return null;
			} ).then( function ( j ) {
				if ( ! j || ! j.success ) {
					throw new Error( j && j.data && j.data.message ? j.data.message : T.failed );
				}
				return j.data;
			} );
		} );
	}

	function alertBox( box, text, type ) {
		if ( ! box ) {
			return;
		}
		box.className = 'dfp-alert dfp-alert-' + type;
		box.textContent = text;
		box.hidden = false;
		box.scrollIntoView( { behavior: 'smooth', block: 'center' } );
	}

	/* ---------------------------------------------------------------- *
	 * The form
	 * ---------------------------------------------------------------- */

	var form = document.getElementById( 'dfp-form' );
	if ( form ) {
		var formAlert = document.getElementById( 'dfp-form-alert' );
		var dirty = false;
		var uploading = false;

		form.addEventListener( 'input', function () {
			dirty = true;
		} );
		// The visual editor types into an iframe, so its edits never reach the
		// form's input event: listen to the editor itself.
		function watchEditor( ed ) {
			if ( ed && ! ed.dfpWatched ) {
				ed.dfpWatched = true;
				ed.on( 'change input undo redo', function () {
					dirty = true;
				} );
			}
		}
		if ( window.tinymce ) {
			( window.tinymce.editors || [] ).forEach( watchEditor );
			if ( window.tinymce.on ) {
				window.tinymce.on( 'AddEditor', function ( e ) {
					watchEditor( e.editor );
				} );
			}
		}
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = T.unsaved;
			}
		} );

		// Tags as pills; the hidden field carries them comma-separated.
		var tagField = document.getElementById( 'dfp-tags' );
		var tagInput = document.getElementById( 'dfp-tag-input' );
		var pills = document.getElementById( 'dfp-tag-pills' );
		if ( tagField && tagInput && pills ) {
			var tags = tagField.value.split( ',' ).map( function ( t ) {
				return t.trim();
			} ).filter( Boolean );
			var drawTags = function () {
				pills.textContent = '';
				tags.forEach( function ( t, i ) {
					var pill = document.createElement( 'span' );
					pill.className = 'dfp-tag-pill';
					pill.textContent = t;
					var x = document.createElement( 'button' );
					x.type = 'button';
					x.className = 'dfp-tag-remove';
					x.setAttribute( 'aria-label', t );
					x.textContent = '×';
					x.addEventListener( 'click', function () {
						tags.splice( i, 1 );
						drawTags();
						dirty = true;
					} );
					pill.appendChild( x );
					pills.appendChild( pill );
				} );
				tagField.value = tags.join( ', ' );
			};
			var addTag = function () {
				var t = tagInput.value.replace( /,/g, '' ).trim().slice( 0, 30 );
				tagInput.value = '';
				if ( ! t || tags.some( function ( x ) {
					return x.toLowerCase() === t.toLowerCase();
				} ) ) {
					return;
				}
				if ( tags.length >= C.maxTags ) {
					alertBox( formAlert, T.tooManyTags, 'warning' );
					return;
				}
				tags.push( t );
				drawTags();
			};
			tagInput.addEventListener( 'keydown', function ( e ) {
				if ( 'Enter' === e.key || ',' === e.key ) {
					e.preventDefault();
					addTag();
				} else if ( 'Backspace' === e.key && ! tagInput.value && tags.length ) {
					tags.pop();
					drawTags();
				}
			} );
			tagInput.addEventListener( 'blur', addTag );
			drawTags();
		}

		// Cover image: preview at once, upload in the background.
		var zone = document.getElementById( 'dfp-dropzone' );
		var file = document.getElementById( 'dfp-file' );
		var imageId = document.getElementById( 'dfp-image' );
		var imageRemove = document.getElementById( 'dfp-image-remove' );
		var preview = document.getElementById( 'dfp-preview' );
		if ( zone && file ) {
			var progress = zone.querySelector( '.dfp-image-progress' );
			var take = function ( f ) {
				if ( ! f ) {
					return;
				}
				if ( [ 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ].indexOf( f.type ) === -1 ) {
					alertBox( formAlert, T.notImage, 'danger' );
					return;
				}
				if ( f.size > C.maxSize ) {
					alertBox( formAlert, T.tooBig, 'danger' );
					return;
				}
				preview.src = URL.createObjectURL( f );
				zone.classList.add( 'dfp-has-image', 'is-uploading' );
				progress.hidden = false;
				uploading = true;
				dirty = true;
				var data = new window.FormData();
				data.append( 'action', 'dango_fp_upload' );
				data.append( 'file', f );
				post( data ).then( function ( d ) {
					imageId.value = d.id;
					imageRemove.value = '';
					if ( d.url ) {
						preview.src = d.url;
					}
				} ).catch( function ( e ) {
					imageId.value = '';
					zone.classList.remove( 'dfp-has-image' );
					alertBox( formAlert, e.message, 'danger' );
				} ).then( function () {
					uploading = false;
					progress.hidden = true;
					zone.classList.remove( 'is-uploading' );
					file.value = '';
				} );
			};
			file.addEventListener( 'change', function () {
				take( file.files && file.files[ 0 ] );
			} );
			[ 'dragenter', 'dragover' ].forEach( function ( ev ) {
				zone.addEventListener( ev, function ( e ) {
					e.preventDefault();
					zone.classList.add( 'dfp-dragover' );
				} );
			} );
			[ 'dragleave', 'drop' ].forEach( function ( ev ) {
				zone.addEventListener( ev, function ( e ) {
					e.preventDefault();
					zone.classList.remove( 'dfp-dragover' );
				} );
			} );
			zone.addEventListener( 'drop', function ( e ) {
				take( e.dataTransfer && e.dataTransfer.files[ 0 ] );
			} );
			document.getElementById( 'dfp-image-clear' ).addEventListener( 'click', function () {
				imageId.value = '';
				imageRemove.value = '1';
				preview.src = '';
				zone.classList.remove( 'dfp-has-image' );
				dirty = true;
			} );
		}

		var intent = 'submit';
		form.querySelectorAll( 'button[data-intent]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				intent = b.getAttribute( 'data-intent' );
			} );
		} );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( window.tinyMCE ) {
				window.tinyMCE.triggerSave();
			}
			var title = document.getElementById( 'dfp-title' );
			if ( ! title.value.trim() ) {
				alertBox( formAlert, T.noTitle, 'danger' );
				title.focus();
				return;
			}
			if ( uploading ) {
				alertBox( formAlert, T.waitImage, 'warning' );
				return;
			}
			var content = form.querySelector( '[name="content"]' );
			var text = content ? content.value.replace( /<[^>]*>/g, '' ).replace( /&nbsp;/g, ' ' ).trim() : '';
			if ( 'draft' !== intent && ! text ) {
				alertBox( formAlert, T.noContent, 'danger' );
				return;
			}
			if ( 'draft' !== intent && '1' === form.getAttribute( 'data-required-image' ) && imageId && ! imageId.value ) {
				alertBox( formAlert, T.needImage, 'danger' );
				return;
			}
			form.elements.intent.value = intent;
			var buttons = form.querySelectorAll( 'button[type="submit"]' );
			var button = form.querySelector( 'button[data-intent="' + intent + '"]' );
			var label = button ? button.textContent : '';
			buttons.forEach( function ( b ) {
				b.disabled = true;
			} );
			if ( button ) {
				button.textContent = 'draft' === intent ? T.saving : T.sending;
			}
			var data = new window.FormData( form );
			data.append( 'action', 'dango_fp_save' );
			post( data ).then( function ( d ) {
				dirty = false;
				window.location.href = d.redirect;
			} ).catch( function ( err ) {
				alertBox( formAlert, err.message, 'danger' );
				buttons.forEach( function ( b ) {
					b.disabled = false;
				} );
				if ( button ) {
					button.textContent = label;
				}
			} );
		} );
	}

	/* ---------------------------------------------------------------- *
	 * Deleting from the list
	 * ---------------------------------------------------------------- */

	var modal = document.getElementById( 'dfp-delete-modal' );
	if ( modal ) {
		var target = null;
		var confirmBtn = modal.querySelector( '.dfp-modal-confirm' );
		var close = function () {
			modal.hidden = true;
			target = null;
		};
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest ? e.target.closest( '.dfp-delete' ) : null;
			if ( ! btn ) {
				return;
			}
			target = btn;
			modal.querySelector( '.dfp-delete-name' ).textContent = btn.getAttribute( 'data-title' );
			modal.hidden = false;
			confirmBtn.focus();
		} );
		modal.querySelector( '.dfp-modal-cancel' ).addEventListener( 'click', close );
		modal.addEventListener( 'click', function ( e ) {
			if ( e.target === modal ) {
				close();
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && ! modal.hidden ) {
				close();
			}
		} );
		confirmBtn.addEventListener( 'click', function () {
			if ( ! target ) {
				return;
			}
			var id = target.getAttribute( 'data-article' );
			var label = confirmBtn.textContent;
			confirmBtn.disabled = true;
			confirmBtn.textContent = T.deleting;
			var data = new window.FormData();
			data.append( 'action', 'dango_fp_delete' );
			data.append( 'article', id );
			post( data ).then( function () {
				var row = document.getElementById( 'dfp-article-' + id );
				if ( row ) {
					row.remove();
				}
				close();
				if ( ! document.querySelector( '.dfp-article' ) ) {
					// The last article on a later page: show the page before it,
					// not the same, now empty, page again.
					var url = new window.URL( window.location.href );
					var page = parseInt( url.searchParams.get( 'dfp_page' ) || '1', 10 );
					if ( page > 1 ) {
						url.searchParams.set( 'dfp_page', String( page - 1 ) );
						window.location.href = url.toString();
					} else {
						window.location.reload();
					}
				}
			} ).catch( function ( err ) {
				close();
				alertBox( document.getElementById( 'dfp-list-alert' ), err.message, 'danger' );
			} ).then( function () {
				confirmBtn.disabled = false;
				confirmBtn.textContent = label;
			} );
		} );
	}
}() );
