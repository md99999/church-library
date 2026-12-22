# Church Library

A WordPress plugin for running a library shared by several churches: a catalog of books, music, DVDs, props and anything else you lend out, with check out / check in, shelf locations, reports, CSV import and role-based permissions.

**New to the library? Read the [User Guide (USER.md)](USER.md).** It covers everyday tasks (finding, checking out and checking in items, adding items, reports and stock-taking), administrator setup and troubleshooting, in plain language. The same guide is available in WordPress under *Library > User Guide*.

## Disclaimer: install and run at your own risk

**You install and run this plugin entirely at your own risk. The author accepts no responsibility or liability for any loss, damage or compromise that results from using it.**

Every effort has been made to write it safely (see *Security* below), but new vulnerabilities are discovered in software of every kind every day, and no website can be guaranteed secure. The plugin is provided as is, without warranty of any kind, under the GNU General Public License v3 or later. Test on a staging site first, keep backups of your database and files, keep WordPress, PHP, your theme and plugins up to date, and serve the site over HTTPS.

**Found a security problem?** Please report it privately by email to **sysop@maddogproductions.online**, not in a public GitHub issue. See [SECURITY.md](SECURITY.md) and *Reporting a vulnerability* below.

Deleting items and the *Delete all library data on uninstall* option erase data permanently and cannot be undone. Turning that option on requires ticking a warning box and typing `DELETE`; the server rejects the change otherwise.

## Features

- **Catalog** with title, description, notes, creator/author, publisher, media type, music sub-category and difficulty (music only), condition, liturgical use, classification, owned by, ISBN/identifier, barcode, cat #, church, building, room, location ID, number of copies, storage status, inventory notes, cost, acquired date and an image.
- **Item IDs** are generated automatically from the media type prefix and a sequence number, e.g. `BOOK-000123`, `MUSIC-000007`. The prefix is set per media type under *Library - List of Values*. When an item's media type changes (for example Books to DVD), it gets a new ID with the new prefix when saved; the old and new IDs are recorded in the audit log.
- **Data Tools** (*Library - Data Tools*):
  - The **Validate ID prefixes** button in *Library - Settings* checks the prefix setup itself (missing, malformed or shared prefixes) and counts mismatched IDs per media type, without changing anything.
  - *Item ID check* lists items whose ID prefix does not match their media type (items moved before 1.3.0, or a media type whose prefix was changed) and regenerates the ticked ones after you review the list and confirm. Up to 500 per run, all-or-nothing.
  - *Duplicate titles* lists catalog items with the same title **in the same media type** (ignoring capitals, accents, punctuation and a leading The/A/An; optionally close spellings too). Pick the record to keep and merge the others into it: its quantity becomes the total copies of all merged records, empty fields are filled from the others, loan history moves to it, the merged IDs and barcodes are noted in its inventory notes, and the other records are deleted. Runs in one database transaction; any failure changes nothing.
- **Archive and delete** on the item view and edit pages. *Archive* marks an item inactive and hides it from the catalog, reports, lookups, duplicates and check out, keeping its record and history; restore it from *Catalog > Archived items*. *Delete* permanently removes the item and its loan history after a confirmation box that the server checks. An item with copies checked out cannot be archived or deleted.
- **Locations**: church → building → room (each chosen from the List of Values and linked to its parent) → location ID. The location ID is free-form, so you can use an aisle-bay-shelf scheme such as `A-12-3`.
- **Check out / check in** desk with borrower name and contact, due dates, multiple copies per item, overdue highlighting, return condition and full loan history. Status changes between *Checked In* and *Checked Out* automatically; *Not Available* is set by staff.
- **Reports**: collection summary (by media type, church, building, status, condition, totals), currently checked out, overdue, circulation history by date range, an inventory/shelf list sorted by location, an **Inventory Checklist** and a **Missing Data Audit**. Every report can be downloaded as CSV or printed.
  - *Inventory Checklist* is a printable stock-taking sheet: one row per item with Item ID, Title, Creator/Author, Media Type, Cat #, Building, Room, Copies, Barcode and an empty *Found* box to tick on paper, plus *Counted by* and *Date* lines. Filter by church, building, room, media type and status; sort by location, cat #, title or Item ID; optionally start a new page for each room. The column headings repeat on every printed page, rows are never split across pages, and pages are numbered (page numbers need Chrome or Edge).
  - *Missing Data Audit* counts how many items are missing each of: image (none set, or the media file was deleted), creator/author, publisher, ISBN/identifier, description, classification, church, building, room, cat #, barcode and condition, then lists the items with the most gaps first and an *Edit* link for each (opens in a new tab). Filter by the missing field, church, building, room and media type.
  - Archived items are left out of every report. Each run shows at most 5,000 rows; narrow the filters for more.
- **List of Values** managed by admins: every dropdown (media types, music sub-categories, churches, buildings linked to a church, rooms linked to a building, classifications, liturgical uses, conditions and music difficulty levels) can be added to, renamed, reordered, hidden or deleted when unused. Starting values are seeded on activation.
- **CSV import** for existing spreadsheets (save the sheet as *CSV UTF-8*). Headings such as `Barcode`, `Cat #` (or `Call #`), `Title`, `Author's Name`, `Classification` and `Cost` are recognised automatically, with preview mode and duplicate skipping.
- **Full-width library pages** (Library - Settings > Page layout, on by default): the "Library - ..." pages use the theme's full-width / no-sidebar page template when it has one, and otherwise hide sidebar widget areas and widen the content. A template picked by hand in the page editor is never changed.
- **Title / ISBN lookup** on the item form. It shows matches already in your catalog and results from the online sources ticked in Library - Settings, and fills in title, author, publisher, ISBN, description and cover image. Built-in sources: Open Library (books), Google Books (books; optional API key), MusicBrainz + Cover Art Archive (CDs and recordings, with album art), Hymnary.org (hymn texts, authors, meter), IMSLP (public-domain scores, composer), Library of Congress (published sheet music, octavos and scores from its notated-music catalog; no key), Wikidata (films, DVD and VHS: title, year, director, description; free CC0 data, no key) and Discogs (music releases; needs a free personal access token or an app's consumer key and secret). Media Type comes first on the item form and decides which sources are searched: each media type's **Online lookup** choice in *List of Values* (Book, Movie / video, Sheet music / score, CD / recording, All sources, No online lookup, or Automatic, which guesses from the Music box and the type's name) picks the sources, in Settings order, and only those run. Types with no online source (Theatre Props, Posters) only check your catalog. Results are collated and ranked by how closely the title, and the author when one is typed, match. Author matching ignores word order, so "Tolkien, J.R.R." matches "J. R. R. Tolkien". If a source is over its quota or rejects its key, the lookup says so. IMDb has no free official API and TMDB was removed in 1.3.2 because its licence for this use is paid, so Wikidata is the movie source (it has no cover images). The enabled sources are credited in a "Lookup data from" footer on library pages and admin screens, and Google Books results and covers are also credited where they appear. Each can be switched on or off; only https requests go out, only staff can run them, and cover images come only from each source's allow-listed image host and are re-encoded before saving. Lookup sources are pluggable (see *Extending the lookup*).
- **Public catalog** page (`Library - Catalog`, shortcode `[church_library]`) with search and filters. It can be restricted to logged-in users.
- **Role permission matrix** in *Library - Settings*. Administrators always have full rights.
- **Audit log** of every change, check out, check in, import and export.

## Requirements

- WordPress 6.0 or newer
- PHP 7.4 or newer (tested on 8.5)
- MySQL 5.7+ / MariaDB 10.3+ with InnoDB

## Installation

> **Do not install GitHub's "Download ZIP" or a git clone directly.** GitHub names the folder after the branch (`church-library-main`), so a later proper install becomes a *second copy* of the plugin sharing the same tables, and the download carries development files (a clone also carries the `.git` folder with the whole project history) into your web root. Use a release zip, or build one as described in [Building the install zip](#building-the-install-zip).

1. In WordPress go to *Plugins → Add New → Upload Plugin*, choose `church-library-<version>.zip` and press *Install Now*. (Or unzip it and upload the `church-library` folder to `wp-content/plugins/` by SFTP. The folder must be named exactly `church-library`.)
2. Activate **Church Library**.
3. Go to **Library → List of Values** and add your churches and buildings. Review the media types and their ID prefixes.
4. Go to **Library → Settings** to choose whether the catalog is public and to adjust role permissions.
5. Optional: **Library → Import** your existing spreadsheet.

For step-by-step help after installing, see the [User Guide](USER.md) (also under *Library → User Guide* in the dashboard).

Activation creates these tables (using your site's table prefix, normally `wp_`):

| Table | Purpose |
| --- | --- |
| `wp_clib_items` | Catalog items |
| `wp_clib_loans` | Check out / check in history |
| `wp_clib_lov` | Admin-managed lists of values |
| `wp_clib_sequences` | Item ID counters per prefix |
| `wp_clib_audit` | Audit log |

The prefix is `clib_` with an underscore rather than `clib-`, because hyphens in MySQL table names must be back-quoted in every query and are not supported by WordPress's `dbDelta()`.

All schema and seed SQL lives in PHP (`includes/class-clib-db.php`); the plugin ships no `.sql` files.

After activating, open **Library → Settings** and check the **Installation health** box at the top. It should say *Nothing to fix*; press **Run web checks** once to confirm your server blocks the files it should.

## Building the install zip

There is no build step: no compiler, bundler or dependencies. The plugin is the source; it only needs packaging so that the zip holds **one top-level folder named `church-library`** and none of the development files. Use one of these.

### With git (same as the published releases)

From a clone of the repository:

```bash
git archive --format=zip --prefix=church-library/ -o ../church-library-1.5.7.zip HEAD
```

(Change the version number to match the `Version:` line in `church-library.php`.) This packs the last commit, not uncommitted edits, and `.gitattributes` keeps development-only files (`.gitattributes`, `.gitignore`, `.github/`, `tools/`) out of the zip. It works the same in Git Bash, PowerShell or a Linux/macOS terminal.

### With PHP, without git

If git is not installed (common on Windows), `tools/build-zip.php` does the same with nothing but PHP:

```bash
php tools/build-zip.php
```

It writes `church-library-<version>.zip` next to the plugin folder, taking the version from the plugin header, and prints the path, file count and size. Pass a path to write elsewhere: `php tools/build-zip.php C:\temp\church-library.zip`. It needs PHP's `zip` extension (sometimes switched off in a command-line PHP on Windows; the script says so and stops). It packs the **working tree**, uncommitted edits included, and skips `.git`, `.github`, `tools/`, `.gitignore`, `.gitattributes`, editor folders, logs and zips. Before writing, it checks the files against the list the installation health check uses (`CLIB_Health::MANIFEST` in `includes/class-clib-health.php`) and that every folder has its `index.php`, and refuses to build if they disagree. When you add a file to the plugin, add it to that list.

### Check the zip before uploading

Open the zip: it must contain exactly one folder, `church-library`, with `church-library.php` directly inside it. If you see `church-library-main/`, `.git/`, `.github/` or `tools/`, it is not a release zip.

### Automated checks (GitHub Actions)

Every push to `main` and every pull request runs `.github/workflows/ci.yml`:

- **PHP tests**: each `tools/tests/*-test.php`, with plain PHP. Run one locally with `php tools/tests/<name>-test.php`.
- **Plugin Check**: builds the zip with `php tools/build-zip.php`, unpacks it and runs the official [WordPress Plugin Check](https://wordpress.org/plugins/plugin-check/) on exactly what ships. The built zip is attached to the run for 7 days.

Plugin Check errors fail the run; warnings appear as annotations on the pull request. The one ignored code is `hidden_files`, because the per-folder `.htaccess` files are a deliberate defence and the plugin is not published on WordPress.org. `readme.txt` holds the headers Plugin Check and WordPress read: keep its `Stable tag` equal to the `Version:` in `church-library.php`.

The workflow has a read-only token and pins every action to a commit SHA.

### If someone already installed a raw download

*Library → Settings → Installation health* (and a notice on the Plugins screen) will say so. To fix it: deactivate the plugin, delete or rename the wrongly named folder (library data is in the database and is kept; check that *Delete all library data on uninstall* is **off** before using *Delete* on the Plugins screen), upload the proper zip, and activate it again.

## Pages

### Website pages (front end)

Activation creates one WordPress page per task, each holding a shortcode. Team members can do their everyday work from these pages without opening the WordPress dashboard. A navigation bar on every library page shows only the pages the visitor is allowed to open.

| Page | Shortcode | Who can open it |
| --- | --- | --- |
| Library - Catalog | `[church_library]` | Everyone when *Public catalog* is on, otherwise logged-in users with *View catalog* |
| Library - Check Out | `[clib_checkout]` | *Check out / check in* |
| Library - Check In | `[clib_checkin]` | *Check out / check in* |
| Library - Add or Edit Item | `[clib_manage]` | *Add & edit items* |
| Library - My Loans | `[clib_my_loans]` | Logged-in users with *View catalog* (loans linked to their account) |
| Library - Reports | `[clib_reports]` | *View reports* |
| Library - How To | `[clib_howto]` | Same as the catalog: a plain-language guide for team members |

Existing pages are reused and never overwritten. If a page is deleted or renamed, press **Create / repair library pages** in *Library - Settings*. Add the pages you want to a menu under *Appearance*.

Every page checks access on the server before rendering anything. Every form posts back to its own page with an action-bound nonce, and the handler checks the nonce and the capability again before it does anything.

When checking an item out you can enter a site username or email. The loan is then linked to that account and shows on the borrower's *Library - My Loans* page.

### Admin screens

Under the **Library** menu in the dashboard:

| Screen | Required permission |
| --- | --- |
| Library - Catalog | View catalog |
| Library - Add Item / Edit Item | Add & edit items |
| Library - Check Out / In | Check out / check in |
| Library - Reports | View reports |
| Library - List of Values | Manage lists of values |
| Library - Import | Import CSV |
| Library - Data Tools | Delete items (merging and fixing IDs also need Add & edit items) |
| Library - Settings | Administrator only |
| Library - Audit Log | Administrator only |
| Library - User Guide | View catalog |

Deleting items, importing, lists of values, settings and the audit log are available only in the dashboard.

## Roles and permissions

Default permissions (editable in *Library - Settings*):

| Role | View | Add & edit | Delete | Check out / in | Reports | Import / export | List of Values |
| --- | :-: | :-: | :-: | :-: | :-: | :-: | :-: |
| Administrator | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Church Librarian | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Editor | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Author | ✓ | ✓ | | ✓ | ✓ | | |
| Contributor | ✓ | ✓ | | ✓ | ✓ | | |
| Subscriber | ✓ | | | | | | |
| Public (not logged in) | ✓ when *Public catalog* is on | | | | | | |

Permissions are stored as real WordPress capabilities (`clib_view`, `clib_manage_items`, `clib_delete_items`, `clib_circulate`, `clib_reports`, `clib_import`, `clib_manage_lists`, `clib_bulk_edit`), so they also work with role-editor plugins.

### Church Librarian role

The plugin adds a **Church Librarian** role (`clib_librarian`) for the people who run the library. It holds WordPress's `read` capability (the same as Subscriber) plus every library capability above, including *Bulk edit locations*. It never holds `manage_options`, so *Library - Settings* (and the permission matrix in it), the *Audit Log*, the installation health check and all WordPress settings stay with administrators. It also has no `edit_posts`, `upload_files`, `edit_users`, `promote_users`, `unfiltered_html` or plugin and theme capabilities.

- The role is created on activation, or on the first page load after updating to 1.5.0. Its library capabilities can be trimmed in the permission matrix like any other role, and an update does not refill them.
- On every dashboard load and every matrix save, any capability other than `read` and the library capabilities is removed from the role, so a role-editor plugin or a hand edit cannot turn it into an administrator by another name.
- On uninstall, users who still have the role are moved to Subscriber and the role is deleted.

**Who borrowed what is visible only to Administrators (`manage_options`) and the Church Librarian role.** That covers borrower name, email and contact, the *Checked Out By* field, the check-in lists, loan history, the borrower columns of the *Currently checked out*, *Overdue* and *Circulation history* reports (on screen and in CSV), and the name in check-out and check-in confirmations. It is a fixed rule in `CLIB_Perms::can_see_borrowers()`, not a matrix capability, so it cannot be granted to Editor, Author, Contributor or Subscriber by mistake. Those roles can still check items in and out and run reports if the matrix allows; they just don't see who has an item. Guests never do. *My Loans* shows each signed-in user only their own loans.

## Security

### Reporting a vulnerability

If you find a security issue, please **email it privately to sysop@maddogproductions.online**. Do not open a public GitHub issue or pull request for it, and please do not publish details until a fixed version is released. Include the plugin version, steps to reproduce, and what an attacker could do. See [SECURITY.md](SECURITY.md) for the full policy.

### How the plugin is protected

The plugin was built to be safe on a public church website:

- **SQL injection**: every query uses `$wpdb->prepare()` or `$wpdb->insert()/update()` with formats. Table and column names come from fixed whitelists, `LIKE` values go through `esc_like()`, and sort columns/directions are whitelisted.
- **Public catalog search** (the search box and filters on *Library - Catalog*, open to guests when the catalog is public): the term is cut to 800 bytes before any processing, then sanitised (tags, percent-encoded octets, control characters and null bytes removed, invalid UTF-8 dropped) and capped at 100 characters; filters are integers or whitelisted values and arrays are rejected. The term is only ever a bound `LIKE` value after `esc_like()`, never SQL text, a file path or a command. Guests cannot search barcodes (staff-only data). A raw term over 400 bytes (more than the 100-character box can send) is refused with HTTP 400 before it is sanitised. Searches are limited to 60 a minute per IP address (per user when logged in), counted under a keyed hash so raw IPs are not stored; over the limit the catalog page answers HTTP 429 with `Retry-After` before the theme renders anything. Searches that look like probes (SQL injection, script tags, path traversal, template or JNDI strings) are logged when 5 arrive from one address within 10 minutes; they are not blocked, since they cannot do anything and real titles can contain an apostrophe. See *Bot protection* below for the settings. Page links are rebuilt from the sanitised values only, never echoed from the request URL, and database errors are never shown to visitors (they go to the Audit Log, at most once an hour). The tests in `tools/tests/` check all of this.
- **Bot protection** (`CLIB_Guard`, added in 1.4.3): every front-end POST form (check out, check in, add/edit item, archive, delete, report export) carries a **honeypot** field hidden from people (off-screen, `aria-hidden`, not in the tab order, `autocomplete="off"`) and a **timing token**, `<time>.<HMAC-SHA256>`, signed with a key derived from the WordPress nonce salt and bound to the form action and user ID, so it cannot be forged, edited, moved to another form or reused by another account. A form is refused if the honeypot has a value, the token is missing, malformed or mis-signed, it was sent sooner than a person could fill it in (3 seconds; 1 second for check out and check in, where barcode scanners are fast), or it is older than a day. The refusal does not say which check failed. Refusals, search rate-limit hits and probe bursts are written to the Audit Log as `bot_form`, `search_limited` and `search_probe` with a **keyed hash of the IP** (`h:` + 16 hex characters) instead of the address. Logging is throttled to one entry per client, event and reason per 10 minutes and to 30 entries an hour site-wide, so a flood cannot fill the database. Every limit can be set in `wp-config.php` and is clamped to a safe range:

  | Constant | Default | Range | What it does |
  |---|---|---|---|
  | `CLIB_FORM_MIN_SECONDS` | 3 | 0-60 | Minimum seconds before an item, export, archive or delete form may be sent |
  | `CLIB_FORM_MIN_SECONDS_CIRCULATION` | 1 | 0-60 | Same for check out and check in |
  | `CLIB_FORM_MAX_AGE` | 86400 | 600-172800 | Oldest form accepted, in seconds |
  | `CLIB_FORM_HONEYPOT` | 1 | 0-1 | 0 turns the honeypot off |
  | `CLIB_SEARCH_RATE_LIMIT` | 60 | 0-10000 | Catalog searches per window per IP (per user when logged in); 0 turns it off, for example behind a proxy that gives every visitor the same address |
  | `CLIB_SEARCH_RATE_WINDOW` | 60 | 10-3600 | Rate limit window, in seconds |
  | `CLIB_SEARCH_MAX_BYTES` | 400 | 100-2000 | Longest raw search term accepted |
  | `CLIB_SEARCH_PROBE_THRESHOLD` | 5 | 1-1000 | Probe searches from one client that trigger a log entry |
  | `CLIB_SEARCH_PROBE_WINDOW` | 600 | 60-86400 | ...within this many seconds |
  | `CLIB_SECURITY_LOG_MAX_PER_HOUR` | 30 | 1-1000 | Security log entries per hour, site-wide |

  Each also has a filter, `clib_guard_<key>` (for example `clib_guard_search_limit`), applied after the constant; the 1.4.1 filter `clib_catalog_search_rate_limit` still works. A full-page cache in front of WordPress serves cached search pages without reaching these checks; that is fine, as cached pages cost nothing to serve.
- **CSRF and authorisation**: every state-changing action is a POST to `admin-post.php` (or back to a library page on the front end) with an action-bound nonce (per item for deletes), followed by a capability check before any input is read. The nonce protects against cross-site request forgery only; permission always comes from a WordPress capability check. The code that performs each restricted action checks the capability again (`CLIB_Perms::require_caps()`, fails closed), so showing a button only to some roles is never what protects an action. The AJAX lookup has a nonce and a capability check, and no `nopriv` handler. `tools/tests/capability-checks-test.php` fails if any of these checks is removed.
- **Input validation**: all input is unslashed, sanitised, stripped of control characters and null bytes, and cut to the column's maximum length, so oversized or appended strings are truncated rather than stored. Enumerations (status, condition, difficulty, list types, report names) are whitelisted. IDs that reference lists are checked to exist in the right list, and a building must belong to the selected church.
- **Output escaping**: everything is escaped at output (`esc_html`, `esc_attr`, `esc_url`, `esc_textarea`). Admin notices are stored server-side per user and never reflected from the URL. Admin JavaScript inserts remote data with `textContent` only.
- **Media Library**: users who hold WordPress's own `upload_files` capability (administrators, editors and authors by default) choose item images with the standard WordPress Media Library picker, so uploads there follow WordPress's own file type, size and permission rules. The chosen attachment ID is checked again on save: the user must hold `upload_files` and be able to read the attachment, and it must be a JPG, PNG, GIF or WebP image. Church Librarians deliberately lack `upload_files` and use the checked upload below instead.
- **Uploads**: images must be JPG, PNG, GIF or WebP, are checked by extension, real MIME type (`wp_check_filetype_and_ext`) and image header (`getimagesize`), are limited to 5 MB, and are then **re-encoded** through the WordPress image editor. Re-encoding strips EXIF/GPS data and anything appended to the file. Files are stored by `wp_handle_upload()`, which sanitises names and prevents path traversal, in `uploads/church-library/`. That folder gets an `index.php` and an `.htaccess` that disables script execution.
- **CSV import** accepts only `.csv` text files up to 5 MB / 5,000 rows, rejects binary or zipped content, and reads the temporary file in place without moving it anywhere web-accessible.
- **CSV export** neutralises spreadsheet formula injection in every column. All CSV downloads are written by `CLIB_Util::csv_row()`: a cell that starts with `=`, `+`, `-`, `@` (or a full-width form), a tab or a line break, even after spaces or invisible characters, gets a leading `'`, and so does a formula after a semicolon or line break inside a cell. Quotes are always doubled, so a cell cannot break out into new cells. Import removes the added `'` again, so an export can be re-imported unchanged.
- **CSV import** lists cells that look like formulas, in every column including ignored ones. They are stored as plain text, never run.
- **API keys** (Google Books, Discogs) are validated against each service's key format, never shown again on the settings page, and sent only over https to the fixed address of their own service, in a request header where the service allows it (Google Books `X-goog-api-key`, Discogs `Authorization`). A request that carries a key never follows a redirect, because WordPress would resend the header to whatever host the redirect names. Remote data is re-validated field by field: ids and poster names must match strict patterns, cover URLs are rebuilt server-side on allow-listed hosts, and text is sanitised before it reaches the browser.
- **Destructive actions** (delete, archive, merge, Item ID fixes) each need an action-bound nonce, the matching capability, and, for delete, merge and fixes, a confirmation box checked on the server. Merges, ID fixes and deletes run inside database transactions with row locks and roll back on any failure.
- **Outbound requests**: the lookup can be turned off in settings. It uses `wp_safe_remote_get()` with short timeouts and a size limit, is limited to 30 lookups per user per 5 minutes, and caches results. Cover images are never downloaded from a URL sent by the browser: the server rebuilds the URL from a numeric cover ID and checks the host against the provider's allow list. The download stops at 5 MB plus one byte, follows at most 3 redirects, and every hop is checked against internal addresses.
- **Race conditions**: Item IDs are allocated atomically (`LAST_INSERT_ID(expr)`), and check-outs lock the item row so two desks cannot lend the last copy at the same time.
- **Direct access**: every PHP file exits unless loaded by WordPress, every folder has a "silence is golden" `index.php`, every folder of PHP files has a deny-all `.htaccess`, `assets/` serves only CSS, JS and images, and the top-level `.htaccess` refuses hidden paths (`.git/`, `.github/`, `.env`) and non-asset files (`.md`, `.sql`, `.json`, `.log`, `.zip` ...) on Apache. This holds even if someone uploads a raw repository copy instead of a release zip.
- **Installation health check** (*Library - Settings*, administrators only): checks the plugin folder name, other copies, a `.git` folder, GitHub workflows (`.github/`) and other development files, files that are not part of the release, missing `index.php` / `.htaccess` / `ABSPATH` guards, PHP, WordPress and database versions, the library tables, InnoDB and schema version, the image upload folder, HTTPS, on-screen PHP errors and the lookup configuration. **Run web checks** (nonce-protected POST) also asks the site whether it serves `README.md`, `.git/HEAD` and (when present) a `.github/workflows` file, and tests an outgoing https request to api.wordpress.org. All checks only read, and every result is escaped when shown.
- **Audit log** with user, time and IP (`REMOTE_ADDR` only, as forwarded headers can be spoofed). A failed write is reported to the server's PHP error log (action name only). *Tools > Erase Personal Data* also removes the borrower's name from the check-out and check-in entries of the anonymised loans.
- **Staff-only data**: barcode, cost, acquired date, notes and inventory notes are shown only to roles that can check out, edit items or run reports, on the public catalog and in the dashboard alike. View-only roles (by default Subscriber) cannot see them or search by barcode.
- **Uninstall** removes capabilities. It only drops tables if *Delete all library data on uninstall* is ticked, which an administrator can only turn on by ticking a warning box and typing `DELETE` (checked on the server behind a nonce and `manage_options`, and recorded in the audit log).

### nginx

nginx ignores `.htaccess`. Add rules like these to your server block:

```nginx
location ~* ^/wp-content/plugins/church-library/(.*/)?\. { deny all; }
location ~* ^/wp-content/plugins/church-library/tools/ { deny all; }
location ~* ^/wp-content/plugins/church-library/.*\.(php|md|txt|json|sql|log|lock|zip)$ { deny all; }
location ~* ^/wp-content/uploads/church-library/.*\.(php\d?|phtml|phar|pl|py|cgi|sh|html?|js|svg)$ { deny all; }
```

## Extending the lookup

The lookup is designed for more sources (for example sheet-music publishers). Implement `CLIB_Lookup_Provider` and register it:

```php
add_filter( 'clib_lookup_providers', function ( $providers ) {
	$providers[] = new My_Music_Provider();
	return $providers;
} );
```

A provider returns normalised results (`title`, `creator`, `publisher`, `year`, `identifier`, `description`, `cover_ref`, `cover_thumb`) and builds cover URLs itself from `cover_ref`, restricted to the hosts in `allowed_hosts()`. All provider output is sanitised again before it reaches the browser.

## Directory layout

```
church-library.php        Plugin bootstrap
uninstall.php             Uninstall cleanup
includes/                 Data model, validation, permissions, lookup, import, reports, health check
admin/                    Admin controller and screen templates
public/                   Front-end shortcode
assets/                   CSS and JavaScript
tools/                    Build script and tests (development only; not in release zips)
.github/workflows/        CI: tests and Plugin Check (development only; not in release zips)
SECURITY.md               How to report a vulnerability
USER.md                   User guide (also shown under Library > User Guide)
```

## Changelog

### 1.5.7
- **CSV formula injection: a bypass closed.** Exports already put a `'` in front of cells that start like a formula. But they were written with PHP's default backslash escape, which leaves the quote in a stored `\"` undoubled. A title such as `x\",=1+1,\"` therefore broke out of its cell, and Excel read `=1+1` as a new, live cell. Rows are now written with no escape character (RFC 4180), and import reads them the same way, so a cell ending in a backslash no longer swallows the next column.
- **More disguises covered.** The check now looks past no-break and zero-width spaces, direction marks, control characters and a BOM, and knows the full-width forms of `=`, `+`, `-` and `@`. A formula after a semicolon or line break inside a cell also gets a `'`, because Excel splits a CSV on `;` in regions that use it as the list separator.
- **One way out.** The catalog export, music template and all report downloads write through `CLIB_Util::csv_row()`, which protects every cell. A test fails if any other code calls `fputcsv()`.
- **Exact round trip.** Text that really starts with an apostrophe and a formula character (`'=x`) now survives export and import.
- **Import warning.** After an import or preview, the Import page lists cells that look like formulas, with line and column, including columns the import ignores. Nothing is blocked: they are stored as plain text. The count goes in the Audit Log.
- New test `tools/tests/csv-injection-test.php`.

### 1.5.6
- **Capability checks travel with the action.** Every request handler already checked a nonce and the capability before acting (admin-post `guard()`, the front-end `handle()`, the lookup AJAX call). The code that performs each restricted action now checks the capability itself too, through `CLIB_Perms::require_caps()`, which fails closed (guests, an empty list or a non-string capability are refused). So a new caller, a hook or a future code path that forgets its own check still cannot act for a user who lacks the permission, and a hidden button is never what protects an action. Covered: `CLIB_Items::save_from_request()`, `archive()`, `restore()`, `delete()`, `handle_image_upload()`, `sideload_image()`; `CLIB_Lookup::import_cover()`; `CLIB_Loans::checkout()` and `checkin()`; `CLIB_Tools::fix_ids()` and `merge()`; `CLIB_Bulk::prepare()` and `apply()`; `CLIB_LOV::update()` and `delete()`; `CLIB_Settings::save()` and `CLIB_Perms::save_matrix()` (`manage_options`); and the CSV downloads `CLIB_Export::send()`, `send_music_template()` and `CLIB_Reports::send_csv()` (403 when refused). Nonces stay in place for CSRF protection only; they are never treated as authorization.
- **CSV import permissions.** Until now *Import / export CSV* alone let a role create items, overwrite existing items ("Update items whose Item ID already exists") and add Classifications. Saving an import now also needs *Add & edit items*, and "Add unknown classifications" needs *Manage lists of values*. A preview (dry run) still needs only *Import / export CSV*. The Import page hides the options a user cannot use; the server enforces them either way. With the default matrix nothing changes, because Editors hold all three.
- List-of-values and settings saves now report a refused or failed save instead of always saying "Saved".
- New test `tools/tests/capability-checks-test.php`: runs the gated functions as users without the capability (refused, no query prepared), checks the import rules, and reads the source so that every admin-post action keeps `guard()` with a known capability as its first step, every front-end action has a capability in `ACTIONS` checked before it runs, no AJAX or admin-post action is open to guests, and every gated function keeps `require_caps()` as its first statement.

### 1.5.5
- **Borrower privacy: only Administrators and Church Librarians see who borrowed what.** Until now anyone with *Check out / check in* (by default Editor, Author and Contributor) saw borrower names, email and contact, and anyone with *View reports* saw borrower names in reports and CSV exports. An optional *Borrower names* setting could also show names to view-only users. Now `CLIB_Perms::can_see_borrowers()` allows only `manage_options` and the `clib_librarian` role, and every screen uses it: front-end item page and Check In page, dashboard item page (current loans and loan history), Check Out / In desk, report sections and their CSV export, and the check-out and check-in confirmation messages. Other circulation roles keep their access to check items in and out, without the borrower columns.
- The *Borrower names* setting (`show_borrowers`) is removed and purged from the stored settings on upgrade.
- New test `tools/tests/borrower-visibility-test.php` (roles, report columns, and a scan that every template printing borrower data is gated).

### 1.5.4
- **Automated checks**: every push and pull request now runs the PHP tests in `tools/tests/` and the official WordPress Plugin Check on the built zip (GitHub Actions, read-only token, actions pinned to commit SHAs). See *Automated checks* under *Building the install zip*.
- CSV import no longer calls `seems_utf8()`, deprecated in WordPress 6.9; it uses `wp_is_valid_utf8()`, with `mb_check_encoding()` on older versions.
- New `readme.txt` with the standard WordPress headers (Requires, Tested up to, Stable tag, License). It is part of the release file list checked by the installation health check, and web requests for it are denied like the other text files.
- Code tidy-ups from Plugin Check (no behaviour change): table names held in variables inside `prepare()`, the catalog sort menu echoed from an escaped variable, and a translators comment.
- **Item images from the Media Library.** Users who can use the WordPress Media Library (`upload_files`: administrators, editors, authors) get a **Choose from Media Library** button on the item form, using WordPress's own picker. The chosen image is re-checked on save (permission, attachment, JPG/PNG/GIF/WebP). Church Librarians, who deliberately lack `upload_files`, keep the checked direct upload, which also lands in the Media Library.
- **Installation health: GitHub workflows and development files.** A new check reports a `.github` folder (GitHub Actions workflows, listed by name), `tools/`, `.gitattributes`, `.gitignore` or `.wp-env.json` in the plugin folder, and the Plugins-screen notice includes it. *Run web checks* also tests whether a workflow file can be downloaded. New test `tools/tests/health-dev-files-test.php`.
- CSV import also checks the file type with WordPress's `wp_check_filetype()`.
- **Clean Plugin Check**: zero errors and zero warnings. Every query on the plugin's own tables was reviewed (fixed table names, whitelisted columns, placeholders) and each is annotated for the scanner; direct-query and caching notices are switched off per file with the reason. CI ignores only `hidden_files` (the `.htaccess` deny files) and `unexpected_markdown_file` (USER.md is the dashboard User Guide).

### 1.5.3
- **Bulk edit: Media Type.** The Catalog's bulk edit can now change the Media Type of ticked or filtered items, alone or together with Church, Building and Room.
- Every item that changes type gets a **new Item ID** from the new type's prefix and sequence (the same `CLIB_Items::recode()` used when one item's type is changed). Items already of that type are left alone. Moving to a non-music type clears Music Sub-category and Difficulty Level.
- The confirmation screen shows how many items change type, how many lose music fields, a reprint warning, and a table of current and expected new Item IDs (numbers are reserved only when applied). After applying, the final old → new list is shown as a notice and each change is in the Audit Log (`item_recode`), plus the `bulk_edit` summary.
- Safety: the media type must be an active List of Values media type (digits only, checked again at apply time); type changes are capped at 500 items per edit; the moving rows are locked (`SELECT ... FOR UPDATE`) and the type change, music-field clearing and new IDs run in one transaction that rolls back completely if any new ID cannot be given.
- New test `tools/tests/bulk-media-test.php`.

### 1.5.2
- **Search J.W. Pepper** link under Title on the item form, shown only for sheet music / score media types (Music). It opens J.W. Pepper's public catalog search (no account needed) in a new tab with the typed title, so staff can copy composer, arranger, voicing and publisher by hand. The plugin never requests, reads or stores J.W. Pepper pages, so no API key, scraping or terms issue.
- The address is a fixed constant (`CLIB_Lookup::PEPPER_SEARCH`), checked again in the browser before use; the title is sent as one encoded query value with control characters removed and a 200-character cap; the link uses `rel="noopener noreferrer"`, so the store cannot reach the form and does not see the library's address.

### 1.5.1
- **Library of Congress** lookup source for published sheet music, octavos and scores (the loc.gov JSON API's notated-music search; free, no key). Title search only; keeps catalog records of notated music and skips collection pages and recordings; composer / arranger, publisher, year and a link to the record are filled in. Calls are spaced 3 seconds apart to stay under the API's limit of about 20 a minute, and a 429 is explained in plain words. Off by default: the API only covers the sheet music the Library has digitized (mostly 19th and early 20th century), so it rarely finds modern octavos. Tick it in Settings to use it.
- **Music means sheet music and scores**: the Music media type searches only Hymnary.org and IMSLP, plus the Library of Congress when it is ticked in Settings. MusicBrainz and Discogs (CDs and albums) are now *CD / recording sources*, used by media types set to that choice or named like CD / Album / Recording / Vinyl (Automatic; CDROM is not a CD).
- **Add Item: Media Type comes first**, above Title, and the lookup is based on it. Each media type has a new **Online lookup** setting in *Library - List of Values > Media Types*: Automatic (default), Book sources, Movie / video sources, Sheet music / score sources, CD / recording sources, All sources or No online lookup. Automatic uses the Music box (sheet music / scores), then the type's code and name: Books / Magazines / Bibles / Hymnals to book sources, DVD / VHS / Blu-ray / video to Wikidata, CD / Album / Recording / Vinyl to MusicBrainz and Discogs, Theatre Props / Posters / costumes / banners to no online lookup, anything else to all sources. The page shows what Automatic chose.
- Only the matching sources run. The old fallback to every other source when the matching ones found nothing is gone, so a DVD lookup no longer returns books.
- The Look up buttons wait until a media type is chosen, and a line under Title names the sources that will be searched. The code button reads **Look up ISBN** for books, **Look up barcode** for CDs and video, and **Check catalog** where no online source can search by that code (for example Wikidata has no barcode search). Changing the media type clears results from the previous one.
- The server enforces the same rules: a lookup without a valid media type is refused, the media type's sources are decided from its stored entry (never from the browser), the lookup kind is whitelisted on save and on read, and ISBN / barcode lengths follow the media type (books 10 or 13 with an `X` check digit allowed only at the end of an ISBN-10; music and video 12 or 13 digits).
- Database version 7 adds `lookup_kind` to the List of Values table; it is added automatically on update.
- Fixed a PHP parse error on *Library - Settings* in 1.5.0 (an unescaped apostrophe in the role permissions text).
- New test `tools/tests/lookup-category-test.php`.

### 1.5.0
- New **Church Librarian** role for the people who run the library: every library permission (catalog, add and edit, delete, check out and in, reports, import and export, List of Values, bulk location edits, Data Tools) on top of Subscriber's access to WordPress. Settings, the permission matrix, the Audit Log and all WordPress administration stay with administrators. See *Roles and permissions > Church Librarian role*.
- Any capability outside `read` and the library capabilities is stripped from the role on every dashboard load and matrix save. On uninstall, librarians are moved to Subscriber before the role is removed.
- The **Admin** link in the library pages' menu now shows for library staff without `edit_posts` (such as Church Librarians), not only for Contributors and above.
- New test `tools/tests/librarian-role-test.php`.

### 1.4.3
Bot protection for the public library pages (`CLIB_Guard`, see *Security > How the plugin is protected*).
- Every front-end POST form now has a hidden **honeypot** field and an HMAC-signed **timing token** bound to the form and user. Forms filled by bots, sent too fast (3 seconds; 1 second for check out and check in), forged, moved between forms or older than a day are refused with a plain message that does not say which check failed (HTTP 400, 403 or 429).
- **Catalog search**: an over-limit search now gets a real **HTTP 429** with `Retry-After`, sent in `template_redirect` before the theme renders, instead of a notice inside a 200 page. Raw terms over 400 bytes are refused with HTTP 400 before sanitising. Bursts of probe searches (SQL injection, XSS, traversal, template and JNDI strings) are logged; they are not blocked.
- New Audit Log events `bot_form`, `search_limited` and `search_probe`, stored with a **keyed hash of the IP** (`h:` + 16 hex characters), never the raw address, and throttled per client and per hour site-wide. `CLIB_Audit::log()` takes an optional hashed IP for this.
- Every limit can be set with a `wp-config.php` constant or a `clib_guard_<key>` filter, clamped to a safe range. The 1.4.1 filter `clib_catalog_search_rate_limit` still works.
- New test `tools/tests/bot-guard-test.php` (121 checks: forged, edited, replayed and cross-form tokens, timing windows, honeypot, configuration clamping, probe detection against real hymn and book titles, rate limit, hashed IPs, log throttling and the hourly cap). `catalog-render-test.php` now covers the 400 for oversized terms and the logging of rate-limit hits.

### 1.4.2
- New **[User Guide (USER.md)](USER.md)** for library team members and administrators: finding, checking out and checking in items, adding and updating items, locations and Item IDs, reports and stock-taking, first-time setup, List of Values, import and export, bulk edits, Data Tools, privacy requests, uninstalling, good security habits and troubleshooting. Linked from the top of this README.
- The guide is also shown in the dashboard under **Library > User Guide** (any role with *View catalog*), with a link at the top of *Library - Settings*. It is read from the `USER.md` file in the plugin folder, at a fixed path and up to 256 KB, never from a URL or a setting, and a symlinked file is refused. A small built-in Markdown renderer (`CLIB_Guide`) escapes all text before adding any markup, allows links only to in-page anchors, the plugin's own documentation on GitHub and plain `https` addresses (external links open with `rel="noopener noreferrer"`), and its output then goes through `wp_kses()` with a fixed list of tags as a second guard.
- New test `tools/tests/guide-render-test.php` checks the renderer against HTML, script, attribute and `javascript:` link injection, and that every link in the shipped `USER.md` resolves.

### 1.4.1
OWASP Top 10 review. No change for staff; the fixes below close gaps found in the review.
- **Access control (A01):** the dashboard item page showed Barcode, Cost, Acquired, Notes and Inventory Notes to view-only roles (by default Subscriber), and the dashboard catalog let them search by barcode. Those are now limited to roles with check out, edit items or reports, the same rule the public catalog already used for barcodes.
- **Credentials (A02/A07):** a lookup request carrying an API key or token (Google Books `X-goog-api-key`, Discogs `Authorization`) no longer follows HTTP redirects, since WordPress resends request headers unchanged to any redirect target, including another host.
- **Privacy / logging (A04/A09):** *Erase Personal Data* anonymised loans but left the borrower's name in the Audit Log's check-out and check-in entries. Those names are now replaced with `[removed]` too. A failed audit-log write is now reported in the PHP error log instead of being dropped silently.
- **SSRF / resource use (A10):** cover images are downloaded with `wp_safe_remote_get()` and stop at 5 MB plus one byte with at most 3 redirects, instead of `download_url()`, which downloads the whole response before the size check.
- **Injection (A03):** CSV export now also neutralises formulas that start after leading spaces or with a line break (`" =HYPERLINK(...)"`), and import reverses that exactly.
- New test `tools/tests/security-hardening-test.php` (50 checks).

### 1.4.0
- **Building** and **Room** are now shown to logged-in users only. On the public catalog, guests (not logged in) no longer see them on the item page, the Building filter is removed from the search form, and a `clib_building` value in a guest's URL is ignored (it is not read, not used in the query and not copied into page links), so a guest cannot use the filter to work out where an item is kept. The values are also removed from the item data before the page is drawn for a guest. Church and Location ID are still shown to everyone. Staff screens, reports and logged-in users are unchanged. The How To page wording follows the same rule.
- New test `tools/tests/catalog-place-test.php` (21 checks) renders the catalog as a guest and as a logged-in user and checks the list, the item page, the filter form, page links and the SQL.

### 1.3.9
- Every plugin page, on the front end and in the admin, now ends with a small attribution line: *Church Library · Source: github.com/md99999/church-library*, linking to the source code. It sits in the existing footer under the lookup-source credit, opens in a new tab (`rel="noopener noreferrer"`), and is left off printed pages such as the Inventory Checklist. The address is a fixed constant in `CLIB_Attribution`, never read from settings or filters, so it cannot be used to inject a link.

### 1.3.8
- Security review and hardening of the public **catalog search** (search box, filters, sort and page links), which guests can use when the catalog is public. No SQL injection, XSS, path traversal or command injection was found; these changes add defence in depth:
  - The search term is cut to 800 bytes before sanitising, so an oversized query string never reaches the regular expressions, then capped at 100 characters as before.
  - Guests can no longer search by barcode. The barcode is only shown to staff, so a guest could previously confirm a barcode by searching for it.
  - Searches are limited to 60 a minute per IP address (per user when logged in). Over the limit, the page asks the visitor to wait instead of running the query. Filter `clib_catalog_search_rate_limit` changes the number; 0 turns it off.
  - Page links are built by the plugin from the sanitised search values only. WordPress's `paginate_links()` copied every parameter of the current request URL into the links, so an attacker-crafted link could plant arbitrary (escaped, but unwanted) parameters in the page; that no longer happens.
  - A database error during a catalog search is never shown to the visitor, even with `WP_DEBUG_DISPLAY` on; it is written to the Audit Log, at most once an hour.
  - The *Items per page* setting is clamped when read, so a damaged value can no longer cause a division-by-zero error on the catalog.
  - Sort direction is taken from the whitelisted sort value rather than the raw parameter; page numbers are capped at 10,000; guest page views no longer look up per-user notices.
- New tests in `tools/tests/` (development only, plain PHP, no WordPress needed): `catalog-search-test.php` (153 checks: SQL injection, XSS, traversal and command strings, wrong types, oversized and broken UTF-8 input, ORDER BY injection, LIKE wildcard escaping, the rate limit) and `catalog-render-test.php` (106 checks that render the catalog page with hostile query strings and inspect the HTML and the queries). Run each with `php tools/tests/<name>.php`.

### 1.3.7
- **Installation health** box at the top of *Library - Settings* (administrators only). It warns when the plugin was installed from a GitHub download or clone instead of a release zip (folder not named `church-library`, a second copy, a `.git` folder, files that are not part of this version), when protection files (`index.php`, `.htaccess`, `ABSPATH` checks) are missing, and checks PHP / WordPress / database versions, the library tables (present, InnoDB, schema version), the image upload folder, HTTPS, on-screen PHP errors and the lookup setup. **Run web checks** tests whether the server really refuses `README.md` and `.git/HEAD`, and whether outgoing https works. The Plugins screen shows a notice for a wrongly installed copy.
- Hardening for raw repository uploads: the top-level `.htaccess` now also refuses hidden paths such as `.git/HEAD` (file-name rules alone did not cover them) and more non-asset file types; `public/views/partials/` gets its `index.php` and `.htaccess`; nginx rules updated.
- README: how to report a security problem privately (sysop@maddogproductions.online), new [SECURITY.md](SECURITY.md), and *Building the install zip* (git archive or `php tools/build-zip.php`). `.gitattributes` keeps development files out of built zips.

### 1.3.6
- Missing Data Audit: the *Edit* links open the item in a new tab, so the report stays open while you fix items.

### 1.3.5
- New report: **Inventory Checklist**, a printable stock-taking sheet with a *Found* box per item, *Counted by* / *Date* lines, filters (church, building, room, media type, status), sort by location, cat #, title or Item ID, and an option to start a new page for each room. Printed pages repeat the column headings, keep each row whole and are numbered.
- New report: **Missing Data Audit**, a count per field of items missing an image or catalog details, and a list of those items (most gaps first) with an *Edit* link. Filter by the missing field, church, building, room and media type.
- "Call #" is now labelled **Cat #** everywhere (item form and view, catalog, reports, CSV export). CSV import accepts either heading.
- Both reports also download as CSV, leave out archived items, and are on the front-end Reports page. Filters are checked against fixed lists or sanitized, every query is prepared, and a failed query is written to the Audit Log instead of being shown.

### 1.3.4
- Archive and Delete are now on the front-end **Edit item** page (Library - Manage Items) too, not only in the dashboard. Archive needs the Manage items permission and Delete needs the Delete items permission; Delete still needs the confirmation box, which the server checks. Each form carries a nonce bound to that item, so a request cannot be redirected to another item.
- Both Edit item pages have an "Archive or delete this item" link at the top that jumps to the buttons at the bottom.

### 1.3.3
- API key fields no longer pick up a browser's saved login password (which could replace or shorten a pasted key). The fields are wider, have a Show button to check a key before saving, and show the saved key's last four characters and length so you can confirm it was stored whole.
- A key in the wrong format is refused, never shortened: the error names the field and says how many characters were received and what was expected. Spaces, line breaks and invisible characters picked up while copying are removed first.
- Library - Settings > **Show this server's IP address**: finds the server's outgoing IPv4 and IPv6 addresses (via ipify.org, only when clicked) to add to an API key's IP restriction. On shared hosting this is often not the address the site name points to.
- When Google refuses the key, the lookup says why: IP address restriction (with the address Google saw), website-only restriction, Books API not enabled, or invalid key.
- Errors are written to the Audit Log (action `error`): lookup sources that refuse or do not answer, cover images that cannot be imported or come from a host not on the allow-list, the lookup rate limit, and a failed IP check. Each distinct error is logged at most once an hour. API keys and response bodies are never logged. Refused API key entries are logged as `settings_rejected` (field name and length only).
- Google Books keys are checked strictly (39 characters starting with AIza). A saved key that does not match is flagged on the settings page.

### 1.3.2
- Removed the TMDB movie lookup source (its licence for this use is paid). Its settings and any saved TMDB key are deleted on update. Sites that had TMDB switched on get Wikidata instead.
- New free movie source: Wikidata (CC0 data, no key). Searches films, TV films, series and other screen works and fills title, year, director and description, with a link to the Wikidata entry.
- "Lookup data from" footer on library pages and admin screens credits every enabled lookup source with a link.
- Google Books results and imported covers are credited to Google Books.

### 1.3.1
- Library - Settings > Item ID prefixes > **Validate ID prefixes**: read-only check that every media type has its own valid prefix (present, letters/digits only, not shared with another media type) and that every Item ID matches its media type, with counts per media type and a link to Data Tools to fix mismatches.

### 1.3.0
- Changing an item's media type gives it a new Item ID with the new prefix.
- Library - Data Tools: Item ID check (find and fix IDs that do not match their media type) and Duplicate titles (find possible duplicates within the same media type and merge them, adding up the copies).
- Archive (hide, restorable) and permanent Delete on the item edit page; archived items have their own catalog filter.
- Title lookup: Google Books and TMDB sources; sources matched to the media type run first; results ranked by title and author closeness; quota and key problems are reported.
- Database version 6 (adds `is_archived` and `archived_at` to items; applied automatically on update).

### 1.2.2
- Page links (1 2 3 Next) shown above the list as well as below, on the front-end catalog, the admin catalog and the audit log.

### 1.2.1
- Discogs can use a registered app's consumer key and secret instead of a personal access token (validated; never shown back on the settings page).
- Settings shows an error when a Discogs credential is rejected, instead of silently keeping the old value.

### 1.2.0
- Library pages show full width without the theme sidebar by default (Library - Settings > Page layout).
- Save / Add / Cancel buttons at the top and bottom of the item form.
- Discogs setting links straight to the page where the personal access token is created, and to the Discogs API docs and terms.

### 1.1.0
- Room as a managed List of Values entry linked to Building, seeded from existing data.
- Music lookups: MusicBrainz + Cover Art Archive, Hymnary.org, IMSLP and Discogs, each toggleable.
- Music CSV template and music-only export; import flags values not in List of Values.
- Optional, validated borrower email at check out (staff-only, WordPress privacy export/erase).
- Image upload lockdown: JPEG/PNG/GIF/WebP only, content-checked, re-encoded, random names, no-exec folder.
- Bulk edit, full catalog CSV export, editable List of Values, front-end pages and How To guide.

### 1.0.0
- First release.

## License

GPL-3.0-or-later. See `LICENSE`.
