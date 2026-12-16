<?php
/**
 * Film — extends FisheyeImage with content_type_guid='fisheyefilm'.
 *
 * Exists purely to ring-fence film-specific xref_group/item registrations (genre/director/
 * writer/star/content_rating/duration, IMDB link) away from plain fisheyeimage photo rows and
 * from FisheyeSeason/FisheyeAlbum's own item sets — no behavioural difference from FisheyeImage
 * otherwise, same pattern as Contact/ContactPerson/ContactBusiness.
 *
 * @package fisheyemedia
 */
namespace Bitweaver\Fisheyemedia;

use Bitweaver\KernelTools;
use Bitweaver\Fisheye\FisheyeGallery;

// mime_film_get_storage_root() below is only auto-loaded via the LibertyMime attachment-plugin
// dispatch, which doesn't fire on every entry path - require it directly rather than depending on
// some other content on the same page happening to trigger that loader first. Same fix as
// FisheyeProgram.php/FisheyeSeason.php.
require_once dirname( __DIR__, 3 ).'/liberty/plugins/mime.film.php';

define( 'FISHEYEFILM_CONTENT_TYPE_GUID', 'fisheyefilm' );

class FisheyeFilm extends FisheyeMediaImage {
	public function mediaBaseRole(): ?string {
		return 'films';
	}


	public function __construct( $pImageId = null, $pContentId = null ) {
		parent::__construct( $pImageId, $pContentId );
		$this->mContentTypeGuid = FISHEYEFILM_CONTENT_TYPE_GUID;
		$this->registerContentType( FISHEYEFILM_CONTENT_TYPE_GUID, [
			'content_type_guid' => FISHEYEFILM_CONTENT_TYPE_GUID,
			'content_name'      => 'Film',
			'handler_class'     => 'FisheyeFilm',
			'handler_package'   => 'fisheyemedia',
			'handler_file'      => 'FisheyeFilm.php',
			'maintainer_url'    => 'https://www.bitweaver.org',
		] );
		// mPackageGuid='fisheyemedia' is set automatically by registerContentType()
		// because handler_package('fisheyemedia') != content_type_guid('fisheyefilm').
	}

	/**
	 * Override LibertyContent::getEditUrl()'s generic '<package>/edit.php' default - fisheye's
	 * own edit.php is the GALLERY edit page (FisheyeGallery::getAllLayouts() etc.), not a film's.
	 * Without this, liberty/edit_xref.php's post-save/post-delete redirect (which calls
	 * getEditUrl() on whatever content type the xref belongs to) sent a film back to the wrong
	 * page entirely - a fatal error hit live 2026-09-02 ("Call to undefined method
	 * FisheyeFilm::getAllLayouts()") the moment an image xref row was actually deleted.
	 *
	 * @param int|null $pContentId
	 * @param array|null $pMixed  extra query params to append (content_id itself is skipped)
	 * @return string
	 */
	public function getEditUrl( $pContentId = null, $pMixed = null ) {
		$contentId = \Bitweaver\BitBase::verifyId( $pContentId ) ? $pContentId : $this->mContentId;
		$ret = FISHEYEMEDIA_PKG_URL.'edit_film.php?content_id='.$contentId;
		foreach( (array)$pMixed as $key => $value ) {
			if( $key !== 'content_id' ) {
				$ret .= '&'.$key.'='.$value;
			}
		}
		return $ret;
	}

	/**
	 * Override FisheyeImage::getDisplayUrl()'s generic default - was previously relying on the
	 * base class's own attachment_plugin_guid==='mimefilm' guess to route here, which was never
	 * actually correct (a plain FisheyeImage with an ordinary video file attached - existing
	 * sites have these - would wrongly match it too, since that check has nothing to do with
	 * content type). Explicit override instead, same pattern FisheyeSeason/FisheyeProgram/
	 * FisheyeAlbum already each needed for themselves.
	 *
	 * @return string
	 */
	public function getDisplayUrl( $pContentId = null, $pMixed = null ) {
		$contentId = \Bitweaver\BitBase::verifyId( $pContentId ) ? $pContentId : $this->mContentId;
		return FISHEYEMEDIA_PKG_URL.'view_film.php?content_id='.$contentId;
	}

	/**
	 * The storage root this film's own 'image' xref rows live relative to - the plain
	 * fisheye_disk_storage_root (no A-M/N-Z split, unlike TV). Exists so edit_xref.php can call
	 * this generically (via method_exists()) without needing to know 'image' means anything
	 * fisheye-specific, or which root function applies to which content type - see
	 * FisheyeSeason::getImageStorageRoot()'s docblock for the fuller reasoning (found live
	 * 2026-09-02 as a real bug: edit_xref.php previously hardcoded this exact function for every
	 * content type, silently wrong for Season/Program on any deployment where the TV root
	 * genuinely differs from the film root).
	 *
	 * @return string empty string if the config is unset
	 */
	public function getImageStorageRoot(): string {
		return \Bitweaver\Liberty\mime_film_get_storage_root();
	}

	/**
	 * Generic file-lifecycle hook liberty/edit_xref.php calls (via method_exists()) when a file
	 * is uploaded to replace an xref row's own referenced file - deliberately generic (item name
	 * + its xkey_ext + the uploaded tmp path) so the shared controller never needs to know this
	 * is fisheye-specific or what 'image' means; this class decides internally which items it
	 * actually applies to (only 'image' - "replace what's in this slot", not "point this row at
	 * a different file", so xkey_ext itself never changes).
	 *
	 * @param string $pItem
	 * @param string $pXkeyExt
	 * @param string $pTmpPath  the uploaded file's own tmp_name
	 * @return bool
	 */
	public function replaceXrefFile( string $pItem, string $pXkeyExt, string $pTmpPath ): bool {
		if( $pItem !== 'image' || empty( $pXkeyExt ) ) {
			return false;
		}
		return move_uploaded_file( $pTmpPath, $this->getImageStorageBranchPath().$pXkeyExt );
	}

	/**
	 * Generic file-lifecycle hook liberty/edit_xref.php calls (via method_exists()) on a real
	 * hard-delete (expunge=3) of an xref row - see replaceXrefFile()'s docblock for why this is
	 * generic rather than fisheye-specific in the controller. Only 'image' rows have a disposable
	 * local file worth cleaning up (a local copy of a Plex/TMDB download); every other item type
	 * (e.g. 'episode', whose xkey_ext is the real, precious video file) must never be touched here.
	 *
	 * @param string $pItem
	 * @param string $pXkeyExt
	 * @return bool
	 */
	public function deleteXrefFile( string $pItem, string $pXkeyExt ): bool {
		if( $pItem !== 'image' || empty( $pXkeyExt ) ) {
			return false;
		}
		$path = $this->getImageStorageBranchPath().$pXkeyExt;
		if( !is_file( $path ) ) {
			return false;
		}
		return @unlink( $path );
	}

	/**
	 * Override of FisheyeBase's own getImageStorageRoot()-relative default - a film's own
	 * downloaded Plex alternates live in storage/attachments/<branch>/, not the external film
	 * library tree (see getImageStorageBranchPath()'s own docblock).
	 */
	public function getExtraImagePath( string $pRelativePath ): string {
		return $this->getImageStorageBranchPath().$pRelativePath;
	}

	/**
	 * This film's own storage/attachments/<branch>/ path - home for its downloaded Plex image
	 * alternates and any manual uploads. Not a new convention - this is the same home every other
	 * attachment type already uses for its own extras, this class just wasn't following it yet.
	 * Always nginx-writable by construction, unlike the external film-library tree
	 * (getImageStorageRoot()) - a disk-managed media tree isn't guaranteed to be web-writable the
	 * way storage/ is, so extras always live under storage/ rather than being written back
	 * alongside the source files.
	 *
	 * @return string
	 */
	private function getImageStorageBranchPath(): string {
		return STORAGE_PKG_PATH.\Bitweaver\Liberty\liberty_mime_get_storage_branch( [ 'attachment_id' => $this->mContentId ] );
	}

	/**
	 * Promote one of this film's already-downloaded 'image' xref alternates into its actual
	 * displayed thumbnail. No separate "which one is the thumbnail" bookkeeping needed -
	 * mime_film_get_thumbnail_url() just reads whatever's in storage/attachments/<branch>/thumbs/
	 * regardless of how it got there - so this just regenerates thumbs/ directly from the chosen
	 * alternate, already sitting in the same branch as the thumbs themselves.
	 *
	 * @param string $pRelativePath  an 'image' xref row's own xkey_ext value (a bare filename)
	 * @return bool
	 */
	public function promoteImageToThumbnail( string $pRelativePath ): bool {
		$branchPath = $this->getImageStorageBranchPath();
		$sourcePath = $branchPath.$pRelativePath;
		if( !is_file( $sourcePath ) ) {
			return false;
		}
		foreach( glob( $branchPath.'thumbs/*' ) ?: [] as $oldThumb ) {
			@unlink( $oldThumb );
		}
		$fileHash = [ 'type' => 'image/jpeg', 'source_file' => $sourcePath, 'dest_branch' => \Bitweaver\Liberty\liberty_mime_get_storage_branch( [ 'attachment_id' => $this->mContentId ] ) ];
		$ok = \Bitweaver\Liberty\liberty_generate_thumbnails( $fileHash );
		$this->load();
		return $ok;
	}

	/**
	 * Replace this film's displayed thumbnail with a fresh frame grabbed from its own video file - the no-Plex
	 * counterpart to taking Plex's selected poster, and the way to rebuild a thumbnail made from a file whose aspect
	 * flag was wrong at the time (the grab honours the file's current pixel aspect ratio). One working file is kept in
	 * the branch ('frame-grab.jpg', overwritten each time) so repeated rebuilds do not pile up alternates.
	 *
	 * @param array $pSummary  reloadPlexImages()'s own summary array, appended to in place
	 */
	private function regrabFrameThumbnail( array &$pSummary ): void {
		$this->load();
		$sourceFile = $this->mStorage[$this->mContentId]['source_file'] ?? null;
		if( empty( $sourceFile ) || !is_file( $sourceFile ) ) {
			$pSummary['items'][] = 'frame grab: the video file was not found';
			return;
		}
		$branchPath = $this->getImageStorageBranchPath();
		\Bitweaver\KernelTools::mkdir_p( $branchPath );
		$tmpFile = tempnam( sys_get_temp_dir(), 'fisheye_frame_' );
		if( \Bitweaver\Liberty\mime_film_grab_video_frame( $sourceFile, $tmpFile ) ) {
			$fileName = 'frame-grab.jpg';
			if( self::resizeImageFile( $tmpFile, $branchPath.$fileName, 800 ) && $this->promoteImageToThumbnail( $fileName ) ) {
				$pSummary['items'][] = 'thumbnail: rebuilt from a frame grabbed from the video file';
			} else {
				$pSummary['items'][] = 'frame grab: the frame could not be stored as the thumbnail';
			}
		} else {
			$pSummary['items'][] = 'frame grab: no frame could be read from the video file';
		}
		@unlink( $tmpFile );
	}

	/**
	 * A film Plex does not know takes its description and poster from TheTVDB's movie record, found by title
	 * (FisheyeTvdb::findMovie(): an exact title, so no match is normal - the frame-grab thumbnail stays).
	 * The TheTVDB id is kept as a 'tvdb' xref; a description already there is left alone, and the poster
	 * becomes the thumbnail only the first time (a later choice of thumbnail is not overridden).
	 *
	 * @return array|null  null when TheTVDB is not set up; else 'matched' and 'items' like the Plex reloads
	 */
	public function reloadTvdbMetadata(): ?array {
		if( !FisheyeTvdb::configured() ) {
			return null;
		}
		$summary = [ 'matched' => false, 'items' => [] ];
		$movie = FisheyeTvdb::findMovie( $this->getTitle() );
		if( !$movie ) {
			return $summary;
		}
		$summary['matched'] = true;
		$summary['items'][] = 'TheTVDB: '.$movie['name'].( $movie['year'] ? ' ('.$movie['year'].')' : '' );
		if( !$this->upsertXref( $this->mContentId, 'tvdb', [ 'xkey' => (string)$movie['id'] ] ) ) {
			$summary['items'][] = 'TheTVDB id NOT saved: '.implode( '; ', array_map( 'strval', (array)$this->mErrors ) );
		}

		$this->load();
		if( $movie['overview'] !== '' && trim( (string)$this->getField( 'data' ) ) === '' ) {
			$descriptionStoreHash = [ 'content_id' => $this->mContentId, 'title' => $this->getTitle(), 'edit' => $this->keepBbcLines( $movie['overview'] ) ];
			$summary['items'][] = $this->store( $descriptionStoreHash ) ? 'description updated' : 'description NOT saved: '.implode( '; ', (array)$this->mErrors );
		}

		$this->fetchTvdbPoster( $movie, $summary );
		// The edit page renders from this object after a reload: without this its Description box shows the old (empty) text, and a Save then blanks what was just stored.
		$this->load();
		return $summary;
	}

	/**
	 * TheTVDB's poster for a movie found by FisheyeTvdb::findMovie(): stored as the film's first 'image' and, since
	 * it is the first, its thumbnail. Does nothing when the film already has a stored image.
	 */
	private function fetchTvdbPoster( array $movie, array &$summary ): void {
		$this->loadXrefInfo();
		$hasImage = false;
		foreach( $this->liveXrefs() as $xref ) {
			if( $xref['item'] === 'image' ) {
				$hasImage = true;
				break;
			}
		}
		if( $movie['image'] !== '' && !$hasImage ) {
			$imageData = @file_get_contents( $movie['image'], false, stream_context_create( [ 'http' => [ 'timeout' => 25 ] ] ) );
			if( $imageData !== false ) {
				$branchPath = $this->getImageStorageBranchPath();
				\Bitweaver\KernelTools::mkdir_p( $branchPath );
				$fileName = 'tvdb-poster.jpg';
				$tmpFile = tempnam( sys_get_temp_dir(), 'fisheye_tvdb_' );
				file_put_contents( $tmpFile, $imageData );
				$resized = self::resizeImageFile( $tmpFile, $branchPath.$fileName, 400 );
				@unlink( $tmpFile );
				if( $resized ) {
					$xrefParamHash = [ 'content_id' => $this->mContentId, 'item' => 'image', 'xkey_ext' => $fileName, 'xorder' => 1 ];
					$this->storeXref( $xrefParamHash );
					$summary['items'][] = $this->promoteImageToThumbnail( $fileName ) ? 'poster: stored and set as the thumbnail' : 'poster: stored';
				}
			}
		}
	}

	/**
	 * Locate this film in the local Plex library, matched by its real absolute file path
	 * (Plex's own media_parts.file, not fisheye's root-relative convention — realpath() bridges
	 * the fisheye_disk_storage_root symlink back to whatever real path Plex actually stored,
	 * since the two commonly differ). Shared by reloadPlexMetadata() and reloadPlexImages() so
	 * the file-matching logic (and its 'no fisheye_plex_db_path configured'/'no match found'
	 * silent-skip behaviour) exists in exactly one place.
	 *
	 * @return array{db:\PDO,id:int}|null  null if unconfigured or no match found
	 */
	/**
	 * Register an already-on-disk film (no-copy attachment via mime.film.php), link it into a
	 * gallery, and backfill Plex metadata - the one real per-film registration sequence, shared
	 * by admin_import_film.php (single film) and load_film.php (bulk selection) so it exists in
	 * exactly one place. Caller is responsible for validating $pRelativePath is a real file under
	 * the configured storage root first - this only re-checks for an existing registration
	 * (idempotent against being called twice for the same file).
	 *
	 * $pGalleryTitle defaults to 'Films' (the flat top-level pool) - a collection is just another
	 * gallery whose own title matches the on-disk subfolder name a film was found in (see
	 * load_film.php's own folder-scoping doc), so passing that title here is all a caller needs
	 * to do to link into it instead. No matching gallery (a folder browsed before its collection
	 * gallery exists yet) degrades the same way 'Films' missing always has - $linked stays false,
	 * not an error.
	 *
	 * $pFetchImages additionally calls reloadPlexImages() per film - off by default. Deliberately
	 * opt-in, not folded into the metadata backfill above: downloading N posters/backdrops is the
	 * heavier of the two Plex operations, and a bulk caller (load_film.php) importing many films
	 * at once needs to be able to choose that cost explicitly rather than always paying it.
	 *
	 * @return array 'already'=>content_id if already registered, or 'created'/'linked'/'plex'
	 *               (/'images' if $pFetchImages) on success, or 'error'=>string on failure - same
	 *               shape either caller can render.
	 */
	public static function registerFromDisk( string $pRelativePath, ?string $pTitle = null, bool $pFetchImages = false, string $pGalleryTitle = 'Films' ): array {
		global $gBitDb;

		$title = trim( (string)$pTitle ) ?: pathinfo( $pRelativePath, PATHINFO_FILENAME );

		$existingContentId = $gBitDb->getOne(
			"SELECT la.content_id FROM liberty_attachments la INNER JOIN liberty_files lf ON lf.file_id = la.foreign_id WHERE la.attachment_plugin_guid = 'mimefilm' AND lf.file_name = ?",
			[ $pRelativePath ]
		);
		if( $existingContentId ) {
			return [ 'already' => $existingContentId ];
		}

		$film = new FisheyeFilm();
		$pParamHash = [
			'title' => $title,
			'mimeplugin' => [
				'mimefilm' => [ 'file_name' => $pRelativePath ],
			],
		];
		if( !$film->store( $pParamHash ) ) {
			return [ 'error' => implode( '; ', $film->mErrors ) ];
		}

		$galleryContentId = $gBitDb->getOne(
			"SELECT lc.content_id FROM liberty_content lc INNER JOIN fisheye_gallery fg ON fg.content_id = lc.content_id WHERE lc.content_type_guid = 'fisheyegallery' AND lc.title = ?",
			[ $pGalleryTitle ]
		);
		$linked = false;
		if( $galleryContentId ) {
			$gallery = new FisheyeGallery( null, $galleryContentId );
			$gallery->load();
			$linked = $gallery->addItem( $film->mContentId );
		}
		$plexMeta = $film->reloadPlexMetadata();
		$featurettes = $film->registerFeaturettesFromDisk( $pRelativePath );

		$ret = [ 'created' => $film->mContentId, 'linked' => $linked, 'plex' => $plexMeta, 'featurettes' => $featurettes ];
		// Nothing in Plex (a music video or concert under Music/<Artist>/Videos/): reloadPlexMetadata() fell back to TheTVDB.
		$tvdb = $plexMeta['tvdb'] ?? null;
		if( $pFetchImages && !( $tvdb['matched'] ?? false ) ) {
			$ret['images'] = $film->reloadPlexImages();
		}
		return $ret;
	}

	/**
	 * A film living in its own folder alongside a Featurettes/ subfolder (DVD-era bonus content -
	 * the same shape as an episode living under a season, just one level shallower) gets each
	 * Featurettes file registered as a
	 * 'featurette' xref on this film's own content_id - not a separate FisheyeFilm, not a gallery
	 * of its own. Same rebuild-not-diff convention as every other xref-based reload* here.
	 *
	 * A bare single file directly under Films/ (no folder of its own) has nothing to check
	 * against - $pRelativePath's own dirname() is 'Films' itself in that case, whose sibling
	 * 'Featurettes' would only ever be the top-level Films/Featurettes/ that doesn't exist on
	 * this install, so this is a safe no-op for the common case.
	 *
	 * @param string $pRelativePath  this film's own attachment path, relative to
	 *                               getImageStorageRoot() (mime_film_get_storage_root())
	 * @return array  Summary of what was found/stored, for the calling page's result display.
	 */
	public function registerFeaturettesFromDisk( string $pRelativePath ): array {
		$root = $this->getImageStorageRoot();
		if( empty( $root ) ) {
			return [ 'items' => [] ];
		}
		// See FisheyeMediaTrait::registerFeaturettesFromFolder()'s own docblock - the scan-and-register
		// half is shared with FisheyeSeason's own version. This method's only remaining job is
		// resolving *this* film's own containing directory (a bare single file directly under
		// Films/ has dirname()=='Films' itself, whose sibling 'Featurettes' would only ever be
		// the top-level Films/Featurettes/ that doesn't exist on this install - a safe no-op for
		// that common case).
		return $this->registerFeaturettesFromFolder( $root.dirname( $pRelativePath ).'/', dirname( $pRelativePath ) );
	}

	/**
	 * This film's own attachment path, relative to getImageStorageRoot() - the input
	 * registerFeaturettesFromDisk() needs, re-derived for an already-stored film rather than
	 * passed down from the original import call. getField('file_name') is NOT this - it only
	 * ever holds a bare basename (getSourceFile()'s own fallback-to-basename branch is what
	 * generally applies in practice), not the full relative path liberty_files.file_name
	 * actually stores; found live when a real edit_film.php "Reload Featurettes" click on a film
	 * nested under a Collection sub-folder silently resolved to the storage root itself instead
	 * of the film's own folder. mStorage's own already-resolved absolute source_file (same one
	 * matchPlexMetadataItem() below relies on) is the one value proven to always point at the
	 * real file, so this strips the storage root back off that instead of trusting getField().
	 *
	 * @return string|null  relative path, or null if the film's own file can't be resolved
	 */
	public function getRelativeFilePath(): ?string {
		$this->load();
		$sourceFile = $this->mStorage[$this->mContentId]['source_file'] ?? null;
		$realPath = $sourceFile ? realpath( $sourceFile ) : null;
		$root = realpath( $this->getImageStorageRoot() );
		if( empty( $realPath ) || empty( $root ) || !str_starts_with( $realPath, $root ) ) {
			return null;
		}
		return ltrim( substr( $realPath, strlen( $root ) ), '/' );
	}

	/** The path stored for this film's file (liberty_files.file_name, relative to the storage root), whether or not a file is there. */
	public function getStoredFilePath(): ?string {
		global $gBitDb;
		$path = $gBitDb->getOne(
			"SELECT lf.`file_name` FROM `".BIT_DB_PREFIX."liberty_files` lf INNER JOIN `".BIT_DB_PREFIX."liberty_attachments` la ON la.`foreign_id` = lf.`file_id`
			 WHERE la.`content_id` = ? AND la.`attachment_plugin_guid` = 'mimefilm'", [ (int)$this->mContentId ]
		);
		return $path !== false && $path !== null ? (string)$path : null;
	}

	/**
	 * Point this film at its file's new path after the file was renamed or moved on disk. The new path (relative to the storage root, as
	 * Films/Name (Year).mp4) must be a real file and not already another film's; the title and everything else on the film are untouched.
	 *
	 * @return array{ok:bool, error?:string, old?:?string, new?:string}
	 */
	public function relocateFile( string $pNewPath ): array {
		global $gBitDb;
		$new = trim( str_replace( '\\', '/', $pNewPath ), "/ \t" );
		if( $new === '' || in_array( '..', explode( '/', $new ), true ) ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'Give the file as a path under the storage root, like Films/Name (Year).mp4.' ) ];
		}
		$root = \Bitweaver\Liberty\mime_film_get_storage_root();
		if( $root === '' || !is_file( $root.$new ) ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'There is no file at' ).' '.$root.$new ];
		}
		$old = $this->getStoredFilePath();
		if( $old === $new ) {
			return [ 'ok' => true, 'old' => $old, 'new' => $new ];
		}
		$other = $gBitDb->getOne(
			"SELECT la.`content_id` FROM `".BIT_DB_PREFIX."liberty_files` lf INNER JOIN `".BIT_DB_PREFIX."liberty_attachments` la ON la.`foreign_id` = lf.`file_id`
			 WHERE la.`attachment_plugin_guid` = 'mimefilm' AND lf.`file_name` = ? AND la.`content_id` <> ?", [ $new, (int)$this->mContentId ]
		);
		if( $other ) {
			return [ 'ok' => false, 'error' => sprintf( KernelTools::tra( 'Another film (content %d) already uses that file.' ), (int)$other ) ];
		}
		$gBitDb->query(
			"UPDATE `".BIT_DB_PREFIX."liberty_files` SET `file_name` = ? WHERE `file_id` IN ( SELECT la.`foreign_id` FROM `".BIT_DB_PREFIX."liberty_attachments` la
			 WHERE la.`content_id` = ? AND la.`attachment_plugin_guid` = 'mimefilm' )", [ $new, (int)$this->mContentId ]
		);
		return [ 'ok' => true, 'old' => $old, 'new' => $new ];
	}

	/**
	 * Where this film's file sits, read from its stored path. A film is one of four shapes under Films/:
	 * a bare file (Films/Name.mp4), a file in a collection folder (Films/Coll/Name.mp4), a film in a folder of its own, for the extras beside it
	 * (Films/Name/Name.mp4 with Name/Featurettes/), or such a folder inside a collection folder (Films/Coll/Name/Name.mp4). A folder is a film's own when it is
	 * named for the file.
	 *
	 * @return array{collection:string,own_folder:bool,base:string,unit:string}|null  the collection folder ('' for none), whether the film has a folder
	 *         of its own, the file's name, and the path (relative to the storage root) of what moves: the file, or the film's own folder. Null if it is none of the four.
	 */
	public function getFileLayout(): ?array {
		$old = $this->getStoredFilePath();
		if( $old === null || !preg_match( '#^Films/(?:([^/]+)/)?(?:([^/]+)/)?([^/]+)$#', $old, $m ) ) {
			return null;
		}
		[ , $a, $b, $base ] = $m + [ '', '', '', '' ];
		$stem = pathinfo( $base, PATHINFO_FILENAME );
		if( $a === '' ) {
			return [ 'collection' => '', 'own_folder' => false, 'base' => $base, 'unit' => $old ];
		}
		if( $b === '' ) {
			return $a === $stem ? [ 'collection' => '', 'own_folder' => true, 'base' => $base, 'unit' => 'Films/'.$a ] : [ 'collection' => $a, 'own_folder' => false, 'base' => $base, 'unit' => $old ];
		}
		return $b === $stem ? [ 'collection' => $a, 'own_folder' => true, 'base' => $base, 'unit' => 'Films/'.$a.'/'.$b ] : null;
	}

	/**
	 * What moving this film into a collection's folder would do, worked out and checked without changing anything. A film that is a bare file or sits
	 * in a collection folder moves as the file, with the poster and subtitle files that share its name; a film in a folder of its own moves as that whole folder, extras and all.
	 * Nothing is ever replaced.
	 *
	 * @param string $pFolder the folder under Films/ (a collection's name), '' for Films/ itself
	 * @return array{ok:bool,error?:string,folder?:string,old?:string,new?:string,unit_old?:string,unit_new?:string,own_folder?:bool,mkdir?:bool,sidecars?:list<string>,copies?:list<string>}
	 */
	public function planFileMove( string $pFolder ): array {
		global $gBitDb, $gBitSystem;
		$folder = trim( $pFolder );
		if( $folder !== '' && ( preg_match( '#[/\\\x00-\x1f]#', $folder ) || str_starts_with( $folder, '.' ) ) ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'A folder name cannot hold a slash or a control character, or start with a dot.' ) ];
		}
		$root = \Bitweaver\Liberty\mime_film_get_storage_root();
		$old = $this->getStoredFilePath();
		if( $root === '' || $old === null || !is_file( $root.$old ) ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'There is no file at the stored path, so there is nothing to move.' ) ];
		}
		$layout = $this->getFileLayout();
		if( !$layout ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'The stored path is not one of the layouts that can be moved from here.' ) ];
		}
		$dirRel = 'Films/'.( $folder !== '' ? $folder.'/' : '' );
		$unitOld = $layout['unit'];
		$unitNew = $dirRel.basename( $unitOld );
		$new = $layout['own_folder'] ? $unitNew.'/'.$layout['base'] : $unitNew;
		if( $layout['collection'] === $folder ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'The film is already in that folder.' ) ];
		}
		if( str_starts_with( $unitNew, $unitOld.'/' ) ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'A folder cannot be moved into itself.' ) ];
		}
		if( file_exists( $root.$unitNew ) ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'There is already something at' ).' '.$unitNew ];
		}
		if( $gBitDb->getOne( "SELECT la.`content_id` FROM `".BIT_DB_PREFIX."liberty_files` lf INNER JOIN `".BIT_DB_PREFIX."liberty_attachments` la ON la.`foreign_id` = lf.`file_id`
			 WHERE la.`attachment_plugin_guid` = 'mimefilm' AND lf.`file_name` = ?", [ $new ] ) ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'Another film already uses' ).' '.$new ];
		}
		$mkdir = $folder !== '' && !is_dir( $root.$dirRel );
		if( !$mkdir && !is_dir( $root.$dirRel ) ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'The folder is missing.' ) ];
		}
		$destWritable = $mkdir ? $root.'Films' : $root.rtrim( $dirRel, '/' );
		if( !is_writable( $destWritable ) || !is_writable( dirname( $root.$unitOld ) ) || ( $layout['own_folder'] && !is_writable( $root.$unitOld ) ) ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'The web server cannot write to the folders involved, so it cannot move the film.' ) ];
		}
		// the poster and subtitle files that go with a lone file, by its name; a film's own folder carries its files itself
		$sidecars = [];
		if( !$layout['own_folder'] ) {
			$stem = pathinfo( $layout['base'], PATHINFO_FILENAME );
			$srcDir = dirname( $root.$old ).'/';
			foreach( scandir( $srcDir ) ?: [] as $f ) {
				if( $f === $layout['base'] || !is_file( $srcDir.$f ) || !str_starts_with( $f, $stem ) ) {
					continue;
				}
				if( preg_match( '/^(-(poster|fanart|thumb|banner|landscape|clearlogo|disc))?(\.[a-z]{2,3})?\.(srt|sub|idx|ass|ssa|nfo|jpg|jpeg|png)$/i', substr( $f, strlen( $stem ) ) ) ) {
					if( file_exists( $root.$dirRel.$f ) ) {
						return [ 'ok' => false, 'error' => KernelTools::tra( 'There is already a file called' ).' '.$f.' '.KernelTools::tra( 'in that folder.' ) ];
					}
					$sidecars[] = $f;
				}
			}
		}
		// other places that hold a copy of the Films folder: not moved, listed so they can be followed by hand
		$copies = [];
		foreach( preg_split( '/[\s,]+/', (string)$gBitSystem->getConfig( 'fisheyemedia_film_copy_roots', '' ), -1, PREG_SPLIT_NO_EMPTY ) ?: [] as $copyRoot ) {
			$copyRoot = rtrim( $copyRoot, '/' ).'/';
			if( file_exists( $copyRoot.$unitOld ) ) {
				$copies[] = $copyRoot.$unitOld;
			}
		}
		return [ 'ok' => true, 'folder' => $folder, 'old' => $old, 'new' => $new, 'unit_old' => $unitOld, 'unit_new' => $unitNew, 'own_folder' => $layout['own_folder'],
			'mkdir' => $mkdir, 'sidecars' => $sidecars, 'copies' => $copies ];
	}

	/**
	 * Carry out a planFileMove(): make the folder if it is not there, move the file (with its sidecars) or the film's own folder, then point the film at the new path
	 * and, for a film with extras, read the featurettes again from the new place. Checked again first; if any step fails, what was moved is moved back and the
	 * folder just made is removed. Which galleries show the film is not touched here - see setHomeGallery().
	 *
	 * @param array $pPlan from planFileMove()
	 * @return array{ok:bool,error?:string,old?:string,new?:string,copies?:list<string>}
	 */
	public function moveFileTo( array $pPlan ): array {
		$plan = $this->planFileMove( (string)( $pPlan['folder'] ?? '' ) );
		if( !$plan['ok'] || $plan['new'] !== ( $pPlan['new'] ?? '' ) ) {
			return [ 'ok' => false, 'error' => $plan['error'] ?? KernelTools::tra( 'The plan changed, so nothing was moved.' ) ];
		}
		$root = \Bitweaver\Liberty\mime_film_get_storage_root();
		$destDir = $root.dirname( $plan['unit_new'] ).'/';
		$srcDir = $root.dirname( $plan['unit_old'] ).'/';
		$madeDir = false;
		if( !is_dir( $destDir ) ) {
			if( !@mkdir( $destDir, 0775 ) ) {
				return [ 'ok' => false, 'error' => KernelTools::tra( 'The folder could not be made.' ) ];
			}
			$madeDir = true;
		}
		$pairs = [ [ $root.$plan['unit_old'], $root.$plan['unit_new'] ] ];
		foreach( $plan['sidecars'] as $f ) {
			$pairs[] = [ $srcDir.$f, $destDir.$f ];
		}
		$undo = function( array $pDone ) use ( $madeDir, $destDir ): void {
			foreach( array_reverse( $pDone ) as [ $from, $to ] ) {
				@rename( $to, $from );
			}
			if( $madeDir ) {
				@rmdir( $destDir );
			}
		};
		$done = [];
		foreach( $pairs as [ $from, $to ] ) {
			if( !@rename( $from, $to ) ) {
				$undo( $done );
				return [ 'ok' => false, 'error' => KernelTools::tra( 'The film could not be moved (nothing was changed):' ).' '.basename( $from ) ];
			}
			$done[] = [ $from, $to ];
		}
		$res = $this->relocateFile( $plan['new'] );
		if( !$res['ok'] ) {
			$undo( $done );
			return [ 'ok' => false, 'error' => $res['error'] ?? KernelTools::tra( 'The stored path could not be changed (the film was put back).' ) ];
		}
		if( $plan['own_folder'] ) {
			$this->registerFeaturettesFromDisk( $plan['new'] );
		}
		return [ 'ok' => true, 'old' => $plan['old'], 'new' => $plan['new'], 'copies' => $plan['copies'] ];
	}

	/**
	 * The gallery of the film's home folder: the collection gallery named for the folder its file sits in, or the Films gallery for a film with no collection.
	 *
	 * @return int|null content_id, null when the layout is unknown or no gallery of that name exists
	 */
	public function getHomeGalleryId(): ?int {
		$layout = $this->getFileLayout();
		if( !$layout ) {
			return null;
		}
		$choices = self::collectionChoices();
		if( $layout['collection'] === '' ) {
			return $choices ? (int)array_key_first( $choices ) : null;
		}
		$id = array_search( $layout['collection'], $choices, true );
		return $id === false ? null : (int)$id;
	}

	/**
	 * Show the film in its new home collection and take it out of the old one. Every other gallery that lists it (Documentaries, say) is left as it is.
	 *
	 * @param int      $pNewId content_id of the new home gallery
	 * @param int|null $pOldId content_id of the home gallery before the move
	 */
	public function setHomeGallery( int $pNewId, ?int $pOldId ): array {
		$res = $this->addToCollection( $pNewId );
		if( $res['ok'] && $pOldId !== null && $pOldId !== $pNewId && isset( $this->getGalleries()[$pOldId] ) ) {
			$old = new FisheyeGallery( null, $pOldId );
			$old->load();
			$old->removeItem( (int)$this->mContentId );
		}
		return $res;
	}

	/**
	 * The galleries this film is a member of, by title.
	 *
	 * @return array<int,string>  gallery content_id => title
	 */
	public function getGalleries(): array {
		global $gBitDb;
		return $gBitDb->getAssoc(
			"SELECT lc.`content_id`, lc.`title` FROM `".BIT_DB_PREFIX."fisheye_gallery_image_map` fgim
			 INNER JOIN `".BIT_DB_PREFIX."fisheye_gallery` fg ON fg.`content_id` = fgim.`gallery_content_id`
			 INNER JOIN `".BIT_DB_PREFIX."liberty_content` lc ON lc.`content_id` = fg.`content_id`
			 WHERE fgim.`item_content_id` = ? ORDER BY lc.`title`", [ (int)$this->mContentId ]
		) ?: [];
	}

	/**
	 * Where a film can be shown: the top-level Films gallery and the collection galleries directly under it.
	 *
	 * @return array<int,string>  gallery content_id => title, the Films gallery first
	 */
	public static function collectionChoices(): array {
		global $gBitDb;
		$topId = FisheyeMediaBases::galleryId( 'films' );
		$topContentId = $topId ? $gBitDb->getOne( "SELECT `content_id` FROM `".BIT_DB_PREFIX."fisheye_gallery` WHERE `gallery_id` = ?", [ $topId ] ) : null;
		if( !$topContentId ) {
			return [];
		}
		$choices = [ (int)$topContentId => (string)$gBitDb->getOne( "SELECT `title` FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_id` = ?", [ (int)$topContentId ] ) ];
		$children = $gBitDb->getAssoc(
			"SELECT lc.`content_id`, lc.`title` FROM `".BIT_DB_PREFIX."fisheye_gallery_image_map` fgim
			 INNER JOIN `".BIT_DB_PREFIX."liberty_content` lc ON lc.`content_id` = fgim.`item_content_id`
			 WHERE fgim.`gallery_content_id` = ? AND lc.`content_type_guid` = 'fisheyegallery' ORDER BY lc.`title`", [ (int)$topContentId ]
		) ?: [];
		foreach( $children as $id => $title ) {
			$choices[(int)$id] = (string)$title;
		}
		return $choices;
	}

	/**
	 * Make a new, empty collection gallery under Films (film grid, as every other collection), or return the
	 * one already there with that title.
	 *
	 * @return array{ok:bool, content_id?:int, error?:string}
	 */
	public static function createCollection( string $pTitle ): array {
		$title = trim( $pTitle );
		if( $title === '' ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'Give the new collection a name.' ) ];
		}
		$choices = self::collectionChoices();
		if( !$choices ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'There is no top-level Films gallery.' ) ];
		}
		$existing = array_search( $title, $choices, true );
		if( $existing !== false ) {
			return [ 'ok' => true, 'content_id' => (int)$existing ];
		}
		$topContentId = array_key_first( $choices );
		$gallery = new FisheyeGallery();
		$storeHash = [ 'title' => $title, 'gallery_pagination' => FISHEYE_PAGINATION_FILM_GRID ];
		if( !$gallery->store( $storeHash ) ) {
			return [ 'ok' => false, 'error' => implode( '; ', $gallery->mErrors ) ];
		}
		$gallery->storePreference( 'gallery_pagination', FISHEYE_PAGINATION_FILM_GRID );
		$top = new FisheyeGallery( null, $topContentId );
		$top->load();
		if( !$top->addItem( $gallery->mContentId ) ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'The collection was made but could not be put under Films.' ) ];
		}
		return [ 'ok' => true, 'content_id' => (int)$gallery->mContentId ];
	}

	/**
	 * List this film in a collection (or the Films gallery itself), in addition to the galleries it is already in -
	 * membership only, the file on disk is not touched. Moving the film to another folder is moveFileTo() with setHomeGallery().
	 *
	 * @return array{ok:bool, error?:string}
	 */
	public function addToCollection( int $pGalleryContentId ): array {
		$choices = self::collectionChoices();
		if( !isset( $choices[$pGalleryContentId] ) ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'That is not a Films collection.' ) ];
		}
		$mine = $this->getGalleries();
		if( !isset( $mine[$pGalleryContentId] ) ) {
			$gallery = new FisheyeGallery( null, $pGalleryContentId );
			$gallery->load();
			if( !$gallery->addItem( (int)$this->mContentId ) ) {
				return [ 'ok' => false, 'error' => KernelTools::tra( 'The film could not be added to that collection.' ) ];
			}
		}
		return [ 'ok' => true ];
	}

	/**
	 * Take this film out of one gallery. It will not leave its last one, so it cannot end up in no gallery at all.
	 *
	 * @return array{ok:bool, error?:string}
	 */
	public function removeFromCollection( int $pGalleryContentId ): array {
		$mine = $this->getGalleries();
		if( !isset( $mine[$pGalleryContentId] ) ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'The film is not in that gallery.' ) ];
		}
		if( count( $mine ) < 2 ) {
			return [ 'ok' => false, 'error' => KernelTools::tra( 'That is the only gallery the film is in - add it to another first.' ) ];
		}
		$gallery = new FisheyeGallery( null, $pGalleryContentId );
		$gallery->load();
		return $gallery->removeItem( (int)$this->mContentId ) ? [ 'ok' => true ] : [ 'ok' => false, 'error' => KernelTools::tra( 'The film could not be removed.' ) ];
	}

	/** One 'featurette' xref row as the featurette grid and detail panels want it. */
	private static function featuretteFromXref( \ArrayAccess|array $pXref ): array {
		$data = !empty( $pXref['data'] ) ? json_decode( $pXref['data'], true ) : [];
		return [
			'xref_id'    => $pXref['xref_id'],
			'title'      => $data['title'] ?? $pXref['xkey_ext'],
			'summary'    => $data['summary'] ?? '',
			'thumb'      => $data['thumb'] ?? null,
			'durationMs' => $data['duration'] ?? null,
			'resolution' => $data['resolution'] ?? null,
			'audio'      => $data['audio'] ?? null,
		];
	}

	/** This film's featurettes (its bonus content), in order, read straight from the xref rows. */
	public function getFeaturettes(): array {
		$vis = $this->getVisibleXrefSql( 'x' );
		$rows = $this->mDb->getAll( "SELECT x.`xref_id`, x.`xkey_ext`, x.`data` FROM `".BIT_DB_PREFIX."liberty_xref` x WHERE x.`content_id` = ? AND x.`item` = 'featurette' AND x.`end_date` IS NULL".$vis['where_sql']." ORDER BY x.`xorder`", [ $this->mContentId, ...$vis['bind_vars'] ] ) ?: [];
		return array_map( [ self::class, 'featuretteFromXref' ], $rows );
	}

	/** The Extras button counts the featurettes apart from the rest. */
	public function getExtrasCounts(): array {
		$counts = parent::getExtrasCounts();
		$vis = $this->getVisibleXrefSql( 'x' );
		$counts['featurettes'] += (int)$this->mDb->getOne( "SELECT COUNT(*) FROM `".BIT_DB_PREFIX."liberty_xref` x WHERE x.`content_id` = ? AND x.`item` = 'featurette' AND x.`end_date` IS NULL".$vis['where_sql'], [ $this->mContentId, ...$vis['bind_vars'] ] );
		return $counts;
	}

	/** Featurettes lead the Extras list, played in the page's own player; editors get the Reload Featurettes icon on that tab. */
	public function getExtrasGroups(): array {
		$extras = parent::getExtrasGroups();
		if( $featurettes = $this->getFeaturettes() ) {
			$links = $this->hasUpdatePermission()
				? [ [ 'title' => 'Reload Featurettes', 'url' => FISHEYEMEDIA_PKG_URL.'edit_film.php?content_id='.$this->mContentId.'&fReloadFeaturettes=1', 'icon' => 'view-refresh' ] ]
				: [];
			array_unshift( $extras['groups'], [ 'id' => 'featurettes', 'kind' => 'Featurettes', 'template' => 'featurettes', 'featurettes' => $featurettes, 'items' => $featurettes, 'links' => $links ] );
		}
		return $extras;
	}

	/**
	 * This film's own facts, xref data and tab content, bucketed once for view_film.php/
	 * view_film.tpl - same "one flat pass over liveXrefs(), keyed by item name only" shape as
	 * FisheyeSeason::getSeasonViewData(), rather than view_film.php hand-rolling its own near-
	 * identical bucketing loop. Deliberately not keyed off which x_group an item happens to be
	 * organised under (that's a tab-layout concern - see media.php's xref_schemes) - hardcoding
	 * group names here already broke silently once, when 'star' moved out of 'metadata' into its
	 * own 'cast' tab and this page kept reading only 'metadata'.
	 *
	 * @return array{genres:array,directors:array,writers:array,stars:array,narrators:array,creditRoles:array<string,string>,creditUrls:array<string,string>,contentRating:?string,
	 *               durationMs:?int,resolution:?string,audio:?string,externalLinks:array,
	 *               filmImages:array,featurettes:array,firstTab:?string}
	 */
	public function getFilmViewData(): array {
		$this->loadXrefInfo();
		$genres = $directors = $writers = $stars = $narrators = $roles = $functions = [];
		// name => contact page, for credits linked to a contact (xref) - the index.php?content_id=
		// dispatcher routes to whatever display page that contact's own package defines.
		$creditUrls = [];
		$contentRating = $durationMs = $resolution = $audio = null;
		$externalLinks = [];
		// this film's own alternate poster/backdrop images (reloadPlexImages()) - xref-based, not
		// a second liberty_attachments row per image. Rendered via view_extra_image.php (xref_id
		// only, never a raw path - see that script's own docblock for why) rather than a direct
		// URL, since these files live outside storage/attachments/ with no nginx location serving
		// that tree yet.
		$filmImages = [];
		// this film's own bonus content, for a DVD-rip-with-extras style folder - Featurettes/ is
		// no different to Season/, same xref-on-the-parent's-own-content_id shape as a season's
		// episodes, played via the same play_episode.php (xref_id only, widened to accept either
		// item).
		$featurettes = [];
		if( $this->mXrefInfo ) {
			foreach( $this->liveXrefs() as $xref ) {
				switch( $xref['item'] ) {
					case 'genre':          $genres[]     = $xref['xkey_ext']; break;
					case 'director':       $directors[]  = $xref['xkey_ext']; $creditUrls = self::creditUrl( $creditUrls, $xref ); break;
					case 'writer':         $writers[]    = $xref['xkey_ext']; $creditUrls = self::creditUrl( $creditUrls, $xref ); break;
					case 'star':
						$stars[] = $xref['xkey_ext'];
						$creditUrls = self::creditUrl( $creditUrls, $xref );
						if( !empty( $xref['data'] ) && ( $roleData = json_decode( $xref['data'], true ) ) && !empty( $roleData['role'] ) ) {
							// "Self - Host" is who they are on it, not a part they play: a suffix to the name, apart from the characters.
							if( ( $selfFunction = FisheyeCredits::selfFunction( (string)$roleData['role'] ) ) === null ) {
								$roles[$xref['xkey_ext']] = $roleData['role'];
							} elseif( $selfFunction !== '' ) {
								$functions[$xref['xkey_ext']] = FisheyeCredits::functionLabel( $selfFunction );
							}
						}
						break;
					case 'narrator':       $narrators[]  = $xref['xkey_ext']; $creditUrls = self::creditUrl( $creditUrls, $xref ); break;
					case 'content_rating': $contentRating = $xref['xkey_ext']; break;
					case 'duration':       $durationMs    = (int)$xref['xkey_ext']; break;
					case 'resolution':     $resolution    = $xref['xkey_ext']; break;
					case 'audio':          $audio         = $xref['xkey_ext']; break;
					case 'image':          $filmImages[]  = [ 'xref_id' => $xref['xref_id'] ]; break;
					case 'featurette':
						$featurettes[] = self::featuretteFromXref( $xref );
						break;
				}
				// external links (imdb/tvdb/tmdb/...) - identified by having a cross_ref_href
				// (the href template's marker, loaded onto every xref row already, see
				// LibertyXrefType.php), not by group name - built into a real url here since
				// nothing generic renders these outside the admin xref-list table.
				if( !empty( $xref['cross_ref_href'] ) && !empty( $xref['xkey'] )) {
					$externalLinks[] = [
						'title' => $xref['xref_title'] ?? strtoupper( $xref['item'] ),
						'url'   => $xref['cross_ref_href'].$xref['xkey'],
					];
				}
			}
		}
		// Which of the Featurettes/Images tabs starts active - same "whichever actually has
		// content" reasoning as FisheyeSeason::getSeasonViewData()'s own $firstTab, just without
		// an Episodes option since a film has no episode grid of its own.
		$firstTab = match( true ) {
			(bool)$featurettes => 'featurettes',
			(bool)$filmImages  => 'images',
			default            => null,
		};
		return [
			'genres'        => $genres,
			'directors'     => $directors,
			'writers'       => $writers,
			'stars'         => $stars,
			'narrators'     => $narrators,
			'creditRoles'   => $roles,
			'creditFunctions' => $functions,
			'creditUrls'    => $creditUrls,
			'contentRating' => $contentRating,
			'durationMs'    => $durationMs,
			'resolution'    => $resolution,
			'audio'         => $audio,
			'externalLinks' => $externalLinks,
			'filmImages'    => $filmImages,
			'featurettes'   => $featurettes,
			'firstTab'      => $firstTab,
		];
	}

	/** The film xref items that credit a person. */
	public const CREDIT_ITEMS = FisheyeCredits::ITEMS;

	/**
	 * Every person credited on a film, one entry per distinct name - FisheyeCredits::survey() for films,
	 * with each person's films under 'films' (what the film people pass reads).
	 *
	 * @return array{films:int, credits:int, people:array<string,array>}
	 */
	public static function surveyCredits(): array {
		global $gBitSystem;
		// Plex lists a film's whole cast; only the first stars billed (default 10) are worth a contact each - see FisheyeCredits::survey().
		$depth = max( 1, (int)$gBitSystem->getConfig( 'fisheyemedia_film_cast_depth', 10 ) );
		$survey = FisheyeCredits::survey( [ 'fisheyefilm' ], null, $depth );
		foreach( $survey['people'] as &$person ) {
			$person['films'] = $person['items'];
		}
		unset( $person );
		return [ 'films' => $survey['items'], 'credits' => $survey['credits'], 'people' => $survey['people'] ];
	}

	/**
	 * Link film credit rows to a contact - see FisheyeCredits::linkRows().
	 *
	 * @param int[] $pXrefIds
	 * @return int  rows linked
	 */
	public static function linkCreditRows( array $pXrefIds, int $pContactId, ?string $pXkey ): int {
		return FisheyeCredits::linkRows( $pXrefIds, $pContactId, $pXkey );
	}

	/**
	 * The TMDb movie id held in each film's own `tmdb` xref (xkey) - lets a people-matching tool ask
	 * TMDb who was credited on a film. Films without one are simply absent.
	 *
	 * @param int[] $pContentIds
	 * @return array<int,int>  film content_id => TMDb movie id
	 */
	public static function tmdbIdsByFilm( array $pContentIds ): array {
		global $gBitDb;
		$pContentIds = array_values( array_unique( array_filter( array_map( 'intval', $pContentIds ) ) ) );
		if( !$pContentIds ) {
			return [];
		}
		$rows = $gBitDb->getAll(
			"SELECT x.`content_id`, x.`xkey` FROM `".BIT_DB_PREFIX."liberty_xref` x
			 JOIN `".BIT_DB_PREFIX."liberty_content` lc ON lc.`content_id` = x.`content_id`
			 WHERE lc.`content_type_guid` = 'fisheyefilm' AND x.`item` = 'tmdb' AND x.`end_date` IS NULL
			 AND x.`content_id` IN ( ".implode( ',', array_fill( 0, count( $pContentIds ), '?' ) )." )",
			$pContentIds
		) ?: [];
		$ret = [];
		foreach( $rows as $row ) {
			if( ctype_digit( (string)$row['xkey'] ) ) {
				$ret[(int)$row['content_id']] = (int)$row['xkey'];
			}
		}
		return $ret;
	}

	/** Adds a credit row's name => contact page url to $pUrls when the row is linked to a contact. */
	private static function creditUrl( array $pUrls, \ArrayAccess|array $pXref ): array {
		if( !empty( $pXref['xref'] ) && !empty( $pXref['xkey_ext'] ) ) {
			$pUrls[$pXref['xkey_ext']] = BIT_ROOT_URL.'index.php?content_id='.(int)$pXref['xref'];
		}
		return $pUrls;
	}

	private function matchPlexMetadataItem(): ?array {
		// refresh mStorage - needed when called right after store() on a just-created film,
		// whose in-memory object hasn't necessarily loaded its attachment row yet.
		$this->load();
		$sourceFile = $this->mStorage[$this->mContentId]['source_file'] ?? null;
		$realPath = $sourceFile ? realpath( $sourceFile ) : null;
		if( empty( $realPath ) ) {
			return null;
		}
		return self::matchPlexMetadataItemForPath( $realPath );
	}

	/**
	 * The DB-query half of matchPlexMetadataItem(), split out so load_film.php can pre-check a
	 * candidate file for a Plex match *before* registering it - matchPlexMetadataItem() itself
	 * needs an already-stored film (its own mStorage/source_file), which doesn't exist yet at that
	 * point in the batch-import flow.
	 *
	 * @param string $pAbsoluteRealPath  a real, already-resolved absolute path (realpath() output)
	 * @return array{db:\PDO,id:int}|null  null if unconfigured or no match found
	 */
	public static function matchPlexMetadataItemForPath( string $pAbsoluteRealPath ): ?array {
		global $gBitSystem;

		$dbPath = $gBitSystem->getConfig( 'fisheye_plex_db_path', '' );
		if( empty( $dbPath ) || !is_file( $dbPath ) || empty( $pAbsoluteRealPath ) ) {
			return null;
		}

		try {
			$plexDb = new \PDO( 'sqlite:'.$dbPath );
		} catch( \Exception $e ) {
			return null;
		}

		$stmt = $plexDb->prepare(
			"SELECT mi.id FROM media_parts mp
			 JOIN media_items mi2 ON mi2.id = mp.media_item_id
			 JOIN metadata_items mi ON mi.id = mi2.metadata_item_id
			 WHERE mp.file = ? AND mi.metadata_type = 1"
		);
		$stmt->execute( [ $pAbsoluteRealPath ] );
		$metadataItemId = $stmt->fetchColumn();
		if( !$metadataItemId ) {
			return null;
		}

		return [ 'db' => $plexDb, 'id' => (int)$metadataItemId ];
	}

	/**
	 * Best-effort metadata backfill/refresh from the local Plex library. Moved here from
	 * admin_import_film.php's one-off helper function 2026-09-02 so edit_film.php's
	 * 'Reload Metadata' action (for a film imported before this backfill existed, or re-synced
	 * after a Plex library update) can call the exact same logic as first-import instead of
	 * duplicating it.
	 *
	 * Plex's own library db is world-readable (confirmed 2026-09-02, no permission workaround
	 * needed) so genre/director/writer/star/content_rating/duration are always available with no
	 * config beyond fisheye_plex_db_path; imdb/tmdb need fisheye_plex_token too (Plex's own
	 * Preferences.xml, where that lives, is NOT world-readable — has to be copied into
	 * kernel_config by hand once). All text values go into xkey_ext, not xkey — the xref table's
	 * `data`-style free text column, not the short indexed `xkey` one (view_film.php
	 * reads xkey_ext, and getting this backwards silently stores nothing readable), duration
	 * is stored as Plex's own raw milliseconds. Silently does
	 * nothing if fisheye_plex_db_path isn't configured or the file has no Plex match — metadata
	 * entry always remains possible by hand either way via the generic xref table.
	 *
	 * Deliberately separate from reloadPlexImages() - text metadata and
	 * image fetching are different weight/frequency operations (the former is near-instant,
	 * the latter downloads several image files), so they get their own action/button each
	 * rather than one doing both.
	 *
	 * A second run rebuilds from scratch rather than diffing - every item this method writes
	 * (genre/director/writer/star/content_rating/duration/imdb/tmdb) is deleted for this content_id
	 * via LibertyContent::deleteXrefByItem() *before* re-inserting, since storeXref() always
	 * inserts a fresh row when called without an xref_id (correct for the multiple=1 items, which
	 * have no natural single-row key to update in place) - without the upfront delete, a second
	 * "Reload Metadata" just appended duplicate rows on top of the first run's. Same
	 * rebuild-not-diff pattern deleteXrefByItem()'s own docblock already documents for health's
	 * RebuildHRDerived.php and food's FoodAssembly::clearItems().
	 *
	 * @return array Summary of what was found/stored, for the calling page's result display.
	 */
	public function reloadPlexMetadata(): array {
		global $gBitSystem;
		$summary = [ 'matched' => false, 'items' => [] ];

		// Resolution/audio layout come straight from the file's own container via ffprobe, not
		// Plex - unlike everything else this method fetches, so this runs regardless of whether a
		// Plex match exists at all below (a no-Plex-match film would otherwise never get these).
		$this->load();
		$sourceFile = $this->mStorage[$this->mContentId]['source_file'] ?? null;
		if( !empty( $sourceFile ) && is_file( $sourceFile ) ) {
			$qualityInfo = \Bitweaver\Liberty\mime_film_get_quality_info( $sourceFile );
			foreach( [ 'resolution', 'audio' ] as $item ) {
				$wanted = $qualityInfo[$item] !== null ? [ [ 'key' => '', 'xkey_ext' => $qualityInfo[$item], 'xorder' => 0 ] ] : [];
				$this->reconcileXrefItem( $item, $wanted, null );
				if( $qualityInfo[$item] !== null ) {
					$summary['items'][] = "$item: {$qualityInfo[$item]}";
				}
			}
		}

		$plexMatch = $this->matchPlexMetadataItem();
		if( !$plexMatch ) {
			// Not in Plex (a music video or concert): TheTVDB's movie record instead.
			$summary['tvdb'] = $this->reloadTvdbMetadata();
			$summary['items'] = array_merge( $summary['items'], $summary['tvdb']['items'] ?? [] );
			return $summary;
		}
		$plexDb = $plexMatch['db'];
		$metadataItemId = $plexMatch['id'];

		$stmt = $plexDb->prepare( "SELECT content_rating, duration, summary FROM metadata_items WHERE id = ?" );
		$stmt->execute( [ $metadataItemId ] );
		$plexRow = $stmt->fetch( \PDO::FETCH_ASSOC );
		if( !$plexRow ) {
			return $summary;
		}
		$summary['matched'] = true;

		// the film's own description - same gap/fix as FisheyeProgram::reloadPlexMetadata() (see
		// its own docblock for the two silent-failure bugs found there: by-reference store() param,
		// and 'edit' not 'data' as the input key for LibertyContent::verify() to pick up). Unlike
		// FisheyeGallery::store(), FisheyeImage::store()'s own verifyImageData() has no equivalent
		// hard requirement for 'title' to be present, so it's safely omitted here (confirmed
		// against edit_film.php's own title-only $gContent->store() calls using this same path).
		if( !empty( $plexRow['summary'] ) ) {
			// The title goes too: the search index text is built from the hash being saved, so a save without it would index the description alone.
			$descriptionStoreHash = [ 'content_id' => $this->mContentId, 'title' => $this->getTitle(), 'edit' => $this->keepBbcLines( (string)$plexRow['summary'] ) ];
			$this->store( $descriptionStoreHash );
			$summary['items'][] = 'description updated';
		}

		// Reconciled, never wiped: a reload keeps every row's history (entry/last_update/end_date),
		// leaves hand-edited rows alone, and keeps a credit's link to its contact (xref/xkey) - see
		// FisheyeMediaTrait::reconcileXrefItem(). Same convention as FisheyeAlbum's music reloads.
		$tally = function( string $pItem, array $pCounts ) use ( &$summary ) {
			$summary['items'][] = $pItem.': '.implode( ', ', array_map( fn( $k, $n ) => "$n $k", array_keys( $pCounts ), $pCounts ) );
		};

		// tag_type: 1=genre, 4=director, 5=writer, 6=actor(star) - confirmed against real live
		// data 2026-09-02, not documented anywhere by Plex itself. The full cast is kept (no cap) -
		// credits are keyed by name, so a person Plex lists twice is stored once.
		$tagStmt = $plexDb->prepare(
			"SELECT t.tag FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.metadata_item_id = ? AND t.tag_type = 1 ORDER BY tg.\"index\""
		);
		$tagStmt->execute( [ $metadataItemId ] );
		$wanted = [];
		foreach( array_unique( $tagStmt->fetchAll( \PDO::FETCH_COLUMN ) ) as $value ) {
			$wanted[] = [ 'key' => $value, 'xkey_ext' => $value, 'xorder' => count( $wanted ) + 1 ];
		}
		$tally( 'genre', $this->reconcileXrefItem( 'genre', $wanted, 'xkey_ext', false, false ) );
		$credits = FisheyeCredits::plexCredits( $plexDb, $metadataItemId );
		foreach( FisheyeCredits::ITEMS as $item ) {
			$wanted = [];
			foreach( $credits[$item] as $value ) {
				$row = [ 'key' => $value, 'xkey_ext' => $value, 'xorder' => count( $wanted ) + 1 ];
				if( $item === 'star' && isset( $credits['roles'][$value] ) ) {
					$row['data'] = [ 'role' => $credits['roles'][$value] ];
				}
				$wanted[] = $row;
			}
			$tally( $item, $this->reconcileXrefItem( $item, $wanted, 'xkey_ext', false, true ) );
		}
		$tally( FisheyeCredits::CHARACTER_ITEM, $this->reconcileXrefItem( FisheyeCredits::CHARACTER_ITEM, FisheyeCredits::characterRows( $credits ), [ FisheyeCredits::class, 'characterKey' ], false, true ) );

		if( !empty( $plexRow['content_rating'] ) ) {
			// Plex stores e.g. 'gb/12A' - the region prefix isn't useful for display.
			$rating = preg_replace( '#^[a-z]{2}/#i', '', $plexRow['content_rating'] );
			$tally( 'content_rating', $this->reconcileXrefItem( 'content_rating', [ [ 'key' => '', 'xkey_ext' => $rating, 'xorder' => 0 ] ], null ) );
		}
		if( !empty( $plexRow['duration'] ) ) {
			$tally( 'duration', $this->reconcileXrefItem( 'duration', [ [ 'key' => '', 'xkey_ext' => (string)(int)$plexRow['duration'], 'xorder' => 0 ] ], null ) );
		}

		$plexToken = $gBitSystem->getConfig( 'fisheye_plex_token', '' );
		if( !empty( $plexToken ) ) {
			$apiUrl = "http://localhost:32400/library/metadata/$metadataItemId?X-Plex-Token=".urlencode( $plexToken );
			$xml = @file_get_contents( $apiUrl );
			if( $xml !== false && preg_match_all( '#<Guid id="(imdb|tmdb)://([^"]+)"#', $xml, $matches, PREG_SET_ORDER ) ) {
				foreach( $matches as $match ) {
					$tally( $match[1], $this->reconcileXrefItem( $match[1], [ [ 'key' => '', 'xkey' => $match[2], 'xorder' => 0 ] ], null ) );
				}
			}
		}

		return $summary;
	}

	/**
	 * Just the credits from Plex - director, writer and the full star list - reconciled the way reloadPlexMetadata() does (history kept, hand
	 * edits and links to contacts left alone), without its ffprobe, description, Plex API or other items. For refreshing a whole library's
	 * cast cheaply (the film people pass's bulk reload).
	 *
	 * @return array{matched:bool, counts:array<string,int>}  the number of credits stored per item
	 */
	public function reloadPlexCredits(): array {
		$summary = [ 'matched' => false, 'counts' => [] ];
		$plexMatch = $this->matchPlexMetadataItem();
		if( !$plexMatch ) {
			return $summary;
		}
		$summary['matched'] = true;
		$credits = FisheyeCredits::plexCredits( $plexMatch['db'], $plexMatch['id'] );
		foreach( FisheyeCredits::ITEMS as $item ) {
			$wanted = [];
			foreach( $credits[$item] as $value ) {
				$row = [ 'key' => $value, 'xkey_ext' => $value, 'xorder' => count( $wanted ) + 1 ];
				if( $item === 'star' && isset( $credits['roles'][$value] ) ) {
					$row['data'] = [ 'role' => $credits['roles'][$value] ];
				}
				$wanted[] = $row;
			}
			$this->reconcileXrefItem( $item, $wanted, 'xkey_ext', false, true );
			$summary['counts'][$item] = count( $wanted );
		}
		$this->reconcileXrefItem( FisheyeCredits::CHARACTER_ITEM, FisheyeCredits::characterRows( $credits ), [ FisheyeCredits::class, 'characterKey' ], false, true );
		return $summary;
	}

	/**
	 * Fetch alternate poster/backdrop images from Plex's local API (posters/arts endpoints -
	 * xref-based rather than a second liberty_attachments row per image, since a film can have
	 * several alternates and LibertyMime only supports one attachment per content_id) and store
	 * real local copies, decoupling from
	 * Plex's continued availability. Deliberately its own action, separate from
	 * reloadPlexMetadata() - downloading N image files is a heavier,
	 * slower operation than the near-instant text-metadata backfill, so it gets its own
	 * button/action rather than running unconditionally every time metadata is reloaded.
	 *
	 * Needs fisheye_plex_token (the posters/arts endpoints aren't in the world-readable db, only
	 * via Plex's authenticated local API). Idempotent **per type** (poster/art), not globally -
	 * a type is only re-fetched if every existing row of that type has been deleted first; a
	 * global "any image exists at all" check would mean tidying down to just the kept images of
	 * one type by deleting a whole other type still blocked ever re-fetching that now-empty type
	 * without wiping everything else too. A new fetch continues the existing xorder sequence rather than
	 * restarting at 1, so a top-up run doesn't collide with rows the other type still has.
	 *
	 * Storage: this film's own storage/attachments/<branch>/ - alongside thumbs/, the same home
	 * every other attachment already uses for its own conversions/extras. Not the external film
	 * library tree - that folder's ownership/permissions aren't guaranteed to be web-writable
	 * (a disk reorg can easily land a folder at 755, not nginx-writable), where storage/attachments/ is always
	 * nginx-owned by construction. Files named `<film file's own basename>-poster-N.jpg` /
	 * `-art-N.jpg` (a leftover disambiguation habit from the old shared-folder days - harmless
	 * now each branch is already per-content_id, kept for readability browsing the folder
	 * directly). xkey_ext holds just the bare filename now, resolved against this branch (see
	 * getImageStorageBranchPath()) rather than fisheye_disk_storage_root; xorder numbers posters
	 * first (1 = primary/poster - also the one mime_film_get_thumbnail_url() picks as the
	 * default thumbnail source), then backdrops continuing on.
	 *
	 * Capped at 5 of each type - a well-known
	 * film's poster/art set from Plex can run into dozens and most are near-duplicates.
	 *
	 * Fetches TMDB's own pre-resized w342 (poster)/w780 (art) sizes, not the 'original' full
	 * resolution (1-4MB apiece, wasted weight for what's only ever shown as a thumbnail on
	 * view_film.tpl). w185/w300 (TMDB's next size down) turned out too small once seen rendered -
	 * bumped up a tier. TMDB only offers a fixed size set (no arbitrary width) - w342 is its
	 * closest poster size to a ~400px target, w780 the closest backdrop size above it (nothing
	 * exists between w300 and w780 for backdrops).
	 *
	 * @return array Summary of what was found/stored, for the calling page's result display.
	 */
	public function reloadPlexImages(): array {
		global $gBitSystem;
		$summary = [ 'matched' => false, 'items' => [] ];

		$plexMatch = $this->matchPlexMetadataItem();
		if( !$plexMatch ) {
			// No Plex entry to take artwork from: TheTVDB's poster if it knows the film, else a frame from the video file itself.
			$movie = FisheyeTvdb::configured() ? FisheyeTvdb::findMovie( $this->getTitle() ) : null;
			if( $movie ) {
				$summary['items'][] = 'TheTVDB: '.$movie['name'].( $movie['year'] ? ' ('.$movie['year'].')' : '' );
				$before = count( $summary['items'] );
				$this->fetchTvdbPoster( $movie, $summary );
				if( count( $summary['items'] ) > $before ) {
					return $summary;
				}
			}
			$this->loadXrefInfo();
			if( in_array( 'image', array_column( $this->liveXrefs(), 'item' ), true ) ) {
				$summary['items'][] = 'thumbnail: left as it is - choose another with Set as Thumbnail';
			} else {
				$this->regrabFrameThumbnail( $summary );
			}
			return $summary;
		}
		$summary['matched'] = true;
		$metadataItemId = $plexMatch['id'];

		// Per-type, not global - checked below per poster/art rather than skipping the whole
		// method just because *some* image exists. A global check meant that deliberately
		// deleting one entire type as part of tidying (e.g. every poster, keeping the backdrops)
		// still blocked ever re-fetching that now-empty type without wiping everything else too -
		// found live 2026-09-02 against Casino Royale (content_id=4066). Also tracks the current
		// max xorder so a top-up run continues the sequence rather than restarting at 1 and
		// colliding with what's already there.
		$this->loadXrefInfo();
		$existingImagePaths = [];
		$xorder = 0;
		foreach( $this->liveXrefs() as $xref ) {
			if( $xref['item'] === 'image' ) {
				$existingImagePaths[] = $xref['xkey_ext'];
				$xorder = max( $xorder, (int)$xref['xorder'] );
			}
		}

		$plexToken = $gBitSystem->getConfig( 'fisheye_plex_token', '' );
		if( empty( $plexToken ) ) {
			$summary['items'][] = 'fisheye_plex_token is not configured - the posters/arts endpoints need it.';
			return $summary;
		}

		// Lives in this film's own storage/attachments/<branch>/ - alongside thumbs/, same as
		// every other conversion/derived file any liberty attachment already keeps there - not
		// the external film-library tree.
		// Always nginx-writable by construction, unlike the external tree (found live: collection
		// folders made via mkdir/os.makedirs() during this library's reorganisation landed at 755,
		// not writable by php-fpm at all).
		$destBranch = \Bitweaver\Liberty\liberty_mime_get_storage_branch( [ 'attachment_id' => $this->mContentId ] );
		$imagesDir = STORAGE_PKG_PATH.$destBranch;
		KernelTools::mkdir_p( $imagesDir );

		$sourceFile = $this->mStorage[$this->mContentId]['source_file'] ?? '';
		$baseName = pathinfo( $sourceFile, PATHINFO_FILENAME ) ?: $this->getTitle();

		// Auto-pick a real cover (Plex's own currently-selected poster) as the primary thumbnail
		// in place of the video frame-grab fallback (mime_video_create_thumbnail(), via
		// renderThumbnails()'s video-type branch) - a real cover image is always preferable to a
		// last-resort screen grab when one's available. Once only -
		// gated on $existingImagePaths being empty (this method's first-ever run for this film),
		// same "don't silently override a later manual choice" reasoning as Season/Program/
		// Album's own auto-pick gate (empty($this->mStorage) there - doesn't apply to Film, whose
		// mStorage always already has one entry, the video's own mimefilm attachment).
		//
		// Deliberately NOT the shared FisheyeBase::attachThumbnail() Season/Program/Album use -
		// that reuses array_key_first($this->mStorage) as the attachment to overwrite, which for
		// a film would be the video's own mimefilm attachment (mStorage is keyed by content_id,
		// same as the video's), corrupting the file reference entirely. promoteImageToThumbnail()
		// is the safe mechanism already established here instead - it only ever touches files
		// directly under storage/attachments/<branch>/, never the attachment/DB layer, so it
		// can't collide with the video attachment no matter what's already in mStorage.
		$firstLoad = empty( $existingImagePaths );
		$thumbnailSet = false;
		$firstFetched = null;
		if( $firstLoad ) {
			$postersXml = @file_get_contents( "http://localhost:32400/library/metadata/$metadataItemId/posters?X-Plex-Token=".urlencode( $plexToken ) );
			if( $postersXml !== false && preg_match_all( '#<Photo\b[^>]*/>#', $postersXml, $tagMatches ) ) {
				foreach( $tagMatches[0] as $tag ) {
					if( str_contains( $tag, 'selected="1"' ) && preg_match( '#\bthumb="([^"]+)"#', $tag, $m ) ) {
						$thumb = html_entity_decode( $m[1] );
						$thumbUrl = str_starts_with( $thumb, '/' )
							? "http://localhost:32400$thumb".( str_contains( $thumb, '?' ) ? '&' : '?' )."X-Plex-Token=".urlencode( $plexToken )
							: $thumb;
						$imageData = @file_get_contents( $thumbUrl );
						if( $imageData !== false ) {
							$selectedFileName = "$baseName-poster-selected.jpg";
							file_put_contents( $imagesDir.$selectedFileName, $imageData );
							if( $this->promoteImageToThumbnail( $selectedFileName ) ) {
								$thumbnailSet = true;
								$summary['items'][] = 'thumbnail: attached from Plex\'s own selected poster (overrides the video frame-grab fallback)';
							}
						}
						break;
					}
				}
			}
		}

		// TMDB serves the same image at several pre-resized widths from a predictable URL (its
		// own image CDN, not a Plex-specific thing) - swapping the 'key' attribute's '/original/'
		// segment for one of these avoids downloading/storing full-resolution (1-4MB). w342/w780
		// are real TMDB poster/backdrop size names, not arbitrary numbers - see this method's own
		// docblock for why these particular ones. Still resized further via resizeImageFile()
		// below - TMDB's own presets are width-only, no bounding-box option, so a backdrop at
		// w780 landscape is still 780px wide until the local resize step also caps it.
		$thumbSizes = [ 'poster' => 'w342', 'art' => 'w780' ];

		foreach( [ 'poster' => 'posters', 'art' => 'arts' ] as $type => $endpoint ) {
			$alreadyHasType = false;
			foreach( $existingImagePaths as $path ) {
				if( str_contains( $path, "-$type-" ) ) {
					$alreadyHasType = true;
					break;
				}
			}
			if( $alreadyHasType ) {
				$summary['items'][] = "$type: already has stored images - not re-fetched (delete all of this type first to force a re-fetch of it).";
				continue;
			}

			$apiUrl = "http://localhost:32400/library/metadata/$metadataItemId/$endpoint?X-Plex-Token=".urlencode( $plexToken );
			$xml = @file_get_contents( $apiUrl );
			if( $xml === false || !preg_match_all( '#<Photo[^>]*\bkey="([^"]+)"#', $xml, $matches ) ) {
				continue;
			}
			$fetched = 0;
			foreach( $matches[1] as $imageUrl ) {
				if( $fetched >= 5 ) {
					break;
				}
				$imageUrl = html_entity_decode( $imageUrl );
				// Plex's own newer agents (e.g. tv.plex.agents.series) serve bundled art via a
				// local proxy path rather than a direct https:// URL - no remote size variant to
				// swap in for these, fetch as-is through the local API instead
				$imageUrl = str_starts_with( $imageUrl, '/' )
					? "http://localhost:32400$imageUrl".( str_contains( $imageUrl, '?' ) ? '&' : '?' )."X-Plex-Token=".urlencode( $plexToken )
					: str_replace( '/original/', '/'.$thumbSizes[$type].'/', $imageUrl );
				$imageData = @file_get_contents( $imageUrl );
				if( $imageData === false ) {
					continue;
				}
				$fetched++;
				$fileName = "$baseName-$type-$fetched.jpg";
				// xkey_ext is now just the bare filename, resolved against this film's own
				// storage/attachments/<branch>/ rather than a fisheye_disk_storage_root-relative
				// path - no directory component needed, the branch is already per-content_id.
				$tmpFile = tempnam( sys_get_temp_dir(), 'fisheye_alt_' );
				file_put_contents( $tmpFile, $imageData );
				$resized = self::resizeImageFile( $tmpFile, $imagesDir.$fileName, 400 );
				@unlink( $tmpFile );
				if( !$resized ) {
					continue;
				}
				$xorder++;
				$xrefParamHash = [ 'content_id' => $this->mContentId, 'item' => 'image', 'xkey_ext' => $fileName, 'xorder' => $xorder ];
				$this->storeXref( $xrefParamHash );
				$summary['items'][] = "$type: $fileName";
				$firstFetched ??= $fileName;
			}
		}

		if( $firstLoad && !$thumbnailSet && $firstFetched !== null && $this->promoteImageToThumbnail( $firstFetched ) ) {
			$summary['items'][] = "thumbnail: set from $firstFetched";
		}

		return $summary;
	}
}
