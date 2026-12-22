=== Church Library ===
Tags: library, catalog, church, lending, inventory
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.5.7
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A library shared by several churches: catalog, check out and check in, shelf locations, reports, CSV import and role-based permissions.

== Description ==

Church Library runs a lending library shared by several churches: books, music, DVDs, theatre props and anything else you lend out.

* Catalog with media types, churches, buildings, rooms and shelf locations.
* Check out and check in at the desk or on the website, with due dates and loan history.
* Reports, including an inventory checklist and a missing-data audit, with CSV export.
* CSV import of an existing spreadsheet.
* Role-based permissions and a Church Librarian role.
* Hardened against common attacks: prepared SQL, escaped output, nonces, bot protection and an audit log.

The full documentation is in README.md and the User Guide (USER.md, also under Library > User Guide in the dashboard).

== Installation ==

1. In WordPress go to Plugins > Add New > Upload Plugin and upload church-library-<version>.zip.
2. Activate Church Library.
3. Go to Library > List of Values and add your churches and buildings.
4. Go to Library > Settings to choose whether the catalog is public and to adjust role permissions.

== Changelog ==

= 1.5.7 =
* Security: a cell containing a backslash and a quote could break out of its column in a CSV export and add a live formula. Closed for every CSV download.
* CSV exports also neutralise formulas hidden behind invisible characters, full-width symbols, semicolons or line breaks.
* CSV import lists cells that look like formulas, including in columns it ignores. They are stored as plain text.

= 1.5.6 =
* Every restricted action checks the WordPress capability in the code that performs it, not only in the form handler: saving, archiving, restoring and deleting items, check out and check in, image uploads and cover downloads, Data Tools fixes and merges, bulk edits, list-of-values changes, settings, the permission matrix, and CSV downloads.
* CSV import: saving rows now also needs "Add & edit items", and "Add unknown classifications" needs "Manage lists of values". A preview still needs only "Import / export CSV".
* New capability test that fails if a request handler or an action loses its check.

= 1.5.5 =
* Borrower names, email, contact and loan history are shown only to Administrators and Church Librarians, on every screen, report and CSV export.
* The optional "Borrower names" setting for view-only users is removed.

= 1.5.4 =
* WordPress Plugin Check and the PHP tests run on every change.
* CSV import uses wp_is_valid_utf8() (seems_utf8() is deprecated in WordPress 6.9).
* New readme.txt with the standard WordPress headers.
* Item images can be chosen from the WordPress Media Library by users who can use it.
* Installation health check reports GitHub workflows and other development files.
* Plugin Check: zero errors and zero warnings.

= 1.5.3 =
* Bulk edit can change the Media Type of items.

The full changelog is in README.md.
