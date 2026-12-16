<?php
/**
 * Stub edit page for film content - title edit plus the generic liberty xref table
 * (list_xref.tpl / add_xref.php / edit_xref.php, already built for contact/stock - reused as-is
 * rather than bespoke per-field markup) for genre/director/writer/star/rating/duration/imdb/tmdb.
 * Also hosts two Plex actions, kept deliberately separate as different weight/frequency
 * operations: 'Reload Metadata' (FisheyeFilm::reloadPlexMetadata()) for a film
 * imported before that backfill existed, or needs re-syncing after a Plex library update; and
 * 'Reload Images' (FisheyeFilm::reloadPlexImages()) to fetch alternate poster/backdrop images
 * once - see each method's own docblock for detail.
 *
 * Deliberately minimal - no upload/rotate/resize/gallery-picker machinery like edit_image.php
 * has, none of that applies to an externally-stored film file.
 *
 * @package fisheyemedia
 * @subpackage functions
 */

namespace Bitweaver\Fisheyemedia;

use Bitweaver\KernelTools;
use Bitweaver\Fisheye\FisheyeGallery;
use Bitweaver\Fisheye\FisheyeImage;
use Bitweaver\HttpStatusCodes;

require_once '../kernel/includes/setup_inc.php';

global $gBitSystem, $gBitSmarty;

// see view_program.php's own identical fix - a bare content_id can resolve to an unrelated
// content type entirely, which isValid() alone doesn't catch.
$gContent = FisheyeImage::lookup( $_REQUEST );
if( !$gContent || !$gContent->isValid() || !( $gContent instanceof FisheyeFilm ) ) {
	$gBitSystem->fatalError( KernelTools::tra( 'No film exists with the given ID' ), null, null, HttpStatusCodes::HTTP_NOT_FOUND );
}
$gContent->verifyUpdatePermission();

$plexResult = null;
$plexResultLabel = null;
// Shown when $plexResult comes back empty - overridden per action below for the disk-based
// Featurettes reload, which has nothing to do with Plex and shouldn't blame it for an empty result.
$plexResultEmptyLabel = KernelTools::tra( 'No matching Plex entry found for this file.' );
$fileMoveResult = null;
if( !empty( $_REQUEST['fCancel'] ) ) {
	KernelTools::bit_redirect( $gContent->getDisplayUrl() );
} elseif( $gContent->hasAdminPermission() && !empty( $_REQUEST['fMoveFolder'] ) ) {
	// The film's folder: move its file (or its own folder, extras and all) into a collection's folder and show the film in that collection instead of the one it left.
	// What would change is shown first and only Yes does it.
	$choices = FisheyeFilm::collectionChoices();
	$newTitle = trim( htmlspecialchars_decode( (string)( $_REQUEST['new_collection'] ?? '' ), ENT_NOQUOTES ) );
	$targetId = $newTitle !== '' ? array_search( $newTitle, $choices, true ) : (int)( $_REQUEST['collection'] ?? 0 );
	$title = $newTitle !== '' ? $newTitle : (string)( $choices[$targetId] ?? '' );
	if( $title === '' ) {
		$gContent->mErrors['collection'] = KernelTools::tra( 'Choose a folder, or give a new one a name.' );
		$gContent->load();
	} else {
		// the Films gallery itself is the Films/ folder; any other collection is the folder of its name
		$folder = ( $targetId !== false && $targetId === array_key_first( $choices ) ) ? '' : $title;
		$filePlan = $gContent->planFileMove( $folder );
		if( !$filePlan['ok'] ) {
			$gContent->mErrors['collection'] = $filePlan['error'];
			$gContent->load();
		} elseif( empty( $_REQUEST['confirm'] ) ) {
			$lines = [ htmlspecialchars( $filePlan['unit_old'] ).' &rarr; '.htmlspecialchars( $filePlan['unit_new'] ).( $filePlan['own_folder'] ? ' ('.KernelTools::tra( 'the film\'s own folder, extras and all' ).')' : '' ) ];
			if( $filePlan['mkdir'] ) {
				$lines[] = KernelTools::tra( 'The folder' ).' <strong>'.htmlspecialchars( 'Films/'.$filePlan['folder'] ).'</strong> '.KernelTools::tra( 'is made first.' );
			}
			if( $targetId === false ) {
				$lines[] = KernelTools::tra( 'A new collection called' ).' <strong>'.htmlspecialchars( $newTitle ).'</strong> '.KernelTools::tra( 'is made under Films.' );
			}
			foreach( $filePlan['sidecars'] as $side ) {
				$lines[] = KernelTools::tra( 'Moves with it' ).': '.htmlspecialchars( $side );
			}
			foreach( $filePlan['copies'] as $copy ) {
				$lines[] = KernelTools::tra( 'Not moved, keeps the old path' ).': '.htmlspecialchars( $copy );
			}
			$gBitSystem->confirmDialog( [ 'content_id' => $gContent->mContentId, 'collection' => (int)$targetId, 'new_collection' => htmlspecialchars( $newTitle ), 'fMoveFolder' => 1 ], [
				'warning' => KernelTools::tra( 'Move' ).' '.htmlspecialchars( $gContent->getTitle() ).' '.KernelTools::tra( 'into' ).' '.htmlspecialchars( $title ).'?',
				'confirm_item' => '<ul><li>'.implode( '</li><li>', $lines ).'</li></ul>',
				'error' => KernelTools::tra( 'The files are moved on this machine\'s disk now.' ),
			] );
		} else {
			$oldHome = $gContent->getHomeGalleryId();
			if( $targetId === false ) {
				$made = FisheyeFilm::createCollection( $newTitle );
				$targetId = $made['ok'] ? (int)$made['content_id'] : false;
				if( !$made['ok'] ) {
					$gContent->mErrors['collection'] = $made['error'];
				}
			}
			if( empty( $gContent->mErrors ) && $targetId !== false ) {
				$moved = $gContent->moveFileTo( $filePlan );
				if( !$moved['ok'] ) {
					$gContent->mErrors['collection'] = $moved['error'];
				} else {
					$fileMoveResult = $moved;
					$collectionResult = $gContent->setHomeGallery( (int)$targetId, $oldHome );
					if( !$collectionResult['ok'] ) {
						$gContent->mErrors['collection'] = $collectionResult['error'];
					}
				}
			}
			$gContent->load();
		}
	}
} elseif( $gContent->hasAdminPermission() && ( !empty( $_REQUEST['fAddTo'] ) || !empty( $_REQUEST['fRemoveFrom'] ) ) ) {
	// Other galleries that list the film (Documentaries, say) - membership only. Its home folder's gallery follows the file and is changed by moving it.
	if( !empty( $_REQUEST['fRemoveFrom'] ) ) {
		$removeId = (int)key( (array)$_REQUEST['fRemoveFrom'] );
		$collectionResult = $removeId === $gContent->getHomeGalleryId()
			? [ 'ok' => false, 'error' => KernelTools::tra( 'That is the film\'s own folder. Move the film to another folder to change it.' ) ]
			: $gContent->removeFromCollection( $removeId );
	} else {
		$collectionResult = $gContent->addToCollection( (int)( $_REQUEST['also_collection'] ?? 0 ) );
	}
	if( !$collectionResult['ok'] ) {
		$gContent->mErrors['collection'] = $collectionResult['error'];
	}
	$gContent->load();
} elseif( !empty( $_REQUEST['fSave'] ) ) {
	// Same "description box" tidy as edit_program.php's own fSave - the
	// 'edit' field is what LibertyContent::verify() maps into content_store['data'], already
	// populated on Reload Metadata via reloadPlexMetadata()'s own description-store hash, but
	// edit_film.tpl had no field for it and this handler dropped it silently on manual Save.
	$storeHash = [ 'content_id' => $gContent->mContentId, 'title' => trim( $_REQUEST['title'] ?? '' ), 'edit' => trim( $_REQUEST['edit'] ?? '' ) ];
	// The film's file was renamed or moved on disk: the stored path follows it (checked against the disk).
	$fileResult = null;
	if( isset( $_REQUEST['file_name'] ) && trim( $_REQUEST['file_name'] ) !== '' && trim( $_REQUEST['file_name'] ) !== $gContent->getStoredFilePath() ) {
		$fileResult = $gContent->relocateFile( $_REQUEST['file_name'] );
		if( !$fileResult['ok'] ) {
			$gContent->mErrors['file_name'] = $fileResult['error'];
		}
	}
	if( empty( $gContent->mErrors ) && $gContent->store( $storeHash ) ) {
		KernelTools::bit_redirect( $gContent->getDisplayUrl() );
	}
	$gContent->load();
} elseif( !empty( $_REQUEST['fReloadMetadata'] ) ) {
	$plexResult = $gContent->reloadPlexMetadata();
	$plexResultLabel = KernelTools::tra( !empty( $plexResult['tvdb']['matched'] ) ? 'No Plex match - metadata from TheTVDB' : 'Metadata reloaded from Plex' );
} elseif( !empty( $_REQUEST['fReloadImages'] ) ) {
	$plexResult = $gContent->reloadPlexImages();
	$fromTvdb = !empty( $plexResult['items'] ) && str_starts_with( (string)$plexResult['items'][0], 'TheTVDB:' );
	$plexResultLabel = KernelTools::tra( !empty( $plexResult['matched'] ) ? 'Images reloaded from Plex' : ( $fromTvdb ? 'No Plex match - poster from TheTVDB' : 'No Plex match - thumbnail from the video file' ) );
} elseif( !empty( $_REQUEST['fReloadFeaturettes'] ) ) {
	$relativeFilePath = $gContent->getRelativeFilePath();
	$plexResult = $relativeFilePath !== null ? $gContent->registerFeaturettesFromDisk( $relativeFilePath ) : [ 'items' => [] ];
	$plexResultLabel = KernelTools::tra( 'Featurettes reloaded' );
	$plexResultEmptyLabel = KernelTools::tra( 'No Featurettes/ folder found alongside this file.' );
} elseif( !empty( $_REQUEST['delete'] ) ) {
	// Same delete flow as edit_program.php's own - safe to wire up
	// properly since LibertyMime::expunge() actually reaches LibertyContent::expunge(). The video file itself is never touched either way - see
	// deleteXrefFile()/replaceXrefFile()'s own docblocks, mimefilm's whole point is external,
	// un-owned storage.
	$gContent->hasUserPermission( 'p_fisheye_admin', true );

	if( !empty( $_REQUEST['cancel'] ) ) {
		// user cancelled - just continue on, doing nothing
	} elseif( empty( $_REQUEST['confirm'] ) ) {
		$formHash['delete'] = true;
		$formHash['content_id'] = $gContent->mContentId;
		$gBitSystem->confirmDialog( $formHash,
			[
				'warning' => KernelTools::tra( 'Are you sure you want to delete this film?' ) . ' ' . $gContent->getTitle() . ' ' . KernelTools::tra( '(the video file on disk will not be touched)' ),
				'error' => KernelTools::tra( 'This cannot be undone!' ),
			],
		);
	} else {
		$userId = $gContent->getField( 'user_id' );
		// The gallery the film is shown in (Films, a collection, an artist's Videos), read before expunge() removes the membership - the same return as edit_program.php.
		$parentGalleries = $gContent->getParentGalleries();
		$redirectUrl = FISHEYE_PKG_URL.'?user_id='.$userId;
		if( !empty( $parentGalleries ) ) {
			$urlParamHash = [ 'gallery_id' => key( $parentGalleries ) ];
			$redirectUrl = FisheyeGallery::getDisplayUrlFromHash( $urlParamHash );
		}
		if( $gContent->expunge() ) {
			KernelTools::bit_redirect( $redirectUrl );
		}
	}
}

$gBitSmarty->assign( 'errors', $gContent->mErrors );

$gContent->loadXrefInfo();
$gBitSmarty->assign( 'gXrefInfo', $gContent->mXrefInfo );
$gBitSmarty->assign( 'gContent', $gContent );
$gBitSmarty->assign( 'plexResult', $plexResult );
$gBitSmarty->assign( 'fileMoveResult', $fileMoveResult );
$gBitSmarty->assign( 'plexResultLabel', $plexResultLabel );
$gBitSmarty->assign( 'plexResultEmptyLabel', $plexResultEmptyLabel );

$allCollections = FisheyeFilm::collectionChoices();
$homeGalleryId = $gContent->getHomeGalleryId();
$filmGalleries = $gContent->getGalleries();
$gBitSmarty->assign( 'homeGalleryId', $homeGalleryId );
$gBitSmarty->assign( 'homeFolder', 'Films'.( ( $gContent->getFileLayout()['collection'] ?? '' ) !== '' ? '/'.$gContent->getFileLayout()['collection'] : '' ) );
$gBitSmarty->assign( 'moveChoices', array_diff_key( $allCollections, [ (int)$homeGalleryId => 1 ] ) );
$gBitSmarty->assign( 'alsoListed', array_diff_key( $filmGalleries, [ (int)$homeGalleryId => 1 ] ) );
$gBitSmarty->assign( 'alsoChoices', array_diff_key( $allCollections, $filmGalleries ) );
$storedFilePath = $gContent->getStoredFilePath();
$gBitSmarty->assign( 'storedFilePath', $storedFilePath );
$gBitSmarty->assign( 'storedFileExists', $storedFilePath !== null && is_file( \Bitweaver\Liberty\mime_film_get_storage_root().$storedFilePath ) );
$gBitSystem->display( 'bitpackage:fisheyemedia/edit_film.tpl', KernelTools::tra( 'Edit Film: ' ).$gContent->getTitle(), [ 'display_mode' => 'edit' ] );
