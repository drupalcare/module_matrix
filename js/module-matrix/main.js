/**
 * @file main.js
 * Module Matrix Main Entry Point
 *
 * Orchestrates the initialization and coordination of all Module Matrix components.
 * This is the primary entry point that registers the Drupal behavior and coordinates
 * all the modular components.
 *
 * Dependencies (must be loaded first):
 * - constants.js
 * - utilities.js
 * - data-manager.js
 * - module-unifier.js
 * - filter-manager.js
 * - event-manager.js
 * - animation-manager.js
 * - ui-generator.js
 * - url-state.js (optional: without it the URL is not kept)
 *
 * @param {Drupal} Drupal
 *   The Drupal global, for behaviors, t() and debounce().
 * @param {Object} drupalSettings
 *   The page settings, holding the moduleMatrix filter groups.
 * @param {Function} once
 *   The core once() helper, so the form is set up once.
 */

((Drupal, drupalSettings, once) => {
  // Ensure namespace exists
  window.ModuleMatrix = window.ModuleMatrix || {};

  // Cache DOM elements and state
  const ModuleMatrixMain = {
    // Component state
    state: {
      isInitialized: false,
      moduleData: null,
      unifiedWrapper: null,
      domElements: {},
    },

    /**
     * Initialize the Module Matrix system
     *
     * @param {Document|HTMLElement} context
     *   The behavior context; the form itself is found in the document.
     * @param {Object} settings
     *   The drupalSettings object the behavior received.
     */
    init(context, settings) {
      const { SELECTORS } = window.ModuleMatrix.Constants;

      // Check if form context exists
      const formContext = document.querySelector(SELECTORS.form);
      if (!formContext) {
        // eslint-disable-next-line no-console
        console.warn('Module Matrix: Form context not found');
        return false;
      }

      // Cache DOM elements
      this.cacheDOMElements(formContext);

      // Unify multiple module containers
      this.state.unifiedWrapper =
        window.ModuleMatrix.ModuleUnifier.unifyModuleMatrix(
          SELECTORS.wrapperSelector,
        );
      if (!this.state.unifiedWrapper) {
        // eslint-disable-next-line no-console
        console.warn('Module Matrix: Failed to unify module containers');
        return false;
      }

      // Initialize module data
      this.state.moduleData =
        window.ModuleMatrix.DataManager.initializeModuleData(
          this.state.unifiedWrapper,
        );
      if (
        !window.ModuleMatrix.DataManager.validateData(this.state.moduleData)
      ) {
        // eslint-disable-next-line no-console
        console.error('Module Matrix: Invalid module data structure');
        return false;
      }

      // Generate UI components
      this.generateUI();

      // Attach event listeners
      this.attachEventListeners();

      // Filters from the address bar (or kept across the confirm step)
      this.initializeUrlState();

      // Initialize animations
      this.initializeAnimations();

      this.state.isInitialized = true;
      return true;
    },

    /**
     * Cache frequently accessed DOM elements
     *
     * @param {HTMLFormElement} formContext
     *   The Extend form the elements are read from.
     */
    cacheDOMElements(formContext) {
      const { Constants } = window.ModuleMatrix;
      const { SELECTORS } = Constants;

      this.state.domElements = {
        formContext,
        // The filters' checkboxes: inputs only, keyed by the group keys the
        // PHP registry sent (drupalSettings.moduleMatrix.groups).
        groupInputs: Constants.getGroupInputs(formContext),
        // The four lists below are kept for callers of getDOMElements().
        // They match each group's wrapper as well as its inputs.
        filterInput: formContext.querySelector(SELECTORS.filterInput),
        mainList: formContext.querySelector(SELECTORS.mainList),
        statusCheckboxes: formContext.querySelectorAll(
          SELECTORS.statusCheckboxes,
        ),
        lifecycleCheckboxes: formContext.querySelectorAll(
          SELECTORS.lifecycleCheckboxes,
        ),
        stabilityCheckboxes: formContext.querySelectorAll(
          SELECTORS.stabilityCheckboxes,
        ),
        sourceCheckboxes: formContext.querySelectorAll(
          SELECTORS.sourceCheckboxes,
        ),
        notRequiredToggle: formContext.querySelector(
          SELECTORS.notRequiredToggle,
        ),
        moreFilters: formContext.querySelector(SELECTORS.moreFilters),
        moreOn: formContext.querySelector(SELECTORS.moreOn),
        count: formContext.querySelector(SELECTORS.count),
        resetButton: formContext.querySelector(SELECTORS.resetButton),
      };
    },

    /**
     * Generate all UI components
     */
    generateUI() {
      const { SELECTORS } = window.ModuleMatrix.Constants;
      const { UIGenerator } = window.ModuleMatrix;

      // Generate sidebar navigation
      UIGenerator.generateSidebarNavigation(
        SELECTORS.sidebarSelector,
        this.state.moduleData,
      );

      // Populate and sort module list
      UIGenerator.populateModuleList(
        SELECTORS.listSelector,
        this.state.moduleData.modules,
      );
    },

    /**
     * Attach all event listeners
     */
    attachEventListeners() {
      const { SELECTORS } = window.ModuleMatrix.Constants;
      const { EventManager } = window.ModuleMatrix;
      const { domElements } = this.state;

      EventManager.attachEventListeners(
        this.state.unifiedWrapper,
        domElements.mainList,
        SELECTORS.sidebarSelector,
        domElements.filterInput,
        domElements.statusCheckboxes,
        domElements.lifecycleCheckboxes,
        domElements.stabilityCheckboxes,
        domElements.resetButton,
        {
          groups: domElements.groupInputs,
          sourceCheckboxes: domElements.sourceCheckboxes,
          notRequiredToggle: domElements.notRequiredToggle,
          countElement: domElements.count,
          moreOnElement: domElements.moreOn,
          form: domElements.formContext,
        },
      );
    },

    /**
     * Apply the filters in the URL and keep the URL in step from now on.
     *
     * Runs in the same task as the list is built, so the unfiltered list is
     * never painted when the URL carries filters. With no mm_* key in the
     * URL, filters kept before core's confirm step are restored once and
     * written back to the address bar.
     */
    initializeUrlState() {
      const { EventManager, UrlState, Constants } = window.ModuleMatrix;
      const { formContext } = this.state.domElements;
      if (!UrlState) return;

      // mm_<key> per group, from the same registry as the checkboxes.
      UrlState.setGroups(Constants.getGroups().map(({ key }) => key));

      const allowed = EventManager.getAllowedValues();
      if (UrlState.hasState()) {
        EventManager.applyState(UrlState.read(allowed));
      } else {
        const restored = UrlState.restore(allowed);
        if (restored) {
          EventManager.applyState(restored);
          EventManager.recordState(false);
        }
      }

      UrlState.onPopState(
        () => EventManager.getAllowedValues(),
        (state) => EventManager.applyState(state),
      );

      // refresh() runs init again; one submit listener is enough.
      if (formContext.dataset.mmUrlState) return;
      formContext.dataset.mmUrlState = '1';

      // Typing may still be inside its debounce: write the URL now, then
      // keep it for the page after a confirm step. The browser reads the
      // form action after the submit event, so the new query is posted.
      formContext.addEventListener('submit', () => {
        EventManager.recordState(false);
        UrlState.save();
      });
    },

    /**
     * Initialize animations and interactive elements
     */
    initializeAnimations() {
      const { AnimationManager } = window.ModuleMatrix;

      // Initialize expandable details
      AnimationManager.initializeDetailsAnimation();

      // Check for reduced motion preference
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        AnimationManager.disableAnimations();
      }
    },

    /**
     * Show initialization status.
     *
     * Kept for callers of 1.1.x. It no longer logs to the console, and init
     * no longer calls it.
     */
    showInitializationStatus() {},

    /**
     * Get current module data
     */
    getModuleData() {
      return this.state.moduleData;
    },

    /**
     * Get DOM element references
     */
    getDOMElements() {
      return this.state.domElements;
    },

    /**
     * Check if system is initialized
     */
    isInitialized() {
      return this.state.isInitialized;
    },

    /**
     * Refresh the entire module matrix (useful for AJAX updates)
     */
    refresh() {
      if (!this.state.isInitialized) return false;

      // Re-initialize with current context
      const context = document;
      const settings = drupalSettings || {};

      return this.init(context, settings);
    },

    /**
     * Destroy the module matrix (cleanup)
     */
    destroy() {
      // Remove event listeners
      if (window.ModuleMatrix.EventManager.removeEventListeners) {
        window.ModuleMatrix.EventManager.removeEventListeners();
      }

      // Clear state
      this.state = {
        isInitialized: false,
        moduleData: null,
        unifiedWrapper: null,
        domElements: {},
      };
    },
  };

  /**
   * Main Drupal behavior registration
   */
  Drupal.behaviors.moduleMatrixMain = {
    attach(context, settings) {
      // Ensure all required components are loaded
      if (
        !window.ModuleMatrix.Constants ||
        !window.ModuleMatrix.Utils ||
        !window.ModuleMatrix.DataManager ||
        !window.ModuleMatrix.ModuleUnifier ||
        !window.ModuleMatrix.FilterManager ||
        !window.ModuleMatrix.EventManager ||
        !window.ModuleMatrix.AnimationManager ||
        !window.ModuleMatrix.UIGenerator
      ) {
        // eslint-disable-next-line no-console
        console.error('Module Matrix: Required components not loaded');
        return;
      }

      // Use 'once' to ensure single initialization
      once('moduleMatrixMain', 'form.system-modules', context).forEach(() => {
        ModuleMatrixMain.init(context, settings);
      });
    },

    detach(context, settings, trigger) {
      if (trigger === 'unload') {
        ModuleMatrixMain.destroy();
      }
    },
  };

  // Expose main controller for external access
  window.ModuleMatrix.Main = ModuleMatrixMain;

  // Expose public API
  window.ModuleMatrix.API = {
    /**
     * Get current filter state
     */
    getFilterState() {
      const { EventManager } = window.ModuleMatrix;
      return {
        activePackage: EventManager.getActivePackage(),
        isInitialized: ModuleMatrixMain.isInitialized(),
      };
    },

    /**
     * Set active package programmatically
     *
     * @param {string} packageName
     *   The package to mark active, or the "all" package.
     */
    setActivePackage(packageName) {
      const { EventManager } = window.ModuleMatrix;
      EventManager.setActivePackage(packageName);
    },

    /**
     * Trigger filter update
     */
    updateFilters() {
      const { EventManager } = window.ModuleMatrix;
      EventManager.triggerFilterUpdate();
    },

    /**
     * Get module statistics
     */
    getStats() {
      const moduleData = ModuleMatrixMain.getModuleData();
      if (!moduleData) return null;

      const { DataManager } = window.ModuleMatrix;
      return DataManager.getPackageStats(moduleData);
    },

    /**
     * Refresh the interface
     */
    refresh() {
      return ModuleMatrixMain.refresh();
    },
  };
})(Drupal, drupalSettings, once);
