/**
 * TBT Paraphrase — teacher page.
 *
 * Two independent parts, each starting only if its markup is on the page:
 *   - the library: search and level filter, delete, copy link, QR code
 *   - the builder: pair list (AI-written, pasted originals or typed),
 *     audio recording, save / publish / share
 *
 * Behaviour follows TBT Translation Drill's teacher.js (the reference for
 * the "Approve and share" stage). Vanilla JS; the only library is the
 * self-hosted QR code generator.
 */
( function () {
	'use strict';

	var cfg = window.tbtprTeacher || {};
	var t = cfg.i18n || {};

	/* ------------------------------------------------------------------ *
	 * Helpers
	 * ------------------------------------------------------------------ */

	/** sprintf-lite: %d / %s in order, or %1$d / %2$s by position. */
	function fmt( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( str || '' ).replace( /%(?:(\d+)\$)?[ds]/g, function ( _, pos ) {
			var v = pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
			return v === undefined ? '' : String( v );
		} );
	}

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			var val = attrs[ key ];
			if ( val === null || val === undefined || val === false ) {
				return;
			}
			if ( key === 'text' ) {
				node.textContent = val;
			} else if ( key === 'className' ) {
				node.className = val;
			} else if ( key === 'value' ) {
				node.value = val;
			} else if ( key.indexOf( 'on' ) === 0 && typeof val === 'function' ) {
				node.addEventListener( key.slice( 2 ), val );
			} else {
				node.setAttribute( key, val === true ? '' : val );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child === null || child === undefined ) {
				return;
			}
			node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
		} );
		return node;
	}

	function api( method, path, body ) {
		return fetch( cfg.restBase + path, {
			method: method,
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' },
			body: body ? JSON.stringify( body ) : undefined
		} ).then( function ( res ) {
			return res.json().catch( function () { return {}; } ).then( function ( data ) {
				if ( res.ok ) {
					return data;
				}
				var msg = ( data && data.message ) || t.networkError;
				if ( data && data.code === 'rest_cookie_invalid_nonce' ) {
					msg = t.staleNonce;
				}
				throw new Error( msg );
			} );
		}, function () {
			throw new Error( t.networkError );
		} );
	}

	function copyText( text, button ) {
		var label = button.textContent;
		function done() {
			button.textContent = t.copied;
			setTimeout( function () { button.textContent = label; }, 1600 );
		}
		function fallback() {
			var area = el( 'textarea', { readonly: true, style: 'position:fixed;opacity:0' } );
			area.value = text;
			document.body.appendChild( area );
			area.select();
			try {
				document.execCommand( 'copy' );
				done();
			} catch ( e ) {}
			document.body.removeChild( area );
		}
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( done, fallback );
		} else {
			fallback();
		}
	}

	function drawQr( target, url ) {
		target.innerHTML = '';
		if ( ! url || typeof window.QRCode === 'undefined' ) {
			return;
		}
		/* eslint-disable no-new */
		new window.QRCode( target, {
			text: url,
			width: 176,
			height: 176,
			colorDark: '#0E2A4F',
			colorLight: '#FFFFFF',
			correctLevel: window.QRCode.CorrectLevel.M
		} );
	}

	function showError( box, message ) {
		if ( ! box ) {
			return;
		}
		box.textContent = message || '';
		box.hidden = ! message;
		if ( message ) {
			box.scrollIntoView( { behavior: 'smooth', block: 'center' } );
		}
	}

	/** Case- and diacritic-insensitive search text. */
	function fold( value ) {
		return String( value || '' ).replace( /[łŁ]/g, 'l' ).normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).toLowerCase();
	}

	function foldQuotes( s ) {
		return String( s || '' ).replace( /[’‘]/g, '\'' ).replace( /[“”]/g, '"' );
	}

	/** Why a pair can't be published, or ''. Twin of TBTPR_Store::row_problem(). */
	function rowProblem( r ) {
		var opening = String( r.opening || '' ).replace( /(\.\.\.|…)+$/, '' ).trim();
		if ( ! r.original || ! opening || ! r.answer ) {
			return t.incomplete;
		}
		var o = foldQuotes( opening ).toLowerCase();
		var a = foldQuotes( r.answer ).toLowerCase();
		if ( a.indexOf( o ) !== 0 || a.slice( o.length ).trim().length < 2 ) {
			return t.prefixBad;
		}
		if ( a === foldQuotes( r.original ).toLowerCase() ) {
			return t.sameBad;
		}
		return '';
	}

	function pairs( n ) {
		return 1 === n ? t.pair1 : fmt( t.pairN, n );
	}

	/* ------------------------------------------------------------------ *
	 * Library
	 * ------------------------------------------------------------------ */

	function initLibrary( root ) {
		var errorBox = root.querySelector( '[data-role="error"]' );
		var modal = document.querySelector( '[data-role="qr-modal"]' );
		var q = root.querySelector( '[data-role="filter-q"]' );
		var level = root.querySelector( '[data-role="filter-level"]' );
		var clear = root.querySelector( '[data-role="filter-clear"]' );
		var summary = root.querySelector( '[data-role="filter-summary"]' );
		var filterEmpty = root.querySelector( '[data-role="filter-empty"]' );
		var libraryEmpty = root.querySelector( '[data-role="library-empty"]' );

		function rows() {
			return root.querySelectorAll( 'article[data-id]' );
		}

		function applyFilter() {
			var query = q ? fold( q.value.trim() ) : '';
			var lvl = level ? level.value : '';
			var total = 0;
			var shown = 0;
			Array.prototype.forEach.call( rows(), function ( row ) {
				total++;
				var ok = ( ! lvl || row.getAttribute( 'data-level' ) === lvl ) &&
					( ! query || fold( row.getAttribute( 'data-search' ) ).indexOf( query ) !== -1 );
				row.hidden = ! ok;
				if ( ok ) {
					shown++;
				}
			} );
			root.querySelectorAll( '[data-role="group"]' ).forEach( function ( group ) {
				group.hidden = ! group.querySelector( 'article[data-id]:not([hidden])' );
			} );
			var filtering = !! ( query || lvl );
			if ( clear ) {
				clear.hidden = ! ( q && q.value );
			}
			if ( level ) {
				level.classList.toggle( 'is-set', !! lvl );
			}
			if ( summary ) {
				summary.hidden = ! filtering || ! shown;
				summary.querySelector( '[data-role="filter-summary-text"]' ).textContent =
					fmt( t.filterShowing, shown, total, 1 === total ? t.itemOne : t.itemMany );
			}
			if ( filterEmpty ) {
				filterEmpty.hidden = ! ( filtering && total && ! shown );
			}
			if ( libraryEmpty ) {
				libraryEmpty.hidden = total > 0;
			}
		}

		function reset() {
			if ( q ) {
				q.value = '';
			}
			if ( level ) {
				level.value = '';
			}
			applyFilter();
		}

		if ( q ) {
			q.addEventListener( 'input', applyFilter );
			q.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Escape' && q.value ) {
					q.value = '';
					applyFilter();
				}
			} );
		}
		if ( level ) {
			level.addEventListener( 'change', applyFilter );
		}

		root.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( 'button[data-role]' );
			if ( ! btn ) {
				return;
			}
			var role = btn.getAttribute( 'data-role' );
			var row = btn.closest( 'article[data-id]' );

			if ( role === 'copy' ) {
				copyText( btn.getAttribute( 'data-text' ), btn );
			} else if ( role === 'qr' && modal ) {
				modal.querySelector( '[data-role="qr-title"]' ).textContent = btn.getAttribute( 'data-title' );
				drawQr( modal.querySelector( '[data-role="qr-target"]' ), btn.getAttribute( 'data-url' ) );
				modal.hidden = false;
				modal.querySelector( '[data-role="qr-close"]' ).focus();
			} else if ( role === 'filter-clear' ) {
				q.value = '';
				applyFilter();
				q.focus();
			} else if ( role === 'filter-reset' ) {
				reset();
			} else if ( role === 'delete' && row ) {
				if ( ! window.confirm( t.confirmDelete ) ) {
					return;
				}
				btn.disabled = true;
				api( 'DELETE', 'exercises/' + row.getAttribute( 'data-id' ) ).then( function () {
					var group = row.closest( '[data-role="group"]' );
					row.remove();
					if ( group ) {
						var left = group.querySelectorAll( 'article[data-id]' ).length;
						if ( ! left ) {
							group.remove();
						} else {
							group.querySelector( '[data-role="group-count"]' ).textContent = left + ' ' + ( 1 === left ? t.itemOne : t.itemMany );
						}
					}
					applyFilter();
				} ).catch( function ( err ) {
					btn.disabled = false;
					showError( errorBox, err.message );
				} );
			}
		} );

		if ( modal ) {
			var close = function () { modal.hidden = true; };
			modal.addEventListener( 'click', function ( e ) {
				if ( e.target === modal || e.target.closest( '[data-role="qr-close"]' ) ) {
					close();
				}
			} );
			document.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Escape' && ! modal.hidden ) {
					close();
				}
			} );
		}
	}

	/* ------------------------------------------------------------------ *
	 * Builder
	 * ------------------------------------------------------------------ */

	function initBuilder( root ) {
		var $ = function ( role ) { return root.querySelector( '[data-role="' + role + '"]' ); };
		var errorBox = $( 'error' );
		var initial = null;
		try {
			initial = JSON.parse( $( 'exercise-data' ).textContent );
		} catch ( e ) {}

		var state = {
			id: initial ? initial.id : 0,
			status: initial ? initial.status : 'new',
			url: initial ? initial.url || '' : '',
			shortcode: initial ? initial.shortcode || '' : '',
			context: 'General',
			mode: 'Topic',
			rows: [],
			dirty: false,
			busy: false
		};

		var titleInput = $( 'title' );
		var topicInput = $( 'topic' );
		var list = $( 'items' );
		var arows = $( 'arows' );
		var warnings = $( 'warnings' );
		var stateLine = $( 'state-line' );
		var saveBtn = $( 'save' );
		var publishBtn = $( 'publish' );
		var unpublishBtn = $( 'unpublish' );
		var previewLink = $( 'preview' );
		var savedMsg = $( 'saved-msg' );
		var share = $( 'share' );
		var anotherRow = $( 'another-row' );
		var recordBtn = $( 'record' );
		var recordStatus = $( 'record-status' );
		var hasAudioKey = recordBtn && ! recordBtn.disabled;
		var hasTextKey = $( 'generate' ) && ! $( 'generate' ).disabled;

		function radio( name ) {
			var on = root.querySelector( 'input[name="' + name + '"]:checked' );
			return on ? on.value : '';
		}

		function markDirty() {
			state.dirty = true;
			savedMsg.textContent = '';
		}

		window.addEventListener( 'beforeunload', function ( e ) {
			if ( state.dirty || state.busy ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );

		var lockable = [ 'generate', 'paste-add', 'record', 'save', 'publish', 'unpublish', 'add', 'remove-all' ];
		function setBusy( on ) {
			state.busy = on;
			root.classList.toggle( 'is-busy', on );
			lockable.forEach( function ( role ) {
				var b = $( role );
				if ( ! b ) {
					return;
				}
				if ( on ) {
					b.setAttribute( 'data-was', b.disabled ? '1' : '' );
					b.disabled = true;
				} else if ( b.hasAttribute( 'data-was' ) ) {
					b.disabled = b.getAttribute( 'data-was' ) === '1';
					b.removeAttribute( 'data-was' );
				}
			} );
			if ( ! on ) {
				if ( $( 'generate' ) ) {
					$( 'generate' ).disabled = ! hasTextKey;
				}
				if ( $( 'paste-add' ) ) {
					$( 'paste-add' ).disabled = ! hasTextKey;
				}
				refreshAudio();
			}
		}

		/* ---------- pair cards ---------- */

		function newRow( r, ai ) {
			return {
				original: r.original || '',
				opening: r.opening || '',
				answer: r.answer || '',
				context: r.context === 'Business' ? 'Business' : 'General',
				audio: r.audio || '',
				ai: !! ai,
				dom: null
			};
		}

		function buildCard( row ) {
			var d = {};
			function part( key, label, ph, wide ) {
				d[ key ] = el( 'input', {
					type: 'text',
					className: 'tbtpr-input tbtpr-input--sentence',
					maxlength: '350',
					placeholder: ph,
					value: row[ key ],
					'aria-label': label
				} );
				d[ key ].addEventListener( 'input', function () {
					row[ key ] = d[ key ].value.trim();
					row.audio = '';
					markDirty();
					refreshCard( row );
					refreshAudio();
					refreshApprove();
				} );
				return el( 'label', { className: 'tbtpr-part' + ( wide ? ' tbtpr-field-wide' : '' ) }, [
					el( 'span', { className: 'tbtpr-part-label', text: label } ),
					d[ key ]
				] );
			}

			d.n = el( 'span', { className: 'tbtpr-item-n' } );
			d.ctx = el( 'select', { className: 'tbtpr-select tbtpr-ctx', 'aria-label': 'Context' }, [
				el( 'option', { value: 'General', text: t.general } ),
				el( 'option', { value: 'Business', text: t.business } )
			] );
			d.ctx.value = row.context;
			d.ctx.addEventListener( 'change', function () {
				row.context = d.ctx.value;
				markDirty();
			} );
			d.warn = el( 'p', { className: 'tbtpr-item-warn', hidden: true } );

			d.node = el( 'li', { className: 'tbtpr-item' }, [
				el( 'div', { className: 'tbtpr-item-head' }, [
					d.n,
					d.ctx,
					row.ai ? el( 'span', { className: 'tbtpr-src', title: t.aiTagTitle, text: t.aiTag } ) : null,
					el( 'span', { className: 'tbtpr-spacer' } ),
					el( 'button', {
						type: 'button',
						className: 'tbtpr-item-x',
						'aria-label': t.removePair,
						title: t.removePair,
						text: '×',
						onclick: function () { removeRow( row ); }
					} )
				] ),
				part( 'original', t.original, t.originalPh, true ),
				part( 'opening', t.opening, t.openingPh ),
				part( 'answer', t.answer, t.answerPh ),
				d.warn
			] );
			row.dom = d;
			return d.node;
		}

		function refreshCard( row ) {
			var d = row.dom;
			var problem = rowProblem( row );
			// "Fill in all three parts" only once the pair has been started.
			var show = problem && ( problem !== t.incomplete || ( row.opening && row.answer ) );
			d.warn.textContent = show ? problem : '';
			d.warn.hidden = ! show;
			d.node.classList.toggle( 'is-invalid', !! show );
		}

		function renderList() {
			list.innerHTML = '';
			state.rows.forEach( function ( row, i ) {
				list.appendChild( buildCard( row ) );
				row.dom.n.textContent = String( i + 1 );
				refreshCard( row );
			} );
			$( 'list-empty' ).hidden = state.rows.length > 0;
			$( 'list-count' ).textContent = state.rows.length ? pairs( state.rows.length ) : '';
			$( 'remove-all' ).hidden = state.rows.length < 2;
			$( 'add' ).disabled = state.rows.length >= cfg.maxRows;
			refreshAudio();
			refreshApprove();
		}

		function addRows( rows, ai ) {
			var room = cfg.maxRows - state.rows.length;
			var added = rows.slice( 0, Math.max( 0, room ) );
			added.forEach( function ( r ) { state.rows.push( newRow( r, ai ) ); } );
			markDirty();
			renderList();
			return added.length;
		}

		function removeRow( row ) {
			var i = state.rows.indexOf( row );
			if ( i === -1 ) {
				return;
			}
			state.rows.splice( i, 1 );
			// The voice follows the position, so every later pair moves voice.
			for ( var k = i; k < state.rows.length; k++ ) {
				state.rows[ k ].audio = '';
			}
			markDirty();
			renderList();
		}

		$( 'add' ).addEventListener( 'click', function () {
			addRows( [ {} ], false );
			var last = state.rows[ state.rows.length - 1 ];
			if ( last && last.dom ) {
				last.dom.original.focus();
			}
		} );
		$( 'remove-all' ).addEventListener( 'click', function () {
			if ( window.confirm( t.confirmRemoveAll ) ) {
				state.rows = [];
				markDirty();
				renderList();
			}
		} );

		/* ---------- composers ---------- */

		function refreshMode() {
			var ai = $( 'mode-ai' ).checked;
			$( 'compose-ai' ).hidden = ! ai;
			$( 'compose-own' ).hidden = ai;
		}
		$( 'mode-ai' ).addEventListener( 'change', refreshMode );
		$( 'mode-own' ).addEventListener( 'change', refreshMode );

		function generate( body, statusNode, busyText ) {
			showError( errorBox, '' );
			if ( state.rows.length >= cfg.maxRows ) {
				showError( errorBox, fmt( t.tooMany, cfg.maxRows ) );
				return Promise.resolve( false );
			}
			body.level = radio( 'tbtpr-level' );
			body.focus = radio( 'tbtpr-focus' );
			setBusy( true );
			var before = statusNode.textContent;
			statusNode.textContent = busyText;
			return api( 'POST', 'generate', body ).then( function ( res ) {
				var n = addRows( res.rows || [], true );
				statusNode.textContent = n < ( res.rows || [] ).length ? fmt( t.tooMany, cfg.maxRows ) : ( 1 === n ? t.generated1 : fmt( t.generatedN, n ) );
				return true;
			} ).catch( function ( err ) {
				statusNode.textContent = before;
				showError( errorBox, err.message );
				return false;
			} ).then( function ( ok ) {
				setBusy( false );
				return ok;
			} );
		}

		$( 'generate' ).addEventListener( 'click', function () {
			var count = parseInt( radio( 'tbtpr-count' ), 10 ) || 6;
			state.mode = 'Topic';
			state.context = radio( 'tbtpr-context' ) || 'General';
			generate(
				{ count: count, context: state.context, topic: topicInput.value.trim() },
				$( 'gen-status' ),
				fmt( t.generating, count, radio( 'tbtpr-level' ) )
			);
		} );

		$( 'paste-add' ).addEventListener( 'click', function () {
			var area = $( 'paste' );
			var lines = area.value.split( /\r?\n/ ).map( function ( l ) { return l.trim(); } ).filter( Boolean );
			if ( ! lines.length ) {
				showError( errorBox, t.pasteEmpty );
				return;
			}
			if ( lines.length > cfg.maxGenerate ) {
				showError( errorBox, fmt( t.pasteTooMany, cfg.maxGenerate ) );
				return;
			}
			state.mode = 'My sentences';
			generate( { sources: lines, context: 'General', topic: topicInput.value.trim() }, $( 'paste-status' ), t.writing ).then( function ( ok ) {
				if ( ok ) {
					area.value = '';
				}
			} );
		} );

		/* ---------- audio ---------- */

		function needsAudio( row ) {
			return row.original && row.answer && ! row.audio;
		}

		function refreshAudio() {
			if ( ! arows ) {
				return;
			}
			arows.innerHTML = '';
			state.rows.forEach( function ( row, i ) {
				var right;
				if ( row.audio ) {
					right = el( 'audio', { controls: true, preload: 'none', src: row.audio } );
				} else {
					right = el( 'span', {
						className: 'tbtpr-arow-state' + ( row.recording ? ' is-busy' : '' ),
						text: row.recording ? '…' : ( row.original && row.answer ? t.audioNone : t.audioIncomplete )
					} );
				}
				arows.appendChild( el( 'li', { className: 'tbtpr-arow' }, [
					el( 'span', { className: 'tbtpr-item-n', text: String( i + 1 ) } ),
					el( 'div', { className: 'tbtpr-arow-text' }, [
						el( 'span', { text: row.original || '—' } ),
						el( 'span', { text: row.answer || '—' } )
					] ),
					right
				] ) );
			} );
			$( 'audio-wait' ).hidden = state.rows.length > 0;
			$( 'record-bar' ).hidden = ! state.rows.length;
			var missing = state.rows.filter( needsAudio ).length;
			if ( recordBtn && ! state.busy ) {
				recordBtn.textContent = missing ? ( 1 === missing ? t.record1 : fmt( t.recordN, missing ) ) : t.recordDone;
				recordBtn.disabled = ! hasAudioKey || ! missing;
			}
		}

		if ( recordBtn ) {
			recordBtn.addEventListener( 'click', function () {
				var todo = [];
				state.rows.forEach( function ( row, i ) {
					if ( needsAudio( row ) ) {
						todo.push( i );
					}
				} );
				if ( ! todo.length ) {
					return;
				}
				showError( errorBox, '' );
				setBusy( true );
				var done = 0;
				function next() {
					if ( done >= todo.length ) {
						recordStatus.textContent = t.recorded;
						return Promise.resolve();
					}
					var i = todo[ done ];
					var row = state.rows[ i ];
					recordStatus.textContent = fmt( t.recording, done + 1, todo.length );
					row.recording = true;
					refreshAudio();
					return api( 'POST', 'record', { index: i, original: row.original, answer: row.answer } ).then( function ( res ) {
						row.recording = false;
						row.audio = res.audio || '';
						done++;
						refreshAudio();
						return next();
					}, function ( err ) {
						row.recording = false;
						throw err;
					} );
				}
				next().catch( function ( err ) {
					recordStatus.textContent = '';
					showError( errorBox, err.message );
				} ).then( function () {
					setBusy( false );
					refreshApprove();
				} );
			} );
		}

		/* ---------- approve and share ---------- */

		function collectWarnings() {
			var out = [];
			state.rows.forEach( function ( row, i ) {
				var p = rowProblem( row );
				if ( p ) {
					out.push( { blocking: true, text: fmt( t.warnPair, i + 1, p ), row: row } );
				}
			} );
			var missing = state.rows.filter( needsAudio ).length;
			if ( missing && hasAudioKey ) {
				out.push( { blocking: false, text: 1 === missing ? t.warnAudio1 : fmt( t.warnAudio, missing ), stage: 3 } );
			}
			return out;
		}

		function jumpTo( w ) {
			if ( w.row && w.row.dom ) {
				w.row.dom.node.scrollIntoView( { behavior: 'smooth', block: 'center' } );
				( w.row.original ? ( w.row.opening ? w.row.dom.answer : w.row.dom.opening ) : w.row.dom.original ).focus( { preventScroll: true } );
			} else if ( w.stage ) {
				root.querySelector( '[data-stage="' + w.stage + '"]' ).scrollIntoView( { behavior: 'smooth', block: 'start' } );
			}
		}

		function refreshApprove() {
			var live = state.status === 'published';
			var list4 = collectWarnings();

			warnings.innerHTML = '';
			list4.forEach( function ( w ) {
				warnings.appendChild( el( 'li', { className: w.blocking ? 'is-blocking' : '' }, [
					el( 'button', { type: 'button', className: 'tbtpr-linkbtn', text: w.text, onclick: function () { jumpTo( w ); } } )
				] ) );
			} );
			warnings.hidden = ! list4.length;

			stateLine.textContent = ! state.id ? t.stateNew : ( live ? t.stateLive : t.stateDraft );
			saveBtn.hidden = live;
			publishBtn.textContent = live ? t.saveChanges : t.publish;
			unpublishBtn.hidden = ! live;

			previewLink.hidden = ! state.url;
			if ( state.url ) {
				previewLink.href = state.url;
			}

			// Published exercises always have a lesson shortcode; the link and
			// QR code need the student page too.
			share.hidden = ! live;
			anotherRow.hidden = share.hidden;
			$( 'share-link' ).hidden = ! state.url;
			$( 'share-qr' ).hidden = ! state.url;
			share.classList.toggle( 'is-codeonly', ! state.url );
			if ( live ) {
				$( 'share-code' ).value = state.shortcode;
				if ( state.url && $( 'share-url' ).value !== state.url ) {
					$( 'share-url' ).value = state.url;
					$( 'share-open' ).href = state.url;
					drawQr( $( 'share-qr' ), state.url );
				}
			}
		}

		function payload( status ) {
			return {
				id: state.id || 0,
				title: titleInput.value.trim(),
				level: radio( 'tbtpr-level' ),
				focus: radio( 'tbtpr-focus' ),
				topic: topicInput ? topicInput.value.trim() : '',
				context: state.context,
				mode: state.mode,
				status: status,
				rows: state.rows.map( function ( r ) {
					return { original: r.original, opening: r.opening, answer: r.answer, context: r.context };
				} )
			};
		}

		function save( status ) {
			showError( errorBox, '' );
			if ( ! titleInput.value.trim() ) {
				showError( errorBox, t.needTitle );
				titleInput.focus();
				return;
			}
			if ( status === 'published' ) {
				var started = state.rows.filter( function ( r ) { return r.original || r.opening || r.answer; } );
				if ( ! started.length ) {
					showError( errorBox, t.noPairs );
					return;
				}
				var list4 = collectWarnings();
				var blocking = list4.filter( function ( w ) { return w.blocking; } );
				if ( blocking.length ) {
					showError( errorBox, blocking[ 0 ].text );
					jumpTo( blocking[ 0 ] );
					return;
				}
				if ( list4.length && state.status !== 'published' && ! window.confirm( t.audioConfirm ) ) {
					return;
				}
			}

			setBusy( true );
			savedMsg.textContent = t.saving;
			var wasLive = state.status === 'published';

			api( 'POST', 'exercises', payload( status ) ).then( function ( ex ) {
				var wasNew = ! state.id;
				state.id = ex.id;
				state.status = ex.status;
				state.url = ex.url || '';
				state.shortcode = ex.shortcode || '';
				state.dirty = false;

				if ( wasNew && window.history && window.history.replaceState ) {
					var url = new URL( window.location.href );
					url.searchParams.delete( cfg.newParam );
					url.searchParams.set( cfg.editParam, String( ex.id ) );
					window.history.replaceState( null, '', url.toString() );
				}

				if ( status === 'published' ) {
					savedMsg.textContent = wasLive ? t.savedLive : ( state.url ? t.published : t.publishedNoLink );
				} else {
					savedMsg.textContent = t.savedDraft;
				}
				refreshApprove();
				if ( status === 'published' && ! wasLive && ! share.hidden ) {
					share.scrollIntoView( { behavior: 'smooth', block: 'center' } );
				}
			} ).catch( function ( err ) {
				savedMsg.textContent = '';
				showError( errorBox, err.message );
			} ).then( function () {
				setBusy( false );
			} );
		}

		saveBtn.addEventListener( 'click', function () { save( 'draft' ); } );
		publishBtn.addEventListener( 'click', function () { save( 'published' ); } );
		unpublishBtn.addEventListener( 'click', function () {
			if ( window.confirm( t.unpublishConfirm ) ) {
				save( 'draft' );
			}
		} );
		$( 'share-copy' ).addEventListener( 'click', function ( e ) {
			copyText( state.url, e.currentTarget );
		} );
		$( 'code-copy' ).addEventListener( 'click', function ( e ) {
			copyText( state.shortcode, e.currentTarget );
		} );

		// Details count as edits too.
		titleInput.addEventListener( 'input', markDirty );
		root.querySelectorAll( 'input[name="tbtpr-level"], input[name="tbtpr-focus"]' ).forEach( function ( r ) {
			r.addEventListener( 'change', markDirty );
		} );

		/* ---------- start ---------- */

		( initial && initial.rows ? initial.rows : [] ).forEach( function ( r ) {
			state.rows.push( newRow( r, false ) );
		} );
		refreshMode();
		renderList();
		setBusy( false );
		state.dirty = false;
	}

	function start() {
		var library = document.querySelector( '.tbtpr-teacher [data-role="library"]' );
		var builder = document.querySelector( '.tbtpr-teacher [data-role="builder"]' );
		if ( library ) {
			initLibrary( library );
		}
		if ( builder ) {
			initBuilder( builder );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
