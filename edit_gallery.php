<?php
/**
 * Edit page for a gallery whose place is managed by a loader (Library author and series galleries, Documentation galleries - see
 * FisheyeManagedGallery): title, description, where it is located, and a form to add a gallery inside it. fisheye's own Edit page detaches such a gallery from its parent when it is
 * saved, so the Edit icons of these layouts come here. Any other gallery is handed to fisheye's own Edit page.
 *
 * @package fisheyemedia
 */

namespace Bitweaver\Fisheyemedia;

use Bitweaver\KernelTools;
use Bitweaver\HttpStatusCodes;
use Bitweaver\Fisheye\FisheyeGallery;

require_once '../kernel/includes/setup_inc.php';
global $gBitSystem, $gBitSmarty;

$gBitSystem->verifyPackage( 'fisheye' );

$gContent = FisheyeGallery::lookup( [ 'gallery_id' => (int)( $_REQUEST['gallery_id'] ?? 0 ) ] );
if( !$gContent || !$gContent->isValid() ) {
	$gBitSystem->fatalError( KernelTools::tra( 'No gallery exists with the given ID' ), null, null, HttpStatusCodes::HTTP_NOT_FOUND );
}
$gContent->load();
if( !FisheyeManagedGallery::isManaged( $gContent ) ) {
	KernelTools::bit_redirect( FISHEYE_PKG_URL.'edit.php?gallery_id='.$gContent->mGalleryId );
}
$gContent->verifyUpdatePermission();

if( !empty( $_REQUEST['cancelgallery'] ) ) {
	KernelTools::bit_redirect( $gContent->getDisplayUrl() );
}

$feedback = [];
// delete the gallery with everything in it: fisheye's own delete removes only the links and leaves the items behind. A top-level gallery (an archive's root, the
// Library) is not deleted here, and only an administrator may.
$parentIds = FisheyeManagedGallery::parentGalleryIds( $gContent );
$canDelete = !empty( $parentIds ) && $gContent->hasUserPermission( 'p_fisheye_admin' ) && !FisheyeGallery::structuralIn( [ (int)$gContent->mContentId ] );
if( !empty( $_REQUEST['delete'] ) ) {
	$gContent->hasUserPermission( 'p_fisheye_admin', true );
	if( empty( $parentIds ) ) {
		$feedback['error'][] = KernelTools::tra( 'A top-level gallery cannot be deleted from here.' );
	} elseif( FisheyeGallery::structuralIn( FisheyeManagedGallery::deletePlan( $gContent )['galleries'] ) ) {
		$feedback['error'][] = KernelTools::tra( 'This gallery, or one below it, is part of the site structure and cannot be deleted.' );
	} elseif( empty( $_REQUEST['cancel'] ) ) {
		if( empty( $_REQUEST['confirm'] ) ) {
			$plan = FisheyeManagedGallery::deletePlan( $gContent );
			$gBitSystem->confirmDialog( [ 'delete' => 1, 'gallery_id' => $gContent->mGalleryId ], [
				'warning' => KernelTools::tra( 'Delete this gallery and everything in it?' ).' '.$gContent->getTitle().' - '.( count( $plan['galleries'] ) - 1 ).' '.KernelTools::tra( 'galleries below it and' ).' '.count( $plan['items'] ).' '.KernelTools::tra( 'items' ).( $plan['documents'] ? ' (+ '.count( $plan['documents'] ).' '.KernelTools::tra( 'documents of project books' ).')' : '' ).'.'.( $plan['kept'] ? ' '.count( $plan['kept'] ).' '.KernelTools::tra( 'items also filed in another gallery are kept.' ) : '' ).' '.KernelTools::tra( 'Files kept in place on disk are not touched.' ),
				'error' => KernelTools::tra( 'This cannot be undone!' ),
			] );
		} else {
			$parentId = $parentIds[0];
			$done = FisheyeManagedGallery::deleteTree( $gContent );
			$parent = FisheyeGallery::lookup( [ 'gallery_id' => $parentId ] );
			if( !$done['errors'] && $parent && $parent->isValid() ) {
				KernelTools::bit_redirect( $parent->getDisplayUrl() );
			}
			$feedback['error'] = $done['errors'] ?: [ KernelTools::tra( 'Deleted, but the gallery above could not be shown.' ) ];
			$feedback['success'][] = $done['galleries'].' '.KernelTools::tra( 'galleries and' ).' '.$done['items'].' '.KernelTools::tra( 'items deleted.' );
		}
	}
}
// the "add a gallery inside this one" form: the new gallery takes this one's layout (FisheyeManagedGallery::create)
$addTitle = '';
$addEdit = '';
if( !empty( $_REQUEST['addgallery'] ) ) {
	$addTitle = trim( (string)( $_REQUEST['new_title'] ?? '' ) );
	$addEdit = (string)( $_REQUEST['new_edit'] ?? '' );
	( new FisheyeGallery() )->verifyCreatePermission();
	[ $made, $errors ] = FisheyeManagedGallery::create( $gContent, $addTitle, $addEdit );
	if( $made ) {
		KernelTools::bit_redirect( $made->getDisplayUrl() );
	}
	$feedback['error'] = array_map( fn( $e ) => KernelTools::tra( $e ), $errors );
}
// what the form shows: the gallery as it is, or what was typed when a save was refused
$formTitle = $gContent->getTitle();
$formEdit = (string)$gContent->getField( 'data' );
$childGalleries = FisheyeGalleryList::childGalleries( (int)$gContent->mContentId );
$keptOut = FisheyeGalleryList::hiddenIds( $gContent );
if( !empty( $_REQUEST['savegallery'] ) ) {
	$keptOut = array_map( 'intval', (array)( $_REQUEST['hide_child'] ?? [] ) );
	$formTitle = trim( (string)( $_REQUEST['title'] ?? '' ) );
	$formEdit = (string)( $_REQUEST['edit'] ?? '' );
	// everything is checked before anything is written, so a refused save changes nothing
	$checked = FisheyeManagedGallery::checkMoves( $gContent, (array)( $_REQUEST['parent'] ?? [] ) );
	if( $formTitle === '' ) {
		$feedback['error'][] = KernelTools::tra( 'You must specify a title for this gallery' );
	}
	foreach( $checked['errors'] as $error ) {
		$feedback['error'][] = KernelTools::tra( $error );
	}
	if( empty( $feedback['error'] ) ) {
		// the layout and thumbnail size go back in with the title and description so the grid settings are not reset
		// the posted form goes through as fisheye's own Edit page does it, so the services' own fields (the access chooser) reach their store hooks;
		// the fields this page owns are then set from what was checked above
		$hash = array_merge( $_REQUEST, [
			'content_id' => $gContent->mContentId,
			'title' => $formTitle,
			'edit' => $formEdit,
			'gallery_pagination' => $gContent->getLayout(),
			'thumbnail_size' => $gContent->getField( 'thumbnail_size' ),
		] );
		if( $gContent->store( $hash ) ) {
			FisheyeGallery::storeMenuIcon( $gContent, $_REQUEST['menu_icon'] ?? '' );
			FisheyeGalleryList::save( $gContent, $keptOut );
			$moveErrors = FisheyeManagedGallery::move( $gContent, $checked['moves'] );
			if( !$moveErrors ) {
				KernelTools::bit_redirect( $gContent->getDisplayUrl() );
			}
			$feedback['error'] = array_map( fn( $e ) => KernelTools::tra( $e ), $moveErrors );
		} else {
			$feedback['error'] = array_values( array_map( 'strval', $gContent->mErrors ) );
		}
	}
}

$gContent->invokeServices( 'content_edit_function' );   // as fisheye's Edit page: lets the services (the access chooser) prepare their own form fields
$gBitSmarty->assign( 'gContent', $gContent );
$gBitSmarty->assign( 'placements', FisheyeManagedGallery::placements( $gContent ) );
$gBitSmarty->assign( 'childGalleries', $childGalleries );
$gBitSmarty->assign( 'keptOut', $keptOut );
$gBitSmarty->assign( 'feedback', $feedback );
$gBitSmarty->assign( 'canDelete', $canDelete );
$gBitSmarty->assign( 'formTitle', $formTitle );
$gBitSmarty->assign( 'formEdit', $formEdit );
$gBitSmarty->assign( 'addTitle', $addTitle );
$gBitSmarty->assign( 'addEdit', $addEdit );
$gBitSystem->display( 'bitpackage:fisheyemedia/edit_gallery.tpl', KernelTools::tra( 'Edit gallery' ), [ 'display_mode' => 'edit' ] );
