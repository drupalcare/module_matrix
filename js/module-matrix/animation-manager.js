/**
 * @file animation-manager.js
 * Animation and transition management
 */

window.ModuleMatrix = window.ModuleMatrix || {};

window.ModuleMatrix.AnimationManager = {
  /**
   * Animate visible modules in the list
   *
   * @param {HTMLElement} mainList
   *   The module list whose visible rows are animated.
   */
  animateVisibleModules(mainList) {
    const { SELECTORS, CLASSES } = window.ModuleMatrix.Constants;
    const visibleModules = mainList.querySelectorAll(
      `${SELECTORS.moduleItem}:not(.${CLASSES.hidden})`,
    );

    visibleModules.forEach((module) => {
      this.animateModule(module);
    });
  },

  /**
   * Animate individual module
   *
   * @param {HTMLElement} module
   *   The module row to animate.
   */
  animateModule(module) {
    const { CLASSES } = window.ModuleMatrix.Constants;

    module.classList.add(CLASSES.animate);

    module.addEventListener(
      'animationend',
      () => {
        module.classList.remove(CLASSES.animate);
      },
      { once: true },
    );
  },

  /**
   * Initialize expandable details animation
   */
  initializeDetailsAnimation() {
    const { SELECTORS } = window.ModuleMatrix.Constants;
    const found = document.querySelectorAll(SELECTORS.moduleDetails);
    // refresh() runs this again: wire each panel once, or two click
    // listeners would open and close it in one click.
    const detailsElements =
      typeof window.once === 'function'
        ? window.once('mm-details', found)
        : Array.from(found);

    detailsElements.forEach((details) => {
      this.setupDetailsElement(details);
    });
  },

  /**
   * Setup individual details element for animation
   *
   * @param {HTMLElement} details
   *   The module details panel to wire.
   */
  setupDetailsElement(details) {
    const { SELECTORS } = window.ModuleMatrix.Constants;
    const header = details.querySelector(SELECTORS.detailsHeader);
    const content = details.querySelector(SELECTORS.detailsContent);

    if (!header || !content) return;

    header.addEventListener('click', () => {
      this.toggleDetailsElement(details, header, content);
    });

    // A div with role="button" gets no keyboard behavior from the browser, so
    // Enter and Space have to be handled here or the panel is mouse-only.
    // preventDefault on Space stops the page scrolling instead of opening.
    header.addEventListener('keydown', (event) => {
      if (
        event.key === 'Enter' ||
        event.key === ' ' ||
        event.key === 'Spacebar'
      ) {
        event.preventDefault();
        this.toggleDetailsElement(details, header, content);
      }
    });
  },

  /**
   * Toggle details element open/closed with animation
   *
   * @param {HTMLElement} details
   *   The module details panel that gets the open class.
   * @param {HTMLElement} header
   *   The panel header whose aria-expanded is updated.
   * @param {HTMLElement} content
   *   The panel content that expands or collapses.
   */
  toggleDetailsElement(details, header, content) {
    const { CLASSES } = window.ModuleMatrix.Constants;
    const isOpen = details.classList.toggle(CLASSES.open);

    header.setAttribute('aria-expanded', isOpen.toString());

    if (isOpen) {
      this.expandDetails(content);
    } else {
      this.collapseDetails(content);
    }
  },

  /**
   * Expand details content with smooth animation
   *
   * @param {HTMLElement} content
   *   The panel content to expand.
   */
  expandDetails(content) {
    content.style.height = `${content.scrollHeight}px`;

    content.addEventListener('transitionend', function onExpand() {
      content.style.height = 'auto';
      content.removeEventListener('transitionend', onExpand);
    });
  },

  /**
   * Collapse details content with smooth animation
   *
   * @param {HTMLElement} content
   *   The panel content to collapse.
   */
  collapseDetails(content) {
    content.style.height = `${content.scrollHeight}px`;

    requestAnimationFrame(() => {
      content.style.height = '0px';
    });
  },

  /**
   * Animate module list transitions
   *
   * @param {HTMLElement} mainList
   *   The module list whose rows get the transition.
   * @param {Function} callback
   *   Run after a short delay, if given.
   */
  animateListTransition(mainList, callback) {
    const { SELECTORS } = window.ModuleMatrix.Constants;
    const modules = mainList.querySelectorAll(SELECTORS.moduleItem);

    // Add transition class to all modules
    modules.forEach((module) => {
      module.style.transition =
        'opacity 0.2s ease-in-out, transform 0.2s ease-in-out';
    });

    // Execute callback after brief delay
    setTimeout(() => {
      if (callback) callback();

      // Remove transition after animation
      setTimeout(() => {
        modules.forEach((module) => {
          module.style.transition = '';
        });
      }, 200);
    }, 50);
  },

  /**
   * Fade in elements
   *
   * @param {HTMLElement|HTMLElement[]} elements
   *   One element or an array of elements to fade in.
   * @param {number} duration
   *   Fade length in milliseconds.
   */
  fadeIn(elements, duration = 300) {
    const elementsArray = Array.isArray(elements) ? elements : [elements];

    elementsArray.forEach((element) => {
      element.style.opacity = '0';
      element.style.transition = `opacity ${duration}ms ease-in-out`;

      requestAnimationFrame(() => {
        element.style.opacity = '1';
      });

      setTimeout(() => {
        element.style.transition = '';
      }, duration);
    });
  },

  /**
   * Fade out elements
   *
   * @param {HTMLElement|HTMLElement[]} elements
   *   One element or an array of elements to fade out.
   * @param {number} duration
   *   Fade length in milliseconds.
   */
  fadeOut(elements, duration = 300) {
    const elementsArray = Array.isArray(elements) ? elements : [elements];

    return new Promise((resolve) => {
      elementsArray.forEach((element, index) => {
        element.style.transition = `opacity ${duration}ms ease-in-out`;
        element.style.opacity = '0';

        if (index === elementsArray.length - 1) {
          setTimeout(() => {
            element.style.transition = '';
            resolve();
          }, duration);
        }
      });
    });
  },

  /**
   * Slide down animation
   *
   * @param {HTMLElement} element
   *   The element to slide open.
   * @param {number} duration
   *   Slide length in milliseconds.
   */
  slideDown(element, duration = 300) {
    element.style.height = '0px';
    element.style.overflow = 'hidden';
    element.style.transition = `height ${duration}ms ease-in-out`;

    requestAnimationFrame(() => {
      element.style.height = `${element.scrollHeight}px`;
    });

    setTimeout(() => {
      element.style.height = 'auto';
      element.style.overflow = '';
      element.style.transition = '';
    }, duration);
  },

  /**
   * Slide up animation
   *
   * @param {HTMLElement} element
   *   The element to slide closed.
   * @param {number} duration
   *   Slide length in milliseconds.
   */
  slideUp(element, duration = 300) {
    element.style.height = `${element.offsetHeight}px`;
    element.style.overflow = 'hidden';
    element.style.transition = `height ${duration}ms ease-in-out`;

    requestAnimationFrame(() => {
      element.style.height = '0px';
    });

    setTimeout(() => {
      element.style.overflow = '';
      element.style.transition = '';
    }, duration);
  },

  /**
   * Staggered animation for multiple elements
   *
   * @param {NodeList|HTMLElement[]} elements
   *   The elements to animate one after another.
   * @param {string} animationClass
   *   Not read: each element gets the module animate class.
   * @param {number} staggerDelay
   *   Delay between elements in milliseconds.
   */
  staggerAnimation(elements, animationClass, staggerDelay = 50) {
    const elementsArray = Array.from(elements);

    elementsArray.forEach((element, index) => {
      setTimeout(() => {
        this.animateModule(element);
      }, index * staggerDelay);
    });
  },

  /**
   * Check if animations are supported
   */
  supportsAnimations() {
    const testElement = document.createElement('div');
    return (
      'animationName' in testElement.style ||
      'webkitAnimationName' in testElement.style
    );
  },

  /**
   * Disable animations (for accessibility)
   */
  disableAnimations() {
    const style = document.createElement('style');
    style.textContent = `
      *, *::before, *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
      }
    `;
    document.head.appendChild(style);
  },
};
