<?php
/**
 * One loading press at a time, for every fisheyemedia page.
 *
 * A press that takes a few seconds gets pressed again, or the browser gives up on it and sends another - and PHP carries
 * on with every one of them. Each run then looks for what is already loaded before the earlier run has finished making it,
 * so the same contact, book or album is made twice (nginx shows the abandoned one as a 499). The lock is taken once, at the
 * top of any POST to a fisheyemedia script (includes/bit_setup_inc.php), and held to the end of the request: a later press
 * starts only after the earlier one has finished and finds what it made.
 *
 * @package fisheyemedia
 */
namespace Bitweaver\Fisheyemedia;

class FisheyePress {

	/** Pages with a lock of their own that tells a second press a run is going instead of making it wait. */
	private const OWN_LOCK = [ 'load_book_details.php' ];

	/** @var resource|false|null the lock handle, kept open to the end of the request once taken */
	private static $handle = null;

	/**
	 * Take the press lock, waiting if another press holds it. Taking it twice in one request is harmless, and every
	 * caller must come through here so the request only ever holds one handle on the lock file (a second handle would
	 * wait for the first for ever).
	 */
	public static function lock(): void {
		if( self::$handle === null ) {
			ignore_user_abort( true );
			self::$handle = @fopen( sys_get_temp_dir().'/fisheyemedia_press.lock', 'c' );
			if( self::$handle ) {
				flock( self::$handle, LOCK_EX );
			}
		}
	}

	/**
	 * Lock when this request is a POST to a fisheyemedia script. Called from bit_setup_inc.php, which runs for every
	 * package's page, so the script is checked against this package's own URL first.
	 */
	public static function lockIfPost(): void {
		if( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
			return;
		}
		$script = (string)parse_url( (string)( $_SERVER['SCRIPT_NAME'] ?? '' ), PHP_URL_PATH );
		if( str_starts_with( $script, FISHEYEMEDIA_PKG_URL ) && !in_array( basename( $script ), self::OWN_LOCK, true ) ) {
			self::lock();
		}
	}
}
