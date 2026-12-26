# Changelog

All notable changes to Family Notebook are listed here, newest first. Version numbers follow `MAJOR.MINOR.PATCH`. Download any release from the [Releases page](https://github.com/qrussell/family-notebook/releases).

## 1.4.0 (2026-12-26)

Seven new features: dates in your own calendar, signing in with an emailed link, printing and PDFs, workspace templates, notifications on phones and computers, lighter checks for changes, and editing notes without a separate edit mode.

### New

- **Add the notebook's dates to your calendar.** **Add to my calendar** in Upcoming gives each person a private calendar address with the dates, to-dos and due cards from every workspace they belong to, for Apple Calendar, Google Calendar, Outlook and others. Repeating dates repeat in the calendar too. **Make a new address** stops the old one; **Turn off** removes it. Administrators can turn the feature off under **Notes and email** in the settings.
- **Sign in with an emailed link.** The sign-in card offers **Email me a sign-in link instead**. The link works once, for 15 minutes, and only after tapping **Sign in** on the page it opens. Administrators always use their password. It works when registration is closed, and CAPTCHA plugins that protect the lost-password form protect it too. People who use the app from their home screen stay signed in for 90 days. Turn it off under **App** in the settings.
- **Print or save a note as a PDF.** **🖨️ Print** prints only the note, without the app's bars, buttons, comments or your theme's header and footer. A note with several pages asks **Print this page** or **Print all pages**, each page on its own sheet. Choose *Save as PDF* as the printer to keep a PDF.
- **Workspace templates.** Owners and Organizers can save a workspace's folders, notes, templates, colour and card with **Save as Template** in the workspace menu, and share it with everyone on the site. **Start from** in **New Workspace** makes a new workspace from it. Members, comments, ticks, due dates, photos and files are not saved.
- **Notifications on phones and computers (off by default).** When an administrator turns on **Notifications** under **Notes and email**, each person can tick **Also notify me here** in Email Alerts on each device. The alerts they chose (mentions, comments, date reminders) then also pop up there, and tapping one opens the note. The emails still come. On iPhone and iPad (iOS 16.4 or later), the app must be added to the Home Screen first. Notifications are encrypted for the device and go through the browser's push service (Apple, Google, Mozilla or Microsoft), which can't read them.
- **Edit notes where you read them.** **Edit Layout** is gone. The title edits in place. Each block has **✏️ Edit**, **↑**, **↓** and **×**, and a **+** adds a block right above it. Everything saves by itself a moment after you stop typing, and straight away when you leave the note.

### Faster

- **Lighter checks for changes.** An open note, its comments and the workspace now ask the site one small question every 15 seconds ("what changed since…?") and download a note only when someone else saved it. Before, they downloaded the whole note each time.

### Upgrading

- No action needed. Calendar subscriptions and email sign-in links are on by default. Notifications stay off until you turn them on under **Notes and email** in Settings > Family Notebook.
- The user guide's **Editing a note** section describes the new way of editing: https://family-notebook.cielocloud.org/guide/

## 1.3.2 (2026-12-25)

A big update built from what Professional Notebook added on the same code: a trash and note history, sign-up from invitations, a real app screen on phones, a faster start, privacy tools and more.

### New

- **Trash and note history.** Deleted notes and folders go to a trash for 30 days, where the workspace's owners, organizers and users can restore them. **Note history** shows earlier versions of a note and restores one.
- **Fuller backups.** Settings > Export Backup now also holds note comments, and can include the private photos and files and the notebook's settings. Older backups still import.
- **Contributor role.** Contributors can tick checklists, chores and ingredients and comment, but not change notes. Good for kids.
- **Who and when on checklist items.** Give an item a person and a due date; due items show in Upcoming.
- **Sign up from an invitation.** An emailed invitation is a single-use link (14 days) that lets the person create their account even when your site's registration is closed.
- **Forgot password in the app.** The reset happens on the notebook page, with a branded email. **Signed-in Devices** shows where else you're signed in and signs you out there.
- **One-click notebook page.** The settings page creates the notebook page for you, or uses the one you have.
- **App screen.** New sites show the notebook full screen, without the theme's header and footer (a setting switches back to the theme layout). The installed app always opens full screen.
- **Phone layout.** A tab bar with Home, Search, Upcoming and Me, a home screen for each workspace with what's coming up and what changed, and a quick workspace switcher.
- **Site Health checks** for the notebook page, email and scheduled jobs, and a **Send test email** button in the settings.
- **Your Data.** Everyone can download a zip of their notebook data, and delete their account after confirming through an emailed link. Their workspaces that others use pass to the next member. Suggested privacy policy text is under Settings > Privacy.
- **Duplicate a workspace** with its folders, notes, templates, photos, files and card, for next year's school folder or another trip. **Start fresh** unticks lists and clears due dates.
- **Licenses and updates through Cielo Cloud's license store** (the GitHub release only; the WordPress.org version is unchanged). A license changes nothing in how Family Notebook works: every site keeps every feature and gets updates.

### Faster

- **The app starts about twice as fast.** The main app file went from 402 KB to 196 KB; the note editor, big blocks and templates load when first used. The workspace list comes with the page, and the member table has indexes.

### Accessibility

- **Better contrast and keyboard access**, checked with axe-core on 15 screens. Grey text is darker, links in a workspace's colour are darkened enough to read, and header text on a workspace colour is picked by contrast, so some mid-tone colours (including the old default sky blue) now get dark text.

### Translations and Multisite

- A translation template ships in `languages/`, and translations also reach the parts of the app that load later.
- On Multisite, Family Notebook is activated on each site that needs it (network activation is refused), and uninstall cleans up every site.

### Upgrading

- **Deleting the plugin now keeps your data.** To remove everything when it is deleted, tick **When the plugin is deleted** in Settings > Family Notebook first.
- **Updates now come through Cielo Cloud's license store** (cielocloud.org) instead of a direct check of GitHub. The zip still downloads from GitHub. No action needed, and no license is required.
- The settings page offers to create the notebook page if it can't find one. Existing sites keep the theme layout; switch to the app screen in the settings if you like.

## 1.3.1 (2026-12-24)

Fixes and security hardening, many of them found while building Professional Notebook from the same code.

### Fixes

- **The notebook page works on WordPress 6.2 to 6.5.** It came up blank there because the app needed a script that WordPress only added in 6.6.
- **A note no longer saves as empty** when a number field holds a value too large to store.
- **Checklist and Chore Chart categories keep the order you wrote them in** (Morning, Afternoon, Evening), and Edit Layout has a **Category order** list to change it.
- **Two people editing at once** no longer reorders a note's pages, blocks or items.
- **Date chips stay** in text when someone who isn't an administrator saves a note or a text template.
- **Search:** results from an earlier search no longer appear, and a hit in the note that is already open switches to the right page.
- **Viewers no longer see tick boxes they can't use**; the boxes are labelled for screen readers.
- **In a narrow theme column** (like WordPress's default theme), the app bar buttons shrink to icons so the workspace ⋯ menu stays reachable, and the + button stays inside the column.
- **No zooming on iPhone** when tapping a field.
- **Offline use:** a server error while refreshing no longer removes the copy already on the device.
- **Uninstall on SQLite** now removes note and comment details too.
- Notes from a newer version keep their text exactly; a workspace created without a color gets the default one.

### Security

- **Invite links wait for a tap.** Opening an invite link shows a Join card with the code filled in instead of adding a signed-in person straight away, so a link preview or hidden image can't add someone to a workspace. People who sign up or sign in first see the card afterwards.
- **The notebook page can't be shown inside another site** (clickjacking protection). Page builders on your own site still work.
- **Private photos and files are no longer cached for a week**, so someone removed from a workspace stops seeing them at once.
- **Deleted accounts leave every workspace.** A workspace they owned passes to the next member (organizers first), or is deleted when nobody is left.
- **If an invitation email can't be sent**, the person inviting is told and given the link to share themselves.
- **The sign-in card works with CAPTCHA, login-limit and two-factor plugins**, and a wrong password brings you back to the card with a message.

### Upgrading

- No action needed.

## 1.3.0 (2026-12-11)

The biggest Family Notebook update yet: new blocks for organizing a household, templates, comments and email alerts, easier invitations, and private photos and files.

### New

- **Links block** for the sites your family uses (school portal, bill accounts), grouped by category, with pinning and copy. **Import Bookmarks** reads the bookmarks file that Chrome, Edge, Firefox or Safari exports, or addresses you paste, right on your device.
- **Contacts block** for doctors, sitters and neighbours, with tap-to-call, email and map buttons.
- **Dates block and Upcoming.** Birthdays, appointments and bills, with repeats and reminders. The calendar button shows everything coming up in a workspace.
- **Table, Board and Meal plan blocks.** A table with column types, sorting, filtering and totals. A board with columns, cards, a person and a due date (due cards show in Upcoming). A weekly meal plan that links meals to recipe notes and adds their ingredients to a shopping list.
- **Photos and Files blocks.** Photos are shrunk on the device before upload. Files are kept in a private folder (never in the Media Library) and only shown to members of their workspace. The settings page sets the storage per workspace (500 MB by default) and the largest file, and files no note uses any more are removed after 30 days.
- **Search** across all notes in a workspace.
- **More in text:** an insert menu with dividers, callouts, collapsible sections, code, links to other notes and date chips, plus **text templates** with fill-ins like today's date and your name.
- **Template gallery** with ready-made household packs, page templates (add one page to a note) and your own templates.
- **Comments and @mentions** on notes. Viewers can comment too.
- **Email alerts** for mentions, comments and date reminders, with an optional weekly digest. Each person picks theirs in the app, and a site-wide switch turns them all off.
- **Invite link and QR code.** Share a link or let someone scan a code to join a workspace, or join with a code. New members join as Viewers unless you choose otherwise.
- **Workspace card:** a logo (emoji or picture), a short "about" line, pinned notes and the members, at the top of each workspace.
- **First-run guide** that helps a new person start a workspace with ready-made notes, or join with an invite code.
- **Choose the blocks.** A new **Blocks** setting lets the site administrator turn off block types the family doesn't need. They leave the Add Block menu and the template gallery; blocks already in notes are kept.

### Under the hood

- Blocks are now registered in one place, cleaned field by field on the server, and indexed for search. A block saved by a newer version is kept untouched and shown with a notice.

### Upgrading

- No action needed; existing notes are unchanged.
- Email alerts and reminders are sent with WordPress's own mail and scheduled tasks (WP-Cron). If your site can't send email, add an SMTP plugin.
- On Nginx, add the rule shown in **Tools > Site Health** so the private photo and file folder can't be opened directly. Apache needs nothing.

## 1.2.7 (2026-12-10)

Deleting the plugin now removes every setting it added.

### Fixes

- **Clean uninstall.** Deleting Family Notebook now also removes the App Name and App Icon settings added in 1.2.6. The icon image itself stays in your Media Library.

## 1.2.6 (2026-12-09)

Give the notebook your own name and icon.

### New

- **App name and icon.** Two new settings on the Family Notebook settings page: **App Name**, and **App Icon**, picked from your Media Library. They change the name and icon at the top of the notebook, the browser tab on the notebook page, the login card, and the app people install on their phone or computer (its name, home screen icon and title). Leave them empty to keep "Family Notebook" and the standard icon. Use a square image of at least 512 by 512 pixels. People who already installed the app may need to reinstall it to see a new icon.

## 1.2.5 (2026-12-09)

The WordPress toolbar is only hidden on the notebook page, with a setting for each editing role.

### Fixes

- **Toolbar only hidden on the notebook page.** Family Notebook used to hide the WordPress toolbar across the whole site for everyone except administrators. Now it only changes the notebook page, and the rest of your site is left to WordPress. On that page the toolbar is always hidden for Subscribers and people with other non-editing roles. For Administrators, Editors, Authors and Contributors, a new **WordPress Toolbar** setting chooses Show, Show on desktop only (the default, hidden on phones) or Hide for each role.

## 1.2.4 (2026-12-08)

The author name now matches the website.

### Fixes

- **Author name.** The Plugins row now reads "By Cielo Cloud Plugins", as on the website.

## 1.2.3 (2026-12-08)

A tidier Plugins page row.

### Fixes

- **View details always shows on the Plugins page.** Sites that installed from GitHub could lose the link (and see "Visit plugin site" instead) when GitHub couldn't be reached during an update check, for example because of shared-hosting rate limits. The link no longer depends on that check.
- **Author line.** The Plugins row now reads "By Cielocloud Plugins", linking to [cielocloud.org](https://cielocloud.org/); the plugin's own website stays family-notebook.cielocloud.org. The extra cielocloud.org link is gone.

## 1.2.2 (2026-12-08)

A complete details window on the Plugins page.

### New

- **A complete View details listing.** Plugins → View details now shows the same tabs as a plugin from WordPress.org: Description, Installation, FAQ, Screenshots with pictures, and Changelog, with the plugin's banner, icon, requirements and contributors. It is built from the released readme.txt and the images in the repository. (Reviews and ratings only exist for plugins hosted on WordPress.org.)

## 1.2.1 (2026-12-08)

Better plugin details on the Plugins page.

### New

- **View details for GitHub installs.** The Family Notebook row on the Plugins page now always has a **View details** link, even when you're up to date. The details window shows the version, when it was released, the WordPress and PHP versions it needs, the WordPress version it's tested with, and the release notes with their formatting.
- **cielocloud.org link.** The Plugins page row now links to [cielocloud.org](https://cielocloud.org/), next to the version.

### Fixes

- **Details from other updaters.** If another plugin that installs plugins from GitHub (such as hub2wp) also tracks Family Notebook, its older saved copy no longer replaces Family Notebook's own details window.

## 1.2.0 (2026-12-08)

Family Notebook is getting ready for the WordPress.org plugin directory. Your notebooks, members and settings carry over on their own.

### New

- **Coming to WordPress.org.** Family Notebook now meets the WordPress.org plugin directory's requirements and has been prepared for submission. GitHub releases continue as before, with the same version numbers and notes.
- **Clearer plugin details.** The plugin's description, FAQ and screenshots are rewritten, and it links to its website and to [cielocloud.org](https://cielocloud.org/).

### Upgrading

- **Your data moves on its own.** Family Notebook now stores its data under new, more distinctive names. The first page load after updating moves your workspaces, members, notes, templates and settings across. Nothing is lost, and invitation links sent earlier still work.
- **WordPress 6.2 or newer** is now required (was 6.0). Tested up to WordPress 7.1.
- Sites that installed from GitHub keep getting updates from GitHub, including the "Check for updates" link.

### Under the hood

- **Tidier code.** Styles and scripts that were written into pages are now loaded as separate files, text shown in the admin is escaped and translatable, and settings are checked when saved.
- **Two builds.** The WordPress.org download leaves out the GitHub updater, because WordPress.org delivers its own updates.

## 1.1.12 (2026-12-08)

Check for Family Notebook updates whenever you like.

### New

- **Check for updates link.** On the Plugins page, Family Notebook now has a "Check for updates" link next to View details. It asks GitHub right away instead of waiting up to 12 hours, then tells you whether a new version is available, you're up to date, or GitHub couldn't be reached.

### Fixes

- **Updates on locked-down servers.** If your server couldn't reach wordpress.org, Family Notebook quietly skipped its own update check, so new versions never showed. It now checks GitHub either way.
- **Other plugins' details.** Family Notebook no longer blanks out information that other plugins add to the Plugins screens.

## 1.1.11 (2026-12-08)

Text blocks now work like the OneNote app: click in and type.

### New

- **Just click and type.** Text blocks no longer need Edit Layout. Click anywhere in the text and start typing; your changes save on their own a moment after you stop. People with view-only access can still only read.
- **Formatting toolbar.** While you type, a toolbar appears with undo and redo, text styles (Normal, Heading 1 to 3, Quote), bold, italic, underline, strikethrough, highlight colours, text colour, bullets, numbering, to-do checkboxes, indent, links, alignment and clear formatting. Buttons light up for the formatting where your cursor is.
- **To-do checkboxes in text.** Add checkboxes right inside a text block and tick them any time.
- **OneNote keyboard shortcuts.** Ctrl+1 to-do, Ctrl+. bullets, Ctrl+/ numbering, Ctrl+Alt+1 to 3 headings, Ctrl+Alt+H highlight, Ctrl+K link, Tab to indent, and more (Cmd on a Mac). Starting a line with "- ", "1. ", "[] " or "## " turns it into a list, to-do or heading.
- **Tidy paste.** Pasting from a web page, Word or Google Docs keeps headings, lists, links and bold/italic/underline, and leaves out other fonts, sizes and pictures. A pasted web address becomes a link.
- **Links you can open, edit or remove.** Click a link to see Open, Edit and Remove; Ctrl+click (Cmd+click) opens it.
- **Made for phones.** On a phone the toolbar sits just above the keyboard as one row you can swipe, with a Done button.

### Fixes

- **Saves a second apart.** Two saves to the same note within the same second could be treated as one, so the second could overwrite the first without merging. Each save now gets its own version, so both are merged.

See the [user guide](https://family-notebook.cielocloud.org/guide/#text) for all the shortcuts.

## 1.1.10 (2026-12-07)

A clearer way back from a note, and two display fixes.

### New

- **Labeled back button.** The back button at the top of a note now says where it goes, for example "‹ Groceries".
- **Tappable path on phones.** Under the bar, a path (workspaces › workspace › folder) takes you straight back to any level in one tap.
- **Clearer breadcrumbs on computers.** The breadcrumbs in the colored bar are bolder and underlined, so they read as links.

### Fixes

- **Installed app top bar.** In the app installed on a phone's home screen, the colored bar at the top (back button, title and the ••• menu) was hidden since 1.1.8. It shows again.
- **Buttons on hover.** On a computer, hovering over a green button such as Save Changes, Invite or Create Note no longer hides its label.

## 1.1.9 (2026-12-07)

Page tabs inside a note are easier to use on phones.

### New

- **Tap to open, press and hold for options.** Tapping a page tab now just opens that page. Press and hold a tab (or tap the ⋯ on the open tab, or right-click on a computer) to rename, move, duplicate or delete it. Renaming uses its own box instead of typing into the tab.
- **Tabs made for phones.** On a phone the tabs are large rounded buttons in one row that slides sideways, and the open page scrolls into view.
- **Pages list.** A new Pages button shows every page of the note. Tap a page to jump to it, or tap Reorder to move pages up and down; each move is saved straight away.

## 1.1.8 (2026-12-07)

The app is easier to get around on phones and looks cleaner on desktop.

### New

- **Back works inside the app.** The browser Back button, the Android back gesture and iPhone swipe-back now step back from a note to its folder and workspace instead of leaving the app. A reload or a shared link reopens the same place. In the installed iPhone app, swipe in from the left edge to go back.
- **Easier on phones.** The side drawer is replaced by large, easy-to-tap lists: workspace, then folders, then notes. A bar with a back button stays at the top while you scroll. Copy, Move and Delete are in a ⋯ menu that opens from the bottom of the screen.
- **Cleaner desktop layout.** A bar at the top shows where you are (for example Workspaces › Family › Meals). The folder list shows how many notes each folder holds and which one is open, folders show as cards, and notes as tidy rows with a ⋯ menu.
- **Smoother dialogs.** Pop-ups slide up on phones, and close with Escape or a click outside. Renaming a folder uses the app's own dialog instead of a browser prompt.

### Fixes

- **Edit Layout has a Cancel button**, and leaving a note with unsaved layout changes now asks first instead of discarding them.

## 1.1.7 (2026-12-07)

Shared notes now update quietly when someone else changes them.

### Fixes

- **No more popup or forced edit mode.** When someone else changed a note you were viewing, ticking an item could show a "Changes from another user were automatically merged safely!" popup and switch the note into Edit Layout. Both sets of changes are now combined and saved quietly, and the note stays in view mode.
- **Quick taps save reliably.** Ticking several items in a row no longer trips over your own earlier taps.
- **Renames are kept.** A note renamed by someone else now shows up on the next refresh, and your next tick no longer changes the name back.
- **Same item changed by two people.** If you and someone else change the very same item at the same moment while viewing, their version is shown with a short notice. The Edit Conflict screen is now only for clashes while you are editing the layout.
- **Merging keeps more of your changes.** A renamed page or a changed block setting is kept when it is combined with someone else's edits, including offline edits that sync later.

## 1.1.6 (2026-12-07)

Adds an optional offline mode, so your lists still open in the back of the grocery store or anywhere the signal drops.

### New

- **Offline use (optional).** Administrators can turn on *Offline Use* in the Family Notebook settings. Each person then chooses whether to turn it on for their device, after a notice that their notebooks will be stored locally on that device. You can change the notice text in the settings.
- **Works with a weak or missing signal.** With offline use on, the app opens from the copy on the device when the connection is slow or gone. You can read every note and tick, edit and add items. A bar at the top shows when you are offline and how many notes are waiting to sync.
- **Syncs when you are back online.** Changes made offline are sent automatically when the connection returns and are combined with anything other people changed meanwhile. If two people changed the very same item, the note opens in the Edit Conflict screen so you can choose what to keep.
- **Local data is cleaned up.** The copy on the device is deleted when you log out or turn offline use off, and from every device when an administrator turns the setting off.

### Fixes

- An expired security token on a page left open for a long time now refreshes itself instead of making saves fail.

### Upgrading

Offline use is off until an administrator turns it on. Creating or deleting folders, notes and workspaces, managing members and importing recipes still need a connection. See [Using the app offline](https://github.com/qrussell/family-notebook/blob/main/docs/USER-GUIDE.md#using-the-app-offline) in the user guide.

## 1.1.5 (2026-11-29)

A security and reliability update. **Everyone should update.** It also adds a Recipe block.

### New

- **Recipe block.** Keep ingredients and instructions side by side, switch between ½×, 1×, 2× and 3× servings, and tap **Add to List** to send the ingredients you still need to a shopping list, scaled and labeled with the recipe's name.
- **Import a recipe from a link.** Paste the address of a recipe page and the ingredients, steps and serving size are filled in for you. This works on sites that publish standard recipe data, which most recipe sites do.

### Security

- Notes can no longer be read through WordPress's public REST API or front-end URLs. The app is now the only way in.
- Roles are enforced by the server, not only hidden in the app. Viewers can only read, Users and above can edit, and Owners and Organizers manage members.
- Only Owners can grant, change or remove Owner access, and every workspace always keeps at least one Owner.
- Template actions check the workspace, and deleting a template can no longer remove other kinds of content.
- Notes and folders can't be moved, copied or created outside their workspace, and new notes can only use templates from that workspace or the global library.
- Formatted text and recipe instructions are cleaned when saved, which blocks stored scripts.
- Workspace join codes are stronger and are only shown to Owners and Organizers.
- The recipe importer is limited to members who can edit the workspace, and it can't be used to reach private network addresses.

### Fixes

- Formatted text saved by family members who aren't site administrators is no longer corrupted.
- Deleting a folder now also deletes the notes inside it, instead of leaving hidden orphaned notes.
- The bundled starter kit now installs when the plugin is activated.
- Notes copied from the starter kit into a new workspace no longer lose characters.
- Deleting a workspace now also deletes its workspace templates.
- Invitation emails no longer switch the site's other emails to HTML.
- Non-owners no longer see the Owner choice in the member list.
- Permission errors now return a proper "forbidden" status instead of looking like a server error.

### Under the hood

- Release zips are now built automatically by GitLab CI and GitHub Actions, and they now include `uninstall.php`, `readme.txt`, the license and the starter kit.
- New documentation: a Quick Start in the README, a full [User Guide](https://github.com/qrussell/family-notebook/blob/main/docs/USER-GUIDE.md) with screenshots, a [release guide](https://github.com/qrussell/family-notebook/blob/main/docs/RELEASING.md), and a project website at [family-notebook.cielocloud.org](https://family-notebook.cielocloud.org).

### Upgrading

Update from **Dashboard → Updates** as usual. No settings change and your data is untouched. Members who were only kept out of editing by the app's hidden buttons are now also blocked by the server, so if someone suddenly can't edit, check their role in **Manage Access**.

## 1.1.4 (2026-06-23)

- Confirmed compatibility with WordPress 7.0 and added the WordPress `readme.txt` file to the release.

### Upgrading

If 1.1.4 doesn't appear in **Dashboard → Updates** after clicking **Check Again**, install it by hand the same way as 1.1.3.

## 1.1.3 (2026-06-23)

- **Automatic updates.** New versions published on GitHub now show up in **Dashboard → Updates** like any other plugin.
- **Release notes in the dashboard.** **View details** on the Plugins screen shows what changed in the new version.

### Upgrading

This is the version that adds automatic updates, so it has to be installed by hand one last time. Download `family-notebook.zip` from the [Releases page](https://github.com/qrussell/family-notebook/releases), then go to **Plugins → Add New Plugin → Upload Plugin** and choose **Replace current with uploaded**. Later versions appear in **Dashboard → Updates**.

## 1.1.2 (2026-06-22)

- **Editing together.** When two people save the same note, their changes are merged automatically. If the same item was changed by both, the app shows both versions so you can choose which to keep.
- Open notes refresh on their own every 15 seconds and when you return to the app.

## 1.1.1 (2026-06-19)

- **Better iPhone support.** An **Install App** button walks iPhone and iPad users through adding Family Notebook to the home screen, and the installed app now uses the full screen.
- Improved installing the app on Android and desktop browsers.
- Added a script for building the release zip.

## 1.1.0 (2026-06-15)

- **Readable workspace colors.** Text on a workspace's color now switches between light and dark automatically, so any color stays readable.

## 1.0.0 (2026-06-13)

The first release.

- Private, shared **workspaces**, each with its own members and color.
- **Roles:** Owner, Organizer, User and Viewer.
- **Folders and notes**, with several pages (tabs) per note.
- **Blocks:** Text, Checklist with self-sorting categories, and Chore Chart.
- **Invite by email**, including people who don't have an account yet.
- **Copy and move** notes between folders.
- **Templates:** save note layouts, and export or import whole folders.
- **Starter kit:** new workspaces can start with a ready-made set of folders and notes.
- **Backups:** export and import workspaces from the admin screen, and reassign a workspace to a new owner.
- **Installable app** for phones, with a mobile-friendly layout.
- Ready for translation.
