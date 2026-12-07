<?php
/**
 * Sorting out a show held twice. Two shapes, both left by a show renamed to suit Plex and then loaded again under the new name:
 *
 *  - seasons: two seasons of ONE show carrying the same season name ("Season 2" - the part after the show's name, which is what stays the
 *    same when the show's own spelling differs);
 *  - programs: two shows carrying the same TMDB, TVDB or IMDb id (see FisheyeShowMatch).
 *
 * Nothing here is automatic: seasonClashes()/programClashes() describe, resolveSeasons()/mergePrograms() act on one explicit choice of
 * which to keep. Removing a season takes its episode rows with it (they are rows on the season, not files) and never touches a file.
 * Merging shows moves every season the spare holds into the kept show BEFORE the spare is deleted, because deleting a show deletes the
 * seasons it holds - the step that used to take the real seasons with it.
 *
 * @package fisheyemedia
 */
namespace Bitweaver\Fisheyemedia;

use Bitweaver\KernelTools;
use Bitweaver\Fisheye\FisheyeGallery;
use Bitweaver\Fisheye\FisheyeImage;

class FisheyeClash {

	/** The label of a season: the part of its title after the last " - " ("Season 2"), or the whole title when it has none. */
	public static function seasonLabel( string $pTitle ): string {
		$at = strrpos( $pTitle, ' - ' );
		return $at === false ? trim( $pTitle ) : trim( substr( $pTitle, $at + 3 ) );
	}

	/** Does a folder given as "TV Shows/..." exist under either TV storage root? */
	private static function folderExists( string $pRelative ): bool {
		global $gBitSystem;
		foreach( [ 'fisheye_tvshow_storage_root_am', 'fisheye_tvshow_storage_root_nz' ] as $key ) {
			$root = $gBitSystem->getConfig( $key, '' );
			if( $root && is_dir( rtrim( $root, '/' ).'/'.$pRelative ) ) {
				return true;
			}
		}
		return false;
	}

	/** How many video files that folder holds on disk (0 when it is not there). */
	private static function filesOnDisk( string $pRelative ): int {
		global $gBitSystem;
		foreach( [ 'fisheye_tvshow_storage_root_am', 'fisheye_tvshow_storage_root_nz' ] as $key ) {
			$root = $gBitSystem->getConfig( $key, '' );
			if( $root && is_dir( rtrim( $root, '/' ).'/'.$pRelative ) ) {
				return FisheyeNotLoaded::countVideo( rtrim( $root, '/' ).'/'.$pRelative );
			}
		}
		return 0;
	}

	/**
	 * Every show with two seasons that are the same season.
	 *
	 * @return list<array{program:array,groups:list<list<array>>}> each group is the seasons that clash, the suggested one to keep first
	 */
	public static function seasonClashes(): array {
		global $gBitDb;
		$ret = [];
		foreach( $gBitDb->getAll( "SELECT `content_id`, `title` FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_type_guid` = 'fisheyeprogram' ORDER BY `title`" ) ?: [] as $program ) {
			$seasons = [];
			foreach( $gBitDb->getAll(
				"SELECT lc.`content_id`, lc.`title`, m.`item_position` FROM `".BIT_DB_PREFIX."fisheye_gallery_image_map` m
				 JOIN `".BIT_DB_PREFIX."liberty_content` lc ON lc.`content_id` = m.`item_content_id` AND lc.`content_type_guid` = 'fisheyeseason'
				 WHERE m.`gallery_content_id` = ? ORDER BY m.`item_position`, lc.`content_id`", [ (int)$program['content_id'] ] ) ?: [] as $row ) {
				$path = (string)$gBitDb->getOne(
					"SELECT MIN( `xkey_ext` ) FROM `".BIT_DB_PREFIX."liberty_xref` WHERE `content_id` = ? AND `item` = 'episode' AND `end_date` IS NULL", [ (int)$row['content_id'] ] );
				$folder = $path !== '' ? dirname( $path ) : '';
				$seasons[] = [
					'content_id' => (int)$row['content_id'], 'title' => (string)$row['title'], 'folder' => $folder,
					'episodes' => (int)$gBitDb->getOne( "SELECT COUNT(*) FROM `".BIT_DB_PREFIX."liberty_xref` WHERE `content_id` = ? AND `item` = 'episode' AND `end_date` IS NULL", [ (int)$row['content_id'] ] ),
					'exists' => $folder !== '' && self::folderExists( $folder ),
					'label' => FisheyeShowMatch::normalise( self::seasonLabel( (string)$row['title'] ) ),
				];
			}
			if( count( $seasons ) < 2 ) {
				continue;
			}
			// Group by the season name. A shared folder alone is not a clash: several seasons of one show can legitimately sit in one folder.
			$parent = array_keys( $seasons );
			$find = function( int $i ) use ( &$parent, &$find ) { return $parent[$i] === $i ? $i : ( $parent[$i] = $find( $parent[$i] ) ); };
			foreach( $seasons as $i => $a ) {
				foreach( $seasons as $j => $b ) {
					if( $j > $i && ( $a['label'] !== '' && $a['label'] === $b['label'] ) ) {
						$parent[$find( $j )] = $find( $i );
					}
				}
			}
			$grouped = [];
			foreach( $seasons as $i => $season ) {
				$grouped[$find( $i )][] = $season;
			}
			$groups = [];
			foreach( $grouped as $group ) {
				if( count( $group ) < 2 ) {
					continue;
				}
				// Suggested keeper: folder exists; episode count nearest the files on disk; the title already in the show's own spelling; the older record.
				foreach( $group as &$season ) {
					$season['on_disk'] = $season['exists'] ? self::filesOnDisk( $season['folder'] ) : 0;
				}
				unset( $season );
				$showTitle = (string)$program['title'];
				usort( $group, fn( $a, $b ) =>
					[ !$a['exists'], abs( $a['on_disk'] - $a['episodes'] ), !str_starts_with( $a['title'], $showTitle.' - ' ), $a['content_id'] ]
					<=> [ !$b['exists'], abs( $b['on_disk'] - $b['episodes'] ), !str_starts_with( $b['title'], $showTitle.' - ' ), $b['content_id'] ] );
				$groups[] = $group;
			}
			if( $groups ) {
				$ret[] = [ 'program' => [ 'content_id' => (int)$program['content_id'], 'title' => (string)$program['title'] ], 'groups' => $groups ];
			}
		}
		return $ret;
	}

	/**
	 * Keep one season of a show and remove the others that are the same season. The kept one is retitled "<show> - <season folder>".
	 *
	 * @param int[] $pRemoveIds
	 * @return array{ok:bool,error:?string,removed:int[],retitled:?string}
	 */
	public static function resolveSeasons( int $pProgramId, int $pKeepId, array $pRemoveIds ): array {
		global $gBitDb;
		$ret = [ 'ok' => false, 'error' => null, 'removed' => [], 'retitled' => null ];
		$pRemoveIds = array_values( array_unique( array_map( 'intval', $pRemoveIds ) ) );
		$program = FisheyeGallery::lookup( [ 'content_id' => $pProgramId ] );
		if( !$program || !$program->isValid() || !( $program instanceof FisheyeProgram ) ) {
			$ret['error'] = KernelTools::tra( 'No such show.' );
			return $ret;
		}
		$inShow = array_map( 'intval', $gBitDb->getCol(
			"SELECT m.`item_content_id` FROM `".BIT_DB_PREFIX."fisheye_gallery_image_map` m
			 JOIN `".BIT_DB_PREFIX."liberty_content` lc ON lc.`content_id` = m.`item_content_id` AND lc.`content_type_guid` = 'fisheyeseason'
			 WHERE m.`gallery_content_id` = ?", [ $pProgramId ] ) ?: [] );
		if( !in_array( $pKeepId, $inShow, true ) || !$pRemoveIds || array_diff( $pRemoveIds, $inShow ) || in_array( $pKeepId, $pRemoveIds, true ) ) {
			$ret['error'] = KernelTools::tra( 'The seasons chosen are not all seasons of this show.' );
			return $ret;
		}
		$keepFolder = dirname( (string)$gBitDb->getOne( "SELECT MIN( `xkey_ext` ) FROM `".BIT_DB_PREFIX."liberty_xref` WHERE `content_id` = ? AND `item` = 'episode' AND `end_date` IS NULL", [ $pKeepId ] ) );
		$gBitDb->StartTrans();
		foreach( $pRemoveIds as $removeId ) {
			// Out of the show first, then the season itself: its episode rows go with it, no file is touched.
			$season = FisheyeImage::lookup( [ 'content_id' => $removeId ] );
			$program->removeItem( $removeId );
			if( $season && $season->isValid() && $season->expunge() ) {
				$ret['removed'][] = $removeId;
			} else {
				$gBitDb->RollbackTrans();
				$ret['error'] = sprintf( KernelTools::tra( 'Season %d could not be removed.' ), $removeId );
				return $ret;
			}
		}
		// The kept season takes the show's spelling and the folder's own season name.
		$parts = explode( '/', $keepFolder );
		$label = count( $parts ) >= 3 && $keepFolder !== '.' ? $parts[2] : 'Season 1';
		$keep = FisheyeGallery::lookup( [ 'content_id' => $pKeepId ] );
		if( $keep && $keep->isValid() ) {
			$keep->load();
			$new = $program->getTitle().' - '.$label;
			if( (string)$keep->getTitle() !== $new ) {
				$hash = [ 'content_id' => $pKeepId, 'title' => $new, 'edit' => (string)( $keep->mInfo['data'] ?? '' ) ];
				if( $keep->store( $hash ) ) {
					$ret['retitled'] = $new;
				}
			}
		}
		$gBitDb->CompleteTrans();
		FisheyeShowMatch::reset();
		$ret['ok'] = true;
		return $ret;
	}

	/**
	 * Pairs of shows carrying the same TMDB, TVDB or IMDb id, each with what it holds, so the one to keep can be chosen.
	 *
	 * @return list<array{ids:list<string>,programs:list<array>}>
	 */
	public static function programClashes(): array {
		global $gBitDb;
		$ret = [];
		foreach( $gBitDb->getAll(
			"SELECT x.`item`, x.`xkey` FROM `".BIT_DB_PREFIX."liberty_xref` x
			 JOIN `".BIT_DB_PREFIX."liberty_content` lc ON lc.`content_id` = x.`content_id` AND lc.`content_type_guid` = 'fisheyeprogram'
			 WHERE x.`item` IN ( 'tmdb', 'tvdb', 'imdb' ) AND x.`end_date` IS NULL AND x.`xkey` IS NOT NULL
			 GROUP BY x.`item`, x.`xkey` HAVING COUNT(DISTINCT x.`content_id`) > 1" ) ?: [] as $dupe ) {
			$ids = array_map( 'intval', $gBitDb->getCol(
				"SELECT DISTINCT x.`content_id` FROM `".BIT_DB_PREFIX."liberty_xref` x JOIN `".BIT_DB_PREFIX."liberty_content` lc ON lc.`content_id` = x.`content_id`
				 WHERE x.`item` = ? AND x.`xkey` = ? AND x.`end_date` IS NULL AND lc.`content_type_guid` = 'fisheyeprogram' ORDER BY x.`content_id`", [ $dupe['item'], $dupe['xkey'] ] ) ?: [] );
			$key = implode( ',', $ids );
			if( !isset( $ret[$key] ) ) {
				$programs = [];
				foreach( $ids as $id ) {
					// The show's folder is the first two parts of any of its episodes' paths: TV Shows/<folder>.
					$path = (string)$gBitDb->getOne(
						"SELECT MIN( x.`xkey_ext` ) FROM `".BIT_DB_PREFIX."liberty_xref` x
						 JOIN `".BIT_DB_PREFIX."fisheye_gallery_image_map` m ON m.`item_content_id` = x.`content_id` AND m.`gallery_content_id` = ?
						 WHERE x.`item` = 'episode' AND x.`end_date` IS NULL", [ $id ] );
					$folder = $path !== '' ? implode( '/', array_slice( explode( '/', $path ), 0, 2 ) ) : '';
					$programs[] = [
						'content_id' => $id, 'title' => (string)$gBitDb->getOne( "SELECT `title` FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_id` = ?", [ $id ] ),
						'seasons' => (int)$gBitDb->getOne( "SELECT COUNT(*) FROM `".BIT_DB_PREFIX."fisheye_gallery_image_map` WHERE `gallery_content_id` = ?", [ $id ] ),
						'folder' => $folder, 'folder_exists' => $folder !== '' && self::folderExists( $folder ),
					];
				}
				$ret[$key] = [ 'ids' => [], 'programs' => $programs ];
			}
			$ret[$key]['ids'][] = strtoupper( (string)$dupe['item'] ).' '.$dupe['xkey'];
		}
		return array_values( $ret );
	}

	/**
	 * Merge a spare show into the one kept: every season the spare holds moves into the kept show (or, if the kept show already holds a
	 * season of that label, is left for resolveSeasons() to settle - it is moved in too, and shows up as a season clash), then the
	 * now-empty spare is deleted.
	 *
	 * @return array{ok:bool,error:?string,moved:int[]}
	 */
	public static function mergePrograms( int $pKeepId, int $pSpareId ): array {
		global $gBitDb;
		$ret = [ 'ok' => false, 'error' => null, 'moved' => [] ];
		$keep = FisheyeGallery::lookup( [ 'content_id' => $pKeepId ] );
		$spare = FisheyeGallery::lookup( [ 'content_id' => $pSpareId ] );
		if( $pKeepId === $pSpareId || !$keep || !$spare || !$keep->isValid() || !$spare->isValid() || !( $keep instanceof FisheyeProgram ) || !( $spare instanceof FisheyeProgram ) ) {
			$ret['error'] = KernelTools::tra( 'Two different shows are needed.' );
			return $ret;
		}
		$gBitDb->StartTrans();
		foreach( $gBitDb->getAll( "SELECT `item_content_id`, `item_position` FROM `".BIT_DB_PREFIX."fisheye_gallery_image_map` WHERE `gallery_content_id` = ? ORDER BY `item_position`", [ $pSpareId ] ) ?: [] as $row ) {
			$itemId = (int)$row['item_content_id'];
			$inKeep = $gBitDb->getOne( "SELECT COUNT(*) FROM `".BIT_DB_PREFIX."fisheye_gallery_image_map` WHERE `gallery_content_id` = ? AND `item_content_id` = ?", [ $pKeepId, $itemId ] );
			if( !$inKeep ) {
				$keep->addItem( $itemId, $row['item_position'] );
				$ret['moved'][] = $itemId;
			}
			// Unlinked from the spare either way, so deleting the spare cannot delete a season.
			$spare->removeItem( $itemId );
		}
		if( !$spare->expunge() ) {
			$gBitDb->RollbackTrans();
			$ret['error'] = implode( '; ', $spare->mErrors ) ?: KernelTools::tra( 'The spare show could not be removed.' );
			return $ret;
		}
		$gBitDb->CompleteTrans();
		FisheyeShowMatch::reset();
		$ret['ok'] = true;
		return $ret;
	}
}
