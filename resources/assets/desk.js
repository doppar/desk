(() => {
  'use strict';

  const root = document.documentElement;
  const readJson = (id) => JSON.parse(document.getElementById(id)?.textContent || 'null');
  const page = readJson('desk-schema') || {};
  let schema = readJson('desk-grid') || page;
  const icons = readJson('desk-icons') || {};

  /* Words */

  const language = root.lang || 'en';
  const isMirrored = root.dir === 'rtl';
  const locale = `${language}-u-ca-gregory-nu-latn`;
  const lines = window.DeskWords || {};
  const plurals = new Intl.PluralRules(language);
  const fill = (line, values) => line.replace(/:([a-z]+)/gi, (place, name) => (Object.hasOwn(values, name) ? values[name] : place));

  /** Get a text in the language of the page. A text without a translation stays the way it is written here. */
  function say(text, values = {}) {
    const line = lines[text] ?? text;
    return fill(typeof line === 'string' ? line : line.other, values);
  }

  const [, comma = '', point = '.'] = /^1(\D*)234(\D+)5$/.exec(say('1,234.5')) || [];
  const number = {
    format: (value, decimals = 0) => new Intl.NumberFormat('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals }).format(value).replace(/[,.]/g, (mark) => (mark === ',' ? comma : point)),
    short: (value) => new Intl.NumberFormat(locale, { notation: 'compact', maximumFractionDigits: 2 }).format(value),
  };

  /** Get the text that goes with a number. */
  function sayMany(count, one, many, values = {}) {
    const line = lines[many] ?? (count === 1 ? one : many);
    return fill(typeof line === 'string' ? line : line[plurals.select(count)] ?? line.other, { count: number.format(count), ...values });
  }

  /** Get a label the way it is written inside a sentence. */
  const inside = (label) => (/^.\p{Lu}/u.test(label) || language.startsWith('de') ? label : label.charAt(0).toLowerCase() + label.slice(1));
  const listed = (texts) => texts.join(say(', '));
  const dateWords = (date, options) => date.toLocaleDateString(locale, options);

  const store = {
    get(key) { try { return localStorage.getItem(key); } catch { return null; } },
    set(key, value) { try { localStorage.setItem(key, value); } catch {} },
  };

  /** Create an element. Text is always set as text, never as HTML. */
  function el(tag, props = {}, ...children) {
    const node = document.createElement(tag);
    for (const [name, value] of Object.entries(props)) {
      if (value == null || value === false) continue;
      if (name.startsWith('on')) node.addEventListener(name.slice(2), value);
      else if (name === 'class') node.className = value;
      else if (name === 'icon') node.insertAdjacentHTML('beforeend', icons[value] || '');
      else if (name in node && typeof value !== 'string') node[name] = value;
      else node.setAttribute(name, value === true ? '' : value);
    }
    node.append(...children.flat().filter((child) => child != null && child !== false));
    return node;
  }

  /* Theme, menu and messages */

  function paintTheme() {
    document.querySelectorAll('[data-theme-choice]').forEach((button) => {
      button.setAttribute('aria-pressed', String(button.dataset.themeChoice === root.dataset.theme));
    });
  }

  const topDialog = () => [...document.querySelectorAll('dialog[open]')].at(-1) ?? null;

  function toast(message, tone = 'success', undo = [], back = null) {
    const box = document.getElementById('toasts');
    const note = el('div', { class: `dk-toast dk-toast--${tone}` }, el('span', {}, message),
      undo.length ? el('button', { type: 'button', class: 'dk-toast__undo', onclick: () => { note.remove(); call('restore', undo.join(',')); } }, say('Undo')) : null,
      back ? el('button', { type: 'button', class: 'dk-toast__undo', onclick: () => { note.remove(); back(); } }, say('Undo')) : null);
    box.append(note);
    while (box.children.length > 4) box.firstChild.remove();
    if (topDialog()) { box.hidePopover(); box.showPopover(); }
    setTimeout(() => note.remove(), tone === 'danger' || undo.length || back ? 8000 : 4000);
    return note;
  }

  const memory = {
    get(key) { try { return sessionStorage.getItem(key); } catch { return null; } },
    set(key, value) { try { sessionStorage.setItem(key, value); } catch {} },
    take(key) { const value = memory.get(key); try { sessionStorage.removeItem(key); } catch {} return value; },
  };

  const flash = memory.take('desk-flash');
  const undoable = memory.take('desk-undo');
  if (flash) toast(flash, 'success', undoable ? undoable.split(',') : []);

  function closeDrop(drop) {
    drop.open = false;
    drop.querySelectorAll('[data-fly]').forEach((fly) => { fly.open = false; });
  }

  /* Sidebar */

  const wide = matchMedia('(min-width: 901px)');
  const isRail = () => root.dataset.sidebar === 'rail' && wide.matches;
  const groups = () => [...document.querySelectorAll('[data-nav]')];

  function paintSidebar() {
    const button = document.querySelector('[data-sidebar-fold]');
    if (!button) return;
    const label = isRail() ? say('Expand the menu') : say('Collapse the menu');
    button.setAttribute('aria-expanded', String(!isRail()));
    button.setAttribute('aria-label', label);
    button.title = label;
    document.querySelectorAll('.dk-nav > .dk-nav__link, .dk-nav__group > summary').forEach((link) => {
      if (isRail()) link.title = link.textContent.trim();
      else link.removeAttribute('title');
    });
  }

  function arrangeGroups() {
    let open = [];
    try { open = JSON.parse(store.get('desk-nav') || '[]'); } catch {}
    groups().forEach((group) => {
      group.open = !isRail() && (open.includes(group.dataset.nav) || group.querySelector('[aria-current]') !== null);
    });
    paintSidebar();
  }

  function foldSidebar() {
    root.dataset.sidebar = root.dataset.sidebar === 'rail' ? 'full' : 'rail';
    store.set('desk-sidebar', root.dataset.sidebar);
    arrangeGroups();
  }

  function placeGroup(group) {
    const list = group.querySelector('.dk-nav__items');
    const top = group.getBoundingClientRect().top - 6;
    list.style.setProperty('--top', `${top}px`);
    list.style.setProperty('--top', `${Math.max(8, Math.min(top, innerHeight - list.scrollHeight - 8))}px`);
  }

  function closeGroups(except = null) {
    if (isRail()) groups().forEach((group) => { if (group !== except) group.open = false; });
  }

  wide.addEventListener('change', arrangeGroups);
  document.querySelector('.dk-nav')?.addEventListener('scroll', () => closeGroups(), { passive: true });

  /* Notifications */

  function startBell() {
    const bell = document.querySelector('[data-bell]');
    const start = readJson('desk-bell');
    if (!bell || !start) return;

    const { url, poll } = start;
    const summary = bell.querySelector('summary');
    const count = bell.querySelector('.dk-bell__count');
    const panel = bell.querySelector('.dk-inbox');
    let { unread, latest, isReady } = start;
    let only = 'all';
    let items = [];
    let hasMore = false;
    let isLoading = false;
    let hasFailed = false;
    let turn = 0;
    let checked = Date.now();
    let timer = null;

    function know(state) {
      ({ unread, isReady } = state);
      latest = Math.max(latest, state.latest);
      count.textContent = unread > 99 ? '99+' : unread;
      count.hidden = unread === 0;
      summary.setAttribute('aria-label', unread ? say('Notifications, :count unread', { count: count.textContent }) : say('Notifications'));
    }

    async function read(isNext = false) {
      const mine = ++turn;
      isLoading = true;
      hasFailed = false;
      paint();
      try {
        const query = { only, ...(isNext && items.length ? { before: items.at(-1).id } : {}) };
        const data = await load('inbox', query, undefined, url.replace(/\/inbox$/, ''));
        if (mine !== turn) return;
        Object.assign(icons, data.icons);
        items = isNext ? [...items, ...data.items] : data.items;
        hasMore = data.hasMore;
        know(data);
      } catch {
        if (mine !== turn) return;
        hasFailed = true;
      }
      isLoading = false;
      paint();
    }

    async function change(path, body = {}) {
      try {
        const { status, data } = await post(`${url}/${path}`, body);
        if (status === 200) return know(data), true;
        toast(data.message, 'danger');
      } catch {
        toast(say('There is no connection.'), 'danger');
      }
      return false;
    }

    async function mark(item, isRead) {
      if (!await change(item.id, { read: isRead })) return;
      item.isRead = isRead;
      if (only === 'unread' && isRead) items = items.filter((other) => other !== item);
      paint();
    }

    async function remove(item) {
      if (!await change(`${item.id}/delete`)) return;
      items = items.filter((other) => other !== item);
      paint();
      if (!items.length && hasMore) read();
    }

    async function follow(event, item) {
      if (event.button > 1) return;
      const isHere = event.button === 0 && !(event.metaKey || event.ctrlKey || event.shiftKey || event.altKey);
      if (isHere) event.preventDefault();
      if (!item.isRead) await mark(item, true);
      if (isHere) location.assign(item.url);
    }

    function row(item) {
      const words = [
        el('b', {}, item.title),
        item.text && el('span', {}, item.text),
        el('small', {}, el('time', { title: item.date }, item.ago), item.url && item.link && el('em', {}, item.link)),
      ];
      const go = (event) => follow(event, item);
      const toggle = item.isRead ? say('Mark as unread') : say('Mark as read');
      return el('li', { class: `dk-note${item.isRead ? '' : ' is-unread'}` },
        el('i', { class: `dk-note__icon${item.tone ? ` dk-note__icon--${item.tone}` : ''}`, icon: item.icon }),
        item.url
          ? el('a', { class: 'dk-note__text', href: item.url, onclick: go, onauxclick: go }, words)
          : el('div', { class: 'dk-note__text' }, words),
        el('div', { class: 'dk-note__tools' },
          el('button', { type: 'button', 'aria-label': `${toggle}: ${item.title}`, title: toggle, icon: item.isRead ? 'draft' : 'check', onclick: () => mark(item, !item.isRead) }),
          el('button', { type: 'button', 'aria-label': `${say('Delete')}: ${item.title}`, title: say('Delete'), icon: 'trash', onclick: () => remove(item) })));
    }

    function blank() {
      if (isLoading) return el('p', { class: 'dk-inbox__blank' }, say('Loading…'));
      if (hasFailed) return el('p', { class: 'dk-inbox__blank' }, say('The notifications could not be loaded.'), el('button', { type: 'button', class: 'dk-button', onclick: () => read() }, say('Try again')));
      if (!isReady) return el('p', { class: 'dk-inbox__blank' }, say('The table for notifications is missing. Run this command to create it.'), el('code', {}, 'php pool migrate'));
      return el('div', { class: 'dk-inbox__blank' }, el('i', { icon: 'bell' }), el('b', {}, only === 'unread' ? say('You have read everything') : say('No notifications yet')));
    }

    function paint() {
      const top = panel.querySelector('.dk-inbox__list')?.scrollTop ?? 0;
      const held = panel.contains(document.activeElement) ? [...panel.querySelectorAll('button, a')].indexOf(document.activeElement) : -1;
      const tab = (name, label) => el('button', { type: 'button', 'aria-pressed': String(only === name), onclick: () => { if (only !== name) { only = name; items = []; read(); } } }, label);
      const list = el('ul', { class: 'dk-inbox__list' }, items.map(row),
        hasMore && items.length > 0 && el('li', { class: 'dk-inbox__more' }, el('button', { type: 'button', class: 'dk-button', disabled: isLoading, onclick: () => read(true) }, say('Show more'))));
      panel.replaceChildren(
        el('header', { class: 'dk-inbox__head' }, el('b', {}, say('Notifications')),
          el('button', { type: 'button', class: 'dk-inbox__link', hidden: unread === 0, onclick: async () => { if (await change('read')) read(); } }, say('Mark all as read'))),
        el('div', { class: 'dk-segments' }, tab('all', say('All')), tab('unread', say('Unread'))),
        items.length ? list : blank(),
        ...(items.some((item) => item.isRead) ? [el('footer', { class: 'dk-inbox__foot' },
          el('button', { type: 'button', class: 'dk-inbox__link', onclick: async () => { if (await change('clear')) read(); } }, say('Delete the ones you have read')))] : []));
      list.scrollTop = top;
      if (held >= 0) ([...panel.querySelectorAll('button, a')][held] || summary).focus({ preventScroll: true });
    }

    async function check() {
      checked = Date.now();
      try {
        const known = latest;
        const state = await load('state', { since: known }, undefined, url);
        know(state);
        if (!state.fresh.length) return;
        toast(state.fresh.length > 1 ? say('You have new notifications.') : state.fresh[0].title, state.fresh.length > 1 ? 'info' : state.fresh[0].tone || 'info');
        if (bell.open) read();
      } catch (error) {
        if (/ 40[134]$/.test(error.message)) clearInterval(timer);
      }
    }

    know(start);
    bell.addEventListener('toggle', (event) => { if (event.target === bell && bell.open) read(); });
    if (poll > 0) {
      const isDue = () => !document.hidden && Date.now() - checked >= poll * 1000 - 500;
      timer = setInterval(() => { if (isDue()) check(); }, poll * 1000);
      document.addEventListener('visibilitychange', () => { if (isDue()) check(); });
    }
  }

  const teams = document.querySelector('[data-team]');
  if (teams) {
    const panel = teams.querySelector('[data-teams]');
    const url = teams.dataset.team;
    let isMany = false;
    let turn = 0;

    const search = el('input', { type: 'search', placeholder: say('Search'), 'aria-label': say('Search'), autocomplete: 'off', spellcheck: 'false', enterkeyhint: 'search', maxlength: '200' });
    search.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); read(); } });
    const note = (...content) => el('p', { class: 'dk-teams__note' }, ...content);

    function choice(team) {
      const link = el('a', { class: 'dk-option', href: team.url, 'aria-current': team.isOpen ? 'true' : null }, el('span', {}, team.name), team.isOpen && el('i', { icon: 'check' }));
      link.insertAdjacentHTML('afterbegin', team.face);
      return link;
    }

    function paint(...content) {
      const isTyping = document.activeElement === search;
      panel.replaceChildren(...[isMany && el('label', { class: 'dk-input dk-teams__search' }, search), ...content].filter(Boolean));
      if (isTyping) search.focus();
    }

    async function read() {
      const mine = ++turn;
      if (!panel.childElementCount) paint(note(say('Loading…')));
      try {
        const data = await load('switch', { search: search.value.trim() }, undefined, url);
        if (mine !== turn) return;
        Object.assign(icons, data.icons);
        isMany ||= data.hasMore;
        paint(
          data.teams.length ? el('div', { class: 'dk-teams__items' }, data.teams.map(choice)) : note(say('Nothing found')),
          data.hasMore && note(say('Search to see more.')),
          data.create && el('a', { class: 'dk-option', href: data.create }, el('i', { icon: 'plus' }), el('span', {}, say('Create new'))));
      } catch {
        if (mine === turn) paint(note(say('This could not be loaded.')), el('button', { type: 'button', class: 'dk-button', onclick: read }, say('Try again')));
      }
    }

    teams.addEventListener('toggle', () => { if (teams.open) read(); });
  }

  async function copyText(text, message = say('Copied.')) {
    try {
      await navigator.clipboard.writeText(text);
    } catch {
      const area = el('textarea', { class: 'dk-hidden' });
      area.value = text;
      (topDialog() || document.body).append(area);
      area.select();
      document.execCommand('copy');
      area.remove();
    }
    toast(message);
  }

  async function logOut(button) {
    button.disabled = true;
    try {
      const { data } = await post(button.dataset.logout, {});
      location.assign(data.url || button.dataset.logout.replace(/\/logout$/, ''));
    } catch {
      button.disabled = false;
      toast(say('There is no connection.'), 'danger');
    }
  }

  async function speak(button) {
    if (button.getAttribute('aria-pressed') === 'true') return;
    if (window.Desk?.form?.isDirty()) return void toast(say('Save or discard your changes first.'), 'danger');
    try {
      const { status, data } = await post(button.dataset.languageUrl, { language: button.dataset.languageChoice });
      if (status === 200) location.reload();
      else toast(data.message, 'danger');
    } catch {
      toast(say('There is no connection.'), 'danger');
    }
  }

  document.addEventListener('click', (event) => {
    const spoken = event.target.closest('[data-language-choice]');
    if (spoken) speak(spoken);
    const theme = event.target.closest('[data-theme-choice]');
    if (theme) {
      root.dataset.theme = theme.dataset.themeChoice;
      store.set('desk-theme', root.dataset.theme);
      paintTheme();
    }
    const copy = event.target.closest('[data-copy]');
    if (copy) copyText(copy.dataset.copy);
    const leave = event.target.closest('[data-logout]');
    if (leave) logOut(leave);
    document.querySelectorAll('[data-drop][open]').forEach((drop) => {
      if (theme || copy || !event.composedPath().includes(drop)) closeDrop(drop);
    });
    closeGroups(event.target.closest('[data-nav]'));
    if (event.target.closest('[data-sidebar-fold]')) foldSidebar();
    if (event.target.closest('[data-sidebar-open]')) document.body.classList.add('is-menu-open');
    if (event.target.closest('[data-sidebar-close]')) document.body.classList.remove('is-menu-open');
  });
  document.addEventListener('keydown', (event) => {
    const drop = event.key === 'Escape' && document.querySelector('[data-drop][open]');
    if (drop) {
      const inner = drop.querySelector('[data-fly][open]') || drop;
      closeDrop(inner);
      inner.querySelector('summary').focus();
      return;
    }
    const group = event.key === 'Escape' && isRail() && groups().find((item) => item.open);
    if (group) {
      group.open = false;
      group.querySelector('summary').focus();
    }
  });
  document.addEventListener('toggle', (event) => {
    if (!event.target.matches?.('[data-nav]')) return;
    if (!isRail()) store.set('desk-nav', JSON.stringify(groups().filter((group) => group.open).map((group) => group.dataset.nav)));
    else if (event.target.open) {
      closeGroups(event.target);
      placeGroup(event.target);
    }
  }, true);
  window.addEventListener('desk:toast', (event) => toast(event.detail.message, event.detail.tone, event.detail.undo));
  paintTheme();
  paintSidebar();
  startBell();

  /* Page state */

  const filters = new Map();
  const columns = new Map();

  function describe(next) {
    schema = next;
    filters.clear();
    columns.clear();
    (schema.filters || []).forEach((filter) => filters.set(filter.name, filter));
    (schema.columns || []).forEach((column) => columns.set(column.name, column));
  }

  describe(schema);
  const selected = new Set();
  let everything = false;
  let focusedKey = null;
  let paintedText = null;
  let isText = false;
  let rest = '';

  const grid = () => document.querySelector('[data-dk-grid]');
  const part = (name) => grid()?.querySelector(`[data-dk-${name}]`);
  const input = () => part('filter');
  const search = () => part('search');
  const editor = () => (document.activeElement === input() ? input() : search());
  const rows = () => [...grid().querySelectorAll('tbody tr[data-key]')];
  const total = () => (grid().dataset.total === '' ? null : Number(grid().dataset.total));

  /** Run a method of the grid component. The mark in front keeps "007" and "true" as text. */
  function call(method, ...values) {
    const list = values.map((value) => `'=${encodeURIComponent(value).replace(/'/g, '%27')}'`);
    runTrigger(`${method}(${list.join(',')})`);
  }

  function runTrigger(expression) {
    const trigger = part('trigger');
    trigger.setAttribute('ripple:call', expression);
    trigger.click();
  }

  async function load(path, query = {}, signal = undefined, url = schema.url) {
    const response = await fetch(`${url}/${path}?${new URLSearchParams(query)}`, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      signal,
    });
    if (!response.ok) throw new Error(`Request failed: ${response.status}`);
    return response.json();
  }

  /* Sending */

  /** Get a new security token after the old one ran out, while somebody is still logged in. */
  async function renewToken() {
    const token = document.querySelector('meta[name="csrf-token"]');
    if (!token) return false;
    const page = new DOMParser().parseFromString(await (await fetch(location.href, { credentials: 'same-origin' })).text(), 'text/html');
    const fresh = page.querySelector('meta[name="csrf-token"]')?.content;
    if (!fresh || !page.getElementById('desk-schema')) return false;
    token.content = fresh;
    return true;
  }

  async function post(path, body, extra = {}) {
    const token = document.querySelector('meta[name="csrf-token"]');
    const attempt = () => fetch(path, {
      ...extra,
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token?.content || '' },
      body: JSON.stringify(body),
    });
    let response = await attempt();
    if (response.status === 419 && await renewToken()) response = await attempt();
    const isJson = (response.headers.get('content-type') || '').includes('json');
    if ([401, 419].includes(response.status) || response.redirected || (response.ok && !isJson)) {
      return { status: 401, data: { message: say('You are logged out. Log in again in another tab, then come back and save.') } };
    }
    const data = isJson ? await response.json() : {};
    const fallback = { 403: say('You do not have access to do this.'), 404: say('This does not exist any more.') }[response.status] || say('Something went wrong. Nothing was saved.');
    return { status: response.status, data: response.ok || data.errors || [409, 422].includes(response.status) ? data : { message: fallback } };
  }

  /** Send a file and hear about its progress. */
  async function sendFile(url, file, { onprogress = () => {}, stops = [] } = {}) {
    const attempt = () => new Promise((resolve, reject) => {
      const request = new XMLHttpRequest();
      const body = new FormData();
      body.append('file', file);
      request.open('POST', url);
      request.setRequestHeader('Accept', 'application/json');
      request.setRequestHeader('X-CSRF-TOKEN', document.querySelector('meta[name="csrf-token"]')?.content || '');
      request.upload.onprogress = (event) => { if (event.lengthComputable) onprogress(event.loaded / event.total); };
      request.onload = () => resolve(request);
      request.onerror = () => reject(new Error(say('There is no connection. The file was not sent.')));
      request.onabort = () => reject(new DOMException('Stopped', 'AbortError'));
      stops.forEach((stop) => stop?.addEventListener('abort', () => request.abort()));
      request.send(body);
    });
    let request = await attempt();
    if (request.status === 419 && await renewToken()) {
      stops.forEach((stop) => stop?.throwIfAborted());
      request = await attempt();
    }
    let data = null;
    try { data = JSON.parse(request.responseText); } catch {}
    if (request.status === 200 && data) return data;
    throw new Error((request.status === 422 && data?.message)
      || { 401: say('You are logged out. Log in again in another tab, then come back.'), 403: say('You do not have access to do this.'), 413: say('This file is too large for the server.'), 419: say('You are logged out. Log in again in another tab, then come back.') }[request.status]
      || say('The file could not be sent. Try it again.'));
  }

  /* Reading and changing the filter text, with the same rules as the server */

  function readFilter(text) {
    const terms = [];
    let at = 0;
    let depth = 0;
    let not = false;
    let notAt = 0;

    const match = (pattern) => {
      pattern.lastIndex = at;
      return pattern.exec(text);
    };
    const value = (pattern) => {
      const start = at;
      if (text[at] === '"') {
        const quoted = match(/"((?:[^"\\]|\\.)*)("|\\?$)/suy);
        at += quoted ? quoted[0].length : 1;
        return { text: (quoted?.[1] || '').replace(/\\(["\\])/g, '$1').trim(), quoted: true, start, end: at };
      }
      const word = match(pattern);
      if (!word) return null;
      at += word[0].length;
      return { text: word[0], quoted: false, start, end: at };
    };

    while (at < text.length) {
      at += match(/\s*/uy)[0].length;
      if (at >= text.length) break;
      const start = not ? notAt : at;

      if (match(/OR(?=[\s()]|$)/y)) {
        terms.push({ kind: 'or', start: at, end: (at += 2), depth });
      } else if (match(/AND(?=[\s()]|$)/y)) {
        terms.push({ kind: 'and', start: at, end: (at += 3), depth });
      } else if (text[at] === ')') {
        depth = Math.max(0, depth - 1);
        terms.push({ kind: 'close', start: at, end: ++at, depth });
      } else if (match(/-[\p{L}\p{N}"(]/uy)) {
        not = true;
        notAt = at++;
        continue;
      } else if (text[at] === '(') {
        terms.push({ kind: 'open', start, end: ++at, depth, not });
        depth++;
      } else {
        const field = match(/([A-Za-z][\w.-]*):/y);
        if (field) {
          at += field[0].length;
          const operator = match(/>=|<=|>|<|=/y)?.[0] || '';
          at += operator.length;
          const values = [];
          do {
            const next = value(/[^\s()",]+/uy);
            if (next) values.push(next);
          } while (text[at] === ',' && ++at);
          terms.push({ kind: 'condition', field: field[1].toLowerCase(), operator, values, start, end: at, depth, not });
        } else {
          const word = value(/[^\s()"]+/uy);
          terms.push({ kind: 'word', start, end: at, depth, not, text: word?.text || '' });
        }
      }
      not = false;
    }

    return terms;
  }

  const hasTopOr = (terms) => terms.some((term) => term.kind === 'or' && term.depth === 0);

  function conditionsOf(text, name) {
    const terms = readFilter(text);
    if (hasTopOr(terms)) return [];
    return terms.filter((term) => term.kind === 'condition' && term.depth === 0 && term.field === name && term.values.length);
  }

  function quote(value) {
    const plain = value !== '' && !/[\s,()"\\]|\.\./.test(value) && !/^(any|none)$/i.test(value) && !/^[<>=*]|\*$/.test(value);
    return plain ? value : `"${value.replace(/(["\\])/g, '\\$1')}"`;
  }

  /** Put a condition in the filter, replace the one that is there, or remove it when there is no value. */
  function withCondition(text, name, value, not = false) {
    const present = conditionsOf(text, name);
    const next = value === '' ? '' : `${not ? '-' : ''}${name}:${value}`;
    if (!present.length) {
      if (next === '') return text;
      const before = hasTopOr(readFilter(text)) ? `(${text.trim()})` : text.trim();
      return `${before} ${next}`.trim();
    }
    let result = text;
    present.reverse().forEach((term, index) => {
      const put = index === present.length - 1 ? next : '';
      result = result.slice(0, term.start) + put + result.slice(term.end);
    });
    return result.replace(/ {2,}/g, ' ').trim();
  }

  function commit(text) {
    const field = input();
    field.value = text;
    field.dispatchEvent(new Event('input', { bubbles: true }));
  }

  const setCondition = (name, value, not) => commit(withCondition(input().value, name, value, not));

  /* Painting the filter */

  function paintFilter() {
    const field = input();
    const paint = part('paint');
    const text = field.value;
    if (paint.dataset.text === text && (paint.childNodes.length || text === '')) return;
    paint.dataset.text = text;

    const nodes = [];
    let at = 0;
    for (const term of readFilter(text)) {
      if (term.start > at) nodes.push(text.slice(at, term.start));
      const body = text.slice(term.start, term.end);
      const minus = term.not ? el('i', { class: 'is-not' }, '-') : null;
      const rest = term.not ? body.slice(1) : body;
      if (term.kind === 'condition') {
        const cut = rest.indexOf(':') + 1;
        nodes.push(el('i', { class: `is-condition${filters.has(term.field) ? '' : ' is-unknown'}` },
          minus, el('i', { class: 'is-field' }, rest.slice(0, cut)), rest.slice(cut)));
      } else if (['or', 'and', 'open', 'close'].includes(term.kind)) {
        nodes.push(minus, el('i', { class: 'is-or' }, rest));
      } else {
        nodes.push(minus, rest);
      }
      at = term.end;
    }
    nodes.push(text.slice(at));
    paint.replaceChildren(...nodes.filter((node) => node != null));
    scrollPaint();
  }

  function scrollPaint() {
    part('paint').style.transform = `translateX(${-input().scrollLeft}px)`;
  }

  /* The quick search holds the loose words of the filter, the chips hold everything else */

  /** Split a filter into conditions, groups and words. One with "OR" at the top stays in one piece. */
  function piecesOf(text) {
    const terms = readFilter(text);
    if (!terms.length) return [];
    if (hasTopOr(terms)) return [{ kind: 'group', isWhole: true, start: 0, end: text.length, text: text.trim() }];

    const pieces = [];
    let group = null;
    terms.forEach((term) => {
      if (term.kind === 'open' && term.depth === 0) group = { kind: 'group', start: term.start, end: text.length };
      else if (term.kind === 'close' && term.depth === 0 && group) {
        pieces.push({ ...group, end: term.end });
        group = null;
      } else if (term.depth === 0 && ['condition', 'word'].includes(term.kind)) pieces.push({ kind: term.kind, term, start: term.start, end: term.end });
    });
    if (group) pieces.push(group);
    return pieces.map((piece) => ({ ...piece, text: text.slice(piece.start, piece.end) }));
  }

  const wordsOf = (text) => piecesOf(text).filter((piece) => piece.kind === 'word').map((piece) => piece.text).join(' ');
  const withoutWords = (text) => piecesOf(text).filter((piece) => piece.kind !== 'word').map((piece) => (piece.isWhole ? `(${piece.text})` : piece.text)).join(' ');

  /** What is typed in the quick search and not searched for yet. The server hears of it on Enter. */
  let draft = null;

  function applySearch(typed) {
    draft = null;
    rest = withoutWords(input().value);
    const words = rest && hasTopOr(readFilter(typed)) ? `(${typed.trim()})` : typed.trim();
    const next = [rest, words].filter(Boolean).join(' ');
    if (next !== input().value) commit(next);
    settle();
  }

  /** The filter that finds rows by what they are about, when the list has one. */
  const meaning = () => schema.filters.find((filter) => filter.type === 'meaning');

  /** Loose words without quotes, brackets or conditions can be a question. */
  const isPlain = (text) => {
    const terms = readFilter(text);
    return (schema.askable || meaning()) && terms.length > 1 && !/["()]/.test(text) && terms.every((term) => ['word', 'or', 'and'].includes(term.kind) && !term.not);
  };

  /** A sentence is a question, and one or two words are something to search for. */
  const isQuestion = (text) => isPlain(text) && (readFilter(text).length > 2 || /[?؟]\s*$/.test(text));

  let asking = null;

  function stopAsking() {
    asking?.abort();
    asking = null;
    if (grid()) settle();
  }

  async function askFor(typed) {
    const { url } = schema;
    const before = { filter: input().value, sort: grid().dataset.sort };
    const turn = new AbortController();
    closeSuggest();
    asking?.abort();
    asking = turn;
    draft = typed;
    settle();
    const { status, data } = await post(`${url}/ask`, { question: typed }, { signal: turn.signal })
      .catch(() => ({ status: 0, data: { message: say('There is no connection.') } }));
    if (asking !== turn) return;
    asking = null;
    if (!grid() || schema.url !== url) return;
    if (status !== 200) {
      settle();
      return toast(data.errors?.question || data.message, 'danger');
    }
    draft = null;
    isWriting = false;
    clearSelection();
    search().blur();
    if (store.get('desk-rules') === 'hidden') store.set('desk-rules', 'shown');
    call('showAnswer', data.filter, data.sort);
    const undo = () => call('showAnswer', before.filter, before.sort);
    if (data.missing) toast(say('Left out: :text', { text: data.missing }), 'danger', [], undo);
    else if (before.filter) toast(say('These rows answer your question.'), 'success', [], undo);
  }

  /** Show the rows that are about what somebody typed, the closest first. */
  function findAbout(typed) {
    const { name } = meaning();
    const others = piecesOf(input().value).filter((piece) => piece.kind !== 'word' && piece.term?.field !== name);
    const next = [...others.map((piece) => (piece.isWhole ? `(${piece.text})` : piece.text)), `${name}:${quote(typed)}`].join(' ');
    closeSuggest();
    draft = null;
    isWriting = false;
    clearSelection();
    search().blur();
    if (store.get('desk-rules') === 'hidden') store.set('desk-rules', 'shown');
    call('showAnswer', next, '');
  }

  function submitSearch() {
    const typed = search().value.trim();
    closeSuggest();
    if (isQuestion(typed)) return schema.askable ? askFor(typed) : findAbout(typed);
    applySearch(typed);
    remember();
  }

  /** Turn finished conditions in the quick search into chips, and keep what is still being typed. */
  function settle() {
    const shown = wordsOf(input().value);
    if (draft !== null && draft.trim() === shown) draft = null;
    if (search().value !== (draft ?? shown)) search().value = draft ?? shown;
    search().closest('.dk-search').classList.toggle('is-typed', draft !== null && asking === null);
    search().closest('.dk-search').classList.toggle('is-asking', asking !== null);
    search().setAttribute('aria-busy', String(asking !== null));
    rest = withoutWords(input().value);
  }

  /** The filter as text waits for Enter as well, or for the field to be left. */
  let isWriting = false;

  function applyText() {
    if (!isWriting) return;
    isWriting = false;
    commit(input().value);
  }

  const splice = (piece, text) => commit(`${input().value.slice(0, piece.start)}${text}${input().value.slice(piece.end)}`.replace(/ {2,}/g, ' ').trim());

  /** Read how a condition compares, in the words of the filter builder. */
  function wayOf(term, type) {
    const values = term.values.map((value) => value.text);
    const [first] = term.values;
    if (term.values.length === 1 && !first.quoted && /^(any|none)$/i.test(first.text)) {
      return { way: (first.text.toLowerCase() === 'any') !== term.not ? 'any' : 'none', value: '', values: [] };
    }
    const value = values.join(', ');
    if (type === 'meaning') return { way: term.not ? 'not' : 'has', value, values };
    const plain = !term.operator || term.operator === '=';
    if (type === 'number' && plain && !term.not && value.includes('..')) return { way: 'between', value, values };
    if (type === 'number' || type === 'date') return { way: !plain ? term.operator : term.not ? 'not' : '=', value, values };
    if (type !== 'text') return { way: term.not ? 'not' : 'is', value, values };
    if (term.not) return { way: 'not', value, values };
    if (term.operator === '=') return { way: 'is', value, values };
    if (!first.quoted && value.endsWith('*')) return { way: 'starts', value: value.slice(0, -1), values };
    return !first.quoted && value.startsWith('*') ? { way: 'ends', value: value.slice(1), values } : { way: 'has', value, values };
  }

  /** Compare in another way and keep as much of the value as fits. */
  function changeWay(state, way, type) {
    const ends = state.value.split('..');
    if (way === 'between') return { ...state, way, value: !state.value || ends.length > 1 ? state.value : state.way.startsWith('<') ? `..${state.value}` : `${state.value}..` };
    const isSingle = /^[<>]/.test(way) || (type === 'number' && way === '=');
    return { ...state, way, value: isSingle ? ends.find(Boolean) || '' : state.value };
  }

  function wayLabel(filter, term, { way }) {
    if (term.values.length > 1 && ['is', 'not'].includes(way) && filter.type !== 'text') return way === 'is' ? say('is any of') : say('is none of');
    return operators[filter.type].find(([key]) => key === way)[1];
  }

  const nameOf = (filter, text) => filter.names?.[text] ?? filter.names?.[text.toLowerCase()] ?? (filter.type === 'select' ? words(text) : text);

  function valueLabel(filter, value) {
    const show = (text) => (filter.type === 'date' && dayOf(text) ? dayOf(text).toLocaleDateString(language === 'en' ? 'en-GB' : locale, { day: 'numeric', month: 'short', year: 'numeric' }) : filter.type === 'number' ? `${filter.prefix || ''}${text}` : nameOf(filter, text));
    if (value.includes('..')) {
      const [from, to] = value.split('..');
      return from && to ? `${show(from)} – ${show(to)}` : from ? say('from :value', { value: show(from) }) : say('up to :value', { value: show(to) });
    }
    return listed(value.split(', ').map(show));
  }

  function chipOf(piece) {
    const remove = (label) => el('button', { type: 'button', class: 'dk-chip__remove', 'aria-label': label, title: say('Remove'), icon: 'close', onclick: () => splice(piece, '') });
    if (piece.kind === 'group') {
      return el('div', { class: 'dk-chip' },
        el('span', { class: 'dk-chip__name', icon: 'filter' }, say('Advanced')),
        el('button', { type: 'button', class: 'dk-chip__value', title: piece.text, onclick: openBuilder }, piece.text), remove(say('Remove the advanced filter')));
    }
    const { term } = piece;
    const filter = filters.get(term.field);
    if (!filter) {
      return el('div', { class: 'dk-chip dk-chip--wrong' }, el('span', { class: 'dk-chip__name' }, term.field),
        el('span', { class: 'dk-chip__value' }, term.values.map((value) => value.text).join(', ') || '…'), remove(say('Remove :name', { name: term.field })));
    }
    const state = wayOf(term.values.length ? term : { ...term, values: [{ text: '' }] }, filter.type);
    const value = el('button', { type: 'button', class: 'dk-chip__value', 'aria-haspopup': 'dialog', onclick: (event) => openFacet(filter.name, event.currentTarget) }, valueLabel(filter, state.value) || 'choose');
    return el('div', { class: 'dk-chip' },
      el('span', { class: 'dk-chip__name', icon: glyphs[filter.type] }, filter.label),
      el('button', { type: 'button', class: 'dk-chip__way', 'aria-haspopup': 'dialog', onclick: (event) => openWays(piece, filter, state, event.currentTarget) }, wayLabel(filter, term, state)),
      ['any', 'none'].includes(state.way) ? null : value,
      remove(say('Remove :name', { name: filter.label })));
  }

  function openWays(piece, filter, state, anchor) {
    const choose = (way) => {
      closePop();
      if (way === state.way) return;
      if (['is', 'not'].includes(way) && ['is', 'not'].includes(state.way) && filter.type !== 'text') {
        splice(piece, way === 'not' ? `-${piece.text}` : piece.text.slice(1));
      } else if (way !== 'any' && way !== 'none' && state.value === '') {
        openFacet(filter.name, part('filters'), way);
      } else splice(piece, ruleText({ field: filter.name, ...changeWay(state, way, filter.type) }));
    };
    openPop(anchor, [el('div', { class: 'dk-pop__list' }, operators[filter.type].map(([way, label]) => el('button', {
      type: 'button', class: 'dk-option dk-option--pick', role: 'radio', 'aria-checked': String(way === state.way), onclick: () => choose(way),
    }, el('span', {}, label), el('i', { class: 'dk-option__tick', icon: 'check' }))))], { label: say('How to compare') });
    (pop.node.querySelector('[aria-checked="true"]') || pop.node.querySelector('button')).focus();
  }

  function paintChips(force = false) {
    const box = part('chips');
    const text = input().value;
    const pieces = piecesOf(text).filter((piece) => piece.kind !== 'word');
    const pinned = schema.filters.filter((filter) => filter.pinned && !pieces.some((piece) => piece.term?.field === filter.name));
    const isShown = isText || ((pieces.length > 0 || pinned.length > 0) && store.get('desk-rules') !== 'hidden');

    if (document.activeElement !== search()) settle();
    part('rules').hidden = !isShown;
    part('rules').classList.toggle('is-text', isText);
    part('reset').hidden = text === '';
    part('text').setAttribute('aria-pressed', String(isText));
    const count = part('filter-count');
    count.hidden = pieces.length === 0;
    count.textContent = pieces.length;
    part('filters').classList.toggle('is-on', pieces.length > 0);

    if (!force && paintedText === text && box.childNodes.length) return;
    paintedText = text;
    box.replaceChildren(
      ...pieces.map(chipOf),
      ...pinned.map((filter) => el('button', { type: 'button', class: 'dk-chip dk-chip--empty', onclick: (event) => openFacet(filter.name, event.currentTarget) }, el('span', { class: 'dk-chip__name', icon: glyphs[filter.type] }, filter.label))),
      el('button', { type: 'button', class: 'dk-round', 'aria-label': say('Add a filter'), title: say('Add a filter'), icon: 'plus', onclick: (event) => openFilters(event.currentTarget) }),
    );
  }

  function openFilters(anchor) {
    const list = el('div', { class: 'dk-pop__list' });
    const item = (icon, label, run) => el('button', { type: 'button', class: 'dk-option', onclick: run }, el('i', { icon }).firstChild, el('span', {}, label));
    const ordered = [...schema.filters].sort((a, b) => Number(b.pinned) - Number(a.pinned));
    const paint = (typed = '') => {
      const found = ordered.filter((filter) => filter.label.toLowerCase().includes(typed.trim().toLowerCase()));
      list.replaceChildren(...found.map((filter) => item(glyphs[filter.type], filter.label, () => openFacet(filter.name, anchor))),
        found.length ? '' : el('p', { class: 'dk-pop__note' }, say('Nothing found')));
    };
    const isHidden = store.get('desk-rules') === 'hidden';
    const hasRules = piecesOf(input().value).some((piece) => piece.kind !== 'word');
    paint();
    openPop(anchor, [
      el('div', { class: 'dk-pop__search' }, field({
        placeholder: say('Filter by'), 'aria-label': say('Find a filter'), oninput: (event) => paint(event.target.value),
        onkeydown: (event) => { if (event.key === 'Enter') { event.preventDefault(); list.querySelector('button')?.click(); } },
      }, { icon: 'search' })),
      list,
      el('div', { class: 'dk-pop__list dk-pop__more' },
        item('sliders', say('Advanced filter'), () => { closePop(); openBuilder(); }),
        item('code', say('Write it as text'), () => { closePop(); setText(true); }),
        hasRules ? item(isHidden ? 'eye' : 'eye-off', isHidden ? say('Show the filter row') : say('Hide the filter row'), () => { closePop(); store.set('desk-rules', isHidden ? 'shown' : 'hidden'); isText = false; paintChips(); }) : null,
        part('save') ? item('bookmark', say('Save as view'), () => { closePop(); part('save').click(); }) : null),
    ], { label: say('Filter'), width: 260 });
    pop.node.querySelector('input').focus();
  }

  function setText(on) {
    isText = on;
    paintChips();
    paintFilter();
    if (on) input().focus();
  }

  const glyphs = { select: 'status', relation: 'link', date: 'calendar', number: 'hash', text: 'text', meaning: 'idea' };

  /* Popovers */

  let pop = null;

  function closePop() {
    if (!pop) return;
    pop.node.remove();
    pop.anchor?.classList?.remove('is-open');
    pop.abort?.abort();
    const { back } = pop;
    pop = null;
    return back;
  }

  function openPop(anchor, children, { label, kind = 'menu', back = anchor, width = 0 } = {}) {
    closePop();
    const node = el('div', { class: 'dk-pop', role: 'dialog', 'aria-label': label }, children);
    if (width) node.style.width = `${width}px`;
    (topDialog() || document.body).append(node);
    anchor.classList.add('is-open');
    pop = { node, anchor, kind, back, box: anchor.getBoundingClientRect(), abort: new AbortController() };
    placePop();
    return pop;
  }

  function placePop() {
    const { node, box } = pop;
    const height = node.offsetHeight;
    const below = innerHeight - box.bottom - 12;
    const top = height <= below || below > box.top ? box.bottom + 4 : box.top - height - 4;
    node.style.top = `${Math.max(8, Math.min(top, innerHeight - height - 8))}px`;
    const isStart = isMirrored ? box.right - node.offsetWidth < 8 : box.left + node.offsetWidth <= innerWidth - 8;
    const left = isStart ? box.left : box.right - node.offsetWidth;
    node.style.left = `${Math.max(8, Math.min(left, innerWidth - node.offsetWidth - 8))}px`;
  }

  function followPop() {
    if (!pop?.anchor.isConnected) return;
    pop.box = pop.anchor.getBoundingClientRect();
    placePop();
  }

  document.addEventListener('transitionend', (event) => { if (pop?.kind === 'suggest' && event.target === pop.anchor) followPop(); });
  addEventListener('resize', followPop);
  document.addEventListener('scroll', (event) => { if (pop && event.target.contains?.(pop.anchor)) followPop(); }, true);

  let hadPop = false;
  document.addEventListener('pointerdown', (event) => {
    hadPop = pop !== null;
    if (pop && !pop.node.contains(event.target) && !pop.anchor.contains(event.target)) closePop();
  }, true);

  /* Modals */

  function openModal({ title, text = '', icon = '', size = 'sm', isAlert = false, body, extra = null, submit = null, dismiss = say('Cancel'), guard = null, onsubmit = () => {}, onclose = () => {} }) {
    const intro = text ? el('div', { class: 'dk-dialog__intro' }, el('p', {}, text)) : null;
    const content = el('div', { class: 'dk-dialog__body' }, body);
    const close = async () => { if (!guard || await guard()) dialog.close(''); };
    const handle = isAlert ? null : el('div', { class: 'dk-dialog__handle', 'aria-hidden': 'true' });
    const dialog = el('dialog', { class: `dk-dialog dk-dialog--${size}`, role: isAlert ? 'alertdialog' : null, 'aria-label': title, tabindex: '-1' }, handle,
      el('form', { method: 'dialog', novalidate: true, onsubmit: (event) => { event.preventDefault(); const answer = onsubmit(); if (answer !== false) dialog.close(answer ?? 'yes'); } },
        el('div', { class: 'dk-dialog__card' },
          el('div', { class: 'dk-dialog__head' },
            el('div', {}, el('h2', {}, icon ? el('i', { class: 'dk-dialog__icon', icon }) : null, title), intro),
            submit ? null : el('button', { type: 'button', class: 'dk-dialog__close', icon: 'close', 'aria-label': say('Close'), onclick: close })),
          content, extra),
        submit ? el('div', { class: 'dk-dialog__foot' }, el('button', { type: 'button', class: 'dk-button dk-button--quiet', onclick: close }, dismiss), submit) : null));

    content.addEventListener('scroll', () => {
      if (!intro) return;
      const isDown = content.scrollTop > 8;
      if (!isDown) intro.classList.remove('is-condensed');
      else if (content.scrollHeight - content.clientHeight - intro.offsetHeight > 16) intro.classList.add('is-condensed');
    });

    const isOutside = (event) => {
      const box = dialog.getBoundingClientRect();
      return event.target === dialog && (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom);
    };
    let isPressed = false;
    dialog.addEventListener('pointerdown', (event) => { isPressed = !isAlert && !hadPop && isOutside(event); });
    dialog.addEventListener('click', (event) => { if (isPressed && isOutside(event)) close(); });
    handle?.addEventListener('pointerdown', (event) => swipe(event, dialog, handle, close));

    if (guard) {
      dialog.addEventListener('cancel', (event) => { if (event.target === dialog) { event.preventDefault(); close(); } });
      dialog.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !pop) { event.preventDefault(); close(); } });
    }

    let isDone = false;
    const finish = async () => {
      if (isDone) return;
      isDone = true;
      closePop();
      onclose(dialog.returnValue);
      await Promise.race([Promise.allSettled(dialog.getAnimations().map((animation) => animation.finished)), new Promise((resolve) => setTimeout(resolve, 600))]);
      dialog.remove();
    };
    dialog.close = (answer) => {
      if (dialog.open) HTMLDialogElement.prototype.close.call(dialog, answer);
      finish();
    };
    dialog.addEventListener('close', finish);
    document.body.append(dialog);
    dialog.showModal();
    (body.querySelector('[autofocus]') || dialog).focus();
    return dialog;
  }

  function swipe(event, dialog, handle, close) {
    const from = event.clientY;
    const move = (moved) => { dialog.style.transform = `translateY(${Math.max(0, moved.clientY - from)}px)`; };
    const drop = (dropped) => {
      handle.removeEventListener('pointermove', move);
      dialog.classList.remove('is-swiped');
      dialog.style.transform = '';
      if (dropped.type === 'pointerup' && dropped.clientY - from > dialog.offsetHeight / 4) close();
    };
    handle.setPointerCapture(event.pointerId);
    dialog.classList.add('is-swiped');
    handle.addEventListener('pointermove', move);
    handle.addEventListener('pointerup', drop, { once: true });
    handle.addEventListener('pointercancel', drop, { once: true });
  }

  /* Filter forms, for the grid and for one rule of the filter builder */

  function openFacet(name, anchor, way = null) {
    openForm({
      filter: filters.get(name),
      way,
      term: () => conditionsOf(input().value, name)[0],
      context: () => input().value,
      write: (text) => {
        const not = text.startsWith('-');
        setCondition(name, text === '' ? '' : text.slice(name.length + (not ? 2 : 1)), not);
      },
    }, anchor);
  }

  const firstWay = { select: 'is', relation: 'is', date: '=', number: 'between', text: 'has', meaning: 'has' };

  function openForm(source, anchor) {
    const { filter } = source;
    const term = source.term();
    const form = {
      ...source,
      state: { way: firstWay[filter.type], value: '', values: [], ...(term ? wayOf(term, filter.type) : {}), ...(source.way ? { way: source.way } : {}) },
      put(change) {
        form.state = { ...form.state, ...change };
        source.write(ruleText({ field: filter.name, ...form.state }), form.state);
        paint();
      },
    };
    const isEmpty = () => ['any', 'none'].includes(form.state.way);
    const { nodes, side, ready, paint: paintBody, width } = { select: optionsForm, relation: optionsForm, date: dateForm, number: numberForm, text: textForm, meaning: textForm }[filter.type](form);
    const clear = el('button', { type: 'button', class: 'dk-text-button dk-text-button--quiet', onclick: () => form.put({ way: firstWay[filter.type], value: '', values: [] }) }, say('Clear'));
    const presence = (filter.type === 'meaning' ? [] : [['any', say('Has a value')], ['none', say('Is empty')]]).map(([way, label]) => el('button', {
      type: 'button', class: 'dk-pill', 'data-way': way, onclick: () => form.put({ way: form.state.way === way ? firstWay[filter.type] : way, value: '', values: [] }),
    }, label));
    const paint = () => {
      paintBody();
      presence.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.way === form.state.way)));
      clear.hidden = !isEmpty() && form.state.value === '' && !form.state.values.length;
    };

    openPop(anchor, [
      el('div', { class: 'dk-form__head' }, el('i', { icon: glyphs[filter.type] }).firstChild, el('strong', {}, filter.label), side || null),
      ...nodes,
      el('div', { class: 'dk-form__foot' }, presence, clear),
    ], { label: filter.label, kind: 'form', width: Math.min(width || 300, innerWidth - 16) });
    paint();
    ready?.();
    placePop();
    (pop.node.querySelector('[data-first]:not([hidden])') || pop.node.querySelector('button')).focus();
  }

  function segments(label, items, pick) {
    const node = el('div', { class: 'dk-segments', role: 'group', 'aria-label': label }, items.map(([key, name]) => el('button', { type: 'button', 'data-key': key, onclick: () => pick(key) }, name)));
    node.show = (now) => [...node.children].forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.key === now)));
    return node;
  }

  const field = (props, { icon = null, before = null } = {}) => el('label', { class: 'dk-input' },
    icon ? el('i', { icon }).firstChild : null, before ? el('span', {}, before) : null, el('input', { type: 'text', autocomplete: 'off', ...props }));

  function optionsForm(form) {
    const { filter } = form;
    const list = el('div', { class: 'dk-pop__list dk-form__list dk-pop__list--short' }, el('p', { class: 'dk-pop__note' }, say('Loading…')));
    const side = segments(say('How to compare'), [['is', say('Is')], ['not', say('Is not')]], (way) => form.put({ way }));
    let choices = null;
    let typed = '';
    let turn = 0;
    let timer;

    const toggle = (value) => {
      const { way, values } = form.state;
      const next = values.includes(value) ? values.filter((other) => other !== value) : [...values, value];
      form.put({ way: way === 'not' ? 'not' : 'is', value: next.join(', '), values: next });
    };
    const paint = () => {
      side.show(['is', 'not'].includes(form.state.way) ? form.state.way : '');
      if (!choices) return;
      const focused = document.activeElement?.dataset?.value;
      const missing = typed ? [] : form.state.values.filter((value) => !choices.some((choice) => choice.value === value)).map((value) => ({ value, label: value }));
      const shown = [...missing, ...choices];
      const top = list.scrollTop;
      const most = Math.max(1, ...shown.map((choice) => choice.count || 0));
      list.replaceChildren(
        ...shown.map((choice) => el('button', {
          type: 'button', class: `dk-option${choice.count === 0 ? ' is-none' : ''}`, role: 'checkbox',
          'data-value': choice.value, 'aria-checked': String(form.state.values.includes(choice.value)), onclick: () => toggle(choice.value),
        },
        el('i', { class: 'dk-option__box', icon: 'check' }),
        choice.color ? el('span', {}, el('i', { class: `dk-badge dk-badge--${choice.color}`, icon: choice.icon }, choice.label)) : el('span', {}, choice.label),
        choice.count == null ? null : el('i', { class: 'dk-meter' }, el('i', { style: `width:${(choice.count / most) * 100}%` })),
        choice.count == null ? null : el('small', {}, number.format(choice.count)))),
        shown.length ? '' : el('p', { class: 'dk-pop__note' }, say('Nothing found for ":text"', { text: typed })),
      );
      if (focused != null) list.querySelector(`[data-value="${CSS.escape(focused)}"]`)?.focus({ preventScroll: true });
      list.scrollTop = top;
    };
    const fetchChoices = async () => {
      const mine = ++turn;
      const { abort } = pop;
      try {
        const data = await load('options', { name: filter.name, filter: form.context(), search: typed }, abort.signal);
        if (mine !== turn || abort.signal.aborted) return;
        const isFirst = choices === null;
        choices = data.options;
        if (isFirst && filter.type === 'select' && choices.length > 7) finder.hidden = false;
        paint();
        placePop();
        if (isFirst && finder.hidden) list.querySelector('button')?.focus();
      } catch (error) {
        if (error.name !== 'AbortError') list.replaceChildren(el('p', { class: 'dk-pop__note' }, say('The options could not be loaded.')));
      }
    };
    const finder = el('div', { class: 'dk-form__row', hidden: filter.type === 'select' }, field({
      'data-first': '', placeholder: say('Search :names', { names: inside(filter.label) }), 'aria-label': say('Search :names', { names: inside(filter.label) }),
      oninput: (event) => { typed = event.target.value.trim(); clearTimeout(timer); timer = setTimeout(fetchChoices, 160); },
    }, { icon: 'search' }));

    return { nodes: [finder, list], side, paint, ready: fetchChoices };
  }

  /** A field of a filter form waits for Enter, or for its button, before the grid is asked for rows. */
  function onEnter(apply) {
    const button = el('button', { type: 'button', class: 'dk-go', hidden: true, 'aria-label': say('Apply'), title: say('Apply'), onclick: apply }, el('kbd', {}, '↵'));
    const onkeydown = (event) => {
      if (event.key !== 'Enter') return;
      event.preventDefault();
      event.stopPropagation();
      apply();
      const back = closePop();
      if (back?.isConnected) back.focus();
    };
    return { button, props: { enterkeyhint: 'done', onkeydown, oninput: () => { button.hidden = false; } } };
  }

  const placeholderOf = (type) => (type === 'meaning' ? say('Say what it is about') : say('Type a word or a phrase'));

  function textForm(form) {
    const go = onEnter(() => form.put({ way: ['any', 'none'].includes(form.state.way) ? 'has' : form.state.way, value: box.value }));
    const text = field({ 'data-first': '', 'aria-label': form.filter.label, placeholder: placeholderOf(form.filter.type), value: form.state.value, ...go.props }, { icon: 'search' });
    const box = text.querySelector('input');
    text.append(go.button);
    const ways = operators[form.filter.type].filter(([way]) => !['any', 'none'].includes(way)).map(([way, label]) => el('button', {
      type: 'button', class: 'dk-option', role: 'radio', 'data-way': way, onclick: () => form.put({ way, value: box.value }),
    }, el('span', {}, words(label)), el('i', { class: 'dk-option__tick', icon: 'check' })));
    const paint = () => {
      ways.forEach((button) => button.setAttribute('aria-checked', String(button.dataset.way === form.state.way)));
      if (document.activeElement !== box) box.value = form.state.value;
      go.button.hidden = true;
    };
    return { nodes: [el('div', { class: 'dk-form__row' }, text), el('div', { class: 'dk-pop__list dk-form__list' }, ways)], paint };
  }

  function numberForm(form) {
    const modes = [['between', say('Between')], ['=', say('Exactly')], ['>', say('Above')], ['<', say('Below')]];
    const isNot = form.state.way === 'not';
    const first = form.state.value.split('..');
    let mode = { '>=': 'between', '<=': 'between', not: first.length > 1 ? 'between' : '=', any: 'between', none: 'between' }[form.state.way] || form.state.way;
    const apply = () => {
      const from = least.querySelector('input').value.trim();
      const to = most.querySelector('input').value.trim();
      const value = mode === 'between' ? (from || to ? `${from}..${to}` : '') : from;
      form.put({ way: isNot && ['between', '='].includes(mode) ? 'not' : mode, value, values: [] });
    };
    const go = onEnter(apply);
    const box = (label, value, isFirst) => field({
      type: 'number', step: 'any', value, placeholder: label, 'aria-label': label, 'data-first': isFirst ? '' : null,
      ...go.props,
    }, { before: form.filter.prefix });
    const least = box(say('From'), form.state.way === '<=' ? '' : first[0], true);
    const most = box(say('To'), form.state.way === '<=' ? first[0] : first[1] || '');
    const dash = el('span', { class: 'dk-form__dash' }, '–');
    const pick = segments(say('How to compare'), modes, (way) => { mode = way; apply(); least.querySelector('input').focus(); });
    const paint = () => {
      pick.show(mode);
      most.hidden = dash.hidden = mode !== 'between';
      least.querySelector('input').placeholder = mode === 'between' ? say('From') : say('Number');
      if (form.state.value === '' && !pop?.node.contains(document.activeElement?.closest('.dk-input'))) [least, most].forEach((part) => { part.querySelector('input').value = ''; });
      go.button.hidden = true;
    };
    return { nodes: [pick, el('div', { class: 'dk-form__row dk-form__row--pair' }, least, dash, most, go.button)], paint, width: 330 };
  }

  /* Calendar */

  const dayText = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
  const dayOf = (text) => {
    const [, year, month, day] = /^(\d{4})-(\d{2})-(\d{2})$/.exec(text) || [];
    const date = new Date(Number(year), Number(month) - 1, Number(day));
    return year && dayText(date) === text ? date : null;
  };
  const firstDay = (() => {
    try {
      const locale = new Intl.Locale(navigator.language.split('-')[0] === language.split('-')[0] ? navigator.language : language);
      return (locale.getWeekInfo?.() || locale.weekInfo).firstDay % 7;
    } catch { return 1; }
  })();

  const dayName = (date) => (language === 'en' ? dateWords(date, { weekday: 'short' }).slice(0, 2) : dateWords(date, { weekday: 'narrow' }));

  /** The days of a month. The caller owns the month and says which days are chosen. */
  function monthView({ month, range, choose, first = firstDay }) {
    const today = dayText(new Date());
    const title = el('strong', { 'aria-live': 'polite' });
    const days = el('div', { class: 'dk-days' });
    const names = Array.from({ length: 7 }, (_, index) => el('span', {}, dayName(new Date(2023, 0, 1 + ((first + index) % 7)))));

    const paint = () => {
      title.textContent = dateWords(month, { month: 'long', year: 'numeric' });
      const offset = (month.getDay() - first + 7) % 7;
      const [start, end] = range();
      const shown = dayText(month).slice(0, 7);
      const stop = start.startsWith(shown) ? start : today.startsWith(shown) ? today : dayText(month);
      const focused = document.activeElement?.dataset?.day;
      days.replaceChildren(...names, ...Array.from({ length: 42 }, (_, index) => {
        const date = new Date(month.getFullYear(), month.getMonth(), 1 - offset + index);
        const text = dayText(date);
        const isEnd = text === start || text === end;
        const isIn = start && end && text > start && text < end;
        return el('button', {
          type: 'button', 'data-day': text, 'aria-label': dateWords(date, { dateStyle: 'long' }), 'aria-pressed': String(isEnd), tabindex: text === stop ? '0' : '-1',
          class: [date.getMonth() !== month.getMonth() && 'is-other', text === today && 'is-today', isIn && 'is-in', isEnd && start !== end && start && end && (text === start ? 'is-start' : 'is-end')].filter(Boolean).join(' '),
        }, date.getDate());
      }));
      if (focused) days.querySelector(`[data-day="${focused}"]`)?.focus();
    };
    const step = (months) => { month.setMonth(month.getMonth() + months); paint(); };

    days.addEventListener('click', (event) => { if (event.target.dataset.day) choose(event.target.dataset.day); });
    days.addEventListener('keydown', (event) => {
      const move = { ArrowLeft: isMirrored ? 1 : -1, ArrowRight: isMirrored ? -1 : 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
      const date = dayOf(event.target.dataset.day || '');
      if (!move || !date) return;
      event.preventDefault();
      event.stopPropagation();
      date.setDate(date.getDate() + move);
      if (date.getMonth() !== month.getMonth() || date.getFullYear() !== month.getFullYear()) {
        month.setFullYear(date.getFullYear(), date.getMonth(), 1);
        paint();
      }
      days.querySelector(`[data-day="${dayText(date)}"]`).focus();
    });

    const head = el('div', { class: 'dk-date__month' },
      el('button', { type: 'button', class: 'dk-round', 'aria-label': say('Previous month'), icon: 'left', onclick: () => step(-1) }), title,
      el('button', { type: 'button', class: 'dk-round', 'aria-label': say('Next month'), icon: 'right', onclick: () => step(1) }));
    return { head, days, paint };
  }

  function dateForm(form) {
    const isSingle = /^[<>]/.test(form.state.way);
    let from = '';
    let to = '';
    let isPicking = false;
    let hovered = '';
    const read = () => {
      const ends = form.state.value.split('..');
      [from, to] = [ends[0], ends.length > 1 ? ends[1] : ends[0]].map((text) => (dayOf(text) ? text : ''));
    };
    read();
    const month = dayOf(from || to) || new Date(/^\d{4}-\d{2}$/.test(form.state.value) ? `${form.state.value}-01T00:00` : Date.now());
    month.setDate(1);

    const apply = () => {
      const value = isSingle ? from : from && from === to ? from : from || to ? `${from}..${to}` : '';
      form.put({ way: ['any', 'none'].includes(form.state.way) ? '=' : form.state.way, value, values: [] });
    };
    const choose = (day) => {
      if (isSingle || !isPicking) {
        [from, to] = [day, day];
        isPicking = !isSingle;
      } else {
        [from, to] = [from, day].sort();
        isPicking = false;
      }
      hovered = '';
      apply();
    };
    const calendar = monthView({
      month,
      range: () => (isPicking && hovered ? [from, hovered].sort() : [from, to]),
      choose,
    });
    const { days, paint: paintDays } = calendar;
    days.addEventListener('pointerover', (event) => {
      if (!isPicking || !event.target.dataset.day || event.target.dataset.day === hovered) return;
      hovered = event.target.dataset.day;
      const [start, end] = [from, hovered].sort();
      days.querySelectorAll('[data-day]').forEach((button) => button.classList.toggle('is-in', button.dataset.day > start && button.dataset.day < end));
    });
    const typed = (label, set) => field({
      placeholder: 'YYYY-MM-DD', 'aria-label': label, maxlength: '10', inputmode: 'numeric',
      oninput: (event) => {
        const text = event.target.value.trim();
        if (text !== '' && !dayOf(text)) return;
        set(text);
        isPicking = false;
        if (text) month.setFullYear(dayOf(text).getFullYear(), dayOf(text).getMonth(), 1);
        apply();
      },
    }, { before: label });
    const start = typed(isSingle ? say('Date') : say('From'), (text) => { from = text; if (isSingle) to = text; });
    const end = isSingle ? null : typed(say('To'), (text) => { to = text; });
    const presets = form.filter.periods.map((period) => el('button', {
      type: 'button', class: 'dk-option', role: 'radio', 'data-period': period,
      onclick: () => {
        isPicking = false;
        month.setFullYear(new Date().getFullYear(), new Date().getMonth(), 1);
        form.put({ way: ['any', 'none'].includes(form.state.way) ? '=' : form.state.way, value: form.state.value === period ? '' : period, values: [] });
      },
    }, el('span', {}, nameOf(form.filter, period))));
    const paint = () => {
      if (!isPicking) read();
      presets.forEach((button) => button.setAttribute('aria-checked', String(button.dataset.period === form.state.value)));
      [[start, from], [end, to]].forEach(([part, text]) => {
        const box = part?.querySelector('input');
        if (box && document.activeElement !== box) box.value = text;
      });
      paintDays();
    };

    return {
      nodes: [el('div', { class: 'dk-dates' },
        el('div', { class: 'dk-date__periods' }, presets),
        el('div', { class: 'dk-date__calendar' },
          el('div', { class: 'dk-form__pair' }, start, end),
          calendar.head, days))],
      paint,
      width: 476,
    };
  }

  function textValue(way, typed) {
    if (way === 'is') return `=${quote(typed)}`;
    if (way === 'starts' && !/[\s,()"]/.test(typed)) return `${typed}*`;
    if (way === 'ends' && !/[\s,()"]/.test(typed)) return `*${typed}`;
    return quote(typed);
  }

  const words = (name) => name.charAt(0).toUpperCase() + name.slice(1).replaceAll('-', ' ');

  /* Suggestions while typing */

  let suggestTurn = 0;
  let suggestTimer;

  function termAtCaret() {
    const field = editor();
    const caret = field.selectionStart;
    return readFilter(field.value).find((term) => ['word', 'condition'].includes(term.kind) && term.start <= caret && caret <= term.end) || null;
  }

  async function suggest() {
    const field = editor();
    const turn = ++suggestTurn;
    if (document.activeElement !== field || field.selectionStart !== field.selectionEnd) return;
    const term = termAtCaret();
    let items = [];
    const typedText = field.value.trim();
    const isAsked = isQuestion(typedText);
    const about = field === search() && meaning() && typedText.length > 2 && !/["():]/.test(typedText) ? {
      group: say('Find by meaning'), icon: 'idea', label: typedText, hint: isAsked && !schema.askable ? 'Enter' : '', pick: () => findAbout(typedText),
    } : null;
    const question = field === search() && schema.askable && isPlain(typedText) ? {
      group: say('Ask in your own words'), icon: 'spark', label: typedText, hint: isAsked ? 'Enter' : '', pick: () => askFor(typedText),
    } : null;

    if ((question || about) && isAsked) {
      items = [question, about].filter(Boolean);
      items.push({ group: say('Or'), icon: 'search', label: say('Search for these words'), pick: () => { closeSuggest(); applySearch(typedText); remember(); } });
    } else if (term?.kind === 'condition') {
      const filter = filters.get(term.field);
      if (!filter) return closeSuggest();
      const last = term.values.at(-1);
      const typing = field.value[term.end - 1] === ',' ? '' : last?.text || '';
      items = await suggestValues(filter, term, typing).catch(() => []);
      if (turn !== suggestTurn || document.activeElement !== field) return;
    } else {
      const typed = (term?.text || '').toLowerCase();
      if (term && field.value[term.start + (term.not ? 1 : 0)] === '"') return closeSuggest();
      items = schema.filters
        .filter((filter) => filter.name.includes(typed) || filter.label.toLowerCase().includes(typed))
        .slice(0, 8)
        .map((filter) => ({
          group: say('Filter by'), icon: glyphs[filter.type], label: filter.label, hint: hints[filter.type], pick: () => replaceTerm(term, `${term?.not ? '-' : ''}${filter.name}:`, true),
        }));
      if (typed.length > 1) {
        items.push(...schema.filters.filter((filter) => filter.type === 'text').slice(0, 3).map((filter) => ({
          group: say('Search only in'), icon: 'search', label: say(':field contains ":text"', { field: filter.label, text: term.text }), pick: () => replaceTerm(term, `${term.not ? '-' : ''}${filter.name}:${quote(term.text)}`, false),
        })));
      } else if (field.value === '') {
        items.unshift(...recent().filter((text) => text !== input().value).slice(0, 3).map((text) => ({
          group: say('Recent'), icon: 'clock', label: text, pick: () => { draft = null; commit(text); settle(); closeSuggest(); field.blur(); },
        })));
      }
    }

    if (!isAsked) items.unshift(...[question, about].filter(Boolean));
    if (!items.length) return closeSuggest();
    showSuggest(items);
  }

  const hints = { select: 'options', relation: 'names', date: 'today, 2026-12', number: '>100, 10..50', text: 'words, start*', meaning: '"…"' };

  const recentKey = () => `desk-recent:${schema.key}`;

  function recent() {
    try { return JSON.parse(store.get(recentKey()) || '[]').filter((text) => typeof text === 'string'); } catch { return []; }
  }

  function remember() {
    const text = input().value.trim();
    if (wordsOf(text).length > 1) store.set(recentKey(), JSON.stringify([text, ...recent().filter((other) => other !== text)].slice(0, 5)));
  }

  async function suggestValues(filter, term, typing) {
    const put = (value, more = false) => () => {
      const last = term.values.at(-1);
      const kept = editor().value[term.end - 1] === ',' || !last ? editor().value.slice(term.start, term.end) : editor().value.slice(term.start, last.start);
      replaceTerm(term, kept + value, more);
    };
    if (filter.type === 'date') {
      return filter.periods.filter((period) => (period.includes(typing) || nameOf(filter, period).toLowerCase().includes(typing.toLowerCase())) && period !== typing).map((period) => ({ group: filter.label, icon: 'calendar', label: nameOf(filter, period), pick: put(period) }));
    }
    if (['number', 'text', 'meaning'].includes(filter.type)) return [];
    const data = await load('options', { name: filter.name, filter: input().value, search: typing });
    const token = (choice) => (filter.type === 'select' ? choice.value : quote(choice.value));
    return data.options.slice(0, 8)
      .filter((choice) => !(data.options.length === 1 && choice.value === typing))
      .map((choice) => ({ group: filter.label, badge: choice, icon: glyphs[filter.type], label: choice.label, count: choice.count, pick: put(token(choice)) }));
  }

  function replaceTerm(term, text, more) {
    const value = editor().value;
    const caret = editor().selectionStart;
    const start = term ? term.start : caret;
    const end = term ? term.end : caret;
    const space = more ? '' : ' ';
    const after = value.slice(end).replace(/^ /, more ? ' ' : '');
    const next = value.slice(0, start) + text + space + after;
    const field = editor();
    field.value = next;
    if (field === search()) {
      draft = next;
      if (more) settle();
      else applySearch(next);
    } else if (more) {
      isWriting = true;
      paintFilter();
    } else {
      isWriting = false;
      commit(next);
    }
    field.focus();
    field.setSelectionRange(start + text.length + space.length, start + text.length + space.length);
    if (more) return suggest();
    closeSuggest();
  }

  function showSuggest(items) {
    const list = el('div', { class: 'dk-pop__list', role: 'listbox' }, items.flatMap((item, index) => [
      item.group && item.group !== items[index - 1]?.group ? el('p', { class: 'dk-pop__title' }, item.group) : null,
      el('button', {
        type: 'button', class: 'dk-option', role: 'option', id: `suggest-${index}`, tabindex: '-1',
        onpointerdown: (event) => { event.preventDefault(); item.pick(); },
      }, item.badge?.color ? null : el('i', { icon: item.icon }).firstChild,
      el('span', {}, item.badge?.color ? el('i', { class: `dk-badge dk-badge--${item.badge.color}`, icon: item.badge.icon }, item.label) : item.label),
      item.hint ? el('small', {}, item.hint) : null, item.count == null ? null : el('small', {}, number.format(item.count))),
    ]).filter(Boolean));
    const keys = el('div', { class: 'dk-pop__keys' }, el('span', {}, el('kbd', {}, '↑'), el('kbd', {}, '↓'), say('move')), items[0].hint === 'Enter' ? null : el('span', {}, el('kbd', {}, 'Enter'), say('search')), el('span', {}, el('kbd', {}, 'Esc'), say('close')));
    const box = editor().closest('[data-dk-box]');
    openPop(box, [list, keys], { label: say('Suggestions'), kind: 'suggest', back: editor(), width: Math.min(innerWidth - 16, Math.max(340, Math.min(440, box.offsetWidth))) });
    pop.items = items;
    pop.active = -1;
    editor().setAttribute('aria-expanded', 'true');
  }

  function closeSuggest() {
    clearTimeout(suggestTimer);
    suggestTurn += 1;
    if (pop?.kind === 'suggest') closePop();
    [input(), search()].forEach((field) => {
      field.setAttribute('aria-expanded', 'false');
      field.removeAttribute('aria-activedescendant');
    });
  }

  function moveSuggest(step) {
    const options = [...pop.node.querySelectorAll('.dk-option')];
    options[pop.active]?.classList.remove('is-active');
    pop.active = (pop.active + step + options.length + (pop.active < 0 && step < 0 ? 1 : 0)) % options.length;
    options[pop.active].classList.add('is-active');
    options[pop.active].scrollIntoView({ block: 'nearest' });
    editor().setAttribute('aria-activedescendant', options[pop.active].id);
  }

  /* Selecting rows and running actions */

  function clearSelection() {
    selected.clear();
    everything = false;
  }

  function paintSelection() {
    const page = rows();
    page.forEach((row) => {
      const on = everything || selected.has(row.dataset.key);
      row.classList.toggle('is-selected', on);
      row.classList.toggle('is-focused', row.dataset.key === focusedKey);
      const box = row.querySelector('[data-dk-select]');
      if (box) box.checked = on;
    });

    const chosen = page.filter((row) => everything || selected.has(row.dataset.key)).length;
    const all = part('all');
    if (all) {
      all.checked = page.length > 0 && chosen === page.length;
      all.indeterminate = chosen > 0 && chosen < page.length;
    }

    const count = everything ? total() : selected.size;
    part('selection').hidden = !everything && selected.size === 0;
    part('selected').textContent = everything && count == null ? say('All rows that match') : say(':count selected', { count: number.format(count || 0) });
    const more = part('everything');
    const full = total();
    more.hidden = everything || chosen !== page.length || (full != null && full <= selected.size);
    more.textContent = full == null ? say('Select every row that matches') : say('Select all :count', { count: number.format(full) });
  }

  function ask({ title, text, button, icon = '', danger = false, field = null, attributes = {} }) {
    return new Promise((resolve) => {
      const submit = el('button', { type: 'submit', class: `dk-button dk-button--main${danger ? ' dk-button--danger' : ''}` }, button);
      if (!field) return void openModal({ title, isAlert: true, body: el('p', {}, text), submit, onclose: resolve });

      const error = el('p', { class: 'dk-field__error', id: 'desk-field-error', hidden: true }, say(':field is required.', { field }));
      const typed = el('input', {
        type: 'text', maxlength: '60', autocomplete: 'off', autofocus: true, 'aria-describedby': 'desk-field-error', ...attributes,
        oninput: () => { error.hidden = true; typed.removeAttribute('aria-invalid'); },
      });
      openModal({
        title, text, icon, submit, size: 'lg', onclose: resolve,
        body: el('div', { class: 'dk-field' }, el('label', {}, el('span', {}, field), typed), error),
        onsubmit: () => {
          const value = typed.value.trim();
          if (value && typed.checkValidity()) return value;
          error.textContent = value || typed.validity.badInput ? typed.validationMessage : say(':field is required.', { field });
          error.hidden = false;
          typed.setAttribute('aria-invalid', 'true');
          typed.focus();
          return false;
        },
      });
    });
  }

  /* Forms on top of the grid. The address of the link stays a page, for a new tab or a shared link. */

  let savedKey = null;
  let isOpening = false;

  async function openRecord(url) {
    if (isOpening) return;
    isOpening = true;
    const loadForm = async () => {
      const response = await fetch(`${url}?modal=1`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      if (!response.ok) throw new Error(`Request failed: ${response.status}`);
      return response.json();
    };

    try {
      const data = await loadForm();
      const isNew = data.schema.record === '';
      const body = el('div', { class: 'dk-modal' });
      const again = isNew && data.again !== false ? el('button', { type: 'button', class: 'dk-button', 'data-dk-submit': 'again' }, el('span', { class: 'dk-dialog__more' }, say('Create and add another')), el('span', { class: 'dk-dialog__less' }, say('Create another'))) : null;
      const submit = el('div', { class: 'dk-dialog__end' }, again, el('button', { type: 'submit', class: 'dk-button dk-button--main', 'data-dk-submit': '' }, data.submit));
      let form = null;

      const fill = ({ html, schema: described }) => {
        form?.stop();
        body.innerHTML = html;
        form = window.Desk.mount(body.closest('form'), described, { saved, restart });
      };
      const saved = async (answer, isAgain) => {
        toast(answer.message);
        savedKey = answer.key ?? data.schema.record;
        setTimeout(() => { savedKey = null; }, 3000);
        call('refresh');
        loadCounts();
        if (!isAgain) return void dialog.close('yes');
        await restart();
      };

      const restart = async () => {
        form.stop();
        try { fill(await loadForm()); } catch { location.assign(url); }
      };

      const dialog = openModal({
        title: data.title, size: data.size, body, submit,
        guard: async () => !form.isSaving() && (!form.isDirty() || await form.keep() || Boolean(await ask({ title: say('Leave without saving?'), text: say('What you wrote in this form will be lost.'), button: say('Leave'), danger: true }))),
        onsubmit: () => false,
        onclose: (answer) => {
          if (answer !== 'yes' && form.isKept()) toast(say('Draft saved. Open the form again to go on.'));
          form.stop();
        },
      });
      fill(data);
    } catch {
      location.assign(url);
    } finally {
      isOpening = false;
    }
  }

  async function runAction(name, keys) {
    const action = schema.actions[name];
    const count = keys === '*' ? total() : keys.split(',').length;
    if (count > schema.limit) {
      toast(sayMany(schema.limit, 'An action can run on :count row at once. Narrow the filter down.', 'An action can run on :count rows at once. Narrow the filter down.'), 'danger');
      return;
    }
    let question = action.one;
    if (question != null && count !== 1) {
      question = (await load('question', { name, count: count ?? 1000 })).question;
    }
    if (question != null && !(await ask({ title: action.label, text: question, button: action.label, danger: action.danger }))) return;
    call('run', name, keys);
  }

  window.addEventListener('desk:ran', () => {
    clearSelection();
    paintSelection();
    loadCounts();
  });

  const exportRows = () => total() === 0 ? toast(say('There is nothing to export.'), 'info') : window.Desk.openExport({
    url: schema.url, label: schema.label, excel: schema.excel, total: total(), sort: grid().dataset.sort,
    filter: input().value.trim(), shown: shownColumns(), all: schema.columns.length,
    keys: everything ? '' : [...selected].join(','), selected: everything ? 0 : selected.size,
  });

  const importRows = () => window.Desk.openImport({
    url: schema.url, label: schema.label, limit: schema.upload, done: () => { call('refresh'); loadCounts(); },
  });

  const openHistory = (key) => window.Desk.openHistory({ url: `${schema.url}/record/${encodeURIComponent(key)}`, done: () => { call('refresh'); loadCounts(); } });

  const duplicate = (url) => (schema.modal ? openRecord(url) : location.assign(url));

  function openActions(button) {
    const key = button.closest('[data-key]').dataset.key;
    const item = (icon, label, run, danger) => el('button', { type: 'button', class: `dk-option${danger ? ' is-danger' : ''}`, onclick: () => { closePop(); run(); } },
      el('i', { icon }).firstChild, el('span', {}, label));
    const names = button.dataset.dkMenu.split(',').filter(Boolean);
    const page = button.parentElement.querySelector('[data-dk-open]');
    openPop(button, [el('div', { class: 'dk-pop__list' },
      item('eye', say('Open'), () => call('open', key)),
      page ? item('pencil', say('Edit'), () => page.click()) : null,
      button.dataset.dkCopy ? item('copy', say('Duplicate'), () => duplicate(button.dataset.dkCopy)) : null,
      button.closest('[data-key]').querySelector('[data-dk-move]') ? item('order', say('Move'), () => openMoves(button)) : null,
      button.hasAttribute('data-dk-past') ? item('clock', say('History'), () => openHistory(key)) : null,
      names.map((name) => item(schema.actions[name].danger ? 'trash' : 'right', schema.actions[name].label, () => runAction(name, key), schema.actions[name].danger)))],
    { label: say('Actions') });
    pop.node.querySelector('button').focus();
  }

  /* Putting rows in order */

  let ordering = null;
  let wasDragged = false;
  let moveNote = null;

  const neighbours = (row) => rows().filter((other) => other.dataset.group === row.dataset.group);

  window.addEventListener('desk:moved', (event) => {
    const { message, key, back } = event.detail;
    moveNote?.remove();
    moveNote = toast(message, 'success', [], () => call('move', key, back));
    if (document.activeElement?.matches('[data-dk-move]')) rows().find((row) => row.dataset.key === key)?.querySelector('[data-dk-move]')?.focus({ preventScroll: true });
    savedKey = key;
    setTimeout(() => { if (savedKey === key) savedKey = null; }, 3000);
  });

  function openMoves(button) {
    const row = button.closest('[data-key]');
    const { key } = row.dataset;
    const { title } = row.querySelector('[data-dk-move]').dataset;
    const item = (icon, label, run) => el('button', { type: 'button', class: 'dk-option', onclick: () => { closePop(); run(); } }, el('i', { icon }).firstChild, el('span', {}, label));
    openPop(button, [el('div', { class: 'dk-pop__list' },
      item('arrow-up', say('Move to the top'), () => call('place', key, 'first')),
      item('arrow-down', say('Move to the bottom'), () => call('place', key, 'last')),
      item('order', say('Move to a position…'), () => {
        ask({
          title: say('Move :title', { title }), icon: 'order', button: say('Move'), field: say('Position'),
          text: row.dataset.group ? say('The first row of the group has position 1.') : say('The first row has position 1.'), attributes: { type: 'number', min: '1', step: '1', inputmode: 'numeric' },
        }).then((place) => place && call('place', key, place));
      }))], { label: say('Move :title', { title }) });
    pop.node.querySelector('button').focus();
  }

  /** Show a row in another place. The server moves it for real, and its answer counts the rows as it left them. */
  function showOrder(group, from, to) {
    const heights = group.map((row) => row.offsetHeight);
    const past = to < from ? heights.slice(to, from) : heights.slice(from + 1, to + 1);
    const travel = past.reduce((sum, height) => sum + height, 0) * Math.sign(to - from);
    group.forEach((row, index) => {
      const shift = index === from ? travel : index > from && index <= to ? -heights[from] : index < from && index >= to ? heights[from] : 0;
      row.style.transform = shift ? `translateY(${shift}px)` : '';
    });
  }

  /** Move with the keyboard. Several steps in a row are sent as one move. */
  function stepRow(row, way) {
    if (!row?.querySelector('[data-dk-move]')) return;
    const { key } = row.dataset;
    if (ordering && !ordering.isSent && ordering.group[ordering.from] !== row) sendOrder();
    if (ordering?.isSent) {
      ordering.steps.push([key, way]);
      return;
    }
    const group = ordering?.group ?? neighbours(row);
    const from = group.indexOf(row);
    const to = (ordering?.to ?? from) + way;
    focusedKey = key;
    if (!group[to]) {
      const all = rows();
      const isEdge = way < 0 ? group[0] === all[0] : group.at(-1) === all.at(-1);
      if (!sendOrder() && isEdge && !part(way < 0 ? 'previous' : 'next').disabled) call('nudge', key, String(way));
      return;
    }
    clearTimeout(ordering?.timer);
    ordering = { group, from, to, steps: [], timer: setTimeout(sendOrder, 450) };
    showOrder(group, from, to);
    paintSelection();
    row.scrollIntoView({ block: 'nearest' });
  }

  function sendOrder() {
    if (!ordering || ordering.isSent) return false;
    const { group, from, to, timer } = ordering;
    clearTimeout(timer);
    if (from === to || !group[from].isConnected || !group[to].isConnected) {
      endOrder();
      return false;
    }
    ordering.isSent = true;
    part('table').classList.add('is-saving');
    call('move', group[from].dataset.key, group[to].dataset.key);
    return true;
  }

  function endOrder() {
    const { group, steps } = ordering;
    ordering = null;
    group.forEach((row) => { row.style.transform = ''; });
    part('table')?.classList.remove('is-saving');
    steps.forEach(([key, way]) => stepRow(rows().find((row) => row.dataset.key === key), way));
  }

  function startMove(event, handle) {
    const row = handle.closest('tr');
    event.preventDefault();
    handle.focus({ preventScroll: true });
    closePop();
    sendOrder();
    if (ordering) return;
    const group = neighbours(row);
    const table = part('table');
    const scroller = table.scrollHeight > table.clientHeight + 1 ? table : document.scrollingElement;
    const from = group.indexOf(row);
    const boxes = group.map((item) => item.getBoundingClientRect());
    const start = { y: event.clientY, scroll: scroller.scrollTop };
    const height = boxes[from].height;
    let y = start.y;
    let to = from;
    let isLifted = false;
    let frame = 0;

    const middle = (box) => box.top + box.height / 2;
    const paint = () => {
      const travel = y - start.y + scroller.scrollTop - start.scroll;
      const shift = Math.max(boxes[0].top - boxes[from].top, Math.min(boxes.at(-1).bottom - boxes[from].bottom, travel));
      const edge = shift < 0 ? boxes[from].top + shift : boxes[from].bottom + shift;
      to = from;
      while (to > 0 && edge < middle(boxes[to - 1])) to--;
      while (to < group.length - 1 && edge > middle(boxes[to + 1])) to++;
      group.forEach((item, index) => {
        const moved = index === from ? shift : index > from && index <= to ? -height : index < from && index >= to ? height : 0;
        item.style.transform = moved ? `translateY(${moved}px)` : '';
      });
    };
    const scroll = () => {
      const frameBox = scroller === table ? table.getBoundingClientRect() : { top: 0, bottom: innerHeight };
      const speed = y < frameBox.top + 72 ? (y - frameBox.top - 72) / 5 : y > frameBox.bottom - 56 ? (y - frameBox.bottom + 56) / 5 : 0;
      if (speed) {
        scroller.scrollTop += Math.max(-18, Math.min(18, speed));
        paint();
      }
      frame = requestAnimationFrame(scroll);
    };
    const drag = (move) => {
      y = move.clientY;
      if (!isLifted) {
        if (Math.abs(y - start.y) < 4) return;
        isLifted = true;
        table.classList.add('is-ordering');
        row.classList.add('is-lifted');
        frame = requestAnimationFrame(scroll);
      }
      paint();
    };
    const finish = (isDropped) => {
      cancelAnimationFrame(frame);
      stops.abort();
      table.classList.remove('is-ordering');
      row.classList.remove('is-lifted');
      wasDragged = isLifted;
      setTimeout(() => { wasDragged = false; });
      if (isLifted) focusedKey = row.dataset.key;
      ordering = { group, from, to: isDropped && isLifted ? to : from, steps: [] };
      showOrder(group, from, ordering.to);
      paintSelection();
      sendOrder();
    };
    const stops = new AbortController();
    const { signal } = stops;
    handle.setPointerCapture(event.pointerId);
    handle.addEventListener('pointermove', drag, { signal });
    handle.addEventListener('pointerup', () => finish(true), { signal });
    handle.addEventListener('pointercancel', () => finish(false), { signal });
    document.addEventListener('keydown', (press) => {
      if (press.key !== 'Escape') return;
      press.preventDefault();
      press.stopPropagation();
      finish(false);
    }, { signal, capture: true });
  }

  document.addEventListener('pointerdown', (event) => {
    const handle = event.button === 0 && event.isPrimary ? event.target.closest?.('[data-dk-move]') : null;
    if (handle) startMove(event, handle);
  });

  /* Changing one value */

  function openEditor(button) {
    const key = button.closest('[data-key]').dataset.key;
    const name = button.dataset.dkEdit;
    const editor = JSON.parse(button.dataset.editor);
    const save = (value) => {
      closePop();
      if (value !== editor.value) call('edit', key, name, value);
    };

    if (editor.type === 'select') {
      openPop(button, [el('div', { class: 'dk-pop__list dk-pop__list--short' }, editor.options.map((option) => el('button', {
        type: 'button', class: 'dk-option', role: 'radio', 'aria-checked': String(option.value === editor.value), onclick: () => save(option.value),
      }, el('span', {}, el('i', { class: `dk-badge dk-badge--${option.color}`, icon: option.icon }, option.label)))))], { label: say('Change') });
      pop.node.querySelector('button').focus();
      return;
    }

    const field = el('input', { type: editor.type, step: 'any', value: editor.value, 'aria-label': say('New value') });
    openPop(button, [el('form', { class: 'dk-pop__form', onsubmit: (event) => { event.preventDefault(); save(field.value); } },
      field, el('button', { type: 'submit', class: 'dk-button dk-button--main', style: 'height:34px' }, say('Save')))], { label: say('Change'), width: 320 });
    field.select();
  }

  /* Sorting, columns and their widths */

  const shownColumns = () => part('columns').dataset.shown.split(',').filter(Boolean);
  const showColumns = (names) => call('showColumns', names.join(','));

  function openSort(button) {
    const now = grid().dataset.sort;
    const way = (name, value, icon, label) => el('button', {
      type: 'button', class: 'dk-round', 'aria-pressed': String(now === value), 'aria-label': `${columns.get(name).label}: ${label}`, title: label, icon,
      onclick: () => { closePop(); call('sortTo', value); },
    });
    openPop(button, [
      el('div', { class: 'dk-pop__head' }, say('Sort by')),
      el('div', { class: 'dk-pop__list' }, schema.columns.filter((column) => column.sortable).map((column) => el('div', { class: `dk-option${now.replace(/^-/, '') === column.name ? ' is-on' : ''}` },
        el('i', { icon: column.icon }).firstChild, el('span', {}, column.label), way(column.name, column.name, 'arrow-up', say('Ascending')), way(column.name, `-${column.name}`, 'arrow-down', say('Descending'))))),
      el('div', { class: 'dk-pop__foot' }, el('button', { type: 'button', class: 'dk-text-button', onclick: () => { closePop(); call('sortTo', ''); } }, say('Usual order'))),
    ], { label: say('Sort'), width: 270 });
    pop.node.querySelector('button').focus();
  }

  function openHead(name, button) {
    const column = columns.get(name);
    const shown = shownColumns();
    const at = shown.indexOf(name);
    const now = grid().dataset.sort;
    const item = (icon, label, run, isOn = false) => el('button', { type: 'button', class: `dk-option${isOn ? ' is-on' : ''}`, onclick: () => { closePop(); run(); } }, el('i', { icon }).firstChild, el('span', {}, label));
    const move = (step) => {
      shown.splice(at + step, 0, ...shown.splice(at, 1));
      showColumns(shown);
    };
    const group = (...items) => (items.some(Boolean) ? el('div', { class: 'dk-pop__list dk-pop__more' }, items) : null);
    openPop(button, [
      group(column.sortable ? item('arrow-up', say('Sort ascending'), () => call('sortTo', name), now === name) : null,
        column.sortable ? item('arrow-down', say('Sort descending'), () => call('sortTo', `-${name}`), now === `-${name}`) : null),
      group(column.filter ? item('filter', say('Filter by this'), () => openFacet(column.filter, button)) : null,
        at > 0 ? item('arrow-left', isMirrored ? say('Move right') : say('Move left'), () => move(-1)) : null,
        at < shown.length - 1 ? item('arrow-right', isMirrored ? say('Move left') : say('Move right'), () => move(1)) : null),
      group(column.totals.length ? item('sum', say('Total'), () => openTotal(name, button)) : null),
      group(shown.length > 1 ? item('eye-off', say('Hide column'), () => showColumns(shown.filter((other) => other !== name))) : null,
        shown.length > 1 ? item('columns', say('Hide all others'), () => showColumns([name])) : null),
    ].filter(Boolean), { label: column.label });
    pop.node.querySelector('button').focus();
  }

  /** Pick what shows under a column for all rows that match. */
  function openTotal(name, button) {
    const { label, totals } = columns.get(name);
    const now = JSON.parse(grid().dataset.totals)[name] || '';
    const pick = (value, text) => el('button', {
      type: 'button', class: 'dk-option', role: 'radio', 'aria-checked': String(now === value), onclick: () => { closePop(); if (now !== value) call('totalBy', name, value); },
    }, el('span', {}, text), el('i', { class: 'dk-option__tick', icon: 'check' }));
    openPop(button, [
      el('div', { class: 'dk-pop__head' }, say('Total of :field', { field: label })),
      el('div', { class: 'dk-pop__list', role: 'radiogroup', 'aria-label': say('Total of :field', { field: label }) }, pick('', say('None')), totals.map((total) => pick(total.name, total.label))),
    ], { label: say('Total of :field', { field: label }), width: 220 });
    (pop.node.querySelector('[aria-checked="true"]') || pop.node.querySelector('button')).focus();
  }

  function openColumns(button) {
    const shown = shownColumns();
    const order = [...shown, ...schema.columns.map((column) => column.name).filter((name) => !shown.includes(name))];
    const visible = new Set(shown);
    const list = el('div', { class: 'dk-pop__list' });
    const apply = () => { paint(); showColumns(order.filter((name) => visible.has(name))); };
    const move = (name, to) => {
      order.splice(order.indexOf(name), 1);
      order.splice(to, 0, name);
      apply();
    };
    const paint = () => {
      list.replaceChildren(...order.map((name, index) => {
        const row = el('div', { class: 'dk-option', draggable: 'true', 'data-name': name },
          el('i', { class: 'dk-option__grip', icon: 'grip' }), el('i', { icon: columns.get(name).icon }).firstChild, el('span', {}, columns.get(name).label),
          ...[[-1, 'up'], [1, 'down']].map(([step, way]) => el('button', {
            type: 'button', class: 'dk-round dk-option__step', disabled: order[index + step] === undefined, 'aria-label': step < 0 ? say('Move :field up', { field: columns.get(name).label }) : say('Move :field down', { field: columns.get(name).label }), icon: way, onclick: () => move(name, index + step),
          })),
          el('button', {
            type: 'button', role: 'switch', class: 'dk-toggle', 'aria-checked': String(visible.has(name)), 'aria-label': columns.get(name).label, title: say('Alt and an arrow key moves the column'),
            disabled: visible.has(name) && visible.size === 1,
            onclick: () => { visible.has(name) ? visible.delete(name) : visible.add(name); apply(); list.querySelector(`[data-name="${CSS.escape(name)}"] button`).focus(); },
            onkeydown: (event) => {
              const step = { ArrowUp: -1, ArrowDown: 1 }[event.key];
              if (!event.altKey || !step) return;
              event.preventDefault();
              event.stopPropagation();
              if (order[index + step] === undefined) return;
              move(name, index + step);
              list.querySelector(`[data-name="${CSS.escape(name)}"] button`).focus();
            },
          }));
        return row;
      }));
      everyColumn.disabled = visible.size === order.length;
      noColumn.disabled = visible.size === 1;
    };
    const everyColumn = el('button', { type: 'button', class: 'dk-text-button', onclick: () => { order.forEach((name) => visible.add(name)); apply(); } }, say('Show all'));
    const noColumn = el('button', { type: 'button', class: 'dk-text-button', onclick: () => { const [first] = order.filter((name) => visible.has(name)); visible.clear(); visible.add(first); apply(); } }, say('Hide all'));
    dragging(list, '[data-name]', (from, to, isAfter) => {
      const names = order.filter((name) => name !== from);
      move(from, names.indexOf(to) + (isAfter ? 1 : 0));
    }, 'data-name', true);
    const density = el('div', { class: 'dk-segments', role: 'group', 'aria-label': say('Row height') }, [['compact', say('Compact')], ['cozy', say('Regular')], ['tall', say('Tall')]].map(([key, label]) => el('button', {
      type: 'button', 'aria-pressed': String(root.dataset.density === key),
      onclick: (event) => {
        root.dataset.density = key;
        store.set('desk-density', key);
        [...event.currentTarget.parentNode.children].forEach((other) => other.setAttribute('aria-pressed', String(other === event.currentTarget)));
      },
    }, label)));
    const reset = el('button', { type: 'button', class: 'dk-text-button', onclick: () => { closePop(); setWidths({}); call('showColumns', ''); } }, say('Reset columns and widths'));
    paint();
    openPop(button, [
      el('div', { class: 'dk-pop__head' }, say('Row height')), density,
      el('div', { class: 'dk-pop__head dk-pop__head--links' }, el('span', {}, say('Columns')), everyColumn, noColumn),
      list, el('div', { class: 'dk-pop__foot' }, reset),
    ], { label: say('Display'), width: 300 });
  }

  /** Let people drag the items of a box to another place. */
  function dragging(box, selector, drop, attribute, isVertical = false) {
    let held = null;
    let mark = null;
    const unmark = () => { mark?.classList.remove('is-before', 'is-after'); mark = null; };
    const isAfter = (event, target) => {
      const place = target.getBoundingClientRect();
      return isVertical ? event.clientY > place.top + place.height / 2 : (event.clientX > place.left + place.width / 2) !== isMirrored;
    };
    const targetOf = (event) => { const target = event.target.closest?.(selector); return target && box.contains(target) ? target : null; };

    box.addEventListener('dragstart', (event) => {
      const target = targetOf(event);
      if (!target || isResizing) return event.preventDefault();
      held = target.getAttribute(attribute);
      event.dataTransfer.effectAllowed = 'move';
      event.dataTransfer.setData('text/plain', held);
      target.classList.add('is-held');
    });
    box.addEventListener('dragover', (event) => {
      const target = targetOf(event);
      if (held === null || !target) return;
      event.preventDefault();
      unmark();
      if (target.getAttribute(attribute) === held) return;
      mark = target;
      mark.classList.add(isAfter(event, target) ? 'is-after' : 'is-before');
    });
    box.addEventListener('drop', (event) => {
      const target = targetOf(event);
      if (held === null || !target) return;
      event.preventDefault();
      const to = target.getAttribute(attribute);
      if (to !== held) drop(held, to, isAfter(event, target));
    });
    box.addEventListener('dragend', () => {
      unmark();
      box.querySelectorAll('.is-held').forEach((item) => item.classList.remove('is-held'));
      held = null;
    });
  }

  let isResizing = false;
  let widths = {};
  const widthKey = () => `desk-widths:${schema.key}`;
  const widthRules = el('style');
  document.head.append(widthRules);

  function paintWidths() {
    const shown = shownColumns();
    if (!shown.some((name) => widths[name])) {
      widthRules.textContent = '';
      return;
    }
    const sum = shown.reduce((all, name) => all + (widths[name] || 160), 110);
    widthRules.textContent = `@media (min-width: 641px) { .dk-table table { table-layout: fixed; width: max(100%, ${sum}px); } .dk-table td .dk-cell { max-width: 100%; } .dk-table th.dk-check { width: 50px !important; } .dk-table th.dk-move { width: 30px !important; } .dk-table th.dk-more { width: auto !important; }`
      + `${shown.map((name) => `.dk-table th[data-col="${CSS.escape(name)}"] { width: ${widths[name] || 160}px !important; }`).join(' ')} }`;
  }

  function setWidths(next) {
    widths = next;
    store.set(widthKey(), JSON.stringify(widths));
    paintWidths();
  }

  function startResize(event) {
    const name = event.target.dataset.dkGrip;
    const head = event.target.closest('th');
    const from = event.clientX;
    const width = head.offsetWidth;
    event.preventDefault();
    isResizing = true;
    grid().querySelectorAll('th[data-col]').forEach((cell) => { widths[cell.dataset.col] = cell.offsetWidth; });
    event.target.setPointerCapture(event.pointerId);
    event.target.classList.add('is-held');
    const drag = (move) => { widths[name] = Math.round(Math.max(72, Math.min(900, width + (move.clientX - from) * (isMirrored ? -1 : 1)))); paintWidths(); };
    const stop = () => {
      event.target.removeEventListener('pointermove', drag);
      event.target.classList.remove('is-held');
      setWidths(widths);
      setTimeout(() => { isResizing = false; });
    };
    event.target.addEventListener('pointermove', drag);
    event.target.addEventListener('pointerup', stop, { once: true });
    event.target.addEventListener('pointercancel', stop, { once: true });
  }

  function readWidths() {
    try { widths = JSON.parse(store.get(widthKey()) || '{}') || {}; } catch { widths = {}; }
  }

  readWidths();
  document.addEventListener('pointerdown', (event) => { if (event.button === 0 && event.target.matches?.('[data-dk-grip]')) startResize(event); });
  document.addEventListener('dblclick', (event) => { if (event.target.matches?.('[data-dk-grip]')) setWidths({}); });
  const stage = document.querySelector('[data-dk-stage]') || document.querySelector('.dk-main');
  if (grid()) dragging(stage, 'th[data-col]', (from, to, isAfter) => {
    const names = shownColumns().filter((name) => name !== from);
    names.splice(names.indexOf(to) + (isAfter ? 1 : 0), 0, from);
    showColumns(names);
  }, 'data-col');

  /* Filter builder */

  const presence = [['any', say('has a value')], ['none', say('is empty')]];
  const operators = {
    select: [['is', say('is')], ['not', say('is not')], ...presence],
    relation: [['is', say('is')], ['not', say('is not')], ...presence],
    text: [['has', say('contains')], ['not', say('does not contain')], ['is', say('is exactly')], ['starts', say('starts with')], ['ends', say('ends with')], ...presence],
    number: [['between', say('is between')], ['=', say('is')], ['not', say('is not')], ['>', say('is above')], ['>=', say('is at least')], ['<', say('is below')], ['<=', say('is at most')], ...presence],
    meaning: [['has', say('is about')], ['not', say('is not about')]],
    date: [['=', say('is in')], ['not', say('is not in')], ['>', say('is after')], ['>=', say('is from')], ['<', say('is before')], ['<=', say('is until')], ...presence],
  };

  /** Turn the tree of the server into groups of rules, or null when it has groups inside groups. */
  function toGroups(tree) {
    const rule = (node, not = false) => {
      if (node.type === 'not') return not ? null : rule(node.child, true);
      if (node.type === 'phrase') return { field: '', way: not ? 'not' : 'has', value: node.text };
      if (node.type !== 'condition' || !filters.has(node.field)) return null;
      const { type } = filters.get(node.field);
      const value = node.operator === '..' ? node.values.map((text) => text || '').join('..') : node.values.join(', ');
      if (['any', 'none'].includes(value)) return { field: node.field, way: (value === 'any') !== not ? 'any' : 'none', value: '' };
      if (['number', 'date'].includes(type)) {
        const plain = ['', '=', '..'].includes(node.operator);
        return not && !plain ? null : { field: node.field, way: not ? 'not' : type === 'number' && node.operator === '..' ? 'between' : plain ? '=' : node.operator, value };
      }
      if (type === 'text') {
        if (node.operator === '=') return not ? null : { field: node.field, way: 'is', value };
        if (not) return { field: node.field, way: 'not', value };
        if (value.endsWith('*')) return { field: node.field, way: 'starts', value: value.slice(0, -1) };
        return value.startsWith('*') ? { field: node.field, way: 'ends', value: value.slice(1) } : { field: node.field, way: 'has', value };
      }
      return { field: node.field, way: not ? 'not' : 'is', value, values: node.values };
    };
    const group = (node) => (node.type === 'all' ? node.children : [node]).map((child) => rule(child));
    const groups = !tree ? [[]] : (tree.type === 'any' ? tree.children : [tree]).map(group);
    return groups.flat().includes(null) ? null : groups;
  }

  function ruleText({ field, way, value, values = [] }) {
    const list = (names) => (values.length ? values : names.split(',').map((name) => name.trim()).filter(Boolean)).map(quote).join(',');
    const text = value.trim();
    if (field === '') return text === '' ? '' : `${way === 'not' ? '-' : ''}${quote(text)}`;
    if (way === 'any' || way === 'none') return `${field}:${way}`;
    if (text === '') return '';
    const { type } = filters.get(field);
    const minus = way === 'not' ? '-' : '';
    if (way === 'between') return text === '..' ? '' : `${field}:${text.replace(/\s/g, '')}${text.includes('..') ? '' : '..'}`;
    if (type === 'number' || type === 'date') return `${minus}${field}:${['>', '>=', '<', '<='].includes(way) ? way : ''}${text.replace(/\s/g, '')}`;
    if (type === 'text') return `${minus}${field}:${textValue(way, text)}`;
    if (type === 'meaning') return `${minus}${field}:${quote(text)}`;
    return `${minus}${field}:${list(text)}`;
  }

  const fromGroups = (groups) => groups.map((group) => group.map(ruleText).filter(Boolean).join(' ')).filter(Boolean).join(' OR ');

  async function openBuilder() {
    const text = input().value;
    let groups = [[]];
    try {
      groups = toGroups((await load('tree', { filter: text })).tree);
    } catch {
      toast(say('The filter could not be loaded.'), 'danger');
      return;
    }
    if (groups === null) {
      setText(true);
      toast(say('This filter is too deep for the builder, so here it is as text.'));
      return;
    }

    const kindOf = (rule) => (rule.field === '' ? 'word' : filters.get(rule.field).type);
    const waysOf = (rule) => (rule.field === '' ? [['has', say('contains')], ['not', say('does not contain')]] : operators[kindOf(rule)]);
    const blank = () => {
      const [first] = schema.filters;
      return { field: first?.name || '', way: first ? firstWay[first.type] : 'has', value: '', values: [] };
    };
    if (!groups[0].length) groups = [[blank()]];
    const body = el('div', { class: 'dk-build' });
    const preview = el('code', { class: 'dk-dialog__code' });
    const submit = el('button', { type: 'submit', class: 'dk-button dk-button--main' }, say('Show the rows'));
    let turn = 0;
    let timer;

    const write = () => {
      const written = fromGroups(groups);
      turn += 1;
      clearTimeout(timer);
      preview.textContent = written || say('No rules yet, so every row is shown');
      preview.title = written;
      submit.textContent = say('Show the rows');
      return written;
    };

    /** Rows are counted after a choice, or when a field is left, never for every letter. */
    const show = () => {
      const written = write();
      const mine = turn;
      if (!schema.counted) return;
      timer = setTimeout(async () => {
        const { count } = await load('count', { filter: written }).catch(() => ({ count: null }));
        if (mine === turn) submit.textContent = count == null ? say('Show the rows') : sayMany(count, 'Show :count row', 'Show :count rows');
      }, 250);
    };

    const chooser = (label, items, now, choose) => {
      const current = items.find(([key]) => key === now) || items[0];
      const button = el('button', { type: 'button', class: 'dk-select', 'aria-label': `${label}: ${current[1]}`, 'aria-haspopup': 'dialog', onclick: () => {
        openPop(button, [el('div', { class: 'dk-pop__list' }, items.map(([key, name, icon]) => el('button', {
          type: 'button', class: 'dk-option', role: 'radio', 'aria-checked': String(key === current[0]), onclick: () => { closePop(); choose(key); },
        }, icon ? el('i', { icon }).firstChild : null, el('span', {}, name), el('i', { class: 'dk-option__tick', icon: 'check' }))))], { label });
        (pop.node.querySelector('[aria-checked="true"]') || pop.node.querySelector('button')).focus();
      } }, current[2] ? el('i', { icon: current[2] }).firstChild : null, el('span', {}, current[1]), el('i', { icon: 'down' }).firstChild);
      return button;
    };

    const valueOf = (rule) => {
      const kind = kindOf(rule);
      if (['any', 'none'].includes(rule.way)) return el('span', { class: 'dk-build__nothing' });
      if (['word', 'text', 'meaning'].includes(kind)) {
        return field({ value: rule.value, 'aria-label': say('Value'), placeholder: placeholderOf(kind), oninput: (event) => { rule.value = event.target.value; write(); }, onchange: show });
      }
      const filter = filters.get(rule.field);
      if (kind === 'number') {
        const ends = rule.value.split('..');
        const box = (place, label) => field({
          type: 'number', step: 'any', value: ends[place] || '', 'aria-label': label, placeholder: label,
          oninput: (event) => { ends[place] = event.target.value; rule.value = ends.join('..'); write(); }, onchange: show,
        }, { before: filter.prefix });
        if (rule.way !== 'between' && ends.length === 1) return box(0, say('Number'));
        ends[1] ??= '';
        return el('div', { class: 'dk-form__pair' }, box(0, say('From')), box(1, say('To')));
      }
      const button = el('button', { type: 'button', class: 'dk-select', 'aria-haspopup': 'dialog', onclick: () => openForm({
        filter,
        way: rule.way,
        term: () => readFilter(ruleText(rule)).find((term) => term.kind === 'condition'),
        context: () => '',
        write: (written, state) => {
          const wasWay = rule.way;
          Object.assign(rule, state);
          if (rule.way !== wasWay) paint();
          else name();
          show();
        },
      }, button) });
      const name = () => button.replaceChildren(
        el('span', { class: rule.value ? '' : 'is-blank' }, rule.value ? valueLabel(filter, rule.value) : kind === 'date' ? say('Pick a date') : say('Pick :name', { name: inside(filter.label) })),
        el('i', { icon: kind === 'date' ? 'calendar' : 'down' }).firstChild);
      name();
      return button;
    };

    const ruleRow = (rule, group, index) => {
      const fields = [...(schema.searchable ? [['', say('Any text'), 'search']] : []), ...schema.filters.map((filter) => [filter.name, filter.label, glyphs[filter.type]])];
      return el('div', { class: 'dk-rule' },
        el('span', { class: 'dk-rule__word' }, index ? say('and') : say('Where')),
        chooser(say('Field'), fields, rule.field, (name) => {
          Object.assign(rule, { field: name, way: name === '' ? 'has' : firstWay[filters.get(name).type], value: '', values: [] });
          paint([group, index, 1]);
        }),
        chooser(say('Comparison'), waysOf(rule), rule.way, (way) => {
          Object.assign(rule, changeWay(rule, way, kindOf(rule)));
          paint([group, index, 2]);
        }),
        valueOf(rule),
        el('button', {
          type: 'button', class: 'dk-round', 'aria-label': say('Remove this rule'), title: say('Remove this rule'), icon: 'close',
          onclick: () => {
            group.splice(index, 1);
            if (!group.length && groups.length > 1) groups.splice(groups.indexOf(group), 1);
            else if (!group.length) group.push(blank());
            paint();
          },
        }));
    };
    const adder = (label, run) => el('button', { type: 'button', class: 'dk-add', icon: 'plus', onclick: run }, label);
    const paint = (focus = null) => {
      body.replaceChildren(...groups.flatMap((group, index) => [
        index ? el('div', { class: 'dk-build__or' }, el('span', {}, say('or'))) : null,
        el('div', { class: 'dk-build__group' }, group.map((rule, place) => ruleRow(rule, group, place)),
          adder(say('Add a rule'), () => { group.push(blank()); paint([group, group.length - 1, 1]); })),
      ]).filter(Boolean), adder(say('Add another group'), () => { groups.push([blank()]); paint([groups.at(-1), 0, 1]); }));
      if (focus) body.querySelectorAll('.dk-build__group')[groups.indexOf(focus[0])]?.querySelectorAll('.dk-rule')[focus[1]]?.children[focus[2]]?.focus();
      show();
    };
    paint();
    openModal({
      title: say('Advanced filter'), text: say('A row is shown when it meets every rule of at least one group.'), icon: 'filter', size: 'xl',
      body, extra: preview, submit, onsubmit: () => commit(fromGroups(groups)), onclose: () => clearTimeout(timer),
    });
  }

  /* Tabs */

  let tabCounts = {};
  let deletedCount = null;

  async function loadCounts() {
    if (!schema.counted) return;
    ({ counts: tabCounts, deleted: deletedCount } = await load('counts').catch(() => ({ counts: {}, deleted: null })));
    paintCounts();
  }

  function paintCounts() {
    const own = document.querySelector('[data-dk-related][aria-current] b');
    if (own && tabCounts[''] != null) own.textContent = number.format(tabCounts['']);
    const gone = grid().querySelector('[data-dk-deleted-count]');
    const goneText = deletedCount == null ? '' : number.format(deletedCount);
    if (gone && gone.textContent !== goneText) gone.textContent = goneText;
    grid().querySelectorAll('[data-view]').forEach((tab) => {
      const count = tabCounts[tab.dataset.view];
      const text = count == null ? '' : number.format(count);
      const box = tab.querySelector('[data-view-count]');
      if (box.textContent !== text) box.textContent = text;
    });
  }

  /* Shortcuts */

  function openKeys() {
    const keys = [
      [['/'], say('Search or type a filter')], [['F'], say('Add a filter')], [['Shift', 'F'], say('Open the advanced filter')], [['S'], say('Sort')], [['D'], say('Rows and columns')], [['J'], say('Next row')], [['K'], say('Previous row')],
      [['Enter'], say('Open the row')], [['X'], say('Select the row')], [['E'], say('Change the first value of the row')], ...(grid().querySelector('[data-dk-open]') ? [[['Shift', 'E'], say('Edit the row')]] : []), ...(grid().querySelector('[data-dk-copy]:not([data-dk-copy=""])') ? [[['Shift', 'D'], say('Duplicate the row')]] : []), ...(grid().querySelector('[data-dk-move]') ? [[['Alt', '↑ ↓'], say('Move the row')]] : []), ...(grid().querySelector('[data-dk-new]') ? [[['N'], say('Create a new row')]] : []),
      [['←', '→'], say('Previous or next page')], [[/Mac|iPhone|iPad/.test(navigator.platform) ? '⌘' : 'Ctrl', 'K'], say('Search everything or go to a page')], [['Esc'], say('Close or clear')],
    ];
    openModal({
      title: say('Keyboard shortcuts'), icon: 'keyboard',
      body: el('dl', { class: 'dk-keys' }, keys.flatMap(([names, label]) => [el('dt', {}, label), el('dd', {}, names.map((name) => el('kbd', {}, name)))])),
    });
  }

  function focusRow(step) {
    const page = rows();
    if (!page.length) return;
    const now = page.findIndex((row) => row.dataset.key === focusedKey);
    const next = page[Math.max(0, Math.min(page.length - 1, now + step))];
    focusedKey = next.dataset.key;
    next.scrollIntoView({ block: 'nearest' });
    paintSelection();
    if (!part('panel').hidden) call('open', focusedKey);
  }

  function escape() {
    if (pop) {
      const wasSuggest = pop.kind === 'suggest';
      const back = closePop();
      if (!wasSuggest && back?.isConnected) back.focus();
    } else if (!grid()) return;
    else if (asking) stopAsking();
    else if ([input(), search()].includes(document.activeElement)) document.activeElement.blur();
    else if (!part('panel').hidden) runTrigger('close');
    else if (selected.size || everything) { clearSelection(); paintSelection(); }
  }

  document.addEventListener('keydown', (event) => {
    const dialog = topDialog();
    if (dialog && !(pop && dialog.contains(pop.node))) return;
    if (event.key === 'Escape') {
      if (dialog) event.preventDefault();
      return escape();
    }

    if (event.target === input() || event.target === search()) {
      const isOpen = pop?.kind === 'suggest';
      if (event.key === 'ArrowDown' && !isOpen) suggest();
      else if (isOpen && ['ArrowDown', 'ArrowUp'].includes(event.key)) moveSuggest(event.key === 'ArrowDown' ? 1 : -1);
      else if (isOpen && (event.key === 'Tab' || event.key === 'Enter') && pop.active >= 0) pop.items[pop.active].pick();
      else if (event.key === 'Enter') {
        closeSuggest();
        if (event.target === search()) submitSearch(); else applyText();
      } else if (event.key === 'Backspace' && event.target === search() && search().value === '' && rest !== '') {
        const last = piecesOf(input().value).filter((piece) => piece.kind !== 'word').at(-1);
        splice(last, '');
        settle();
      }
      else return;
      event.preventDefault();
      return;
    }

    if (pop && ['ArrowDown', 'ArrowUp'].includes(event.key) && pop.node.contains(event.target) && event.target.tagName !== 'SELECT') {
      const stops = [...pop.node.querySelectorAll('input, button')].filter((stop) => stop.offsetParent);
      const next = stops[stops.indexOf(event.target) + (event.key === 'ArrowDown' ? 1 : -1)];
      next?.focus();
      event.preventDefault();
      return;
    }

    if (event.altKey && !event.ctrlKey && !event.metaKey && ['ArrowUp', 'ArrowDown'].includes(event.key) && !pop && part('table')?.querySelector('[data-dk-move]') && !/^(INPUT|SELECT|TEXTAREA)$/.test(event.target.tagName)) {
      event.preventDefault();
      stepRow(event.target.closest('tr[data-key]') || rows().find((item) => item.dataset.key === focusedKey), event.key === 'ArrowUp' ? -1 : 1);
      return;
    }

    if (event.ctrlKey || event.metaKey || event.altKey || /^(INPUT|SELECT|TEXTAREA)$/.test(event.target.tagName) && event.target.type !== 'checkbox' || event.target.isContentEditable || pop || !grid()) return;
    const row = rows().find((item) => item.dataset.key === focusedKey);
    const actions = {
      '/': () => { search().focus(); search().select(); },
      '?': openKeys,
      f: () => openFilters(part('filters')),
      F: openBuilder,
      s: () => openSort(part('sort')),
      d: () => openColumns(part('columns')),
      j: () => focusRow(1),
      k: () => focusRow(-1),
      ArrowDown: () => focusRow(1),
      ArrowUp: () => focusRow(-1),
      ArrowLeft: () => part(isMirrored ? 'next' : 'previous').click(),
      ArrowRight: () => part(isMirrored ? 'previous' : 'next').click(),
      x: () => row && toggleRow(row.dataset.key),
      n: () => grid().querySelector('[data-dk-new]')?.click(),
      E: () => row?.querySelector('[data-dk-open]')?.click(),
      D: () => { const url = row?.querySelector('[data-dk-copy]')?.dataset.dkCopy; if (url) duplicate(url); },
      e: () => row?.querySelector('[data-dk-edit]') && openEditor(row.querySelector('[data-dk-edit]')),
      Enter: () => row && call('open', row.dataset.key),
    };
    if (!actions[event.key] || (event.key === 'Enter' && event.target.closest('button, a'))) return;
    event.preventDefault();
    actions[event.key]();
  });

  function toggleRow(key, on = everything || !selected.has(key)) {
    if (!part('all')) return;
    if (everything) {
      clearSelection();
      rows().forEach((row) => selected.add(row.dataset.key));
      on = false;
    }
    on ? selected.add(key) : selected.delete(key);
    paintSelection();
  }

  /* Events of the page */

  let lastKey = null;

  document.addEventListener('click', (event) => {
    if (!grid()?.contains(event.target)) return;
    const hit = (name) => event.target.closest(name);
    let target;

    if (schema.modal && (target = hit(schema.pages ? '[data-dk-new], [data-dk-twin]' : '[data-dk-new], [data-dk-open], [data-dk-twin]')) && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
      event.preventDefault();
      openRecord(target.href);
    } else if ((target = hit('[data-dk-attach]'))) openRecord(target.dataset.dkAttach);
    else if (hit('[data-dk-clear]')) { commit(''); input().focus(); }
    else if (hit('[data-dk-search-clear]')) { applySearch(''); search().focus(); }
    else if (hit('[data-dk-search-go]')) submitSearch();
    else if (hit('[data-dk-about]')) findAbout(hit('[data-dk-about]').dataset.dkAbout);
    else if (hit('[data-dk-reset]')) { isText = false; draft = null; commit(''); }
    else if (hit('[data-dk-text]')) setText(!isText);
    else if ((target = hit('[data-dk-filters]'))) {
      const hasRules = piecesOf(input().value).some((piece) => piece.kind !== 'word');
      if (hasRules && part('rules').hidden) { store.set('desk-rules', 'shown'); paintChips(); }
      else openFilters(target);
    } else if ((target = hit('[data-dk-sort]'))) openSort(target);
    else if ((target = hit('[data-dk-head]'))) openHead(target.dataset.dkHead, target);
    else if ((target = hit('[data-dk-total]'))) openTotal(target.dataset.dkTotal, target);
    else if (hit('[data-dk-export]')) exportRows();
    else if (hit('[data-dk-import]')) importRows();
    else if (hit('[data-dk-keys]')) openKeys();
    else if ((target = hit('[data-dk-columns]'))) openColumns(target);
    else if (hit('[data-dk-save]')) {
      ask({ title: say('Save this view'), text: say('It becomes a tab that only you see. To share it, copy the address of the page.'), icon: 'bookmark', button: say('Save view'), field: say('Name') })
        .then((name) => name && call('saveView', name));
    } else if ((target = hit('[data-dk-move]'))) { if (!wasDragged) openMoves(target); }
    else if ((target = hit('[data-dk-menu]'))) openActions(target);
    else if ((target = hit('[data-dk-timeline]'))) openHistory(target.closest('[data-key]').dataset.key);
    else if ((target = hit('[data-dk-edit]'))) openEditor(target);
    else if ((target = hit('[data-dk-run]'))) runAction(target.dataset.dkRun, target.closest('[data-key]')?.dataset.key ?? (everything ? '*' : [...selected].join(',')));
    else if (hit('[data-dk-unselect]')) { clearSelection(); paintSelection(); }
    else if (hit('[data-dk-everything]')) { everything = true; paintSelection(); }
    else if ((target = hit('[data-dk-all]'))) {
      const on = target.checked;
      everything = false;
      rows().forEach((row) => (on ? selected.add(row.dataset.key) : selected.delete(row.dataset.key)));
      paintSelection();
    } else if ((target = hit('.dk-check'))) {
      const key = target.closest('[data-key]')?.dataset.key;
      if (!key) return;
      const keys = rows().map((row) => row.dataset.key);
      const on = everything ? false : !selected.has(key);
      if (event.shiftKey && lastKey && keys.includes(lastKey)) {
        const [from, to] = [keys.indexOf(lastKey), keys.indexOf(key)].sort((a, b) => a - b);
        keys.slice(from, to + 1).forEach((item) => toggleRow(item, on));
      } else toggleRow(key, on);
      lastKey = key;
    } else if ((target = hit('tbody tr[data-key]')) && !hit('a, button') && String(getSelection()) === '') {
      focusedKey = target.dataset.key;
      call('open', focusedKey);
    }
  });

  /** The buttons in a search keep the focus in its field, which is wider on a phone while somebody types. */
  document.addEventListener('mousedown', (event) => { if (event.target.closest('.dk-search button')) event.preventDefault(); });

  const suggestSoon = () => {
    if (pop?.kind !== 'suggest') closePop();
    clearTimeout(suggestTimer);
    suggestTimer = setTimeout(suggest, 200);
  };

  document.addEventListener('input', (event) => {
    if (!event.isTrusted || !grid() || event.target !== input()) return;
    event.stopPropagation();
    isWriting = true;
    paintFilter();
    suggestSoon();
  }, true);

  document.addEventListener('input', (event) => {
    if (!grid()) return;
    if (event.target === search()) {
      draft = search().value;
      if (asking) stopAsking();
      if (draft.trim() === '') applySearch('');
      else settle();
      suggestSoon();
      return;
    }
    if (event.target !== input()) return;
    clearSelection();
    paintFilter();
    paintChips();
    paintSelection();
    grid().closest('[data-ripple]').setAttribute('data-ripple-pending', '');
  });

  document.addEventListener('focusin', (event) => {
    if (event.target === search()) rest = withoutWords(input().value);
    if ([input(), search()].includes(event.target) && event.target.value === '') suggest();
  });
  document.addEventListener('focusout', (event) => {
    if (![input(), search()].includes(event.target)) return;
    closeSuggest();
    if (event.target === search()) settle();
    else applyText();
  });
  document.addEventListener('scroll', (event) => { if (event.target === input()) scrollPaint(); }, true);
  document.addEventListener('selectionchange', () => { if (document.activeElement === input()) scrollPaint(); });
  document.addEventListener('change', (event) => {
    if (event.target.matches('[data-dk-size]')) call('resize', event.target.value);
  });

  /* Bring everything up to date after the server changed the grid */

  let shownView = null;

  function refresh() {
    if (!grid()) return;
    paintFilter();
    paintChips();
    paintSelection();
    paintCounts();
    paintWidths();
    rows().forEach((row) => row.classList.toggle('is-apart', Boolean(row.previousElementSibling) && row.dataset.group !== row.previousElementSibling.dataset.group));
    if (!part('panel').hidden) focusedKey = part('panel').querySelector('[data-key]')?.dataset.key ?? focusedKey;
    rows().find((row) => row.dataset.key === savedKey)?.animate([{ backgroundColor: getComputedStyle(root).getPropertyValue('--brand-row') }, {}], { duration: 1600, easing: 'ease-in' });
    if (schema === page) memory.set(`desk-list:${schema.url}`, location.search);
    const views = grid().querySelectorAll('[data-view]').length;
    if (shownView !== null && shownView !== views) loadCounts();
    shownView = views;
  }

  const observer = new MutationObserver(() => {
    observer.disconnect();
    refresh();
    watch();
  });
  const watch = () => observer.observe(stage, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-ripple-state', 'data-total'] });

  if (stage) new MutationObserver(() => {
    if (ordering?.isSent && !grid()?.closest('[data-ripple]').hasAttribute('data-ripple-pending')) endOrder();
  }).observe(stage, { subtree: true, attributes: true, attributeFilter: ['data-ripple-pending'] });

  /* The rows of another relation, on the page of a row */

  let relatedTurn = 0;

  async function openRelated(tab) {
    const mine = ++relatedTurn;
    stage.classList.add('is-loading');
    try {
      const response = await fetch(`${tab.dataset.dkRelated}?part=1`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      if (!response.ok) throw new Error(`Request failed: ${response.status}`);
      const { html, schema: described } = await response.json();
      if (mine !== relatedTurn) return;
      closePop();
      clearSelection();
      focusedKey = null;
      tabCounts = {};
      deletedCount = null;
      document.querySelectorAll('.dk-toast__undo').forEach((button) => button.remove());
      shownView = null;
      isText = false;
      isWriting = false;
      draft = null;
      rest = '';
      describe(described);
      readWidths();
      document.querySelectorAll('[data-dk-related]').forEach((other) => (other === tab ? other.setAttribute('aria-current', 'true') : other.removeAttribute('aria-current')));
      document.querySelector('[data-dk-whole]').href = tab.dataset.dkFull || tab.dataset.dkRelated;
      const address = new URL(tab.href);
      const face = new URL(location.href).searchParams.get('tab');
      if (face) address.searchParams.set('tab', face);
      history.replaceState({}, '', address);
      observer.disconnect();
      stage.innerHTML = html;
      window.dispatchEvent(new CustomEvent('ripple:navigated', { detail: { url: location.href } }));
      refresh();
      watch();
      loadCounts();
    } catch {
      if (mine === relatedTurn) location.assign(tab.href);
    } finally {
      if (mine === relatedTurn) stage.classList.remove('is-loading');
    }
  }

  document.addEventListener('click', (event) => {
    const tab = event.target.closest('[data-dk-related]');
    if (!tab || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (!tab.hasAttribute('aria-current')) openRelated(tab);
  });

  window.Desk = { say, sayMany, inside, listed, number, dateWords, isMirrored, store, el, icons, schema: page, memory, toast, copyText, ask, load, openPop, closePop, openModal, topDialog, monthView, dayOf, dayText, post, sendFile, renewToken };

  if (!grid()) return;
  refresh();
  watch();
  loadCounts();
})();
