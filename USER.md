# Church Library User Guide

This guide is for the people who run the library day to day: volunteers at the desk, the team members who catalog new items, and the administrators who set the plugin up. It explains what to click and why, in plain language. For installation, building the zip, security details and the changelog, see [README.md](README.md).

You can read this guide inside WordPress too: open **Library > User Guide** in the dashboard (anyone with library access can open it), or follow the *Open the User Guide* link at the top of **Library - Settings**. The plugin also has a short **Library - How To** page on the website itself, written for team members at the desk. This guide covers the same ground in more depth, plus the administrator tasks.

## Contents

- [1. The basics](#1-the-basics)
- [2. Who can do what](#2-who-can-do-what)
- [3. The library pages](#3-the-library-pages)
- [4. Finding an item](#4-finding-an-item)
- [5. Checking an item out](#5-checking-an-item-out)
- [6. Checking an item in](#6-checking-an-item-in)
- [7. My Loans (for borrowers)](#7-my-loans-for-borrowers)
- [8. Adding a new item](#8-adding-a-new-item)
- [9. Updating, archiving and deleting items](#9-updating-archiving-and-deleting-items)
- [10. Locations and Item IDs](#10-locations-and-item-ids)
- [11. Reports and stock-taking](#11-reports-and-stock-taking)
- [12. For administrators](#12-for-administrators)
- [13. Keeping the library safe and private](#13-keeping-the-library-safe-and-private)
- [14. Troubleshooting](#14-troubleshooting)
- [15. Getting help](#15-getting-help)

## 1. The basics

The library is a shared catalog of everything your churches lend out: books, music, DVDs, CDs, theatre props, magazines, software and anything else you add. Each item records:

- **What it is**: title, creator/author, publisher, ISBN or other identifier, description, media type, classification and a picture.
- **Where it lives**: church, building, room and a **Location ID** (a shelf tag such as `A-12-3`).
- **Its state**: number of copies, condition and status.

Every item has one of three statuses:

| Status | Meaning |
| --- | --- |
| **Checked In** | On the shelf. At least one copy is available. |
| **Checked Out** | Every copy is lent out. |
| **Not Available** | Taken out of circulation by staff (being repaired, lost or withdrawn). |

*Checked In* and *Checked Out* change on their own as copies go out and come back. Only staff set *Not Available*.

## 2. Who can do what

What you can see and do depends on your role on the website. An administrator can change this under **Library - Settings**. The defaults are:

| Role | Browse | Add & edit | Check out / in | Reports | Delete | Import / export | List of Values |
| --- | :-: | :-: | :-: | :-: | :-: | :-: | :-: |
| Administrator | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Church Librarian | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Editor | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Author | ✓ | ✓ | ✓ | ✓ | | | |
| Contributor | ✓ | ✓ | ✓ | ✓ | | | |
| Subscriber | ✓ | | | | | | |
| Visitor (not logged in) | ✓ if the catalog is public | | | | | | |

**Church Librarian** is a role the plugin adds for the people who run the library. It can do everything in the library (including bulk location changes and Data Tools) but nothing else on the website: like a Subscriber, it can sign in and edit its own profile, but it cannot write posts or pages, upload to the Media Library outside the library, manage users, plugins or themes, or open **Library - Settings** or the **Audit Log**. To make someone a librarian, an administrator opens **Users**, edits the person and picks *Church Librarian* as their role.

Some information is for the library team only:

- **Who borrowed what** (borrower names, email, phone and loan history) is shown only to **Administrators** and **Church Librarians**. Other roles that are allowed to check items in and out or run reports can still do so, but the borrower columns are left out for them, on screen and in CSV exports. Visitors never see them. This cannot be changed in settings.
- **Barcode, cost, acquired date, notes and inventory notes** are shown only to people who can check out, edit items or run reports.
- **Building and room** are shown only to logged-in users. Visitors see the church and Location ID, but not which building or room an item is kept in.

If a page or button you expect is missing, you probably do not have that permission. Ask an administrator.

## 3. The library pages

The plugin creates one website page for each task, so team members can do their everyday work without opening the WordPress dashboard. A navigation bar at the top of every library page shows only the pages you are allowed to open.

| Page | What it is for |
| --- | --- |
| **Library - Catalog** | Search and browse the collection. |
| **Library - Check Out** | Lend an item to someone. |
| **Library - Check In** | Record an item coming back. Also lists everything currently out. |
| **Library - Add or Edit Item** | Add new items and update existing ones. |
| **Library - My Loans** | A borrower's own list of what they have out. |
| **Library - Reports** | Collection summary, overdue list, inventory checklist and more. |
| **Library - How To** | A short guide for team members. |

Team members also have a **Library** menu in the WordPress dashboard. Depending on your role it has extra screens: List of Values, Import / Export, Data Tools, Settings, the Audit Log and this User Guide. See [section 12](#12-for-administrators).

## 4. Finding an item

1. Open **Library - Catalog**.
2. Type part of the title, author, publisher, ISBN or Item ID in the search box. Team members can also search by barcode.
3. Narrow the list with the filters if you like: media type, church, building (logged-in users only), classification or status.
4. Press **Search**. Press **Clear** to start over.
5. Click an item to see its details, where it is kept, its condition and how many copies are available.

Search tips:

- You don't need the whole title. Part of a word is enough: `wardrobe` finds *The Lion, the Witch and the Wardrobe*.
- Capital letters don't matter.
- If you see "Too many searches in a short time", wait a minute and try again. The catalog limits how fast one person can search, to protect the website.

## 5. Checking an item out

1. Open **Library - Check Out**, or find the item in the catalog and press **Check Out** on its page.
2. Scan the barcode, or type the Item ID (for example `BOOK-000123`).
3. Enter the **borrower's name**.
4. If the borrower has an account on the website, also enter their **username or email**. The loan then shows on their *My Loans* page.
5. Enter a phone number or email under **Contact**, so the item can be followed up if it is late.
6. Check the **due date**. It defaults to a set number of days from today (21 unless an administrator changed it).
7. Press **Check Out**.

If an item has several copies, it stays *Checked In* until the last copy goes out. Two desks can't lend the last copy at the same moment; the second one gets a message that all copies are already checked out.

## 6. Checking an item in

1. Open **Library - Check In**.
2. Scan or type the Item ID.
3. If the condition has changed, choose the new **condition**, and add a note if anything is damaged or missing.
4. Press **Check In**. If more than one copy is out, the page lists each copy (with the borrower, for Administrators and Church Librarians): press **Check In** next to the right one.
5. Put the item back at the location shown on its catalog page.

The bottom of the Check In page always lists everything that is currently out, with **overdue** items highlighted.

## 7. My Loans (for borrowers)

Anyone with a website account can open **Library - My Loans** to see the items checked out to them and their due dates. A loan appears there only if the person at the desk entered the borrower's username or email when checking it out.

## 8. Adding a new item

1. Open **Library - Add or Edit Item** (or **Library - Add Item** in the dashboard).
2. **Choose the media type first** (Books, DVD, Music...). It decides which online sources the lookup searches, and the line under the Title box names them. For music, extra boxes appear for the music sub-category (sheet music, choir, handbell...) and the difficulty level.
3. **Look it up.** Type the title and press **Look up**, or type the ISBN (or scan the barcode) and press the button beside it (**Look up ISBN** for books, **Look up barcode** for CDs).
   - The results first show anything **already in your catalog**, so you don't add it twice.
   - Then come matches from the online sources that suit the media type: Open Library and Google Books for books, Wikidata for DVDs and VHS, Hymnary.org and IMSLP (and the Library of Congress, if switched on) for sheet music and scores, MusicBrainz and Discogs for music CDs (whichever your administrator switched on). Media types with no online source, such as Theatre Props and Posters, only check your catalog, and the button says **Check catalog**.
   - For music, a **Search J.W. Pepper** link appears under the Title box. It opens J.W. Pepper's catalog in a new tab with your title, which is the best place to find modern octavos. Copy the composer, arranger, voicing and publisher into the form yourself; your form stays open in the first tab.
   - Press **Use this** on the right result to fill in title, author, publisher, ISBN, description and cover picture. Check what it filled in before saving.
4. If nothing matches, type the details yourself. Only the **title** and **media type** are required.
5. Fill in where it will live: **church**, **building**, **room** and **Location ID**. Each list only offers buildings in the chosen church and rooms in the chosen building.
6. Enter the **number of copies** and the **condition**.
7. Optionally add a **photo**: JPG, PNG, GIF or WebP, up to 5 MB. If your account can use the WordPress Media Library (administrators, editors and authors), press **Choose from Media Library** to pick an image already there or upload one through it. Otherwise, or if you prefer, upload a file directly: the picture is cleaned when it is saved, which also removes any location (GPS) data from phone photos, and it is added to the Media Library.
8. Press **Add Item**. The **Item ID** is created for you. Write it on the item's label.

Entering a pile of items? Press **Add and start another** to save and get a fresh form straight away.

## 9. Updating, archiving and deleting items

**To update an item**, find it in the catalog, press **Edit**, change what you need and press **Save Item**.

**To take an item out of circulation for a while** (being repaired, lost, waiting to be replaced), set **Storage Status** to **Not Available**. It stays in the catalog so people know it exists.

**To archive an item** (press **Archive** on its view or edit page), the item is hidden from the catalog, reports, lookups and check out, but its record and loan history are kept. Restore it later from **Catalog > Archived items** in the dashboard.

**To delete an item** (press **Delete**, editors and administrators only, dashboard only), the item and its loan history are removed **permanently**. You must tick a confirmation box first. This cannot be undone, so archive instead if you might want the record back.

An item that has copies checked out can't be archived or deleted. Check them in first.

If you change an item's media type (for example from Books to DVD), it gets a new Item ID with the new prefix when you save. The old and new IDs are recorded in the audit log. Remember to relabel the item.

## 10. Locations and Item IDs

### Item IDs

Every item gets an **Item ID** made from its media type's prefix and a number, for example `BOOK-000123` or `MUSIC-000007`. The plugin creates it; you never type one in for a new item. It stays the same unless the media type changes, so it is safe to print on labels and barcodes.

### Locations

A location has four parts, from the biggest to the smallest:

1. **Church**
2. **Building** (belongs to a church)
3. **Room** (belongs to a building)
4. **Location ID**, a free-form shelf tag

The Location ID works like an aisle tag in a hardware store. We suggest *aisle-shelf-position*: `A-12-3` means aisle A, shelf 12, position 3. Use the same pattern everywhere so items are easy to find. The church, building and room choices come from the List of Values, which an editor or administrator maintains.

## 11. Reports and stock-taking

Open **Library - Reports**. Every report can be **downloaded as CSV** (opens in Excel) or **printed**. Archived items are left out of every report. A report shows at most 5,000 rows; use the filters to narrow it if you have more.

| Report | What it shows |
| --- | --- |
| **Collection summary** | Totals by media type, church, building, status and condition. |
| **Currently checked out** | Every item that is out, who has it and when it is due. |
| **Overdue** | Items past their due date. Use this to follow up with borrowers. |
| **Circulation history** | Loans and returns between two dates. |
| **Inventory / shelf list** | Items sorted by location, for walking the shelves. |
| **Inventory Checklist** | A printable stock-taking sheet (see below). |
| **Missing Data Audit** | Items with gaps in their records (see below). |

### Doing a stock-take with the Inventory Checklist

1. Choose **Inventory Checklist** and filter by church, building, room, media type or status.
2. Sort by location so the list follows the shelves. Tick **new page for each room** if different people will count different rooms.
3. Press **Print**. Use Chrome or Edge if you want page numbers.
4. Take the sheets to the shelves. Tick the **Found** box for each item you see, and fill in *Counted by* and *Date* at the bottom.
5. Back at the computer, look up anything not ticked. Check whether it is checked out, then set it to *Not Available* or archive it if it is truly missing.

### Cleaning up records with the Missing Data Audit

The Missing Data Audit counts how many items are missing each detail (image, author, publisher, ISBN, description, classification, church, building, room, cat #, barcode, condition), then lists the items with the most gaps first. Each row has an **Edit** link that opens in a new tab, so you can work down the list without losing your place. Filter by the missing field to tackle one kind of gap at a time, for example every item without a picture.

## 12. For administrators

These tasks are in the **Library** menu of the WordPress dashboard. *Settings* and the *Audit Log* are for administrators only; the others need the permission named in each section.

### First-time setup

1. Go to **Library - Settings** and look at the **Installation health** box at the top. It should say *Nothing to fix*. Press **Run web checks** once to confirm the server is protecting the plugin's files. If anything is flagged, the box explains what to do.
2. Go to **Library - List of Values** and add your **churches**, then each church's **buildings**, then each building's **rooms**.
3. Review the **media types** and their **ID prefixes**. Change a prefix *before* you add items with it, since existing items keep their old IDs until fixed.
4. Back in **Library - Settings**, decide whether the catalog is **public** (visitors can browse without logging in), set the **loan period**, and adjust **role permissions** if the defaults don't suit you.
5. Choose which **lookup sources** to use. Most need no key. Google Books works without a key at low volume, and Discogs needs a free account token. Keys are never shown again once saved.
6. If you have an existing spreadsheet, import it (see below).
7. Add the library pages you want to a menu under **Appearance > Menus**.

If a library page goes missing or gets renamed, press **Create / repair library pages** in Settings. Existing pages are never overwritten.

### List of Values

*(Permission: Manage lists of values.)* Every dropdown in the plugin comes from here: media types, music sub-categories, churches, buildings, rooms, classifications, liturgical uses, conditions and difficulty levels. You can add, rename, reorder and hide values, and delete values that no item uses. Hiding is the safe choice for a value that is no longer used but still appears on old items.

The **Validate ID prefixes** button in Settings checks for missing, malformed or shared prefixes and counts items whose ID doesn't match their media type. It doesn't change anything.

### Importing a spreadsheet

*(Permission: Import / export CSV.)*

1. In Excel, save the sheet as **CSV UTF-8**. Files can be up to 5 MB and 5,000 rows.
2. Go to **Library - Import** and choose the file.
3. Pick a **default media type**, **church** and **building** for rows that don't say.
4. Leave **Skip rows whose barcode (or title + author) already exists** ticked to avoid duplicates.
5. Tick **Preview only** the first time. The import checks every row and tells you how many would be added, updated or skipped, without saving anything.
6. Fix any rows it lists as problems, then import again without *Preview only*.

If the import warns that **cells look like spreadsheet formulas**, it lists where they are. The library stores them as plain text, so they can't run here, but the original file could still run them in Excel. If you didn't expect formulas, don't open that file in Excel, and ask whoever sent it.

Common column headings are recognised automatically, including `Title`, `Author's Name`, `Publisher`, `Barcode`, `Cat #` or `Call #`, `ISBN`, `Classification`, `Cost`, `Media Type`, `Church`, `Building`, `Room`, `Location ID`, `Copies` and `Condition`. Values for lists (media type, church, building and so on) must match the List of Values (capital letters don't matter). Tick **Add unknown classifications** to create missing classifications as you go.

### Exporting and bulk-updating with a spreadsheet

**Library - Import** also has **Download CSV**, which exports every item with every field. To change many items at once:

1. Download the CSV and edit it in Excel. Don't change the **Item ID** column.
2. Save it as CSV UTF-8 and import it with **Update items whose Item ID already exists** ticked. Columns you removed from the file keep their current values.

Exported cells that look like spreadsheet formulas get a leading `'` so they can't run when the file is opened. You may also see a `'` before a `-`, `+`, `=` or `@` that follows a semicolon or starts a new line inside a cell. Leave these marks in place; the import removes them again.

### Moving items between rooms, or changing their media type, in bulk

*(Permission: Bulk edit locations. Only administrators have it by default; an administrator can give it to other roles in Settings.)* In the dashboard **Catalog**, tick the items, choose a new church, building or room (or leave a field as *no change*), and confirm on the next screen. Up to 5,000 items at a time.

You can also choose a new **Media Type** there (for example to move a set of items from Books to DVD). Each moved item gets a **new Item ID** with the new type's prefix and the next number in that type's sequence, such as BOOK-000123 becoming DVD-000046, so **reprint their labels**. The confirm screen lists the current and expected new Item IDs; after you apply, the final list is shown at the top of the page and kept in the Audit Log. Items that already have that media type keep their ID. Moving music items to a non-music type clears their Music Sub-category and Difficulty Level. Up to 500 items can change media type at a time, and if any new ID cannot be given, nothing is changed.

### Data Tools

*(Permission: Delete items; merging and fixing IDs also need Add & edit items.)*

- **Duplicate titles** lists items with the same title in the same media type (ignoring capitals, accents, punctuation and a leading *The*, *A* or *An*). Pick the record to keep and merge the others into it. The kept record gets the total number of copies, empty fields are filled in from the others, loan history moves across, the merged IDs and barcodes are noted in its inventory notes, and the others are deleted. If anything goes wrong, nothing changes.
- **Item ID check** lists items whose ID prefix doesn't match their media type, and gives the ticked ones new IDs once you confirm. Relabel those items afterwards.

### Audit Log

*(Administrators only.)* Every change, check out, check in, import and export is recorded with the user, time and IP address. Use it to answer "who changed this?" or "when did this go out?".

Bot-protection events are recorded here too: `bot_form` (a form failed the bot check), `search_limited` (someone searched the catalog too fast) and `search_probe` (a burst of searches that look like hacking attempts). For these the IP column shows a scrambled code starting with `h:` instead of the address. The same address always gives the same code, so you can see when one visitor is behind many entries.

### Personal data requests

If a borrower asks to have their data removed, use WordPress's **Tools > Erase Personal Data**. The plugin anonymises that person's loans and replaces their name in the audit log with `[removed]`. **Tools > Export Personal Data** gives them a copy of their loans.

### Uninstalling

Deactivating or deleting the plugin **keeps** all library data in the database, unless **Delete all library data on uninstall** is turned on in Settings. Turning that on requires ticking a warning box and typing `DELETE`. Leave it off unless you are sure, and take a database backup first. Deleted data can't be recovered.

## 13. Keeping the library safe and private

- **Keep borrower details private.** Names and contact details are shown only to Administrators and Church Librarians so they can follow up loans. Don't share them, print them on public notices or copy them elsewhere.
- **Log out** on shared computers, especially at the library desk.
- **Give people the lowest role they need.** Volunteers who only check items in and out don't need to be editors. People who run the library should be **Church Librarians**, not Editors or Administrators: they get every library screen and nothing else on the website.
- **Use strong, unique passwords** for website accounts, and turn on two-factor sign-in if your site offers it.
- **Prefer Archive to Delete.** Archiving can be undone; deleting can't.
- **Keep the site updated.** Administrators should keep WordPress, PHP, the theme and plugins up to date, take regular backups and serve the site over HTTPS. The disclaimer in [README.md](README.md) applies.
- **Only open spreadsheets you trust.** Exports from the plugin are made safe for Excel, but a CSV from somewhere else might not be.

## 14. Troubleshooting

**I can't see a page or button.**
You probably don't have that permission. Ask an administrator to check your role under *Library - Settings*.

**Look up finds nothing.**
Try fewer words, the ISBN, or a different spelling of the author. Some sources have daily limits; if one is over its limit or rejects its key, the lookup says so. You can always type the details in by hand.

**The scanner doesn't find an item.**
Check the barcode was saved on the item. Typing the Item ID always works.

**"All copies of this item are already checked out."**
Every copy is already out. The Check In page shows who has them.

**An item says Checked Out but it's on the shelf.**
Someone forgot to check it in. Open *Library - Check In*, find it in the list at the bottom and check it in.

**A borrower can't see their loan on My Loans.**
The loan was checked out without their username or email. Check it in and out again with their account entered.

**A library page is missing.**
An administrator can press **Create / repair library pages** in *Library - Settings*.

**Import skipped some rows.**
The result lists each skipped row and why. Usually a list value (church, building, media type) doesn't match the List of Values exactly, or the row is a duplicate. Add the missing value or fix the spelling, then import again.

**"Too many searches in a short time."**
The catalog limits how quickly one person or address can search. Wait a minute. If everyone at your church sees this at once, an administrator may need to adjust the limit (see README.md).

**"That form was sent faster than we expected from a person."**
To stop bots, library forms must be open for a moment before they are sent (3 seconds for item, export, archive and delete forms; 1 second for check out and check in). Go back, wait a few seconds and send it again. If a fast barcode scanner trips this often, an administrator can lower the check out / check in time (see README.md).

**"This form could not be accepted."**
The form failed a bot check, often because a browser extension or password manager filled in a hidden field. Reload the page and try again, and if it keeps happening, try another browser.

## 15. Getting help

- **Questions about using the library**: ask your library coordinator or website administrator.
- **Bugs and feature ideas**: open an issue at <https://github.com/md99999/church-library>.
- **Security problems**: please **don't** post them publicly. Email **sysop@maddogproductions.online** as described in [SECURITY.md](SECURITY.md).
