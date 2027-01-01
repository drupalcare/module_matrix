# Module Matrix

**Module Matrix** is an advanced module management tool for Drupal that
combines performance, flexibility, and customization. Built entirely with
vanilla JavaScript, it eliminates the need for jQuery, making it lightweight
and fast. With responsive design and powerful features, Module Matrix is your
ultimate solution for managing modules efficiently.

## Features

### No jQuery Dependency

Module Matrix is designed to work without relying on jQuery,
ensuring better compatibility with modern web standards and faster performance.

### Advanced Filtering Options

Module Matrix provides instant client-side filtering on the Extend page:

- **Search**: Search by name, machine name or description. Matching is by
  substring, so `views` also finds `views_ui`.
- **Search operators**: Narrow the list with `requires:`, `requiredBy:` and
  `description:`, for example `requires:node` or `description:"image style"`.
  Put a phrase in double quotes to match it exactly. Operator names are not
  case sensitive, all terms must match, and the value after an operator is also
  matched by substring (`requires:node` also finds modules that require
  `node_access`). An unknown prefix such as `foo:bar` is searched as plain text.
- **Status**: Enabled, Disabled or Unavailable. Unavailable lists modules that
  are not installed and cannot be enabled, for example because a dependency is
  missing.
- **Source**: Core, Contrib or Custom. A module in the `core/` directory is
  Core. A module under a `contrib` directory, or one whose info file names a
  project other than Drupal, is Contrib. Everything else is Custom.
- **Not required**: A toggle button that shows only modules that no enabled
  module requires. Modules that only a theme requires are not counted as
  required, so Drupal may still refuse to uninstall such a module. A disabled
  module always passes, so the toggle is most useful together with
  Status = Enabled.
- **More filters**: Lifecycle (Stable, Deprecated, Experimental, Obsolete) and
  Stability (Stable, RC, Beta, Alpha, Dev) are kept in a collapsible group. The
  group shows an "On" mark while one of its filters is ticked, even when it is
  closed.
- **Filter by updates**: Inside More filters, with Update available and
  Security update. It is shown only when the Update Manager module is enabled
  and you may view the Available updates report. It uses the update data the
  site already has; opening the Extend page does not fetch anything.
- **Updates pill**: Under the search field, a link such as "145 need updates
  (58 security)" opens the Available updates report. It counts the modules
  shown on the Extend page that have an update or a security update. Hidden and
  obsolete modules are not shown there and are not counted, and Unsupported
  projects are not counted. It is not part of the live region, so changing a
  filter does not announce it again.
- **Result count**: A line under the search field reads, for example,
  "3 checked · Showing 87 of 1028 modules". "N checked" counts every ticked
  filter box plus the Not required toggle; search text is not counted. The line
  is a live region, so screen readers announce changes.
- **Reset**: Clears the search, every filter and the toggle.

> **Note**: Lifecycle reflects the module's current usability, while Stability
> indicates its development stage (e.g., stable or beta).

### Filters in the URL

The filter state is written to the page address, so a filtered view can be
bookmarked, shared or reached again with the browser's Back button. The keys
are `mm_q` (search text), `mm_status`, `mm_source`, `mm_lifecycle`,
`mm_stability`, `mm_update` (comma-separated values), `mm_notreq` (`1` when Not required is
on) and `mm_pkg` (the selected package). For example,
`/admin/modules?mm_source=core` opens the page with only Core ticked. Only
known values are read from the address; anything else is ignored.

### Available Updates Report Filters

On the Available updates report (`admin/reports/updates`), a filter panel is
added above the project list while the Update pages switch is on (see below):

- **Search projects**: Filter the projects by name or machine name.
- **Filter by status**: Up to date, Update available, Security update or
  Unsupported. A security update also includes revoked releases. Projects whose
  status is unknown are shown only while no status box is ticked.
- A Reset button, which clears every filter, sets the count switch to all
  and shows every project, and a live count ("Showing X of Y projects").
- **Open all**: a button that opens every visible project row, then reads
  "Collapse all". Rows hidden by a filter are left as they are.
- Groups with no matching project are hidden.
- The state is kept in the address with `mm_q`, `mm_update` and `mm_scope`
  (the count switch, `all` or `off`; absent for installed only).

### Update Pages

The Available updates report (`admin/reports/updates`) and the Update Status
settings page (`admin/reports/updates/settings`) use the Module Matrix layout.
They take their Style Mode and Accent Color from the Colors section of the
Module Matrix settings page, the same as the Extend page, and they share one
stylesheet for tokens and page parts.

- **Report**: the page starts with "Adjust layout and options" and the Module
  Matrix logo, as on the Extend page, then an update status summary. A line says how
  many installed projects are up to date. Three tiles count the installed
  projects that are red (security or unsupported), amber (an update is
  available) and green (up to date). A bar shows the same split. Selecting a
  tile filters the list to its statuses; selecting it again clears the filter. When the site
  is set to check disabled extensions, a Count switch chooses between installed
  projects only and all projects, and a "Not installed" line offers "Show these
  N" for the projects on disk that are not installed and need attention
  (security, unsupported or an update). The tile names come from one place in
  the code, so the page and the filter always agree.
- **Project list**: one flat list per project type (Drupal, Modules, Themes and
  the not installed types core reports). Each project is a row that opens on
  demand, with its name, installed version, target version when work is needed,
  and its status as an icon and a word. Projects that need attention come
  first in each list. Rows open and close with a short motion that is skipped
  when the visitor prefers reduced motion.
- **Drupal core row**: the core row shows a mood face (happy when up to date,
  alert when a newer release exists, panic for a security, unsupported or
  revoked release) and one speech line. A core status that was
  not checked gets no face. The faces are decorative and hidden from screen
  readers.
- **Side rail**: "Needs attention" links (with project counts) and "Project
  types" links (up to date over total). Each link filters the list to that
  status or type; "All projects" shows every project again.
- **Command for Composer sites**: under the summary, a box (closed until
  opened) shows `composer update drupal/<project> --with-all-dependencies` for
  each project with an update or a security update, with a Copy button. A note
  above the commands says to run them in the project root and then run
  database updates (update.php, or drush updatedb with Drush 13) and clear
  caches. Copy
  announces the result; on a page served over plain HTTP it uses a fallback,
  and if copying fails the command is selected for copying by hand. The
  wording follows the drupal.org guide "Updating modules and themes using
  Composer". A command is shown only when Composer manages that project: the
  package `drupal/<project>` is installed and its install path is the folder
  the module or theme runs from. Sites that copy code by hand, and projects
  Composer does not know, get no box. Drupal core never gets a command; when
  core needs an update the report links to the drupal.org guide "Updating
  Drupal core via Composer". Module Matrix only prints the text and never runs
  a command.
- **Last checked** and **Check manually** stay on the report, in the same panel
  as the notes line and the Count switch; a project whose
  status was not checked also shows a "Check manually" link in its row. Every status,
  version, release notes and compatibility detail that core shows is still
  there.
- **Settings**: the options are grouped into two panels, Checking and
  Notifications. The fields and their saved values are the same as core's
  form.
- **Search and status filter**: the filter on the Available updates report
  (see above) belongs to the Module Matrix layout and is shown only while the
  switch is on.
- **Icons**: drawn from Material Symbols (see Credits). The core faces are
  separate files in `icons/`.

**Switch**: the Colors section of the settings page has an "Apply Module
Matrix to the Update pages" checkbox. It is on by default. When it is off, both
pages render as core renders them, the search and status filter on the
Available updates report included. Sites that already use the module get the
switch turned on by running database updates after upgrading (update 10102).

### Drupal.org Links on Module Names

The name of a contributed module links to its project page on drupal.org. Core
and custom modules have no link.

### Drupal.org Links for Missing Dependencies

When a module needs another module that is not on the site, the Extend page
shows a "Find on drupal.org" line under Requires. A link is made only when the
dependency is declared with a project name (`project:module`) other than
`drupal`. A plain machine name could belong to a custom module, so it stays
without a link.

### Package Links for Navigation

Modules are grouped by package. Each package link shows how many of its
modules are enabled out of the total (for example 3 / 12), and a thin line
under the link fills to the same share. Screen readers hear the enabled,
disabled and total counts.

Google Material Symbols (SVG files in `icons/`) are used for a clean and
modern visual design.

### Customizable Module List

The module list consists of two sections:

1. **Name and Package**: Displays the module name, package name, and an
   enable/disable checkbox.
2. **Details Section**: Customizable fields include Machine Name, Version,
   Lifecycle, Stability, Requires, Required By, Status, Project, Subpath,
   Last Modified, Schema Version (off by default), and links (Help,
   Permissions, Configure, Issue Link, Usage Link). All fields are styled with
   icons for clarity.

### Modern Page Layout

Module Matrix uses a responsive, table-free design with CSS Flex and Grid.
Users can choose between three layout options:

- **Left Layout**: Packages on the left, modules on the right.
- **Right Layout**: Packages on the right, modules on the left.
- **Top Layout**: Packages at the top, modules at the bottom.

Layouts are fully responsive and adapt below 992px for smaller screens.

### Fully Configurable Settings Form

The settings form allows users to:

- Choose between Left, Right, or Top layouts.
- Select which details appear in the module list (e.g., Machine Name, Version,
  Lifecycle, Stability).
- Turn the Module Matrix layout for the Update pages on or off (on by default).
- Show the **Schema version** of each module (off by default). It is the
  installed update-hook schema number and is empty for a module that is not
  installed.
- Enable a grid layout for a modern appearance.
- Activate Compact Mode for a minimalistic view.
- Toggle scrolling for long package lists.
- Disable custom styles for a plain interface.

### Quick Access and Permissions

- Access settings via `Configuration > System > Module Matrix Settings`.
- Use a quick access link at `admin/config/system/module-matrix-settings`.
- Assign permissions to restrict configuration access to specific roles.

## Module Matrix vs Module Filter

If you're already using
[Module Filter](https://www.drupal.org/project/module_filter), here's how
Module Matrix differs:

| Feature | Module Matrix | Module Filter |
|---------|---------------|---------------|
| jQuery dependency | None (vanilla JS) | 5.x requires jQuery; 6.0.x does not |
| Layout options | Left, Right, Top | Tabs or the standard list |
| Filter by lifecycle | Yes | No |
| Filter by stability | Yes | No |
| Customizable detail fields | Yes (14 toggleable fields) | 2 settings (path, descriptions) |
| Dark mode | Yes | No |
| Accent color themes | 6 options | No |
| Compact mode | Yes | No |
| Grid layout | Yes | No |
| Drupal.org links (issues, usage) | Yes | No |
| Submodule detection | Yes | No |

Module Filter is a mature, widely adopted module focused on filtering and
tabbed navigation. Module Matrix takes a different approach with a richer,
fully customizable interface including multiple layout modes, theme options,
and deeper module metadata display. Choose the one that fits your workflow.

## Installation

1. Download and enable Module Matrix.
2. Navigate to `admin/config/system/module-matrix-settings` to configure the
   module.

## Upgrading

After updating, run `drush updatedb`, then `drush cr` (both need Drush 13), or
visit `/update.php` and clear caches at Configuration > Development >
Performance.

## Credits

The icons in `icons/` (settings, Extend, Uninstall, Available updates and
Update Status settings pages) are Google Material Symbols
(https://fonts.google.com/icons), Apache License 2.0, drawings unchanged with
the viewBox trimmed to the painted edge. The Update pages add two of them:
`security` (Security update) and `mail` (Notifications). The license text is in
`icons/LICENSE`.

## Support

For feedback or issues, visit [Module Matrix on Drupal.org](https://www.drupal.org/project/module_matrix).
