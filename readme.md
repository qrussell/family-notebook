# Family Notebook for WordPress

**Family Notebook** turns your WordPress site into a private, shared notebook for your family or small group. It runs as a fast React app inside a normal WordPress page, works on phones, tablets and desktops, and can be installed on a home screen like a native app.

Use it for grocery and packing lists, weekly chore charts, recipes, homework notes, trip plans, and anything else your household needs to keep in one place.

📖 **New here?** Start with the [Quick Start](#-quick-start) below, then read the full [User Guide](https://family-notebook.cielocloud.org/guide/) (also [in this repository](docs/USER-GUIDE.md)). 🌐 Website: [family-notebook.cielocloud.org](https://family-notebook.cielocloud.org) · 📝 What's new: [CHANGELOG](CHANGELOG.md) · 📚 [All documentation](#-documentation)

![A shared grocery list in Family Notebook, grouped by store aisle](docs/images/checklist.png)

<p align="center">
  <img src="docs/images/m-workspaces.png" width="200" alt="Workspaces on a phone">
  <img src="docs/images/m-checklist.png" width="200" alt="Grocery list on a phone">
  <img src="docs/images/chore-chart.png" width="390" alt="Weekly chore chart">
</p>

---

## 🚀 Quick Start

You need a WordPress site (6.2 or newer, PHP 7.4 or newer) and an administrator account.

### 1. Install the plugin

1. Download `family-notebook.zip` from the latest release on the [Releases page](https://github.com/qrussell/family-notebook/releases/latest).
   Use the attached `family-notebook.zip`, not GitHub's "Source code" download, which does not contain the built app.
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, choose the zip and click **Install Now**.
3. Click **Activate**.

### 2. Create the app page

The quick way: go to **Family Notebook** in the WordPress admin menu and click **Create the notebook page**. It publishes a page with the shortcode and fills in **App Login URL**, so you can skip to step 4.

To use a page of your own instead:

1. Go to **Pages → Add New** and give the page a title such as *Notebook*.
2. Add the shortcode below to the page content (a Shortcode block, or a Code/Text module in Divi and other page builders):

   ```
   [family_notebook_app]
   ```

3. Publish the page and copy its URL.

### 3. Point the plugin at your page

1. Go to **Family Notebook** in the WordPress admin menu.
2. Paste the page URL into **App Login URL** and click **Save Changes**.
   This URL is used in invitation emails and as the start page of the installed phone app.

### 4. Create your first workspace

1. Open your app page. Visitors who are signed out see a login form; sign in with your WordPress account.
2. Click **+ New Workspace**, give it a name (for example *The Smith Family*), pick a color and click **Create Workspace**.
3. Open the workspace, click the round **+** button (Quick Add) and create a folder, then a note inside it.
4. In the note, click **+ Add Block** and add a **Checklist**, **Chore Chart**, **Text** or **Recipe** block. It opens ready to edit; everything saves by itself.

![Your workspaces, each with its own color](docs/images/workspaces.png)

### 5. Invite your family

1. In the workspace, click **Manage Access** in the colored bar (on a phone it's in the **•••** menu).
2. Enter a family member's email and click **Invite**.
   - If they already have an account on your site, they are added right away as a **Viewer**. Change their role to **User**, **Organizer** or **Owner** in the member list.
   - If they don't, they get an email with a **Create Account & Join** link. After they register and sign in, they join the workspace as a Viewer.
3. For invitations to new people to work, WordPress must let visitors register (**Settings → General → Anyone can register**) or you need a social-login plugin, and your site must be able to send email.

<img src="docs/images/manage-access.png" width="600" alt="Workspace Access: invite by email and set each member's role">

### 6. Put it on your phone

- **iPhone / iPad:** open the app page in Safari, tap **📱 Install App** and follow the steps (Share → **Add to Home Screen**).
- **Android / Chrome / Edge:** open a workspace, tap **•••** in the colored bar and choose **📱 Install App**, or use the browser menu's **Install app** option.

<img src="docs/images/m-ios-install.png" width="240" alt="The iPhone install guide">&nbsp;&nbsp;<img src="docs/images/m-folder.png" width="240" alt="The installed app on a phone">

That's it. See the [User Guide](https://family-notebook.cielocloud.org/guide/) for everything else: roles, templates, recipes, working together, backups and troubleshooting.

---

## ✨ Features

* **Workspaces:** keep separate notebooks for separate groups, such as *Smith Family*, *Kids' Schooling* or *Church Volunteers*. Each has its own members and theme color, and text automatically switches between light and dark to stay readable on that color.
* **Roles:** Owner, Organizer, User and Viewer. Viewers get a clean, read-only view with the edit buttons hidden.
* **Folders, notes and pages:** folders hold notes, and each note can have several pages (tabs) that you can rename, reorder, duplicate and delete.
* **Easy to get around:** the address follows where you are, so the browser's Back button and the phone's back swipe work as you'd expect. On a computer, breadcrumbs and a folder list with note counts; on a phone, simple lists you tap through, a labeled back button and a tappable path.
* **Content blocks:**
  * **Text** that works like OneNote: click in and type, and it saves as you go. A toolbar (above the keyboard on phones) gives headings, bold/italic/underline/strikethrough, highlight and text colour, bullets, numbering, to-do checkboxes, links and alignment, with OneNote's keyboard shortcuts, typing shortcuts like `- ` and `[] `, and tidy paste from web pages, Word and Google Docs.
  * **Checklist** with optional categories that sort themselves, which is great for grouping a grocery list by aisle.
  * **Chore Chart** with a Monday-to-Sunday grid for each chore.
  * **Recipe** with ingredients, instructions, a ½×/1×/2×/3× servings switch, an importer that fills the recipe in from a recipe website's URL, and an **Add to List** button that sends the ingredients to a shopping list.

    <img src="docs/images/recipe.png" width="600" alt="Recipe block with servings scaling and Add to List">
* **Working together:** open notes check for changes every 15 seconds with a small request, and when two people save the same note the changes are merged automatically. If the app can't merge them safely, it shows both versions side by side so you can choose.
* **Templates:** save any note layout to the template library, start new notes from a template, and export or import whole folders as `.json` files. Administrators can publish templates to every workspace.
* **Workspace templates:** save a whole workspace (folders, notes, colour and card) and start new workspaces from it.
* **Your own calendar:** each person can subscribe to the notebook's dates in Apple Calendar, Google Calendar or Outlook.
* **Notifications (optional):** alerts can also pop up on phones and computers, as well as by email.
* **Sign in with an email link:** no password needed, the link works once for 15 minutes.
* **Starter kit:** pick a workspace as the *starter kit*, and every new workspace begins with a copy of its folders and notes.
* **Installable app (PWA):** add it to a phone's home screen for a full-screen experience without your theme's header and footer, with a guided install prompt on iPhone.
* **Offline use (optional):** when the administrator allows it, each person can keep their notebooks on their own device. Ticks and edits made without a signal sync and merge when the connection returns.
* **Print or save as PDF:** a Print button gives you a clean copy of one page or the whole note, without the app around it.
* **Backups and migration:** export some or all workspaces to JSON from the admin screen and import them on another site. Members are re-linked by email address automatically.
* **Automatic updates:** new versions published on GitHub Releases show up in **Dashboard → Updates** like any other plugin.

## ⚙️ Administrator settings

Found under **Family Notebook** in the WordPress admin menu:

| Setting / tool | What it does |
| --- | --- |
| **App Login URL** | The page that holds the `[family_notebook_app]` shortcode. Used in invitation emails and as the installed app's start page. |
| **Starter Kit Workspace** | New workspaces automatically receive a copy of this workspace's folders and notes. Choose *None* to start empty. |
| **Offline Use** | Lets each person keep a copy of their notebooks on their own device, so the app works without a connection. Off by default. |
| **Offline Notice** | The message shown before someone turns on offline use. Leave it empty for the default text. |
| **Export Backup** | Downloads the selected workspaces (folders, notes, templates and member list) as a `.json` file. |
| **Import Data** | Restores a backup file as new workspaces. Members whose email address exists on this site are added back with their roles; you become Owner of any workspace that would otherwise have no owner. |
| **Emergency Workspace Reassignment** | Makes any user the Owner of a workspace, for example when the original owner's account was deleted. |

Templates that every workspace can see are managed under **Templates** in the admin menu (set *Template Scope* to *Global*).

## 🛡️ Security and privacy

* Everything lives in your own WordPress database. Nothing is sent to a third-party service, except that the recipe importer fetches the page whose URL you paste.
* Every request requires a signed-in WordPress user, and workspace data is only returned to that workspace's members.
* On the notebook page, the WordPress toolbar is hidden for Subscribers and other non-editing roles so the app feels like an app. For Administrators, Editors, Authors and Contributors, **Family Notebook → WordPress Toolbar** sets Show, Show on desktop only (default; hidden on phone-sized screens) or Hide. The rest of the site is unchanged. Developers can override the result with the `famnb_toolbar_mode` filter.

## 🗑️ Uninstalling

Deactivating the plugin keeps your data. **Deleting** the plugin from the Plugins screen permanently removes all workspaces, notes, templates and settings. Export a backup first if you might want it back.

## 💻 Developer guide

* **Stack:** React (via `@wordpress/scripts`), the WordPress REST API (`family-notebook/v1`), two custom tables (`famnb_workspaces`, `famnb_workspace_members`) and two custom post types (`famnb_note_page`, `famnb_template`). PHP functions, options and meta keys use the `famnb_` prefix; sites upgrading from 1.1.x have their old `fn_` data moved over automatically on the first page load.
* **Build:**

  ```bash
  npm install
  npm run build     # production build into /build
  npm start         # watch mode for development
  ```

* **Release zip:** `bin/build-zip.sh` builds `dist/family-notebook.zip` (on Windows, `build-zip.ps1` copies the same files). GitLab CI and GitHub Actions run it automatically for `v*` tags.
* **Releases, licenses and updates:** the GitHub/GitLab zip ships the Cielo License SDK (`cielo-license/`, unchanged from the store; don't edit it) and `cielo-license.json`. Sites then get updates from GitHub Releases as Cielo Cloud's license store (cielocloud.org) decides, with an optional free license. A license changes nothing in how the plugin works. The WordPress.org build (`bin/build-zip.sh --wporg`, `dist/wporg/family-notebook.zip`) leaves out the SDK, the JSON file, the `Update URI:` header and the store text in readme.txt, because WordPress.org updates its plugins itself. Directory icon, banner and screenshots are in `.wordpress-org/`. See [docs/RELEASING.md](docs/RELEASING.md) for the full release checklist.
* **License store setup:** `cielo-license.json` comes from the store's Licenses > Integrate page. Its `client` part (store addresses and public key) is what sites read. The rest is the product's setup, which Licenses > Settings > Set up a product from GitHub reads back from this repo's GitHub `main`. `bin/check-license-json.sh` (run in CI) checks the file and both zips. Never put license keys, secrets or a support end date in it.
* **Website:** the project site at [family-notebook.cielocloud.org](https://family-notebook.cielocloud.org) is served by GitHub Pages from the `docs/` folder: `docs/index.html` (screenshots in `docs/assets/`) and the user guide page `docs/guide/index.html`, which is generated from `docs/USER-GUIDE.md` by `python3 bin/build-guide-page.py` (needs `pip install markdown`). Run it after changing the guide and commit the result.
* **Translations:** strings use `@wordpress/i18n` with the `family-notebook` text domain.

## 📚 Documentation

| Document | For |
| --- | --- |
| [Website](https://family-notebook.cielocloud.org) | What Family Notebook does, with screenshots and a live demo |
| [User Guide](https://family-notebook.cielocloud.org/guide/) ([Markdown](docs/USER-GUIDE.md)) | Everyone: setting up, workspaces, members, notes, blocks, templates, offline use, backups, troubleshooting |
| [Quick Start](#-quick-start) | Getting running in five minutes |
| [CHANGELOG](CHANGELOG.md) | What changed in each version |
| [Releasing](docs/RELEASING.md) | Maintainers: how a version is built and published |

## 📜 License

GPLv2 or later, consistent with WordPress.

---

### Tips for Divi and other page builders

* Put `[family_notebook_app]` in a Divi **Code Module** (or any text/shortcode module). The shortcode must be in the page's own content, not in a theme builder template, global header or widget, or the app won't load.
* When the app is opened from the home screen, the plugin already hides common theme headers and footers (including Divi's). For a distraction-free page in a normal browser too, use a blank page template without a header and footer.

---

*Built by [Cielocloud.org](https://cielocloud.org)*
