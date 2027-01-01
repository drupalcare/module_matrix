# Changelog

All notable changes to the Module Matrix module will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

Entries before 1.1.0 were not kept in this file; see the release notes on
drupal.org.

## [1.2.2] - 2027-01-01

### Fixed
- Extend page: the names of core and custom modules no longer link to a drupal.org project that only shares their folder name, such as Datetime. Contrib modules link to the project named in their info file, or to their folder name in a Git checkout.

## [1.2.1] - 2026-12-31

### Fixed
- Drupal 11.5: the Style Mode and Accent Color look loads after the layout again on the Extend and Uninstall pages. Drupal 11.5 ignores the CSS weights the module used, so parts of the chosen style were overridden there.
- Uninstall page: the package list sits beside the modules on wide screens and becomes a scrolling strip below 62rem, as on the Extend page.
- Update Status settings: the selected radio no longer shows a stray check mark when the Selectify module is enabled.
- Module Matrix settings: the preview drawings on the choice tiles are no longer squashed when the Selectify module is enabled.

## [1.2.0] - 2026-12-03

Covers issue [#3643255](https://www.drupal.org/project/module_matrix/issues/3643255).

### Added
- Extend page: Source filter (Core, Contrib, Custom).
- Extend page: "Not required" toggle, which shows modules that no enabled module requires. Modules required only by themes are not counted.
- Extend page: search operators `requires:`, `requiredBy:` and `description:`, double-quoted phrases, and search by machine name.
- Extend page: Lifecycle and Stability moved into a "More filters" group that shows an "On" mark when one of them is ticked.
- Extend page: a live result count ("N checked", "Showing X of Y modules").
- Extend page: filters are kept in the address (`mm_q`, `mm_status`, `mm_source`, `mm_lifecycle`, `mm_stability`, `mm_update`, `mm_notreq`, `mm_pkg`), so a filtered view can be bookmarked and Back works.
- Extend page: a "Filter by updates" group inside More filters (Update available, Security update). It appears only when the Update Manager module is enabled and you may view the Available updates report.
- Extend page: an updates pill under the search field, for example "145 need updates (58 security)", linking to the Available updates report. It counts only modules shown on the Extend page; hidden and obsolete modules and Unsupported projects are not counted. It is shown before the result count, outside the live region, so filter changes do not announce it again. It does not fetch update data on page load.
- Available updates report: search and status filter (Up to date, Update available, Security update, Unsupported), a Reset button and a count (`mm_q`, `mm_update`; `mm_scope` holds the count switch, see below).
- Settings: "Schema version" option, off by default; shows each module's installed schema version.
- Links to drupal.org for dependencies that are missing from the site, when the dependency names its project.
- Update `module_matrix_update_10101()` adds the new setting. Run database updates after deploying.
- Available updates report and Update Status settings: both pages use the Module Matrix layout, Style Mode and Accent Color. The report starts with an update status summary (see the next entries), then lists the projects as one flat list per project type (Drupal, Modules, Themes and the not installed types core reports). Each project is a row that opens on demand; its status shows as an icon and a word (the status pill), and projects that need attention come first. The settings page has two panels, Checking and Notifications. Every core field is kept.
- Settings: "Apply Module Matrix to the Update pages" checkbox in the Colors section, on by default. When it is off, both pages render as core does, and the search and status filter on the Available updates report is removed too.
- Update `module_matrix_update_10102()` turns the Update pages switch on for existing sites. Run database updates after deploying.
- Available updates report: update status summary with three tiles (red "Security or unsupported", amber "Updates available", green "Up to date"), a bar, and a line saying how many installed projects are up to date. Selecting a tile filters the list to its statuses; selecting it again clears the filter. When the site checks disabled extensions, a Count switch (installed only or all) and a "Not installed" line with a "Show these N" button for not installed projects that need attention. The tile names come from `UpdateStatus::tileLabels()`, the one home.
- Available updates report: the page order is "Adjust layout and options" with the Module Matrix logo on top (as on the Extend page), the summary tiles and bar, one panel with the notes line, "Last checked" and the count switch, the Composer box, the filter bar, and then the side rail and the project list as two panels that reach the bottom of the page. The "Update status" heading is for screen readers only. The summary line that says how many installed projects are up to date is printed once.
- Available updates report: under Default Admin, Claro and Olivero, rows no longer take the theme's status tint on hover, headings keep their spacing, the open Composer box keeps its background, the command and Copy button line up, and the side rail divider is one line.
- Available updates report: a "Command for Composer sites" box, closed until opened, with `composer update drupal/<project> --with-all-dependencies` and a Copy button for each project that has an update or security update. A note above the commands reads "Run these in the project root of your site. Each project is managed by Composer here. Then run database updates (update.php or drush updatedb) and clear caches." The Copy button changes to "Copied" for two seconds and announces the result. On a page served over plain HTTP, where the browser Clipboard API is not available, it falls back to the browser's older copy function; if that fails too, the command is selected for copying by hand. A command is shown only when Composer installs `drupal/<project>` at the folder the module or theme runs from. Drupal core never gets a command; the report links to the drupal.org guide instead. Nothing is run by Module Matrix.
- Available updates report: the Drupal core row has a mood face (happy when up to date, alert when a newer release exists, panic for a security release, an unsupported or a revoked release) and one speech line. A core project whose status is not checked gets no face. The faces are decorative and hidden from screen readers.
- Available updates report: an "Open all" button that opens every visible row and then reads "Collapse all", and a status announcement when it is used. It leaves rows hidden by a filter as they are. Rows open and close with a short motion; the motion is skipped when the visitor prefers reduced motion.
- Available updates report: a side rail with "Needs attention" links (Security update, Update available, Unsupported, each with a project count) and "Project types" links that show how many projects of each type are up to date.
- Available updates report: a project whose status was not checked shows a "Check manually" link inside its row.
- Icons `arrow_circle_up`, `upgrade` and the three `core-face-*` faces added to `icons/`.
- Icons `security` and `mail` (Google Material Symbols, Apache License 2.0) added to `icons/`.

### Changed
- Extend page: with the sidebar on the left or right, on wide screens, the sidebar panel runs the full height of the list beside it. A scrollable sidebar keeps its own height. List rows have less space above and below, so more modules fit on the screen.
- The Extend filters read one list of groups from PHP (Status, Source, Lifecycle, Stability and Filter by updates), so a group is defined in one place and the script no longer keeps its own copy. The update status names are likewise defined once.
- The Colors section of the settings page says that Style Mode and Accent Color also apply to the Available updates and Update Status settings pages.
- The hook class takes its services through the constructor (and `create()` for a container compiled before the service existed) instead of calling `\Drupal::`. The update pages switch default is read from one function, `module_matrix_update_pages_enabled()`. The class still builds itself when a container compiled for 1.1.1 creates it with no arguments, so a site updating from 1.1.1 keeps working until the cache is rebuilt. The hook class also takes the theme extension list and the Drupal root, used to find a project's folder for the Composer command. Rebuild the cache after deploying, because the service definition changed.

### Fixed
- Extend page, Uninstall page and Available updates report: the sticky filter bar, and the side rail on the report, now stop below a fixed admin toolbar instead of sliding under it. Without a toolbar nothing changes.
- Available updates report: the side rail, the status boxes, the summary tiles and the count switch share one filter state. Every rail link filters the list, including the "Project types" links (`mm_type`), and the list no longer jumps when a link is clicked. "All projects" and Reset both show every project, with the count switch on all.
- Changing a filter ran the filter twice; it now runs once and adds one history entry.
- Refreshing the list after a change on the page no longer adds a second listener to each filter control.
- The Unavailable status filter now lists modules that are not installed and cannot be enabled.
- On Drupal 10 the Selectify skip mark was never set on the Uninstall page, because the `form_system_modules_uninstall_alter` hook had no procedural wrapper. It has one now.
- The links that open in a new tab (Adjust layout and options, and the two links in the settings form introduction) now carry `rel="noopener"`. The text of the three links changed, so a site with its own translation of them needs to translate them again.
- Available updates report: a release that its maintainers withdrew (revoked) now counts as a security problem everywhere: in the red tile, the status icon, the rail count and the Security update filter. The Drupal core row now says the release was withdrawn by its maintainers, instead of "no longer supported".
- Available updates report: "Everything is up to date" appears only when every installed project was checked. While some were not checked, the summary bar says so and the box stays hidden.
- Available updates report: a screen reader announces each tile as its number, its label and "Show these projects", and the name follows the Count switch. The "+N not installed" line is now a proper plural for translators.
- Available updates report: after "Show these", a reload keeps the not installed view, because it is now kept in the address. After a side rail link filters the list, keyboard focus moves to the list.
- Available updates report: side rail labels wrap onto a second line instead of being cut off, so they stay readable at large text sizes. The project status headings use the report's own background for better contrast.
- Composer commands: the project name check is stricter. A name that ends in a line break no longer gets a command. Valid names are not affected.
- The help page no longer fails with a type error when README.md is missing.
- Extend page, packages on the right: the package counts read "110 / 546" again instead of "546 / 110".
- Narrow screens: the package strip no longer rests scrolled 6px, so the first package keeps its inner spacing.
- Labels with no value are hidden: the compact Version line and the empty row under it, the "Stability: Unknown" chip, the screen-reader "Installed version" text on the report when a project has no version, "(0 security)" in the Extend update pill, and "+0 not installed" on the health tiles.
- Available updates report: "Compatible" and "Not compatible" are now translatable as whole strings, and the version summary for screen readers reads as one sentence. A site with its own translation of these needs to translate them again.

## [1.1.1] - 2026-11-27

Covers everything since 1.1.0, the last published release.

- Extend and Appearance pages: every module and theme description is a short, professional statement that begins with a verb; credits, links and version notes moved out of the info files.
- New Module Matrix logo in the settings page header and in the Extend page toolbar.

## [1.1.0] - 2026-11-03

### Changed
- **Better accent colors, for every site.** All 12 accent palettes (6 colors,
  light and dark) were adjusted to be softer and easier on the eyes. Each color
  stays in its own family, so the accent a site picked still looks like itself,
  only more polished, with nothing to configure.
- **SVG icons replace the Material Icons font.** The Extend page, the Uninstall
  page and the settings page now draw their icons from SVG files in `icons/`
  (Google Material Symbols, Apache License 2.0, with the license in
  `icons/LICENSE`). A new library, `module_matrix/icons`, loads
  `css/module-matrix.icons.css`. The module no longer ships or loads the icon
  font, so a page makes one less font request.
- **The settings page is redesigned.** It has a header band with links to the
  Extend and Uninstall pages, sections for Layout, Colors and Module
  Information Fields, picture tiles for the layout and style choices, and a
  live preview of the Extend page. A note replaces the fields section while
  Compact Layout is on. No setting, key or value changed.
- **The accent swatches and the preview use the colors the pages apply.** Each
  swatch shows the accent color of the chosen style mode, taken from the same
  values as the accent CSS files, so what you pick is what you get.
- **The Uninstall page matches the Extend page.** It has a package rail with
  counts, a search field, rows sorted by name and an accordion for each
  module's details, in the chosen style mode and accent.
- The active package link now sets `aria-current` so a screen reader knows
  which package is showing.
- The default package icon is `folder` instead of `category`.

### Removed
- The icon font file `fonts/MaterialIcons-Regular.woff2`. Custom CSS that uses
  the `material-icons` class inside Module Matrix pages needs checking; the
  class name is still defined in the JavaScript constants but nothing renders
  the font.
- The accent tooltip script `js/module-matrix.settings.js`; the accent colors
  are now visible swatches.

### Fixed
- Selectify, when installed, no longer restyles Module Matrix's own switches,
  filter checkboxes and uninstall picks (`data-selectify-skip`).
- The search field no longer shows the browser's history popup.
- Selecting a package no longer breaks on a package name that contains
  characters special to CSS selectors.
- Icons stay visible in Windows High Contrast (forced colors) mode on the
  Extend, Uninstall and settings pages.
- The fallback package name "Other" on the Uninstall page is translatable.
