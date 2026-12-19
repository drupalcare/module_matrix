/**
 * @file ui-generator.js
 * UI creation and management functions
 */

window.ModuleMatrix = window.ModuleMatrix || {};

window.ModuleMatrix.UIGenerator = {
  /**
   * Generate complete sidebar navigation
   *
   * @param {string} sidebarSelector
   *   Selector of the sidebar to fill.
   * @param {Object} data
   *   The module data built by DataManager.initializeModuleData().
   */
  generateSidebarNavigation(sidebarSelector, data) {
    const { DataManager } = window.ModuleMatrix;
    const sidebar = document.querySelector(sidebarSelector);
    if (!sidebar) return;

    sidebar.innerHTML = '';

    const stats = DataManager.getPackageStats(data);

    // Create "All Modules" link
    const allModulesLink = this.createSidebarLink(
      Drupal.t('All Modules'),
      'all',
      ['package-link', 'package-link-all', 'active'],
      stats.totalModules,
      stats.totalEnabled,
      stats.totalDisabled,
    );
    sidebar.appendChild(allModulesLink);

    // Create package-specific links
    Object.entries(data.packageCounts).forEach(([packageName, count]) => {
      const packageCounts = DataManager.getPackageCounts(data, packageName);

      const link = this.createSidebarLink(
        packageName,
        packageName,
        ['package-link'],
        packageCounts.total,
        packageCounts.enabled,
        packageCounts.disabled,
      );
      sidebar.appendChild(link);
    });
  },

  /**
   * Create individual sidebar link element
   *
   * @param {string} label
   *   The visible link text.
   * @param {string} packageName
   *   The package the link selects.
   * @param {string[]} classList
   *   Classes to add to the link.
   * @param {number} total
   *   Number of modules in the package.
   * @param {number} enabled
   *   Number of enabled modules.
   * @param {number} disabled
   *   Number of disabled modules.
   */
  createSidebarLink(label, packageName, classList, total, enabled, disabled) {
    const link = document.createElement('a');
    link.href = '#';
    link.dataset.package = packageName;

    classList.forEach((className) => link.classList.add(className));
    if (link.classList.contains('active')) {
      link.setAttribute('aria-current', 'true');
    }

    // Package meter: enabled share of the package, read by CSS as
    // --mm-ratio. Set through the CSSOM, which a strict style-src CSP allows.
    link.style.setProperty('--mm-ratio', total ? String(enabled / total) : '0');

    const isAll = classList.includes('package-link-all');
    const leftContainer = this.createLeftContainer(label, isAll);
    const rightContainer = this.createRightContainer(total, enabled, disabled);

    link.append(leftContainer, rightContainer);
    return link;
  },

  /**
   * Create left side of sidebar link (icon + label)
   *
   * "All modules" carries the matrix mark (CSS only); a package carries the
   * folder icon. Both are decorative.
   *
   * @param {string} label
   *   The visible link text.
   * @param {boolean} isAll
   *   Whether this is the "All modules" link.
   */
  createLeftContainer(label, isAll = false) {
    const { CLASSES, DEFAULTS } = window.ModuleMatrix.Constants;
    const { Utils } = window.ModuleMatrix;

    const container = Utils.createElement('div', CLASSES.packageLinkLeft);

    const icon = Utils.createElement(
      'span',
      isAll
        ? CLASSES.mark
        : `${CLASSES.icon} ${CLASSES.icon}--${DEFAULTS.categoryIcon}`,
    );
    icon.setAttribute('aria-hidden', 'true');
    const labelSpan = Utils.createElement('span', CLASSES.packageLabel, label);

    container.append(icon, labelSpan);
    return container;
  },

  /**
   * Create right side of sidebar link (counts)
   *
   * @param {number} total
   *   Number of modules in the package.
   * @param {number} enabled
   *   Number of enabled modules.
   * @param {number} disabled
   *   Number of disabled modules.
   */
  createRightContainer(total, enabled, disabled) {
    const { CLASSES } = window.ModuleMatrix.Constants;
    const { Utils } = window.ModuleMatrix;

    const container = Utils.createElement('div', CLASSES.packageLinkRight);
    const fragment = this.createCountFragment(total, enabled, disabled);

    container.appendChild(fragment);
    return container;
  },

  /**
   * Create count display fragment
   *
   * Visible readout is "on / total" in tabular figures, hidden from screen
   * readers; the .off element carries one labelled sentence for them, so
   * the link is not announced as bare numbers.
   *
   * @param {number} total
   *   Number of modules in the package.
   * @param {number} enabled
   *   Number of enabled modules.
   * @param {number} disabled
   *   Number of disabled modules.
   */
  createCountFragment(total, enabled, disabled) {
    const { CLASSES } = window.ModuleMatrix.Constants;
    const { Utils } = window.ModuleMatrix;

    const fragment = document.createDocumentFragment();

    const on = Utils.createElement(
      'span',
      CLASSES.enabledCount,
      String(enabled),
    );
    const separator = Utils.createElement('span', CLASSES.countSeparator, '/');
    const all = Utils.createElement('span', CLASSES.totalCount, String(total));
    [on, separator, all].forEach((element) =>
      element.setAttribute('aria-hidden', 'true'),
    );

    const label = Utils.createElement(
      'span',
      `${CLASSES.disabledCount} visually-hidden`,
      Drupal.t('@enabled enabled, @disabled disabled, @total total', {
        '@enabled': enabled,
        '@disabled': disabled,
        '@total': total,
      }),
    );

    fragment.append(on, separator, all, label);

    return fragment;
  },

  /**
   * Populate and sort module list
   *
   * @param {string} containerSelector
   *   Selector of the list to fill.
   * @param {Object[]} modules
   *   Module data objects, each holding its row in element.
   */
  populateModuleList(containerSelector, modules) {
    const { Utils } = window.ModuleMatrix;
    const container = document.querySelector(containerSelector);
    if (!container) return;

    // Sort modules alphabetically
    const sortedModules = Utils.sortModuleDataByName(modules);

    // Extract elements and populate container
    const elements = sortedModules.map((module) => module.element);
    Utils.clearAndAppend(container, elements);
  },

  /**
   * Create loading indicator
   */
  createLoadingIndicator() {
    const { Utils } = window.ModuleMatrix;

    const loader = Utils.createElement('div', 'module-matrix-loader');
    const spinner = Utils.createElement('div', 'spinner');
    const text = Utils.createElement(
      'span',
      'loading-text',
      'Loading modules...',
    );

    loader.append(spinner, text);
    return loader;
  },

  /**
   * Create empty state message
   *
   * @param {string} message
   *   The text shown when no module matches.
   */
  createEmptyState(message = 'No modules found') {
    const { Utils } = window.ModuleMatrix;

    const emptyState = Utils.createElement('div', 'module-matrix-empty');
    const { CLASSES } = window.ModuleMatrix.Constants;
    const icon = Utils.createElement(
      'span',
      `${CLASSES.icon} ${CLASSES.icon}--inbox`,
    );
    icon.setAttribute('aria-hidden', 'true');
    const text = Utils.createElement('p', 'empty-text', message);

    emptyState.append(icon, text);
    return emptyState;
  },

  /**
   * Create filter summary display
   *
   * @param {number} visibleCount
   *   Number of modules shown.
   * @param {number} totalCount
   *   Number of modules in all.
   */
  createFilterSummary(visibleCount, totalCount) {
    const { Utils } = window.ModuleMatrix;

    const summary = Utils.createElement('div', 'filter-summary');
    const text =
      visibleCount === totalCount
        ? `Showing all ${totalCount} modules`
        : `Showing ${visibleCount} of ${totalCount} modules`;

    summary.textContent = text;
    return summary;
  },

  /**
   * Update filter summary
   *
   * @param {HTMLElement} container
   *   The element the summary is placed at the top of.
   * @param {number} visibleCount
   *   Number of modules shown.
   * @param {number} totalCount
   *   Number of modules in all.
   */
  updateFilterSummary(container, visibleCount, totalCount) {
    const existingSummary = container.querySelector('.filter-summary');
    if (existingSummary) {
      existingSummary.remove();
    }

    const newSummary = this.createFilterSummary(visibleCount, totalCount);
    container.insertBefore(newSummary, container.firstChild);
  },

  /**
   * Create breadcrumb navigation
   *
   * @param {string} activePackage
   *   The active package, or the "all" package.
   */
  createBreadcrumb(activePackage) {
    const { Utils } = window.ModuleMatrix;
    const { DEFAULTS } = window.ModuleMatrix.Constants;

    const breadcrumb = Utils.createElement('nav', 'module-matrix-breadcrumb');
    const homeLink = Utils.createElement('a', 'breadcrumb-home', 'All Modules');
    homeLink.href = '#';
    homeLink.dataset.package = DEFAULTS.activePackage;

    breadcrumb.appendChild(homeLink);

    if (activePackage !== DEFAULTS.activePackage) {
      const separator = Utils.createElement(
        'span',
        'breadcrumb-separator',
        ' / ',
      );
      const currentPage = Utils.createElement(
        'span',
        'breadcrumb-current',
        activePackage,
      );
      breadcrumb.append(separator, currentPage);
    }

    return breadcrumb;
  },

  /**
   * Create action buttons container
   */
  createActionButtons() {
    const { Utils } = window.ModuleMatrix;

    const container = Utils.createElement('div', 'module-matrix-actions');

    const resetButton = Utils.createElement(
      'button',
      'btn btn-secondary',
      'Reset Filters',
    );
    resetButton.type = 'button';
    resetButton.id = 'reset-filters';

    const exportButton = Utils.createElement(
      'button',
      'btn btn-outline-secondary',
      'Export List',
    );
    exportButton.type = 'button';

    container.append(resetButton, exportButton);
    return container;
  },

  /**
   * Create tooltip element
   *
   * @param {string} text
   *   The tooltip text.
   * @param {HTMLElement} targetElement
   *   The element that shows the tooltip on hover.
   */
  createTooltip(text, targetElement) {
    const { Utils } = window.ModuleMatrix;

    const tooltip = Utils.createElement('div', 'module-matrix-tooltip', text);
    tooltip.style.position = 'absolute';
    tooltip.style.visibility = 'hidden';

    targetElement.addEventListener('mouseenter', () => {
      this.showTooltip(tooltip, targetElement);
    });

    targetElement.addEventListener('mouseleave', () => {
      this.hideTooltip(tooltip);
    });

    document.body.appendChild(tooltip);
    return tooltip;
  },

  /**
   * Show tooltip with positioning
   *
   * @param {HTMLElement} tooltip
   *   The tooltip to show.
   * @param {HTMLElement} targetElement
   *   The element the tooltip is placed above.
   */
  showTooltip(tooltip, targetElement) {
    const rect = targetElement.getBoundingClientRect();
    tooltip.style.left = `${rect.left + rect.width / 2}px`;
    tooltip.style.top = `${rect.top - tooltip.offsetHeight - 5}px`;
    tooltip.style.visibility = 'visible';
  },

  /**
   * Hide tooltip
   *
   * @param {HTMLElement} tooltip
   *   The tooltip to hide.
   */
  hideTooltip(tooltip) {
    tooltip.style.visibility = 'hidden';
  },

  /**
   * Create notification/alert
   *
   * @param {string} message
   *   The notification text.
   * @param {string} type
   *   The alert type, used in the alert-<type> class.
   */
  createNotification(message, type = 'info') {
    const { Utils } = window.ModuleMatrix;

    const notification = Utils.createElement('div', `alert alert-${type}`);
    notification.textContent = message;

    // Auto-dismiss after 5 seconds
    setTimeout(() => {
      if (notification.parentNode) {
        notification.remove();
      }
    }, 5000);

    return notification;
  },

  /**
   * Show notification
   *
   * @param {string} message
   *   The notification text.
   * @param {string} type
   *   The alert type, used in the alert-<type> class.
   */
  showNotification(message, type = 'info') {
    const notification = this.createNotification(message, type);

    // Insert at top of the main form
    const form = document.querySelector('form#system-modules');
    if (form) {
      form.insertBefore(notification, form.firstChild);
    }

    return notification;
  },
};
