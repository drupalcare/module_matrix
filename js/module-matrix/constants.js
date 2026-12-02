/**
 * @file constants.js
 * Configuration constants and DOM selectors for Module Matrix
 */

window.ModuleMatrix = window.ModuleMatrix || {};

window.ModuleMatrix.Constants = {
  // DOM Selectors
  SELECTORS: {
    form: 'form#system-modules',
    filterInput: '#edit-text',
    mainList: '.module-matrix-list',
    // Every filter checkbox. Core copies data-mm-group to each input and the
    // group wrapper keeps it, so the input[type] part is what keeps the
    // wrapper out (one listener per checkbox, one filter pass per change).
    groupInput: 'input[type="checkbox"][data-mm-group]',
    // Any element carrying a group key: the inputs and their wrapper.
    groupElement: '[data-mm-group]',
    // The four group classes below are kept for themes and older callers.
    // The filters find their checkboxes through data-mm-group instead.
    statusCheckboxes: '.enable-filter',
    lifecycleCheckboxes: '.lifecycle-filter',
    stabilityCheckboxes: '.stability-filter',
    sourceCheckboxes: '.source-filter',
    notRequiredToggle: '.mm-toggle',
    moreFilters: '.module-matrix-more',
    moreOn: '.mm-more-on',
    count: '.mm-filter-count',
    resetButton: '#reset-filters',
    wrapperSelector: 'form.system-modules .package-listing',
    sidebarSelector: '.module-matrix-sidebar',
    listSelector: '.module-matrix-list',
    moduleItem: '.module-matrix-list-inner',
    namePackage: '.name-package',
    packageLink: '.package-link',
    moduleDetails: '.module-matrix-item-details',
    detailsHeader: '.matrix-details-header',
    detailsContent: '.matrix-details-content',
    moduleWrapper: '.module-matrix-wrapper',
  },

  // CSS Classes
  CLASSES: {
    hidden: 'hidden',
    active: 'active',
    open: 'open',
    animate: 'matrix-animate-combined',
    packageLink: 'package-link',
    packageLinkAll: 'package-link-all',
    packageLinkLeft: 'package-link-left',
    packageLinkRight: 'package-link-right',
    packageLabel: 'package-label',
    // Kept for backward compatibility; nothing renders the icon font now.
    materialIcons: 'material-icons',
    // SVG icon base class; the modifier is the icon name (mm-i--folder).
    icon: 'mm-i',
    // Matrix mark on the "All modules" link (CSS only).
    mark: 'mm-mark',
    totalCount: 'total',
    enabledCount: 'on',
    disabledCount: 'off',
    countSeparator: 'mm-count-sep',
  },

  // Default Values
  DEFAULTS: {
    activePackage: 'all',
    unknownPackage: 'unknown',
    categoryIcon: 'folder',
    enabledStatus: 1,
  },

  // Data Structure Template
  DATA_STRUCTURE: {
    totalModules: 0,
    totalDisabled: 0,
    totalEnabled: 0,
    packageCounts: {},
    packageDisabledCounts: {},
    packageEnabledCounts: {},
    modules: [],
  },

  /**
   * The filter groups, once read: [{key, inMore}], in render order.
   *
   * NULL until getGroups() runs.
   */
  GROUPS: null,

  /**
   * The filter groups the page offers.
   *
   * The PHP registry (ModuleMatrixHooks::filterGroups()) is the one owner:
   * it sends the list as drupalSettings.moduleMatrix.groups. A group's key
   * names its checkbox values' module attribute (data-<key> on
   * .name-package) and its URL key (mm_<key>). When the settings are
   * missing, the list is read from the data-mm-group attributes the same
   * registry rendered, so the page never needs a typed copy of it.
   *
   * @param {Document|HTMLElement} root
   *   Where to look for rendered groups when the settings are missing.
   *
   * @return {Array<{key: string, inMore: boolean}>}
   *   The groups, in render order.
   */
  getGroups(root = document) {
    if (this.GROUPS) return this.GROUPS;

    const settings =
      window.drupalSettings && window.drupalSettings.moduleMatrix;
    const seen = new Set();
    const groups = [];
    const add = (key, inMore) => {
      if (typeof key !== 'string' || key === '' || seen.has(key)) return;
      seen.add(key);
      groups.push({ key, inMore: !!inMore });
    };

    if (settings && Array.isArray(settings.groups)) {
      settings.groups.forEach((group) => {
        if (group) add(group.key, group.inMore);
      });
    } else {
      root.querySelectorAll(this.SELECTORS.groupElement).forEach((element) => {
        add(
          element.getAttribute('data-mm-group'),
          element.closest(this.SELECTORS.moreFilters) !== null,
        );
      });
    }

    this.GROUPS = groups;
    return groups;
  },

  /**
   * The checkbox inputs of each group.
   *
   * @param {Document|HTMLElement} root
   *   The Extend form, or the document.
   *
   * @return {Object<string, HTMLInputElement[]>}
   *   Inputs keyed by group key; a group with no inputs gets an empty list.
   */
  getGroupInputs(root = document) {
    const inputs = {};
    this.getGroups(root).forEach(({ key }) => {
      inputs[key] = Array.from(
        root.querySelectorAll(
          `input[type="checkbox"][data-mm-group="${CSS.escape(key)}"]`,
        ),
      );
    });
    return inputs;
  },
};
