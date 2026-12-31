(() => {
  'use strict';

  const { store, el, toast, ask, post, sendFile, openModal, openPop, closePop, topDialog } = window.Desk;
  const number = new Intl.NumberFormat();
  const typeOf = (name) => (name.includes('.') ? name.split('.').pop().toLowerCase() : '');
  const KINDS = { '': 'All', image: 'Pictures', file: 'Documents' };
  const SORTS = { newest: 'Newest first', oldest: 'Oldest first', name: 'Name, A to Z', reverse: 'Name, Z to A', largest: 'Largest first', smallest: 'Smallest first' };
  const LAYOUTS = { grid: 'Grid', table: 'Table' };
  const COLUMNS = { name: ['Name', 'name', 'reverse'], type: ['Type'], pixels: ['Dimensions'], size: ['Size', 'largest', 'smallest'], folder: ['Folder'], added: ['Added', 'newest', 'oldest'] };
  const PICTURES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];
  const SENDERS = 3;
  const LIMIT = 100;

  async function read(url, signal = undefined) {
    const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal });
    const isJson = (response.headers.get('content-type') || '').includes('json');
    if (response.redirected || response.status === 401 || (response.ok && !isJson)) throw new Error('You are logged out. Log in again, then come back.');
    if (response.status === 404) throw new Error('This does not exist any more.');
    if (!response.ok) throw new Error('The files could not be loaded. Try it again.');
    return response.json();
  }

  const face = (file) => (file.image
    ? el('img', { src: file.small, alt: '', loading: 'lazy', decoding: 'async', draggable: 'false' })
    : el('span', { class: 'dk-tile__type', icon: 'file' }, el('b', {}, file.type)));

  /** Choose a folder, or write the name of a new one. */
  function openFolders(anchor, folders, { now = null, first = null, pick, canCreate = false }) {
    if (anchor.classList.contains('is-open')) return void closePop();
    const list = el('div', { class: 'dk-pop__list' });
    const typed = el('input', { type: 'text', autocomplete: 'off', maxlength: '100', placeholder: canCreate ? 'Find or create a folder' : 'Find a folder', 'aria-label': 'Folder' });
    const choose = (name) => { closePop(); pick(name); };
    const option = (icon, label, count, name) => el('button', { type: 'button', class: `dk-option${name === now ? ' is-on' : ''}`, onclick: () => choose(name) },
      el('i', { icon }).firstChild, el('span', {}, label), count == null ? null : el('small', {}, number.format(count)));
    const paint = () => {
      const words = typed.value.trim();
      const named = folders.filter((folder) => folder.name !== '');
      const found = named.filter((folder) => folder.name.toLowerCase().includes(words.toLowerCase()));
      const isNew = canCreate && words !== '' && !named.some((folder) => folder.name === words);
      list.replaceChildren(...[
        words === '' ? first?.map(([icon, label, count, name]) => option(icon, label, count, name)) : null,
        found.map((folder) => option('folder', folder.name, folder.files, folder.name)),
        isNew ? option('plus', `Create "${words}"`, null, words) : null,
        !found.length && !isNew && words !== '' ? el('p', { class: 'dk-pop__note' }, 'No folder has this name.') : null,
      ].flat().filter(Boolean));
    };
    typed.addEventListener('input', paint);
    typed.addEventListener('keydown', (event) => {
      if (event.key !== 'Enter') return;
      event.preventDefault();
      event.stopPropagation();
      if (typed.value.trim()) list.querySelector('.dk-option')?.click();
    });
    paint();
    openPop(anchor, [el('div', { class: 'dk-pop__form' }, el('label', { class: 'dk-input', icon: 'search' }, typed)), list], { label: 'Folder', width: 260 });
    typed.focus();
  }

  /** Fill a box with the library. On its own page people manage files, in a dialog they pick some. */
  function mount(box, library, { mode = 'manage', types = null, memory = false, onselect = () => {}, onpick = () => {} } = {}) {
    const isManaged = mode === 'manage';
    const accepted = library.types.split(',').filter((type) => !types || types.includes(type));
    const kinds = Object.keys(KINDS).filter((kind) => !kind || accepted.some((type) => PICTURES.includes(type) === (kind === 'image')));
    const alive = new AbortController();
    const { signal } = alive;
    const stored = memory ? new URLSearchParams(location.search) : new URLSearchParams();
    const state = {
      search: stored.get('search') || '',
      kind: KINDS[stored.get('kind')] ? stored.get('kind') : '',
      folder: stored.has('folder') ? stored.get('folder') : null,
      sort: SORTS[stored.get('sort')] ? stored.get('sort') : 'newest',
    };
    const files = new Map();
    const selected = new Map();
    const queue = [];
    let folders = [];
    let next = null;
    let loading = null;
    let lastId = null;
    let sending = 0;
    let done = [];
    let layout = store.get('desk-media-layout') === 'table' ? 'table' : 'grid';

    const can = (action) => library.can[action];
    const isSelectable = isManaged ? can('update') || can('delete') : true;

    /* The frame */

    const chooser = el('input', { type: 'file', multiple: mode !== 'one', hidden: true, accept: accepted.map((type) => `.${type}`).join(','), onchange: () => { const chosen = [...chooser.files]; chooser.value = ''; send(chosen); } });
    const search = el('input', { type: 'text', placeholder: 'Search', 'aria-label': 'Search the library', autocomplete: 'off', spellcheck: 'false', enterkeyhint: 'search', maxlength: '200', value: state.search });
    const tabs = el('nav', { class: 'dk-tabs', 'aria-label': 'Kinds of files' }, kinds.length > 2 ? kinds.map((kind) => el('button', { type: 'button', class: 'dk-tab', 'data-kind': kind, onclick: () => { state.kind = kind; reload(); } }, el('span', {}, KINDS[kind]), el('b'))) : null);
    const folderTool = el('button', { type: 'button', class: 'dk-tool', 'aria-haspopup': 'dialog', icon: 'folder', onclick: () => openFolders(folderTool, folders, {
      now: state.folder,
      first: [['image', 'All files', folders.reduce((sum, folder) => sum + folder.files, 0), null], ['open', 'Without a folder', folders.find((folder) => folder.name === '')?.files || 0, '']],
      pick: (name) => { state.folder = name; reload(); },
    }) }, el('span'));
    const sortTool = el('button', { type: 'button', class: 'dk-tool', 'aria-haspopup': 'dialog', icon: 'order', onclick: () => {
      if (sortTool.classList.contains('is-open')) return void closePop();
      openPop(sortTool, el('div', { class: 'dk-pop__list' }, Object.entries(SORTS).map(([name, label]) => el('button', { type: 'button', class: 'dk-option', 'aria-checked': String(state.sort === name), role: 'menuitemradio', onclick: () => { closePop(); state.sort = name; reload(); } },
        el('span', {}, label), el('i', { class: 'dk-option__tick', icon: 'check' })))), { label: 'Sort' });
    } }, el('span', {}, 'Sort'));
    const layouts = el('div', { class: 'dk-segments dk-layouts', role: 'group', 'aria-label': 'View' }, Object.entries(LAYOUTS).map(([name, label]) => el('button', { type: 'button', 'data-layout': name, icon: name, title: label, 'aria-label': label, onclick: () => { layout = name; store.set('desk-media-layout', name); paintLayout(); } })));
    const all = isManaged && isSelectable ? el('input', { type: 'checkbox', class: 'dk-tile__check', 'aria-label': 'Select every file that is shown', onclick: () => {
      if (selected.size) selected.clear();
      else [...files.keys()].slice(0, LIMIT).forEach((id) => toggle(id, true));
      paint();
    } }) : null;
    const head = el('div', { class: 'dk-tiles__head' }, all, el('span'), Object.entries(COLUMNS).map(([name, [label, first, second]]) => el('span', { class: `dk-tile__cell is-${name}` }, first
      ? el('button', { type: 'button', 'data-sorts': `${first} ${second}`, onclick: () => { state.sort = state.sort === first ? second : first; reload(); } }, label, el('i', { icon: 'down' }).firstChild)
      : label)));
    const upload = !isManaged && can('create') ? el('button', { type: 'button', class: 'dk-tool dk-tool--main', icon: 'upload', onclick: () => chooser.click() }, el('span', {}, 'Upload')) : null;
    const tiles = el('div', { class: 'dk-tiles', role: 'group', 'aria-label': 'Files' });
    const more = el('div', { class: 'dk-media__more' });
    const blank = el('div', { class: 'dk-blank', hidden: true });
    const body = el('div', { class: 'dk-media__body' }, head, tiles, blank, more);
    const foot = el('div', { class: 'dk-footer' }, el('span', { class: 'dk-range', role: 'status' }));
    const clear = el('button', { type: 'button', class: 'dk-query__clear', icon: 'close', 'aria-label': 'Clear the search', onclick: () => { search.value = ''; typed(); search.focus(); } });
    const go = el('button', { type: 'button', class: 'dk-go', 'aria-label': 'Search', title: 'Search' }, el('kbd', {}, '↵'));
    const searchBox = el('label', { class: 'dk-search', icon: 'search' }, search, go, clear, isManaged ? el('kbd', {}, '/') : null);
    box.replaceChildren(
      el('div', { class: 'dk-bar' }, tabs, el('div', { class: 'dk-bar__tools' }, searchBox, folderTool, sortTool, layouts, upload)),
      body, foot, chooser, el('div', { class: 'dk-media__drop', 'aria-hidden': 'true' }, el('i', { icon: 'upload' }), el('strong', {}, 'Drop to upload')));

    const count = el('span');
    const bar = isManaged && isSelectable ? el('div', { class: 'dk-selection', hidden: true }, count, el('div', { class: 'dk-selection__actions' },
      can('update') ? el('button', { type: 'button', class: 'dk-button', icon: 'folder', onclick: (event) => moveSelected(event.currentTarget) }, el('span', {}, 'Move')) : null,
      can('delete') ? el('button', { type: 'button', class: 'dk-button dk-button--danger', icon: 'trash', onclick: () => remove([...selected.keys()]) }, el('span', {}, 'Delete')) : null),
    el('button', { type: 'button', class: 'dk-button dk-button--icon dk-button--plain', 'data-dk-unselect': '', icon: 'close', 'aria-label': 'Clear the selection', onclick: () => { selected.clear(); paint(); } })) : null;
    if (bar) box.parentElement.append(bar);

    /* Loading */

    const query = (extra = {}) => new URLSearchParams(Object.entries({
      search: state.search, kind: state.kind, sort: state.sort, types: types ? types.join(',') : '', folder: state.folder || '', loose: state.folder === '' ? '1' : '', ...extra,
    }).filter(([, value]) => value !== ''));

    async function fetchPage(isFirst) {
      if (!isFirst && (loading || !next)) return;
      loading?.abort();
      const mine = loading = new AbortController();
      box.classList.add('is-loading');
      try {
        const data = await read(`${library.url}?${query(isFirst ? {} : next)}`, mine.signal);
        if (loading !== mine || signal.aborted) return;
        if (isFirst) { files.clear(); tiles.replaceChildren(...queue.map((item) => item.tile)); body.scrollTop = 0; }
        next = data.next;
        folders = data.folders || folders;
        data.files.forEach((file) => { if (!files.has(file.id)) { files.set(file.id, file); tiles.append(tileOf(file)); } });
        loading = null;
        box.classList.remove('is-loading');
        paint();
        watch();
      } catch (error) {
        if (loading !== mine || signal.aborted) return;
        loading = null;
        box.classList.remove('is-loading');
        more.replaceChildren(el('button', { type: 'button', class: 'dk-button', onclick: () => { more.replaceChildren(); fetchPage(isFirst); } }, 'Try again'));
        toast(error instanceof TypeError ? 'There is no connection.' : error.message, 'danger');
      }
    }

    function reload() {
      next = null;
      more.replaceChildren();
      if (isManaged) selected.clear();
      if (memory) {
        const kept = new URLSearchParams(Object.entries({ search: state.search, kind: state.kind, sort: state.sort === 'newest' ? '' : state.sort }).filter(([, value]) => value));
        if (state.folder !== null) kept.set('folder', state.folder);
        history.replaceState(null, '', `${location.pathname}${kept.size ? `?${kept}` : ''}`);
      }
      paint();
      fetchPage(true);
    }

    const refreshFolders = async () => {
      try { folders = (await read(`${library.url}?${query()}`, signal)).folders; paint(); } catch {}
    };

    const observer = new IntersectionObserver((entries) => { if (entries.some((entry) => entry.isIntersecting)) fetchPage(false); }, { rootMargin: '400px' });
    const watch = () => { observer.unobserve(more); if (next) observer.observe(more); };

    const apply = () => {
      searchBox.classList.remove('is-typed');
      if (state.search !== search.value.trim()) { state.search = search.value.trim(); reload(); }
    };
    const typed = () => {
      if (search.value.trim() === '') apply();
      else searchBox.classList.toggle('is-typed', search.value.trim() !== state.search);
    };
    go.addEventListener('click', apply);
    search.addEventListener('input', typed);
    search.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') { event.preventDefault(); apply(); }
      if (event.key === 'Escape' && search.value) { event.preventDefault(); event.stopPropagation(); search.value = ''; typed(); }
    });

    /* Tiles */

    const cell = (name, text) => el('span', { class: `dk-tile__cell is-${name}` }, text || el('i', { class: 'is-blank' }, '—'));

    function tileOf(file) {
      const label = `${file.name}, ${file.type.toUpperCase()}, ${file.size}`;
      return el('div', { class: `dk-tile${file.image ? '' : ' dk-tile--file'}`, 'data-id': String(file.id) },
        el('button', { type: 'button', class: 'dk-tile__open', 'aria-label': label, 'aria-pressed': isManaged ? null : 'false' }, el('span', { class: 'dk-tile__face' }, face(file)), el('span', { class: 'dk-tile__text' }, el('strong', { title: file.name }, file.name), el('small', {}, [file.width ? `${file.width} × ${file.height}` : file.type.toUpperCase(), file.size].filter(Boolean).join(' · '))),
          cell('type', file.type.toUpperCase()), cell('pixels', file.width ? `${file.width} × ${file.height}` : ''), cell('size', file.size), cell('folder', file.folder), cell('added', file.added)),
        isSelectable ? el('input', { type: 'checkbox', class: 'dk-tile__check', 'aria-label': `Select ${file.name}`, tabindex: isManaged ? null : '-1' }) : null);
    }

    const tileFor = (id) => tiles.querySelector(`[data-id="${id}"]`);

    function toggle(id, on = !selected.has(id)) {
      if (mode === 'one' && on) selected.clear();
      if (on && selected.size >= LIMIT) return void toast(`Choose at most ${LIMIT} files at once.`, 'danger');
      if (on) selected.set(id, files.get(id));
      else selected.delete(id);
    }

    function select(id, isRange) {
      const on = !selected.has(id);
      const ids = [...tiles.querySelectorAll('[data-id]')].map((tile) => Number(tile.dataset.id));
      const [from, to] = [ids.indexOf(lastId), ids.indexOf(id)].sort((a, b) => a - b);
      if (isRange && from >= 0 && mode !== 'one') ids.slice(from, to + 1).forEach((other) => { if (selected.has(other) !== on) toggle(other, on); });
      else toggle(id, on);
      lastId = id;
      paint();
    }

    tiles.addEventListener('click', (event) => {
      const tile = event.target.closest('[data-id]');
      if (!tile) return;
      const id = Number(tile.dataset.id);
      if (event.target.closest('.dk-tile__check') || (event.target.closest('.dk-tile__open') && (!isManaged || (isSelectable && (selected.size || event.ctrlKey || event.metaKey || event.shiftKey))))) select(id, event.shiftKey);
      else if (event.target.closest('.dk-tile__open')) openFile(id);
    });
    tiles.addEventListener('dblclick', (event) => {
      const tile = !isManaged && event.target.closest('[data-id]');
      if (!tile) return;
      const id = Number(tile.dataset.id);
      if (!selected.has(id)) toggle(id, true);
      onpick([...selected.values()]);
    });
    tiles.addEventListener('keydown', (event) => {
      const now = event.target.closest('.dk-tile__open');
      if (!now) return;
      const all = [...tiles.querySelectorAll('.dk-tile__open')];
      const columns = layout === 'table' ? 1 : getComputedStyle(tiles).gridTemplateColumns.split(' ').length;
      const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -columns, ArrowDown: columns }[event.key];
      if (step) {
        event.preventDefault();
        all[all.indexOf(now) + step]?.focus();
      } else if (event.key.toLowerCase() === 'x' && isSelectable && !event.ctrlKey && !event.metaKey) {
        event.preventDefault();
        select(Number(now.closest('[data-id]').dataset.id), false);
      }
    });

    function paintLayout() {
      box.classList.toggle('is-table', layout === 'table');
      box.classList.toggle('has-checks', isSelectable);
      layouts.querySelectorAll('button').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.layout === layout)));
      watch();
    }

    function paint() {
      const inFolder = folders.filter((folder) => state.folder === null || folder.name === state.folder);
      const total = inFolder.reduce((sum, folder) => sum + folder.files, 0);
      const images = inFolder.reduce((sum, folder) => sum + folder.images, 0);
      const counts = { '': total, image: images, file: total - images };
      tabs.querySelectorAll('[data-kind]').forEach((tab) => {
        if (tab.dataset.kind === state.kind) tab.setAttribute('aria-current', 'true');
        else tab.removeAttribute('aria-current');
        tab.querySelector('b').textContent = number.format(counts[tab.dataset.kind]);
      });
      folderTool.querySelector('span').textContent = state.folder === null ? 'Folder' : state.folder || 'Without a folder';
      folderTool.classList.toggle('is-on', state.folder !== null);
      sortTool.classList.toggle('is-on', state.sort !== 'newest');
      tiles.querySelectorAll('[data-id]').forEach((tile) => {
        const on = selected.has(Number(tile.dataset.id));
        tile.classList.toggle('is-selected', on);
        const check = tile.querySelector('.dk-tile__check');
        if (check) check.checked = on;
        if (!isManaged) tile.querySelector('.dk-tile__open').setAttribute('aria-pressed', String(on));
      });
      tiles.classList.toggle('has-selection', selected.size > 0);
      head.querySelectorAll('[data-sorts]').forEach((button) => {
        const place = button.dataset.sorts.split(' ').indexOf(state.sort);
        button.classList.toggle('is-on', place >= 0);
        button.classList.toggle('is-up', ['name', 'smallest', 'oldest'].includes(state.sort));
        button.setAttribute('aria-label', `${button.textContent}${place >= 0 ? `, ${SORTS[state.sort].toLowerCase()}` : ''}`);
      });
      if (all) {
        all.checked = files.size > 0 && selected.size >= Math.min(files.size, LIMIT);
        all.indeterminate = selected.size > 0 && !all.checked;
      }
      if (bar) {
        bar.hidden = selected.size === 0;
        count.textContent = `${number.format(selected.size)} selected`;
      }
      const isEmpty = !files.size && !queue.length && !loading;
      const isFiltered = state.search || state.kind || state.folder !== null;
      blank.hidden = !isEmpty;
      head.hidden = isEmpty;
      if (isEmpty) blank.replaceChildren(el('i', { icon: 'image' }).firstChild, ...(isFiltered
        ? [el('h2', {}, 'No files match'), el('p', {}, 'Try another word, or show every file.'), el('button', { type: 'button', class: 'dk-button', onclick: () => { Object.assign(state, { search: '', kind: '', folder: null }); search.value = ''; reload(); } }, 'Show every file')]
        : [el('h2', {}, 'No files yet'), el('p', {}, can('create') ? 'Drop files here, paste a picture or choose them.' : 'Files that are added show here.'), can('create') ? el('button', { type: 'button', class: 'dk-button', icon: 'upload', onclick: () => chooser.click() }, 'Choose files') : null].filter(Boolean)));
      foot.firstChild.replaceChildren(el('b', {}, number.format(files.size)), ` of ${number.format(Math.max(files.size, counts[state.kind]))}`);
      onselect([...selected.values()]);
    }

    /* Adding files */

    function send(chosen) {
      if (!can('create') || !chosen.length) return;
      const some = mode === 'one' ? chosen.slice(0, 1) : chosen;
      const wrong = [];
      some.forEach((file) => {
        if (!accepted.includes(typeOf(file.name))) return void wrong.push(`${file.name} is not a type of file that fits here.`);
        if (file.size > library.limit) return void wrong.push(`${file.name} is too large. ${library.tooLarge}`);
        const abort = new AbortController();
        const progress = el('i');
        progress.style.width = '0';
        const tile = el('div', { class: 'dk-tile is-sending' }, el('div', { class: 'dk-tile__open' },
          el('span', { class: 'dk-tile__face' }, el('span', { class: 'dk-file__bar', role: 'progressbar', 'aria-label': `Sending ${file.name}` }, progress)),
          el('span', { class: 'dk-tile__text' }, el('strong', {}, file.name), el('small', {}, 'Waiting…'))),
        el('button', { type: 'button', class: 'dk-round dk-tile__stop', icon: 'close', 'aria-label': `Stop ${file.name}`, onclick: () => { abort.abort(); drop(item); paint(); } }));
        const item = { file, tile, progress, abort, folder: state.folder || '', isStarted: false };
        queue.push(item);
      });
      tiles.prepend(...queue.filter((item) => !item.tile.isConnected).map((item) => item.tile));
      wrong.slice(0, 3).forEach((message) => toast(message, 'danger'));
      if (wrong.length > 3) toast(`${wrong.length - 3} more files do not fit here.`, 'danger');
      body.scrollTop = 0;
      paint();
      work();
    }

    const drop = (item) => { const at = queue.indexOf(item); if (at >= 0) queue.splice(at, 1); item.tile.remove(); };

    async function work() {
      const item = queue.find((waiting) => !waiting.isStarted);
      if (!item || sending >= SENDERS || signal.aborted) return;
      item.isStarted = true;
      sending++;
      work();
      try {
        const { file } = await sendFile(`${library.url}?${new URLSearchParams({ folder: item.folder })}`, item.file, {
          stops: [item.abort.signal],
          onprogress: (part) => {
            item.progress.style.width = `${Math.round(part * 100)}%`;
            item.tile.querySelector('small').textContent = part < 1 ? `${Math.round(part * 100)}%` : 'Checking…';
          },
        });
        files.set(file.id, file);
        const tile = tileOf(file);
        if (item.tile.isConnected) item.tile.replaceWith(tile);
        else tiles.prepend(tile);
        done.push(file);
        if (!isManaged) toggle(file.id, true);
      } catch (error) {
        if (error.name !== 'AbortError') toast(`${item.file.name}: ${error.message}`, 'danger');
      }
      drop(item);
      sending--;
      if (signal.aborted) return;
      paint();
      if (queue.length) return void work();
      if (sending) return;
      if (done.length && isManaged) toast(done.length === 1 ? 'File added.' : `${done.length} files added.`);
      if (done.length) refreshFolders();
      done = [];
    }

    const zone = topDialog() || document.querySelector('.dk-main');
    const hasFiles = (event) => can('create') && event.dataTransfer?.types.includes('Files') && (isManaged ? !topDialog() : true);
    let depth = 0;
    zone.addEventListener('dragenter', (event) => { if (hasFiles(event)) { depth++; box.classList.add('is-over'); } }, { signal });
    zone.addEventListener('dragleave', (event) => { if (hasFiles(event) && --depth <= 0) { depth = 0; box.classList.remove('is-over'); } }, { signal });
    ['dragover', 'drop'].forEach((name) => window.addEventListener(name, (event) => { if (event.dataTransfer?.types.includes('Files')) event.preventDefault(); }, { signal }));
    zone.addEventListener('drop', (event) => {
      depth = 0;
      box.classList.remove('is-over');
      if (hasFiles(event)) { event.preventDefault(); send([...event.dataTransfer.files]); }
    }, { signal });
    document.addEventListener('paste', (event) => {
      if (/^(INPUT|TEXTAREA)$/.test(event.target.tagName) || (isManaged ? topDialog() : !topDialog()?.contains(box)) || !event.clipboardData?.files.length) return;
      event.preventDefault();
      send([...event.clipboardData.files]);
    }, { signal });
    if (isManaged) window.addEventListener('beforeunload', (event) => { if (queue.length) event.preventDefault(); }, { signal });

    /* Changing files */

    const forget = (ids) => ids.forEach((id) => { files.delete(id); selected.delete(id); tileFor(id)?.remove(); });

    async function change(path, body) {
      const { status, data } = await post(`${library.url}${path}`, body).catch(() => ({ status: 0, data: { message: 'There is no connection. Nothing was changed.' } }));
      const isDone = status >= 200 && status < 300;
      if (!data.errors) toast(data.message, isDone ? 'success' : 'danger');
      return isDone ? data : null;
    }

    async function remove(ids) {
      const text = ids.length === 1 ? 'This file is removed for good. A file that is in use stays.' : `${ids.length} files are removed for good. Files that are in use stay.`;
      if (!(await ask({ title: ids.length === 1 ? 'Delete this file?' : 'Delete these files?', text, button: 'Delete', danger: true }))) return false;
      const data = await change('/delete', { ids });
      if (!data) return false;
      forget(data.deleted);
      paint();
      refreshFolders();
      if (next && tiles.children.length < 12) fetchPage(false);
      return data.deleted.length > 0;
    }

    function moveSelected(anchor) {
      openFolders(anchor, folders, {
        canCreate: true,
        first: [['open', 'Without a folder', null, '']],
        pick: async (folder) => { if (await change('/move', { ids: [...selected.keys()], folder })) reload(); },
      });
    }

    async function openFile(id) {
      let data;
      try { data = await read(`${library.url}/${id}`, signal); } catch (error) { return void toast(error instanceof TypeError ? 'There is no connection.' : error.message, 'danger'); }
      if (topDialog()) return;
      const { file, uses, can: may } = data;
      let folder = file.folder;
      const name = el('input', { type: 'text', maxlength: '200', autocomplete: 'off', value: file.name, disabled: !may.update });
      const alt = el('input', { type: 'text', maxlength: '255', autocomplete: 'off', value: file.alt, placeholder: may.update ? 'What the picture shows' : '', disabled: !may.update });
      const error = el('p', { class: 'dk-field__error', hidden: true });
      const folderName = el('span', { class: folder ? '' : 'is-blank' }, folder || 'Without a folder');
      const folderButton = el('button', { type: 'button', class: 'dk-select', 'aria-haspopup': 'dialog', disabled: !may.update, onclick: () => openFolders(folderButton, folders, {
        now: folder, canCreate: true, first: [['open', 'Without a folder', null, '']],
        pick: (picked) => { folder = picked; folderName.textContent = picked || 'Without a folder'; folderName.classList.toggle('is-blank', !picked); folderButton.focus(); paintSave(); },
      }) }, folderName, el('i', { icon: 'down' }).firstChild);
      const isDirty = () => name.value.trim() !== file.name || alt.value.trim() !== file.alt || folder !== file.folder;
      const save = may.update ? el('button', { type: 'submit', class: 'dk-button dk-button--main', disabled: true }, 'Save changes') : null;
      const paintSave = () => { if (save) save.disabled = !isDirty(); };
      const address = new URL(file.url, location.href).href;
      const copy = el('button', { type: 'button', class: 'dk-button', icon: 'copy', onclick: async () => {
        try { await navigator.clipboard.writeText(address); toast('Address copied.'); } catch { toast('The browser did not allow copying.', 'danger'); }
      } }, 'Copy address');
      const fact = (label, value) => (value ? [el('dt', {}, label), el('dd', {}, value)] : []);
      const others = uses.total - uses.rows.length;
      const used = uses.total === 0 ? 'Nowhere yet' : [
        ...uses.rows.map((row) => el('a', { href: row.url, target: '_blank', rel: 'noopener' }, el('small', {}, row.resource), ` ${row.title}`)),
        others > 0 ? el('span', {}, uses.rows.length ? `and ${number.format(others)} more` : `${number.format(others)} ${others === 1 ? 'row' : 'rows'}`) : null,
      ];
      const content = el('div', { class: 'dk-sheet-file' },
        el('div', { class: 'dk-sheet-file__view' },
          el('a', { class: `dk-sheet-file__face${file.image ? '' : ' dk-tile--file'}`, href: file.url, target: '_blank', rel: 'noopener', 'aria-label': `Open ${file.name}` }, file.image ? el('img', { src: file.url, alt: file.alt }) : face(file)),
          el('div', { class: 'dk-sheet-file__tools' }, file.public ? copy : null, el('a', { class: 'dk-button', href: file.url, target: '_blank', rel: 'noopener', icon: 'external' }, 'Open'),
            may.history ? el('button', { type: 'button', class: 'dk-button', icon: 'clock', onclick: () => window.Desk.openHistory({ url: `${library.url.replace(/\/files$/, '')}/record/${file.id}` }) }, 'History') : null)),
        el('div', { class: 'dk-sheet-file__form' },
          el('div', { class: 'dk-field' }, el('label', {}, el('span', {}, 'Name'), name), error),
          file.image ? el('div', { class: 'dk-field' }, el('label', {}, el('span', {}, 'Description'), alt)) : null,
          el('div', { class: 'dk-field' }, el('span', { class: 'dk-field__name' }, 'Folder'), folderButton),
          el('dl', { class: 'dk-about' }, fact('Type', file.type.toUpperCase()), fact('Size', [file.size, file.width ? `${file.width} × ${file.height}` : ''].filter(Boolean).join(', ')), fact('Added', file.added), fact('Used in', used))));
      [name, alt].forEach((input) => input.addEventListener('input', () => { error.hidden = true; name.removeAttribute('aria-invalid'); paintSave(); }));
      let isSaving = false;
      const dialog = openModal({
        title: file.name, size: 'wide', body: content, dismiss: save ? 'Cancel' : 'Close',
        submit: save || may.delete ? el('div', { class: 'dk-dialog__end' },
          may.delete ? el('button', { type: 'button', class: 'dk-button dk-button--quiet dk-button--danger', icon: 'trash', onclick: async () => { if (await remove([file.id])) dialog.close(''); } }, 'Delete') : null, save) : null,
        guard: async () => !isSaving && (!isDirty() || Boolean(await ask({ title: 'Leave without saving?', text: 'What you changed will be lost.', button: 'Leave', danger: true }))),
        onsubmit: () => {
          if (!save || save.disabled || isSaving) return false;
          isSaving = true;
          save.disabled = true;
          post(`${library.url}/${file.id}`, { name: name.value, alt: alt.value, folder }).catch(() => ({ status: 0, data: { message: 'There is no connection. Nothing was saved.' } })).then(({ status, data: answer }) => {
            isSaving = false;
            paintSave();
            if (answer.errors) {
              error.textContent = answer.errors.name;
              error.hidden = false;
              name.setAttribute('aria-invalid', 'true');
              return void name.focus();
            }
            toast(answer.message, status === 200 ? 'success' : 'danger');
            if (status !== 200) return;
            dialog.close('yes');
            const isGone = state.folder !== null && answer.file.folder !== state.folder;
            if (isGone) forget([file.id]);
            else { files.set(file.id, answer.file); tileFor(file.id)?.replaceWith(tileOf(answer.file)); }
            paint();
            refreshFolders();
            tileFor(file.id)?.querySelector('.dk-tile__open').focus();
          });
          return false;
        },
      });
    }

    /* Shortcuts of the page */

    if (isManaged) document.addEventListener('keydown', (event) => {
      if (topDialog() || event.ctrlKey || event.metaKey || event.altKey) return;
      if (event.key === 'Escape' && selected.size && !document.querySelector('.dk-pop')) { selected.clear(); paint(); }
      if (event.key === '/' && !/^(INPUT|TEXTAREA|SELECT)$/.test(event.target.tagName)) { event.preventDefault(); search.focus(); search.select(); }
    }, { signal });

    fetchPage(true);
    paintLayout();
    paint();
    return { open: openFile, choose: () => chooser.click(), isSending: () => queue.length > 0, focus: () => search.focus(), stop: () => { alive.abort(); observer.disconnect(); loading?.abort(); queue.forEach((item) => item.abort.abort()); } };
  }

  /** Let somebody pick from the library. The answer is a list, which is empty when they changed their mind. */
  window.Desk.pickMedia = (library, { types, title, many = false }) => new Promise((resolve) => {
    let picked = [];
    const box = el('div', { class: 'dk-media' });
    const label = types.every((type) => PICTURES.includes(type)) ? 'picture' : 'file';
    const submit = el('button', { type: 'submit', class: 'dk-button dk-button--main', disabled: true }, `Use ${label}`);
    const dialog = openModal({
      title, size: 'full', body: box, submit,
      onsubmit: () => (picked.length ? 'yes' : false),
      onclose: (answer) => { view.stop(); resolve(answer === 'yes' ? picked : []); },
    });
    const view = mount(box, library, {
      mode: many ? 'many' : 'one', types,
      onselect: (files) => {
        picked = files;
        submit.disabled = !files.length;
        submit.textContent = many && files.length > 1 ? `Use ${files.length} ${label}s` : `Use ${label}`;
      },
      onpick: (files) => { picked = files; dialog.close('yes'); },
    });
    if (matchMedia('(hover: hover)').matches) view.focus();
  });

  const page = document.querySelector('[data-dk-media]');
  if (page) {
    const asked = new URLSearchParams(location.search).get('file');
    const view = mount(page, window.Desk.schema.library, { memory: true });
    if (/^\d+$/.test(asked || '')) view.open(asked);
    document.querySelector('[data-dk-upload]')?.addEventListener('click', view.choose);
  }
})();
