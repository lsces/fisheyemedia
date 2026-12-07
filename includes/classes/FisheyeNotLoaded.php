<?php
/**
 * What is on the disk but not in the library yet, for the TV shows: the same tests Load Seasons runs on each page, run across every show
 * at once so nothing has to be found by opening the shows one by one. Read-only - nothing is registered here, each row links to the page
 * that loads it.
 *
 * Lists:
 *  - shows: a folder under a TV Shows root with no program of that title;
 *  - seasons: a season folder holding video that is not registered under its show (the test load_program.php uses);
 *  - episodes: a registered season whose folder holds more episode files than are registered (load_program.php's reload test);
 *  - noFolder: a program whose title finds no folder (renamed on one side only) - playing still works, as each episode keeps its own
 *    path, but a later season load or episode reload would not find the show.
 *  - renamed: a show whose folder and title are the same name apart from punctuation or spacing (Plex ignores those), to be followed with relocate_show.php;
 *  - duplicates: two programs with the same TMDB, TVDB or IMDb id (one show loaded twice, as when "15" became "Fifteen");
 *  - shared: a season linked into more than one show.
 *
 * @package fisheyemedia
 */
namespace Bitweaver\Fisheyemedia;

use Bitweaver\Fisheye\FisheyeImage;

class FisheyeNotLoaded {

	/** The video extensions Load Seasons treats as an episode (load_program.php's own list). */
	public const EXTENSIONS = [ 'mkv', 'mp4', 'm4v', 'avi' ];

	/**
	 * Run the tests over every TV show, or (with $pLocal) over every series in the Local Videos library: the two are separate areas of work.
	 *
	 * @return array{shows:list<array>,renamed:list<array>,duplicates:list<array>,shared:list<array>,seasons:list<array>,episodes:list<array>,noFolder:list<array>,programs:int,seasonsChecked:int,total:int,seconds:float}
	 */
	public static function tvReport( bool $pLocal = false ): array {
		global $gBitDb, $gBitSystem;
		$started = microtime( true );
		$report = [ 'shows' => [], 'renamed' => [], 'seasons' => [], 'episodes' => [], 'noFolder' => [], 'duplicates' => [], 'shared' => [], 'programs' => 0, 'seasonsChecked' => 0, 'seconds' => 0.0 ];
		$folders = [];
		$scopeIds = [];

		// A folder under a TV Shows root (or, for Local Videos, a series folder) with no program of that title.
		$roots = [];
		if( $pLocal ) {
			$localRoot = \Bitweaver\Liberty\mime_film_get_storage_root();
			$roots[] = $localRoot !== '' ? $localRoot.FisheyeProgram::LOCAL_FOLDER.'/' : '';
		} else {
			foreach( [ 'fisheye_tvshow_storage_root_am', 'fisheye_tvshow_storage_root_nz' ] as $configKey ) {
				$root = $gBitSystem->getConfig( $configKey, '' );
				$roots[] = $root ? rtrim( $root, '/' ).'/TV Shows/' : '';
			}
		}
		$seen = [];
		foreach( $roots as $showsDir ) {
			$real = $showsDir ? realpath( $showsDir ) : false;
			if( !$real || isset( $seen[$real] ) ) {
				continue;
			}
			$seen[$real] = true;
			foreach( scandir( $showsDir ) as $entry ) {
				if( $entry[0] === '.' || !is_dir( $showsDir.$entry ) ) {
					continue;
				}
				// A Local Videos folder is a series only when most of its files are tagged SnnEnn (load_program.php's test); the rest are loaded as films.
				if( $pLocal && !self::isSeriesFolder( $showsDir.$entry ) ) {
					continue;
				}
				$folders[] = $entry;
				if( !$gBitDb->getOne( "SELECT `content_id` FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_type_guid` = 'fisheyeprogram' AND `title` = ?", [ $entry ] ) ) {
					// The same name as a loaded show apart from punctuation or spacing is a rename, not a new show.
					$sameName = FisheyeShowMatch::findByName( $entry );
					if( $sameName ) {
						$report['renamed'][$sameName['content_id']] = [ 'title' => $sameName['title'], 'content_id' => $sameName['content_id'], 'folder' => $entry ];
					} else {
						$report['shows'][] = [ 'title' => $entry, 'files' => self::countVideo( $showsDir.$entry ) ];
					}
				}
			}
		}

		$programs = $gBitDb->getAll(
			"SELECT lc.`content_id`, lc.`title`, g.`gallery_id` FROM `".BIT_DB_PREFIX."liberty_content` lc
			 LEFT JOIN `".BIT_DB_PREFIX."fisheye_gallery` g ON g.`content_id` = lc.`content_id`
			 WHERE lc.`content_type_guid` = 'fisheyeprogram' ORDER BY lc.`title`" ) ?: [];
		foreach( $programs as $program ) {
			$title = (string)$program['title'];
			$programId = (int)$program['content_id'];
			$galleryId = (int)$program['gallery_id'];
			$where = FisheyeProgram::locateShowFolder( $title );
			$isLocal = $where['root'] !== '' && FisheyeProgram::isLocalBase( $where['base'] );
			// The two libraries are separate areas of work: each page reports only its own shows.
			if( $isLocal !== $pLocal || ( $pLocal && $where['root'] === '' ) ) {
				continue;
			}
			$scopeIds[$programId] = true;
			$report['programs']++;
			$showDir = $where['root'].$where['base'].'/'.$title.'/';
			if( $where['root'] === '' || !is_dir( $showDir ) ) {
				// A folder of the same name apart from punctuation or spacing is a rename (Plex ignores those too), not a lost show.
				$key = FisheyeShowMatch::normalise( $title );
				$like = array_values( array_filter( $folders, fn( $f ) => FisheyeShowMatch::normalise( $f ) === $key ) );
				if( count( $like ) === 1 ) {
					$report['renamed'][$programId] = [ 'title' => $title, 'content_id' => $programId, 'folder' => $like[0] ];
				} else {
					$report['noFolder'][] = [ 'title' => $title, 'content_id' => $programId, 'gallery_id' => $galleryId ];
				}
				continue;
			}

			// Season folders with video that are not registered under this show.
			$entries = scandir( $showDir );
			natsort( $entries );
			$flatVideo = 0;
			$seasonsBefore = count( $report['seasons'] );
			foreach( $entries as $entry ) {
				if( $entry[0] === '.' ) {
					continue;
				}
				if( is_file( $showDir.$entry ) ) {
					$flatVideo += in_array( strtolower( pathinfo( $entry, PATHINFO_EXTENSION ) ), self::EXTENSIONS, true ) ? 1 : 0;
					continue;
				}
				$files = self::countVideo( $showDir.$entry );
				if( !$files ) {
					continue;
				}
				$registered = FisheyeShowMatch::findSeasonIn( $programId, $title.' - '.$entry );
				if( !$registered ) {
					$report['seasons'][] = [ 'show' => $title, 'gallery_id' => $galleryId, 'folder' => $entry, 'files' => $files ];
				}
			}

			// No season folders at all but episode files sit in the show folder itself: a flat single-season show (load_program.php's own fallback).
			if( $flatVideo && count( $report['seasons'] ) === $seasonsBefore
				&& !FisheyeShowMatch::findSeasonIn( $programId, $title.' - Season 1' ) ) {
				$report['seasons'][] = [ 'show' => $title, 'gallery_id' => $galleryId, 'folder' => 'Season 1 (files in the show folder)', 'files' => $flatVideo ];
			}

			// Registered seasons whose folder has more episode files than are registered.
			$seasonIds = $gBitDb->getCol(
				"SELECT lc.`content_id` FROM `".BIT_DB_PREFIX."liberty_content` lc
				 INNER JOIN `".BIT_DB_PREFIX."fisheye_gallery_image_map` m ON m.`item_content_id` = lc.`content_id` AND m.`gallery_content_id` = ?
				 WHERE lc.`content_type_guid` IN ( 'fisheyeseason', 'fisheyesection' )", [ $programId ] ) ?: [];
			foreach( $seasonIds as $seasonId ) {
				$season = FisheyeImage::lookup( [ 'content_id' => (int)$seasonId ] );
				if( !( $season instanceof FisheyeSeason ) || !$season->isValid() ) {
					continue;
				}
				$report['seasonsChecked']++;
				$onDisk = $season->getEpisodeFileCountOnDisk();
				$registeredCount = $season->countRegisteredEpisodes();
				if( $onDisk !== null && $onDisk > $registeredCount ) {
					$report['episodes'][] = [ 'show' => $title, 'gallery_id' => $galleryId, 'season' => $season->getTitle(), 'content_id' => (int)$seasonId, 'on_disk' => $onDisk, 'registered' => $registeredCount ];
				}
			}
		}
		// Two programs carrying the same TMDB, TVDB or IMDb id are the one show loaded twice.
		foreach( $gBitDb->getAll(
			"SELECT x.`item`, x.`xkey`, COUNT(DISTINCT x.`content_id`) AS n FROM `".BIT_DB_PREFIX."liberty_xref` x
			 JOIN `".BIT_DB_PREFIX."liberty_content` lc ON lc.`content_id` = x.`content_id` AND lc.`content_type_guid` = 'fisheyeprogram'
			 WHERE x.`item` IN ( 'tmdb', 'tvdb', 'imdb' ) AND x.`end_date` IS NULL AND x.`xkey` IS NOT NULL
			 GROUP BY x.`item`, x.`xkey` HAVING COUNT(DISTINCT x.`content_id`) > 1" ) ?: [] as $dupe ) {
			$titles = $gBitDb->getAll(
				"SELECT lc.`content_id`, lc.`title` FROM `".BIT_DB_PREFIX."liberty_xref` x JOIN `".BIT_DB_PREFIX."liberty_content` lc ON lc.`content_id` = x.`content_id`
				 WHERE x.`item` = ? AND x.`xkey` = ? AND x.`end_date` IS NULL AND lc.`content_type_guid` = 'fisheyeprogram' ORDER BY lc.`content_id`", [ $dupe['item'], $dupe['xkey'] ] ) ?: [];
			// The same pair usually shares several ids (TMDB and IMDb): one row for the pair, listing the ids they share.
			$pairKey = implode( ',', array_map( fn( $t ) => (int)$t['content_id'], $titles ) );
			if( !array_filter( $titles, fn( $t ) => isset( $scopeIds[(int)$t['content_id']] ) ) ) {
				continue;
			}
			if( !isset( $report['duplicates'][$pairKey] ) ) {
				$report['duplicates'][$pairKey] = [ 'ids' => [], 'programs' => $titles ];
			}
			$report['duplicates'][$pairKey]['ids'][] = strtoupper( (string)$dupe['item'] ).' '.$dupe['xkey'];
		}
		$report['duplicates'] = array_values( $report['duplicates'] );
		// A season linked into more than one show (what a show loaded twice under two names leaves behind).
		foreach( $gBitDb->getAll(
			"SELECT m.`item_content_id`, lc.`title` FROM `".BIT_DB_PREFIX."fisheye_gallery_image_map` m
			 JOIN `".BIT_DB_PREFIX."liberty_content` lc ON lc.`content_id` = m.`item_content_id` AND lc.`content_type_guid` IN ( 'fisheyeseason', 'fisheyesection' )
			 JOIN `".BIT_DB_PREFIX."liberty_content` g ON g.`content_id` = m.`gallery_content_id` AND g.`content_type_guid` IN ( 'fisheyeprogram', 'fisheyecourse' )
			 GROUP BY m.`item_content_id`, lc.`title` HAVING COUNT(*) > 1" ) ?: [] as $shared ) {
			$holders = array_map( 'intval', $gBitDb->getCol( "SELECT `gallery_content_id` FROM `".BIT_DB_PREFIX."fisheye_gallery_image_map` WHERE `item_content_id` = ?", [ (int)$shared['item_content_id'] ] ) ?: [] );
			if( array_intersect( $holders, array_keys( $scopeIds ) ) ) {
				$report['shared'][] = [ 'content_id' => (int)$shared['item_content_id'], 'title' => (string)$shared['title'] ];
			}
		}
		$report['renamed'] = array_values( $report['renamed'] );
		$report['total'] = count( $report['shows'] ) + count( $report['renamed'] ) + count( $report['seasons'] ) + count( $report['episodes'] ) + count( $report['noFolder'] ) + count( $report['duplicates'] ) + count( $report['shared'] );
		$report['seconds'] = round( microtime( true ) - $started, 1 );
		return $report;
	}

	/** A Local Videos folder is a series when at least half its video files are tagged SnnEnn (the same test load_program.php applies). */
	private static function isSeriesFolder( string $pDir ): bool {
		$total = 0;
		$tagged = 0;
		foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $pDir, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if( $file->isFile() && in_array( strtolower( $file->getExtension() ), self::EXTENSIONS, true ) ) {
				$total++;
				$tagged += preg_match( '/S\d+E\d+/i', $file->getFilename() ) ? 1 : 0;
			}
		}
		return $total > 0 && $tagged * 2 >= $total;
	}

	/** How many video files a folder holds, at any depth. */
	public static function countVideo( string $pDir ): int {
		$count = 0;
		foreach( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $pDir, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if( $file->isFile() && in_array( strtolower( $file->getExtension() ), self::EXTENSIONS, true ) ) {
				$count++;
			}
		}
		return $count;
	}
}
