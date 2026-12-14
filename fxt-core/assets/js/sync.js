/**
 * Tools > Content export / import (1.4.9).
 * Export in batches, chunked upload, preview, confirmed import in batches,
 * roll back. No build step, no dependencies.
 */
( function () {
	'use strict';

	var cfg = window.fxtSync;
	if ( ! cfg ) {
		return;
	}
	var t = cfg.i18n;

	function $( sel, root ) {
		return ( root || document ).querySelector( sel );
	}

	function esc( s ) {
		var d = document.createElement( 'div' );
		d.textContent = s == null ? '' : String( s );
		return d.innerHTML;
	}

	function post( data, file ) {
		var body = new FormData();
		body.append( 'action', 'fxt_sync' );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		if ( file ) {
			body.append( 'chunk', file, 'chunk.bin' );
		}
		return fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.text().then( function ( text ) {
					var json;
					try {
						json = JSON.parse( text );
					} catch ( e ) {
						throw new Error( 'HTTP ' + r.status + ': ' + text.replace( /<[^>]+>/g, ' ' ).trim().slice( 0, 300 ) );
					}
					if ( ! json.success ) {
						var err = new Error( json.data && json.data.message ? json.data.message : 'HTTP ' + r.status );
						err.data = json.data || {};
						throw err;
					}
					return json.data;
				} );
			} );
	}

	function progress( box, pct, msg ) {
		box.hidden = false;
		$( 'progress', box ).value = pct;
		$( '.fxt-sync__status', box ).textContent = msg + ' (' + pct + '%)';
	}

	function fail( box, err ) {
		box.hidden = false;
		var p = $( '.fxt-sync__status', box );
		p.textContent = t.failed + ' ' + err.message;
		p.classList.add( 'is-error' );
	}

	/* Export ------------------------------------------------------------- */
	var exp = $( '[data-sync-export]' );
	if ( exp ) {
		var expBtn = $( '[data-sync-export-start]', exp );
		var expBox = $( '[data-sync-export-progress]', exp );
		var expOut = $( '[data-sync-export-result]', exp );
		expBtn.addEventListener( 'click', function () {
			expBtn.disabled = true;
			expOut.hidden = true;
			$( '.fxt-sync__status', expBox ).classList.remove( 'is-error' );
			progress( expBox, 0, t.working );
			var all = $( '[data-sync-all-media]', exp ).checked ? '1' : '';
			function run( job ) {
				return post( { step: 'export_run', job: job } ).then( function ( d ) {
					progress( expBox, d.progress, d.message );
					if ( d.done ) {
						expOut.hidden = false;
						expOut.innerHTML = '<strong>' + esc( t.exportReady ) + '</strong> ' + esc( d.summary ) + '<br><a class="button button-primary" data-sync-download href="' + esc( d.download ) + '">' + esc( t.download ) + '</a>';
						return;
					}
					return run( job );
				} );
			}
			post( { step: 'export_start', all_media: all } )
				.then( function ( d ) {
					progress( expBox, d.progress, d.message );
					return run( d.job );
				} )
				.catch( function ( e ) {
					fail( expBox, e );
				} )
				.then( function () {
					expBtn.disabled = false;
				} );
		} );
	}

	/* Import ------------------------------------------------------------- */
	var imp = $( '[data-sync-import]' );
	if ( imp ) {
		var fileIn = $( '[data-sync-file]', imp );
		var upBtn = $( '[data-sync-upload]', imp );
		var impBox = $( '[data-sync-import-progress]', imp );
		var preview = $( '[data-sync-preview]', imp );
		var logBox = $( '[data-sync-log]', imp );

		upBtn.addEventListener( 'click', function () {
			var f = fileIn.files && fileIn.files[ 0 ];
			$( '.fxt-sync__status', impBox ).classList.remove( 'is-error' );
			preview.hidden = true;
			logBox.hidden = true;
			if ( ! f || ! /\.zip$/i.test( f.name ) ) {
				fail( impBox, new Error( t.notZip ) );
				return;
			}
			if ( f.size > cfg.maxBytes ) {
				fail( impBox, new Error( t.tooBig ) );
				return;
			}
			upBtn.disabled = true;
			var size = cfg.chunk;
			var total = Math.max( 1, Math.ceil( f.size / size ) );
			function send( i, job ) {
				progress( impBox, Math.floor( ( 100 * i ) / total ), t.uploading );
				if ( i >= total ) {
					return Promise.resolve( job );
				}
				return post(
					{ step: 'upload', job: job || '', index: i, total: total, size: f.size },
					f.slice( i * size, Math.min( f.size, ( i + 1 ) * size ) )
				).then( function ( d ) {
					return send( i + 1, d.job );
				} );
			}
			send( 0, '' )
				.then( function ( job ) {
					progress( impBox, 100, t.checking );
					return post( { step: 'analyze', job: job } );
				} )
				.then( function ( d ) {
					impBox.hidden = true;
					showPreview( d );
				} )
				.catch( function ( e ) {
					fail( impBox, e );
				} )
				.then( function () {
					upBtn.disabled = false;
				} );
		} );

		function showPreview( d ) {
			var c = d.counts;
			var rows = d.rows
				.map( function ( r ) {
					return (
						'<tr class="is-' + r.action + '"><td><span class="fxt-sync__tag fxt-sync__tag--' + r.action + '">' + esc( t[ r.action ] ) + '</span>' +
						( r.edited ? ' <span class="fxt-sync__warn">' + esc( t.stagingEdits ) + '</span>' : '' ) +
						'</td><td>' + esc( r.type ) + '</td><td>' + esc( r.title ) + '</td><td><code>' + esc( r.slug ) + '</code></td></tr>'
					);
				} )
				.join( '' );
			preview.innerHTML =
				'<h3>Preview</h3>' +
				'<p>From <strong>' + esc( d.source ) + '</strong> (exported ' + esc( d.created ) + ') to <strong>' + esc( d.here ) + '</strong>.</p>' +
				'<ul class="fxt-sync__counts">' +
				'<li data-count="create"><strong>' + c.create + '</strong> to create</li>' +
				'<li data-count="update"><strong>' + c.update + '</strong> to update' + ( c.edited ? ' (' + c.edited + ' ' + esc( t.stagingEdits ) + ')' : '' ) + '</li>' +
				'<li data-count="skip"><strong>' + c.skip + '</strong> unchanged (skipped)</li>' +
				'<li><strong>' + d.media_files + '</strong> media files in the archive</li>' +
				'<li data-count="staging"><strong>' + d.staging_only + '</strong> ' + ( 1 === d.staging_only ? 'item exists' : 'items exist' ) + ' only on this site (kept)</li>' +
				'</ul>' +
				'<details class="fxt-sync__details"><summary>Show every record</summary><div class="fxt-sync__table"><table class="widefat striped"><thead><tr><th>Action</th><th>Type</th><th>Title</th><th>Slug</th></tr></thead><tbody>' +
				rows + '</tbody></table>' + ( d.more ? '<p>+ ' + d.more + ' more</p>' : '' ) + '</div></details>' +
				'<fieldset class="fxt-sync__options"><legend class="screen-reader-text">Import options</legend>' +
				'<p><label><input type="checkbox" data-opt="update" checked> <strong>Update existing content</strong>: records already on this site get the exported version (no duplicates). Untick to only add new records.</label></p>' +
				'<p><label><input type="checkbox" data-opt="settings" checked> Also import FX Trading Today settings, menu locations, logo and front page</label></p>' +
				'<p><label><input type="checkbox" data-opt="trash"> Move the ' + d.staging_only + ' staging-only ' + ( 1 === d.staging_only ? 'item' : 'items' ) + ' of these content types to the Trash</label></p>' +
				'<p class="fxt-sync__confirm"><label><input type="checkbox" data-opt="confirm"> I understand that existing content and settings on <strong>' + esc( d.here ) + '</strong> will be overwritten. A roll-back point is saved first.</label></p>' +
				'</fieldset>' +
				'<p><button type="button" class="button button-primary" data-sync-run>Import now</button></p>';
			preview.hidden = false;
			var runBtn = $( '[data-sync-run]', preview );
			function opt( k ) {
				return $( '[data-opt="' + k + '"]', preview ).checked;
			}
			function needsConfirm() {
				return ( c.update > 0 && opt( 'update' ) ) || opt( 'settings' ) || opt( 'trash' );
			}
			function sync() {
				runBtn.disabled = needsConfirm() && ! opt( 'confirm' );
				$( '.fxt-sync__confirm', preview ).hidden = ! needsConfirm();
			}
			preview.addEventListener( 'change', sync );
			sync();
			runBtn.addEventListener( 'click', function () {
				runBtn.disabled = true;
				preview.querySelectorAll( 'input' ).forEach( function ( i ) {
					i.disabled = true;
				} );
				$( '.fxt-sync__status', impBox ).classList.remove( 'is-error' );
				progress( impBox, 0, t.working );
				var data = {
					step: 'import_run',
					job: d.job,
					update: opt( 'update' ) ? '1' : '',
					settings: opt( 'settings' ) ? '1' : '',
					trash: opt( 'trash' ) ? '1' : '',
					confirm: opt( 'confirm' ) ? '1' : '',
				};
				function run() {
					return post( data ).then( function ( r ) {
						progress( impBox, r.progress, r.message );
						if ( r.done ) {
							return r;
						}
						return run();
					} );
				}
				run()
					.then( function ( r ) {
						logBox.hidden = false;
						logBox.innerHTML =
							'<p class="fxt-sync__done"><strong>' + esc( t.done ) + '</strong> ' + esc( r.summary ) + '</p>' +
							'<p><a href="' + esc( r.log ) + '">Download the import log</a> | <button type="button" class="button-link" data-sync-rollback="' + esc( d.job ) + '">Roll back this import</button></p>';
					} )
					.catch( function ( e ) {
						fail( impBox, e );
						logBox.hidden = false;
						logBox.innerHTML = e.data && e.data.rollback ? '<p>Changes made before the error can be undone: <button type="button" class="button" data-sync-rollback="' + esc( d.job ) + '">Roll back this import</button></p>' : '';
					} );
			} );
		}
	}

	/* Roll back ---------------------------------------------------------- */
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-sync-rollback]' );
		if ( ! b || ! window.confirm( t.confirmRoll ) ) {
			return;
		}
		b.disabled = true;
		post( { step: 'rollback', job: b.getAttribute( 'data-sync-rollback' ) } )
			.then( function () {
				b.replaceWith( document.createTextNode( t.rolledBack ) );
			} )
			.catch( function ( err ) {
				b.disabled = false;
				window.alert( t.failed + ' ' + err.message );
			} );
	} );
}() );
