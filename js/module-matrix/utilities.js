/**
 * @file utilities.js
 * Utility functions for Module Matrix
 */

window.ModuleMatrix = window.ModuleMatrix || {};

window.ModuleMatrix.Utils = {
  /**
   * Get current filter query from input
   *
   * @param {HTMLInputElement|null} filterInput
   *   The search field.
   */
  getFilterQuery(filterInput) {
    return filterInput?.value.toLowerCase().trim() || '';
  },

  /**
   * Get selected values from checkbox group
   *
   * @param {NodeList|Array} checkboxes
   *   The checkbox inputs to read.
   */
  getSelectedCheckboxValues(checkboxes) {
    return Array.from(checkboxes)
      .filter((checkbox) => checkbox.checked)
      .map((checkbox) => checkbox.value);
  },

  /**
   * Sort modules alphabetically by name
   *
   * @param {HTMLElement[]} modules
   *   The module rows; sorted in place.
   */
  sortModulesByName(modules) {
    const { namePackage } = window.ModuleMatrix.Constants.SELECTORS;
    return modules.sort((a, b) => {
      const nameA =
        a.querySelector(namePackage)?.dataset.name?.toLowerCase() || '';
      const nameB =
        b.querySelector(namePackage)?.dataset.name?.toLowerCase() || '';
      return nameA.localeCompare(nameB);
    });
  },

  /**
   * Sort module data objects alphabetically
   *
   * @param {Object[]} moduleDataArray
   *   Module data objects, each holding its row in element; sorted in place.
   */
  sortModuleDataByName(moduleDataArray) {
    const { namePackage } = window.ModuleMatrix.Constants.SELECTORS;
    return moduleDataArray.sort((a, b) => {
      const nameA =
        a.element.querySelector(namePackage)?.dataset.name?.toLowerCase() || '';
      const nameB =
        b.element.querySelector(namePackage)?.dataset.name?.toLowerCase() || '';
      return nameA.localeCompare(nameB);
    });
  },

  /**
   * Create DOM element with class and text content
   *
   * @param {string} tag
   *   The tag name.
   * @param {string} className
   *   Classes to set, if any.
   * @param {string} textContent
   *   Text to set, if any.
   */
  createElement(tag, className, textContent = '') {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (textContent) element.textContent = textContent;
    return element;
  },

  /**
   * Create document fragment and append elements
   *
   * @param {HTMLElement[]} elements
   *   The elements to append.
   */
  createFragment(elements) {
    const fragment = document.createDocumentFragment();
    elements.forEach((element) => fragment.appendChild(element));
    return fragment;
  },

  /**
   * Clear container and append new elements
   *
   * @param {HTMLElement} container
   *   The element to empty and fill.
   * @param {HTMLElement[]} elements
   *   The elements to append.
   */
  clearAndAppend(container, elements) {
    container.innerHTML = '';
    const fragment = this.createFragment(elements);
    container.appendChild(fragment);
  },

  /**
   * Merge elements from source to target based on selector
   *
   * @param {HTMLElement} source
   *   The element to take matches from.
   * @param {HTMLElement} target
   *   The element that receives them.
   * @param {string} selector
   *   Selector of the elements to move.
   */
  mergeElements(source, target, selector) {
    if (!source || !target) return;

    Array.from(source.querySelectorAll(selector)).forEach((element) => {
      if (
        !target.querySelector(
          `[data-package="${CSS.escape(element.dataset.package)}"]`,
        )
      ) {
        target.appendChild(element);
      }
    });
  },

  /**
   * Attach event listeners to multiple elements
   *
   * @param {NodeList|Array} elements
   *   The elements to listen on.
   * @param {string} eventType
   *   The event name.
   * @param {Function} callback
   *   The listener.
   */
  attachEventListeners(elements, eventType, callback) {
    elements.forEach((element) => {
      element.addEventListener(eventType, callback);
    });
  },

  /**
   * Check if element matches multiple filter criteria
   *
   * @param {boolean[]} tests
   *   Results of each filter test.
   */
  matchesAllFilters(tests) {
    return tests.every((test) => test === true);
  },

  /**
   * Debounce function calls
   *
   * @param {Function} func
   *   The function to delay.
   * @param {number} wait
   *   Delay in milliseconds after the last call.
   */
  debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
      const later = () => {
        clearTimeout(timeout);
        func(...args);
      };
      clearTimeout(timeout);
      timeout = setTimeout(later, wait);
    };
  },

  /**
   * Get module details from DOM element
   *
   * @param {HTMLElement} moduleElement
   *   The module row to read.
   */
  getModuleDetails(moduleElement) {
    const namePackage = moduleElement.querySelector(
      window.ModuleMatrix.Constants.SELECTORS.namePackage,
    );
    if (!namePackage) return null;

    return {
      name: namePackage.dataset.name?.toLowerCase() || '',
      description: namePackage.dataset.description?.toLowerCase() || '',
      package: namePackage.dataset.package || '',
      status: namePackage.dataset.status || '',
      lifecycle: namePackage.dataset.lifecycle || '',
      stability: namePackage.dataset.stability || '',
      date: namePackage.dataset.date || '',
    };
  },

  /**
   * Calculate total from object values
   *
   * @param {Object<string, number>} obj
   *   Counts to add up.
   */
  calculateTotal(obj) {
    return Object.values(obj).reduce((a, b) => a + b, 0);
  },

  /**
   * Toggle element visibility
   *
   * @param {HTMLElement} element
   *   The element to show or hide.
   * @param {boolean} show
   *   Whether the element is shown.
   */
  toggleVisibility(element, show) {
    const { CLASSES } = window.ModuleMatrix.Constants;
    element.classList.toggle(CLASSES.hidden, !show);
  },

  /**
   * Update element active state
   *
   * @param {HTMLElement} element
   *   The element to update.
   * @param {boolean} isActive
   *   Whether the element gets the active class.
   */
  updateActiveState(element, isActive) {
    const { CLASSES } = window.ModuleMatrix.Constants;
    element.classList.toggle(CLASSES.active, isActive);
  },
};
