# Test site and theme compatibility checks

A throwaway WordPress (SQLite, served by `php -S` on port 8099) with Family Notebook from this
working copy, and a browser check that runs the app on the active theme. It is how Family
Notebook is tested with **Divi 4** and **Divi 5**: the GitLab job `theme-compat` runs it on
every merge request and on `main`.

| File | What it does |
|---|---|
| `setup-site.sh` | Builds the site in `/tmp/famnb-site`: WordPress from its GitHub mirror (`WP_TAG`, default 7.2), the SQLite plugin, the plugin zip (`bin/build-zip.sh --no-npm`, so `build/` must be current), test users with application passwords and the app pages. With `THEME_ZIP=/path/Theme.zip` it also installs and activates that theme. |
| `theme_check.js` | Playwright check of the app on the active theme (below). Prints PASS/FAIL lines, writes screenshots and `styles.json` to `OUT`, exits 1 on a failure. |
| `theme-matrix.sh` | Runs the check on the default theme, then on each theme zip (or Divi 4 and Divi 5 from a fixtures clone), comparing their styles with the default theme's. |
| `pn_fixes_test.py` | REST and page checks for the fixes carried over from Professional Notebook (1.3.1): numbers and unknown blocks, date chips, frame headers, invite links that wait for a tap, the sign-in card with other plugins' fields, private file caching, failed invitation emails, deleted accounts. Needs Python 3 with `requests`. |
| `pn_fixes_ui.js` | Browser checks for the same release: category order and the checklist's Category order while editing, Viewers' disabled boxes, the Join card from an invite link, 16 px fields on phones, the + button in a narrow column. |
| `trash_test.py` | REST checks for trash and note history (1.4.0): deleted notes and workspaces go to trash, who can see, restore and empty it, the purge after the set days, saved versions and restoring one. Needs Python 3 with `requests`. |
| `trash_ui.js` | Browser checks for the same: delete a note and restore it from Trash, restore an earlier version from History, delete a workspace and bring it back from Recently deleted. |
| `backup_test.py` | Full backup (1.4.0): only admins export; trashed workspaces and join codes left out; comments (authors, page, mentions), private photos and files and settings (app icon as a picture) go in, files and settings optional; import keeps members by email, points photo blocks at new private copies, restores settings only when asked and through their own cleaning; PHP files, fake images, paths in names and SVG icons refused; version 1 backups still import. |
| `contributor_test.py` | Contributor role (1.4.0): added by email, by role change or by an invite link; reads notes, saves only checklist, chore chart and ingredient ticks (text, title, folder, new items and pages are ignored), comments; can't create, delete, upload or invite; Viewers still can't tick. |
| `contributor_ui.js` | Browser checks for the same: boxes enabled, no block tools or + button, a tick saves and survives a reload, the role shows on the workspace list. |
| `todos_test.py` | Checklist to-dos (1.4.0): person and due date are cleaned; open ones show in Upcoming with who they are for; Contributors tick but can't change them; reminder emails go to the person named, everyone when nobody is or they left. |
| `todos_ui.js` | Browser checks for the same: set Who and Due while editing the checklist, the item shows them, the person sees it on a phone and in Upcoming as For you, and ticks it off. |
| `invite_signup_test.py` | Invitations by email (1.3.2): a single-use, 14-day link (only its hash stored) lets a new person create their account while registration is closed, as a Subscriber with the invited role; an existing account signs in or taps Accept; used, expired, wrong and deleted-workspace links are refused. |
| `sign_in_test.py` | Password reset in the app (1.3.2): Forgot Password? opens a card on the app page, never says whether an account exists, 5 requests an hour, CAPTCHA plugins still apply; the email links back to the app page; mismatched, short and reused links refused; other sessions end; wp-login.php's own reset unchanged; Sign out on other devices.
| `sign_in_ui.js` | Browser checks for the same: the reset card on a phone, and Signed-in Devices in the workspace menu signing out another browser. |
| `app_page_ui.js` | Notebook page box (1.3.2): shows the page with the shortcode; with none, the Plugins screen reminds the admin and Create the notebook page publishes one and saves App Login URL; Use this page fixes a wrong App Login URL; members can't create it. Puts /notebook/ back. |
| `app_screen_ui.js` | Page layout (1.3.2): existing sites keep the theme; App screen shows only the notebook with a link back to the site (laptop and phone); the installed app (?famnb_app=1, manifest start address) always gets the app screen without the toolbar, and an installed app opening the theme layout moves there. Puts the layout back. |
| `phone_shell_ui.js` | Phone shell (1.3.2): tab bar (Home, Search, Upcoming, Me) on phones, hidden while typing, + above it; workspace home with Coming up and Recently changed; Me with name, Signed-in Devices, Sign out and All workspaces; Switch Workspace menu on a laptop. |
| `speed_ui.js` | Speed (1.3.2): main file under 260 KB; note editor, template gallery, Table/Board/Meal plan and QR code load when first needed; the page carries the workspace list; every chunk listed and served; the offline copy keeps them; members table indexes added on update. |
| `site_health_test.py` | Site Health (1.3.2): the notebook page, email (failures remembered 7 days; Send test email clears or records them; admins only) and late scheduled jobs. Puts everything back. |
| `i18n_test.py` | Translations and Multisite (1.3.2): the .pot is shipped and up to date (bin/make-pot.sh --check), PHP uses a translation in languages/, network activation is refused, uninstall runs per site. |
| `i18n_ui.js` | Browser check: with French JSON translations, the main app file and the note editor chunk both show French. |
| `privacy_test.py` | Download my data and Delete my account (1.3.2): the zip holds the person's data and own files, 5 an hour; the emailed link is single use and stored as a hash; deleting hands shared workspaces on, deletes the rest, keeps notes made elsewhere and removes the name from comments; administrators can't delete themselves here; privacy policy text. |
| `privacy_ui.js` | Browser check: Your Data from the workspace menu and the phone's Me tab, the download is a zip, Delete my account asks first and emails the link. |
| `workspace_copy_test.py` | Duplicate a workspace (1.3.2): owners and organizers only; folders, notes, templates, photos, card and colour copied; Start fresh unticks and clears due dates; people copied only when asked; note links and meal plan recipes point at the copies; no comments or trash. |
| `workspace_copy_ui.js` | Browser check: Duplicate Workspace in the owner's menu (not a user's), the sheet's defaults, and the copy opens. |
| `a11y_ui.js` | axe-core (WCAG 2.1 A and AA) on 15 screens: sign-in and forgot-password cards, workspace list and home, workspace menu, Email Alerts, Your Data, Trash and Duplicate sheets, a note with its blocks, a block being edited, Add Block, and the phone home, Me sheet and note. Fails on serious or critical issues. |
| `calendar_test.py` | Calendar subscription (1.4.0): a private .ics address per person, made when asked for, with the dates from Upcoming in every workspace they belong to (Dates, to-dos, board cards, date chips); repeat rules (31st of the month, 29 February), times in the site's zone, links to the notes; a new address stops the old one; Turn off, leaving a workspace and the site switch take the dates away. Validated with the `icalendar` parser when it is installed. |
| `calendar_ui.js` | Browser check: Add to my calendar in Upcoming shows Subscribe (webcal://), Google Calendar and the address; Make a new address and Turn off; on a phone too. |
| `print_ui.js` | Print or save as PDF (1.4.0): a note with several pages asks Print this page or Print all pages; Chromium's PDF output (read with `pdftotext`) holds only the note, every page under its title on its own sheet, with no app bars, page tabs, comments or theme; printing from the browser menu and on a phone too. |
| `changes_test.py` | Light change check (1.4.0): `/workspaces/<id>/changes?since=` lists notes saved, renamed, moved or commented on since the last check with the note's own version token and no content, counts the notes so deletions show, members only. |
| `changes_ui.js` | Browser check: an open note only runs the small check while nothing changes, downloads itself once when someone else saves it, and new comments and notes from others appear without reloading. |
| `workspace_templates_test.py` | Workspace templates (1.4.0): owners and organizers save a snapshot (folders, notes, the workspace's own templates, card, colour) without people, comments, ticks, due dates, photos or files; later changes or deleting the workspace don't change it; the author sees it, everyone when shared, admins always; a new workspace from it gets its notes with links pointing at the new notes; only the author or an admin deletes it; not among note templates or in backups. |
| `workspace_templates_ui.js` | Browser check: Save as Template in the workspace menu, then Start from in New Workspace makes a workspace with the template's notes and colour. |
| `email_link_test.py` | Sign in with an email link (1.4.0): the card offers it; the answer never says whether an account exists; administrators get an email saying to use the password; the link works once, for 15 minutes, only after pressing Sign in (opening it signs nobody in); only a hash is stored; a newer link replaces the older; wrong, expired and other accounts' tokens refused; limits per address and per account; CAPTCHAs on lostpassword_post apply; wp_login fires; keep me signed in lasts 90 days in the installed app, 14 in a browser; the site switch. |
| `email_link_ui.js` | Browser check on a phone: the card's link, the email card, the Welcome back card and Sign in opening the app. |
| `edit_in_place_ui.js` | Editing without Edit Layout (1.4.0): the title edits in place, blocks show Edit, move, delete and a + to add a block above; typing saves by itself after a pause and when leaving the note; new blocks open for editing; viewers and contributors get no tools; print leaves the tools out. |
| `web_push_test.py` | Notifications on devices (1.4.0): off until the site owner turns them on; only https addresses at known push services; each message decrypts with the device's keys (RFC 8291) and carries a VAPID token signed with the site's key (RFC 8292); comment and reminder alerts reach the device and the email still comes, the weekly summary does not; a device that is gone is forgotten; 10 devices at most. Needs Python `cryptography`. |
| `web_push_ui.js` | Browser check: Also notify me here in Email Alerts, Send a test, the service worker showing a pushed message, turning it off, and the Home Screen hint on an iPhone browser. Uses a stand-in push subscription. |
| `settings_ui.js` | Settings page in tabs (Overview, App, Notes and email, Backup, Advanced): one tab shows at a time; ?tab= and #anchor links open the right one (?tab= also without JavaScript); saving from one tab keeps a change typed on another and every other setting; a field the browser refuses on a hidden tab brings that tab back; Send test email comes back to Overview. Puts the settings back. |
| `uninstall_test.py` | Deleting the plugin (1.4.0), on a throwaway copy of the site: with *Delete all notebook data too* off (default) workspaces, notes, files and settings stay and only the scheduled jobs stop (one-off comment alerts too); with it on, everything goes. |
| `install.php`, `setup.php`, `wp-config.php`, `router.php`, `mail-log.php`, `steady-login.php` | Pieces of the site. `mail-log.php` writes emails to `wp-content/mail.log` instead of sending them. `steady-login.php` stops the sign-in page moving the cursor to the username box while a test types the password. |

## What the theme check looks at

As a member, on a phone and a desktop screen, on the app page and (with Divi) on a page
built with the Divi Builder that holds the shortcode in a Code module:

- the app starts, its script and styles load once, a workspace and a note open, and ticking
  a checklist item saves;
- nothing from the theme covers the app: checkboxes, the sticky app bar after scrolling
  (Divi's fixed header) and the quick add sheet;
- no sideways scrolling on a phone, a usable width on a desktop;
- the theme adds no bullets or numbers to the app's own lists;
- no JavaScript errors and no failed requests.

Also: the installed app hides the theme's header and footer; the plugin's settings page opens
and saves with the theme active; Divi's Theme Options still open; the Divi Visual Builder opens
on the app page without errors and shows a placeholder where the app goes; and no PHP
notices come from Family Notebook. PHP notices and Theme Options errors from the theme
itself are listed as `INFO`, not failed. Style differences from the default theme
(`style-diff.txt`) are listed for review, not failed: the app inherits the theme's base font
size, for example.

## Divi

Divi is a paid theme licensed to Quentin, so it is never committed here (this repository
mirrors to public GitHub). It lives in the private GitLab project
[lab/wp-test-fixtures](https://gitlab.cielocloud.dev/lab/wp-test-fixtures) as
`themes/divi4/Divi.zip` and `themes/divi5/Divi.zip`; replace a zip there to test a newer
Divi. The `theme-compat` job clones that project with its own job token (this project is
on its CI/CD job token allowlist, so no token is stored). Without a zip, that Divi run is
skipped.

## Running it yourself

Needs PHP 8.x (sqlite3, gd, zip, mbstring, xml), git, unzip, Node 22 and Playwright with
Chromium.

```sh
git clone --depth 1 https://gitlab.cielocloud.dev/lab/wp-test-fixtures.git /tmp/fixtures
FIXTURES=/tmp/fixtures tests/site/theme-matrix.sh      # default, Divi 4, Divi 5
# or one theme:
THEME_ZIP=/tmp/fixtures/themes/divi5/Divi.zip tests/site/setup-site.sh
node tests/site/theme_check.js
```

Reports go to `/tmp/famnb-theme-reports/<theme>/` (screenshots, `styles.json`,
`style-diff.txt`, `php-debug.log`). `CHROMIUM_PATH` points the check at a Chromium of your
own instead of Playwright's download. The site stays up at http://localhost:8099
(admin / admin-pass-123) after `setup-site.sh`.
