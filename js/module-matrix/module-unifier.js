/**
 * @file module-unifier.js
 * Module container unification logic
 */

window.ModuleMatrix = window.ModuleMatrix || {};

window.ModuleMatrix.ModuleUnifier = {
  /**
   * Unify multiple module matrix wrappers into single interface
   *
   * @param {string} wrapperSelector
   *   Selector of the per-package wrappers to merge.
   */
  unifyModuleMatrix(wrapperSelector) {
    const { SELECTORS } = window.ModuleMatrix.Constants;

    const systemModules = document.querySelector('form.system-modules');
    if (!systemModules) return null;

    const wrappers = Array.from(document.querySelectorAll(wrapperSelector));
    if (wrappers.length === 0) {
      // The first run removed the package wrappers and left one unified
      // wrapper in the form. refresh() runs again and reuses it.
      const unified = systemModules.querySelector(
        `:scope > ${SELECTORS.moduleWrapper}`,
      );
      return unified && this.validateUnifiedWrapper(unified) ? unified : null;
    }

    const allModuleWrappers = this.extractModuleWrappers(
      wrappers,
      systemModules,
    );
    const mainWrapper = allModuleWrappers[0];

    if (!mainWrapper) return null;

    // Remove original wrappers
    wrappers.forEach((wrapper) => wrapper.remove());

    const mainSidebar = mainWrapper.querySelector(SELECTORS.sidebarSelector);
    const mainList = mainWrapper.querySelector(SELECTORS.listSelector);

    if (!mainSidebar || !mainList) return null;

    // Merge additional wrappers into main wrapper
    this.mergeAdditionalWrappers(
      allModuleWrappers.slice(1),
      mainSidebar,
      mainList,
    );

    return mainWrapper;
  },

  /**
   * Extract module wrappers from package wrappers
   *
   * @param {HTMLElement[]} wrappers
   *   The per-package wrappers.
   * @param {HTMLFormElement} systemModules
   *   The Extend form the module wrappers are moved into.
   */
  extractModuleWrappers(wrappers, systemModules) {
    const { SELECTORS } = window.ModuleMatrix.Constants;
    const moduleWrappers = [];

    wrappers.forEach((wrapper) => {
      const moduleWrapper = wrapper.querySelector(SELECTORS.moduleWrapper);
      if (moduleWrapper) {
        systemModules.appendChild(moduleWrapper);
        moduleWrappers.push(moduleWrapper);
      }
    });

    return moduleWrappers;
  },

  /**
   * Merge additional wrappers into main wrapper
   *
   * @param {HTMLElement[]} additionalWrappers
   *   The wrappers after the first; each is removed once merged.
   * @param {HTMLElement} mainSidebar
   *   The sidebar of the main wrapper.
   * @param {HTMLElement} mainList
   *   The module list of the main wrapper.
   */
  mergeAdditionalWrappers(additionalWrappers, mainSidebar, mainList) {
    additionalWrappers.forEach((wrapper) => {
      this.mergeWrapperElements(wrapper, mainSidebar, mainList);
      wrapper.remove();
    });
  },

  /**
   * Merge elements from source wrapper into target elements
   *
   * @param {HTMLElement} sourceWrapper
   *   The wrapper whose links and rows are moved.
   * @param {HTMLElement} targetSidebar
   *   The sidebar that receives the links.
   * @param {HTMLElement} targetList
   *   The list that receives the module rows.
   */
  mergeWrapperElements(sourceWrapper, targetSidebar, targetList) {
    const { SELECTORS } = window.ModuleMatrix.Constants;
    const { Utils } = window.ModuleMatrix;

    const sourceSidebar = sourceWrapper.querySelector(
      SELECTORS.sidebarSelector,
    );
    const sourceList = sourceWrapper.querySelector(SELECTORS.listSelector);

    if (sourceSidebar) {
      Utils.mergeElements(sourceSidebar, targetSidebar, 'a');
    }

    if (sourceList) {
      Utils.mergeElements(sourceList, targetList, SELECTORS.moduleItem);
    }
  },

  /**
   * Validate unified wrapper structure
   *
   * @param {HTMLElement} wrapper
   *   The wrapper to check for a sidebar and a list.
   */
  validateUnifiedWrapper(wrapper) {
    const { SELECTORS } = window.ModuleMatrix.Constants;

    const requiredElements = [
      SELECTORS.sidebarSelector,
      SELECTORS.listSelector,
    ];

    return requiredElements.every(
      (selector) => wrapper.querySelector(selector) !== null,
    );
  },

  /**
   * Count total modules in unified wrapper
   *
   * @param {HTMLElement} wrapper
   *   The unified wrapper.
   */
  countModulesInWrapper(wrapper) {
    const { SELECTORS } = window.ModuleMatrix.Constants;
    return wrapper.querySelectorAll(SELECTORS.moduleItem).length;
  },

  /**
   * Get all package names from unified wrapper
   *
   * @param {HTMLElement} wrapper
   *   The unified wrapper.
   */
  getPackageNamesFromWrapper(wrapper) {
    const { SELECTORS } = window.ModuleMatrix.Constants;
    const packageSet = new Set();

    wrapper.querySelectorAll(SELECTORS.namePackage).forEach((element) => {
      if (element.dataset.package) {
        packageSet.add(element.dataset.package);
      }
    });

    return Array.from(packageSet).sort();
  },

  /**
   * Check if wrapper contains modules
   *
   * @param {HTMLElement} wrapper
   *   The wrapper to check.
   */
  hasModules(wrapper) {
    const { SELECTORS } = window.ModuleMatrix.Constants;
    return wrapper.querySelectorAll(SELECTORS.moduleItem).length > 0;
  },
};
