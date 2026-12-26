=== Family Notebook ===
Contributors: qrussell
Tags: family, notes, checklist, chores, recipes
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A private, shared notebook for your family: lists, chore charts, recipes and notes in an app your family can install on their phones.

== Description ==

Family Notebook turns your WordPress site into a private, shared notebook for your family or small group. It runs as a fast app inside a normal WordPress page, works on phones, tablets and computers, and can be added to a home screen like a native app.

Use it for grocery and packing lists, weekly chore charts, recipes, homework notes, trip plans and anything else your household needs to keep in one place. Everything stays in your own WordPress database.

= Features =

* **Workspaces** for each group (for example *The Smith Family* or *Kids' Schooling*), each with its own members and color.
* **Roles:** Owner, Organizer, User and Viewer. Viewers get a read-only view.
* **Folders, notes and pages:** folders hold notes, and each note can have several pages (tabs).
* **Text** that works like OneNote: click in and type, and it saves as you go, with a formatting toolbar, to-do checkboxes and tidy paste.
* **Checklists** with categories that sort themselves, such as a grocery list grouped by aisle.
* **Chore charts** with a Monday-to-Sunday grid for each chore.
* **Recipes** with servings scaling, an "Add to List" button that sends ingredients to a shopping list, and an importer that fills a recipe in from a recipe web page.
* **Organize** with Links (with bookmark import), Contacts, Dates with reminders, Tables, Boards and a weekly Meal plan, plus search across a workspace.
* **Photos and files**, kept private to the workspace, with a storage limit you set.
* **Comments, @mentions and email alerts**, including date reminders and an optional weekly digest.
* **Invite link and QR code**, a workspace card with a logo and pinned notes, and a first-run guide.
* **Working together:** open notes refresh every 15 seconds and changes from several people are merged automatically.
* **Template gallery**, household template packs, text templates and a starter kit, so new notes and workspaces start with the layout you want. Administrators choose which block types are offered.
* **Installable app:** add it to a phone's home screen for a full-screen app without your theme's header and footer.
* **Offline use (optional):** when the administrator allows it, each person can keep their notebooks on their own device and keep working without a signal.
* **Invitations by email**, and **backups** you can export and import from the admin screen.

= Getting started =

1. Create a page, add the `[family_notebook_app]` shortcode and publish it.
2. Go to **Family Notebook** in the admin menu and paste the page's address into **App Login URL**.
3. Open the page, sign in and create your first workspace.

The full [User Guide](https://family-notebook.cielocloud.org/guide/) covers members, roles, blocks, templates, offline use and backups.

= Privacy =

Family Notebook stores workspaces, notes and members in your WordPress database. It does not track visitors, show ads or send your data to the plugin author. Every request requires a signed-in user, and a workspace's data is only returned to its members. On the notebook page, the WordPress toolbar is hidden for Subscribers and for people with other non-editing roles, so the notebook feels like an app. For Administrators, Editors, Authors and Contributors you choose Show, Show on desktop only (the default) or Hide in the settings. The rest of your site is unchanged.

Photos and files that members add are stored in a private folder in your uploads directory (`uploads/family-notebook/`), not in the Media Library, under random file names. They are only sent to signed-in members of their workspace. Photos are resized on the member's device before upload. Files no note uses any more are deleted after 30 days.

Email alerts (mentions, comments, date reminders and an optional weekly digest) are sent by your own site with WordPress's mail function, to members' account email addresses. Each member chooses which alerts they get, and the administrator can turn them all off. Comments and @mentions are stored with the note in your database.

== External services ==

Family Notebook connects to an outside website only when a workspace member uses **Import from URL** in a Recipe block.

* **What it does:** your WordPress server downloads the web page whose address the member typed, reads the recipe from the page's schema.org recipe data, and fills in the recipe block.
* **What is sent:** an ordinary web request for that address, from your server to the website the member chose. No information about your site's users or notes is sent.
* **When:** only when a member clicks **Import**. Nothing is fetched otherwise.
* **Terms and privacy:** the request goes to whichever recipe website the member chose, so that website's own terms of use and privacy policy apply.

Two buttons open another website in the member's own browser, only when tapped: **Map** on a Contacts block address opens a Google Maps search for that address (Google Terms of Service: https://policies.google.com/terms, Privacy Policy: https://policies.google.com/privacy), and links in a Links block open the site they point to. Your server sends nothing for these.

**Notifications on phones and computers (off unless the site owner turns them on):** when a person turns on "Notifications on this device" in Email Alerts, their browser gives your site an address at its push service, and your server sends each alert they would get by email (mentions, comments, date reminders) to that address as well. Which service depends on the person's browser: Apple (web.push.apple.com) for Safari and iPhone/iPad apps on the Home Screen, Google (fcm.googleapis.com) for Chrome, Edge, Samsung Internet and Android, Mozilla (push.services.mozilla.com) for Firefox, Microsoft (notify.windows.com) for some Edge versions on Windows. The message (title, a short text and a link to the note) is encrypted for that device, so the push service can't read it; it sees the device address, your site's public key, the time and the size. Emails are still sent. Apple: https://www.apple.com/legal/privacy/. Google Terms of Service: https://policies.google.com/terms, Privacy Policy: https://policies.google.com/privacy. Mozilla: https://www.mozilla.org/privacy/firefox/. Microsoft: https://privacy.microsoft.com/privacystatement.

The plugin makes no other outside requests.

**Licenses and updates (copies installed from the GitHub release zip only; the WordPress.org version never contacts these):** this plugin contacts Cielo Cloud's license server (cielocloud.org, or licenses.cielocloud.org when that can't be reached) when you use Get license, Activate or Deactivate, when the plugin is turned off or deleted, and about twice a day with WordPress's update check. It sends the license key and email when one is saved, this site's domain (and, on a multisite network where the plugin is turned on for the whole network, the main site's domain), the plugin's slug and its version. With the update check it also sends whether the plugin is active and licensed and the WordPress and PHP versions, and, unless the site's administrator chooses "Send only the minimum" in the plugin's License box, a system report to help reproduce problems: web server, database, memory limits, language, multisite, theme and parent theme, the version of the license code, and the other active plugins with their versions. No names, email addresses, users or content are sent. Every answer must be signed by the store, and every update zip must match the checksum the store gives. A license changes nothing in how Family Notebook works. Update downloads come from GitHub (api.github.com, github.com), which receives only an ordinary download request; View details also loads this readme, its screenshots, banner and icon from raw.githubusercontent.com. Terms and privacy: https://cielocloud.org/. GitHub Terms of Service: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service. GitHub Privacy Statement: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement.

== Source code ==

The app's JavaScript in the `build/` folder is compiled from the React source in `src/`, which is public at [github.com/qrussell/family-notebook](https://github.com/qrussell/family-notebook). To build it yourself: `npm install`, then `npm run build`.

== Installation ==

1. In WordPress, go to **Plugins > Add New**, search for "Family Notebook", then click **Install Now** and **Activate**.
2. Go to **Family Notebook** in the admin menu and click **Create the notebook page**. This publishes a page with the `[family_notebook_app]` shortcode and saves its address as **App Login URL**. (To use a page of your own instead, add the shortcode to it, publish it and paste its address into **App Login URL**.)
3. Make sure your site can send email. Family members you invite by email get a link to create their account, even when your site's registration is closed.

== Frequently Asked Questions ==

= Can people download their data or delete their account? =

Yes. Your Data, in the workspace menu, downloads a zip of the person's notebook data and deletes their account after they confirm through an emailed link. Suggested text for your privacy policy is under Settings > Privacy > Policy Guide.

= Can it be translated? =

Yes. The translation template is languages/family-notebook.pot. Put family-notebook-LOCALE.mo, and the JSON files that WP-CLI's `wp i18n make-json` writes for the app's texts, in wp-content/languages/plugins/.

= Does it work on WordPress Multisite? =

Yes, one notebook per site. Activate Family Notebook on each site that needs it (network activation is refused). Each site gets its own workspaces, settings and data.

= Where is my family's data stored? =

In your own WordPress database. Nothing is sent to the plugin author or to any other service.

= Who can see a workspace? =

Only the members of that workspace, and only after they sign in. Notes are not readable through the public WordPress REST API or front-end URLs.

= How do I invite someone? =

Open the workspace, click **Manage Access** and enter their email address. People with an account on your site are added right away as Viewers; others get an email with a link to create an account and join.

= Can I install it on my phone? =

Yes. On iPhone or iPad, open the app page in Safari and tap **Install App**, then follow the steps. On Android and in Chrome or Edge, use **Install App** in the workspace menu or the browser's **Install app** option.

= Does it work without an internet connection? =

Only if an administrator turns on **Offline Use** under **Family Notebook** in the admin menu. Each person then chooses whether to keep a copy on their own device. Changes made offline sync when the connection returns.

= Does it work with my theme or page builder? =

Yes. Put the shortcode in the page's own content (a Shortcode block, or a Code or Text module in Divi and other builders), not in a theme template, header or widget.

= What happens when I delete the plugin? =

Deactivating or deleting keeps your data, so you can delete the plugin and install it again (from a zip, for example) without losing anything. To remove everything when the plugin is deleted, tick "When the plugin is deleted" on the Advanced tab of the Family Notebook admin screen first: deleting then permanently removes all workspaces, notes, templates, photos and files, and settings, so export a backup first if you might want it back.

== Screenshots ==

1. A shared grocery list, grouped by store aisle.
2. A weekly chore chart.
3. A recipe with servings scaling and Add to List.
4. Text notes with the formatting toolbar.
5. Your workspaces, each with its own color.
6. Inviting family members and choosing their roles.
7. On a phone: a folder of notes.
8. On a phone: a checklist.
9. The settings page in the WordPress admin.

== Changelog ==

= 1.4.0 =
* Feature: Add the notebook's dates to your own calendar (private subscription address per person).
* Feature: Sign in with a one-time link sent by email (not for administrators).
* Feature: Print a note, or all its pages, without the app around it; save as PDF.
* Feature: Save a workspace as a template and start new workspaces from it.
* Feature: Optional notifications on phones and computers, as well as email (off by default).
* Feature: Edit notes in place: no more Edit Layout, everything saves by itself.
* Improvement: Open notes check for changes with a small request and download only what changed.

= 1.3.2 =
* Feature: Trash for notes and folders (30 days) and note history to see and restore earlier versions.
* Feature: Backups include note comments, and optionally photos and files and the settings.
* Feature: Contributor role (can tick lists and comment, not edit), and a person and due date on checklist items.
* Feature: Invited people can create their account from the invitation even when registration is closed.
* Feature: Forgot password and Signed-in Devices inside the app.
* Feature: One-click notebook page, a full-screen app layout, and a phone layout with a tab bar, workspace home and switcher.
* Feature: Faster first load (the app file is half the size and data comes with the page).
* Feature: Site Health checks and Send test email; translation template; Multisite per site.
* Feature: Your Data (download my data, delete my account) and suggested privacy policy text.
* Feature: Duplicate a workspace.
* Fix: Better contrast and keyboard access throughout (checked with axe).
* Change: Deleting the plugin keeps your data unless you turn on full removal in the settings.

= 1.3.1 =
* Fix: The notebook page works on WordPress 6.2 to 6.5 (it was blank).
* Fix: A note with a very large number no longer saves as empty; date chips stay when non-administrators save.
* Fix: Checklist and Chore Chart categories keep their written order, with a Category order list in Edit Layout.
* Fix: Simultaneous edits keep page, block and item order; search shows only current results.
* Fix: Narrow theme columns keep the app bar menu and + button reachable; no zoom on iPhone fields; Viewers no longer see usable tick boxes.
* Fix: Offline copies survive a server error; uninstall on SQLite removes all note data.
* Security: Invite links show a Join card instead of joining on open.
* Security: The notebook page can't be framed by other sites; private files are no longer cached for a week.
* Security: Deleted accounts leave every workspace; failed invitation emails give the inviter the link.
* Security: The sign-in card works with CAPTCHA, login-limit and two-factor plugins.

= 1.3.0 =
* Feature: Links (with bookmark import), Contacts, Dates with reminders and Upcoming, Table, Board and Meal plan blocks.
* Feature: Private Photos and Files blocks, with a storage limit per workspace and cleanup of unused files.
* Feature: Search across a workspace.
* Feature: Text insert menu (dividers, callouts, collapsible sections, code, note links, date chips) and text templates.
* Feature: Template gallery with household packs and page templates.
* Feature: Comments, @mentions and email alerts, including date reminders and a weekly digest.
* Feature: Invite link, QR code and join with a code; workspace card with logo and pinned notes; first-run guide.
* Feature: Blocks setting to choose which block types people can add.

= 1.2.7 =
* Fix: Deleting the plugin now also removes the App Name and App Icon settings. The icon image stays in the Media Library.

= 1.2.6 =
* Feature: App Name and App Icon settings (icon from the Media Library) change the name and icon in the notebook, the browser tab and the installed app.

= 1.2.5 =
* Fix: The WordPress toolbar is no longer hidden across the whole site. It is only hidden on the notebook page, always for Subscribers and other non-editing roles.
* Feature: A WordPress Toolbar setting for Administrators, Editors, Authors and Contributors: Show, Show on desktop only (default) or Hide.

= 1.2.4 =
* Fix: The author name reads Cielo Cloud Plugins, as on the website.

= 1.2.3 =
* Fix: View details always shows on the Plugins page, even when GitHub can't be reached.
* Fix: The author line reads By Cielocloud Plugins, without a second cielocloud.org link.

= 1.2.2 =
* Feature: View details shows the full listing: Description, Installation, FAQ, Screenshots and Changelog tabs, with the banner and icon.

= 1.2.1 =
* Feature: A cielocloud.org link next to the version on the Plugins page.
* Feature: Sites that installed from GitHub get a View details link with release notes, even when up to date.
* Fix: Another GitHub updater's saved copy no longer replaces Family Notebook's details window.

= 1.2.0 =
* Feature: Ready for the WordPress.org plugin directory, with a new description, FAQ and screenshots.
* Upgrading: Data moves to new, more distinctive names on the first page load after updating; nothing is lost and earlier invitation links still work.
* Upgrading: Requires WordPress 6.2 or newer; tested up to 7.1.
* Under the hood: Styles and scripts load as separate files, admin text is escaped and translatable, and settings are checked when saved.

= 1.1.12 =
* Feature: "Check for updates" link on the Plugins page checks GitHub right away and says whether an update is available.
* Fix: Sites that can't reach wordpress.org now still find Family Notebook updates.
* Fix: Family Notebook no longer interferes with other plugins' information in the Plugins screens.

= 1.1.11 =
* Feature: Text blocks work like OneNote: click in and type, changes save as you go, with a formatting toolbar (above the keyboard on phones), to-do checkboxes, OneNote keyboard shortcuts and tidy paste.
* Fix: Two saves to the same note within one second are no longer treated as one, so neither overwrites the other.

= 1.1.10 =
* Feature: The back button on a note names where it goes; phones get a tappable path to any level; clearer breadcrumbs on computers.
* Fix: The installed app shows its top bar (back button, title and menu) again.
* Fix: Green buttons keep their label when you hover over them.

= 1.1.9 =
* Feature: Tapping a page tab opens it; press and hold (or the ... on the open tab) to rename, move, duplicate or delete.
* Feature: Phone-friendly page tabs that slide in one row, and a Pages list for jumping between and reordering pages.

= 1.1.8 =
* Feature: Back button and swipe-back move within the app; reloads and links keep your place.
* Feature: Easier phone navigation with large lists, a sticky back bar and bottom-sheet menus; cleaner desktop layout with breadcrumbs and folder counts.
* Fix: Edit Layout has a Cancel button and asks before discarding unsaved layout changes.

= 1.1.7 =
* Fix: Changes by another user no longer show a popup or force the open note into edit mode; they merge and save quietly.
* Fix: Ticking several items quickly no longer causes conflicts, and someone else's note rename is no longer undone.
* Fix: Merging keeps page and block setting changes from both people.

= 1.1.6 =
* Feature: Optional offline mode. Admins enable it; each person turns it on per device after a notice that data is stored locally.
* Feature: Offline edits sync and merge with other people's changes when the connection returns.
* Fix: An expired security token on a long-open page now refreshes instead of failing saves.

= 1.1.5 =
* Feature: New Recipe block with servings scaling and "Add to List" for shopping lists.
* Feature: Import a recipe from a web page link (sites that publish schema.org recipe data).
* Security: Notes are no longer readable through the public WordPress REST API or front-end URLs.
* Security: Viewer, user, organizer and owner roles are now enforced by the server, not only in the app.
* Security: Only owners can grant or remove owner access, and a workspace always keeps an owner.
* Security: Template endpoints now check the workspace, and deleting a template only works on templates.
* Security: Notes and folders can't be moved, copied or created outside their workspace, and new notes only use templates from that workspace or the global library.
* Security: Rich text and recipe instructions are cleaned on save to block stored scripts.
* Security: Stronger workspace join codes, shown only to owners and organizers.
* Security: The recipe importer is limited to members who can edit the workspace and can't reach private network addresses.
* Fix: Formatted text saved by non-admin family members no longer gets corrupted.
* Fix: Deleting a folder now deletes the notes inside it.
* Fix: The bundled starter kit now installs on activation.
* Fix: Workspaces cloned from the starter kit no longer lose characters from note content.
* Fix: Deleting a workspace now also deletes its workspace templates.
* Fix: Invitation emails no longer switch the site's other emails to HTML.
* Fix: Non-owners no longer see the Owner choice in the member list.
* Fix: Permission errors now return a proper forbidden status.
* Build: Release zips are built by GitLab CI and GitHub Actions and now include uninstall.php, readme.txt, the license and the starter kit.
* Docs: Quick Start in the README, a full User Guide with screenshots, a release guide, a CHANGELOG.md and the project website family-notebook.cielocloud.org.

= 1.1.4 =
* Updated compatibility information for WordPress 7.0, and added readme.txt to the release.

= 1.1.3 =
* Feature: Added automatic GitHub updater.
* Feature: Added in-dashboard release notes.

= 1.1.2 =
* Feature: Several people can edit the same note; changes are merged automatically, and true conflicts show both versions to choose from.
* Feature: Open notes refresh every 15 seconds.

= 1.1.1 =
* Feature: Install App guide for iPhone and iPad, and full-screen app mode.
* Improvement: Better app install on Android and desktop browsers.

= 1.1.0 =
* Feature: Text on workspace colors switches between light and dark automatically.

= 1.0.0 =
* Initial release: workspaces, roles, folders and notes with pages, Text, Checklist and Chore Chart blocks, email invitations, templates, starter kit, backups and an installable app.
