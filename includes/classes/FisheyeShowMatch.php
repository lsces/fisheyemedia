<?php
/**
 * Is this folder a show we already have? A show used to be recognised only by a folder name exactly equal to the program title, so a name
 * changed to suit Plex on one side only (a dropped apostrophe or colon, "15" written out as "Fifteen") loaded the show a second time, or
 * left a show that could no longer find its folder. Two tests, in this order:
 *
 *  1. The name with everything that is not a letter or digit taken out, and case, accents and "&" ignored - Plex itself finds a show with the
 *     punctuation left out, so a folder and a title that differ only in that are the same show. ("Dinner Ladies" and "Dinnerladies" are too.)
 *  2. The ID the show carries from TMDB, TVDB or IMDb, for names that differ in the words themselves.
 *
 * Nothing here changes anything: a match is reported and the caller decides (the usual answer is relocate_show.php, which follows a folder
 * rename through the episode rows and titles).
 *
 * @package fisheyemedia
 */
namespace Bitweaver\Fisheyemedia;

class FisheyeShowMatch {

	/** The xref items that identify a show on an outside database. */
	public const ID_ITEMS = [ 'tmdb', 'tvdb', 'imdb' ];

	/** @var array<int,array{content_id:int,title:string,gallery_id:int,key:string}>|null every program, read once per request */
	private static $programs = null;

	/**
	 * A name reduced to what Plex compares: lower case, accents and "&" folded, every character that is not a letter or digit removed
	 * (spaces too, so "Spider-Man" = "Spider Man" and "Dinner Ladies" = "Dinnerladies"). A year in brackets stays - it tells shows apart.
	 */
	public static function normalise( string $pName ): string {
		$name = $pName;
		if( function_exists( 'iconv' ) && ( $ascii = @iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $name ) ) !== false && $ascii !== '' ) {
			$name = $ascii;
		}
		$name = str_replace( [ '&', '&amp;' ], 'and', strtolower( $name ) );
		return (string)preg_replace( '/[^a-z0-9]+/', '', $name );
	}

	/** Every program and course: content_id, title, gallery_id and the normalised key. */
	private static function programs(): array {
		if( self::$programs === null ) {
			global $gBitDb;
			self::$programs = [];
			foreach( $gBitDb->getAll(
				"SELECT lc.`content_id`, lc.`title`, g.`gallery_id` FROM `".BIT_DB_PREFIX."liberty_content` lc
				 LEFT JOIN `".BIT_DB_PREFIX."fisheye_gallery` g ON g.`content_id` = lc.`content_id`
				 WHERE lc.`content_type_guid` IN ( 'fisheyeprogram', 'fisheyecourse' )" ) ?: [] as $row ) {
				self::$programs[(int)$row['content_id']] = [ 'content_id' => (int)$row['content_id'], 'title' => (string)$row['title'], 'gallery_id' => (int)$row['gallery_id'], 'key' => self::normalise( (string)$row['title'] ) ];
			}
		}
		return self::$programs;
	}

	/** Forget what was read - for a caller that has just made or removed a program. */
	public static function reset(): void {
		self::$programs = null;
	}

	/**
	 * The one program whose title is the same as this folder name apart from punctuation, case and spacing. An exact title match is not
	 * reported (the caller already has that). Null when there is none, and also when two programs match (it is then not a rename but a
	 * choice for a person to make).
	 *
	 * @return array{content_id:int,title:string,gallery_id:int,key:string}|null
	 */
	public static function findByName( string $pFolder ): ?array {
		$key = self::normalise( $pFolder );
		if( $key === '' ) {
			return null;
		}
		$found = [];
		foreach( self::programs() as $program ) {
			if( $program['title'] === $pFolder ) {
				return null;
			}
			if( $program['key'] === $key ) {
				$found[] = $program;
			}
		}
		return count( $found ) === 1 ? $found[0] : null;
	}

	/**
	 * The other program that carries one of this program's TMDB, TVDB or IMDb ids.
	 *
	 * @return array{content_id:int,title:string,gallery_id:int,key:string,item:string,id:string}|null
	 */
	public static function findByIds( int $pContentId ): ?array {
		global $gBitDb;
		foreach( $gBitDb->getAll(
			"SELECT `item`, `xkey` FROM `".BIT_DB_PREFIX."liberty_xref` WHERE `content_id` = ? AND `item` IN ( 'tmdb', 'tvdb', 'imdb' ) AND `end_date` IS NULL AND `xkey` IS NOT NULL",
			[ $pContentId ] ) ?: [] as $mine ) {
			$otherId = $gBitDb->getOne(
				"SELECT x.`content_id` FROM `".BIT_DB_PREFIX."liberty_xref` x
				 JOIN `".BIT_DB_PREFIX."liberty_content` lc ON lc.`content_id` = x.`content_id` AND lc.`content_type_guid` IN ( 'fisheyeprogram', 'fisheyecourse' )
				 WHERE x.`item` = ? AND x.`xkey` = ? AND x.`end_date` IS NULL AND x.`content_id` <> ?",
				[ $mine['item'], $mine['xkey'], $pContentId ] );
			if( $otherId ) {
				$programs = self::programs();
				$other = $programs[(int)$otherId] ?? null;
				if( !$other ) {
					self::reset();
					$other = self::programs()[(int)$otherId] ?? null;
				}
				if( $other ) {
					return $other + [ 'item' => (string)$mine['item'], 'id' => (string)$mine['xkey'] ];
				}
			}
		}
		return null;
	}

	/**
	 * The season already linked into this show whose title is this one apart from punctuation, case and spacing (a show renamed to suit
	 * Plex keeps its seasons' old spelling, "Dads Army" for "Dad's Army"). An exact match is preferred.
	 */
	public static function findSeasonIn( int $pShowContentId, string $pSeasonTitle ): ?int {
		global $gBitDb;
		$key = self::normalise( $pSeasonTitle );
		$found = null;
		foreach( $gBitDb->getAll(
			"SELECT lc.`content_id`, lc.`title` FROM `".BIT_DB_PREFIX."liberty_content` lc
			 INNER JOIN `".BIT_DB_PREFIX."fisheye_gallery_image_map` m ON m.`item_content_id` = lc.`content_id` AND m.`gallery_content_id` = ?
			 WHERE lc.`content_type_guid` IN ( 'fisheyeseason', 'fisheyesection' )", [ $pShowContentId ] ) ?: [] as $row ) {
			if( (string)$row['title'] === $pSeasonTitle ) {
				return (int)$row['content_id'];
			}
			if( $found === null && self::normalise( (string)$row['title'] ) === $key ) {
				$found = (int)$row['content_id'];
			}
		}
		return $found;
	}
}
