# Fisheyemedia — User Manual

How to use the media library: films, TV shows, music, video courses, books and archives of documents,
catalogued from folders on disk, with artwork and details from your local Plex server, MusicBrainz, TheTVDB,
Open Library and Wikidata. For how it works inside (classes, data shapes, settings stored per site), see
[`DEVELOPER.md`](DEVELOPER.md).

## What it does

Fisheyemedia turns the folders of an existing media library into browsable galleries. Every kind
has its own top-level gallery, its own loader pages and its own folder layout:

- **Films** - one page per film, with poster, details (genre, director, cast...), extra artwork and the
  film itself to play. Folders of films become collections.
- **TV Shows** - a page per show, its seasons, and each season's episodes to play.
- **Music** - a page per artist or composer laid out in strips (Studio, Live, Compilation...), a page per album
  with its tracks and credits, music videos, and links from every credited person to their contact page (with
  contactwiki).
- **Local Videos** - home videos and one-off downloads that no film or TV database knows, played like films.
- **Local Tutorials** - video courses: a course is a show, a section a season, and the files that come with a
  course (project files, PDFs) are listed with their section.
- **Library** - the book collection: a page per book with cover, ISBNs, authors, series and description, and the
  book's own files (ebooks, audio books, other files) as its **Extras**. Authors and series are galleries; an
  author's papers and other non-book material are an **Extras** gallery of their own. Built from a catalogue
  spreadsheet or from the folders themselves, by the Author and Series workbenches.
- **Folder archives** (Documentation, Magazines, and any other folder you register) - PDFs and epubs loaded in
  place, each as a Book (a Magazine Issue in Magazines).

Things that cut across all of them:

- **Extras** - a film, album, book, season or programme page has an Extras button for what goes with it:
  featurettes, artwork, other files.
- **People** - credits on films, albums and books link to contact pages (with contactwiki), so a person is
  found from everything they appear on.
- **Search** - what the items hold is indexed for the site's search; what is searchable is described in the search package's manual, not here.
- **Playing and reading** - films, episodes and tracks play on their pages; PDFs and epubs open in a viewer
  inside the site.

Nothing is copied: the files stay where they are, and the site just records what's there. Deleting an item
removes only the record, never the file.

**How this manual is laid out.** *Setting up* gives the settings. *Standard layouts* is the reference for how
each kind of media must be laid out on disk - read it before loading anything, because the loaders read the
folders and a folder that does not follow its layout is skipped or loaded without its artwork. The sections after
it (*Films*, *TV shows*, *Music*, *Books*, *Folder archives*) then say how to load each kind and what its pages
do.

## Setting up

**Media Library Settings** (in the admin menu):

| Setting | What to put there |
|---|---|
| External Disk Storage Path | The folder holding `Films/`, `Music/`, `Local Videos/` and the other media folders (with a trailing `/`) |
| TV Show Storage Path (A-M / N-Z) | Only if TV shows are split across two folders by first letter; otherwise leave blank and keep `TV Shows/` under the main path |
| Book Library Disk Path | The disk that holds `Library/` (the folder that contains it). Blank means the External Disk Storage Path |
| Tutorials / Documentation / Magazines Disk Path | The same for `Local Tutorials/`, `Documentation/` and `Magazines/`: only if they are on a different disk |
| Plex Library Database File | The full path to Plex's `com.plexapp.plugins.library.db`, for details and artwork; blank to skip Plex |
| Plex API Token | From Plex's Preferences.xml (`PlexOnlineToken`) - only needed for IMDb/TMDb/TheTVDB/MusicBrainz ids |
| TheTVDB API Key | For music videos and other videos Plex does not know |
| MusicBrainz Contact | Your email or site address - MusicBrainz asks every client to identify itself |

The settings page also holds the book-cover source, a Google Books key, how many people to show on a film or
season, local downloads and full-screen play; each has its own note on the page.

The top-level **Films**, **TV Shows**, **Music** and **Library** galleries are created when the site's media
scheme is applied; **Local Videos** and **Local Tutorials** get their own gallery when their folder is first
loaded. The **Fisheye** menu has a jump to each.

## Standard layouts

The loaders read the folders on disk, so the layout is part of the system: a folder that does not follow
its format's layout is skipped, loaded as something else, or loaded without its artwork. This section is the one
place that lists the layout of every kind of media; the sections after it say how to load each. Nothing is copied
when something is loaded: the files stay where they are.

**What every layout has in common**

- **Folder and file names are the titles.** A gallery, book or album is titled exactly as its folder is named, so
  spell the folder as you want it shown. Real punctuation (colons, apostrophes, `!`) is kept in names; it is
  not stripped.
- **One top-level folder per kind**, all under the **External Disk Storage Path** (or the paths of their own in
  Media Library Settings): `Films`, `TV Shows`, `Music`, `Local Videos`, `Local Tutorials`, `Library`,
  `Documentation`, `Magazines`.
- **Video is H.264 with AAC in an `.mp4`.** A browser plays that directly. An `.mkv` is offered to a player or
  as a download, and old MPEG-2 files (broadcast or DVD rips) do not play in a browser at all, so convert them
  first. A rewrap with no re-encode (`ffmpeg -c copy`) is enough when the streams are already H.264 and AAC.
- **Pictures beside a thing** go in a folder named for the job, never a numbered dump: the cover is
  `cover.jpg` and anything else is in `Artwork/` (music) or the item's own pictures folder.

| Kind | Layout |
|---|---|
| Film | `Films/<Film>.mp4` - or `Films/<Film>/<Film>.mp4` when it has extras beside it |
| Collection of films | `Films/<Collection>/<Film>.mp4` - a folder holding more than one film |
| TV show | `TV Shows/<Show>/Season NN/<Show> - SnnEnn - <Title>.mp4` |
| Local video | `Local Videos/<Title>.mp4`; `Local Videos/<Folder>/<Title>.mp4` for a collection of one-offs |
| Course | `Local Tutorials/<Course>/Season NN - <Section title>/<Course> - SnnEnn - <Lesson>.mp4` |
| Album | `Music/<Artist>/<Strip>/<Album>/NN <Track>.<ext>` plus `cover.jpg` |
| Box set or volume | `Music/<Artist>/<Strip>/<Collection>/<Album>/...` |
| Music video | `Music/<Artist>/Videos/<Title>.mp4`; with bonus material `Videos/<Title>/<Title>.mp4` and `Videos/<Title>/Featurettes/<Extra>.mp4` |
| Book | `Library/<Author>/<Book>/` - or `Library/<Author>/<Series>/<Book>/` - ebook files at the top |
| Author's other material | `Library/<Author>/Extras/` |
| Audio book | one `.mp3` or `.m4b` in the book's folder, or an `Audio/` folder (a second recording is `Audio2/`) |
| Folder archive | `<Archive>/<Topic>/<file>.pdf` - a topic folder is a gallery, a file is a Book (an Issue in Magazines) |

### Films

A film is one video file named for the film. A film that has extras (trailers, behind-the-scenes) goes in a
folder of its own with the same name, the extras beside it. A folder holding more than one film is a collection
and becomes a gallery of its own; load collections before the films inside them.

**A film's folder.** A film's collection is the folder it is in under `Films/`; the film's edit page (Collections tab) says which. **Move to folder** moves the film into another collection's folder, picked
from the list or typed as a new name (the folder and the collection are then made). A film that is one file moves with the poster and subtitle files that share its name; a film kept in a folder of its own
with its extras moves as that whole folder. The page lists what it would do and does nothing until you press Yes. Only this machine's copy is moved: if the site lists other copies of the Films folder in
its settings, the page then names the ones that still have the old path. **Also listed in** adds the film to other collections as well, such as Documentaries for a music film; that changes the listing only,
never the files, and the film's own folder cannot be removed from the list - move the film instead.

### TV shows

```
TV Shows/<Show>/Season 01/<Show> - S01E01 - <Title>.mp4
```

- The **show folder** is the show's title; put the year in it only to tell two shows apart
  (`<Show> (2014)`). Keep the title's real punctuation.
- Each season is a `Season NN` folder. A show with a single season may have its episodes straight in the show
  folder; it is loaded as "Season 1".
- Every episode name carries an **`SnnEnn` tag** - without it Plex does not recognise the file and the episode
  list is wrong. A show numbered by year uses the year as the season (`S1980E13`). Two episodes in one file are
  `E01-02`, `E01-E02` or `E01&02`.
- If shows are split over two disks by first letter (A-M, N-Z), set both paths in Media Library Settings; the
  layout under each is the same.

### Music

```
Music/<Artist>/<Strip>/<Album>/NN <Track>.flac        a single disc
Music/<Artist>/<Strip>/<Album>/1-NN <Track>.flac      a multi-disc album: 1-01, 2-01...
Music/<Artist>/<Strip>/<Album>/cover.jpg
Music/<Artist>/<Strip>/<Album>/Artwork/               optional, other scans
Music/<Artist>/<Strip>/<Collection>/<Album>/...       a box set or volume
Music/<Artist>/Videos/...                             see Music videos
```

Rules, kept to strictly:

- **An album holds its tracks itself.** A multi-disc album keeps every track in the one folder, numbered
  disc-track (`1-01`, `2-01`...) - no CD1/CD2 subfolders.
- **The cover is `cover.jpg`** in the album folder (`folder.jpg`, `front.jpg`, `cover.png` and `folder.png`
  are also found, in that order). With none of them the cover art embedded in the tracks is used. Do not leave a
  folder of numbered images (`covers/01.jpg`...): make the front cover `cover.jpg` and put the rest in `Artwork/`.
- **`Artwork/` is the only other folder inside an album**, for scans (back, disc, booklet). It is kept with the
  album and is never mistaken for an album.
- **A folder directly inside the artist folder that holds albums is a strip** on the artist page, titled with the
  folder's name - any name that suits: Studio, Live, Compilation, Soundtrack, Baroque, Bach 2000.
- **A folder inside a strip that holds albums is a collection** - a box set, or one volume of a big set. It gets
  its own page, opened from a tile in its strip.
- Albums sitting straight in the artist folder appear in the first strip, without a heading.
- **Spelling matters across the library:** the artist folder follows the album-artist tag (`Don McLean`, not
  `Don Mclean`), the strip names are the same for every artist (`Compilation`, not `Compliation`), and an
  album folder keeps its title's punctuation exactly as tagged, colons included.
- Tag with Picard so every track has its MusicBrainz ids and embedded art. A hand-made playlist album (a
  streaming "Essentials" set, say) is left as built: do not match it to a release.

### Music videos

A concert or music video in the artist's `Videos/` folder is loaded with **Load Videos** and plays like a film.
A video with bonus material goes in a folder of its own, the extras in a `Featurettes/` folder beside it
(`Videos/<Title>/<Title>.mp4`, `Videos/<Title>/Featurettes/Extra 1.mp4`); the extras attach to the video and
are not offered as videos of their own.

### Local videos and tutorials

- **Local Videos** (home videos, one-off downloads, anything Plex has no entry for): loose files sit straight in
  the folder; a subfolder of one-off videos is a gallery of its own. A subfolder whose files carry an `SnnEnn` tag
  is a series, not a collection: it is listed but loaded as a TV show.
- **Local Tutorials** (video courses): the course is a folder, each section is `Season NN - <Section title>`,
  and the lessons are numbered `SnnEnn` in the order of the section. Files that are not videos (project files,
  PDFs) stay in their section's folder and are listed with it. A folder with no video is skipped.

### Books and audio books

- A book is a folder, `Library/<Author>/<Book>/`, or `Library/<Author>/<Series>/<Book>/` for a book in a series.
  The **ebook files are at the top** of the book's folder, a single audio file (`.mp3` or `.m4b`) beside them, and
  anything else beside those. A book with its recording in many files keeps them in an **`Audio/`** folder
  (`Audio2/` for a second recording) - loaded as an album, with its tracks, cover and tags read from the files.
- The cover is not a file in the folder; it is found from the ISBN or added by hand (see *Covers and pictures*).
- Material that goes with an author but is not one of their books (papers, adaptations, maps) lives in
  **`Library/<Author>/Extras/`**, sub-folders allowed; each file is served from where it is and never copied.
- Folder names are the gallery and book titles exactly. The Author and Series workbenches read these folders
  by themselves.

### Folder archives

A folder of PDFs and epubs (documentation, a games library, reference books) is laid out as topics:

- **A topic is a folder; a PDF or epub in it is a Book** and needs no folder of its own. A folder is added only
  for a project or group that holds several Books, with an **`Extras/`** folder inside for the material they share
  (photographs, scans, supplements).
- **One file is one Book.** Two PDFs make two Books; a book kept in two formats (an epub and a PDF) or the
  parts of one thing (a model's manual and instructions) are made into one Book from the workbench front page.
- A folder named `Pictures`, `Models` or `Extras` holds Images or extra files, not Books, unless a row in
  `Catalogue.csv` says otherwise (see *Folder archives*).
- **Magazines:** one PDF is one issue, a volume is a `Vol NN` folder, supplements go in `Vol NN/Extras`. The issue
  number, volume and date are read from the file name (`Title - Vol 29 No 01`, `Title 202508`).

## Films

1. Open the **Films** gallery and use its **Load Films** icon. Pick a folder (or the top level),
   tick films, **Import Selected** - up to 20 at a time. Tick "fetch images" only if you want the
   artwork downloaded straight away; otherwise it's fetched when a film is first viewed.
2. **Load Collections** creates a gallery for each collection folder (a folder holding more than
   one film) - do this before importing the films inside it.
3. On a film's edit page: **Reload Metadata** (details from Plex), **Reload Images** (artwork),
   **Delete Film**. The Images tab adds extra artwork, or grabs a frame from the video.

## TV shows

1. Open **TV Shows** and use **Load Seasons**. Pick a show folder - this registers the show - then
   tick its seasons and **Load Selected Seasons**. Each season's episode list comes from Plex.
2. **No Plex match?** If the folder name doesn't match Plex's title (spacing, punctuation), the show
   is created but nothing is fetched yet: open the show's edit page, **Search** Plex and pick the
   right entry. Its details and artwork are fetched as soon as you confirm.
3. A show with only one season opens straight on its episodes - there's no separate "Season 1" page.
4. On a season's edit page, **Load Episodes** picks up episodes added since; on the show, **Reload
   Metadata**/**Reload Images**. **Delete Show** removes the show with all its seasons and episodes
   (the video files are never touched).
   Loading episodes also makes their titles searchable, so a search for an episode's name finds its season.
5. A wrong thumbnail on one episode: open the episode's edit page (its Edit link on the season's edit page) and use
   **Change thumbnail**. Take a frame from the episode's own video at a time you choose (a quarter of the way in is
   offered), or upload a picture. Only that episode's thumbnail changes; **Refresh Thumbnails** on the season would
   fetch every episode's thumbnail again and replace it.

## Music

### Loading an artist - one folder at a time

1. Open **Music** and use **Add Music Collection**. Each artist/composer folder not yet loaded has
   a **Process** button.
2. **Process** creates the artist's gallery and goes straight to the **people pass** (with
   contactwiki): every person credited on the artist's albums is listed, matched against existing
   contacts and Wikidata. Create them 10 at a time - see contactwiki's manual. When nobody's left,
   it moves on by itself.
3. **Load Albums** opens with a summary - "41 album folders (12 loaded, 29 still to load), 12
   collections (2 done, 10 still to do)" - and, if the artist has several strips, a **Process:**
   row (Everything · Top level · Studio (n) · Bach 2000 (12)...) to work through one strip at a time.
   Tick albums and **Load Selected Albums**, 10 at a time.
4. A **collection** has its own **Process** button: it opens the collection's page to load its
   albums. When the last batch there is done you're taken back up to the same strip, ready for the
   next one.
5. The page title is a trail of links: **Music** › *the artist* › *the collection* - Load Albums.
   **Music** takes you back to Add Music Collection to Process the next folder, the artist link
   back up from a collection, and the last name opens that gallery to see what's been built.

The artist page's **Load Album** / **Load Videos** icons only appear while there's something left
to load.

### The artist and album pages

- **Artist page** - the albums in strips that follow the folders, then the artist's videos.
- **Album page** - cover, credits grouped by job (artist, composer, conductor, orchestra,
  performer), and the track list by disc. Each credited person links to their contact page; on a
  duet or a "feat." track every artist is named and linked, so the album is found from any of them
  (not just from whoever a player like Plex filed it under).
- On the album's edit page: **Reload Tracks** after retagging the files (changes are merged in -
  anything you corrected by hand is kept, and old values go to the History tab), **Reload Images**,
  **Fetch Discogs Link**. In the Tracks tab, extra artists sit directly under their track.

### Videos

A concert or music video in the artist's `Videos/` folder is loaded with **Load Videos** and plays
like a film. The videos appear as the last strip of the artist page.

A video with bonus material goes in a folder of its own, the extras in a `Featurettes/` folder beside it
(`Videos/<Title>/<Title>.mp4`, `Videos/<Title>/Featurettes/Extra 1.mp4`); the extras attach to the video as
Featurettes and are not offered as videos of their own.

Plex rarely knows these files, so when it has no match the description and poster come from TheTVDB's movie
record, found by the exact title (a trailing `(year)` is ignored, so put a year in the title only if it matters).
**Reload Metadata** and **Reload Images** use TheTVDB the same way, and Reload Images falls back to a frame from
the video only when TheTVDB has nothing. An existing description is never replaced, and the poster becomes the
thumbnail only the first time. This needs the TheTVDB key in Media Library Settings.

## Books

A book is the **work**: one record per title, with its credits, publisher, series, cover and pictures. An ISBN is an
optional identifier on it, and a book can carry several - one per edition (print, ebook, audiobook, a reprint) - with a
note on each. Books are found by title and author first; the ISBN is the last resort. A book is a record of its own, filed in a gallery for its author (or in a category gallery
when the author has only one or two books), under a top-level **Library** gallery. Authors and publishers are
Contact records, so a contact's page lists the books that credit them.

Books come in two ways: from a catalogue spreadsheet, a library at a time (next section), or by typing in a list of
ISBNs, a few books at a time (**Adding books from a list of ISBNs**, below).

### Loading a library from a catalogue spreadsheet

The loaders work from a spreadsheet with one row per book (title, author(s), ISBN, publisher, year, format,
category and notes). They are the icons on the Library gallery's toolbar. Run them in this order; each page
shows what is loaded, what is next and how many are done, and works in small batches:

1. **Authors from Open Library** - reads the uploaded sheet, groups the books by author and creates the author contacts
   (using Wikidata and Open Library where they know the person). Tick the authors to create. Authors with one
   or two books can have those loaded in the same step.
2. **Add Books** (or **Add this author's books** on an author's gallery) - a tick-list of that author's books still to load, ten at a
   time. Each book is filled from the sheet and from Open Library. A row with no ISBN has a **Suggest** link: it asks Open Library for
   English editions of that title and author, and picking one fills the ISBN and ticks the row. The first ten empty rows are looked up
   for you, typing an ISBN ticks the row and clearing it unticks.
3. **Series from Wikidata and Open Library** and **Series from folders** - propose series, let you choose the
   grouping, put a book into an existing series and rearrange the order. Books in a series are filed under
   the series rather than in the author's own gallery.
4. **Book details from Open Library** - fills blank fields from Open Library, finds covers, lists the books with no image at
   all and has a box for replacing placeholder covers.

### Catalogue files

A catalogue is either an `.ods` spreadsheet (a sheet named `Books`) or a plain `.csv` with the columns `Ref`, `Category`,
`ISBN-13`, `ISBN-10`, `Authors`, `Publisher`, `Title`, `Year`, `Series` and `Series no`. Several authors in the Authors cell are
separated by `|`, never commas. The ISBNs can be left empty and filled in with **Suggest**.

Catalogues are kept in the Library folder beside the books: `Library/<author>/AuthorCatalogue.csv` lists every book credited to that
author (Category is the series the book is in), and a series by several authors has a `SeriesCatalogue.csv` in its folder (below).
When **Add Books** finishes loading books for an author whose folder exists, that author's `AuthorCatalogue.csv` takes up what is now
known: empty ISBN, publisher, year and author cells are filled for books that now have a record, and books in the database that the
file lacks are added at the end. A cell that already holds something is never changed (a differing ISBN or year is only reported on
the screen), and a row whose book is not loaded yet is left exactly as it is. The old file is kept first, in
`storage/fisheyemedia/catalogue backups/`. An author folder with no catalogue gets one.

### Book files from the Library folder

A book's ebooks, audio books and other files are its **Extras**, listed on the book's page beside its pictures. They live in the
Library folder (`Library/` on the disk named by the **Book Library Disk Path** in Media Library Settings, or on the External Disk Storage Path when that is blank; the Documentation, Magazines and Tutorials disk paths work the same way) as
`Library/<author>/<series>/<book>/`, with the ebook files at the top of the book's folder, a single audio file (one `.mp3` or `.m4b`) beside them,
an `Audio` folder for a recording in many files (a second recording is `Audio2`) and anything else beside them. A book with no series is `Library/<author>/<book>/`. Folder names are
the gallery and book titles exactly.

The **Author workbench** and **Series workbench** load these files by themselves when an author or series is opened, so the page below is no longer
on the Media menu; it stays in the package, at `load_book_files.php`, for a bulk run over any set of books (see *Pages that are not on the menu*).

**Book Files from the Library** (`load_book_files.php`) finds each book's folder from the
galleries the book is filed in, shows what is in it, and ticks the books whose folder holds files. **Scan** writes the ticked books'
ebook, audio book and other-file rows (twenty books a press). A scan rebuilds only those three kinds; a book whose folder is not found
keeps what it has. Pictures and cover files are left to the pictures folder. With a search, the folders under the matching authors that no
listed book found are listed too: those are the books still to catalogue. Files are served through the site, to anyone who may view the book.

**Audio books in many files.** A recording in an `Audio` folder is loaded as an album with **Load Audio Book**, the icon on the book's Extras
panel (shown only while such a folder has not been loaded). The tracks, cover and tags are read from the files as for any album; the album is
called "Audio Book" (edit the title if it needs to say more, for example who reads it), is filed under an **Audio Books** gallery that is only
a tidy parent, takes the book's description, and links back to the book. The book's Extras then shows it as one entry. Descriptions of books,
films, programmes, seasons and albums are all HTML and are edited in the same editor.

### A series by several authors

A series written by more than one author (a shared world, a ship series) is kept once, under **Various Authors**:
`Library/Various Authors/<series>/<book>/` with a `SeriesCatalogue.csv` in the series folder listing every book of the series, whoever wrote it.
Its files live there once; an author's own folder does not hold a copy.

The **Series workbench** does this one series at a time. The all-at-once page, **Various Authors series** (`load_various_authors.php`, not on the
Media menu), reads each series catalogue and shows what filing it would do. Tick the series and it:

- creates the **Various Authors** gallery under Library, and the series gallery under that, when they are missing;
- finds each catalogue book already in the database (by ISBN, else title and author) and adds it to the series in catalogue order - added,
  not moved, so the book stays in its own author's series as well; books it cannot find are listed, not made;
- makes a series gallery of the same name under each contributing author who has a gallery and none yet, and links every author's series
  gallery under the combined one;
- moves an author's loose books of the series from the author's own list into the author's series - only when you tick the box offered
  for that author.

On an author's series page a **Full Series** tile leads to the combined series; inside the combined series each author's gallery is
labelled "<Author>'s <series>". Running it again changes nothing that is already done.

### An author's Extras, and the file viewers

Material that goes with an author but is not one of the books (papers, adaptations, compilations, maps) lives in `Library/<author>/Extras/`. The
**Author workbench** shows it as *4. Extras*: **Make the Extras gallery and load the files** makes a gallery called Extras under the author gallery
(the *Extras List* layout) and registers every file in the folder, sub-folders included, as an `extra` row of it. The files are served from where they
are and never copied, so a file lives once; the gallery shows each with a thumbnail (the first page of a PDF) and opens it. The media scheme needs the
`extra` item (and its group) for the `fisheyeextras` content type: apply it from the **Local Scheme** page. Text in a file referenced this way is not
put into the search index.

A PDF opens in the **pdf.js** viewer already in `themes/js`, an epub in the **epub.js** reader (`themes/js/epubjs-<version>/`): the page
`view_extra_file.php?xref_id=<n>` shows either inside the site, and both take `&highlight=<term>` to find and mark a word (the epub reader also
lists every hit). The same page is used for PDFs and epubs on a book's Extras strip and on tutorial courses and sections; any other file type
downloads. The files are fetched through `view_season_file.php` (or `view_book_file.php` for a book), which checks the permission and the path.

### Covers and pictures

- **Cover:** the book's front cover is its tile. It is found automatically (Open Library, then Google Books)
  or added by hand; the first image added to a book with no tile becomes the tile. Covers are kept at no more
  than 400 pixels on the longest side, the size the Library shows.
- **A different edition (the ISBN was changed):** **Reload from Open Library** only fills what is blank, so a book whose ISBN was changed
  to another edition (an English one for a translation, say) keeps the old edition's details. A warning on the edit page says when the cover
  was fetched for a different ISBN. **Check ISBN** asks Open Library about the ISBN the book has now and sets what it holds beside what is
  stored (edition, language, publisher, year, pages, format, cover), writing nothing. **Replace details from this ISBN** then replaces those
  edition details and the cover; the title, series, authors and genres are kept, the old values stay in the History tab, and the description
  is replaced only if **Also replace the description** is ticked. Nothing changes if Open Library has no edition for the ISBN.
- **Find a Cover:** the **Find a Cover** button on a book's edit page opens a picker for that book. It lists the covers
  found for the book's ISBN - Open Library, Google Books, AbeBooks and Amazon - each with its size in pixels, and
  **Use as cover** makes the chosen one the front cover and the tile (the book's other pictures are not touched; a
  picture is kept at no more than 400 pixels). The same page takes a picture from a **web address** - paste the
  address of a bookseller's page, or of the picture itself, and the pictures on it are listed to choose from - or
  a **scan or photograph** from your computer. A book with no ISBN gets an **Add ISBN** box (the number is checked
  and kept as ISBN-13 and ISBN-10; a book can have more, added from the book's **Add** list as further ISBN rows, each
  with an optional **Note** such as "ebook"; a number already on the book is refused), and **Reload from Open Library** fills the format, genre, pages and description
  where they are blank. Only an editor of the book can use the page, and a web address must be a public site.
  The book page's **Links** line also carries Amazon and AbeBooks links made from the ISBN (the print edition's number is listed first, since
  that is the one the shops know).
- **Books with no ISBN:** the admin menu's **Books with no ISBN** lists every book without one, with its author and year, search links
  (AbeBooks, Open Library, Google Books) made from its title and author, and a box to paste the ISBN into - it is checked, kept as ISBN-13
  and ISBN-10, and the book leaves the list. A book too old to have an ISBN can be added on the **Add Books** page, whose second form takes
  title, author, year and publisher by hand (six at a time, checked before anything is saved).
- **Make a cover:** for a plain cloth-bound book with only a title on the spine, the same page can make a front board. Scan a patch
  of the plain cloth and upload it as a picture into a gallery titled **Cover Backgrounds** (one picture per cloth - red, blue,
  green ...); the picker then offers each cloth, with the book's title and author filled in to edit, a lettering colour and an optional
  ruled border. **Preview** shows it, **Use as cover** makes it the book's cover. A cover made this way can be replaced by a real
  photograph or scan at any time from the same page.
- **Find Covers at Amazon and AbeBooks:** a job on the Book Details page for the books that still have no image: each is asked of
  Amazon and AbeBooks by its ISBN and the larger real picture becomes the cover. Tick **Only look** first to see what it would take.
- **Covers from a gallery:** **Covers from a gallery** reads a gallery of cover pictures on another
  bitweaver site (images titled with the book's ISBN-13), matches them to books, shows the current cover
  beside the new one and replaces the ones you tick.
- **Extras:** a film, album, book, TV season or programme page has an **Extras** button beside its title. The button counts what is behind it by kind - for example **Featurettes (12) Extras (5)** - and shows only the kinds there are. It opens a
  panel over the top of the page body. With more than one kind of material the panel has a tab for each, and each
  tab has its own icons: a film's **Featurettes** tab (its bonus videos: pick a card for the details, **Play**
  swaps the film's own player for it and closes the panel, press the button again to go back to the film) has
  **Reload Featurettes**, and the **Extras** tab (the item's own images and those in its pictures folder - the same kind as the button's
  **Extras (n)** count; with only that kind there are no tabs and no heading) has
  **Add Pictures** and **Open pictures folder**. The edit icon at the top right of the page is the way to edit
  the item itself. The button is hidden when there is nothing to show and nothing the visitor could add. The
  list is also a page of its own (`extras.php?content_id=`), so it can be linked to.
  On a TV season (and a single-season show) the episodes are the page, shown without tabs; the season's featurettes
  and pictures are in the Extras panel.
- **Pictures folder:** an item's extra pictures (front, spine, back, inside pages, posters, booklet scans) live
  in an ordinary fisheye gallery, **Images / <Types> / <title>** (for example `Images / Books / <book title>`).
  **Add Pictures** makes the folder if it is not there yet and opens the normal upload with it already chosen.
  The folder behaves like any other gallery (layout, ordering, comments). On the item's edit page the **Images**
  tab lists the item's own images and the folder's, **Set as Thumbnail** works on either kind, and **Move to
  pictures** moves an image of the item's own into the folder; the tile is unaffected.
- A site that holds book pictures elsewhere can bring them in with a **Local Imports** script
  (see the liberty manual), which files them into these folders.

### Adding books from a list of ISBNs

**Add Books from ISBNs** (the plus icon on the Library gallery) is the quick way to add books that are not on
a spreadsheet - best done one author at a time.

1. Type or paste the ISBNs (one per line, or separated by commas or spaces; up to 20 at a time) and press
   **Look up**. Nothing is saved yet. Each ISBN is read from Open Library and listed with its title, authors
   and where it would be filed.
2. The list says whether the author has a gallery, will get one with this batch, or the book will be filed
   under the **Category** you gave (Fiction by default). An ISBN already in the Library cannot be ticked.
3. An ISBN Open Library cannot place gets a title and author box. Fill both in and press **Look up again**
   to load it from what you typed (its cover and details are still fetched where Open Library has any).
4. **Load the ticked books** adds them, with credits, cover, and the series Wikidata gives.

An author with two or more books gets a gallery of their own. When it is made, books of theirs already in the
Library are brought into it and taken out of the Category gallery they were sitting in, so the next Clarke
or Feist book moves the earlier one out of Fiction by itself. A book's own Category is not changed.

### Adding or correcting a book's details by hand

On a book's edit page the **Book Details** tab lists the details held for the book; each row has its own edit icon and the tab has an add
link for anything that is missing (pages, format, a publisher...).

- **ISBN:** the ISBN row shows the ISBN-13 and the ISBN-10. Add or edit it by typing either number, with or without hyphens; the other form is
  worked out and stored beside it, and a number whose check digit is wrong is refused. A book with no ISBN can be given one this way.
- **Reload from Open Library** (on the same page) then looks the book up by its ISBN and fills in what is blank: the Open Library ids, pages,
  format, language, publisher and a cover. It never replaces something that is already filled in.

- **Reload from Wikidata** (beside Reload from Open Library) asks Wikidata about the book through its author and adds, where the book has
  nothing yet, the series it belongs to with its number ("The Lord of the Rings, #1") and the work's Wikidata id. The same two details are
  written automatically when a book is filed into a series as it is loaded, so the book carries them even where Open Library has no series
  text. Like the Open Library reload it only fills blanks. It does not move the book between galleries; the series page does that. It needs
  the author to be a contact with a Wikidata item.

### Credits and contacts

Authors, editors, illustrators, translators and narrators are linked to Contact records. If a credit shows as
plain text, **Link Book Credits** (dry run first, then `?apply=1`) links every credit whose name resolves to one
contact. **Merge Contact Credits** moves one contact's book credits and other names to another when a person
was entered twice. A book's credited people appear on its page; a contact's page lists the books that credit
them.

### Pages that are not on the menu

The admin menu lists what is used day to day (**Link credits to contacts** is on it, with the authors and sheet loaders). These pages are kept, reached by their address under the package folder, because each is the
simplest way to do a job in bulk, or once, when a library is being set up on a new installation:

| Page | What it is for |
|---|---|
| `load_book_files.php` | Book Files from the Library: scan any set of books (a search, twenty a press) and write their ebook, audio book and other-file rows, and list the folders that hold no catalogued book. The workbenches do this per author or series as they open. |
| `load_various_authors.php` | Various Authors series: file every `SeriesCatalogue.csv` series in one pass (a dry run first). The Series workbench does one series at a time. |
| `load_book_covers.php` | Book Covers from a Gallery: bring covers in from another site's gallery whose images are titled with the book's ISBN-13. A one-off import when moving a library between sites. |
| `retag_book_authors.php` | Tag every contact credited as an author on a book or series with the Book Author type. A dry run unless `apply=1`. |
| `merge_contact_credits.php` | Move what the books hold against one contact onto another (an organisation made as a person by the authors pass, then made properly). `?from=<content_id>&to=<content_id>`; a dry run unless `apply=1`. |
| `mpeg2_tidy.php` | One-off library tidy: find video files still encoded as mpeg2 and re-encode them to h264/aac in an .mp4 before they are loaded; originals are moved aside, never deleted. Meant to be run in batches from cron. |
| `load_program.php?local=tutorials` | Load the courses of the Local Tutorials folder (and `?local=1` the Local Videos series). The Tutorial workbench does the same course by course. |

## Folder archives: PDFs and epubs kept where they are

A folder archive is a folder of PDFs and epubs (technical documentation, a games library, a collection of reference books) that is **loaded in place**:
the files stay where they are on disk and each one becomes a Book that links to its file. Deleting the Book removes only the link, never the file.
The **Documentation** and **Magazines** archives are built in; any other folder in the media storage folder can be registered.

**The Archive Workbench page** (admin menu, *Archive Workbench*) is where archives are managed. It lists the folders of the media storage folder that
already have a workbench or a loader of their own, with a link to each and, for an archive, what it loads its files as (Book, Magazine Issue, Image). For an archive it also links its **ISBNs and file details** page. To add an
archive, choose the folder under *Choose a folder* and press **Scan**: the scan only reads the folder's structure and reports what loading it would
make. Below the report, **Register this folder as an archive** takes a short code and the name of the top-level gallery. The archive then has its own
entry under *Folder archive workbenches* in the admin menu.

**An archive's workbench.** Its front page lists the topics, the first-level folders, and what is left to do in each:
1. **Make the top gallery** (once), then **make the galleries** for the folders named in the archive's `Catalogue.csv` (below). These are separate presses.
2. Open a topic and press **Load files**. Press it **once** and wait: a second press while the first is still running can make a second Book for the same file.
3. Image folders (maps, pictures, models) are filled by uploading a zip into the gallery rather than by Load files. A zip that starts with its own
   folder is uploaded into the gallery above it; a zip without a top folder is uploaded into the gallery it belongs to.

**`Catalogue.csv`** sits in the archive's folder, with the columns `Path` and `Type`. A row names a folder (`Rules/Character Sheets`) and says what its
files become: `fisheyebook` (each PDF or epub is a Book), `fisheyeissue` (each is a Magazine Issue, which has issue number, volume and date items instead of a Book's ISBN and authors; the Magazines archive uses this without a catalogue) or `fisheyeimage` (each is a plain Image). The deepest row wins for a folder and everything
below it, and a folder named Pictures, Models or Extras holds Images unless a row says otherwise. The rows also decide which galleries are made. A folder
with no row follows the folder names.

**ISBNs, people, publisher and date.** As a Book is made its file is read: the ISBNs (a row for each edition, the print edition first), the authors
and other credits an epub names with their roles (a PDF gives only its Author field), the publisher, and the date of the copy. Names are kept exactly as
written and placeholders such as "unknown" are skipped. Nothing a Book already holds is replaced. For books loaded before this existed, or whose file
could not be read at the time, the archive's **ISBNs and file details** page reads the files not yet seen, a press at a time, with *Keep going* to carry
on by itself. A file whose numbers may belong to other books is marked for a person to check instead of guessed.

**One book in several files.** A folder holding the same book twice (an epub and a PDF, or a second version named `... V2`) or the parts of one thing
(a model's manual and instructions) is held back from Load files and offered on the workbench front page as **Make Book**. That makes one Book titled for
the folder, with a row for each file labelled with what tells it apart (`EPUB`, `PDF`, `V2`, `Manual`), the ISBN of each file as an edition, and the
people, publisher and date of the first file that gives them. Separate books that merely share a folder are loaded one by one as usual. Two copies of a
book that differ only in their embedded details (the same text and pictures) are one book, not two editions: keep the copy with the better details.

**Magazines.** A magazine archive loads each PDF as a Magazine Issue. A scan carries no details of its own, but its name does: the **ISBNs and file details**
page of a Magazines archive reads each issue's file name (and the year or volume folder it is in) and adds the issue number, the volume and the cover date,
which also sets the date issues are sorted by. A name such as `Title No3610 - 1979-06-01`, `Title - Vol 29 No 01`, `Title 202508`, `Title - March 2022` or a
bare `7908` in a 1979 folder is understood; a name that says nothing leaves the field empty rather than guessing, and index volumes and extras are marked as such.
Nothing an issue already holds is replaced, and issues loaded after this are read as they are made. The issue's details panel shows its number, volume, date, publisher, printed title, frequency and cover price. An Issue also has fields for the publisher, editor, cover price,
frequency and the title as printed, which a file name cannot give. A title's folder may hold an **`IssueIndex.csv`** beside its issues, one row per issue with the columns
`Issue`, `Volume`, `Published`, `Publisher`, `Price`, `Frequency` and `Title as printed` (the facts whoever indexed the run recorded: who published it when, what it cost, how
often it came out, what the cover called it). The **Index sheets** section of the same page matches each issue to its row by issue number and adds what the issue lacks;
an issue that is not in the sheet is marked and left. A column may be empty for the years the sheet does not record, and nothing is assumed for them.

**A description that is only an advert.** A PDF's description is the start of its text. A line that repeats on many pages (a watermark, a running header or
footer) is left out of it, so a file stamped on every page with a web address no longer shows that as its description.

**Deleting.** A gallery's edit page has **Delete gallery and contents** for an administrator: it deletes the gallery, the galleries below it and the items
in them (the confirmation says how many first). An item that is also filed in a gallery outside the tree is only taken out of this one. A top-level gallery
cannot be deleted from here. Deleting a project Book on its own also deletes its file items, which exist only to be listed by it.

**Names with dots.** A file name may contain dots, including a title that ends in "...". Only a real `..` folder in a path is refused.

## Playing

Films, episodes and tracks play from links on their pages. Browsers play `.mp4` directly; for
`.mkv` and similar the browser may hand the file to a player or offer a download.

## Good to know

- **Deleting a music gallery doesn't delete its albums** - they're left unlinked, and the loader
  then won't offer their folders again. Delete the albums first (each album's edit page), or ask an
  administrator.
- Retagging in Picard then **Reload Tracks** is the normal way to correct album and track details.
- Loaders work in batches (20 films/shows, 10 albums, 10 people) to keep each page quick.

### Re-reading the text of a book

When a scanned PDF has been replaced by an OCR'd copy, the book still holds the text it had when it was loaded. Open the gallery's order page, tick the books, choose **Re-read text from file** and submit. The text of each file is read again and stored, the summary is replaced if the book had none (or only stray characters), and the book becomes searchable by its text. A file that still has no text is left as it was. Twenty books are done per press; press again for the rest.
