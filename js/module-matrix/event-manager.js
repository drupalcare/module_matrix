/**
 * @file event-manager.js
 * Event handling and user interaction management
 */

window.ModuleMatrix = window.ModuleMatrix || {};

window.ModuleMatrix.EventManager = {
  // Store references for event handling
  state: {
    activePackage: 'all',
    filterInput: null,
    mainList: null,
    sidebarSelector: null,
    // Checkbox inputs keyed by group key (Constants.getGroups()).
    checkboxes: {},
    // The groups, [{key, inMore}], in render order.
    groups: [],
    notRequiredToggle: null,
    countElement: null,
    moreOnElement: null,
    announce: null,
    form: null,
  },

  /**
   * The elements not wired yet for one kind of listener.
   *
   * refresh() runs init again on the same controls; marking each element
   * keeps it at one listener. Package links rebuilt by the sidebar are new
   * elements and are wired again.
   *
   * @param {string} id
   *   The listener kind.
   * @param {Element|NodeList|Array|null} elements
   *   The elements.
   *
   * @return {Element[]}
   *   The elements to wire now.
   */
  unwired(id, elements) {
    if (!elements) return [];
    const list =
      elements instanceof Element ? [elements] : Array.from(elements);
    if (typeof window.once === 'function') {
      return window.once(`mm-${id}`, list);
    }
    return list;
  },

  /**
   * Initialize all event listeners
   *
   * The positional checkbox arguments are kept for older callers. The last
   * argument carries the 1.2 controls, all optional: groups (checkbox inputs
   * keyed by group key; when given, the positional groups are not read),
   * sourceCheckboxes, notRequiredToggle, countElement (the live region),
   * moreOnElement (the "On" flag in the More filters summary) and form (the
   * Extend form, whose action follows the filter URL).
   *
   * @param {HTMLElement} unifiedWrapper
   *   The unified wrapper holding the package links.
   * @param {HTMLElement} mainList
   *   The module list.
   * @param {string} sidebarSelector
   *   Selector of the package sidebar.
   * @param {HTMLInputElement} filterInput
   *   The search field.
   * @param {NodeList|Array} statusCheckboxes
   *   Checkbox inputs of the status group.
   * @param {NodeList|Array} lifecycleCheckboxes
   *   Checkbox inputs of the lifecycle group.
   * @param {NodeList|Array} stabilityCheckboxes
   *   Checkbox inputs of the stability group.
   * @param {HTMLElement} resetButton
   *   The reset filters button.
   * @param {Object} extra
   *   The optional 1.2 controls listed above.
   */
  attachEventListeners(
    unifiedWrapper,
    mainList,
    sidebarSelector,
    filterInput,
    statusCheckboxes,
    lifecycleCheckboxes,
    stabilityCheckboxes,
    resetButton,
    extra = {},
  ) {
    const { FilterManager, Constants } = window.ModuleMatrix;

    // Store references
    this.state.mainList = mainList;
    this.state.sidebarSelector = sidebarSelector;
    this.state.filterInput = filterInput;
    this.state.groups = Constants.getGroups();
    this.state.checkboxes = {};
    const given = extra.groups
      ? extra.groups
      : FilterManager.positionalGroups(
          statusCheckboxes,
          lifecycleCheckboxes,
          stabilityCheckboxes,
          extra.sourceCheckboxes || [],
        );
    Object.keys(given).forEach((key) => {
      this.state.checkboxes[key] = this.getInputCheckboxes(given[key]);
    });
    this.state.notRequiredToggle = extra.notRequiredToggle || null;
    this.state.countElement = extra.countElement || null;
    this.state.moreOnElement = extra.moreOnElement || null;
    this.state.form = extra.form || null;

    // One announcement per pause, so typing does not flood screen readers.
    this.state.announce = Drupal.debounce(() => this.announceResults(), 300);

    // Attach individual event listeners
    this.attachTextFilterEvents(filterInput);
    this.attachGroupEvents(this.state.checkboxes);
    this.attachToggleEvents(this.state.notRequiredToggle);
    this.attachResetButtonEvents(resetButton);
    this.attachPackageLinkEvents(unifiedWrapper, sidebarSelector);
  },

  /**
   * Attach text filter input events
   *
   * @param {HTMLInputElement} filterInput
   *   The search field.
   */
  attachTextFilterEvents(filterInput) {
    if (this.unwired('text', filterInput).length === 0) return;

    const debouncedHandler = Drupal.debounce(
      () => this.handleFilterChange(),
      150,
    );

    filterInput.addEventListener('input', debouncedHandler);

    // Typing replaces the history entry instead of adding one per pause.
    const recordText = Drupal.debounce(() => this.recordState(false), 300);
    filterInput.addEventListener('input', recordText);
  },

  /**
   * Attach checkbox filter events
   *
   * Kept for older callers: the four 1.1.x groups by position.
   *
   * @param {NodeList|Array} statusCheckboxes
   *   Checkbox inputs of the status group.
   * @param {NodeList|Array} lifecycleCheckboxes
   *   Checkbox inputs of the lifecycle group.
   * @param {NodeList|Array} stabilityCheckboxes
   *   Checkbox inputs of the stability group.
   * @param {NodeList|Array} sourceCheckboxes
   *   Checkbox inputs of the source group.
   */
  attachCheckboxFilterEvents(
    statusCheckboxes,
    lifecycleCheckboxes,
    stabilityCheckboxes,
    sourceCheckboxes = [],
  ) {
    const { FilterManager } = window.ModuleMatrix;
    this.attachGroupEvents(
      FilterManager.positionalGroups(
        statusCheckboxes,
        lifecycleCheckboxes,
        stabilityCheckboxes,
        sourceCheckboxes,
      ),
    );
  },

  /**
   * One change listener per checkbox input.
   *
   * Only inputs are wired, never the group wrapper that carries the same
   * class and data-mm-group, so one change runs one filter pass.
   *
   * @param {Object<string, HTMLInputElement[]>} groupInputs
   *   Checkbox inputs keyed by group key.
   */
  attachGroupEvents(groupInputs) {
    Object.values(groupInputs || {}).forEach((inputs) => {
      this.unwired('change', this.getInputCheckboxes(inputs)).forEach(
        (checkbox) => {
          checkbox.addEventListener('change', () => {
            this.handleFilterChange();
            this.recordState(true);
          });
        },
      );
    });
  },

  /**
   * Attach the "Not required" toggle: a button whose aria-pressed is the state
   *
   * @param {HTMLElement|null} toggle
   *   The "Not required" toggle button, if present.
   */
  attachToggleEvents(toggle) {
    if (this.unwired('toggle', toggle).length === 0) return;

    toggle.addEventListener('click', (event) => {
      event.preventDefault();
      const pressed = toggle.getAttribute('aria-pressed') === 'true';
      toggle.setAttribute('aria-pressed', pressed ? 'false' : 'true');
      this.handleFilterChange();
      this.recordState(true);
    });
  },

  /**
   * Attach reset button events
   *
   * @param {HTMLElement} resetButton
   *   The reset filters button.
   */
  attachResetButtonEvents(resetButton) {
    if (this.unwired('reset', resetButton).length === 0) return;

    resetButton.addEventListener('click', (event) =>
      this.handleResetFilters(event),
    );
  },

  /**
   * Attach package link events
   *
   * @param {HTMLElement} unifiedWrapper
   *   The unified wrapper holding the package links.
   * @param {string} sidebarSelector
   *   Selector of the package sidebar.
   */
  attachPackageLinkEvents(unifiedWrapper, sidebarSelector) {
    const { SELECTORS } = window.ModuleMatrix.Constants;
    const packageLinks = this.unwired(
      'package',
      unifiedWrapper.querySelectorAll(SELECTORS.packageLink),
    );

    packageLinks.forEach((link) => {
      link.addEventListener('click', (event) =>
        this.handlePackageSelection(event, sidebarSelector),
      );
    });
  },

  /**
   * Handle filter input changes
   */
  handleFilterChange() {
    const { DEFAULTS } = window.ModuleMatrix.Constants;

    this.state.activePackage = DEFAULTS.activePackage;
    this.applyFiltersWithAnimation(false);
    this.updateActivePackageLink(
      this.state.sidebarSelector,
      DEFAULTS.activePackage,
    );
  },

  /**
   * Handle reset button click
   *
   * @param {Event} event
   *   The reset button click event.
   */
  handleResetFilters(event) {
    event.preventDefault();
    const { DEFAULTS } = window.ModuleMatrix.Constants;
    const { FilterManager } = window.ModuleMatrix;

    this.state.activePackage = DEFAULTS.activePackage;

    FilterManager.resetFilterState(
      this.state.filterInput,
      this.state.checkboxes,
      this.state.notRequiredToggle,
    );

    this.applyFiltersWithAnimation(true);
    this.recordState(true);
  },

  /**
   * Handle package link selection
   *
   * @param {Event} event
   *   The package link click event.
   * @param {string} sidebarSelector
   *   Selector of the package sidebar.
   */
  handlePackageSelection(event, sidebarSelector) {
    event.preventDefault();
    const { SELECTORS, DEFAULTS } = window.ModuleMatrix.Constants;

    const link = event.target.closest(SELECTORS.packageLink);
    if (!link) return;

    this.state.activePackage = link.dataset.package || DEFAULTS.activePackage;
    const isShowingAll = this.state.activePackage === DEFAULTS.activePackage;

    this.applyFiltersWithAnimation(isShowingAll);
    this.updateActivePackageLink(sidebarSelector, this.state.activePackage);
    this.recordState(true);
  },

  /**
   * Only the checkbox inputs of a group.
   *
   * Core keeps the group class and data-mm-group on the wrapper div as well
   * as each input, so a group's node list can hold an element that is not a
   * checkbox.
   *
   * @param {NodeList|Array} checkboxes
   *   The elements matched by a group selector.
   *
   * @return {HTMLInputElement[]}
   *   The checkbox inputs.
   */
  getInputCheckboxes(checkboxes) {
    return window.ModuleMatrix.FilterManager.inputsOnly(checkboxes);
  },

  /**
   * Values the page rendered, which are the only ones read from a URL.
   */
  getAllowedValues() {
    const { SELECTORS, DEFAULTS } = window.ModuleMatrix.Constants;
    const { checkboxes, filterInput, sidebarSelector } = this.state;
    const groups = {};
    Object.keys(checkboxes).forEach((key) => {
      groups[key] = new Set(checkboxes[key].map((input) => input.value));
    });

    const pkg = new Set();
    const sidebar = sidebarSelector
      ? document.querySelector(sidebarSelector)
      : null;
    if (sidebar) {
      sidebar.querySelectorAll(SELECTORS.packageLink).forEach((link) => {
        if (
          link.dataset.package &&
          link.dataset.package !== DEFAULTS.activePackage
        ) {
          pkg.add(link.dataset.package);
        }
      });
    }

    return {
      groups,
      pkg,
      maxLength:
        filterInput && filterInput.maxLength > 0 ? filterInput.maxLength : 0,
    };
  },

  /**
   * The current filters, in the shape UrlState reads and writes.
   */
  captureState() {
    const { DEFAULTS } = window.ModuleMatrix.Constants;
    const { checkboxes, filterInput, notRequiredToggle, activePackage } =
      this.state;
    const { FilterManager } = window.ModuleMatrix;

    return {
      q: filterInput ? filterInput.value.trim() : '',
      groups: FilterManager.selectedByGroup(checkboxes),
      notRequired: FilterManager.isTogglePressed(notRequiredToggle),
      pkg:
        activePackage && activePackage !== DEFAULTS.activePackage
          ? activePackage
          : '',
    };
  },

  /**
   * Set every control from a state and filter the list once.
   *
   * Used on page load and on Back/Forward; it never writes the URL, so
   * replaying history does not add history.
   *
   * @param {object} state
   *   The state from UrlState.read() or UrlState.restore().
   */
  applyState(state) {
    const { DEFAULTS } = window.ModuleMatrix.Constants;
    const { checkboxes, filterInput, notRequiredToggle } = this.state;
    const { UrlState } = window.ModuleMatrix;

    if (filterInput) {
      // input.value only: the text is never parsed as markup.
      filterInput.value = state.q;
    }

    const ticked = state.groups || {};
    Object.keys(checkboxes).forEach((key) => {
      const values = ticked[key] || [];
      checkboxes[key].forEach((input) => {
        input.checked = values.includes(input.value);
      });
    });

    if (notRequiredToggle) {
      notRequiredToggle.setAttribute(
        'aria-pressed',
        state.notRequired ? 'true' : 'false',
      );
    }

    this.state.activePackage = state.pkg || DEFAULTS.activePackage;
    this.applyFiltersWithAnimation(false);
    this.updateActivePackageLink(
      this.state.sidebarSelector,
      this.state.activePackage,
    );

    if (UrlState) {
      UrlState.syncFormAction(this.state.form);
    }
  },

  /**
   * Write the current filters to the address bar and the form action.
   *
   * @param {boolean} push
   *   TRUE adds a history entry (checkbox, toggle, package, Reset); FALSE
   *   replaces the current one (typing).
   */
  recordState(push) {
    const { UrlState } = window.ModuleMatrix;
    if (!UrlState) return;

    UrlState.write(this.captureState(), push);
    UrlState.syncFormAction(this.state.form);
  },

  /**
   * Apply filters with animation
   *
   * @param {boolean} isReset
   *   Whether to clear every filter before applying.
   */
  applyFiltersWithAnimation(isReset = false) {
    const { FilterManager, AnimationManager } = window.ModuleMatrix;

    if (isReset) {
      FilterManager.resetFilterState(
        this.state.filterInput,
        this.state.checkboxes,
        this.state.notRequiredToggle,
      );
    }

    FilterManager.applyFilterState(
      this.state.mainList,
      this.state.activePackage,
      this.state.filterInput,
      this.state.checkboxes,
      this.state.notRequiredToggle,
    );

    AnimationManager.animateVisibleModules(this.state.mainList);
    this.updateFilterStatus();
  },

  /**
   * Show the More filters "On" flag and queue the live region text
   */
  updateFilterStatus() {
    const { Utils } = window.ModuleMatrix;
    const { checkboxes, groups, moreOnElement } = this.state;

    // A closed panel must never filter the list out of sight. Which groups
    // sit behind More filters comes from the registry (inMore).
    if (moreOnElement) {
      const hiddenActive = groups.some(
        ({ key, inMore }) =>
          inMore &&
          Utils.getSelectedCheckboxValues(checkboxes[key] || []).length > 0,
      );
      moreOnElement.hidden = !hiddenActive;
    }

    if (this.state.announce) {
      this.state.announce();
    }
  },

  /**
   * Write "N checked" and "Showing X of Y modules" into the live region
   */
  announceResults() {
    const { FilterManager } = window.ModuleMatrix;
    const { SELECTORS } = window.ModuleMatrix.Constants;
    const { Drupal } = window;
    const { countElement, mainList, checkboxes } = this.state;

    if (!countElement || !mainList || !Drupal) return;

    const checked = FilterManager.countChecked(
      checkboxes,
      this.state.notRequiredToggle,
    );
    const total = mainList.querySelectorAll(SELECTORS.moduleItem).length;
    const visible = FilterManager.countVisibleModules(mainList);

    const parts = [];
    if (checked > 0) {
      parts.push(Drupal.formatPlural(checked, '1 checked', '@count checked'));
    }
    parts.push(
      Drupal.formatPlural(
        total,
        'Showing @visible of 1 module',
        'Showing @visible of @count modules',
        { '@visible': visible },
      ),
    );

    // textContent: nothing from the page is parsed as markup. The middle dot
    // keeps the two parts apart, on screen and in the one live region.
    countElement.textContent = parts.join(' · ');
  },

  /**
   * Update active package link styling
   *
   * @param {string} sidebarSelector
   *   Selector of the package sidebar.
   * @param {string} activePackage
   *   The package whose link is marked active.
   */
  updateActivePackageLink(sidebarSelector, activePackage) {
    const { SELECTORS, CLASSES } = window.ModuleMatrix.Constants;

    const sidebar = document.querySelector(sidebarSelector);
    if (!sidebar) return;

    // Remove active class from all links
    const allLinks = sidebar.querySelectorAll(SELECTORS.packageLink);
    allLinks.forEach((link) => {
      link.classList.remove(CLASSES.active);
      link.removeAttribute('aria-current');
    });

    // Add active class to selected link; aria-current tells a screen reader
    // which package is showing, which the class alone does not.
    const activeLink = sidebar.querySelector(
      `[data-package="${CSS.escape(activePackage)}"]`,
    );
    if (activeLink) {
      activeLink.classList.add(CLASSES.active);
      activeLink.setAttribute('aria-current', 'true');
    }
  },

  /**
   * Get current active package
   */
  getActivePackage() {
    return this.state.activePackage;
  },

  /**
   * Set active package programmatically
   *
   * @param {string} packageName
   *   The package to mark active.
   */
  setActivePackage(packageName) {
    this.state.activePackage = packageName;
    this.updateActivePackageLink(this.state.sidebarSelector, packageName);
  },

  /**
   * Trigger filter update programmatically
   */
  triggerFilterUpdate() {
    this.applyFiltersWithAnimation(false);
  },
};
