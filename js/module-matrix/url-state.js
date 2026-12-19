/**
 * @file url-state.js
 * Keeps the Extend page filters in the address bar.
 *
 * Query keys: mm_q (search text), mm_<group> for each filter group (a comma
 * list of checkbox values; mm_status, mm_source, mm_lifecycle and
 * mm_stability on the Extend page), mm_notreq ("1" when the "Not required"
 * toggle is pressed) and mm_pkg (the selected package). The group list is
 * not typed here: the page passes it in through setGroups().
 * Every value read back is checked against the values the page rendered;
 * anything else is dropped. The search text is only ever written to
 * input.value, never parsed as markup.
 */

window.ModuleMatrix = window.ModuleMatrix || {};

window.ModuleMatrix.UrlState = {
  /**
   * Query key for each fixed part of the state.
   *
   * Checkbox groups are keyed by listKey(), not listed here.
   */
  KEYS: {
    q: 'mm_q',
    notRequired: 'mm_notreq',
    pkg: 'mm_pkg',
  },

  /**
   * Prefix of a checkbox group's query key: mm_ + the group key.
   */
  LIST_PREFIX: 'mm_',

  /**
   * The checkbox groups, in the order they are written to the URL.
   *
   * Empty until setGroups() runs.
   */
  LISTS: [],

  /**
   * Use these checkbox groups, in this order.
   *
   * @param {string[]} keys
   *   Group keys, from Constants.getGroups() on the Extend page.
   */
  setGroups(keys) {
    this.LISTS = Array.from(keys);
  },

  /**
   * Query key of a checkbox group.
   *
   * @param {string} group
   *   The group key.
   *
   * @return {string}
   *   mm_ + the key, so mm_status is the same key 1.1.x wrote.
   */
  listKey(group) {
    return this.LIST_PREFIX + group;
  },

  /**
   * Every query key this state owns.
   *
   * @return {string[]}
   *   The fixed keys and one key per checkbox group.
   */
  allKeys() {
    return [
      ...Object.values(this.KEYS),
      ...this.LISTS.map((group) => this.listKey(group)),
    ];
  },

  /**
   * sessionStorage key for the state carried across the confirm step.
   */
  STORAGE_KEY: 'moduleMatrix.extend',

  /**
   * Whether the popstate listener is attached.
   */
  listening: false,

  /**
   * Paths core uses for the install confirm step.
   *
   * ModulesListForm::submitForm() redirects to one of these when the
   * selection has dependencies or non-stable modules, and the redirect drops
   * the query string.
   */
  CONFIRM_PATH: /\/admin\/modules\/list\/confirm(-non-stable)?$/,

  /**
   * An empty state: nothing filtered.
   *
   * @return {object}
   *   The state shape every method here reads and writes: q (text), groups
   *   (group key => list of ticked values), notRequired (boolean) and pkg.
   */
  emptyState() {
    const groups = {};
    this.LISTS.forEach((group) => {
      groups[group] = [];
    });
    return {
      q: '',
      groups,
      notRequired: false,
      pkg: '',
    };
  },

  /**
   * Read the state from a query string, keeping only allowed values.
   *
   * @param {object} allowed
   *   Sets of allowed values: groups (group key => Set) and pkg (Set), plus
   *   maxLength for the search text (0 for no limit).
   * @param {string} search
   *   The query string; defaults to the current location's.
   *
   * @return {object}
   *   The state, see emptyState().
   */
  read(allowed, search = window.location.search) {
    const params = new URLSearchParams(search);
    const state = this.emptyState();

    let q = params.get(this.KEYS.q) || '';
    if (allowed.maxLength > 0) {
      q = q.slice(0, allowed.maxLength);
    }
    state.q = q;

    const allowedGroups = allowed.groups || {};
    this.LISTS.forEach((group) => {
      const permitted = allowedGroups[group] || new Set();
      const raw = params.get(this.listKey(group)) || '';
      const values = raw.split(',').filter((value) => permitted.has(value));
      state.groups[group] = Array.from(new Set(values));
    });

    state.notRequired =
      !!this.KEYS.notRequired && params.get(this.KEYS.notRequired) === '1';

    const pkg = this.KEYS.pkg ? params.get(this.KEYS.pkg) || '' : '';
    state.pkg = allowed.pkg && allowed.pkg.has(pkg) ? pkg : '';

    return state;
  },

  /**
   * Whether a query string carries any mm_* key.
   *
   * @param {string} search
   *   The query string; defaults to the current location's.
   *
   * @return {boolean}
   *   TRUE when at least one key is present.
   */
  hasState(search = window.location.search) {
    const params = new URLSearchParams(search);
    return this.allKeys().some((key) => params.has(key));
  },

  /**
   * Build the URL for a state, keeping every other query key and the hash.
   *
   * @param {object} state
   *   The state, see emptyState().
   *
   * @return {URL}
   *   The current URL with the mm_* keys replaced.
   */
  buildUrl(state) {
    const url = new URL(window.location.href);
    this.allKeys().forEach((key) => url.searchParams.delete(key));

    if (state.q) {
      url.searchParams.set(this.KEYS.q, state.q);
    }
    const groups = state.groups || {};
    this.LISTS.forEach((group) => {
      const values = groups[group] || [];
      if (values.length > 0) {
        url.searchParams.set(this.listKey(group), values.join(','));
      }
    });
    if (state.notRequired) {
      url.searchParams.set(this.KEYS.notRequired, '1');
    }
    if (state.pkg) {
      url.searchParams.set(this.KEYS.pkg, state.pkg);
    }

    // Commas are valid in a query; leaving them readable keeps a shared
    // link legible. URLSearchParams decodes either form.
    url.search = url.searchParams.toString().replace(/%2C/gi, ',');
    return url;
  },

  /**
   * Write a state to the address bar.
   *
   * A state equal to the current URL writes nothing, so repeated change
   * events never add duplicate history entries.
   *
   * @param {object} state
   *   The state, see emptyState().
   * @param {boolean} push
   *   TRUE adds a history entry; FALSE replaces the current one.
   *
   * @return {boolean}
   *   TRUE when the URL changed.
   */
  write(state, push) {
    const url = this.buildUrl(state);
    if (url.href === window.location.href) {
      return false;
    }

    const entry = { moduleMatrix: true };
    if (push) {
      window.history.pushState(entry, '', url.href);
    } else {
      window.history.replaceState(entry, '', url.href);
    }
    return true;
  },

  /**
   * Point the form at the current URL, so a plain Save keeps the filters.
   *
   * Core renders the action from the request URI at page load, and the
   * submit redirect reuses that request's query.
   *
   * @param {HTMLFormElement} form
   *   The Extend form.
   */
  syncFormAction(form) {
    if (!form) return;
    const { pathname, search } = window.location;
    form.setAttribute('action', pathname + search);
  },

  /**
   * Keep the current filters for the page after the confirm step.
   */
  save() {
    const params = new URLSearchParams(window.location.search);
    const kept = new URLSearchParams();
    this.allKeys().forEach((key) => {
      if (params.has(key)) {
        kept.set(key, params.get(key));
      }
    });

    try {
      window.sessionStorage.setItem(this.STORAGE_KEY, kept.toString());
    } catch (error) {
      // Storage can be blocked or full. The filters then do not survive
      // the confirm step; a plain Save still keeps them through the URL.
      // eslint-disable-next-line no-console
      console.warn(
        'Module Matrix: Could not keep the filters for the confirm step.',
        error,
      );
    }
  },

  /**
   * Return the state kept by save(), once, when the page follows the
   * confirm step and its URL carries no filters of its own.
   *
   * @param {object} allowed
   *   Allowed values, see read().
   *
   * @return {object|null}
   *   The state, or NULL when there is nothing to restore.
   */
  restore(allowed) {
    if (this.hasState() || !this.cameFromConfirm()) {
      return null;
    }

    let kept = null;
    try {
      kept = window.sessionStorage.getItem(this.STORAGE_KEY);
      window.sessionStorage.removeItem(this.STORAGE_KEY);
    } catch (error) {
      // eslint-disable-next-line no-console
      console.warn('Module Matrix: Could not read the kept filters.', error);
      return null;
    }

    // The kept string goes through the same allowlist as a URL.
    return kept ? this.read(allowed, `?${kept}`) : null;
  },

  /**
   * Whether the previous page was core's install confirm step.
   *
   * @return {boolean}
   *   TRUE for a same-origin referrer on a confirm path.
   */
  cameFromConfirm() {
    if (!document.referrer) return false;
    try {
      const referrer = new URL(document.referrer);
      return (
        referrer.origin === window.location.origin &&
        this.CONFIRM_PATH.test(referrer.pathname)
      );
    } catch (error) {
      // An unparsable referrer is not the confirm step.
      return false;
    }
  },

  /**
   * Call back with the state from the URL on Back and Forward.
   *
   * @param {function(): object} getAllowed
   *   Returns the allowed values, see read().
   * @param {function(object): void} callback
   *   Receives the state; it must apply it without writing the URL.
   */
  onPopState(getAllowed, callback) {
    // refresh() runs init again; one listener is enough.
    if (this.listening) return;
    this.listening = true;
    window.addEventListener('popstate', () => {
      callback(this.read(getAllowed()));
    });
  },
};
