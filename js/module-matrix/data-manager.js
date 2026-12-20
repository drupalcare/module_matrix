/**
 * @file data-manager.js
 * Module data initialization and management
 */

window.ModuleMatrix = window.ModuleMatrix || {};

window.ModuleMatrix.DataManager = {
  /**
   * Initialize module data from unified wrapper
   *
   * @param {HTMLElement} wrapper
   *   The unified module matrix wrapper.
   */
  initializeModuleData(wrapper) {
    const { SELECTORS, DEFAULTS, DATA_STRUCTURE } =
      window.ModuleMatrix.Constants;
    // A fresh object per run: a spread copy would share the nested counts
    // and the modules array with DATA_STRUCTURE, so refresh() would add
    // every module a second time.
    const data = {
      ...DATA_STRUCTURE,
      packageCounts: {},
      packageDisabledCounts: {},
      packageEnabledCounts: {},
      modules: [],
    };

    const moduleList = wrapper.querySelector(SELECTORS.listSelector);
    if (!moduleList) return data;

    const moduleItems = Array.from(
      moduleList.querySelectorAll(SELECTORS.moduleItem),
    );

    moduleItems.forEach((item) => {
      this.processModuleItem(item, data);
    });

    return data;
  },

  /**
   * Process individual module item and update data
   *
   * @param {HTMLElement} item
   *   The module row to read.
   * @param {Object} data
   *   The module data being built; updated in place.
   */
  processModuleItem(item, data) {
    const { SELECTORS, DEFAULTS } = window.ModuleMatrix.Constants;
    const namePackage = item.querySelector(SELECTORS.namePackage);

    if (!namePackage) return;

    const moduleInfo = this.extractModuleInfo(namePackage);
    const isEnabled =
      parseInt(moduleInfo.status, 10) === DEFAULTS.enabledStatus;

    this.updateModuleCounts(data, moduleInfo.packageName, isEnabled);
    this.addModuleToCollection(data, item, moduleInfo);
  },

  /**
   * Extract module information from namePackage element
   *
   * @param {HTMLElement} namePackage
   *   The row element carrying the module data attributes.
   */
  extractModuleInfo(namePackage) {
    const { DEFAULTS } = window.ModuleMatrix.Constants;

    return {
      packageName: namePackage.dataset.package || DEFAULTS.unknownPackage,
      name: namePackage.textContent.trim() || '',
      status: namePackage.dataset.status || '',
      date: namePackage.dataset.date || '',
      stability: namePackage.dataset.stability || '',
      lifecycle: namePackage.dataset.lifecycle || '',
    };
  },

  /**
   * Update module counts for packages
   *
   * @param {Object} data
   *   The module data; its counts are updated in place.
   * @param {string} packageName
   *   The package the module belongs to.
   * @param {boolean} isEnabled
   *   Whether the module is enabled.
   */
  updateModuleCounts(data, packageName, isEnabled) {
    data.totalModules += 1;
    data.packageCounts[packageName] =
      (data.packageCounts[packageName] || 0) + 1;

    if (isEnabled) {
      data.totalEnabled += 1;
      data.packageEnabledCounts[packageName] =
        (data.packageEnabledCounts[packageName] || 0) + 1;
    } else {
      data.totalDisabled += 1;
      data.packageDisabledCounts[packageName] =
        (data.packageDisabledCounts[packageName] || 0) + 1;
    }
  },

  /**
   * Add module to data collection
   *
   * @param {Object} data
   *   The module data; the module is added to its list.
   * @param {HTMLElement} element
   *   The module row.
   * @param {Object} moduleInfo
   *   The values extractModuleInfo() returned for the row.
   */
  addModuleToCollection(data, element, moduleInfo) {
    const moduleData = {
      element,
      packageName: moduleInfo.packageName,
      name: moduleInfo.name,
      date: moduleInfo.date,
      stability: moduleInfo.stability,
      lifecycle: moduleInfo.lifecycle,
    };

    data.modules.push(moduleData);
  },

  /**
   * Get package statistics
   *
   * @param {Object} data
   *   The module data built by initializeModuleData().
   */
  getPackageStats(data) {
    const { Utils } = window.ModuleMatrix;

    return {
      totalModules: Utils.calculateTotal(data.packageCounts),
      totalEnabled: Utils.calculateTotal(data.packageEnabledCounts),
      totalDisabled: Utils.calculateTotal(data.packageDisabledCounts),
    };
  },

  /**
   * Get package specific counts
   *
   * @param {Object} data
   *   The module data built by initializeModuleData().
   * @param {string} packageName
   *   The package to count.
   */
  getPackageCounts(data, packageName) {
    return {
      total: data.packageCounts[packageName] || 0,
      enabled: data.packageEnabledCounts[packageName] || 0,
      disabled: data.packageDisabledCounts[packageName] || 0,
    };
  },

  /**
   * Filter modules by package
   *
   * @param {Object} data
   *   The module data built by initializeModuleData().
   * @param {string} packageName
   *   The package to keep, or the "all" package for every module.
   */
  getModulesByPackage(data, packageName) {
    const { DEFAULTS } = window.ModuleMatrix.Constants;

    if (packageName === DEFAULTS.activePackage) {
      return data.modules;
    }

    return data.modules.filter((module) => module.packageName === packageName);
  },

  /**
   * Get unique package names
   *
   * @param {Object} data
   *   The module data built by initializeModuleData().
   */
  getPackageNames(data) {
    return Object.keys(data.packageCounts).sort();
  },

  /**
   * Validate data structure
   *
   * @param {Object} data
   *   The module data to check for its required keys.
   */
  validateData(data) {
    const requiredKeys = ['totalModules', 'packageCounts', 'modules'];
    return requiredKeys.every((key) => data.hasOwnProperty(key));
  },
};
