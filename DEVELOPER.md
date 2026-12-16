# Fisheyemedia — Developer Reference

How the package works inside - classes, data shapes, services, per-site settings - current
behaviour only, not a history. For using it, see [`MANUAL.md`](MANUAL.md).

## What this is

Real media cataloguing (film/TV/music libraries scanned from disk, backed by a local Plex Media
Server install as the metadata/artwork source), extending [fisheye](https://github.com/lsces/fisheye)'s
gallery/xref machinery rather than duplicating it — the gap over plain photo galleries is just
extra mime types, extra `gallery_views` layouts, and per-content-type xref vocabulary, all of
which fisheye's existing framework already supports generically.

Requires fisheye active (`bit_setup_inc.php` guards on `isPackageActive('fisheye')` and returns
early otherwise). Every class here extends one of fisheye's own base classes
(`FisheyeGallery`/`FisheyeImage`, via the intermediate `FisheyeMediaGallery`/`FisheyeMediaImage`/
`FisheyeMediaTrait`), and the gallery-layout extensibility fisheye exposes via its generic
`registerService()`/`getServiceValues()` mechanism is how this package's three grid layouts
(`film_grid`/`program_grid`/`music_grid`) plug in without fisheye needing any hardcoded knowledge
of this package.

## Content type hierarchy

Phantom subclasses ring-fence xref vocabulary via `content_type_guid`, the same pattern
`Contact`/`ContactPerson`/`ContactBusiness` uses — each subclass has no behavioural difference
from its base beyond its own `registerContentType()` call. `LibertyXrefType`'s dual-guid
`IN(contentTypeGuid, packageGuid)` scoping means an item registered at one guid is invisible to
another — so Season-level fields don't leak onto a Film, TheTVDB doesn't show up as an option on
a Film, MusicBrainz doesn't show up on a Season, etc.

| Class | Extends | Represents | Own file? |
|---|---|---|---|
| `FisheyeFilm` | `FisheyeMediaImage` | A single film | Yes — the video itself, a real `LibertyMime` attachment |
| `FisheyeSeason` | `FisheyeMediaImage` | One season of a show | No — pure metadata container over its episodes' xref rows |
| `FisheyeProgram` | `FisheyeMediaGallery` | A TV show | No — but has its own attachment slot for a selected thumbnail (see below) |
| `FisheyeAlbum` | `FisheyeMediaImage` | A music album | Yes — real thumbnail attachment (cover art), tracks are raw xrefs like Season's episodes |
| `FisheyeMediaGallery` | `FisheyeGallery` | An artist/composer gallery, a collection (box set/volume) inside one, or an artist's `Videos` gallery | No — content type `fisheyemediagal`; also the base class of `FisheyeProgram` |

Hierarchy: **Show → Season → Episode** / **Artist → Album → Track**; a Film stands alone
(single-level). Show/Composer as a genuine top-level browsable concept (a computed listing with no
`liberty_content` row of its own, same idea as `food`'s `FoodDay` pattern) is designed but not
built — for now, a show is just a real `FisheyeProgram` gallery holding `FisheyeSeason` members.
**Artist is the one exception** — an artist's own gallery (`music_grid` pagination) has a real
Plex-style page of its own now, see "Music discography" below, rather than plain drill-down.

**Flat single-season shows** — some shows (a one-off documentary registered as a show rather than a
film, e.g. to get real cast/episode metadata) have their episode file(s) sitting directly in the
show folder, no `Season 01/` subfolder at all. `load_program.php` treats this as an implicit
season using the sentinel folder name `'.'` (unambiguous — `scandir()` already skips it as a real
entry); `FisheyeSeason::registerFromDisk()` resolves that sentinel to "season dir == show dir" and
titles the season plainly `"<show> - Season 1"` rather than `"<show> - ."`.

**A show having only one episode registered is not a workaround — it's just what a genuine one-off
looks like.** The one real external constraint is the filename itself: Plex's own scanner expects
an `SxxExx`-style tag to recognize and play TV content at all, so a standalone one-off still needs
one (`S2003E05`, year-as-season is a common real-world convention for this) purely to satisfy
Plex's naming scheme — that's a Plex-compatibility requirement on the file on disk, not an internal
data-model compromise. This package's own Show → Season → Episode model already represents a
single-episode season correctly and doesn't need a separate "plain Videos gallery" alternative for
this case.

**Deleting a show** (`FisheyeProgram::expunge()`, an override — not the shared
`FisheyeGallery::expunge()`, which only ever recurses into sub-*galleries*, never plain gallery
items like a season) cascades: every season is expunged first (which itself cleans up its own
episode xrefs and images via the normal `FisheyeImage`/`LibertyMime` expunge path), then the show's
own gallery/content rows. Scoped to `FisheyeProgram` deliberately, not the shared base class — a
season is never meaningfully linked into more than one show the way a photo can be linked into more
than one gallery, so there's no case here needing the "keep it if it's still in another gallery"
check `FisheyeGallery::expunge()`'s sub-gallery recursion already does.

**Collections** (a franchise, or a show grouping its seasons) don't need a new content type —
`FisheyeGallery::addItem()` takes any `content_id` with no content-type check, and its own
`isInGallery()` guard already checks both directions before inserting, so nesting a gallery inside
another gallery is a safe, anticipated case.

## View/edit page pairs

Each real media content type gets its own `view_X.php`/`edit_X.php` pair, replacing the generic
`view.php`/`edit.php`/`view_image.php`/`edit_image.php` a plain fisheye gallery/photo uses:

- `view_film.php` / `edit_film.php`
- `view_program.php` / `edit_program.php`
- `view_season.php` / `edit_season.php`

**Single-season shows skip the season page entirely.** `view_program.php` checks the show's own
season count; when there's exactly one, it loads that season's episode/image xref data itself
(same shape `view_season.php` uses) and dispatches to `view_program_single_season.tpl` instead of
the normal season-grid template — no click-through to a dummy "Season 1". Layout: show
thumbnail/summary 50/50 on the left, the episode detail panel (swaps per-episode) on the right,
episode grid along the bottom. The real `FisheyeSeason` object still exists underneath (`edit_season.php`
still reachable directly if ever needed) — this is display-level only, not a storage change. The
episode-detail-panel and episode-grid+JS blocks are shared includes (`episode_detail_panels_inc.tpl`,
`episode_grid_inc.tpl`) used by both this template and `view_season.tpl`, not duplicated.

**View pages are pure display** — no `$_REQUEST` action handling, no update-permission checks
beyond what rendering needs. **Edit pages own every mutating action**: title edit via the generic
`store()` call, the generic liberty xref table (`list_xref.tpl`/`add_xref.php`/`edit_xref.php` —
reused as-is, no bespoke per-field markup needed since every item already registers with an
existing generic template), and the Plex reload actions (see below).

**Both `getEditUrl()` and `getDisplayUrl()` need an explicit override on every phantom subclass.**
The generic defaults on fisheye's own base classes point at fisheye's own generic page (`fisheye/
edit.php` for `getEditUrl()`, an `image_id`/`gallery_id`-keyed generic view for `getDisplayUrl()`)
— which is wrong for any of these types and fails in different ways depending on which is missing:
- Missing `getEditUrl()` override: a fatal error the first time anything tries to redirect there
  (the generic gallery `edit.php` calls methods a phantom-gallery subclass doesn't have).
- Missing `getDisplayUrl()` override: no fatal error, just a silently wrong link — gallery-grid
  templates all call this generically, so a member without its own override quietly routes to the
  wrong page (this bit fisheye's own `FisheyeFilm` once — see `getDisplayUrlFromHash()`'s own
  docblock in `fisheye/includes/classes/FisheyeImage.php` for why the fix belongs on the subclass's
  own override, not a base-class guess).

The shared `gallery_breadcrumb_inc.tpl` component (fisheye's own) is **not type-aware** — its
ancestor links are built via a hardcoded pretty-url pattern that always lands on the generic
gallery view, regardless of the target's real content type. A season's own page instead links
directly to its parent via the parent object's own `getDisplayUrl()`, one level only (a season is
always exactly one level below its show, so a full breadcrumb chain isn't needed there).

**When resolving a parent/ancestor object of unknown real type, use `FisheyeGallery::lookup()`
(which routes through `getLibertyObject()`'s normal polymorphic dispatch), never a bare
`new FisheyeGallery(...)`** — the latter is always a plain `FisheyeGallery` instance regardless of
the row's actual registered type, silently defeating any `getDisplayUrl()`/`getEditUrl()` override
the real subclass has.

## Storage roots

Two independent storage roots, both resolved via `liberty/plugins/mime.film.php`:

- `mime_film_get_storage_root()` — the plain root (`fisheye_disk_storage_root` config key), used
  by films and music.
- `mime_film_get_tvshow_storage_root( $pShowTitle )` — TV shows only, split by the show title's
  first letter into two configurable roots (`fisheye_tvshow_storage_root_am` /
  `fisheye_tvshow_storage_root_nz`) — a real filesystem split some deployments use for a large TV
  library, not merely cosmetic.

**Every content class exposes its own `getImageStorageRoot()`** (film: the plain root; season/
program: the TV-specific root, resolved via the show title) — any code that needs to resolve a
storage root for xref file data (image/episode file streaming, the generic xref-file-replace hooks
below) must call this polymorphically on the content object, never hardcode either
`mime_film_get_storage_root()` call directly. The two roots can coincide in a given deployment
(making a hardcoded call look like it works) but diverge in general — this has been a real,
repeated bug source.

## Bulk import (`load_film.php` / `load_program.php`)

Discover-and-pick admin pages, capped (`LOAD_FILM_LIMIT`/`LOAD_PROGRAM_LIMIT`, both 20) — not a
"scan and register everything" tool. Each registration is cheap (a `store()`/gallery-link/Plex
backfill), the one genuinely expensive step (thumbnail generation) is never triggered here, only
lazily per item on first view.

- `load_film.php` — flat: pick a folder under `Films/` (or a real subfolder standing in for a
  collection), pick films from a checkbox list, `$pFetchImages` opt-in (a bulk 20-film import
  paying for N image downloads at once is a real cost worth choosing explicitly).
- `load_program.php` — two levels, matching the real show → season → episode structure: pick an
  unregistered show folder (registers the show, cheap, no images fetched yet — see the halt below),
  then pick season folders under it (each selected season is created, seeded with one real episode
  file, and immediately synced against Plex for its full episode list — no separate "fetch episodes
  later" step, since a season with no episodes at all isn't useful). Handles the flat single-season
  case (no `Season 01/` subfolder) via the `'.'` sentinel described above.

Both pages resolve their own "top level, not a real collection/show" gallery id via
`FisheyeGallery::getTopGalleryId( $pTitle )` (a plain title lookup against `fisheye_gallery`/
`liberty_content`) rather than a hardcoded, install-order-dependent gallery_id constant — the very
first two galleries created on a given install happen to be "Films"/"TV Shows", so a literal `1`/`2`
worked by coincidence but wasn't a safe assumption for another install.

**`FisheyeProgram::registerFromDisk()` halts before fetching metadata/images if there's no Plex
match** (case/spacing mismatches like Plex's own `"Dinnerladies"` vs an on-disk `"Dinner Ladies"`
folder are common, and a folder name genuinely can't hold a colon Plex's own title might have) —
the show record itself still gets created (cheap, and gives the manual-match tools below something
to attach a match to), but no metadata/image fetch runs until a match is actually confirmed,
automatic or manual. `load_program.tpl` surfaces this with a link straight to the show's edit page
to fix it.

**Manual Plex match** (`edit_program.php`, shown whenever `$gContent->hasPlexMatch()` is false) —
`FisheyeProgram::searchPlexShows( $pQuery )` runs a plain `LIKE` search against the local Plex
SQLite db (same one every other Plex lookup in this class already reads directly — no need for
Plex's own HTTP search API); picking a result calls `setPlexMatchOverride( $pMetadataItemId )`,
which stores it as a `plex_match` xref (`xkey` = the Plex `metadata_items.id`) that
`matchPlexShowMetadataItem()` checks first from then on, ahead of the automatic title lookup.
`plex_match` is a purely internal bookkeeping value — never shown through the generic xref grid, no
`liberty_xref_item` config row registered for it, read/written via plain direct SQL rather than the
generic `lookupXrefByItem()`/`loadXrefInfo()` helpers (both require that config row to exist).
Confirming a match immediately runs the metadata/image fetch that was held back by the halt above.

## Xref-based metadata

Standard `liberty_xref_group`/`liberty_xref_item` vocabulary per content type — genre/director/
writer/star (grouped under its own `cast` tab, not lumped in with single-value fields)/
content_rating/duration, plus external-ID link items (`imdb`/`tmdb`/`tvdb` as applicable per type)
using the generic `href` template. All served by fisheye's existing generic xref admin UI — no
bespoke per-field markup needed anywhere in this extension.

**Pages must never hardcode which `x_group` an item lives in.** Use
`FisheyeMediaTrait::liveXrefs()` (a flat pass across every loaded group, same "ignore group name"
spirit as the existing `findByItem()`/`allItems()`) and bucket by item name only. A page that reads
`$xrefInfo->mGroups['metadata']` directly breaks silently the next time an item moves to a
different tab — already happened once with `star`'s move into `cast`. `liveXrefs()` skips liberty's
synthetic `history` group (rows with an `end_date`); liberty's own `LibertyXrefContent::allXrefs()`
includes it on purpose, for the generic grid's History tab, so media pages never call that directly.

**Reloads reconcile, never wipe** (albums so far — `FisheyeAlbum::reconcileXrefItem()`). Each
row is matched by a natural key (a track's file path, a person's id, the item itself for a
single-valued one): unchanged rows are left alone with their `entry_date`, a changed value archives
the old row (into history) and inserts the new one, a row the files no longer mention is archived,
and a hand-edited row (`last_update_date` later than `entry_date`) is never touched. `reconcileXrefItem()` lives in `FisheyeMediaTrait`, shared by every media class. Film's Plex reload uses it
(2026-10-06); Season/Program/featurette reloads still delete-and-rebuild — the same fix is pending there.

**Episode** is a `liberty_xref` row under its season's own `content_id` (not a separate gallery
level) — `xkey_ext` holds the video file path relative to the season's storage root, `data` holds
a JSON blob (title/summary/air_date/director/writer/star/content_rating/duration/a `thumb` image
path), `xorder` is the episode number. `Track` (album/song) is the same shape, one level down from
an album — see "Music discography" below for its own `data` JSON shape (`disc`/`track` fields) and
display template.

**Alternate images** (`image` item, `images` group) — extra poster/backdrop artwork for a film,
album, season, or show, stored as ordinary xref rows rather than a second `LibertyMime` attachment
row (multiple attachments per `content_id` is not supported on this stack). `xkey_ext` is a bare
filename, resolved via the owning content object's own `getExtraImagePath()` — every content type
overrides this to resolve against its own `storage/attachments/<branch>/` (the same home every
other attachment/derived file already uses, always web-writable by construction, unlike the
external media library tree `getImageStorageRoot()` points at); `xorder` gives display order.
Rendered on the view pages via the shared, collapsible `images_grid_inc.tpl` (starts closed) — a stopgap
presentation layer, expected to eventually be replaced by real cast/crew imagery once that data
exists.

**Extra images are this package's feature, end to end** - fisheye itself has none of it:

- **Methods** on `FisheyeMediaTrait` (so every media class has them): `getExtraImagePath()` (where
  a content object's extra images live - each type overrides it), `supportsAddImage()` (true when
  that path resolves), `getAddImageUrl()`, `addImageXrefFile()` (store an upload as a new `image`
  row) and `canGrabVideoFrame()` (false by default; Season/Program switch it on).
- **Pages**: `view_extra_image.php` streams one `image` row's file, or an `episode`/`featurette`
  row's thumbnail, by `xref_id` only, behind the owning content's own view permission;
  `add_image_xref.php` is the upload page the view pages' own **Add Image** links use.
- **Templates** in `templates/xref/`: `view_images_group.tpl` (the Images tab - liberty's generic
  table plus a **Grab Thumbnail from Video** action), `add_images_group.tpl` (the tab's **Add**
  goes through liberty's `add_xref.php`, which picks this one-step upload form up),
  `view_image_item.tpl`/`edit_image_item.tpl` (the picture itself, **Replace Image**, **Set as
  Thumbnail** - handled by liberty's `edit_xref.php` calling the content type's
  `promoteImageToThumbnail()`), and `add_image_item.tpl` (used by `add_image_xref.php`).

**They have to live here.** Liberty resolves a content type's xref group/item templates only in its
own package (`handler_package` - `fisheyemedia` for every media type), so templates left in fisheye
are silently skipped and the tab falls back to the plain generic table.

**The group override only fires when `liberty_xref_group.template = 'images'` for the `images`
x_group row on each media content type** - a per-site DB value (the same table the Xref Groups
admin page writes directly), not something schema/install files set, so a fresh install or another
server needs it applied by hand:
```sql
UPDATE liberty_xref_group SET template='images'
WHERE x_group='images' AND content_type_guid IN ('fisheyefilm','fisheyeseason','fisheyeprogram','fisheyealbum');
```
**Templates here can't call a bare PHP function inside `{if}`** (`{if method_exists(...)}` fails as
"unknown modifier" on this Smarty setup) — only a real method call on an object works. Capability
checks (`$gContent->supportsAddImage()`, `$gContent->canGrabVideoFrame()`) are real methods for
exactly this reason, not a `method_exists()` call inlined into the template.

## Music discography (Artist/Album/Track)

### Folder rules

The music loaders read the shape of the folders under `Music/`, not their names:

- **Album** - a folder with track files directly in it. A multi-disc album keeps all its tracks
  in the one folder with `d-tt` numbering (`1-01 …`, `2-01 …`); an album never contains CD1/CD2
  subfolders. The only other subfolder an album is expected to hold is `Artwork/` (scans etc.).
- **Container** - a folder with no tracks of its own that holds albums or other containers
  (`FisheyeAlbum::isBoxSetFolder()`, looking up to two container levels deep).

What a container *is* depends on where it sits (`isGroupFolder()`):

- directly inside an artist/composer folder it is a **group** - one strip of the artist page,
  titled with the folder's own name as written (`Studio`, `Live`, `Compilation`, `Baroque`,
  `Bach 2000`...). A group gets no gallery of its own: each album inside it is linked straight
  into the artist's gallery and records the group name in its own `category` xref
  (`item='category'`, `xkey_ext` = folder name).
- inside a group it is a **collection** - a box set or a volume of one, created as its own nested
  `FisheyeMediaGallery` inside the artist's gallery (`FisheyeAlbum::createSubGallery()`, via
  `FisheyeMediaGallery::findOrCreateNestedGallery()`); its albums are loaded from its own page.

`FisheyeMediaGallery::resolveMusicFolder()` finds any music gallery's folder from that shape:
`Music/<title>/` (artist), `Music/<parent>/<title>/` (collection directly under its artist), or
`Music/<parent>/<group>/<title>/` (collection inside a group). `FisheyeAlbum::getImageStorageRoot()`
- the folder `play_track.php`, cover art and Reload Tracks all read from - resolves through its
parent gallery's folder first (so an album inside a collection inside a group is found), then its
own `category` xref.

### Artist page strips

The `music_grid` layout renders an artist/composer gallery as Plex-style strips rather than a
paginated grid (`gallery_views/music_grid/fisheye_music_grid_inc.tpl`,
`FisheyeMediaGallery::getCategorizedItems()`), mirroring the folder: the albums sitting directly in
the artist folder first as an unlabelled strip, then one strip per group (familiar names - Studio,
Live, Compilation, Remaster, Single, Soundtrack, Tribute - in that order, any other names after them
in natural order), then a **Videos** strip listing the artist's videos themselves. A collection is a
tile in its group's strip. Every item is loaded in one pass: `FisheyeMediaGallery::prepDisplayList()`
(fisheye's generic display-list hook) asks for the whole gallery rather than the first grid page.
The top-level `Music` pool itself stays a plain paginated grid of artist galleries.

### Loading, one folder at a time

1. **`load_music.php`** lists artist/composer folders under `Music/` with no gallery yet (20 at a
   time), each with a **Process** button. Process creates (or reuses) that folder's gallery and goes
   straight to its next step: the first per-artist tool another package registers through the
   `music_artist_tools` service - contactwiki's people pass - or `load_album.php` when there is none.
2. The **people pass** (contactwiki's `load_wiki_people.php`) creates the contacts for everyone
   credited across the artist's folders, then hands on to `load_album.php` - see contactwiki's own
   DEVELOPER.md.
3. **`load_album.php`** opens with a summary of the whole folder - album folders loaded/still to
   load, and collections done/still to do - and, when the artist has more than one strip, a
   **Process: Everything · Top level · Studio (n) · …** row: picking one narrows the list and the
   counts to that strip (kept across submits; finished strips drop out). Albums are ticked and
   loaded 10 per submit. A collection instead gets its own **Process** button, which creates its
   gallery and opens that collection's own `load_album.php` one level down, and a batch that
   finishes the collection returns to the parent with the strip already picked. The page title is
   a breadcrumb trail: **Music** (back to `load_music.php`, for the next folder) › the parent
   artist's `load_album.php` with the strip picked (a collection's page only) › the gallery itself. `FisheyeMediaGallery::isFolderLoaded()` decides what
   still counts as to do: an album once an album of that title exists, a collection only once its
   gallery exists *and* every album inside it is loaded.

The artist gallery's own **Load Album**/**Load Videos** icons (`music_gallery_icons_inc.tpl`) only
show while `hasUnloadedAlbumCandidates()`/`hasUnloadedVideoCandidates()` find something still to
load - cheap short-circuit versions of the same scans.

### Tags, credits and contacts

Track tags are read with getID3 (`FisheyeAlbum::readTrackTags()`, util's bundled copy). A tag
identical across every track is promoted to an album-level xref (`FISHEYEALBUM_COMMON_TAG_MAP`/
`FISHEYEALBUM_COMMON_TAG_ALTERNATES`: genre, catalogue number, barcode, MusicBrainz ids, ASIN...);
anything that varies stays in each track's own `data`. `FISHEYEALBUM_IGNORED_TAG_KEYS` drops noise
outright: ReplayGain values, ripper comments, track/disc totals, and rip bookkeeping (`RIPDATE`,
`RIPPINGTOOL`, `ENCODER`, `ENCODEDBY`, `SOURCE`).

**Credits** (`artist`/`composer`/`conductor`/`orchestra`/`performer`, `FISHEYEALBUM_CREDIT_ITEMS`)
are one row per person, built from the shared tags (`buildCredits()`): album-artist ids and names,
COMPOSER/CONDUCTOR where present. A credited person with a contact gets their job from that
contact's own type tags, read through the generic `credit_role_map` service (contactwiki maps its
`WPxx`/`WBxx` codes - composer, conductor, orchestra, performer - so this package never names
them); anyone else stays `artist`. Each row: `xref` = the contact's `content_id`, `xkey` = its
Wikidata Q-id (or Discogs artist id when it has no Q-id), `xkey_ext` = the name, `data` =
`{mbid, source}`. A credit with no contact yet keeps its MusicBrainz id and links there instead.

**Tracks** are `track` xref rows on the album (`xkey_ext` = filename relative to the album folder,
`xorder` = position, `data` = title/track/disc/duration plus any per-track tags). The track row's own
`xref`/`xkey` carry its first credited artist; **each further artist** on a several-artist track (a
duet, a "feat.") gets a `track_artist` row - same xorder and file, `xref` = that artist's contact,
`data` = `{mbid, name}` - so every artist's contact leads back to the whole album, not just to the
tracks filed under their name. The `track_artist` item declares liberty's item-data
`{"fields":[…], "follows":"track"}`, which places each row directly under its track in the Tracks
grid. `view_album.php` names and links each artist on such a track separately, and groups the
album credits by job above the track list.

**Reloads reconcile, never wipe** (`reconcileXrefItem()`): rows are matched by a natural key (a
track's file; a track artist's file + MusicBrainz id; a credit's person), unchanged rows are left
alone, a changed value archives the old row into history and inserts the new one, rows the files
no longer mention are archived, and a hand-edited row is never touched.

**Discogs** - **Fetch Discogs Link** on `edit_album.php` follows the album's MusicBrainz release to
its Discogs release. MusicBrainz asks clients to identify themselves: set
`fisheye_musicbrainz_contact` on this package's admin settings page.

Each track's `data` has a `track` field, and a `disc` field only when the album really is
multi-disc. `templates/xref/fisheyealbum/view_json-list_item.tpl` shows `Disc-Track` (or bare
`Track`) in the grid's first column; the Tracks tab needs `liberty_xref_item.template='json-list'`
for the `track` item (a per-site value set by the site's xref scheme). `view_album.php`'s public
track list groups by disc, showing each disc's own subtitle (`TSST`/`DISCSUBTITLE`) after its
heading when present.

### Videos

A concert or music video in an artist's `Videos/` folder (`load_video.php`) registers as a
`FisheyeFilm` linked into a nested `Videos` gallery (`FISHEYEMEDIA_VIDEOS_GALLERY_TITLE`) inside the
artist's gallery, film-grid layout. Plex metadata is fetched when Plex knows the file, but isn't
required. The videos themselves appear as the last strip of the artist page. A video's own folder with a
`Featurettes/` subfolder is scanned one level down (only the video itself is a candidate); its featurettes
attach through `registerFeaturettesFromDisk()` as for any film.

No Plex match: `reloadPlexMetadata()` falls back to `reloadTvdbMetadata()`, and `reloadPlexImages()` to
`fetchTvdbPoster()` before its frame grab. `FisheyeTvdb::findMovie()` searches TheTVDB's movies by title and
accepts only an exact match after normalising (`&` = `and`, `The` dropped, trailing `(year)` ignored; the year is
never compared). A match fills an empty description (`liberty_content.data`, never over an existing one) and,
when the film has no stored image, stores the poster as an `image` row and the thumbnail. No `tvdb` xref is
written: that item is defined for programs, not films. `reloadTvdbMetadata()` ends with `load()`: the edit
page renders from the object after a reload, and a stale Description box blanks the new text on Save.

## Fisheye menu

fisheye's menu includes every template registered under the generic `fisheye_menu_tpl` service;
this package registers `fisheye_menu_inc.tpl` - **Films**, **Music**, **TV Shows** and **Library**
jumps. Each goes through `library.php?root=<title>`, which finds the top-level gallery of that title
(`FisheyeGallery::getTopGalleryId()` - gallery ids differ per site) and redirects to it.

## Real thumbnail attachments (Season/Program)

A season or show has no file of its own, but both `FisheyeImage` and `FisheyeGallery` descend from
`LibertyMime`, so both have an unused attachment slot — a real image can be stored there to get
proper generated thumbnails through the standard machinery, rather than a xref-based reference
(which can't select a size and never gets a real generated thumbnail).

Two real gotchas here, both fisheye-base-class-specific (see fisheye's own `MANUAL.md` for the
general version of this note):
- **`FisheyeGallery::load()`/`store()` shortcut straight to `LibertyContent`'s own versions**,
  never touching attachment data at all. Any code on a gallery-based phantom subclass that needs
  its own attachment must call `\Bitweaver\Liberty\LibertyMime::load()`/`::store()` explicitly
  (class-scoped, not `parent::`) rather than relying on `$this->load()`/`$this->store()`.
- **`FisheyeGallery::getThumbnailImage()`'s own recursion treats any member that `is_a()` a
  `FisheyeGallery` as "just another gallery to bubble through"** — a gallery-based phantom
  subclass that has its own real thumbnail attachment must override `getThumbnailImage()` to
  short-circuit and return itself once it has that data, or a parent gallery's own thumbnail
  lookup will bubble straight past it into one of its members instead. `FisheyeProgram` does this.

A generic `promoteImageToThumbnail( $pRelativePath )` hook lets an already-downloaded alternate
image be promoted into the real thumbnail slot later ("change the auto-pick"); each content class
implements this appropriately for its own storage shape (a film reuses its poster-sidecar
convention since its one attachment slot is already the video file itself; season/program swap the
attachment directly).

## Plex integration

Plex is a bootstrap/backfill **source**, not a runtime dependency — every reload action below
copies data (text fields, artwork files) into this package's own storage (`liberty_xref`/
`liberty_content`/a real attachment, per the sections above) rather than reading from Plex live at
display time. The intent is that Plex is switched off entirely once real local metadata/artwork
exists for everything it's fed — nothing here reads from Plex outside these explicit, one-off
reload actions.

Config keys (this package's own admin settings page, `admin/admin_fisheyemedia_settings.php`):
- `fisheye_plex_db_path` — Plex's own library SQLite database. World-readable by default, no
  permission workaround needed for text metadata.
- `fisheye_plex_token` — needed for anything going through Plex's local HTTP API (artwork
  endpoints, external-ID guids) — lives in Plex's own `Preferences.xml`, which is *not*
  world-readable, so this has to be copied in by hand once.

Each content class matches itself against Plex's `metadata_items` table:
- Film — by the real absolute file path (`realpath()` against the storage root, since Plex's own
  `media_parts.file` doesn't know about any symlink the storage root itself might be).
- Season — no file of its own, so matched via one of its own episode xref rows' file path, walking
  Plex's `metadata_items.parent_id` from episode → season.
- Show — matched by exact title against Plex's own show-level (`metadata_type=2`) records.

Plex's `metadata_items.metadata_type`: `1`=movie, `2`=show, `3`=season, `4`=episode. Its
`tags`/`taggings` `tag_type`: `1`=genre, `4`=director, `5`=writer, `6`=actor/star (not documented
anywhere by Plex itself, confirmed empirically). **Genre never exists below show level** in Plex's
own data model — a season-level record carries no genre/director/writer/star/rating/duration at
all; that data only exists one level down, per-episode.

Three separate, idempotent reload actions per edit page (kept deliberately separate — different
weight/frequency, not one action doing everything):
- **Reload Metadata** — text fields + external-ID guids. A **film** reconciles (see the reconcile
  paragraph above): genre/director/writer/star are keyed by name, the whole cast is kept (no cap, a
  person Plex lists twice is stored once), a credit's contact link (`xref`/`xkey`) survives a reload
  or a reorder (`$pKeepLinks`), hand-edited rows are left alone. A **program** still deletes every xref
  row it's about to write before re-inserting (rebuild-not-diff) and caps `star` at 5.
- **Reload Images** — alternate poster/backdrop artwork from Plex's `/posters`/`/arts` local API
  endpoints (TMDB-backed, `w342`/`w780` presets re-resized down to a 400px bounding box via the
  shared resize helper below). Idempotent **per type** (poster vs. art) — a type only re-fetches
  if every existing row of that type has first been deleted, so tidying one type down to empty
  doesn't block ever re-fetching it without also wiping the other type. Also auto-attaches Plex's
  own currently-`selected="1"` poster as the real thumbnail attachment the first time it runs
  (checked via an empty attachment slot, so a later manual override is never clobbered). **Season
  only**: if Plex genuinely has zero photos (no match, no `fisheye_plex_token` configured, or a
  real match with no artwork at all — not uncommon for a barebones single-episode entry), falls
  back to grabbing a video frame — see below.
- **Load Episodes** (season only) — pulls the season's full episode list from Plex, including each
  episode's own text metadata and its own Plex-generated screenshot thumbnail. **No Plex match at
  all** (a manually-curated show Plex/TVDB has never heard of): falls back to registering every
  real episode file already in the season's folder directly, parsing the `SnnEnn`/title out of the
  `Show - SnnEnn - Title.ext` filename convention, with each episode's thumbnail sourced from a
  local video frame grab (see below) instead of Plex's API. Reachable without visiting this page
  at all whenever a season's on-disk file count exceeds what's registered — `load_program.php`
  (already linked from the show page's own icon bar) detects the mismatch and offers a one-click
  reload there directly, since most shows here are single-season and never need this page for
  anything else.

## Video frame-grab fallback

`\Bitweaver\Liberty\mime_film_grab_video_frame( $pSourceFile, $pDestJpegPath, $pSeekSeconds=60 )`
(`liberty/plugins/mime.film.php`) — ffmpegthumbnailer first, falling back to a plain `ffmpeg` seek-
and-grab. Originally built for a plain film's own attachment thumbnail
(`mime_film_get_thumbnail_url()`), factored out so content types with no attachment of their own
can call it directly against a video file.

`FisheyeMediaTrait::grabVideoFrameIntoImageXref( $pVideoFile )` — the shared "grab a frame from
this video and store it as a new `image` xref on this content object" engine (resize, next-
`xorder`, `storeXref()`). Two callers, both public and exposed as an on-demand "Grab Thumbnail from
Video" link on the Images tab (`$gContent->canGrabVideoFrame()` gates it — see above) as well as
internally by Reload Images' own automatic fallback:
- `FisheyeSeason::grabVideoFrameImage()` — grabs from its own seed episode file.
- `FisheyeProgram::grabVideoFrameImage()` — a show has no video of its own, so walks its seasons
  (`loadImages()`) for the first one with a usable episode file.

A manual click always grabs a fresh one (no "already has an image" check — a deliberate "add one
more", same as uploading via Add Image); the automatic fallback inside Reload Images checks first
and is a no-op once a real `image` xref already exists.

## Generic xref-file hooks (`liberty/edit_xref.php`)

The shared xref controller knows nothing about this package specifically — three
`method_exists()`-gated hooks let a content class handle its own file lifecycle for an xref row
that references a file:
- `replaceXrefFile( $pItem, $pXkeyExt, $pTmpPath )` — an uploaded file replaces what an xref row
  already references, in place (the row's own `xkey_ext` never changes). **Refuses when
  `$pXkeyExt` is empty** — correct for its actual job, but means a row with no file yet (e.g. one
  created via the old generic add-then-edit flow, before Add Image existed) can never be fixed
  through this route; use Add Image to create a fresh row instead of trying to "edit" a blank one.
- `deleteXrefFile( $pItem, $pXkeyExt )` — cleans up the physical file on a real hard-delete
  (`expunge=3`) of the row, distinguished from an Archive (soft-delete via `update` permission).
- `promoteImageToThumbnail( $pRelativePath )` — see above.

Each content class implements these against its own image storage location (`getExtraImagePath()`)
and its own understanding of which `item` values apply — the controller just calls them
generically if they exist.

**`FisheyeMediaTrait::addImageXrefFile( $pTmpPath, $pOriginalName )` is a related but separate
mechanism** — not one of `edit_xref.php`'s three hooks (it *creates* a new row rather than acting
on an existing one), called instead from this package's `add_image_xref.php`, the page the
view pages' own Add Image links go to (the Images tab's own Add uses the same method through liberty's
`add_xref.php`). Resolves its destination via `getExtraImagePath('')` (returns empty for a content
type with no image storage location), and by `$gContent->supportsAddImage()` for the
template-visible check (see above).

## Video playback

A film's own video file is a real `LibertyMime` attachment, played via fisheye's standard
`liberty/mime/video/player.tpl` (`<video>` tag fed `media_url`/`source_url`/`mime_type`/
`download_url`). An episode's own video file is **not** an attachment — it's a raw xref
`xkey_ext` path — so it has no equivalent serving route by default. `play_episode.php` fills this
gap: an `xref_id`-only, no-path-from-user-input streaming endpoint with real single-range HTTP
Range support (needed for a `<video>` element's own seek bar; without it, a large file often won't
even start playing in some browsers).

Deliberately a plain link rather than an inline `<video>` tag on any page listing episodes — a
real media library commonly mixes containers Chrome/Firefox play natively (`.mp4`) with ones they
don't reliably support inline (`.mkv`). A `<video src>` pointed at an unsupported container fails
silently with no visible error; a plain link lets the browser or OS decide (inline playback if it
can, an external player or a download prompt otherwise).

## Known limitations / not yet built

- Show/Composer as a genuine top-level browsable type (a computed listing with no content row of
  its own) - not built; a show is a real gallery, browsed by drilling down. Artist got its own real
  page instead (the strip layout above).
- Whole-library unattended import - every loader is discover-and-pick, a batch at a time.
- Season-level Plex metadata reload - deliberately not built; Plex has nothing at that level.
- Season/Program/featurette reloads still delete-and-rebuild their xrefs rather than reconciling the
  way albums and films do.
- An album with a video disc - the videos would become a film gallery linked to the album, the way
  an artist's `Videos/` already works; not built.
- Discogs as an image source - the `discogs` item is only an external link today.
- Film/TV cast and crew are text credits unless linked: `FisheyeFilm::surveyCredits()`/`linkCreditRows()` back
  contactwiki's film people pass (xref=contact, xkey=Q-id); the film page links a linked name. Programs/episodes
  are not linked yet (program reload still delete-and-rebuild).

## Credits: season directories and the shared survey/link class (2026-10-06)

- **Episode titles reach search through the season.** An episode has no `liberty_content` row, so its title is indexed only via `FisheyeSeason::getExtraIndexWords()`. A season is stored before its episodes are registered, so `reloadPlexEpisodes()` is a thin wrapper: `loadEpisodeRows()` does the work, then `refreshSearchIndex()` drops the stale `index_data` and calls `refresh_index()`. Every route that registers episodes (first load of a season, the show page's reload, the season edit page) goes through it.
- **Season reload never wipes.** `FisheyeSeason::reloadPlexEpisodes()` (Plex) and
  `registerEpisodesFromFilesystem()` (no Plex match) collect the wanted episode rows and reconcile them once
  (`reconcileXrefItem( 'episode', ..., 'xkey_ext' )`, keyed by the episode file path): unchanged rows keep their
  history, a changed packet archives the old row and inserts the new, a hand edit is kept, an episode that has gone
  is archived. The per-episode `star` list is no longer capped at 5.
- **Which cast get a season row (rule B, 2026-10-06):** a person is promoted from the episode JSON to a season `star` row
  only with a real presence in the season - in at least `fisheyemedia_credit_min_episodes` (default 2) of its episodes, or among
  the first `fisheyemedia_credit_billed_top` (default 6) names of any episode's cast list (Plex lists the cast in billing order;
  this keeps the leads of a one-episode season) - or if already linked to a contact. Directors and writers are always
  promoted (each usually works one episode). A one-episode guest stays in that episode's own JSON/cast panel only. Both
  settings are on Media Library Settings. NCIS Season 1: 252 star rows -> 26; A Touch of Frost 995 rows -> ~344. Dropped rows
  are archived (history kept), restored by lowering a setting and Build/reload.
- **Data-only episode reload** - `FisheyeSeason::reloadPlexEpisodes( true )` (what contactwiki's TV people page uses): refreshes
  the Plex text/tags/rating of episodes already registered but keeps their stored thumbnail, resolution and audio, fetches nothing
  from Plex over HTTP and runs no ffprobe/frame grab, so a thumbnail replaced by hand is never overwritten and a reload is a
  database read (NCIS, 24 seasons / 548 episodes: 2.9 s). A new episode takes the full path. The season page's "Load Episodes"
  and load_program.php's season reload both use it now; only `registerFromDisk()` (a brand-new season) calls the plain
  `reloadPlexEpisodes()`, which downloads every thumbnail. Artwork is Reload Images' job.
- **Credit names link to their contacts on every display page** - the season page's and the single-season show page's episode panels, the show page's
  director/starring/writer lines, and the film page. Names are plain text (an episode's JSON carries no contact id), so `FisheyeCredits::urlsForNames()` resolves
  a page's names in one lookup to the contact each name is linked to on ANY credit row (`linkedContactsByName()`: film, program or season), which also links a
  guest who was never promoted to a season row; the page assigns `creditUrls` (name => `index.php?content_id=`) and `templates/credit_names_inc.tpl` prints a list
  (names=..., optional limit=N for "and M more"). Same name = same person, the assumption the people tools make. A name with no link stays plain text.
- **Show page credits (roll-up)** - `FisheyeCredits::programRollup()` rolls a show's season directories up to show level (distinct people per role with total
  episodes and seasons, most episodes first, each linked to the contact on its season rows); `view_program.tpl`/`view_program_single_season.tpl` show the lead names
  (10 directors / 12 cast / 10 writers) and the rest behind an "and N more" link (`credit_rollup_inc.tpl`), the hover giving episodes and seasons. A show whose
  directories are not built yet keeps the Plex show-level lines. A show's *creator* is not a separate role in our data (Plex credits them as a writer on episodes).
- **"Created by"** - a show's creators are `creator` rows on the program itself (xkey_ext = the name, linked like any credit; item defined for `fisheyeprogram` in the site scheme, template `credit`).
  They come from TMDb's `created_by`, which is not in a show's credits, and are written by contactwiki's TV people page when it reloads the show (first batch): `reconcileXrefItem( 'creator', ... )`
  with keep-links, linked on the spot to a contact the name is already linked to anywhere. `FisheyeCredits::programCreators()` reads them; the show templates print "Created by:" above Directors. They
  are in `FisheyeCredits::ALL_ITEMS` (survey, link, name lookup) but not `ITEMS` (the season directory loops over that, and a season has no creator). The item definition needs an Apply on each site
  to show in the edit tabs; the page reads the rows directly.
- **Credits directory** - `FisheyeSeason::deriveCreditDirectory()`, run at the end of both rebuilds (and from
  contactwiki's "Build credit directories"): episodes are xref rows, not content items, so the season is the lowest
  content that can carry a person's `xref`. One `director`/`writer`/`star` row per person per role: `xkey_ext` = the
  name, `data` = `{"episodes":[1,2,5]}` (numbers from the `SnnEnn` in the episode path, every number of a double
  episode, else the position). Derived from the live episode rows (the episode JSON stays the source), reconciled with
  keep-links, ordered by episodes then first appearance. A name already linked to a contact anywhere (film, program,
  season) has that link carried onto the new row (`FisheyeCredits::linkedContactsByName()`).
- **`FisheyeCredits`** - `survey()` (distinct people across film/program/season credit rows, optionally limited to given
  content ids), `linkRows()` (xref = contact, xkey = Q-id, only unlinked live rows; **keeps the row's
  `last_update_date`**, so linking is not a hand edit and a later reload still updates episode lists), `seasonIdsForProgram()`,
  `tmdbIdFor()`, `programOverview()`. `FisheyeFilm::surveyCredits()/linkCreditRows()` are thin wrappers.

## Renaming a show's folder: `relocate_show.php`

When a show's folder on disk is renamed (e.g. `Doctor Who` → `Doctor Who (1963)`), every episode/featurette
row's `xkey_ext` still points at the old path. `FisheyeProgram::relocateFolder( $old, $new, $apply )` previews,
then rewrites the prefix in place (keeping `last_update_date`, so reconcile does not treat the rows as hand-edited),
only for rows whose new file exists, and renames the program and season titles to match. It refuses if another
program already has the new title. Admin page: `relocate_show.php?content_id=<program>` (`p_fisheye_admin`).

`FisheyeSeason::matchPlexSeasonMetadataItem()` finds the season's Plex match from its episode rows. The TV root is
shared by every show, so it prefers rows in the show's own folder, and when only another show's rows remain it
anchors on a file in the season's own folder on disk. `reloadPlexEpisodes()` skips Plex files outside the matched
show folder. Without this, a stray foreign row made a reload archive the season's real episodes.

## Narrator credits (films and seasons)

`FisheyeCredits::plexCredits()` reads a Plex item's director/writer/actor taggings and also returns `narrator`: an actor tagging whose
role text matches "narrat" ("Narrator", "Narrator (voice)", "Self - Narrator"), unless it says trailer/promo/teaser. A narrator stays in
the cast as well (Plex lists them there, and in fiction "Narrator" can be a character who is really a star - Fight Club), so the
`narrator` row is additive. `narrator` is in `FisheyeCredits::ITEMS`: films reconcile it on Reload Metadata and the bulk film cast
reload, episodes carry it in their data, a season's credit directory gets one narrator row per person with episode numbers (never
filtered by the min-episodes rule, like directors/writers), and the show page rolls it up. It is not subject to the billing depth.
The item definitions (film and season, group `metadata`, template `credit`) live in the site's media scheme file `media.php` -
Apply it on each site before reloading.

## Character (role) text on cast rows

`FisheyeCredits::plexCredits()` also returns `roles`: each actor's role text from Plex's tagging (`taggings.text`, present on 99% of cast),
by name. A film's `star` rows carry it as `data.role`; an episode's data packet carries the map as `roles`; a season's `star` directory row
carries the distinct characters that person played in the season as `data.roles` (first appearance order, at most 8). It is displayed as
"Name as Character" (`credit_names_inc.tpl`, the film Starring line, episode panels) and by the generic credit row template on the cast tab.
A later enrichment can add the Wikidata character item (cast statement qualifier P453) beside the text; nothing here depends on it.

## Correcting a film's file path (edit_film.php)
When a film's file is renamed or moved on disk, its stored path (`liberty_files.file_name`, relative to the storage root, e.g. `Films/Name (Year).mp4`)
no longer matches. The edit page has a **File** field (shown with a warning when nothing is at the stored path); saving a changed value calls
`FisheyeFilm::relocateFile()`, which refuses a path that is empty, contains `..`, is not a real file under the storage root, or already belongs to
another film, and otherwise updates the stored path only (title, credits and the rest are untouched). `getStoredFilePath()` reads the stored path.

**A film's folder** is its collection: the folder under `Films/` its file sits in (`getFileLayout()` reads the stored path; the four layouts are a bare `Films/Name.mp4`, `Films/Coll/Name.mp4`,
a film in a folder of its own for its extras `Films/Name/Name.mp4` with `Name/Featurettes/`, and that folder inside a collection; a folder is a film's own when it is named for the file). The collection
gallery named for the folder is the film's home gallery (`getHomeGalleryId()`); any other gallery that lists the film (Documentaries for a music film) is a cross-listing and is changed only by
`addToCollection()` / `removeFromCollection()`, never by a move. The edit page's Collections tab has a Folder section (**Move to folder**, an existing collection or a new name) and an Also listed in section.
`planFileMove( $folder )` works out and checks a move, changing nothing: a lone file moves with the poster and subtitle files that share its name (`Name-poster.jpg`, `Name.srt`, `Name.en.srt`, `.nfo` ...),
a film's own folder moves whole; the folder name may not hold a slash or control character or start with a dot; anything already at the target, or another film's path, is refused; the web server must be
able to write the folders involved. `moveFileTo( $plan )` checks again, makes the folder, renames, calls `relocateFile()` and, for a film with extras, `registerFeaturettesFromDisk()` again so the
featurette paths follow; if any step fails what was moved is put back and a folder just made is removed. `setHomeGallery( $new, $old )` then lists the film in the new home gallery and takes it out of the old one only.
The page shows the plan and moves nothing until Yes. Only the disk of the machine serving the request is changed. The config entry `fisheyemedia_film_copy_roots` (admin settings, "Films: other copies")
lists other places that hold a copy of the Films folder, as folders that contain `Films/` (spaces or commas between); after a move the page names the copies there that still have the old path, and never
touches them.


## Books and the book pictures folder

### The book record
`FisheyeBook` (`content_type_guid = 'fisheyebook'`, extends `FisheyeMediaImage`) is the **work** (its `content_id` is the key). The ISBN is an optional identifier, not the key: a book carries
one `isbn` row per edition (print, ebook, audiobook, reprint), and an ISBN never selects a record on its own. Like an album it has no attachment of its own; everything is `liberty_xref`
rows written through `reconcileXrefItem()` so a re-run never wipes hand edits or contact links. The
vocabulary is the `fisheyebook` group/items of the site's media xref scheme (apply it from the liberty
**Local Scheme** page; a database restore removes it, and a store of an item the scheme does not define is
refused).

| Constant | Items |
|---|---|
| `FISHEYEBOOK_TEXT_ITEMS` | `format`, `edition`, `published`, `pages`, `language`, `copies`, `paid`, `imprint` |
| `FISHEYEBOOK_LIST_ITEMS` | `category`, `subject`, `note` (repeatable) |
| `FISHEYEBOOK_CREDIT_ITEMS` | `author`, `editor`, `illustrator`, `translator`, `narrator` (name in `xkey_ext`, contact in `xref`) |
| `FISHEYEBOOK_EXTERNAL_ITEMS` | `ol_edition`, `ol_work`, `wikidata_work`, `google_books`, `isfdb`, `gutenberg` |

`isbn` is a **multiple** item (`multiple => 1` in the local scheme; apply it from the Local Scheme page): one row per
edition, `xkey` = ISBN-13, `xkey_ext` = ISBN-10, `data`/`edit` = an optional note, `xorder` = preference, the print edition
first. Its row templates are `templates/xref/fisheyebook/view_isbn_item.tpl`, `edit_isbn_item.tpl` and, for the generic Add page,
`edit_isbn_fields.tpl` (ISBN and Note fields). **Every manual save goes through `FisheyeBook::storeXref()`**, which takes the first
valid ISBN found in `isbn`, `xkey` or `xkey_ext` (ISBN-10 or -13, hyphens allowed), stores 13 in `xkey` and 10 in `xkey_ext`, turns any
other words into the note, and refuses a number that fails its check digit or is already on a live row of the book.
`FisheyeBook::isbnNumbers( $max = 12 )` returns every 13 and 10 ordered by `xorder`; the look-ups (Open Library, Google) try each in turn.
Shops only know the print number, so the bookshop links on Details come from the rows in that order. `reloadFromOpenLibrary()` reads
`xkey` and `xkey_ext`. `LibertyXrefType::getAvailableItems()` offers an item for adding again when its `multiple` is above zero.
The additive rule applies everywhere: `reconcileBookXrefs` and the tagger keep held rows and add new editions, so a hand-set number
is never removed (a number corrected in a catalogue leaves the old one until it is deleted by hand).

### Matching a catalogue row to a book
`FisheyeCatalogueMerge::plan()` matches in this order: (1) work ids (`wikidata_work`, `gutenberg`, `ol_work`, through
`FisheyeBookCatalogue::workIds()`); (2) title, narrowed by author when both sides name authors, only when exactly one book fits;
(3) any ISBN held on the book. A sheet that names one of the book's editions is compared against that edition, not the first.

### ISBNs read from archive files
`FisheyeArchiveIsbn` reads the ISBNs a PDF or epub names, at load time and as a repair pass (`archive_isbn.php`). `textIsbns( $text, &$unsure )`
splits the text into pages, treats a page with four or more numbers (most unlabelled) as an advert page and ignores it unless
nothing else names one, ranks each number by its label (print, then unlabelled, then digital) and takes the numbers on the best-ranked page.
Epubs read the OPF metadata first (`FisheyeBookCatalogue::epubIsbns()`), page text only when the OPF has none. `tagFile()` writes one
`isbn` row per edition and a mark on the attachment (`extdoc_isbn`): `<isbn13>+` all editions stored, `-` none found, `?` doubtful (all
numbers on advert pages, or several unlabelled) and left for a person, `=` the book already had numbers (hand-set, untouched). Earlier
marks (bare 13 digits, `*`, `~`) are read as unread and retried.

`event_time` carries the
published date for calendar sorting; the `published` item keeps its precision. Series are galleries
(`FisheyeSeries`), not xrefs.

### Loaders
`FisheyeBookCatalogue` reads the sheet; `FisheyeBookLoader::loadGroup()` is the press logic shared by
`load_authors.php` and `load_books.php`; `FisheyeBookCredits` resolves credit names to contacts
(`authorContactFor()`) and links them. `lockPress()` serialises a press so a repeated POST cannot create
duplicate contacts.

**Credit linking must name the book items.** `FisheyeCredits::linkRows()` defaults to the film/TV items
(director, writer, star, ...); book credits are linked with `FisheyeBookCredits::linkBookRows()`, which passes
`FISHEYEBOOK_CREDIT_ITEMS` and the `fisheyebook` content type. `link_book_credits.php` repairs credits that
were loaded before a contact existed.

A contact id from a credit may belong to an individual or an organisation; load it with
`FisheyeBookCredits::loadContact()`, not by constructing one class directly.

### Adding by ISBN
`add_books.php` is two steps over the loader, with no catalogue sheet. `FisheyeBookCatalogue::rowFromIsbn()` reads an
Open Library edition (authors from the edition, else its work) into a `registerFromRow()` row; nothing is written.
`FisheyeBookLoader::filingFor()` reports, per row, the filing it would get (author gallery exists / earned by this
batch plus `FisheyeBookCredits::booksOfAuthor()` / Category gallery); `addRows()` groups rows by that, runs
`loadGroup()` for each, then `FisheyeBookCredits::fileBooksOfAuthor()` brings the author's loaded books into a new
gallery and `leaveCategoryGalleries()` removes a book from the galleries under the top-level Library gallery named for
one of its own Category values, but only once it is in an author gallery or one of its series. Series affected are put
in order by the number in each book's series line (`FisheyeSeries::orderByOrdinal()`), as the sheet's order is not to hand.

### Cover picker
`pick_cover.php?content_id=` (button on `edit_book.tpl`) and `FisheyeBookCovers` (no database access). `candidates( isbn13, isbn10 )`
gives the fixed addresses (Open Library `/b/isbn/<n>-L.jpg?default=false` for each ISBN, Google Books zoom 0, AbeBooks
`pictures.abebooks.com/isbn/<isbn13>-uk.jpg`, Amazon `m.media-amazon.com/images/P/<isbn10>.01._SCLZZZZZZZ_.jpg`); `fetchMany()` fetches
them together (curl_multi) and keeps real pictures only (`isPicture()`: 40 px each way, the sites answer "no cover" with a 1 px image).
The page drops byte-identical duplicates and `FisheyeBook::isBlankCover()` stand-ins, shows each as a data-address preview
(`describe()`), and **Use as cover** refetches that one and calls `FisheyeBook::replaceCover()`. A typed or pasted address goes through
`fetchGuarded()` (http/https only, each redirect re-checked against private/reserved ranges, so it cannot reach the local network);
`picturesAt()` returns the picture itself or, for a web page, its `og:image` and the `.jpg`/`.png` addresses in it with the size marker
(`._SL300_`) dropped, skipping logos/icons and anything under 120 px, at most 8. The Add ISBN box saves through
`FisheyeBook::storeXref()` (check digit, ISBN-13 + ISBN-10), Reload from Open Library is `reloadFromOpenLibrary()` (blanks only). A changed ISBN has its own pair:
`checkOpenLibraryIsbn()` (read-only comparison for the edit page) and `replaceFromOpenLibrary( $pDescription )`, which archives the edition rows (`ol_edition`,
`pages`, `format`, `published`, `language`, `edition`, a publisher that came from Open Library, and the edition-level service ids) with `stepXref()`, empties
the description when asked (putting the old one back if Open Library has none), runs `reloadFromOpenLibrary( false )` to refill, then `replaceCover()` - which
archives the old cover only once a new one is stored. `isbnChangedHint()` compares the cover row's `openlibrary:<isbn>` / `googlebooks:<isbn>` source with
the current ISBN. The workbench files status counts an Audio folder already made into an album (`FisheyeBookFiles::audioFolders()`, `linked`) as the audio book
its `audiobook` row is, and an unloaded one apart (`albums`, `albumTodo`) with a link to Load Audio Book; `Audio2`-style folders are never "folders with no book". The Amazon and
AbeBooks links on the book page are built in `view_book.php` from the ISBN, not stored.

**Make a cover** (same page) is for a book with no picture to be found. `FisheyeBookCovers::shelf()` lists the pictures in the gallery titled
`Cover Backgrounds` (found by title; uploaded with the normal fisheye upload); `makeCover( file, title, author, ink, border )` cuts the scan
to a front board (ratio 0.65, 800 px high, from the middle), draws a double border and the title (upper case, wrapped, the size reduced
until it fits) and author with a short rule between, each set a little proud of a darker copy so it reads as stamped, and returns JPEG
bytes. It needs GD with FreeType and uses `fonts/LiberationSerif-Bold.ttf` (in this package; SIL Open Font License, `OFL.txt` beside it) because
the servers carry no serif face. Preview shows it; **Use as cover** stores it through `replaceCover()` with the source `generated:<cloth>`, so
a made cover can be told from a found one later.

### Books with no ISBN
`list_no_isbn.php` lists the books with no live `isbn` xref (title order, authors from the `author` rows) with search links and a per-row
Add ISBN (`storeXref()`, as the cover picker's). `add_books.php` has a second form for typed books: `ADD_BOOKS_NOISBN_ROWS` rows of
title / author (`;` separates several) / year / publisher become loader rows with empty `isbn13`/`isbn10`, `FisheyeBookLoader::filingFor()` says
where each would be filed (`FisheyeBook::findContentId()` matches a book with no ISBN on title plus first author, so a repeat is reported
as already there), and `addRows()` loads the ticked ones; loaded rows are cleared from the form.

### Book covers from the shops (Book Details job)
`load_book_details.php`'s fourth job, 'shops': the books with an ISBN and no image are asked of Amazon and AbeBooks
(`FisheyeBookCovers::candidates()`), the larger real picture is stored with `replaceCover()` as `shop:<name>`, and the book is marked
(`shop_covers_checked`). 'Only look' reports what it would take and stores nothing (no mark either).

### Wikidata series data on the book
The series plan (`FisheyeSeries::planForRows()` / `proposeFromSources()`) carries, for each book it files, the Wikidata number in the series
(`wd_ord`) and the work's Wikidata id (`work_q`; `wikidataWorks()` now selects `?work`, cache key `fm_wd_works_v2_`); `planForRows()` returns
them as `meta[row] = [ordinal, work_q]`. `FisheyeBook::recordWikidataSeries( $seriesName, $ordinal, $workQ )` writes the `series` item as
"<series>, #<n>" (`data.source = wikidata`) and the `wikidata_work` id, each only where the book has none - Open Library's text and hand edits
are never replaced. It is called by `FisheyeBookLoader::loadGroup()` when a book is filed into a series, by `load_book_series.php` for the
books it moves, and by `FisheyeBook::reloadFromWikidata()` (the **Reload from Wikidata** button on the edit page), which finds the book's
author's Q-id with `FisheyeBookCredits::authorQid()`, asks `planForRows()` about this one book and records the result.

### Covers
`FisheyeBook::replaceCover()` stores a picture as the book's front cover and tile at no more than
`FISHEYEBOOK_COVER_MAX` (400 px) and marks it with its source in the row data so a page can show it as done.
`load_book_covers.php` reads a remote bitweaver gallery's HTML pages, matches image titles to ISBN-13 (a
ten-digit ISBN with a `978` in front and a wrong check digit is repaired from its first nine digits) and
fetches the remote site's `?size=medium` size from liberty's download route (a site without that route answers
with the original, which the cap handles).

### The pictures folder (any media item)
Other pictures of an item are ordinary `FisheyeImage` records in a plain `FisheyeGallery` under the top-level
**Images** gallery: `Images / <Types> / <title>` (`Books`, `Films`, `Albums`, ...). `FisheyeMediaTrait`, which
every media class uses, provides it:

- `picturesFolderPreference()` - the preference the folder carries to point back at the item: the content type
  guid without `fisheye`, plus `_content_id` (`book_content_id`, `film_content_id`; an author's gallery carries
  `author_contact_id` the same way).
- `getPicturesFolder()` - `['content_id', 'gallery_id']` of the folder, or null. It is found by that
  preference, so there is no row to keep in step on the item and no scheme item to apply.
- `ensurePicturesFolder()` - the same, making `Images`, `Images / <Types>` and the folder when missing (the
  folder takes the fisheye default layout).

`pictures.php?content_id=N` is the "Add Pictures" target: it needs `p_fisheye_upload` and update permission on
the item, calls `ensurePicturesFolder()` and redirects to `fisheye/upload.php?gallery_id=<folder>`.

**Extras.** `templates/extras_inc.tpl`, included inside a page's `<h1>`, renders the **Extras** button and an
overlay panel (a themed `panel` positioned over the page body; plain JS, closed by a second press, Esc or a press
outside). The panel's list is fetched from `extras.php?content_id=N&fragment=1` the first time it is opened;
without `fragment` the same list is a page of its own. `getExtrasCounts()` (SQL counts only, `['featurettes' => n, 'extras' => m]`; a type with another kind adds its
own key and overrides it, calling `parent::`) gives the button's label and, summed by `getExtrasCount()`, whether it shows; `getExtrasGroups()` returns `groups`, each `{id, kind, items[{thumb, url, title}], links[{title, url, icon}]}`: one tab
per group when there is more than one (the panel's script switches them), each tab carrying its own icons, and a plain
heading when there is only one. Pictures are the base kind; a type adds its own by overriding the two
methods and calling `parent::`. `FisheyeFilm` does, adding a `Featurettes` group (`'template' => 'featurettes'`,
`getFeaturettes()`, with a Reload Featurettes icon for editors) that `extras_list_inc.tpl` renders with the existing `featurette_grid_inc.tpl` and
`featurette_detail_panels_inc.tpl`; their Play button calls the page's own `fisheyeToggleFeaturette()` (view_film.tpl),
and the panel closes itself when a `.episode-play-action .btn-primary` is pressed. A further kind (documents, audio)
is one more group, with no page template changes. A
type shows Extras by including the template in its title: book, film, album, season and programme (both the multi- and
single-season pages) do. A group may name its own player swap in `'playFn'` (a film's featurettes use the page's
`fisheyeToggleFeaturette`, a season's `fisheyeToggleEpisodePlayback`, which swaps the poster for the player). `FisheyeSeason`
adds a Featurettes group like the film; `FisheyeProgram` for a single-season show (`getSingleSeason()`) adds that
season's featurettes and merges its pictures into the show's own. Episodes stay the page: the Episodes grid sits on its
own, with no tab bar, and `content_tabs_js_inc.tpl` still supplies `fisheyeShowGridItem()` for its cards.

To file a
picture from code, use the standard fisheye store path:

```php
require_once FISHEYE_PKG_INCLUDE_PATH.'upload_inc.php';
$fileHash = [ 'name' => 'Front.jpg', 'tmp_name' => $tmpFile, 'size' => filesize( $tmpFile ), 'error' => 0 ];
$errors = fisheye_store_upload( $fileHash, [ 'title' => 'Front', 'gallery_additions' => [ $folder['gallery_id'] ] ], false );
```

`getPicturesFolderImages()` lists the folder's images (content id, title, thumbnail, page URL) and
`templates/xref/view_images_group.tpl`, the Images tab, shows them as extra rows beside the item's `image` rows;
there are no xref rows for them, so nothing has to be kept in step. **Set as Thumbnail** on a folder image goes
to `set_thumbnail.php?content_id=&image_content_id=`, which calls `promoteFolderImageToThumbnail()`: the image
must be in the item's own folder, its file is copied into the item's image storage for the moment, passed to the
type's existing `promoteImageToThumbnail()` and removed. The thumbnail is a rendered copy, so it does not point
at the folder image afterwards.

**Move to pictures** on an `image` row calls `move_to_pictures.php?content_id=&xref_id=`, which runs
`moveImageToPictures()`: the row's file is filed in the folder (made if missing) through `fisheye_store_upload()`,
titled from the row's `types` (Front, Back, ...) or its file name, and then the row is expunged and its file
removed. A failure to file leaves the row and file where they were.

The item's own `image` xref rows are separate: they are the pictures the item's own page and tile use, stored in
the item's storage and size-capped (book covers at `FISHEYEBOOK_COVER_MAX`). The folder holds everything else.

### Book files as Extras
`FisheyeBookFiles` ties a book to its folder in the Library tree and writes the file rows. `libraryRoot()` is `Library/` on the disk named by the `fisheye_library_storage_root`
setting, else on the External Disk Storage Path. `candidateFolders( FisheyeBook )` builds `author/series/book` and `author/book` paths from the
galleries the book is in (a series gallery's parent is the author; a series under Various Authors gives `Various Authors/<series>/<book>`);
`folderFor()` returns the first that exists on disk. `safe()` replaces only `/` in a title, so colons and apostrophes stay.

`scan()` sorts the top-level *files* of a book's folder into **ebook**, **audiobook** (a single audio file beside the ebook, `tracks` 1) and
**extra**; every folder is ignored (pictures, covers, `Pictures/`, and the `Audio*` folders, which are albums - below). `register()` rebuilds just the `ebook`, `audiobook` and `extra` rows (items in
the `images` group of the `fisheyebook` scheme: `xkey_ext` is the path under the root, `data` a small JSON blob) with `storeXref()`, `'edit'` carrying
the JSON. `pathFor( xkey_ext, track )` resolves a row to a file and refuses anything whose `realpath()` is outside the root.
`view_book_file.php` serves a file by `xref_id` only (`verifyViewPermission()`, `liberty_serve_range_file()`).

**Audio books in many files are albums.** One `Audio*` folder with audio files in it is one `fisheyealbum`, made by
`FisheyeBookFiles::loadAudioFolder()` (page `load_audio_book.php?content_id=<book>`, link on the book's Extras panel while `audioFolders()` finds an
unlinked folder) through `FisheyeAlbum::registerFromDisk( ..., $pAudioBook = true )`: no same-title check (every one is called "Audio Book") and no
stub take-over. The book's `audiobook` row carries the link: `xkey_ext` the folder under the Library root (ending `/`), `xref` the album's
content_id (a number, always), `xkey` the album's short title (the title without a trailing " Book"; written at load, not kept in step with a later
title edit). The album finds its files from that row (`FisheyeAlbum::getAudioBookFolder()`, a reverse lookup on `item = 'audiobook' AND xref =
this content_id`, consulted first by `getImageStorageRoot()`), so its title and gallery do not matter and no Music/ path is involved. It is filed in
an "Audio Books" gallery, found by the content_id in config `fisheyemedia_audio_books_gallery` (made on first use under the top gallery above the
book) - never by title. Its description is the book's (HTML), it gets a `book` external-link xref (`xkey` = the book's content_id, relative href in the
`fisheyealbum` scheme), and the Load Videos / Fetch Discogs / Load Album icons are hidden for it. `register()` keeps `audiobook` rows that have an `xref`;
`getExtrasGroups()` shows such a row as one entry linking to the album.

**Descriptions are HTML.** The film, programme, season and album descriptions (`liberty_content.data`, format `bithtml`) are HTML like a book's or a
contact's; the view pages output them as stored and the edit forms use the shared `{textarea}` editor. `FisheyeDescriptions::toHtml()` turns plain
text into paragraphs and "PLAY: / INFO: <address>" lines (the BBC downloads) into links; every writer of a description uses it
(`keepBbcLines()` for the Plex and TheTVDB reloads, an album's disc-tag description). The one-off page that converted rows stored as plain text (through each item's own `store()`, retrying a Firebird -913 deadlock) has been
removed now the conversion is done on every site that holds media; a row still plain text shows as plain text in the editor.

`load_book_files.php` is the page: `LOAD_BOOK_FILES_BATCH` (20) books per press, `LOAD_BOOK_FILES_LIST` (60) listed. A search matches the title, an
author credit, or a series filed under a gallery of that name; the folders-with-no-record report compares with every book the search matches, not
the rows shown. `FisheyeBook::getExtrasCounts()` / `getExtrasGroups()` put the file items first on the Extras strip.

### Series by several authors and the library layout
`FisheyeVariousAuthors` (`load_various_authors.php`) reads `Library/Various Authors/<series>/SeriesCatalogue.csv` through
`FisheyeBookCatalogue::readBooks()` (which takes `.ods` or `.csv`; the separator and a BOM are detected). `plan()` is read-only: it finds each
book (`FisheyeBook::findContentId()`, ISBN then title, retried without the ISBN), the combined series, and for each author credited who has a
library gallery, whether that author has a series gallery of that name, whether it is linked, and which of the catalogue's books sit loose in the
author's own gallery. `apply()` makes Various Authors and the series (`FisheyeBookCredits::findOrCreateLibraryGallery()`,
`FisheyeSeries::findOrCreateUnder()`), adds the books and `setOrder()`s them, creates and links the author series, and moves loose books only for the
authors the request ticked. It is idempotent.

`FisheyeMediaGallery::getFullSeries()` returns the combined series when this gallery is a series filed under a series that is itself in the gallery
titled `FisheyeMediaGallery::VARIOUS_AUTHORS`; `library_full_series_tile_inc.tpl` draws the tile (a template facet, not a gallery item, so counts,
catalogues and scans never see it). `getAuthorLabels()` names the author-series tiles of a combined series `"<Author>'s <series>"`.

**The layout, not the content type, decides a library page.** Galleries made by hand are plain `fisheyegallery`; the loaders make `fisheyemediagal`
and `fisheyeseries`. The `fisheyemedia_content_display` service function assigns `{$libraryGallery}` for any gallery whose layout is
`library_grid` - the gallery itself when it already has the media methods, else a `FisheyeMediaGallery` loaded on the same ids - and
`fisheye_library_grid_inc.tpl` / `library_gallery_icons_inc.tpl` call the author, full-series and categorized-strip methods on that. Nothing in the
templates tests the class. (fisheye's own gallery-tree query lists only plain `fisheyegallery` rows, so the edit page's parent picker does not show
the media types; the loaders do the filing.) The `fisheyemedia_content_list_sql` service function narrows Image Order's Copy/Move gallery lists to
`library_grid` galleries when the gallery being ordered is one - literal values in the join, because the list's own binds come ahead of a service
join's; it must apply only to the picker (`getList()`), since `loadImages()` calls the same service for the gallery's own items.

### Catalogue files
`FisheyeCatalogueMerge::updateAuthor( name )` is called by `FisheyeBookLoader::loadGroup()` when an author group finishes. It plans against the books
in the author's gallery, its series and any credited to that name, and rewrites `Library/<author>/AuthorCatalogue.csv` (kept to the loader's columns)
by filling empty ISBN-13 / ISBN-10 / Publisher / Year / Authors cells of rows whose book now exists (ISBN, else title with case, punctuation, a
leading The/A/An and `&`/`and` ignored), adding database books the file lacks, and leaving every other row untouched; a differing ISBN or year is
reported in the plan, never changed. The old file is copied to `storage/fisheyemedia/catalogue backups/` first. The result line is
`$result['catalogue']`. Never regenerate a catalogue from the database alone: rows waiting to be loaded would be lost.

### Film and programme descriptions
A film's description is shown through `|autolink|nl2br`, so the `PLAY: <url>` / `INFO: <url>` lines the BBC downloads put there are live links.
`FisheyeMediaTrait::keepBbcLines()` keeps those lines when `reloadPlexMetadata()` replaces a film's or programme's description with Plex's summary.

### Site-specific importers
Importing book pictures from a particular source (a gallery on another site, a scanned collection, a folder of
files) is a one-off that depends on that site's names and addresses, so it is not part of this package. It
belongs in the site's `config/local/import/` folder as a **Local Imports** descriptor (see liberty's
`DEVELOPER.md`): match each source picture to a book (by ISBN or by a squashed title), create the folder with
`ensurePicturesFolder()`, file the pictures, and report a dry run first.

### Not built
A library-wide Open Library series match. (Magazine Issues are loaded by the Magazines archive: see *Folder archives* below.)

## Folder archives (Documentation, Magazines and registered folders)

A folder archive is a folder under the media storage root whose PDFs and epubs are loaded **in place**: the item's attachment is a `mimeextpdf` / `mimeextepub` /
`mimeextimage` attachment whose preference `extdoc_path` is `<kind>|<path under the archive root>`; `mime_extdoc_resolve()` turns that into the real file
(the root comes from `FisheyeDocsWorkbench::rootFor( $kind )`, the resolved file must lie under it, and a `..` *folder* in the path is refused through
`FisheyeDocsWorkbench::hasParentSegment()`; dots inside a name are not). Expunging such an item removes the link only.

**Registry.** `FisheyeArchives` keeps the list: `BUILTIN` (documentation, magazines) plus registered kinds stored as kernel config entries (`all()`,
`get()`, `register()`, `unregister()`, `suggestKind()`, `forGallery()` to find the archive a gallery belongs to by the top gallery's content_id).
`menuEntries()` feeds the `archive_entries` Smarty modifier (`bit_setup_inc.php`), which lists each archive's workbench in the admin menu, and
`folderOverview()` the **Archive Workbench** page (`archive_scan.php`): the media-root folders that have a workbench (an archive) or a loader of their own
(`LOADERS`, keyed by lower-case folder name). `FisheyeArchiveScan` reads a folder's structure without writing.

**Archive rules.** Each archive's entry in `FisheyeArchives` carries two rules, so the workbench never tests an archive's name: `type` (`fisheyebook`, or `fisheyeissue` for an archive of magazine issues; `FisheyeDocsWorkbench::isIssueArchive()`, which also gives `defaultType()` and the convert-issues / convert-books buttons) and `folders` (`collapse`, the default: a folder holding one document is that book and gets no gallery, a folder of editions can be made one Book; or `all`: every folder is a gallery however little it holds and no folder is a Book; `foldersAll()`). Magazines is `fisheyeissue` / `all`; a registered archive chooses both on the Archive scan page (`register()`, stored in the archive's JSON entry; missing keys give the defaults). Pictures (`IMAGE_HANDLERS`) and other files (`FILE_HANDLERS`) load in every archive.

**Other files beside the books.** A zip, rar or 7z in a folder of a registered or Documentation archive loads in place as a plain item through the `mimeextfile` plugin (`liberty_plugins/mime.extfile.php`, shared code in `mime.extdoc.php`; `FisheyeDocsWorkbench::FILE_HANDLERS`, picked by `handlerFor()`): a link in storage/, nothing derived (no text, no thumbnail), listed in the folder's gallery beside the book. 

**Workbench.** `docs_workbench.php?kind=` and `FisheyeDocsWorkbench` (`setKind()`, `root()`, `topContentId()`): front page per topic; **make the top gallery**,
**make the galleries** (`makeCatalogueGalleries()`), **Load files**. Which type a file becomes is `typeFor()` / `decidedType()`: the deepest `Catalogue.csv` row
(`catalogueRows()`, columns `Path`, `Type` = `fisheyebook` | `fisheyeissue` | `fisheyeimage`) wins, a Pictures / Models / Extras folder is Images unless a deeper row says otherwise.
The load makes a `FisheyeBook` per document with the schema (content type guid) the folder gives, reads the file (below) and, for a Book, stores the ISBN and details on it.
`FisheyeBook::SCHEMAS` lists the document schemas the one class serves: `fisheyebook` and `fisheyeissue` (a magazine issue). The guid selects the xref scheme (the items and groups, e.g. the Issue
Details group) and nothing else differs, so an issue has the Book's view and edit pages, `getEditUrl()` and file rows without a class of its own; `FisheyeBook::__construct( $imageId, $contentId, $schema )` takes
the schema for a NEW item and reads an existing item's guid from the database (an unknown value falls back to `fisheyebook`), and `bit_setup_inc.php` registers both guids with `FisheyeBook` as the handler.
`defaultType()` is `fisheyeissue` for the magazines archive and `fisheyebook` otherwise; a plain `fisheyeimage` (fisheye's own type, which knows nothing of xrefs) is for raw image folders. Only a Book is read for
ISBN, people and publisher. `loadsAs( $kind )` and `typeLabels()` feed the "loads as" column and item types line of the Archive Workbench page.
A second Load files running at the same time can make two Books for one file: the loader does not yet re-check for an existing Book just before creating.

**Project Books (one Book, several files).** `projectFolders( $topic )` finds the folders that become ONE Book, held back from the load and offered as **Make Book**:
a folder holding two or more documents directly and none below it, where either the names begin with the same two or more words and differ by one to three
(`looksLikeProject()`, and the files give fewer than two different ISBNs), or the files are editions of one title (`editionsOfOne()`: the same title once a trailing `V<n>` is
taken off, so `X.epub` + `X V2.epub`, or `X.epub` + `X.pdf`). `makeProjectBook( $dir )` makes a Book with no file of its own, titled for the folder and preferenced
`docs_project_folder` (`<kind>|<folder>`), with an `ebook` row per file (`xkey_ext` = `<kind>|<path>`, `xref` = the in-place item, data `{format,size,edition}`; `editionLabels()` gives
`V2`, or the format, or the words that tell the files apart). The file items are plain Images in no gallery. The Book then takes the people, publisher and date of the first file that
gives them (`FisheyeBook::addArchiveMetadata()`), every file's ISBN as an edition (`FisheyeArchiveIsbn::addIsbns()`), and a cover from the first PDF or epub
(`coverFromPdfFile()`, `coverFromEpub()`). Repeatable: a Book already made only gains what it lacks.

**Reading the files.** `FisheyeArchiveIsbn` (ISBNs, see the section above) and `FisheyeArchiveMeta`:
`fileMeta( $path )` returns `authors` (name and credit role), `publisher`, `date`. An epub is read from its OPF (container.xml, then the first `.opf`): `dc:creator` with
`opf:role` (`aut`, `edt`, `ill`, `trl`, `nrt`; no role is an author; any other role is not a credit), `dc:publisher`, `dc:date` (a date before year 1000 or after next year is dropped,
a 1 January is taken as the year alone). A PDF gives only `Author` from `pdfinfo` (its other fields are the software and the scan date), and a single-word value is refused there. A creator field
is split at `;`, `&` and ` and ` (not inside brackets) and at commas when it is a list of full names; a degree after a comma (`M.D.`, `Jr.`) stays with the name; placeholders and program names are
skipped (`PLACEHOLDER`, `SOFTWARE`, `NOT_A_PERSON`). `tagFile()` hands the result to `FisheyeBook::addArchiveMetadata()`, which only ADDS: credits if the Book holds none of any role, a
publisher if it has none, `edition_date` if it has none (the date of this copy, not the work's `published`); credit rows carry `data.source = 'file'` and are linked at once to an
existing contact by name (`FisheyeBookCredits::linkBookCredits()`). The attachment preference `extdoc_meta` is `+<n>` (rows added) or `-`; `status()` / `tag()` drive the repair pass on
`archive_isbn.php?kind=` (linked per archive from the Archive Workbench page and the workbench front page). Both readers run at load time from the workbench.

**Re-reading a book's text.** `FisheyeBook::rereadText()` reads the text of the book's own PDF or epub (`ownFilePath()`) again and stores it as a load does: the whole text as the `text` data, a summary as the description, and the search index rebuilt (the `content_index_function` service). It is for a file that was replaced after the load - an OCR'd copy laid over a scan. The text is replaced only when the file has `STRAY_TEXT` (200) non-space characters or more, so a file that is still a scan leaves what is stored alone; the description is replaced only when empty or stray (under 200 characters and fewer than four words), so one written by hand stays. It is offered as the batch command "Re-read text from file" on a gallery's order page (`fisheye/image_order.php`, any item with a `rereadText()` method, 20 per press); the command only appears when fisheyemedia is active.

**Issue details.** `FisheyeIssueDetails::fromPath( $relPath )` reads an issue's number, volume, date and category from its path under the archive root (rules tried in order, the first that fits a part
wins, nothing guessed): an `Extras` or `Index` folder or an `index` in the name gives `category` and no number; `Title YYYY-MM VVV-N` gives date, volume and number; a bare year-and-month name (`7908` in a
1979 folder, `54-10` in `Vol30`, `rc9808`) gives `YYYY-MM` and the volume; otherwise `No<n>` / `Issue <n>`, `Vol <n>` (or a `Vol` folder), then the date as `YYYY-MM-DD`, `YYYY-MM`, `Month [Month] YYYY`, `YYYYMM`,
`YYYY MM`, a season or a bare year. Numbers lose their leading zeros. `FisheyeBook::addIssueDetails()` adds only what the Issue lacks (`issue_number`, `volume`, `category` as single-value rows; `published` through
`setPublished()`, which sets `event_time`, the cover-date sort). The mark is the attachment preference `extdoc_issue` (`+<n>` / `-`); `FisheyeIssueDetails::status()` / `tag()` drive a section of
`archive_isbn.php?kind=magazines`, and the workbench load calls `tagFile()` for a new Issue. On a test archive of about 3,800 scans it filled the date of about 97% of the issues that have one; the publisher, price, frequency and printed title (the Issue scheme's `publisher`, `editor`, `price`, `frequency`, `printed_title`) are not read from names.

**Details panel.** `FisheyeBookDetails::collect()` builds the read-only details (credits, ISBNs, label/value lines, links) from the item's live xref rows. The label/value lines are a fixed list for the
Book's own items, plus every other plain-text item (`template` `text`) the scheme defines for the item's schema, shown under the scheme's own title: an Issue's number and volume first, then the fixed lines, then
its printed title, frequency and cover price, then any others. A new text item added to a schema therefore shows without a code change. A Book's `series` item is left out (its series gallery shows it).

**Index sheets.** `FisheyeIssueIndex` applies a title's `IssueIndex.csv` (in the title's folder under the archive root; columns `Issue`, `Volume`, `Published`, `Publisher`, `Price`, `Frequency`,
`Title as printed`, matched on header, order free) to its Issues: an issue is matched to its row by the issue number `FisheyeIssueDetails::fromPath()` reads from its name, and
`FisheyeBook::addIssueIndexDetails()` adds only what the Issue lacks (volume and date as `addIssueDetails()`, then `price`, `frequency`, `printed_title` and `publisher` as a credit with `data.source = 'index'`).
`reconcileQuiet()` writes a row without the reload `reconcileXrefItem()` does, since the load of an Issue reads its whole stored text. The mark is the attachment preference `extdoc_index`
(`+<n>`, `-`, `?` for an issue not in the sheet); the Index sheets section of `archive_isbn.php?kind=magazines` drives `apply()`, and a newly loaded Issue is also given its row.
A sheet is produced from an indexer's spreadsheet by a one-off script (the spreadsheet is a fill-down change log, so a value is carried down from where it was set until it is set again).

**Deleting.** `edit_gallery.php?gallery_id=&delete=1` (administrator; refused for a top-level gallery): `FisheyeManagedGallery::deletePlan()` lists the gallery, the galleries below it, the
items in them that are in no gallery outside the tree, and the file items of project Books; `deleteTree()` expunges the items, then the galleries from the deepest up, and skips an item already gone.
(The plan and the delete themselves are `FisheyeGallery::deletePlan()` and `deleteTree()` in fisheye, which the gallery delete on fisheye's `edit.php` and Image Order's batch Delete use as well; `FisheyeGallery::expunge()` on its own still removes only the links and the sub-galleries.) `FisheyeBook::expunge()` also expunges the file items of a
project Book (`projectDocuments()`: the `ebook` rows' items that are in no gallery and listed by no other Book); a Book without the `docs_project_folder` preference takes nothing along.
`FisheyeGallery::getParentGalleryIds()` (`FisheyeManagedGallery::parentGalleryIds()` calls it) is the reliable list of parents (`FisheyeBase::getParentGalleries()` also returns previous/next links in the same array).

**Descriptions.** A PDF's description is `mime_pdf_summary()` (liberty): the first 400 characters of its text with any line of 12 or more characters that occurs at least five times and on at least a
fifth of the pages removed first (`mime_pdf_drop_running_lines()`), so a watermark or running header is not the description. Books whose description was made before this keep it until reloaded
or run through the summary repair.

**Archive disk paths: one meaning for all (2026-11-21).** `fisheye_library_storage_root`, `fisheye_tutorials_storage_root`, `mimeext_root_documentation`, `mimeext_root_magazines` and `mimeext_root_<kind>` of a registered archive are each the DISK that holds the archive's folder, not the folder: the folder's name belongs to the registration (`FisheyeArchives` `folder`; `Library`, `Local Tutorials` for the two built-ins) and is added by the code, exactly as the External Disk Storage Path and the TV roots already work. Blank = the External Disk Storage Path. A new disk for one archive is that archive's setting; the others stay as they were. `FisheyeDocsWorkbench::rootFor()`, `FisheyeBookFiles::libraryRoot()` and `FisheyeProgram::getTutorialsRoot()` are the three places that apply it. A key that is not a registered kind (none today) takes its setting as the folder.
