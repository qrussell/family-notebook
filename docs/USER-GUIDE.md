# Family Notebook User Guide

This guide covers everything in Family Notebook, for the people who use it every day and for the site administrator who sets it up. If you only want to get running, the [Quick Start in the README](../readme.md#-quick-start) is shorter.

**Contents**

1. [How Family Notebook is organized](#1-how-family-notebook-is-organized)
2. [Setting up (administrators)](#2-setting-up-administrators)
3. [Signing in and installing the app](#3-signing-in-and-installing-the-app)
4. [Workspaces](#4-workspaces)
5. [Members and roles](#5-members-and-roles)
6. [Folders and notes](#6-folders-and-notes)
7. [Editing a note](#7-editing-a-note)
8. [Blocks](#8-blocks)
9. [Templates](#9-templates)
10. [Working together](#10-working-together)
11. [Printing](#11-printing)
12. [Backups, migration and recovery (administrators)](#12-backups-migration-and-recovery-administrators)
13. [Updating and uninstalling](#13-updating-and-uninstalling)
14. [Troubleshooting and FAQ](#14-troubleshooting-and-faq)

---

## 1. How Family Notebook is organized

| Level | What it is | Example |
| --- | --- | --- |
| **Workspace** | A private notebook shared by a group of people. Each workspace has its own members, roles and color. | *Smith Family*, *Kids' Schooling*, *Scout Troop 12* |
| **Folder** | A container for notes inside a workspace. | *Groceries*, *Chores*, *Recipes*, *Trip to Maine* |
| **Note** | A single document inside a folder. | *Costco Run*, *Weekly Chores*, *Grandma's Lasagna* |
| **Page** | A tab inside a note. A note always has at least one page. | *Week 1 / Week 2*, *Monday / Tuesday* |
| **Block** | A piece of content on a page: Text, Checklist, Chore Chart, Recipe, Table, Board, Meal Plan, Links, Contacts, Dates, Photos or Files. | A grocery checklist, a chore grid, the school's phone numbers |

One person can belong to many workspaces and switch between them. What you can do in each one depends on your [role](#5-members-and-roles) there.

---

## 2. Setting up (administrators)

### Requirements

* WordPress 6.2 or newer (tested up to 7.1) and PHP 7.4 or newer.
* An administrator account.
* For invitations: your site must be able to send email. Many hosts need an SMTP plugin for reliable delivery.
* For inviting people who don't have an account yet: visitor registration turned on (**Settings → General → Membership → Anyone can register**), or a social-login plugin.

### Install

1. Download `family-notebook.zip` from the [latest release](https://github.com/qrussell/family-notebook/releases/latest). Use the attached zip, not GitHub's "Source code" archive, which doesn't include the built app.
2. Go to **Plugins → Add New → Upload Plugin**, upload the zip and click **Activate**.

Activating the plugin creates its database tables.

### Create the app page

The quick way: open **Family Notebook** in the admin menu and, on the **Overview** tab, click **Create the notebook page**. It publishes a page with the shortcode and fills in **App Login URL** for you. Until a page shows the notebook, the Plugins screen reminds you.

The same box has **Page layout**. *App screen* (the default on new sites) shows only the notebook, full width, with a small link back to your site. *Inside my theme* keeps your site's menu, page title and footer around it; sites that had a notebook page before 1.3.2 start with this one. The installed phone app always shows only the notebook.

To use a page of your own instead (for example one already in your menu):

1. Create a new page (for example *Notebook*).
2. Add the shortcode `[family_notebook_app]` to the page content. In the block editor use a **Shortcode** block; in Divi use a **Code Module**; other builders have a text or shortcode module.
3. Publish the page.

The shortcode must be in the page's own content. If you put it in a theme-builder template, a global header or a widget, the app will not load.

Signed-out visitors to this page see a Family Notebook login form (with a Google button if the *Nextend Social Login* plugin is installed). Signed-in users see the app.

### Configure the plugin

Open **Family Notebook** in the admin menu. The settings are in five tabs:

* **Overview:** a health check (the notebook page, email and scheduled jobs) with **Send a test email**, and the **Notebook page** box with the page layout.
* **App:** app name and icon, App Login URL, Starter Kit Workspace, WordPress Toolbar, Offline Use, Offline Notice and Sign-in Link by Email.
* **Notes and email:** Blocks, Photos and Files, Email Alerts, Calendar Subscriptions and Notifications.
* **Backup:** export and import (see [Backups, migration and recovery](#12-backups-migration-and-recovery-administrators)).
* **Advanced:** what happens when the plugin is deleted, and Emergency Workspace Reassignment.

**Save Changes** saves the App, Notes and email and Advanced settings together, so you can change things on several tabs and save once. The main ones:

* **App Login URL:** the URL of your app page (the **Notebook page** box fills it in, or paste it yourself and save). Invitation emails link here, and the installed phone app opens here. If you skip this, links point to your site's home page instead.
* **Starter Kit Workspace:** choose a workspace whose folders and notes are copied into every **new** workspace. This is a handy way to give each family a ready-made grocery list, chore chart and so on. Choose *None (Start Empty)* to turn it off. Existing workspaces are not changed.
* **Offline Use:** tick *Let people use the app without a connection* to let each person keep a copy on their device (see [Using the app offline](#using-the-app-offline)). It is off until you turn it on. Turning it off later removes the copy from each device the next time the app opens there.
* **Email Alerts:** tick *Send email alerts to members* to let people get emails about mentions, comments, date reminders and an optional weekly digest. Each person chooses which ones they want in the app. Emails are sent by your site, so it must be able to send email.
* **Blocks:** untick any block type your family doesn't need. It disappears from the **Add Block** menu, and templates that use it are hidden. Blocks of that type already in notes are kept and still work. Text is always on.
* **Photos and Files:** the storage allowed per workspace (500 MB by default, 0 for no limit) and the largest single file (15 MB by default). Photos and files are kept in a private folder inside your uploads folder, never in the Media Library, and only members of the workspace can open them. Files that no note uses any more are deleted after 30 days. On an Nginx server, add the rule shown in **Tools → Site Health** so that folder can't be opened directly; Apache needs nothing.
* **Offline Notice:** the message people see before they turn offline use on, telling them their data will be stored on the device. Leave it empty to use the built-in wording.
* **Sign-in Link by Email** (on by default): the sign-in card offers to email a one-time sign-in link, so nobody has to remember a password. Administrators always sign in with their password. See [Signing in](#signing-in).
* **Calendar Subscriptions** (on by default): each person can add the notebook's dates to their own phone or computer calendar from **Upcoming**. Turning it off stops every calendar address at once.
* **Notifications** (off by default): lets each person also get their alerts as notifications on their phone or computer (see [Notifications on your phone or computer](#notifications-on-your-phone-or-computer)). It needs **Email Alerts** on. Notifications travel encrypted through the push service of each person's browser (Apple, Google, Mozilla or Microsoft), which delivers them but can't read them.

### A tip for a cleaner look

On the notebook page, the plugin hides the WordPress toolbar for Subscribers and for anyone whose roles aren't one of WordPress's editing roles. For Administrators, Editors, Authors and Contributors, pick **Show**, **Show on desktop only** (the default, which hides it on phone-sized screens) or **Hide** under **Family Notebook → App → WordPress Toolbar**. The toolbar on the rest of your site is left to WordPress. When the app is opened from a phone's home screen, it also hides common theme headers and footers (including Divi's) and shows its own slim title bar. If you want the same distraction-free look in a normal browser, give the app page a blank template with no header or footer.

---

## 3. Signing in and installing the app

### Signing in

Open the app page and sign in with your email (or username) and password. Use **Forgot Password?** to reset it. Tick **Remember Me** on your own devices so you stay signed in.

**No password handy?** Tap **Email me a sign-in link instead**, type your email, and open the link in the email within 15 minutes, then tap **Sign in**. Each link works once, and asking again replaces the older link. (Your administrator can turn this off, and administrators always use their password.) In the app installed on your home screen, you stay signed in for 90 days.

<img src="images/m-login.png" width="260" alt="The Family Notebook sign-in form on a phone">

### Installing on your home screen

Family Notebook can be installed like an app. It then opens full screen, without the browser's address bar or your site's header and footer.

**iPhone and iPad**

1. Open the app page in **Safari**.
2. Tap **📱 Install App** at the top of the screen.
3. Follow the steps shown: tap the **Share** button, then **Add to Home Screen**.

The Install App button only appears on iPhone and iPad when you are not already using the installed app.

<img src="images/m-ios-install.png" width="260" alt="The iPhone install guide">&nbsp;&nbsp;<img src="images/m-workspaces.png" width="260" alt="Family Notebook running as an installed app">

**Android, and Chrome or Edge on a computer**

Open a workspace, tap **•••** at the right of the colored bar and choose **📱 Install App**, then confirm. If you don't see the button, use your browser's menu and choose **Install app** or **Add to Home screen**.

### Your data and your account

Open a workspace, tap **•••** and choose **📦 Your Data** (on a phone it is also under **Me**).

- **Download my data** saves a zip file with everything the notebook keeps about you: your profile and email alert settings, the workspaces you belong to, the notes of the workspaces you own, your comments, and the photos and files you uploaded to your own workspaces.
- **Delete my account** emails you a link. Nothing happens until you open it and press **Delete my account** on the page it opens, within 24 hours. Your workspaces that others use go to the next member, your other workspaces are deleted with their notes and files, notes you added to other people's workspaces stay, and your comments stay without your name. Site administrators delete accounts under **Users** in the WordPress dashboard instead.

---

## 4. Workspaces

### Your workspaces

After you sign in you see **Your Workspaces**, one tile per workspace you belong to, with your role on each. Tap a tile to open it. Inside a workspace, **Switch Workspace** in the colored bar (on a computer) or the back button at its left returns to this list.

![Your Workspaces: one colored tile per workspace](images/workspaces.png)

### Create a workspace

The first time someone signs in with no workspaces, a short **guided setup** opens: name the workspace, pick a color and an emoji, choose some ready-made notes (a grocery list, emergency info and so on), then invite people. **I have an invite code** joins someone else's workspace instead, and **Skip setup** goes straight to the list. You can open it again later with **Use guided setup** on the workspace list.

To create one yourself:

1. Click **+ New Workspace**.
2. Enter a name and pick a **Theme Color**.
3. Click **Create Workspace**.

You become the workspace's **Owner**. If your administrator set up a starter kit, the new workspace already contains its folders and notes.

**Start from** offers your saved workspace templates: the new workspace gets the template's folders, notes, colour and card. Owners and Organizers save one with **Save as Template** in the workspace **•••** menu (people, comments, ticks, due dates, photos and files are left out), and can share it with everyone on the site.

The theme color appears throughout the workspace. Text on top of it automatically switches between light and dark so it stays readable, so any color works.

### The workspace card

The top of each workspace shows its card: a logo (an emoji or a small picture), a short **About** line, up to six **pinned notes** that everyone needs (the Wi-Fi password, the emergency numbers) and the members. Owners and Organizers change it with **🪪 Workspace Card** in the **•••** menu.

### Search and Upcoming

**🔍 Search** in the colored bar finds notes in the workspace by their words, including list items, links and contacts. The **📅** button shows **Upcoming**: dates, reminders and due board cards from every note in the workspace.

**Add to my calendar**, at the bottom of Upcoming, puts the dates from all your workspaces into your own calendar app: **Subscribe** for Apple Calendar or Outlook, **Google Calendar** for Google, or copy the address into any calendar that can subscribe to one. Your calendar refreshes it by itself (how often depends on the calendar app; Google can take several hours). The address is private to you: anyone who has it can see the dates, so **Make a new address** if it got shared by mistake (the old one stops working) or **Turn off** to remove it. Leaving a workspace takes its dates off your calendar too.

### Duplicate a workspace (Owners and Organizers)

Tap **•••** and choose **📋 Duplicate Workspace** to start a new workspace from this one, for example next year's school folder or another camping trip. The copy gets the folders, notes, templates, photos, files, the workspace card and the colour, and you are its owner.

- **Start fresh** (on at first) unticks checklists, chores and ingredients and clears due dates.
- **Copy the people too** (off at first) gives everyone the same role in the copy. Otherwise only you are in it, and you can invite people as usual.

Comments, note history and the trash are not copied.

### Edit or delete a workspace (Owners)

Owners open the **•••** menu at the right of the workspace's colored bar:

* **✏️ Edit Workspace** lets you change the **Workspace Name** and **Theme Color**. Click **Save Changes**.
* **🗑️ Delete Workspace** permanently deletes it together with **all** its folders and notes. This cannot be undone.

---

## 5. Members and roles

### What each role can do

| | Owner | Organizer | User | Viewer |
| --- | :---: | :---: | :---: | :---: |
| See folders and notes, print | ✅ | ✅ | ✅ | ✅ |
| Tick checklist items and chores | ✅ | ✅ | ✅ | — |
| Create, edit, copy, move and delete folders and notes | ✅ | ✅ | ✅ | — |
| Use, save, export and upload templates | ✅ | ✅ | ✅ | — |
| Add photos and files | ✅ | ✅ | ✅ | — |
| Comment and @mention | ✅ | ✅ | ✅ | ✅ |
| Invite members, change roles, remove members | ✅ | ✅ | — | — |
| Rename, recolor or delete the workspace | ✅ | — | — | — |

Viewers get a clean, read-only notebook. The add, edit and delete buttons are hidden, so nothing can be changed by accident. This works well for younger children or extended family who just need to see the list or schedule.

### Invite someone

Owners and Organizers:

1. Open the workspace and click **Manage Access** in the colored bar. On a phone, it's in the **•••** menu.
2. Type the person's email address and click **Invite**.

<img src="images/manage-access.png" width="600" alt="Workspace Access: invite by email, change roles, remove members">

What happens next depends on whether the email belongs to an account on your site:

* **They already have an account:** they're added immediately as a **Viewer**, and they get an email saying they have access. Change their role in the member list if they should be able to edit.
* **They don't have an account:** they get an email with a **Create Account & Join** button. The link remembers which workspace they were invited to for one hour. Once they register and sign in, they're added as a **Viewer**. This requires visitor registration or a social-login plugin (see [Requirements](#requirements)).

Ask new people to sign in for the first time from the same browser they opened the invitation link in, and within an hour. Otherwise just invite them again after they've created their account.

### Invite with a link or QR code

In **Manage Access**, the **Invite link** section has a link to copy or **Share**, a **QR Code** to scan with a phone camera, and a short code. Anyone with the link or code who signs in joins the workspace, as a Viewer unless you pick another role next to **People who join become**. **Reset link** makes the old link and code stop working. Someone who already has the code can also use **Have a code? Join a workspace** on their workspace list, or **I have an invite code** in the guided setup.

### Change a role or remove someone

In **Manage Access → Current Members**, Owners and Organizers can pick a new role from the drop-down next to each person, or click **Remove**. The Owner can't be removed from the list. To hand a workspace over, first make the other person an Owner.

---

## 6. Folders and notes

### Find your way around

The colored bar at the top always shows where you are, and the app remembers it in the page address. That means your browser's **Back** button, Android's back gesture and the iPhone's swipe-back all take you one step back, and you can bookmark or share a link to a note.

**On a computer**, the **Folders** list on the left shows how many notes each folder holds. Opening a workspace shows its folders as cards; click one to see its notes. The breadcrumbs in the colored bar (*Workspaces › Smith Family › Groceries*) are links, so you can jump straight back to any level. The back button at the left of the bar is labeled with where it goes.

![A folder of notes on a computer](images/folder-view.png)

**On a phone**, you move through simple lists: tap a folder to see its notes, then tap a note to open it. The back button at the top left names the place it returns to (for example **‹ Groceries**), and the path under the bar (**⊞ › Smith Family › Groceries**) lets you tap straight back to any level. The **⊞** returns to your workspaces.

### Create a folder or note

The quickest way is the round **+** button in the bottom-right corner (**Quick Add**):

* **📁 New Folder:** type a name and click **Create Folder**.
* **📝 New Note:** type a title, choose the destination folder, optionally pick a template to start from, and click **Create Note**.

You can also:

* click the **+** next to **FOLDERS** in the folder list (on a phone, choose **📁 New Folder** in the **•••** menu), type a name and click **Save** to add a folder, or
* open a folder and click **+ New Note**. Type a title (for example *Costco Trip*) and choose **Blank Note** or **Start From Template**.

<img src="images/m-quick-add.png" width="260" alt="Quick Add on a phone">&nbsp;&nbsp;<img src="images/m-folder.png" width="260" alt="A folder of notes on a phone">

The first time a brand-new, empty note opens, it opens straight into edit mode so you can add blocks.

### Rename or delete a folder

Open the folder and use the **•••** button next to its name: **✎ Rename Folder**, **⬇️ Export Template** or **🗑️ Delete Folder**. Deleting a folder deletes **all** the notes in it. Deleted folders and notes are removed permanently, not moved to a trash.

### Copy, move or delete a note

Each note in a folder has a **•••** button with these options:

* **Copy Note:** choose a destination folder. You can change the title of the copy.
* **Move Note:** choose a destination folder.
* **Delete Note:** removes it permanently after you confirm.

A good habit is to keep a master note (say *Weekly Groceries*) and copy it each week instead of editing the original.

---

## 7. Editing a note

There is no separate edit mode: you change a note where you read it, and **everything saves by itself** a moment after you stop typing, and straight away when you leave the note. There is no Save button to remember.

* **Text** blocks: click anywhere in the text and type.
* **Tick** checklist items, chores, recipe ingredients and to-do boxes in text, and change a recipe's servings.
* **The title:** click it and type. Press **Enter** to keep it or **Esc** to undo.
* **Other blocks:** point at a block (on a phone, the buttons are always shown) and tap **✏️ Edit** to add or change its items, categories and settings, then **✓ Done**.
* **Move or remove a block** with **↑**, **↓** and **×** on the block. A deleted block can be brought back from **Note history**.
* **Add a block:** **+ Add Block** at the bottom of the page, or the **+** at the top left of a block to add one just above it. Pick from **Write**, **Lists**, **Organize** or **Photos and Files**, or add a whole page from a template. (Your administrator can turn some block types off.) A new block opens ready to edit.
* **💾 Save as Template** saves the note as a reusable [template](#9-templates).

Viewers and Contributors see the note without these buttons.

![A note: tick items off as you shop](images/checklist.png)

To go back, use the labeled back button at the top left (for example **‹ Groceries**), the breadcrumbs, or your browser's or phone's own back. On a phone, the path under the bar takes you to any level in one tap.

### Pages (tabs)

Use pages to split a long note, for example one page per week or one per child.

* **Tap a tab** to open that page.
* **+ Add Page** adds a page.
* For a page's options, tap the **⋯** on the open tab, or **press and hold** any tab (on a computer you can also right-click or double-click it): **Rename Page**, **Move Left**, **Move Right**, **Duplicate Page** or **Delete Page**.
* The pages button next to **+ Add Page** (☰ with the number of pages) lists every page. Tap one to jump to it, or tap **↕ Reorder** to move pages up and down, then **Done**.
* On a phone the tabs sit in one row that you can slide sideways.
* A note must keep at least one page.

<img src="images/m-tabs.png" width="260" alt="Page tabs on a phone, with the pages button showing four pages">

---

## 8. Blocks

### Text

A notebook page for notes, instructions, plans or journaling, and it works like OneNote: **click into the text and type**. Your changes save on their own a moment after you stop typing. (Viewers can read the text but not change it.)

While you type, a toolbar appears at the top of the block:

* **Undo** and **Redo**
* **Text style:** Normal text, Heading 1, Heading 2, Heading 3 or Quote
* **Bold**, **Italic**, **Underline**, **Strikethrough**
* **Highlight** (yellow, green, blue, pink or orange; the arrow picks the colour) and **Text colour**
* **Bullets**, **Numbering** and **To-do checkboxes**, plus **Decrease** and **Increase indent**
* **Link**, **Alignment** (left, center, right) and **Clear formatting**

<img src="images/text-editor.png" width="700" alt="A text block being edited: the toolbar with text styles, highlight, lists and to-do checkboxes">

**To-do checkboxes** sit right in the text. Tick or untick one by clicking its box, any time.

**Links:** select some text and click **Link** (or press **Ctrl+K**), then paste or type the address. Click a link to see **Open**, **Edit** and **Remove**; **Ctrl+click** (**⌘+click** on a Mac) opens it straight away.

**Pasting** from a web page, Word or Google Docs keeps headings, lists, links and bold/italic/underline, but leaves behind other fonts, sizes, colours and pictures, so the page stays tidy. Paste a web address on its own and it becomes a link.

**Typing shortcuts:** start a new line with one of these, then a space:

| Type | You get |
|---|---|
| `-` or `*` | a bulleted list |
| `1.` | a numbered list |
| `[]` | a to-do checkbox |
| `#`, `##`, `###` | Heading 1, 2 or 3 |
| `>` | a quote |

**Keyboard shortcuts** (the same as OneNote; use **⌘** instead of **Ctrl** on a Mac). Hover over a toolbar button to see its shortcut.

| Shortcut | Does |
|---|---|
| Ctrl+B / Ctrl+I / Ctrl+U | Bold / Italic / Underline |
| Ctrl+- | Strikethrough |
| Ctrl+1 | To-do checkbox (press again to tick it) |
| Ctrl+. | Bullets |
| Ctrl+/ | Numbering |
| Ctrl+Alt+1, 2, 3 | Heading 1, 2, 3 |
| Ctrl+Shift+N | Normal text (clear formatting) |
| Ctrl+Alt+H | Highlight |
| Ctrl+K | Link |
| Tab / Shift+Tab | Indent / outdent a list item |
| Ctrl+Z / Ctrl+Y | Undo / Redo |

**On a phone or tablet** the toolbar sits just above the keyboard as one row. Swipe it sideways for more buttons, and tap **✓** when you're done.

<img src="images/m-text-editor.png" width="260" alt="Editing text on a phone, with the formatting toolbar above the keyboard">

If someone else changes the same note while you're typing, their changes to other blocks are merged in. If you both change the same text block at the same moment, you'll see their version and a short notice asking you to check your last change.

### Checklist

Perfect for groceries, packing lists and to-dos.

* While editing the checklist, type an item and press **Enter** to start the next one. Press **Backspace** on an empty item to remove it.
* Give items a **category** (for example *Produce*, *Dairy*, *Frozen*). Items are automatically grouped under their category headings, sorted alphabetically, with uncategorized items at the end. That turns a grocery list into an aisle-by-aisle list without any dragging. Use **+ Add Category** to start a new group; new items added inside a group inherit its category.
* Tap an item to tick it off. It's crossed out and saved immediately for everyone.

### Chore Chart

A weekly grid with one row per chore and a box for each day from Monday to Sunday.

* While editing the chore chart, add tasks with **Add Task** and group them with **+ Add Category**. A category per child (*Emma*, *Jack*) works well.
* Tap a day's box to mark the chore done.

<img src="images/chore-chart.png" width="700" alt="A weekly chore chart grouped by child">

To start a fresh week, copy the note, or save it as a template and create a new note from it. Templates always start with every box cleared.

### Recipe

A recipe card with **Ingredients** on one side and **Instructions** on the other.

<img src="images/recipe.png" width="700" alt="A recipe at 2x servings">

**Import a recipe from a website**

1. Click **✏️ Edit** on the recipe block.
2. Paste the recipe page's address into **Paste a recipe URL to auto-fill...** and click **Import Recipe**.
3. If the page has more than one recipe, pick the one you want.

The ingredients, instructions and serving count are filled in for you. The importer reads the standard recipe information that most recipe websites publish. If a site doesn't publish it, you'll see *No compatible recipe data found on this page*, and you can type the recipe in yourself.

**Enter a recipe by hand**

While editing the recipe, use **Add Ingredient** (each ingredient has a quantity, a name and an optional category) and type the steps under **Instructions**. Set the recipe's normal **Servings** number at the top.

<img src="images/recipe-edit.png" width="700" alt="Editing a recipe: import from a URL, or enter quantities and ingredients">

**Scale it**

Use the **Servings** drop-down to switch between **½x**, **1x**, **2x** and **3x**. Ingredient quantities are recalculated for you. Quantities need to be numbers (like `2`, `0.5` or `1 1/2`) to scale.

**Send ingredients to a shopping list**

1. Tick off anything you already have.
2. Click **🛒 Add to List**, choose the destination note under **Send to:** and click **Send Ingredients 🚀**.

Every unticked ingredient, at the current serving size, is added to the first checklist in that note (one is created if the note has none). Each item is labeled with the recipe's name, for example *2 cups flour [Pancakes]*, and keeps its category so it lands in the right aisle.

<img src="images/recipe-send.png" width="700" alt="Sending ingredients to the Weekly Groceries list">

### Table

Rows and columns, like a small spreadsheet. Each column has a kind: text, number, checkbox, date, or a choice from a list. Click a column heading to sort, use the filter box to find rows (it appears once a table has more than five rows), and number columns show a **Σ** total. Edit cells right in the table.

### Board

Cards in columns, such as **To do**, **Doing** and **Done**. Each card can have a note, a person and a due date. **Next →** moves a card to the next column, and its menu moves it anywhere. Cards with a due date that aren't in the last column show in **Upcoming**, and their reminders can be emailed.

### Meal Plan

A week of meals, one row per day, starting on the day your site's week starts. While editing it, choose which meals to plan (breakfast, lunch, dinner, snack). Tap **+ Plan** to add a meal: type it, or pick a recipe note and its name is filled in. **📖 Recipe** opens the linked note. **🛒 Add ingredients to a list** collects the ingredients still unticked in the linked recipes and adds them to the first checklist of the note you pick, such as your grocery list. **Clear week** starts over.

### Links

Websites your family uses: the school portal, bill accounts, the vet. Each link has a title, an optional note and a category. Use **📌 Pin to Top**, **📋 Copy Link**, **Edit** and **Delete** from its menu. The built-in **Bookmarks** template starts a page of them.

**⤓ Import Bookmarks** brings in links you already have:

* **From your browser:** in Chrome, Edge, Firefox or Safari, export your bookmarks to an HTML file (look for *Export bookmarks* in the bookmarks manager), then choose that file. Untick folders you don't want; folder names become categories unless you untick that option.
* **By pasting:** paste web addresses, one per line, with an optional title before or after each one.

The file is read on your device and only the links you import are saved. Links already in the block are skipped.

### Contacts

People and places with a phone number, email and address: the doctor, the sitter, the neighbours. Tap to **call**, **email** or open the address on a **📍 Map** (this opens Google Maps in your browser).

### Dates

Birthdays, appointments, bills and other dates, each with an optional time, a yearly, monthly or weekly repeat and a reminder a few days before. Dates show in **Upcoming** and can be emailed as reminders.

### Photos

Add photos from your phone or computer. They are made smaller on your device before upload, to save space and data. Tap a photo to see it full size and use the arrows to go through them. Add a caption, or a link to a shared album kept elsewhere (Google Photos, iCloud and so on).

### Files

Attach documents such as a PDF of the school calendar or the insurance card. Pictures and PDFs open in the browser; other files download. **Manage Access** shows how much of the workspace's storage is used.

Photos and files are private to the workspace: only signed-in members can open them, and they never appear in your site's Media Library.

---

## 9. Templates

Templates let you reuse a layout instead of rebuilding it each time.

### Save a note as a template

Open the note, click **💾 Save as Template** and give the template a name. Ticked checklist items and chore boxes are cleared in the saved template, so it always starts fresh. Templates you save are available to everyone in the same workspace.

### Start a note from a template

When creating a note (from Quick Add or **Create a New Note**), choose **Browse templates** to open the template gallery. It has built-in household packs (school, home, health, travel and more), your workspace's own templates and global ones. Search or filter by category, look at a preview, then **Use This Template**. **+ Add Block → Page from template** adds a single page from a template to the note you're in.

### Text templates

In a text block, the **Insert** menu adds dividers, callouts (note, tip, warning), a collapsible section, code, a link to another note and today's date. Under **Text templates** you can insert saved pieces of text, or save the selected text as a new one. A text template can contain fill-ins that are replaced when you insert it: `{{date}}`, `{{time}}`, `{{me}}` (your name), `{{note}}` (the note's title) and `{{workspace}}`.

### Save a whole workspace as a template

Owners and Organizers can save a workspace's folders, notes, its own templates, colour and card with **Save as Template** in the workspace **•••** menu. Members, comments, ticks, due dates, photos and files are not included. Tick **Let everyone on this site use it** to let others use it too. To use it, pick it under **Start from** when you create a workspace.

### Share a whole folder

* **↓ Export Template** downloads the selected folder and all its notes as a `.json` file.
* **↑ Upload Template** imports such a file into the current workspace as a new folder named *(Imported)*.

This is an easy way to share a folder between your own workspaces, or with friends who run Family Notebook on their own sites.

### Templates for every workspace (administrators)

In the WordPress admin, open **Templates**. Each template has a **Template Scope** box: choose **🌎 Global (All Workspaces)** to make it available everywhere, or a single workspace to limit it. Templates are deleted here too.

---

## 10. Working together

Family Notebook is built for several people using the same notes at once.

* **Live refresh:** while a note is open, a small check asks every 15 seconds whether anyone changed it, and downloads the note only when they did. It also checks whenever you come back to the tab or app. While you're typing in a text block it waits, so the page never jumps under your cursor, and catches up when you click away.
* **Automatic merge:** if someone else saved the note while you were working on it, the app combines both sets of changes, for example two people adding different grocery items. You'll see *Changes from another user were automatically merged safely!*
* **Edit conflicts:** if you both changed the **same** thing, you'll see **⚠️ Edit Conflict Detected!** with the server's version and your version side by side. You can:
  * **Discard My Changes & Reload** to keep the other person's version,
  * **Force Save (Overwrite Server)** to keep yours and replace theirs, or
  * **Cancel (Keep Editing)** to go back and adjust before saving.

Sending recipe ingredients to a list is merge-safe too. If the list changes at the same moment, the app re-reads it and tries again.

### Comments and @mentions

Every note has **💬 Comments** at the bottom. Everyone in the workspace can read and add them, Viewers included. Type **@** to mention someone; they're notified. You can edit or delete your own comments, and Owners and Organizers can delete any. Comments need a connection.

### Email alerts

If your administrator turned them on, **✉️ Email Alerts** in the workspace **•••** menu chooses which emails you get: when someone mentions you, new comments on notes you take part in, date and due-card reminders, and a weekly digest of what changed. Reminders are sent once a day in the morning.

### Notifications on your phone or computer

If your administrator turned notifications on, **Email Alerts** also has **Notifications on this device**. Tick **Also notify me here** and allow notifications when your browser asks. The alerts you chose above (mentions, comments and reminders, not the weekly summary) then also pop up on that device, and tapping one opens the note. The emails still come. **Send a test** checks that it works. Turn it on separately on each phone or computer; untick it to stop.

* **iPhone and iPad** (iOS 16.4 or later): add the app to your Home Screen first ([Installing on your home screen](#installing-on-your-home-screen)), open it from there, then turn notifications on in Email Alerts.
* **Android, Windows, Mac and Linux:** Chrome, Edge, Firefox, Samsung Internet and Safari all work, in the browser or the installed app.
* If you blocked notifications for the site, allow them again in your browser's or phone's settings first.

### Using the app offline

If your administrator allows it, you can keep Family Notebook on your phone or computer so it still works in the back of the grocery store or anywhere the signal drops.

1. On the workspace screen, tap **Set up offline use** (or the **Use offline** button at the top).
2. Read the notice: your notebooks will be stored locally on this device. Only do this on a device you trust.
3. Tap **Store data on this device**. The button changes to **✓ Available offline**.

What happens then:

* **With a connection** the app works as usual and keeps the device copy up to date. If the connection is slow, it shows the device copy straight away instead of waiting.
* **Without a connection** the app opens from the device copy. You can read every note and tick, edit and add items in your notes. A bar at the top says *Offline* and how many notes are waiting to sync.
* **When the connection returns** your changes are sent automatically and combined with anything other people changed meanwhile, the same way as the automatic merge above. If someone changed the very same item, the bar names the note; open it to see the **Edit Conflict** screen and choose what to keep.
* Creating or deleting folders, notes and workspaces, managing members and importing recipes need a connection.

To stop, tap **✓ Available offline** and then **Turn off and delete local copy**. Logging out also deletes the copy from the device. Changes that have not synced yet are lost if you log out or turn it off while offline, so reconnect first.

---

## 11. Printing

Open a note and click **🖨️ Print**. A note with several pages asks **Print this page** or **Print all pages** (each page starts on a new sheet under its title). Only the note is printed, without the app's bars, buttons, page tabs, comments or your site's header and footer, so you get a clean grocery list, chore chart or recipe card to stick on the fridge. To keep a PDF, choose **Save as PDF** (or **Microsoft Print to PDF**) as the printer. Your browser's own Print menu gives the same result.

---

## 12. Backups, migration and recovery (administrators)

Export and import are on the **Backup** tab of the **Family Notebook** admin screen, and reassignment is on the **Advanced** tab. Standard WordPress backup and migration plugins (such as UpdraftPlus) already include Family Notebook's data, so these tools are mainly for moving workspaces between sites or keeping a separate copy.

<img src="images/admin-settings.png" width="700" alt="The Backup tab of the Family Notebook admin screen">

### Export a backup

Under **Export Backup**, tick the workspaces you want (or **Select All**) and click **Download Backup (.json)**. The file contains the workspaces, their folders, notes and templates, and each member's email address and role.

### Import a backup

Under **Import Data**, choose a `.json` backup file and click **Upload & Import**. The data is **added** as new workspaces; nothing existing is overwritten.

* Members whose email address matches an account on this site are added back automatically with their original roles.
* If no owner could be matched, you (the administrator) become the Owner. Invite anyone else again from **Manage Access**.

### Emergency Workspace Reassignment

If a workspace's owner leaves or their account is deleted, choose the workspace, enter the new owner's email and click **Assign New Owner**. That person becomes an Owner of the workspace (they must already have an account on the site).

---

## 13. Updating and uninstalling

### Updates

Family Notebook checks its GitHub releases for new versions. When one is available it appears in **Dashboard → Updates** and on the **Plugins** screen like any other plugin. Click **View details** to read the release notes, then **Update now**.

### Deactivating vs. deleting

* **Deactivate** stops the app but keeps all your data.
* **Delete** (from the Plugins screen, after deactivating) also keeps your data, so you can install the plugin again without losing anything. To remove everything, tick **When the plugin is deleted** on the **Advanced** tab first: deleting then **permanently removes** every workspace, member list, folder, note, template, photo, file and setting. Export a backup first if there's any chance you'll want it.

---

## 14. Troubleshooting and FAQ

**The page just says "Loading..." or shows the shortcode as text.**
Make sure the plugin is active and that `[family_notebook_app]` is in the page's own content (not a theme-builder template or widget). If you installed from GitHub's "Source code" download, reinstall using the attached `family-notebook.zip`, which contains the built app.

**Invitation emails never arrive.**
Your site probably can't send email reliably. Install and configure an SMTP plugin, then invite again. Also ask the person to check their spam folder.

**An invited person signed up but isn't in the workspace.**
The invite link only works if they sign in within an hour, in the same browser they opened the link in. Since they now have an account, just invite their email again. They'll be added immediately.

**Someone can see a note but can't tick anything.**
They're a Viewer. An Owner or Organizer can change their role to User in **Manage Access**.

**I don't see the ✏️ and 🗑️ workspace icons.**
Only Owners can change or delete a workspace, and those icons are shown on larger screens.

**The recipe importer says "No compatible recipe data found".**
That website doesn't publish standard recipe information. Enter the recipe by hand, or try the same recipe on another site.

**Recipe quantities don't change when I change servings.**
Only numeric quantities scale. Write `2` or `1 1/2` in the quantity box rather than *two* or *a handful*.

**The Install App button doesn't appear.**
On iPhone it only appears in Safari and disappears once you're using the installed app. On Android and desktop it appears when the browser offers installation. You can also use the browser's own menu.

**I see an Edit Conflict screen.**
Someone else changed the same part of the note at the same time. See [Working together](#10-working-together) for what each button does.

**Can I recover a deleted note or folder?**
Not from the app; deletions are permanent. Restore from a site backup, or import a Family Notebook export if you made one.

---

*Family Notebook is built by [Cielocloud.org](https://cielocloud.org). Source code and releases: [github.com/qrussell/family-notebook](https://github.com/qrussell/family-notebook).*
