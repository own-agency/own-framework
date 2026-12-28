# Changelog

All notable changes to the OWN Framework theme. Newest first. The format
follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versioning
follows [semver](https://semver.org/).

Every change goes under **Unreleased** in the same pull request that makes it.
A release turns that section into a version (see CONTRIBUTING.md); the
release workflow uses that section as the release notes.

## [Unreleased]

## [1.9.4] - 2026-12-28

### Fixed

- Call to action without an image: the text now uses the full width of the
  card, so centring and right-aligning work. Long lines of text on such a
  block wrap later than before.

## [1.9.3] - 2026-12-28

### Changed

- Call to action: the image settings only show once an image is chosen, so it
  is clear the image is optional. Nothing on the website changes.

## [1.9.2] - 2026-12-28

### Changed

- Block settings use the same names everywhere ("Indeling", "Kleuren",
  "Focuspunt afbeelding"). The card heading level moved to "Geavanceerd".
  No setting was removed and nothing on the website changes.

### Fixed

- Blocks saved without the "Normaal" width class (core patterns, plugin
  patterns such as the Instagram feed's, content from before "Normaal"
  became the default, imports, and several of this theme's own templates and
  patterns) no longer break when the page is opened in the editor. Before,
  such a block was marked invalid; a group then lost its contents (heading,
  buttons) as soon as the page was saved. The editor now reads the width
  from the saved block itself. New blocks still start at "Normaal" (in
  posts, agenda items and stories at "Smal"). After this, re-saving such a
  page stores the width explicitly (`"align":""`) — the page looks the same.
- "Smal" on a theme block is kept when the page is opened and saved again.
  Before, the block turned back to "Normaal". Pages where this already
  happened are not changed; set "Smal" again there.
- "Smal" on blocks like Latest posts in a post, agenda moment or story is now
  saved. These blocks now show as "Normaal" in that editor, as they already
  did on the website.
- The agenda's month filter showed the total count for October, November and
  December.
- Filtering the agenda uses far fewer database queries.
- With a child theme active, the theme's post types, taxonomies, options
  pages and fields are loaded again.
- Live search: very long search terms are shortened, and a malformed request
  no longer causes a server error.
- On a network, the footer top bar only looks up the other sites when it
  shows the site switcher.

## [1.9.1] - 2026-12-24

### Added

- Admin notice with a button to install or activate Secure Custom Fields,
  which the theme requires.

### Changed

- After an update, each site rebuilds its URL rules once (no URLs change).

### Fixed

- Activating Secure Custom Fields on a new website no longer ends in a fatal
  error ("Cannot redeclare get_field()").
- Patterns for vacancies, agenda or FAQ are no longer offered on a site where
  that content type is switched off.
- The form block without a form shows its message to logged-in editors only,
  no longer to visitors.
- A button from a pattern that has no link yet stays off the website; it is
  still visible in the editor.
- Filtering the agenda, vacancies, news or stories and typing in the search
  field could show an older answer on a slow connection. The agenda list also
  keeps the search term in its address after filtering.
- In the editor the page title lines up with the blocks below it on wide
  screens.

## [1.9.0] - 2026-12-23

### Added

- Ready-made block patterns for the sections that come back on most sites:
  page header, content with side navigation, audience cards, image and text,
  features (4 or 6), contact closer, text with FAQ, and highlighted news,
  vacancies or agenda.
- Four full-page patterns (Homepage, Doelgroeppagina, Informatiepagina,
  Contactpagina) under "OWN Hele pagina's", offered when creating a new page.
- Section patterns are grouped as "OWN Sectie: …" (tekst en beeld, kaarten,
  actueel, contact en vragen).
- Section patterns for a call to action, photo gallery and step-by-step
  process.
- Inserting a full-page pattern into a page that already has a header adds
  only the sections; the second header is removed with a notice.

### Fixed

- The editor now matches the website on: sliders (including thumbnails),
  process step numbers, heading and text colour, and the video play button.
- A block of a switched-off content type says so in the editor instead of
  showing content the website never shows.
- PHP warnings in the editor preview of blocks without saved colour settings.
- Clicking a theme block in the editor made its spacing, colour and
  alignment disappear, so the page jumped. The page header never showed its
  padding in the editor. Both now stay as on the website.
- Undo after inserting a pattern or several blocks took one click per theme
  block. Inserting is now a single undo step.
- The theme no longer stops with a fatal error on WordPress 6.6.
- A PHP warning from the footer contact block on sites without social media
  links.
- Multisite pattern sync could overwrite a pattern a subsite had made itself,
  when it had the same title as one on the main site. Such a pattern is now
  left alone and the main site's pattern is added next to it.
- Agenda-koppeling: a moment that became recurring or incomplete in the
  calendar was moved to the trash. It now stays on the site as it was, and the
  sync log names it. Moments already in the trash can be restored by hand.

### Security

- SVG files that are added by sideload (REST raw or URL uploads, imports,
  `wp media import`) are now cleaned like normal uploads.
- The SVG cleaner is stricter about `DOCTYPE` declarations, script links and
  processing instructions such as `xml-stylesheet`. Files already uploaded
  are not changed.

### Changed

- Inserted patterns are fully editable: WordPress' content-only mode for
  unsynced patterns is off.

### Notes for the release

- Purge the page cache (Cloudflare, WP Rocket) after updating, so cached pages
  don't keep pointing at the old scripts and styles.
- Nothing is migrated: existing pages, fields and settings stay as they are.

## [1.8.2] - 2026-12-17

### Fixed

- Live search returned no results (an error 403) on sites behind a page
  cache such as Cloudflare once the cached page was older than about a day.
  The search sent a security code (nonce) that expires, and WordPress
  refused the expired one. The search no longer sends it; the search
  endpoint is public and gives every visitor the same results.

### Notes for the release

- Purge the page cache (Cloudflare, WP Rocket) after updating: pages cached
  before the update still load the old search script.

## [1.8.1] - 2026-12-17

### Changed

- Agenda calendar: the "Kleuren" panel of "Agenda resultaten" now names what
  each colour does in the calendar (Accentkleur, Achtergrond, Koppen, Tekst,
  Linkkleur) instead of "Agenda-kaart: …", and leaves out the date badge,
  which the calendar doesn't have. Saved colours stay as they are.

## [1.8.0] - 2026-12-17

### Added

- **Agenda: moments without their own page.** New switch "Eigen pagina" on an
  agenda moment (on by default, so nothing changes for existing moments).
  Off: the card in the agenda is not clickable, the moment's own URL
  redirects to the agenda, and it stays out of search and the sitemap. Meant
  for short items like a day off. A moment with signup always keeps its page.
- **Agenda-import** (off by default, switch per site on the developer page).
  Agenda → Importeren: upload an .ics export from Outlook or Google, see
  every item first, tick what goes on the site. Importing the same calendar
  again updates the moments instead of making duplicates, and an import never
  deletes anything. Settings for keywords → category, words that start
  unticked and times written in titles. New moments start without their own
  page. Also `wp own-agenda import <file> [--dry-run]`.
- **Agenda-koppeling** (off by default, switch per site). Set the school's
  calendar link once and the agenda follows it every hour: new items appear,
  changes come through, removed items go to the trash. Stops without changing
  anything when the calendar can't be fetched, is empty or suddenly has less
  than half its items. Never removes a moment that is locked, has signup or
  a reminder, or is already in the past. Status and log on Agenda →
  Koppeling, plus a Site Health check. Also `wp own-agenda sync`.
- **Agenda: calendar style.** "Agenda resultaten" gets a Weergave setting:
  Kaarten (as before, the default) or Kalender. Kalender shows one month at
  a time — a month grid where test weeks and vacations run on as bars, or a
  list per day — with previous/next month navigation and the category
  filters. Phones always get the list. A moment without its own page opens a
  small popup with its date and text; one with a page links to it. Periode
  and Maand leave the filter bar in this style, since you navigate by month.
  Works best for a full year planning, like an imported school calendar.
- **Agenda calendar: colours per category.** Every moment takes the colour
  of its category: test weeks and vacations as solid bars, single days as a
  tinted block with a coloured stripe, with a legend under the month. Each
  category gets a distinct colour automatically (all readable with white
  text); "Kleur in de kalender" on a category picks one of the theme colours
  instead. Clicking a moment opens a window next to it, like Outlook: date
  and time, categories, text and — for a moment with its own page — the
  same "Moment bekijken" link as on the cards.
- "Niet meer bijwerken vanuit de agenda" on an imported or linked moment:
  the editor takes over title and date, and the moment stays when it leaves
  the calendar. Content, image, signup and "Eigen pagina" are always the
  editor's, also without this switch.

### Changed

- Agenda-import and -koppeling: a one-day item with its end date in the
  title ("Kerstvakantie t/m 3 januari 2027", "Meivakantie t/m 9-5") becomes
  a period up to that date, with the "t/m …" taken out of the title. Many
  school calendars enter vacations this way. On by default, can be switched
  off under "Tijden en datums in titels"; a date before the item, more than
  120 days on, or text that isn't a date ("Groep 7 t/m 8") is left alone.
- Agenda-koppeling: words under "Niet overnemen" (internal appointments such
  as meetings) now also apply to the link. Those items no longer come in,
  and ones already on the site go to the trash — except locked moments and
  moments with signup.
- Agenda-koppeling: a moment from the calendar that an editor added to (own
  text, or "Eigen pagina" switched on) is kept when it leaves the calendar,
  instead of going to the trash.

### Fixed

- Agenda-koppeling: category rules that point at a category that doesn't
  exist no longer fail silently. The settings show which categories are
  missing and can create them on save (after checking for typos), and saving
  applies the rules straight away to moments from the calendar that still
  have no category — before, imported moments never got one afterwards.
- Agenda-koppeling: a calendar that comes in cut off (a broken connection,
  or a file over 5 MB) is refused instead of read: before, every item after
  the cut would have gone to the trash. A calendar with more than 3000 items
  is refused by the link and the import alike. Two syncs can no longer run
  at the same time.
- Agenda-import only updates moments the person importing may edit.
- Agenda calendar: the window of a password-protected moment no longer shows
  its text. A moment without its own page can no longer be opened by adding
  `?preview=true` to its address (only by someone who may edit it).
- The calendar and filter data of the agenda answer 404 once the agenda is
  switched off for a site on the developer page.
- Single site: the developer settings (content types, agenda features, Maps
  key) can no longer be changed through `wp-admin/options.php` by an admin
  who isn't a developer.
- Agenda calendar: a test week or vacation that starts on a busy day stays
  visible as a bar; only the days without room count towards "+n meer"
  (before, the whole bar disappeared). Long windows scroll instead of running
  off the screen, today is marked in the list view, quick month clicks can't
  show the wrong month, Cmd/Ctrl-click on a month opens a new tab, and the
  search term stays in the address. Browsers without popover support (Safari
  older than 17) no longer show every window open on the page.
- Agenda calendar: single days and multi-day bars have the same rounded
  corners, and those corners, the windows and the list rows follow Thema
  opties → Stijlen → Radius (square on "Geen"). The category stripe is cut
  off cleanly by the corner instead of bending along it.
- Agenda calendar, list view (always on phones): a period that began in an
  earlier month (a vacation from December, seen in January) sits under
  "Loopt nog" at the top instead of looking as if it starts on the 1st. The
  previous and next month are also linked under the list, so a long month
  doesn't need scrolling back up, and "Vandaag" scrolls to today — in the
  current month too.
- Agenda: a multi-day moment with an end date before its start date now ends
  on its start date instead of disappearing from every list.
- Archives: `?orderby[]=…`, `?order[]=…` or `?periode[]=…` in the address of
  the agenda, news, vacatures or verhalen archive gave a fatal error; the
  default sort is used instead.
- Agenda-koppeling: two syncs that started at the same moment could both
  run and create duplicate moments. Now only one gets through.
- Agenda-import and -koppeling: an item that appears twice in one calendar
  (same UID) comes in once; the copy is listed as skipped ("dubbel in de
  agenda").
- Agenda-import and -koppeling: an evening that runs past midnight (20:00 to
  01:00) stays one moment with times instead of becoming a two-day period.
- Agenda archive in calendar style no longer runs the card list's query it
  doesn't show.

### Security

- Agenda-import and -koppeling store titles as plain text, so markup in an
  external calendar can't reach the site, also when a super admin imports.
- The agenda upload only works when the import is switched on; with only the
  koppeling on, the upload endpoints refuse.
- Live search leaves password-protected pages out for everyone. Logged-in
  users could see their text, and the shared cache passed it on to visitors.
- The filter endpoints of the archives return at most 100 items per request
  (or the archive's own "Aantal" if that is higher).
- SVG uploads are always cleaned, whatever file type the browser reports.
  `.svgz` can no longer be uploaded, and animation tricks and disguised
  `javascript:` links are stripped.
- The build uses pnpm 11.11, which fixes three high advisories in pnpm
  itself.

### Notes for the release

- Editors see two new fields: "Eigen pagina" on every agenda moment (on by
  default) and "Kleur in de kalender" on agenda categories. Neither changes
  anything until used.
- Agenda-import and -koppeling are off on every site until switched on per
  site on the developer page. Sites that don't use them see no change.
- `.svgz` files can no longer be uploaded (existing ones in the media
  library stay).

## [1.7.3] - 2026-12-10

### Fixed

- Highlighted text (the "Markeren" option in the text toolbar) no longer
  runs over the neighbouring words or, when it wraps, over the line above
  or below — mostly visible on phones and in headings. The coloured box now
  scales with the text size and line height instead of using one fixed
  size everywhere.

## [1.7.2] - 2026-12-08

### Changed

- The play button on videos is bigger and easier to spot: 72px instead of
  48px on desktop (56px instead of 40px on phones), with a matching larger
  icon. Same colour and behaviour as before.

### Fixed

- A development copy (a git checkout of the theme) no longer checks for
  updates, so WordPress can't offer an update there that would replace the
  folder and wipe `.git` and uncommitted work. Live sites, installed from
  the release zip, update as before.

## [1.7.1] - 2026-11-26

### Fixed

- Theme description on the Themes screen: no more typos ("optimzed",
  "Wordpress"), and shorter.

## [1.7.0] - 2026-11-26

### Added

- **Updates through WordPress.** The theme now updates itself from GitHub
  releases via Netwerkbeheer → Updates (Dashboard → Updates on a single
  site), like the plugin OWN Instagram Feed. Install 1.7.0 once by hand; from
  then on each release shows up there.
- CI on every pull request (PHP lint, build, JS lint, version check) and a
  release workflow that builds `own-framework.zip` from a `vX.Y.Z` tag.

### Changed

- **Ontwikkelaar page rebuilt with WordPress' own React components**
  (cards, toggles, fields, notices), so it looks and behaves like the rest
  of wp-admin. Same settings and same storage: site switcher, content types
  per site and the Google Maps keys. New: a warning when leaving with
  unsaved changes, and "Onzichtbaar" on a content type that is already off.
- Requires WordPress 6.6 and PHP 8.0. The theme already used PHP 8 syntax;
  the header said 7.4.

## [1.6.0] - 2026-11-26

### Removed

- **Everything Instagram.** The feed is now the plugin OWN Instagram Feed
  (network-activate it before updating the theme): its block, the pattern
  "Instagram-feed met titel", the settings and the styling all come from the
  plugin, which works with any theme. Removed from the theme: the Instagram
  engine, the "Instagram-feed" block, the pattern, the Instagram section on
  the developer page, Thema opties → Instagram (now Instellingen →
  Instagram) and the Instagram card styles and icons.
- Blocks placed with the theme's old "Instagram-feed" block are converted to
  the plugin's block automatically, with the same settings; an existing
  connection is taken over without reconnecting.

## [1.5.0] - 2026-11-25

### Added

- **Hero: logo's naast de inhoud**: "Weergave" in the hero's Achtergrond
  panel (type "Geen — alleen kleur of verloop") gets a third option, "Logo's
  naast de inhoud", next to "Alleen inhoud" and "Afbeelding naast de inhoud".
  It shows one or more logos (a partner, a quality mark) to the right of the
  breadcrumb, title, text and buttons. Once logos are chosen, editors set
  the position (left or right of the content), the column split, the logo
  height in pixels (70% of that on mobile), next to each other or stacked,
  the spacing, horizontal and vertical alignment, the colour (original,
  grayscale, white or black) and whether to hide them on mobile. Logos keep
  their proportions and sit below the content on
  mobile. The former "Geen afbeelding" option is now called "Alleen inhoud".

## [1.4.0] - 2026-11-25

### Added

- **Pattern "Instagram-feed met titel"**: a ready-made section with a title
  on the left, a "Bekijk alle posts" button to the site's Instagram account
  on the right and the feed in a grid below. The button links to the
  connected account when the pattern is inserted; title, button text and
  feed settings stay editable.

### Changed

- **Instagram-feed block** without a connection or posts now shows the
  standard empty state ("Nog geen Instagram-posts") on the site instead of
  disappearing, so a title and button above it don't end up above nothing.
  In the editor it still says what's missing.

## [1.3.0] - 2026-11-25

### Added

- **Instagram-feed block**: shows the latest 3, 4, 6 or 8 posts of the
  Instagram account connected to the site. By default each post is a card
  like in the Instagram app (account name, photo or video cover, first two
  lines of the caption); "Alleen foto's" shows a square photo grid instead.
  Every post links to Instagram. Images are stored on the site itself, so nothing loads from Meta and
  the feed keeps working when Instagram's image links expire.
- **Developer page › Instagram**: one Meta app of OWN for every site. Per site
  you can create a single-use connect link for the school, connect yourself,
  refresh now or disconnect, and see the account, post count, last refresh,
  token expiry and errors. The site refreshes every hour and renews its token
  weekly. A broken connection keeps the last posts on the site and sends one
  e-mail.
- **Instagram relay** (`developer/instagram-relay/`): an optional Cloudflare
  Worker, so the Meta app needs one redirect URI for every
  installation instead of one per site or network. Set its address as
  Relay-URL on the developer page. It also answers Meta's deauthorize and
  data deletion callbacks, with a status page for the person who asked.
- **Thema opties › Instagram**: each site connects its own Instagram account,
  without network admin rights. Editors and administrators get access once
  (new capability `manage_theme_instagram`, switchable per role in User Role
  Editor). Shows the account, post count and problems in plain language, with
  buttons to connect, refresh, disconnect or make a connect link for whoever
  manages the account. Until OWN has set up the Meta app, the page says so.
- **Instagram data is removed automatically** when a site's connection has
  been invalid for 30 days (also after someone revokes the app or asks Meta
  for deletion). The developer page shows the date beforehand and
  "Automatisch ontkoppeld" afterwards.

## [1.2.0] - 2026-10-19

### Added

- **Vacature hero › Zoekveld › Tekstkleur**: the search field has its own text
  colour, separate from the hero's. The placeholder, search icon and clear
  button use a lighter tint of it. Unset, the text is the palette's contrast
  colour, so a hero with white text no longer gives white text on the white
  field.
- **Vacancy filters on mobile** open in a drawer that looks and works like the
  mobile menu, mirrored: slides in from the left over the header, fading
  backdrop, closes on Escape, backdrop or ×, page scroll locked while open.
- **Vacancy "Filters" button on mobile** restyled to match the sort button
  (white, rounded, gray text) with a filter icon; a round badge in the accent
  colour shows how many filters are active.

### Changed

- **Side padding on phones** (below 640px) is a fixed 1rem everywhere —
  header, topbar, page content, footer — instead of following the Stijlen
  spacing scale (24–36px). From 640px up nothing changes.
- **Mobile menu**: the active page is underlined instead of coloured. A
  parent's "Ga naar …" link is only marked when it is the current page.
- **Mobile menu**: "Snel naar:" only appears when the topbar menu has items;
  with no quick links and no CTA the bottom strip is left out.
- **Mobile menu**: the "Snel naar:" links are light gray pills in the menu's
  own text colour, instead of taking the topbar's colours (white text on a
  barely visible background when the topbar has light text).
- **Archive toolbars on phones** (news, agenda, vacatures, verhalen): the
  post count sits on its own line and the sort button is full width below it,
  on one line.
- **Long titles on phones** hyphenate instead of running off the screen. The
  breadcrumb stays on one line and truncates the current page with "…".
- **Vacancy card badges** are smaller on phones.
- **Buttons on phones** are a little smaller: padding at 75% and text at about
  94% of what Ontwerp sets (Elementen › Knop, Blokken › Knop and its style
  variations). Ontwerp and per-button settings in the editor are untouched.
- **Button hover** fades in more slowly (0.45s instead of 0.2s).

### Fixed

- Pages with a slider were laid out far wider than the screen on phones, so
  the browser zoomed out and the whole page looked tiny.
- Sliders with images broke on mobile on sites running Smush lazy load; slider
  images now skip lazy loading.
- The image slider with thumbnails broke when a tablet was rotated from
  landscape to portrait: the thumbnail strip stayed vertical and the
  thumbnails collapsed to a thin band until the page was reloaded.
- The search and menu icons in the mobile header didn't line up with the right
  edge of the content.
- A notification popup covered the bottom of the open mobile menu.
- Sticky columns kept sticking on phones once columns are stacked (below
  782px), sliding over the content beneath them.

[Unreleased]: https://github.com/own-agency/own-framework/compare/v1.9.4...HEAD
[1.9.4]: https://github.com/own-agency/own-framework/compare/v1.9.3...v1.9.4
[1.9.3]: https://github.com/own-agency/own-framework/compare/v1.9.2...v1.9.3
[1.9.2]: https://github.com/own-agency/own-framework/compare/v1.9.1...v1.9.2
[1.9.1]: https://github.com/own-agency/own-framework/compare/v1.9.0...v1.9.1
[1.9.0]: https://github.com/own-agency/own-framework/compare/v1.8.2...v1.9.0
[1.8.2]: https://github.com/own-agency/own-framework/compare/v1.8.1...v1.8.2
[1.8.1]: https://github.com/own-agency/own-framework/compare/v1.8.0...v1.8.1
[1.8.0]: https://github.com/own-agency/own-framework/compare/v1.7.3...v1.8.0
[1.7.3]: https://github.com/own-agency/own-framework/compare/v1.7.2...v1.7.3
[1.7.2]: https://github.com/own-agency/own-framework/compare/v1.7.1...v1.7.2
[1.7.1]: https://github.com/own-agency/own-framework/compare/v1.7.0...v1.7.1
[1.7.0]: https://github.com/own-agency/own-framework/releases/tag/v1.7.0
