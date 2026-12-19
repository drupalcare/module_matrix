/**
 * @file filter-manager.js
 * All filtering logic and operations
 */

window.ModuleMatrix = window.ModuleMatrix || {};

window.ModuleMatrix.FilterManager = {
  /**
   * Search operators: the key typed before the colon, and the list it fills.
   *
   * Keys are matched lowercase, so "requiredBy:" and "requiredby:" are one.
   */
  QUERY_KEYS: {
    requires: 'requires',
    requiredby: 'requiredBy',
    description: 'description',
  },

  /**
   * Apply all active filters to modules
   *
   * Kept for older callers: the four 1.1.x groups by position. The source
   * group and the "Not required" toggle are trailing optional arguments, so
   * callers that pass only the first six still work. The page itself uses
   * applyFilterState().
   *
   * @param {HTMLElement} mainList
   *   The module list.
   * @param {string} selectedPackage
   *   The active package, or the "all" package.
   * @param {HTMLInputElement} filterInput
   *   The search field.
   * @param {NodeList|Array} statusCheckboxes
   *   Checkbox inputs of the status group.
   * @param {NodeList|Array} lifecycleCheckboxes
   *   Checkbox inputs of the lifecycle group.
   * @param {NodeList|Array} stabilityCheckboxes
   *   Checkbox inputs of the stability group.
   * @param {NodeList|Array} sourceCheckboxes
   *   Checkbox inputs of the source group.
   * @param {HTMLElement|null} notRequiredToggle
   *   The "Not required" toggle button.
   */
  applyFilters(
    mainList,
    selectedPackage,
    filterInput,
    statusCheckboxes,
    lifecycleCheckboxes,
    stabilityCheckboxes,
    sourceCheckboxes = [],
    notRequiredToggle = null,
  ) {
    this.applyFilterState(
      mainList,
      selectedPackage,
      filterInput,
      this.positionalGroups(
        statusCheckboxes,
        lifecycleCheckboxes,
        stabilityCheckboxes,
        sourceCheckboxes,
      ),
      notRequiredToggle,
    );
  },

  /**
   * The 1.1.x positional group arguments as a group map.
   *
   * Only the older positional methods use this; each value is reduced to its
   * checkbox inputs, so a group wrapper in the list is ignored.
   *
   * @param {NodeList|Array} statusCheckboxes
   *   The Status checkboxes.
   * @param {NodeList|Array} lifecycleCheckboxes
   *   The Lifecycle checkboxes.
   * @param {NodeList|Array} stabilityCheckboxes
   *   The Stability checkboxes.
   * @param {NodeList|Array} [sourceCheckboxes]
   *   The Source checkboxes.
   *
   * @return {Object<string, HTMLInputElement[]>}
   *   Inputs keyed by group key.
   */
  positionalGroups(
    statusCheckboxes,
    lifecycleCheckboxes,
    stabilityCheckboxes,
    sourceCheckboxes = [],
  ) {
    return {
      status: this.inputsOnly(statusCheckboxes),
      source: this.inputsOnly(sourceCheckboxes),
      lifecycle: this.inputsOnly(lifecycleCheckboxes),
      stability: this.inputsOnly(stabilityCheckboxes),
    };
  },

  /**
   * Only the checkbox inputs of a list of elements.
   *
   * @param {NodeList|Array|null} elements
   *   Elements matched by a group selector.
   *
   * @return {HTMLInputElement[]}
   *   The checkbox inputs.
   */
  inputsOnly(elements) {
    return Array.from(elements || []).filter(
      (element) =>
        element instanceof HTMLInputElement && element.type === 'checkbox',
    );
  },

  /**
   * The ticked values of every group.
   *
   * @param {Object<string, HTMLInputElement[]>} groupInputs
   *   Inputs keyed by group key.
   *
   * @return {Object<string, string[]>}
   *   Ticked values keyed by group key.
   */
  selectedByGroup(groupInputs) {
    const { Utils } = window.ModuleMatrix;
    const selected = {};
    Object.keys(groupInputs || {}).forEach((key) => {
      selected[key] = Utils.getSelectedCheckboxValues(groupInputs[key] || []);
    });
    return selected;
  },

  /**
   * Apply every active filter to the module list, once.
   *
   * @param {HTMLElement} mainList
   *   The module list.
   * @param {string} selectedPackage
   *   The package, or 'all'.
   * @param {HTMLInputElement|null} filterInput
   *   The search field.
   * @param {Object<string, HTMLInputElement[]>} groupInputs
   *   Checkbox inputs keyed by group key. A module's value for a group is
   *   its data-<key> attribute on .name-package.
   * @param {HTMLElement|null} notRequiredToggle
   *   The "Not required" toggle button.
   */
  applyFilterState(
    mainList,
    selectedPackage,
    filterInput,
    groupInputs,
    notRequiredToggle = null,
  ) {
    const { Utils } = window.ModuleMatrix;
    const { SELECTORS } = window.ModuleMatrix.Constants;

    // Parse once per pass, not once per module.
    const query = this.parseQuery(Utils.getFilterQuery(filterInput));
    const selected = this.selectedByGroup(groupInputs);
    const groupKeys = Object.keys(selected);
    const notRequiredOnly = this.isTogglePressed(notRequiredToggle);

    const allModules = Array.from(
      mainList.querySelectorAll(SELECTORS.moduleItem),
    );

    // Filter modules
    const visibleModules = allModules.filter((module) => {
      const moduleDetails = this.getModuleFilterData(module, groupKeys);
      return (
        !!moduleDetails &&
        this.matchesQuery(query, moduleDetails) &&
        this.matchesPackageFilter(selectedPackage, moduleDetails.package) &&
        this.matchesGroups(selected, moduleDetails.groups) &&
        (!notRequiredOnly || moduleDetails.notRequired === '1')
      );
    });

    // Sort filtered modules alphabetically
    const sortedModules = Utils.sortModulesByName(visibleModules);

    // Update visibility
    this.updateModuleVisibility(allModules, sortedModules);
  },

  /**
   * Whether a module passes every checkbox group.
   *
   * @param {Object<string, string[]>} selected
   *   Ticked values keyed by group key.
   * @param {Object<string, string>} values
   *   The module's value for each group.
   *
   * @return {boolean}
   *   TRUE when every group has no tick or holds the module's value.
   */
  matchesGroups(selected, values) {
    return Object.keys(selected).every((key) =>
      this.matchesCheckboxFilter(selected[key], values[key] || ''),
    );
  },

  /**
   * Check if module matches all active filters
   *
   * The query may be the raw text or the object parseQuery() returns.
   *
   * @param {HTMLElement} module
   *   The module row to test.
   * @param {string|Object} query
   *   The search text or the parsed query.
   * @param {string} selectedPackage
   *   The active package, or the "all" package.
   * @param {string[]} selectedStatuses
   *   Ticked status values.
   * @param {string[]} selectedLifecycles
   *   Ticked lifecycle values.
   * @param {string[]} selectedStability
   *   Ticked stability values.
   * @param {string[]} selectedSources
   *   Ticked source values.
   * @param {boolean} notRequiredOnly
   *   Whether only modules no other module requires are kept.
   */
  moduleMatchesFilters(
    module,
    query,
    selectedPackage,
    selectedStatuses,
    selectedLifecycles,
    selectedStability,
    selectedSources = [],
    notRequiredOnly = false,
  ) {
    const moduleDetails = this.getModuleFilterData(module);
    if (!moduleDetails) return false;

    const parsed = typeof query === 'string' ? this.parseQuery(query) : query;

    return (
      this.matchesQuery(parsed, moduleDetails) &&
      this.matchesPackageFilter(selectedPackage, moduleDetails.package) &&
      this.matchesCheckboxFilter(selectedStatuses, moduleDetails.status) &&
      this.matchesCheckboxFilter(selectedSources, moduleDetails.source) &&
      this.matchesCheckboxFilter(selectedLifecycles, moduleDetails.lifecycle) &&
      this.matchesCheckboxFilter(selectedStability, moduleDetails.stability) &&
      (!notRequiredOnly || moduleDetails.notRequired === '1')
    );
  },

  /**
   * Extract filter-relevant data from module element
   *
   * @param {HTMLElement} module
   *   A module row.
   * @param {string[]} groupKeys
   *   Group keys whose data-<key> values go into the returned groups map.
   */
  getModuleFilterData(module, groupKeys = []) {
    const { SELECTORS } = window.ModuleMatrix.Constants;
    const namePackage = module.querySelector(SELECTORS.namePackage);

    if (!namePackage) return null;

    const { dataset } = namePackage;
    const groups = {};
    groupKeys.forEach((key) => {
      groups[key] = dataset[key] || '';
    });

    return {
      groups,
      name: dataset.name?.toLowerCase() || '',
      machineName: dataset.machineName?.toLowerCase() || '',
      description: dataset.description?.toLowerCase() || '',
      package: dataset.package || '',
      status: dataset.status || '',
      source: dataset.source || '',
      notRequired: dataset.notRequired || '',
      requires: dataset.requires?.toLowerCase() || '',
      requiredBy: dataset.requiredBy?.toLowerCase() || '',
      lifecycle: dataset.lifecycle || '',
      stability: dataset.stability || '',
    };
  },

  /**
   * Split the search text into plain terms and operator values.
   *
   * Grammar: tokens split on whitespace outside double quotes; a quoted part
   * is kept whole as one phrase; an unclosed quote runs to the end of the
   * input. A token whose first colon outside quotes follows a known key
   * (requires, requiredby, description) is an operator; any other token,
   * including an unknown key such as "foo:bar", is a plain term. A known key
   * with no value yet ("requires:") adds no condition, so the list does not
   * empty while the value is being typed. Every part is lowercased.
   *
   * @param {string} raw
   *   The text from the search field.
   *
   * @return {{terms: string[], requires: string[], requiredBy: string[], description: string[]}}
   *   The parsed query; every condition is joined with AND.
   */
  parseQuery(raw) {
    const parsed = { terms: [], requires: [], requiredBy: [], description: [] };
    const input = String(raw || '').toLowerCase();

    const tokens = [];
    let text = '';
    let keyEnd = -1;
    let inQuotes = false;

    const pushToken = () => {
      if (text !== '') {
        tokens.push({ text, keyEnd });
      }
      text = '';
      keyEnd = -1;
    };

    Array.from(input).forEach((ch) => {
      if (ch === '"') {
        inQuotes = !inQuotes;
      } else if (!inQuotes && /\s/.test(ch)) {
        pushToken();
      } else {
        if (!inQuotes && ch === ':' && keyEnd === -1) {
          keyEnd = text.length;
        }
        text += ch;
      }
    });
    pushToken();

    tokens.forEach((token) => {
      if (token.keyEnd > 0) {
        const key = token.text.slice(0, token.keyEnd);
        // Own keys only: "constructor:" or "__proto__:" is plain text.
        const list = Object.prototype.hasOwnProperty.call(this.QUERY_KEYS, key)
          ? this.QUERY_KEYS[key]
          : null;
        if (list) {
          const value = token.text.slice(token.keyEnd + 1).trim();
          if (value !== '') {
            parsed[list].push(value);
          }
          return;
        }
      }
      parsed.terms.push(token.text);
    });

    return parsed;
  },

  /**
   * Check a module against a parsed query.
   *
   * A plain term matches the name, the machine name or the description;
   * operator values match their own field. Every condition must hold.
   *
   * @param {object} parsed
   *   The query from parseQuery().
   * @param {object} data
   *   The module fields to match against.
   *
   * @return {boolean}
   *   TRUE when every condition holds.
   */
  matchesQuery(parsed, data) {
    return (
      parsed.terms.every(
        (term) =>
          data.name.includes(term) ||
          data.machineName.includes(term) ||
          data.description.includes(term),
      ) &&
      parsed.requires.every((value) => data.requires.includes(value)) &&
      parsed.requiredBy.every((value) => data.requiredBy.includes(value)) &&
      parsed.description.every((value) => data.description.includes(value))
    );
  },

  /**
   * Check text filter match
   *
   * Kept for callers outside this file; the filter pass uses matchesQuery().
   *
   * @param {string} query
   *   The search text.
   * @param {string} name
   *   The module name.
   * @param {string} description
   *   The module description.
   */
  matchesTextFilter(query, name, description) {
    return this.matchesQuery(this.parseQuery(query), {
      name: name || '',
      machineName: '',
      description: description || '',
      requires: '',
      requiredBy: '',
    });
  },

  /**
   * Check package filter match
   *
   * @param {string} selectedPackage
   *   The active package, or the "all" package.
   * @param {string} modulePackage
   *   The package of the module being tested.
   */
  matchesPackageFilter(selectedPackage, modulePackage) {
    const { DEFAULTS } = window.ModuleMatrix.Constants;
    return (
      selectedPackage === DEFAULTS.activePackage ||
      modulePackage === selectedPackage
    );
  },

  /**
   * Check checkbox filter match
   *
   * @param {string[]} selectedValues
   *   Ticked values of one group; empty matches all.
   * @param {string} moduleValue
   *   The module value for that group.
   */
  matchesCheckboxFilter(selectedValues, moduleValue) {
    return selectedValues.length === 0 || selectedValues.includes(moduleValue);
  },

  /**
   * Whether the "Not required" toggle is pressed.
   *
   * @param {HTMLElement|null} toggle
   *   The "Not required" toggle button, if present.
   */
  isTogglePressed(toggle) {
    return !!toggle && toggle.getAttribute('aria-pressed') === 'true';
  },

  /**
   * Update module visibility based on filtering
   *
   * @param {HTMLElement[]} allModules
   *   Every module row; all are hidden first.
   * @param {HTMLElement[]} visibleModules
   *   The rows that pass the filters; shown again.
   */
  updateModuleVisibility(allModules, visibleModules) {
    const { CLASSES } = window.ModuleMatrix.Constants;

    // Hide all modules
    allModules.forEach((module) => module.classList.add(CLASSES.hidden));

    // Show filtered modules
    visibleModules.forEach((module) => module.classList.remove(CLASSES.hidden));
  },

  /**
   * Reset all filter inputs
   *
   * @param {HTMLInputElement|null} filterInput
   *   The search field.
   * @param {NodeList|Array} statusCheckboxes
   *   Checkbox inputs of the status group.
   * @param {NodeList|Array} lifecycleCheckboxes
   *   Checkbox inputs of the lifecycle group.
   * @param {NodeList|Array} stabilityCheckboxes
   *   Checkbox inputs of the stability group.
   * @param {NodeList|Array} sourceCheckboxes
   *   Checkbox inputs of the source group.
   * @param {HTMLElement|null} notRequiredToggle
   *   The "Not required" toggle button.
   */
  resetAllFilters(
    filterInput,
    statusCheckboxes,
    lifecycleCheckboxes,
    stabilityCheckboxes,
    sourceCheckboxes = [],
    notRequiredToggle = null,
  ) {
    this.resetFilterState(
      filterInput,
      this.positionalGroups(
        statusCheckboxes,
        lifecycleCheckboxes,
        stabilityCheckboxes,
        sourceCheckboxes,
      ),
      notRequiredToggle,
    );
  },

  /**
   * Clear the search, every checkbox group and the toggle.
   *
   * @param {HTMLInputElement|null} filterInput
   *   The search field.
   * @param {Object<string, HTMLInputElement[]>} groupInputs
   *   Checkbox inputs keyed by group key.
   * @param {HTMLElement|null} notRequiredToggle
   *   The "Not required" toggle button.
   */
  resetFilterState(filterInput, groupInputs, notRequiredToggle = null) {
    if (filterInput) filterInput.value = '';

    Object.values(groupInputs || {}).forEach((inputs) => {
      (inputs || []).forEach((checkbox) => {
        checkbox.checked = false;
      });
    });

    if (notRequiredToggle) {
      notRequiredToggle.setAttribute('aria-pressed', 'false');
    }
  },

  /**
   * Get current filter state
   *
   * @param {HTMLInputElement|null} filterInput
   *   The search field.
   * @param {NodeList|Array} statusCheckboxes
   *   Checkbox inputs of the status group.
   * @param {NodeList|Array} lifecycleCheckboxes
   *   Checkbox inputs of the lifecycle group.
   * @param {NodeList|Array} stabilityCheckboxes
   *   Checkbox inputs of the stability group.
   * @param {NodeList|Array} sourceCheckboxes
   *   Checkbox inputs of the source group.
   * @param {HTMLElement|null} notRequiredToggle
   *   The "Not required" toggle button.
   */
  getCurrentFilterState(
    filterInput,
    statusCheckboxes,
    lifecycleCheckboxes,
    stabilityCheckboxes,
    sourceCheckboxes = [],
    notRequiredToggle = null,
  ) {
    const { Utils } = window.ModuleMatrix;

    return {
      query: Utils.getFilterQuery(filterInput),
      statuses: Utils.getSelectedCheckboxValues(statusCheckboxes),
      sources: Utils.getSelectedCheckboxValues(sourceCheckboxes || []),
      lifecycles: Utils.getSelectedCheckboxValues(lifecycleCheckboxes),
      stability: Utils.getSelectedCheckboxValues(stabilityCheckboxes),
      notRequired: this.isTogglePressed(notRequiredToggle),
    };
  },

  /**
   * Check if any filters are active
   *
   * @param {HTMLInputElement|null} filterInput
   *   The search field.
   * @param {NodeList|Array} statusCheckboxes
   *   The Status checkboxes.
   * @param {NodeList|Array} lifecycleCheckboxes
   *   The Lifecycle checkboxes.
   * @param {NodeList|Array} stabilityCheckboxes
   *   The Stability checkboxes.
   * @param {NodeList|Array} [sourceCheckboxes]
   *   The Source checkboxes.
   * @param {HTMLElement|null} [notRequiredToggle]
   *   The "Not required" toggle button.
   *
   * @return {boolean}
   *   TRUE when at least one filter is active.
   */
  hasActiveFilters(
    filterInput,
    statusCheckboxes,
    lifecycleCheckboxes,
    stabilityCheckboxes,
    sourceCheckboxes = [],
    notRequiredToggle = null,
  ) {
    return (
      this.activeCount(
        filterInput,
        statusCheckboxes,
        lifecycleCheckboxes,
        stabilityCheckboxes,
        sourceCheckboxes,
        notRequiredToggle,
      ) > 0
    );
  },

  /**
   * Count the active filters.
   *
   * One per checkbox group with a tick, one for the pressed toggle and one
   * for a non-empty search text.
   *
   * @param {HTMLInputElement|null} filterInput
   *   The search field.
   * @param {NodeList|Array} statusCheckboxes
   *   The Status checkboxes.
   * @param {NodeList|Array} lifecycleCheckboxes
   *   The Lifecycle checkboxes.
   * @param {NodeList|Array} stabilityCheckboxes
   *   The Stability checkboxes.
   * @param {NodeList|Array} [sourceCheckboxes]
   *   The Source checkboxes.
   * @param {HTMLElement|null} [notRequiredToggle]
   *   The "Not required" toggle button.
   *
   * @return {number}
   *   The number of active filters.
   */
  activeCount(
    filterInput,
    statusCheckboxes,
    lifecycleCheckboxes,
    stabilityCheckboxes,
    sourceCheckboxes = [],
    notRequiredToggle = null,
  ) {
    const state = this.getCurrentFilterState(
      filterInput,
      statusCheckboxes,
      lifecycleCheckboxes,
      stabilityCheckboxes,
      sourceCheckboxes,
      notRequiredToggle,
    );

    return [
      state.query !== '',
      state.statuses.length > 0,
      state.sources.length > 0,
      state.lifecycles.length > 0,
      state.stability.length > 0,
      state.notRequired,
    ].filter(Boolean).length;
  },

  /**
   * Count what the person has checked.
   *
   * One per ticked filter checkbox, plus one for the pressed "Not required"
   * toggle. The search text is not a checkbox and is not counted.
   *
   * @param {NodeList|Array} statusCheckboxes
   *   The Status checkboxes.
   * @param {NodeList|Array} lifecycleCheckboxes
   *   The Lifecycle checkboxes.
   * @param {NodeList|Array} stabilityCheckboxes
   *   The Stability checkboxes.
   * @param {NodeList|Array} [sourceCheckboxes]
   *   The Source checkboxes.
   * @param {HTMLElement|null} [notRequiredToggle]
   *   The "Not required" toggle button.
   *
   * @return {number}
   *   The number of checked filters.
   */
  checkedCount(
    statusCheckboxes,
    lifecycleCheckboxes,
    stabilityCheckboxes,
    sourceCheckboxes = [],
    notRequiredToggle = null,
  ) {
    return this.countChecked(
      this.positionalGroups(
        statusCheckboxes,
        lifecycleCheckboxes,
        stabilityCheckboxes,
        sourceCheckboxes,
      ),
      notRequiredToggle,
    );
  },

  /**
   * Count the ticked checkboxes in every group, plus the pressed toggle.
   *
   * @param {Object<string, HTMLInputElement[]>} groupInputs
   *   Checkbox inputs keyed by group key.
   * @param {HTMLElement|null} notRequiredToggle
   *   The "Not required" toggle button.
   *
   * @return {number}
   *   The number of checked filters.
   */
  countChecked(groupInputs, notRequiredToggle = null) {
    const selected = this.selectedByGroup(groupInputs);
    const ticked = Object.values(selected).reduce(
      (sum, values) => sum + values.length,
      0,
    );

    return ticked + (this.isTogglePressed(notRequiredToggle) ? 1 : 0);
  },

  /**
   * Count visible modules after filtering
   *
   * @param {HTMLElement} mainList
   *   The module list to count in.
   */
  countVisibleModules(mainList) {
    const { SELECTORS, CLASSES } = window.ModuleMatrix.Constants;
    return mainList.querySelectorAll(
      `${SELECTORS.moduleItem}:not(.${CLASSES.hidden})`,
    ).length;
  },

  /**
   * Filter modules by specific criteria
   *
   * @param {HTMLElement[]} modules
   *   The module rows to filter.
   * @param {string} status
   *   "enabled" keeps enabled modules; any other value keeps disabled ones.
   */
  filterModulesByStatus(modules, status) {
    const { DEFAULTS } = window.ModuleMatrix.Constants;
    const targetStatus =
      status === 'enabled' ? DEFAULTS.enabledStatus.toString() : '0';

    return modules.filter((module) => {
      const moduleDetails = this.getModuleFilterData(module);
      return moduleDetails && moduleDetails.status === targetStatus;
    });
  },
};
