<?php
/**
 * General settings for fisheyemedia's own external media library (storage paths + Plex lookup) -
 * moved out of fisheye's own General Settings tab (fisheye/admin/admin_fisheye_inc.php), where
 * they'd been left only because this page didn't exist yet. Same standalone-script pattern as
 * admin_import_film.php - its own verifyPermission() call on p_fisheyemedia_admin, not routed
 * through kernel/admin/index.php's generic ?page= dispatcher. Linked from
 * menu_fisheyemedia_admin.tpl.
 *
 * @package fisheyemedia
 */

namespace Bitweaver\Fisheyemedia;

use Bitweaver\KernelTools;

require_once '../../kernel/includes/setup_inc.php';

global $gBitSystem, $gBitSmarty;

$gBitSystem->verifyPermission( 'p_fisheyemedia_admin' );

$formFisheyeMediaGeneral = [
	"fisheye_disk_storage_root" => [
		'label' => 'External Disk Storage Path',
		'note' => 'Filesystem path an external media library (e.g. a film collection) lives under. Used by mime plugins that register files already on disk without copying them into storage/attachments/. Include a trailing slash.',
	],
	"fisheye_tvshow_storage_root_am" => [
		'label' => 'TV Show Storage Path (A-M)',
		'note' => 'Filesystem path for TV shows whose title starts A-M, if the library is split across two roots. Leave blank if TV shows live under the single External Disk Storage Path above instead. Include a trailing slash.',
	],
	"fisheye_tvshow_storage_root_nz" => [
		'label' => 'TV Show Storage Path (N-Z)',
		'note' => 'Filesystem path for TV shows whose title starts N-Z - see the A-M path above.',
	],
	"fisheye_library_storage_root" => [
		'label' => 'Book Library Disk Path',
		'note' => 'The disk that holds the book Library folder: the folder that contains Library/ (one folder per author, then series, then book, with the ebook and audio book files inside), e.g. /srv/media/ for /srv/media/Library/. Leave blank to use the External Disk Storage Path above. Set it to put the Library on its own disk. Include a trailing slash.',
	],
	"fisheye_tutorials_storage_root" => [
		'label' => 'Tutorials Disk Path',
		'note' => 'The disk that holds the Local Tutorials folder: the folder that contains Local Tutorials/ (one folder per video course, then Season NN - Section title, then the lessons tagged SnnEnn), e.g. /srv/media/ for /srv/media/Local Tutorials/. Leave blank to use the External Disk Storage Path above. Include a trailing slash.',
	],
	"mimeext_root_documentation" => [
		'label' => 'Documentation Disk Path',
		'note' => 'The disk that holds the Documentation folder: the folder that contains Documentation/ (the documents - PDFs, epubs - that the Docs workbench loads where they are, without copying them into storage/: one folder per topic), e.g. /srv/media/ for /srv/media/Documentation/. Leave blank to use the External Disk Storage Path above. Include a trailing slash.',
	],
	"mimeext_root_magazines" => [
		'label' => 'Magazines Disk Path',
		'note' => 'The disk that holds the Magazines folder: the folder that contains Magazines/ (the magazine scans - PDFs - that the Docs workbench loads where they are, without copying them into storage/: one folder per title, then a folder per year or volume), e.g. /srv/media/ for /srv/media/Magazines/. Leave blank to use the External Disk Storage Path above. Include a trailing slash.',
	],
	"fisheye_plex_db_path" => [
		'label' => 'Plex Library Database File',
		'note' => 'Unlike the storage paths above, this is the actual database FILE itself, not its containing folder - the full path ending in com.plexapp.plugins.library.db (e.g. /var/lib/plexmediaserver/Library/Application Support/Plex Media Server/Plug-in Support/Databases/com.plexapp.plugins.library.db). Read-only lookup, for backfilling genre/director/writer/star/rating/duration when importing a film already known to Plex. Leave blank to skip Plex metadata lookup entirely.',
	],
	"fisheye_plex_token" => [
		'label' => 'Plex API Token',
		'note' => 'From Plex\'s own Preferences.xml (PlexOnlineToken) - only needed for external ID lookups (IMDB/TMDB/TheTVDB/MusicBrainz) via Plex\'s local API, since those aren\'t stored in the database itself. Leave blank to skip external-id lookup only (genre/director/etc still works without it).',
	],
	"fisheyemedia_tvdb_api_key" => [
		'label' => 'TheTVDB API Key',
		'note' => 'A TheTVDB v4 API key (thetvdb.com/dashboard/account/apikey). Used only to fill the gaps Plex and TMDb leave in a show\'s credits - above all a documentary\'s presenters, and some series\' episode writers, directors and guests - by the "Fill gaps from TheTVDB" button on a show\'s people page. Leave blank to switch it off.',
	],
	"fisheyemedia_google_books_api_key" => [
		'label' => 'Google Books API Key',
		'note' => 'A Google Cloud API key with the Books API enabled (console.cloud.google.com, APIs & Services, Credentials) - restrict it to the Books API. Without a key Google answers anonymous requests with "quota exceeded", so this is what lets book details (description, genre, page count, language) be fetched from Google Books for what Open Library leaves blank. Free for about 1,000 lookups a day. Leave blank to switch Google Books lookups off.',
	],
	"fisheyemedia_credit_min_episodes" => [
		'label' => 'Season cast: minimum episodes',
		'note' => 'A season\'s cast list keeps a person who appears in at least this many of the season\'s episodes (or who is billed high enough, below). A one-episode guest stays in that episode\'s own cast list only. Directors and writers are always kept. Default 2.',
	],
	"fisheyemedia_credit_billed_top" => [
		'label' => 'Season cast: billing depth',
		'note' => 'A person among the first this-many names of any episode\'s cast list (Plex lists the cast in billing order) is kept in the season\'s cast even for a single episode - what keeps the leads of a one-episode season. Default 6.',
	],
	"fisheyemedia_film_cast_depth" => [
		'label' => 'Film people: billing depth',
		'note' => 'The film people pass offers a contact for a person billed among the first this-many stars of at least one film (and always for directors and writers). Further down the cast stays as a plain-text credit - though it still links on its own when the name matches an existing contact. Default 10.',
	],
	"fisheyemedia_film_copy_roots" => [
		'label' => 'Films: other copies',
		'note' => 'Other places that hold a copy of the Films folder, as folders that contain Films/ (for example a backup disk), separated by spaces or commas. After a film\'s file is moved into a collection folder, the page lists the copies there that still have it at the old path. They are never changed here.'
	],
	"fisheyemedia_cover_site" => [
		'label' => 'Book covers: source site',
		'note' => 'Address of another bitweaver site whose gallery holds book cover pictures titled by ISBN-13, e.g. https://example.org (no trailing slash). Fills in the "Book Covers from a Gallery" page.',
	],
	"fisheyemedia_cover_gallery" => [
		'label' => 'Book covers: source gallery id',
		'note' => 'The gallery id of that cover gallery on the source site.',
	],
	"fisheye_musicbrainz_contact" => [
		'label' => 'MusicBrainz Contact (User-Agent)',
		'note' => 'MusicBrainz\'s API etiquette policy asks every client to identify itself with real contact info in its User-Agent string - used by FisheyeAlbum\'s Discogs-link lookup. Leave blank to send the request with no contact info (MusicBrainz may rate-limit or block an unidentified client).',
	],
];
$gBitSmarty->assign( 'formFisheyeMediaGeneral', $formFisheyeMediaGeneral );

// Tick boxes: stored 'y' when ticked, 'n' when not (an unticked box is absent from the request)
$formFisheyeMediaFlags = [
	"fisheyemedia_local_download" => [
		'label' => 'Enable local download',
		'note' => 'Show a "Download original file" button beside Play Episode on episode and featurette pages. Off by default: the player\'s full screen icon gives a clean full screen. Switch it on to save a file locally, which is still the way to get 5.1 audio out of an episode, as the in-page player can downmix it or go silent.',
	],
	"fisheyemedia_play_fullscreen" => [
		'label' => 'Play episodes full screen',
		'note' => 'Play Episode (and a featurette\'s Play) goes straight to full screen instead of playing in the page. Leaving full screen with Back or Escape (the remote\'s Back key on a TV) then also stops the episode and returns to the poster and episode list. Off by default; tick it for a TV.',
	],
];
$gBitSmarty->assign( 'formFisheyeMediaFlags', $formFisheyeMediaFlags );

if( !empty( $_REQUEST['fisheyemediaGeneralSubmit'] ) ) {
	foreach( $formFisheyeMediaGeneral as $item => $data ) {
		$gBitSystem->storeConfig( $item, trim( (string)( $_REQUEST[$item] ?? '' ) ), FISHEYEMEDIA_PKG_NAME );
	}
	foreach( $formFisheyeMediaFlags as $item => $data ) {
		$gBitSystem->storeConfig( $item, !empty( $_REQUEST[$item] ) ? 'y' : 'n', FISHEYEMEDIA_PKG_NAME );
	}
}

$gBitSystem->display( 'bitpackage:fisheyemedia/admin_fisheyemedia_settings.tpl', KernelTools::tra( 'Media Library Settings' ), [ 'display_mode' => 'admin' ] );
