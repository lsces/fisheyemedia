<?php
global $gBitSystem;

$pRegisterHash = [
	'package_name' => 'fisheyemedia',
	'package_path' => dirname( dirname( __FILE__ ) ).'/',
	'homeable'     => false,
];
// fix to quieten down VS Code which can't see the dynamic creation of these ...
define( 'FISHEYEMEDIA_PKG_NAME', $pRegisterHash['package_name'] );
define( 'FISHEYEMEDIA_PKG_URL', BIT_ROOT_URL . basename( $pRegisterHash['package_path'] ) . '/' );
define( 'FISHEYEMEDIA_PKG_PATH', BIT_ROOT_PATH . basename( $pRegisterHash['package_path'] ) . '/' );
define( 'FISHEYEMEDIA_PKG_INCLUDE_PATH', BIT_ROOT_PATH . basename( $pRegisterHash['package_path'] ) . '/includes/');
define( 'FISHEYEMEDIA_PKG_CLASS_PATH', BIT_ROOT_PATH . basename( $pRegisterHash['package_path'] ) . '/includes/classes/');
define( 'FISHEYEMEDIA_PKG_ADMIN_PATH', BIT_ROOT_PATH . basename( $pRegisterHash['package_path'] ) . '/admin/');
// Where uploaded source files (a book catalogue spreadsheet) are archived, as health/stock do for theirs.
define( 'FISHEYEMEDIA_IMPORT_PATH', STORAGE_PKG_PATH . 'fisheyemedia/' );

$gBitSystem->registerPackage( $pRegisterHash );

// fisheyemedia extends fisheye's own classes - nothing here can run before fisheye's own
// bit_setup_inc.php has registered it. registerPackage() has no built-in "requires" concept
// (checked BitSystem::registerPackage() directly), so this is a manual guard.
if( !$gBitSystem->isPackageActive( 'fisheye' ) ) {
	return;
}

if( $gBitSystem->isPackageActive( 'fisheyemedia' ) ) {

	// One press at a time: a POST to any fisheyemedia page waits for an earlier one to finish, so a press pressed twice (or abandoned by the browser, which PHP ignores) cannot make the same thing twice.
	\Bitweaver\Fisheyemedia\FisheyePress::lockIfPost();

	global $gBitSmarty;
	// {foreach ''|library_entries as $entry} in the menu: the top-level galleries the viewer can open, alphabetically ('title', 'url').
	$gBitSmarty->registerPlugin( 'modifier', 'library_entries', [ \Bitweaver\Fisheyemedia\FisheyeLibraryMenu::class, 'entries' ] );
	// {foreach ''|archive_entries as $entry} in the admin menu: every folder archive (built-in or registered) with the url of its workbench ('title', 'url').
	$gBitSmarty->registerPlugin( 'modifier', 'archive_entries', [ \Bitweaver\Fisheyemedia\FisheyeArchives::class, 'menuEntries' ] );
	// {if $itemContentId|listed_in:$gContent} in the Library and Docs grids: a sub-gallery its parent keeps out of its list is left out (FisheyeGalleryList).
	$gBitSmarty->registerPlugin( 'modifier', 'listed_in', [ \Bitweaver\Fisheyemedia\FisheyeGalleryList::class, 'listed' ] );

	// Content-type-specific grid variants - same rows*cols grid pagination as fixed_grid, own
	// gallery_views/ template (still under base fisheye, pure presentation, harmless if unused -
	// see fisheyemedia.md) so each swaps its floaticon set for the type's own workflow.
	define( 'FISHEYE_PAGINATION_FILM_GRID', 'film_grid' );
	define( 'FISHEYE_PAGINATION_PROGRAM_GRID', 'program_grid' );
	define( 'FISHEYE_PAGINATION_MUSIC_GRID', 'music_grid' );
	define( 'FISHEYE_PAGINATION_LIBRARY_GRID', 'library_grid' );
	// An item's pictures folder: the plain grid, with the folder's title linking back to the item it belongs to.
	define( 'FISHEYE_PAGINATION_IMAGES_GRID', 'images_grid' );
	define( 'FISHEYE_PAGINATION_EXTRAS_LIST', 'extras_list' );
	// The Documentation gallery and its topic galleries: a grid of cover tiles with the Docs workbench icon (docs_grid).
	define( 'FISHEYE_PAGINATION_DOCS_GRID', 'docs_grid' );
	// Title of the nested gallery load_video.php keeps an artist's videos in - getCategorizedItems()
	// lists its contents as the artist page's own Videos strip.
	define( 'FISHEYEMEDIA_VIDEOS_GALLERY_TITLE', 'Videos' );

	global $gLibertySystem;

	// The service functions below (LibertyContent::invokeServices() looks them up in the Bitweaver\Liberty namespace).
	require_once __DIR__.'/fisheyemedia_services.php';

	// Register sub-type content types at startup so getLibertyObject() can resolve them.
	// registerContentType() is a no-op in memory once the row exists in the DB - same pattern
	// contact's own bit_setup_inc.php uses for ContactPerson/ContactBusiness.
	$gLibertySystem->registerContentType( 'fisheyefilm', [
		'content_type_guid' => 'fisheyefilm',
		'content_name'      => 'Film',
		'handler_class'     => 'FisheyeFilm',
		'handler_package'   => 'fisheyemedia',
		'handler_file'      => 'FisheyeFilm.php',
	] );
	$gLibertySystem->registerContentType( 'fisheyeseason', [
		'content_type_guid' => 'fisheyeseason',
		'content_name'      => 'TV Season',
		'handler_class'     => 'FisheyeSeason',
		'handler_package'   => 'fisheyemedia',
		'handler_file'      => 'FisheyeSeason.php',
	] );
	$gLibertySystem->registerContentType( 'fisheyealbum', [
		'content_type_guid' => 'fisheyealbum',
		'content_name'      => 'Music Album',
		'handler_class'     => 'FisheyeAlbum',
		'handler_package'   => 'fisheyemedia',
		'handler_file'      => 'FisheyeAlbum.php',
	] );
	// A series is a gallery of books under their author - a phantom FisheyeMediaGallery subclass so it
	// can carry its own ids (Wikidata, ISFDB), as a TV show does.
	$gLibertySystem->registerContentType( 'fisheyeseries', [
		'content_type_guid' => 'fisheyeseries',
		'content_name'      => 'Book Series',
		'handler_class'     => 'FisheyeSeries',
		'handler_package'   => 'fisheyemedia',
		'handler_file'      => 'FisheyeSeries.php',
	] );
	// A book is one edition (ISBN-keyed), an album-shaped leaf with no attachment of its own.
	$gLibertySystem->registerContentType( 'fisheyebook', [
		'content_type_guid' => 'fisheyebook',
		'content_name'      => 'Book',
		'handler_class'     => 'FisheyeBook',
		'handler_package'   => 'fisheyemedia',
		'handler_file'      => 'FisheyeBook.php',
	] );
	// FisheyeProgram extends FisheyeMediaGallery (not FisheyeMediaImage) - the show level, a
	// phantom subclass so a show can carry its own metadata + a genuinely selected thumbnail
	// while remaining a real gallery (still holds its seasons via addItem()/loadImages()).
	$gLibertySystem->registerContentType( 'fisheyeprogram', [
		'content_type_guid' => 'fisheyeprogram',
		'content_name'      => 'TV Show',
		'handler_class'     => 'FisheyeProgram',
		'handler_package'   => 'fisheyemedia',
		'handler_file'      => 'FisheyeProgram.php',
	] );

	// A video course in the Local Tutorials library and a section of one: a program and a season with their own xref scheme (FisheyeCourse, FisheyeSection).
	$gLibertySystem->registerContentType( 'fisheyecourse', [
		'content_type_guid' => 'fisheyecourse',
		'content_name'      => 'Tutorial Course',
		'handler_class'     => 'FisheyeCourse',
		'handler_package'   => 'fisheyemedia',
		'handler_file'      => 'FisheyeCourse.php',
	] );
	// An author's Extras gallery (the loose files in Library/<author>/Extras/, referenced in place): a media gallery with its own xref scheme (FisheyeExtrasGallery).
	$gLibertySystem->registerContentType( 'fisheyeextras', [
		'content_type_guid' => 'fisheyeextras',
		'content_name'      => 'Extras Gallery',
		'handler_class'     => 'FisheyeExtrasGallery',
		'handler_package'   => 'fisheyemedia',
		'handler_file'      => 'FisheyeExtrasGallery.php',
	] );
	// One issue of a magazine (the Magazines workbench): a leaf like a book, with the issue's PDF referenced in place. The same class as a book (FisheyeBook, SCHEMAS): the guid selects the xref scheme.
	$gLibertySystem->registerContentType( 'fisheyeissue', [
		'content_type_guid' => 'fisheyeissue',
		'content_name'      => 'Magazine Issue',
		'handler_class'     => 'FisheyeBook',
		'handler_package'   => 'fisheyemedia',
		'handler_file'      => 'FisheyeBook.php',
	] );

	$gLibertySystem->registerContentType( 'fisheyesection', [
		'content_type_guid' => 'fisheyesection',
		'content_name'      => 'Tutorial Section',
		'handler_class'     => 'FisheyeSection',
		'handler_package'   => 'fisheyemedia',
		'handler_file'      => 'FisheyeSection.php',
	] );

	// Contributes the three grid layouts above into FisheyeGallery via the generic
	// registerService()/getServiceValues() extension point - any package could do the same for
	// its own layout, this isn't special-cased to fisheyemedia in the base package. 'layouts'
	// feeds the admin layout picker (getAllLayouts()); 'grid_pagination' tells FisheyeGallery
	// which layout values use rows*cols grid pagination math (loadImages()) and what their
	// row/col counts are (verifyGalleryData()); 'package' tells it which package's own
	// gallery_views/ folder to look in for these layouts' render templates
	// (getGalleryViewsPath()) - base fisheye has no hardcoded knowledge of film_grid/
	// program_grid/music_grid, or of the fisheyemedia package name, anywhere in its own code.
	$gLibertySystem->registerService( 'fisheye_gallery_layout', FISHEYEMEDIA_PKG_NAME, [
		'package' => FISHEYEMEDIA_PKG_NAME,
		'layouts' => [
			FISHEYE_PAGINATION_FILM_GRID    => 'Film Grid',
			FISHEYE_PAGINATION_PROGRAM_GRID => 'TV Show Grid',
			FISHEYE_PAGINATION_MUSIC_GRID   => 'Music Grid',
			FISHEYE_PAGINATION_LIBRARY_GRID => 'Library Grid',
			FISHEYE_PAGINATION_IMAGES_GRID  => 'Images Grid',
			FISHEYE_PAGINATION_EXTRAS_LIST  => 'Extras List',
			FISHEYE_PAGINATION_DOCS_GRID    => 'Docs Grid',
		],
		// rows/cols per the 2026-09-24 tuning (film/program trimmed to 3*8; music_grid keeps
		// 4*8 stored even though its own template no longer paginates - see
		// FisheyeGallery::getCategorizedItems()'s docblock).
		'grid_pagination' => [
			FISHEYE_PAGINATION_FILM_GRID    => [ 'rows' => 3, 'cols' => 8 ],
			FISHEYE_PAGINATION_PROGRAM_GRID => [ 'rows' => 3, 'cols' => 8 ],
			FISHEYE_PAGINATION_MUSIC_GRID   => [ 'rows' => 4, 'cols' => 8 ],
			FISHEYE_PAGINATION_LIBRARY_GRID => [ 'rows' => 4, 'cols' => 8 ],
			FISHEYE_PAGINATION_IMAGES_GRID  => [ 'rows' => 4, 'cols' => 8 ],
			FISHEYE_PAGINATION_EXTRAS_LIST  => [ 'rows' => 4, 'cols' => 8 ],
			FISHEYE_PAGINATION_DOCS_GRID    => [ 'rows' => 4, 'cols' => 8 ],
		],
	] );

	// Films/Music/TV Shows/Library jumps inside fisheye's own menu - fisheye's menu_fisheye.tpl
	// includes every 'fisheye_menu_tpl' generically, same arrangement as contactwiki's section of
	// contact's menu. Own service name: registerService() keys by it, so sharing
	// 'fisheye_gallery_layout' above would overwrite that registration.
	$gLibertySystem->registerService( FISHEYEMEDIA_PKG_NAME, FISHEYEMEDIA_PKG_NAME, [
		'fisheye_menu_tpl' => 'bitpackage:fisheyemedia/fisheye_menu_inc.tpl',
		// what the Search in list offers for the library: its top-level galleries (FisheyeSearchScopes)
		'search_scopes_class' => 'Bitweaver\\Fisheyemedia\\FisheyeSearchScopes',
		'content_display_function' => 'fisheyemedia_content_display',
		'content_post_upload_function' => 'fisheyemedia_content_post_upload',
		'content_list_sql_function' => 'fisheyemedia_content_list_sql',
	] );
}
