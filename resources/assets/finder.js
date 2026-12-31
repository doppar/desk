/* Finding pages and rows from anywhere. */
(() => {
  const opener = document.querySelector('[data-finder]');
  if (!opener) return;

  const { say, sayMany, listed, el, icons, schema, store, load, closePop, openModal, topDialog } = window.Desk;
  const base = opener.dataset.finder;
  const isMac = /Mac|iPhone|iPad/.test(navigator.platform);
  const RECENT = ['desk-recent-rows', base.match(/\/team\/([^/]+)$/)?.[1]].filter(Boolean).join(':');
  const LIMIT = 6;
  let dialog = null;

  /* What was opened before. Only the keys are kept here, and the server gives the names to those who may see them. */

  function recent() {
    try { return JSON.parse(store.get(RECENT) || '[]').filter((place) => typeof place === 'string'); } catch { return []; }
  }

  function remember(place) {
    if (place) store.set(RECENT, JSON.stringify([place, ...recent().filter((other) => other !== place)].slice(0, LIMIT + 1)));
  }

  function here() {
    const slug = decodeURIComponent((schema?.url || '').split('/').at(-1));
    return schema?.record && !slug.includes(':') ? `${slug}/${schema.record}` : '';
  }

  /* Matching */

  const plain = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
  const wordsOf = (text) => text.trim().split(/\s+/).filter(Boolean);

  function fits(place, text) {
    const names = wordsOf(plain(`${place.title} ${place.words}`));
    return wordsOf(plain(text)).every((word) => names.some((name) => name.startsWith(word)));
  }

  function marked(text, words) {
    const pattern = words.map((word) => word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|');
    return pattern ? text.split(new RegExp(`(${pattern})`, 'giu')).map((part, index) => (index % 2 ? el('mark', {}, part) : part)) : [text];
  }

  function commands() {
    const press = (selector) => () => document.querySelector(selector)?.click();
    const theme = (name, title, icon) => ({ group: say('Commands'), title, icon, words: `${say('theme appearance mode')} theme appearance mode`, run: press(`[data-theme-choice="${name}"]`) });
    return [
      theme('light', say('Use the light theme'), 'sun'), theme('dark', say('Use the dark theme'), 'moon'), theme('system', say('Use the theme of the system'), 'screen'),
      ...(document.querySelector('[data-logout]') ? [{ group: say('Commands'), title: say('Log out'), icon: 'leave', words: `${say('sign leave')} log out sign leave`, run: press('[data-logout]') }] : []),
    ];
  }

  /* The dialog */

  function open() {
    closePop();
    const abort = new AbortController();
    let places = [];
    let rows = [];
    let state = 'loading';
    let found = null;
    let turn = 0;
    let active = 0;
    let options = [];

    const input = el('input', {
      type: 'text', role: 'combobox', placeholder: say('Search or jump to…'), 'aria-label': say('Search or jump to'), 'aria-controls': 'finder-list', 'aria-expanded': 'true', 'aria-autocomplete': 'list',
      autocomplete: 'off', autocapitalize: 'off', spellcheck: 'false', enterkeyhint: 'search', maxlength: '200', autofocus: true,
    });
    const list = el('div', { class: 'dk-finder__list', id: 'finder-list', role: 'listbox', 'aria-label': say('Results') });
    const news = el('p', { class: 'dk-hidden', role: 'status' });
    const bar = el('label', { class: 'dk-finder__bar' }, opener.querySelector('.dk-icon').cloneNode(true), input);
    const hint = (keys, label) => el('span', {}, keys.map((key) => el('kbd', {}, key)), label);
    const foot = el('div', { class: 'dk-finder__foot', 'aria-hidden': 'true' }, hint(['↑', '↓'], say('move')), hint(['↵'], say('Open')), hint([isMac ? '⌘' : 'Ctrl', '↵'], say('Open in a new tab')), hint(['Esc'], say('Close')));

    const typed = () => input.value.trim();
    const isShown = () => found !== null && found.text === typed();

    function sections() {
      const text = typed();
      const fitting = (text ? [...places, ...commands()] : places).filter((place) => !text || fits(place, text));
      const pages = Object.entries(Object.groupBy(fitting, (place) => place.group)).map(([label, items]) => ({ label, items }));
      if (!text) return [...(rows.length ? [{ label: say('Opened before'), items: rows }] : []), ...pages];
      if (!isShown()) return [...pages, { label: say('Search'), items: [{ title: say('Search for “:text”', { text }), icon: 'search', isSearch: true, run: search }] }];
      return [
        ...found.groups.map((group) => ({ label: group.label, items: [...group.items, ...(group.more ? [{ title: say('Show all in :name', { name: group.label }), icon: 'arrow-right', url: group.more, isMore: true }] : [])] })),
        ...pages,
      ];
    }

    function option(item, index, words) {
      const isRow = item.place !== undefined;
      const face = el('i', { class: `dk-finder__face${item.picture ? ' has-picture' : ''}`, icon: item.picture ? null : (icons[item.icon] ? item.icon : 'table') });
      if (item.picture) face.innerHTML = item.picture;
      return el(item.url ? 'a' : 'button', {
        class: `dk-finder__item${item.isMore ? ' is-more' : ''}`, id: `finder-${index}`, role: 'option', tabindex: '-1', type: item.url ? null : 'button', href: item.url || null,
        onclick: (event) => pick(event, item), onpointermove: () => { if (active !== index) point(index); },
      }, face, el('span', { class: 'dk-finder__text' }, el('b', {}, item.isSearch || item.isMore ? item.title : marked(item.title, words)), item.detail ? el('small', {}, isRow ? marked(item.detail, words) : item.detail) : null),
      el('kbd', { 'aria-hidden': 'true' }, '↵'));
    }

    function point(index, isMoved = false) {
      active = Math.max(0, Math.min(index, options.length - 1));
      options.forEach((node, place) => node.setAttribute('aria-selected', String(place === active)));
      if (options.length) input.setAttribute('aria-activedescendant', options[active].id);
      else input.removeAttribute('aria-activedescendant');
      if (!isMoved) return;
      if (active === 0) list.scrollTop = 0;
      else options[active].scrollIntoView({ block: 'nearest' });
    }

    function note() {
      if (!typed()) {
        if (state === 'loading' && !places.length) return el('p', { class: 'dk-finder__note' }, say('Loading…'));
        return state === 'failed' ? el('p', { class: 'dk-finder__note' }, say('The pages could not be loaded. You can still search.')) : null;
      }
      if (!isShown()) return null;
      if (found.isLoading) return el('p', { class: 'dk-finder__note' }, found.groups.length ? say('Searching the rest…') : say('Searching…'));
      if (found.problem) return el('p', { class: 'dk-finder__note' }, found.problem, ' ', el('button', { type: 'button', class: 'dk-inbox__link', onclick: search }, say('Try again')));
      return found.groups.length ? null : el('p', { class: 'dk-finder__note' }, say('Nothing found for “:text”.', { text: found.text }));
    }

    function paint(keep = false) {
      const held = keep ? options[active]?.textContent : null;
      const words = isShown() ? wordsOf(found.text) : [];
      const top = list.scrollTop;
      options = [];
      const parts = sections().map(({ label, items }) => {
        const nodes = items.map((item) => { const node = option(item, options.length, words); options.push(node); return node; });
        return el('div', { role: 'group', 'aria-label': label }, el('p', { class: 'dk-finder__label', 'aria-hidden': 'true' }, label), nodes);
      });
      const text = note();
      const isFirst = isShown() && !found.groups.length;
      list.replaceChildren(...(isFirst ? [text, ...parts] : [...parts, text]).filter(Boolean));
      const place = held === null ? -1 : options.findIndex((node) => node.textContent === held);
      point(place < 0 ? 0 : place);
      list.scrollTop = keep ? top : 0;
    }

    async function search() {
      const text = typed();
      if (!text) return;
      const mine = ++turn;
      const mineFound = { text, groups: [], isLoading: true, problem: '' };
      const failed = [];
      let rest = null;
      found = mineFound;
      paint();
      news.textContent = say('Searching…');
      try {
        do {
          const data = await load('search/rows', { text, ...(rest ? { in: JSON.stringify(rest) } : {}) }, abort.signal, base);
          if (mine !== turn) return;
          mineFound.groups.push(...data.groups);
          failed.push(...data.failed);
          rest = data.rest;
          mineFound.isLoading = rest.length > 0;
          if (failed.length) mineFound.problem = say(':names could not be searched.', { names: listed(failed) });
          paint(active > 0);
        } while (rest.length);
      } catch (error) {
        if (mine !== turn || abort.signal.aborted) return;
        mineFound.isLoading = false;
        mineFound.problem = error instanceof TypeError ? say('There is no connection.') : / 401$/.test(error.message) ? say('You are logged out.') : say('The search failed.');
        paint(true);
      }
      const count = mineFound.groups.reduce((sum, group) => sum + group.items.length, 0);
      news.textContent = mineFound.problem || (count ? sayMany(count, ':count result', ':count results') : say('Nothing found'));
    }

    function pick(event, item) {
      if (item.isSearch) { input.focus(); return item.run(); }
      remember(item.place);
      if (event.ctrlKey || event.metaKey || event.shiftKey) return;
      dialog.close('');
      item.run?.();
    }

    input.addEventListener('input', () => {
      if (!isShown()) { turn++; found = null; news.textContent = ''; }
      paint();
    });
    input.addEventListener('keydown', (event) => {
      if (event.isComposing) return;
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (options.length) point((active + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length, true);
      } else if (event.key === 'Enter') {
        event.preventDefault();
        const node = options[active];
        const isAway = event.ctrlKey || event.metaKey;
        if (node) node.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: isAway && !isMac, metaKey: isAway && isMac }));
      }
    });

    dialog = openModal({ title: say('Search'), size: 'lg', body: el('div', {}, bar, list, news), extra: foot, onclose: () => { abort.abort(); dialog = null; } });
    dialog.classList.add('dk-finder');
    paint();

    const current = here();
    load('search', { recent: JSON.stringify(recent().filter((place) => place !== current).slice(0, LIMIT)) }, abort.signal, base).then((data) => {
      Object.assign(icons, data.icons);
      ({ places } = data);
      rows = data.recent;
      state = 'ready';
      paint(active > 0);
    }).catch(() => {
      if (abort.signal.aborted) return;
      state = 'failed';
      paint(true);
    });
  }

  opener.querySelector('kbd').textContent = isMac ? '⌘ K' : 'Ctrl K';
  opener.addEventListener('click', open);
  document.addEventListener('keydown', (event) => {
    const isShortcut = event.key.toLowerCase() === 'k' && (isMac ? event.metaKey : event.ctrlKey) && !event.shiftKey && !event.altKey;
    if (!isShortcut || event.defaultPrevented) return;
    if (dialog) { event.preventDefault(); dialog.close(''); } else if (!topDialog()) { event.preventDefault(); open(); }
  });
  remember(here());
})();
