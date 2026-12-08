=== Family Notebook ===
Contributors: qrussell, cielocloud
Requires at least: 6.0
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.1.12
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A decoupled React SPA for family note-taking and organization.

== Description ==

Family Notebook is a private, centralized notebook for your family. It functions as a single-page application (SPA) built with React, directly integrated into your WordPress environment.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/family-notebook` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Place the `[family_notebook_app]` shortcode on a page to render the app.

== Changelog ==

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
