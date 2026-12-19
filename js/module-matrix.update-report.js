/**
 * @file module-matrix.update-report.js
 * Search and status filters for the Available updates report.
 *
 * Works on the rows ModuleMatrixHooks::preprocessUpdateReport() marks with
 * data-mm-update (status bucket), data-mm-name (title) and data-mm-machine
 * (project name). With the Update pages switch on, the rows are
 * .mm-update-row blocks inside [data-mm-group] sections, one flat list per
 * group (needs attention first, then up to date). Without that layout the
 * rows are core's table rows. Rows are hidden with the hidden attribute; a
 * group (its heading too) or table with no visible row is hidden too.
 *
 * The filter form only exists while the switch is on, so with the switch off
 * this script finds no form and does nothing.
 *
 * Tiles (button[data-mm-tile]): a tile ticks the status boxes of its own
 * buckets, so the status boxes and the mm_update key stay the one home of
 * the status filter. Which buckets a tile covers is read from the rows,
 * which carry both data-mm-tile and data-mm-update (UpdateStatus::tileMap()
 * in PHP is the one source). A tile is pressed while the ticked boxes are
 * exactly its buckets; a second click clears the boxes.
 *
 * Scope: "installed" hides rows marked data-mm-installed="0"; "all" shows
 * every row; "off" shows only the rows marked data-mm-installed="0". The
 * count switch (button[data-mm-scope]) sets installed or all. "Show these"
 * (button[data-mm-show]) sets off and ticks the buckets of the attention and
 * update tiles, so only the not installed projects that need attention are
 * listed; the count switch's "Installed only" button leads back. The tiles
 * print data-mm-count-installed, data-mm-count-all, or their difference
 * under off. The switch is printed only when uninstalled projects are
 * listed; without it nothing is hidden by scope.
 *
 * Rail links (data-mm-jump): every rail link filters, so the list shows what
 * was clicked (owner, 2026-12-02). A bucket name ticks only that status; a
 * type-<id> link shows only that project type (mm_type in the URL), all its
 * statuses; "all" clears the status boxes and the type and sets the count
 * switch to all, so the list holds the rail's total. A type whose rows are
 * outside the current scope (for example uninstalled modules while the count
 * switch is on installed only) switches the scope to all. Tiles and rail links
 * share the status boxes, so a rail click presses the matching tile (if one
 * covers exactly that bucket) and a tile click marks the matching rail link.
 * The search text is kept. The rail counts are not changed: the approved design (option A)
 * shows them as fixed totals and only "Showing X of Y" follows the filter.
 *
 * Copy buttons (button[data-mm-copy]) copy the command held in their
 * data-mm-copy attribute and announce the result through Drupal.announce().
 *
 * Query keys: mm_q (search text), mm_update (comma list of buckets) and
 * mm_scope ("all" or "off"; absent for installed), read and written through
 * window.ModuleMatrix.UrlState. The scope is also kept in sessionStorage, so
 * it is restored when the report is opened again without the key.
 *
 * Open all / Collapse all (button.mm-update-openall in the filter form): the
 * items are the native details in each row (details.mm-update-item, else the
 * first details inside the row). The button acts only on the items the
 * user can see: rows hidden by the search, status, tiles, rail or scope, and
 * rows inside a hidden group, are left as they are.
 * The label reads "Open all" until every visible item is open, then
 * "Collapse all"; it re-syncs on every details toggle and after every filter
 * apply. The last button choice is kept in sessionStorage and applied again
 * on reload. The button opens and closes at once; a summary click opens and
 * closes one item (or the Composer box) with the Extend page's motion, see
 * animateAccordion().
 *
 * @param {Drupal} Drupal
 *   The Drupal global, for behaviors, t() and announce().
 * @param {Function} once
 *   The core once() helper, so each element is wired once.
 */

((Drupal, once) => {
  /**
   * A hash written by this page's rail anchors (templates: href="#mm-update-…").
   */
  const OWN_HASH = /^#mm-update-/;

  /**
   * Address-bar state for this page, built on the shared UrlState.
   *
   * The shared object owns reading, allowlisting and writing; this page only
   * names its own keys and its one checkbox group.
   *
   * @return {object|null}
   *   The page's UrlState, or NULL when the shared script is missing.
   */
  function createUrlState() {
    const base = window.ModuleMatrix && window.ModuleMatrix.UrlState;
    if (!base) return null;
    const state = Object.create(base);
    // mm_q and mm_scope, and mm_update from the shared listKey(). Listing
    // mm_scope here makes the shared allKeys(), hasState() and buildUrl()
    // treat it as this page's key.
    // The shared single-value pkg slot carries the project type as mm_type.
    state.KEYS = { q: 'mm_q', scope: 'mm_scope', pkg: 'mm_type' };
    state.LISTS = ['update'];
    state.listening = false;

    /**
     * The shared URL, plus mm_scope when the scope is all or off.
     *
     * The shared buildUrl() keeps the hash. With dropHash set (Reset only),
     * a hash this page's own rail anchors put there (#mm-update-list,
     * #mm-update-type-<id>) is removed too; any other hash is kept.
     *
     * @param {object} pageState
     *   The shared state shape plus scope ('installed', 'all' or 'off') and
     *   an optional dropHash flag.
     *
     * @return {URL}
     *   The current URL with this page's keys replaced.
     */
    state.buildUrl = function buildUrl(pageState) {
      const url = base.buildUrl.call(this, pageState);
      if (pageState.scope === 'all' || pageState.scope === 'off') {
        url.searchParams.set(this.KEYS.scope, pageState.scope);
        url.search = url.searchParams.toString().replace(/%2C/gi, ',');
      }
      if (pageState.dropHash && OWN_HASH.test(url.hash)) {
        url.hash = '';
      }
      return url;
    };
    return state;
  }

  /**
   * sessionStorage key for the count switch on this report.
   */
  const SCOPE_STORAGE_KEY = 'moduleMatrix.updateScope';

  /**
   * The scope values; any other value means installed.
   */
  const SCOPES = new Set(['installed', 'all', 'off']);

  /**
   * A known scope value, or 'installed' for anything else.
   *
   * @param {string|null} value
   *   A value from the URL, storage or a button.
   *
   * @return {string}
   *   'installed', 'all' or 'off'.
   */
  function normalizeScope(value) {
    return SCOPES.has(value) ? value : 'installed';
  }

  /**
   * The scope named in a query string, or NULL when it names none.
   *
   * @param {string} search
   *   The query string.
   *
   * @return {string|null}
   *   'all' or 'off' for those mm_scope values, 'installed' for any other
   *   mm_scope value, NULL when the key is absent.
   */
  function scopeFromQuery(search) {
    const params = new URLSearchParams(search);
    if (!params.has('mm_scope')) return null;
    return normalizeScope(params.get('mm_scope'));
  }

  /**
   * Reads the kept scope.
   *
   * @return {string|null}
   *   'installed', 'all' or 'off', or NULL when nothing is kept.
   */
  function readKeptScope() {
    try {
      const kept = window.sessionStorage.getItem(SCOPE_STORAGE_KEY);
      if (SCOPES.has(kept)) return kept;
    } catch (error) {
      // Storage can be blocked. The scope then lives in the URL only, which
      // still survives a reload; nothing is lost that the user can see.
    }
    return null;
  }

  /**
   * Keeps the scope for the next visit in this tab.
   *
   * @param {string} scope
   *   'installed', 'all' or 'off'.
   */
  function keepScope(scope) {
    try {
      window.sessionStorage.setItem(SCOPE_STORAGE_KEY, scope);
    } catch (error) {
      // Blocked or full storage: see readKeptScope().
    }
  }

  /**
   * sessionStorage key for the Open all / Collapse all choice.
   */
  const OPENALL_STORAGE_KEY = 'moduleMatrix.updateOpenAll';

  /**
   * Reads the kept Open all choice.
   *
   * @return {boolean}
   *   TRUE when the last button click was Open all.
   */
  function readKeptOpenAll() {
    try {
      return window.sessionStorage.getItem(OPENALL_STORAGE_KEY) === 'open';
    } catch (error) {
      // Blocked storage: the list starts collapsed, as served.
      return false;
    }
  }

  /**
   * Keeps or forgets the Open all choice for the next visit in this tab.
   *
   * @param {boolean} open
   *   TRUE after Open all; FALSE after Collapse all forgets the choice.
   */
  function keepOpenAll(open) {
    try {
      if (open) window.sessionStorage.setItem(OPENALL_STORAGE_KEY, 'open');
      else window.sessionStorage.removeItem(OPENALL_STORAGE_KEY);
    } catch (error) {
      // Blocked or full storage: see readKeptOpenAll().
    }
  }

  /**
   * The accordion item of a report row.
   *
   * @param {Element} row
   *   A .mm-update-row element.
   *
   * @return {HTMLDetailsElement|null}
   *   details.mm-update-item, else the first details inside the row.
   */
  function rowItem(row) {
    return (
      row.querySelector('details.mm-update-item') ||
      row.querySelector('details')
    );
  }

  /**
   * Accordion motion: the Extend page's open and close, on native details.
   *
   * The Extend page (js/module-matrix/animation-manager.js expandDetails()
   * and collapseDetails()) runs height 0 -> scrollHeight -> auto on open and
   * scrollHeight -> 0 on close, with the timing in CSS. That manager works on
   * div.matrix-details-header role="button" and a .open class, so it is not
   * reused here: these items are native details, whose [open] attribute is
   * the state and whose summary gives keyboard support. The same steps are
   * applied to the item body; the timing lives in
   * css/module-matrix.update-report.css (.mm-update-project__body,
   * .mm-update-composer__body).
   *
   * A summary click is taken over: open sets [open] first, then grows the
   * body; close shrinks the body first, then removes [open]. A click during
   * a run reverses it from where it is. Under prefers-reduced-motion: reduce
   * the click is left to the browser, so the item opens and closes at once.
   */
  const ACCORDION_BODY =
    ':scope > .mm-update-project__body, :scope > .mm-update-composer__body';

  /**
   * Runs in progress, keyed by details element.
   *
   * @type {WeakMap<HTMLDetailsElement, {open: boolean, pad: number, stop: Function}>}
   */
  const accordionRuns = new WeakMap();

  /**
   * TRUE when the user asked for reduced motion.
   *
   * @return {boolean}
   *   Whether prefers-reduced-motion: reduce matches.
   */
  function reducedMotion() {
    return Boolean(
      window.matchMedia &&
      window.matchMedia('(prefers-reduced-motion: reduce)').matches,
    );
  }

  /**
   * Brings the list into view only when its top is above the window.
   *
   * A filter click from the rail or Show these must not jump the page: when
   * the top of the list is already on screen (below a fixed toolbar, above
   * the bottom edge) nothing moves. Otherwise, scrolled past it or with the
   * list below the window (the rail stacks above the list on narrow
   * screens), the page glides to it, at once with reduced motion, so the
   * user sees the result and the focused list.
   *
   * @param {HTMLElement} list
   *   The project list.
   */
  function revealList(list) {
    const { top } = list.getBoundingClientRect();
    // Core's displace sets this when a fixed toolbar is present.
    const offset =
      parseFloat(
        getComputedStyle(document.documentElement).getPropertyValue(
          '--drupal-displace-offset-top',
        ),
      ) || 0;
    if (top >= offset && top < window.innerHeight) return;
    list.scrollIntoView({
      block: 'start',
      behavior: reducedMotion() ? 'auto' : 'smooth',
    });
  }

  /**
   * The block padding of an element, top plus bottom, in pixels.
   *
   * @param {HTMLElement} element
   *   The element.
   *
   * @return {number}
   *   The computed padding-top plus padding-bottom.
   */
  function blockPadding(element) {
    const style = window.getComputedStyle(element);
    return (
      (parseFloat(style.paddingTop) || 0) +
      (parseFloat(style.paddingBottom) || 0)
    );
  }

  /**
   * The longest transition on an element, in milliseconds.
   *
   * Read from the stylesheet, so the CSS stays the one home of the timing.
   *
   * @param {HTMLElement} element
   *   The element.
   *
   * @return {number}
   *   The longest duration plus delay; 0 when nothing transitions.
   */
  function transitionTime(element) {
    const style = window.getComputedStyle(element);
    const seconds = (value) =>
      value.split(',').map((part) => parseFloat(part) || 0);
    const durations = seconds(style.transitionDuration);
    const delays = seconds(style.transitionDelay);
    return (
      Math.max(
        0,
        ...durations.map((duration, index) => duration + (delays[index] || 0)),
      ) * 1000
    );
  }

  /**
   * Removes the inline motion styles from an accordion body.
   *
   * @param {HTMLElement} body
   *   The item body.
   */
  function clearMotion(body) {
    // Without this the CSS transition would run padding and opacity back
    // from their inline end values after a close, while the item is shut;
    // the next open then measured the body mid-way and stopped short, and
    // the last frame jumped (owner, 2026-12-02).
    body.style.transition = 'none';
    ['height', 'overflow', 'box-sizing', 'padding-block', 'opacity'].forEach(
      (property) => body.style.removeProperty(property),
    );
    // Flush the cleared values before the transition comes back.
    // eslint-disable-next-line no-unused-expressions
    body.offsetHeight;
    body.style.removeProperty('transition');
  }

  /**
   * Ends a run at once: inline styles off, [open] left as it is now.
   *
   * Called before anything else sets details.open (Open all, a kept Open
   * all, a close from outside), so a run never undoes that change.
   *
   * @param {HTMLDetailsElement} details
   *   The accordion item.
   */
  function settleAccordion(details) {
    const run = accordionRuns.get(details);
    if (!run) return;
    accordionRuns.delete(details);
    run.stop();
    const body = details.querySelector(ACCORDION_BODY);
    if (body) clearMotion(body);
    delete details.dataset.mmAnim;
  }

  /**
   * Opens or closes one item with the Extend page's motion.
   *
   * @param {HTMLDetailsElement} details
   *   The accordion item.
   * @param {HTMLElement} body
   *   Its body, the one element that grows and shrinks.
   * @param {boolean} open
   *   TRUE opens, FALSE closes.
   */
  function animateAccordion(details, body, open) {
    const previous = accordionRuns.get(details);
    if (previous) {
      // A reversal: keep the inline values, so the transitions start from
      // where the body is now.
      accordionRuns.delete(details);
      previous.stop();
    }

    let target = 0;
    let pad = previous ? previous.pad : 0;
    if (open) {
      if (!details.open) details.open = true;
      if (previous) {
        // Mid-run the body carries part of its padding; scrollHeight counts
        // the current padding, the target needs the full one.
        target = body.scrollHeight - blockPadding(body) + pad;
      } else {
        pad = blockPadding(body);
        target = body.scrollHeight;
        body.style.boxSizing = 'border-box';
        body.style.overflow = 'hidden';
        body.style.height = '0px';
        body.style.paddingBlock = '0px';
        body.style.opacity = '0';
      }
    } else if (!previous) {
      pad = blockPadding(body);
      body.style.boxSizing = 'border-box';
      body.style.overflow = 'hidden';
      body.style.height = `${body.offsetHeight}px`;
    }
    details.dataset.mmAnim = open ? 'opening' : 'closing';

    // Flush the start values, so the change below transitions.
    // eslint-disable-next-line no-unused-expressions
    body.offsetHeight;
    if (open) {
      body.style.height = `${target}px`;
      body.style.removeProperty('padding-block');
      body.style.removeProperty('opacity');
    } else {
      body.style.height = '0px';
      body.style.paddingBlock = '0px';
      body.style.opacity = '0';
    }

    let timer = 0;
    let run = null;
    const finish = () => {
      if (accordionRuns.get(details) !== run) return;
      accordionRuns.delete(details);
      run.stop();
      clearMotion(body);
      delete details.dataset.mmAnim;
      // [open] goes last on a close; the toggle event (syncOpenAll) then
      // reads the final state.
      if (!open) details.open = false;
    };
    const onEnd = (event) => {
      if (event.target === body && event.propertyName === 'height') finish();
    };
    run = {
      open,
      pad,
      stop: () => {
        body.removeEventListener('transitionend', onEnd);
        window.clearTimeout(timer);
      },
    };
    accordionRuns.set(details, run);
    body.addEventListener('transitionend', onEnd);
    // transitionend never comes when the row is hidden mid-run or nothing
    // transitions; the timer ends the run after the CSS time.
    timer = window.setTimeout(finish, transitionTime(body) + 50);
  }

  /**
   * The command text a copy button copies.
   *
   * The template prints the command in the button's data-mm-copy attribute
   * (mm_commands from ComposerCommand), so that attribute is the one source.
   *
   * @param {HTMLElement} button
   *   The copy button.
   *
   * @return {string}
   *   The command, trimmed; empty when the attribute is missing or empty.
   */
  function copySource(button) {
    return (button.dataset.mmCopy || '').trim();
  }

  /**
   * The block a row table sits in, and the heading printed before it.
   *
   * Some admin themes wrap a table in a single-child element, so walk up
   * while the element is the only child.
   *
   * @param {HTMLTableElement} table
   *   A report table.
   *
   * @return {object}
   *   block: the element to hide; heading: the h2-h4 before it, or NULL.
   */
  function tableBlock(table) {
    let block = table;
    while (
      block.parentElement &&
      block.parentElement.children.length === 1 &&
      block.parentElement.tagName !== 'BODY'
    ) {
      block = block.parentElement;
    }
    const previous = block.previousElementSibling;
    const heading =
      previous && /^H[2-4]$/.test(previous.tagName) ? previous : null;
    return { block, heading };
  }

  /**
   * TRUE when at least one of the rows is visible.
   *
   * @param {Element} container
   *   The element holding the rows.
   *
   * @return {boolean}
   *   Whether a row inside is not hidden.
   */
  function hasVisibleRow(container) {
    return Array.from(container.querySelectorAll('[data-mm-update]')).some(
      (row) => !row.hidden,
    );
  }

  /**
   * Filters the Available updates report.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Wires the filter form to the report rows.
   */
  Drupal.behaviors.moduleMatrixUpdateReport = {
    attach(context) {
      once('mm-update-report', 'form.mm-update-filters', context).forEach(
        (form) => {
          // The Module Matrix layout, when the theme suggestion is in use.
          const wrapper = document.querySelector('.mm-updates');
          const scope = wrapper || document;
          const rows = Array.from(
            scope.querySelectorAll(
              wrapper ? '[data-mm-update]' : 'tr[data-mm-update]',
            ),
          ).filter((row) => !form.contains(row));
          if (!rows.length) return;

          const search = form.querySelector('input.mm-update-search');
          const boxes = Array.from(
            form.querySelectorAll('.mm-update-status input[type="checkbox"]'),
          );
          const reset = form.querySelector('.mm-update-reset');
          const count = form.querySelector('.mm-update-count');
          // "No projects match your filters." line, shown at 0 matches.
          const noMatch = scope.querySelector('[data-mm-nomatch]');
          const groups = Array.from(scope.querySelectorAll('[data-mm-group]'));
          // Core's tables, for rows outside a Module Matrix group.
          const tables = Array.from(
            new Set(
              rows
                .filter((row) => !row.closest('[data-mm-group]'))
                .map((row) => row.closest('table')),
            ),
          ).filter(Boolean);
          const tiles = Array.from(
            scope.querySelectorAll('button[data-mm-tile]'),
          );
          const scopeButtons = Array.from(
            scope.querySelectorAll('button[data-mm-scope]'),
          );
          const showButton = scope.querySelector('button[data-mm-show]');
          const jumps = Array.from(scope.querySelectorAll('[data-mm-jump]'));
          // Without the count switch no row is hidden by scope.
          const hasScope = scopeButtons.length > 0;
          let currentScope = hasScope ? 'installed' : 'all';
          // The project type each row belongs to, from its group's id
          // (mm-update-type-<id>); '' for a row outside a group.
          const TYPE_PREFIX = 'mm-update-type-';
          const rowType = new Map(
            rows.map((row) => {
              const group = row.closest('[data-mm-group]');
              const id =
                group && group.id.startsWith(TYPE_PREFIX)
                  ? group.id.slice(TYPE_PREFIX.length)
                  : '';
              return [row, id];
            }),
          );
          // The project type the rail filters to; '' shows every type.
          let currentType = '';
          const urlState = createUrlState();
          const allowed = {
            groups: { update: new Set(boxes.map((box) => box.value)) },
            pkg: new Set(
              jumps
                .map((link) => link.dataset.mmJump)
                .filter((value) => value.startsWith('type-'))
                .map((value) => value.slice('type-'.length)),
            ),
            maxLength: search ? Number(search.maxLength) || 0 : 0,
          };
          // Rows shown by the last apply(), for the debounced count.
          let lastShown = rows.length;
          // Rows the current scope counts, for "of Y" in the count.
          let lastTotal = rows.length;

          // The buckets each tile covers, read from the rows and limited to
          // the status boxes on the form.
          const tileBuckets = new Map(
            tiles.map((tile) => [tile.dataset.mmTile, new Set()]),
          );
          rows.forEach((row) => {
            const set = tileBuckets.get(row.dataset.mmTile);
            if (set && allowed.groups.update.has(row.dataset.mmUpdate)) {
              set.add(row.dataset.mmUpdate);
            }
          });

          // Open all / Collapse all: only with the Module Matrix layout and
          // only when the rows carry accordion items.
          const openAll = wrapper
            ? wrapper.querySelector('button.mm-update-openall')
            : null;
          const openAllLabel = openAll
            ? openAll.querySelector('.mm-update-openall__label')
            : null;
          const items = openAll
            ? rows
                .map((row) => ({ row, item: rowItem(row) }))
                .filter((entry) => entry.item)
            : [];

          /**
           * The items the user can see now.
           *
           * A row hidden by a filter, or inside a hidden element, is left
           * out, so the button never changes what the user cannot see.
           *
           * @return {HTMLDetailsElement[]}
           *   The visible accordion items.
           */
          const visibleItems = () =>
            items
              .filter(({ row }) => !row.hidden && !row.closest('[hidden]'))
              .map(({ item }) => item);

          /**
           * Sets the button label and state from the visible items.
           *
           * "Collapse all" only while every visible item is open; with no
           * visible item the button reads "Open all" and is disabled.
           */
          const syncOpenAll = () => {
            if (!openAll || !openAllLabel) return;
            const visible = visibleItems();
            const allOpen =
              visible.length > 0 && visible.every((item) => item.open);
            openAll.dataset.mmAll = allOpen ? 'open' : 'closed';
            openAll.disabled = visible.length === 0;
            const text = allOpen
              ? Drupal.t('Collapse all')
              : Drupal.t('Open all');
            // Written as text only.
            if (openAllLabel.textContent !== text) {
              openAllLabel.textContent = text;
            }
            openAll.setAttribute(
              'aria-controls',
              visible
                .map((item) => item.id)
                .filter(Boolean)
                .join(' '),
            );
          };

          /**
           * Opens or closes every visible item.
           *
           * @param {boolean} open
           *   TRUE opens, FALSE collapses.
           */
          const setVisibleItems = (open) => {
            visibleItems().forEach((item) => {
              // At once, no motion: a running open or close is ended first
              // so it cannot undo this.
              settleAccordion(item);
              item.open = open;
            });
            syncOpenAll();
          };

          /**
           * Writes "Showing X of Y projects" into the live region.
           *
           * An unchanged text is not written again, so it is not announced
           * twice.
           */
          const writeCount = () => {
            if (!count) return;
            const text = Drupal.formatPlural(
              lastTotal,
              'Showing @shown of 1 project',
              'Showing @shown of @count projects',
              { '@shown': lastShown },
            );
            if (count.textContent !== text) count.textContent = text;
          };
          // Debounced like the Extend page, so typing gives one announcement
          // per pause instead of one per character.
          const announce = Drupal.debounce(writeCount, 300);

          /**
           * Reads the controls.
           *
           * @return {object}
           *   q: the search text; groups.update: the ticked buckets.
           */
          const captureState = () => ({
            q: search ? search.value.trim() : '',
            groups: {
              update: boxes
                .filter((box) => box.checked)
                .map((box) => box.value),
            },
            scope: currentScope,
            pkg: currentType,
          });

          /**
           * Presses the tile whose buckets are exactly the ticked boxes.
           *
           * At most one tile matches, because the tiles share no bucket.
           *
           * @param {string[]} update
           *   The ticked buckets.
           */
          const syncTiles = (update) => {
            const ticked = new Set(update);
            tiles.forEach((tile) => {
              const own = tileBuckets.get(tile.dataset.mmTile);
              const pressed =
                own.size > 0 &&
                own.size === ticked.size &&
                Array.from(own).every((bucket) => ticked.has(bucket));
              tile.setAttribute('aria-pressed', pressed ? 'true' : 'false');
            });
          };

          /**
           * Marks the rail link that matches the current status boxes.
           *
           * @param {string[]} update
           *   The ticked buckets.
           */
          const syncJumps = (update) => {
            let key = null;
            if (currentType) key = `type-${currentType}`;
            // "All projects" is marked only while the list holds them all:
            // no status box ticked and the count switch on all.
            else if (!update.length && currentScope === 'all') key = 'all';
            else if (update.length === 1) [key] = update;
            jumps.forEach((link) => {
              const value = link.dataset.mmJump;
              const current = value === key;
              link.classList.toggle('active', current);
              if (current) link.setAttribute('aria-current', 'true');
              else link.removeAttribute('aria-current');
            });
          };

          /**
           * Shows the scope on the switch and the matching tile numbers.
           */
          const syncScope = () => {
            scopeButtons.forEach((button) => {
              button.setAttribute(
                'aria-pressed',
                button.dataset.mmScope === currentScope ? 'true' : 'false',
              );
            });
            if (!hasScope) return;
            tiles.forEach((tile) => {
              const number = tile.querySelector('.mm-update-tile__n');
              const all = tile.dataset.mmCountAll || '';
              const installed = tile.dataset.mmCountInstalled || '';
              // Whole numbers from the template only.
              if (!number || !/^\d+$/.test(all) || !/^\d+$/.test(installed)) {
                return;
              }
              let value = Number(installed);
              if (currentScope === 'all') value = Number(all);
              else if (currentScope === 'off') {
                value = Math.max(0, Number(all) - Number(installed));
              }
              // Written as text only.
              number.textContent = String(value);
            });
          };

          /**
           * Shows the rows that match, hides the rest, updates the count.
           */
          const apply = () => {
            const {
              q,
              groups: { update },
            } = captureState();
            const needle = q.toLowerCase();
            const buckets = new Set(update);
            let shown = 0;
            let total = 0;

            rows.forEach((row) => {
              const off = row.dataset.mmInstalled === '0';
              let inScope = !off;
              if (currentScope === 'all') inScope = true;
              else if (currentScope === 'off') inScope = off;
              if (inScope) total += 1;
              const matchesText =
                !needle ||
                (row.dataset.mmName || '').includes(needle) ||
                (row.dataset.mmMachine || '').includes(needle);
              const matchesStatus =
                !buckets.size || buckets.has(row.dataset.mmUpdate);
              const matchesType =
                !currentType || rowType.get(row) === currentType;
              const visible =
                inScope && matchesText && matchesStatus && matchesType;
              row.hidden = !visible;
              if (visible) shown += 1;
            });

            groups.forEach((group) => {
              group.hidden = !hasVisibleRow(group);
            });

            tables.forEach((table) => {
              const anyVisible = hasVisibleRow(table);
              const { block, heading } = tableBlock(table);
              block.hidden = !anyVisible;
              if (heading) heading.hidden = !anyVisible;
            });

            syncTiles(update);
            syncJumps(update);
            syncScope();

            if (noMatch) noMatch.hidden = shown > 0;

            lastShown = shown;
            lastTotal = total;
            announce();
            syncOpenAll();
          };

          /**
           * Puts a state into the controls, without writing the URL.
           *
           * @param {object} state
           *   q and groups.update, see captureState().
           */
          const setControls = (state) => {
            if (search) search.value = state.q;
            const ticked = new Set((state.groups && state.groups.update) || []);
            boxes.forEach((box) => {
              box.checked = ticked.has(box.value);
            });
            if (hasScope && state.scope) currentScope = state.scope;
            currentType = state.pkg || '';
          };

          /**
           * Writes the current controls to the address bar.
           *
           * @param {boolean} push
           *   TRUE adds a history entry (checkbox, tile, rail link, switch); FALSE
           *   replaces the current one (typing).
           */
          const record = (push) => {
            if (urlState) urlState.write(captureState(), push);
          };

          // The scope comes from the URL, else from the kept value.
          const urlScope = scopeFromQuery(window.location.search);
          const startScope = urlScope || readKeptScope();
          if (urlState && urlState.hasState()) {
            setControls(urlState.read(allowed));
          }
          if (hasScope && startScope) currentScope = startScope;
          apply();
          // A kept scope other than installed ("all", or "off" from Show
          // these) is written back to the address bar, so the URL always
          // shows the state on screen.
          // A URL with filter state is written back once too, so a value the
          // page dropped (an unknown status or type) leaves the address.
          if (
            (hasScope && !urlScope && currentScope !== 'installed') ||
            (urlState && urlState.hasState())
          ) {
            record(false);
          }
          // The first count is shown at once, not after the debounce.
          writeCount();

          if (openAll && openAllLabel && items.length) {
            // aria-controls needs an id on every item; the template may
            // not print one.
            items.forEach(({ item }, index) => {
              if (!item.id) item.id = `mm-update-item-${index + 1}`;
            });
            openAll.hidden = false;
            // A kept Open all is applied again; the list is served
            // collapsed.
            if (readKeptOpenAll()) setVisibleItems(true);
            else syncOpenAll();
            openAll.addEventListener('click', () => {
              const open = openAll.dataset.mmAll !== 'open';
              setVisibleItems(open);
              keepOpenAll(open);
              Drupal.announce(
                open
                  ? Drupal.t('All projects opened')
                  : Drupal.t('All projects collapsed'),
              );
            });
            // toggle does not bubble; the capture phase sees every item
            // toggle in the list, so opening the last item by hand re-syncs
            // the label.
            const list = wrapper.querySelector('#mm-update-list') || wrapper;
            list.addEventListener('toggle', syncOpenAll, true);
          }

          // Enter in the search box must not post the form.
          form.addEventListener('submit', (event) => {
            event.preventDefault();
          });
          if (search) {
            // The list filters on every keystroke; the address bar is
            // replaced once per pause, as on the Extend page.
            const recordText = Drupal.debounce(() => record(false), 300);
            search.addEventListener('input', () => {
              apply();
              recordText();
            });
          }
          boxes.forEach((box) => {
            box.addEventListener('change', () => {
              apply();
              record(true);
            });
          });
          if (reset) {
            // Reset clears every filter, the count switch included (owner,
            // 2026-12-02: "the count filteration must be part of the
            // filteration"): the list shows every listed project, so the
            // count reads the full total. The scope all is kept and written
            // as mm_scope=all. It also drops the hash an older rail anchor
            // left. One history entry; nothing is written when the URL
            // already holds this state.
            reset.addEventListener('click', () => {
              setControls({
                q: '',
                groups: { update: [] },
                scope: 'all',
                pkg: '',
              });
              if (hasScope) keepScope('all');
              apply();
              if (urlState) {
                urlState.write({ ...captureState(), dropHash: true }, true);
              }
              if (search) search.focus();
            });
          }

          /**
           * Ticks exactly these buckets, filters and records the state.
           *
           * @param {Set<string>} buckets
           *   The buckets to tick; empty clears the status boxes.
           */
          const tickOnly = (buckets) => {
            boxes.forEach((box) => {
              box.checked = buckets.has(box.value);
            });
            apply();
            record(true);
          };

          // Tiles: the first click ticks the tile's buckets, a second click
          // on the pressed tile clears them. The search text is kept.
          tiles.forEach((tile) => {
            tile.addEventListener('click', () => {
              const own = tileBuckets.get(tile.dataset.mmTile);
              if (!own.size) {
                Drupal.announce(Drupal.t('No listed project has this status.'));
                return;
              }
              const pressed = tile.getAttribute('aria-pressed') === 'true';
              tickOnly(pressed ? new Set() : own);
            });
          });

          /**
           * Switches the scope and keeps it.
           *
           * @param {string} next
           *   'installed', 'all' or 'off'.
           */
          const setScope = (next) => {
            currentScope = normalizeScope(next);
            keepScope(currentScope);
          };

          /**
           * The scope that shows every row a rail link counts.
           *
           * The rail counts include not installed projects, so a rail link
           * keeps the current scope only when it already covers the link's
           * rows; otherwise it switches to all. A status or a type whose
           * projects are not installed never shows an empty or short list
           * while the switch is on installed only.
           *
           * @param {function(HTMLElement): boolean} counts
           *   TRUE for a row the rail link counts.
           *
           * @return {string}
           *   'installed', 'all' or 'off'.
           */
          const scopeFor = (counts) => {
            if (!hasScope || currentScope === 'all') return currentScope;
            const own = rows.filter(counts);
            const wantOff = currentScope === 'off';
            const covered = own.every(
              (row) => (row.dataset.mmInstalled === '0') === wantOff,
            );
            return covered ? currentScope : 'all';
          };

          // Rail links: every link filters, so the list shows what was
          // clicked. A bucket shows that status in every type, a type shows
          // all statuses of that type, "all" clears both and sets the count
          // switch to all. A status or a type widens the count switch when
          // it hides rows the link counts (scopeFor()). The search text is
          // kept. Without JavaScript, or for a value the page does not know,
          // the link stays a plain anchor.
          jumps.forEach((link) => {
            const value = link.dataset.mmJump;
            const type = value.startsWith('type-')
              ? value.slice('type-'.length)
              : '';
            if (type && !allowed.pkg.has(type)) return;
            if (!type && value !== 'all' && !allowed.groups.update.has(value)) {
              return;
            }
            link.addEventListener('click', (event) => {
              event.preventDefault();
              if (value === 'all') {
                // "All projects" shows every listed project: the count
                // switch goes to all too, so the list matches the rail total.
                if (hasScope) setScope('all');
              } else {
                const next = scopeFor(
                  type
                    ? (row) => rowType.get(row) === type
                    : (row) => row.dataset.mmUpdate === value,
                );
                if (next !== currentScope) setScope(next);
              }
              currentType = type;
              tickOnly(type || value === 'all' ? new Set() : new Set([value]));
              // The link is a filter that leads to its result: focus moves
              // to the list (tabindex="-1" in the template), as the href
              // promises, so keyboard and screen reader users land on the
              // filtered rows. The page does not jump (revealList()). No
              // hash is written.
              const list = document.getElementById('mm-update-list');
              if (list) {
                revealList(list);
                list.focus({ preventScroll: true });
              }
            });
          });

          scopeButtons.forEach((button) => {
            button.addEventListener('click', () => {
              if (button.dataset.mmScope === currentScope) return;
              setScope(button.dataset.mmScope);
              apply();
              record(true);
            });
          });

          // Show these: only the not installed projects, filtered to the
          // attention and update buckets. The count switch's "Installed
          // only" button leads back.
          if (showButton && hasScope) {
            showButton.addEventListener('click', () => {
              setScope('off');
              currentType = '';
              const wanted = new Set([
                ...(tileBuckets.get('attention') || []),
                ...(tileBuckets.get('update') || []),
              ]);
              tickOnly(wanted);
              // Said at once, not after the count's debounce, so a screen
              // reader user hears what the list now holds and the way back.
              Drupal.announce(
                Drupal.formatPlural(
                  lastShown,
                  'Showing 1 not installed project that needs attention. Use Installed only to go back.',
                  'Showing @count not installed projects that need attention. Use Installed only to go back.',
                ),
              );
              const list = document.getElementById('mm-update-list');
              if (list) revealList(list);
            });
          }

          if (urlState) {
            urlState.onPopState(
              () => allowed,
              (state) => {
                if (hasScope) {
                  currentScope = normalizeScope(
                    scopeFromQuery(window.location.search),
                  );
                }
                setControls(state);
                apply();
              },
            );
          }
        },
      );
    },
  };

  /**
   * Opens and closes the report items and the Composer box with motion.
   *
   * See animateAccordion(). The summary click is the one entry: Enter and
   * Space on a focused summary reach it as a click, so the keyboard gets the
   * same motion. Open all sets details.open directly and does not animate.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Wires each item once.
   */
  Drupal.behaviors.moduleMatrixUpdateAccordion = {
    attach(context) {
      once(
        'mm-update-accordion',
        '.mm-updates details.mm-update-project, .mm-updates details.mm-update-composer',
        context,
      ).forEach((details) => {
        const summary = details.querySelector(':scope > summary');
        const body = details.querySelector(ACCORDION_BODY);
        if (!summary || !body) return;
        summary.addEventListener('click', (event) => {
          if (reducedMotion()) {
            // The browser toggles at once; a run left from before the
            // setting changed is ended first.
            settleAccordion(details);
            return;
          }
          event.preventDefault();
          const run = accordionRuns.get(details);
          animateAccordion(details, body, run ? !run.open : !details.open);
          if (summary.hasAttribute('aria-expanded')) {
            // core/misc/details-aria.js writes aria-expanded from [open] on
            // the same click; the final state is written after it.
            const { open } = accordionRuns.get(details);
            window.requestAnimationFrame(() => {
              summary.setAttribute('aria-expanded', String(open));
            });
          }
        });
        // [open] removed from outside during a run (Collapse all, find in
        // page): the run ends so it cannot leave inline styles behind.
        details.addEventListener('toggle', () => {
          if (!details.open) settleAccordion(details);
        });
      });
    },
  };

  /**
   * Copies a command to the clipboard and announces the result.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Wires each copy button once.
   */
  Drupal.behaviors.moduleMatrixUpdateCopy = {
    attach(context) {
      once('mm-update-copy', 'button[data-mm-copy]', context).forEach(
        (button) => {
          const label = button.textContent;
          let timer = 0;
          // The button says what happened for two seconds, then goes back.
          const show = (text) => {
            window.clearTimeout(timer);
            button.textContent = text;
            button.dataset.mmCopied = 'true';
            timer = window.setTimeout(() => {
              button.textContent = label;
              delete button.dataset.mmCopied;
            }, 2000);
          };
          const copied = () => {
            show(Drupal.t('Copied'));
            Drupal.announce(Drupal.t('Command copied'));
          };
          const failed = () => {
            // Select the command so it can be copied by hand.
            const code = button
              .closest('li')
              ?.querySelector('.mm-update-composer__cmd');
            if (code) {
              const range = document.createRange();
              range.selectNodeContents(code);
              const selection = window.getSelection();
              selection.removeAllRanges();
              selection.addRange(range);
            }
            show(Drupal.t('Copy failed'));
            Drupal.announce(
              Drupal.t(
                'Copy failed. The command is selected; copy it by hand.',
              ),
            );
          };
          // The Clipboard API exists only on HTTPS and localhost
          // (window.isSecureContext). Admin pages served over plain HTTP use
          // the older copy command on a hidden field instead; it is the only
          // way to copy there.
          const fallback = (text) => {
            const field = document.createElement('textarea');
            field.value = text;
            field.setAttribute('readonly', '');
            field.style.position = 'fixed';
            field.style.insetBlockStart = '-100vh';
            field.style.opacity = '0';
            document.body.appendChild(field);
            field.select();
            let ok = false;
            try {
              ok = document.execCommand('copy');
            } catch (error) {
              ok = false;
            }
            field.remove();
            button.focus();
            return ok;
          };
          button.addEventListener('click', () => {
            const text = copySource(button);
            if (!text) {
              failed();
              return;
            }
            const clipboard = window.navigator && window.navigator.clipboard;
            if (window.isSecureContext && clipboard && clipboard.writeText) {
              clipboard
                .writeText(text)
                .then(copied)
                // A refused permission rejects the promise.
                .catch(() => (fallback(text) ? copied() : failed()));
              return;
            }
            if (fallback(text)) copied();
            else failed();
          });
        },
      );
    },
  };
})(Drupal, once);
