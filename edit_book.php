<?php
/**
Edit page for a book (FisheyeBook) - title, description and the generic xref tabs (the same
 * list/add/edit controls every media type gets), plus delete. Finding out more about the book (its ISBN, Open Library, Wikidata, a cover) is the
 * Look up details page (look_up_details.php), one button away. Skeleton of edit_album.php.
 *
 * @package fisheyemedia
 */

namespace Bitweaver\Fisheyemedia;

use Bitweaver\KernelTools;
use Bitweaver\Fisheye\FisheyeGallery;
use Bitweaver\Fisheye\FisheyeImage;
use Bitweaver\HttpStatusCodes;

require_once '../kernel/includes/setup_inc.php';

global $gBitSystem, $gBitSmarty;

$gContent = FisheyeImage::lookup( $_REQUEST );
if( !$gContent || !$gContent->isValid() ) {
	$gBitSystem->fatalError( KernelTools::tra( 'No book exists with the given ID' ), null, null, HttpStatusCodes::HTTP_NOT_FOUND );
}
$gContent->verifyUpdatePermission();

if( !empty( $_REQUEST['fCancel'] ) ) {
	KernelTools::bit_redirect( $gContent->getDisplayUrl() );
} elseif( !empty( $_REQUEST['fSave'] ) ) {
	$storeHash = [ 'content_id' => $gContent->mContentId, 'title' => trim( $_REQUEST['title'] ?? '' ), 'edit' => trim( $_REQUEST['edit'] ?? '' ) ];
	if( $gContent->store( $storeHash ) ) {
		KernelTools::bit_redirect( $gContent->getDisplayUrl() );
	}
	$gContent->load();
} elseif( !empty( $_REQUEST['delete'] ) ) {
	$gContent->hasUserPermission( 'p_fisheye_admin', true );

	if( !empty( $_REQUEST['cancel'] ) ) {
		// user cancelled - just continue on, doing nothing
	} elseif( empty( $_REQUEST['confirm'] ) ) {
		$formHash['delete'] = true;
		$formHash['content_id'] = $gContent->mContentId;
		$gBitSystem->confirmDialog( $formHash,
			[
				'warning' => KernelTools::tra( 'Are you sure you want to delete this book?' ) . ' ' . $gContent->getTitle(),
				'error' => KernelTools::tra( 'This cannot be undone!' ),
			],
		);
	} else {
		$userId = $gContent->getField( 'user_id' );
		// The gallery the book is shown in (the author's folder), read before expunge() removes the membership - the same return as edit_film.php.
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

$gContent->loadXrefInfo();
$gBitSmarty->assign( 'errors', $gContent->mErrors );
$gBitSmarty->assign( 'gXrefInfo', $gContent->mXrefInfo );
$gBitSmarty->assign( 'gContent', $gContent );

$gBitSmarty->assign( 'descriptionHtml', FisheyeBook::textToHtml( (string)( $gContent->mInfo['data'] ?? '' ) ) );
$gBitSystem->display( 'bitpackage:fisheyemedia/edit_book.tpl', KernelTools::tra( 'Edit Book: ' ).$gContent->getTitle(), [ 'display_mode' => 'edit' ] );
