{* Extras: a button beside the item's title that opens a panel over the top of the page body. Put it inside the <h1>.
   The list is fetched from extras.php?fragment=1 when first opened, so a page that never opens it pays nothing. Hidden when
   there is nothing to show and nothing this user could add. Plain JS: a second press, Esc or a press outside closes it. *}
{assign var=extrasCounts value=$gContent->getExtrasCounts()}
{assign var=extrasCount value=$extrasCounts.featurettes+$extrasCounts.extras}
{if $extrasCount || $gContent->hasUpdatePermission()}
	<style>
		.display > header, .display > .header { position: relative; }
		.extras-toggle { margin-left: 14px; vertical-align: middle; padding: 4px 16px; font-size: 18px; line-height: 1.3; color: #fff; background-color: #4a4a4a; border: 1px solid #333; border-radius: 4px; }
		.extras-toggle:hover, .extras-toggle:focus { color: #fff; background-color: #666; border-color: #444; }
		.extras-panel .extras-bar { text-align: right; padding: 2px 0 8px; margin-bottom: 8px; border-bottom: 1px solid rgba(128,128,128,.3); }
		.extras-panel .extras-bar a { margin-left: 10px; }
		.extras-panel .extras-tab-panel { padding-top: 8px; }
		.extras-panel { display: none; position: absolute; left: 0; right: 0; top: 100%; z-index: 1000; margin: 4px 0 0; font-size: 14px; font-weight: normal; box-shadow: 0 6px 16px rgba(0,0,0,.3); }
		.extras-panel.open { display: block; }
		.extras-lightbox { position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 2000; background: rgba(0,0,0,.88); display: flex; align-items: center; justify-content: center; }
		.extras-lightbox img { max-width: 90vw; max-height: 92vh; cursor: pointer; }
		.extras-lightbox button { position: absolute; background: none; border: 0; color: #fff; font-size: 56px; line-height: 1; padding: 0 18px; opacity: .75; }
		.extras-lightbox button:hover { opacity: 1; }
		.extras-lightbox .extras-lb-prev { left: 0; top: 50%; margin-top: -30px; }
		.extras-lightbox .extras-lb-next { right: 0; top: 50%; margin-top: -30px; }
		.extras-lightbox .extras-lb-close { right: 0; top: 0; font-size: 44px; }
		.extras-lightbox .extras-lb-count { position: absolute; bottom: 10px; left: 0; right: 0; text-align: center; color: #ddd; font-size: 15px; }
	</style>
	<button type="button" class="btn extras-toggle" id="extras-toggle" aria-expanded="false" aria-controls="extras-panel" data-url="{$smarty.const.FISHEYEMEDIA_PKG_URL}extras.php?content_id={$gContent->mContentId}&amp;fragment=1">{if $extrasCounts.featurettes}{tr}Featurettes{/tr} ({$extrasCounts.featurettes}){/if}{if $extrasCounts.extras || !$extrasCount}{if $extrasCounts.featurettes} {/if}{tr}Extras{/tr}{if $extrasCounts.extras} ({$extrasCounts.extras}){/if}{/if}</button>
	<div class="panel panel-default extras-panel" id="extras-panel"><div class="panel-body" id="extras-body">{tr}Loading...{/tr}</div></div>
	<script>
		( function() {
			var button = document.getElementById( 'extras-toggle' ), panel = document.getElementById( 'extras-panel' ), body = document.getElementById( 'extras-body' ), loaded = false;
			// Pictures open in a viewer with previous/next over the pictures of the tab they were clicked in.
			var lightbox = null, shots = [], at = 0;
			function showShot() {
				lightbox.querySelector( 'img' ).src = shots[at].getAttribute( 'href' );
				lightbox.querySelector( '.extras-lb-count' ).textContent = ( at + 1 ) + ' / ' + shots.length;
			}
			function stepShot( by ) { at = ( at + by + shots.length ) % shots.length; showShot(); }
			function closeShot() { if( lightbox ) { lightbox.parentNode.removeChild( lightbox ); lightbox = null; } }
			function openShot( list, index ) {
				closeShot();
				shots = list;
				at = index;
				lightbox = document.createElement( 'div' );
				lightbox.className = 'extras-lightbox';
				lightbox.innerHTML = '<button type="button" class="extras-lb-prev" aria-label="Previous">&#8249;</button><img alt=""><button type="button" class="extras-lb-next" aria-label="Next">&#8250;</button><button type="button" class="extras-lb-close" aria-label="Close">&times;</button><span class="extras-lb-count"></span>';
				lightbox.addEventListener( 'click', function( e ) {
					e.stopPropagation();
					var cls = e.target.className;
					if( cls === 'extras-lb-prev' ) { stepShot( -1 ); }
					else if( cls === 'extras-lb-next' || e.target.tagName === 'IMG' ) { stepShot( 1 ); }
					else { closeShot(); }
				} );
				document.body.appendChild( lightbox );
				showShot();
			}
			function setOpen( open ) {
				panel.className = 'panel panel-default extras-panel' + ( open ? ' open' : '' );
				button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				if( open && !loaded ) {
					loaded = true;
					var request = new XMLHttpRequest();
					request.open( 'GET', button.getAttribute( 'data-url' ) );
					request.onload = function() {
						body.innerHTML = request.status === 200 ? request.responseText : '{tr}The list could not be loaded.{/tr}';
						// The links arrived after page load, so FancyZoom has not hooked them yet.
						if( typeof prepZooms === 'function' ) { prepZooms(); }
					};
					request.onerror = function() { body.innerHTML = '{tr}The list could not be loaded.{/tr}'; };
					request.send();
				}
			}
			button.addEventListener( 'click', function( e ) { e.stopPropagation(); setOpen( panel.className.indexOf( 'open' ) < 0 ); } );
			// A featurette's Play swaps the page's own player: let that run, then get out of the way so it can be seen.
			panel.addEventListener( 'click', function( e ) {
				e.stopPropagation();
				var tab = e.target.closest ? e.target.closest( '.extras-tab-link' ) : null;
				if( tab ) {
					e.preventDefault();
					panel.querySelectorAll( '.extras-tab-panel' ).forEach( function( el ) { el.hidden = ( el.id !== 'extras-tab-' + tab.getAttribute( 'data-tab' ) ); } );
					panel.querySelectorAll( '.nav-tabs li' ).forEach( function( li ) { li.className = ( li === tab.parentNode ) ? 'active' : ''; } );
					return;
				}
				var pic = e.target.closest ? e.target.closest( '.media-strip a' ) : null;
				if( pic && /image\.jpg|\.(jpe?g|png|gif|webp)(\?|$)/i.test( pic.getAttribute( 'href' ) || '' ) ) {
					e.preventDefault();
					var pics = [].filter.call( pic.closest( '.extras-tab-panel' ).querySelectorAll( '.media-strip a' ), function( a ) { return /image\.jpg|\.(jpe?g|png|gif|webp)(\?|$)/i.test( a.getAttribute( 'href' ) || '' ); } );
					openShot( pics, pics.indexOf( pic ) );
					return;
				}
				if( e.target.closest && e.target.closest( '.episode-play-action .btn-primary' ) ) { setTimeout( function() { setOpen( false ); }, 0 ); }
			} );
			document.addEventListener( 'click', function() { setOpen( false ); } );
			document.addEventListener( 'keydown', function( e ) {
					if( lightbox ) {
						if( e.key === 'Escape' ) { closeShot(); } else if( e.key === 'ArrowLeft' ) { stepShot( -1 ); } else if( e.key === 'ArrowRight' ) { stepShot( 1 ); }
						return;
					}
					if( e.key === 'Escape' ) { setOpen( false ); }
				} );
		} )();
	</script>
{/if}
