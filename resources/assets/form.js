'use strict';

/** Bring a form to life. In a modal, the caller hears when it is saved instead of the page being left. */
window.Desk.mount = (form, schema, modal = null) => {
  const { say, inside, number, el, memory, toast, ask, openPop, closePop, monthView, dayOf, dayText, topDialog, post, sendFile, pickMedia } = window.Desk;
  const load = (path, query, signal) => window.Desk.load(path, query, signal, schema.url);
  const alive = new AbortController();
  const { signal } = alive;
  const find = (name) => form.querySelector(`[data-dk-${name}]`);
  const isNew = schema.record === '';
  const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
  const plain = (text) => text.trim().replace(/\r\n?/g, '\n');
  let versions = schema.versions || {};
  let isSaving = false;
  let isLeaving = false;
  if (modal) {
    form.querySelectorAll('[id^="field-"]').forEach((node) => { node.id = `modal-${node.id}`; });
    ['for', 'aria-describedby', 'aria-labelledby'].forEach((name) => form.querySelectorAll(`[${name}*="field-"]`).forEach((node) => {
      node.setAttribute(name, node.getAttribute(name).replace(/(^| )field-/g, '$1modal-field-'));
    }));
  }
  const hold = (is) => { if (modal) form.querySelector('.dk-dialog__body').inert = is; };

  /* Kinds of fields. Each one can read its value, show another one and take the focus. */

  function textKind(entry) {
    const box = entry.querySelector('[data-control]');
    const read = entry.dataset.type === 'password' ? () => box.value : () => plain(box.value);
    const limit = box.maxLength;
    if (limit > 0) {
      const count = el('span', { class: 'dk-entry__count', 'aria-hidden': 'true' });
      const paint = () => { count.textContent = box.value.length >= limit * 0.8 ? `${box.value.length} / ${limit}` : ''; };
      entry.querySelector('.dk-entry__label').append(count);
      box.addEventListener('input', paint);
      paint();
    }
    return { get: read, set: (value) => { box.value = value; }, focus: () => box.focus(), mark: box, problem: () => (box.validity.badInput ? say('Write a number.') : '') };
  }

  function toggleKind(entry) {
    const box = entry.querySelector('[data-control]');
    return { get: () => (box.checked ? '1' : '0'), set: (value) => { box.checked = value === '1'; }, focus: () => box.focus(), mark: box };
  }

  function radioKind(entry) {
    const boxes = [...entry.querySelectorAll('input')];
    return {
      get: () => boxes.find((box) => box.checked)?.value ?? '',
      set: (value) => boxes.forEach((box) => { box.checked = box.value === value; }),
      focus: () => (boxes.find((box) => box.checked) || boxes[0]).focus(),
      mark: entry.querySelector('[data-control]'),
    };
  }

  function selectKind(entry, changed) {
    const button = entry.querySelector('[data-control]');
    const options = JSON.parse(button.dataset.options);
    const isRequired = button.getAttribute('aria-required') === 'true';
    let now = button.dataset.value;
    const face = (option) => (option.color ? el('i', { class: `dk-badge dk-badge--${option.color}`, icon: option.icon }, option.label) : option.label);
    const paint = () => {
      const option = options.find((item) => item.value === now);
      button.querySelector('span').replaceWith(option
        ? el('span', {}, face(option))
        : el('span', { class: now === '' ? 'is-blank' : '' }, now || button.dataset.placeholder || say('Pick one')));
    };
    const pick = (value) => { closePop(); now = value; paint(); button.focus(); changed(); };
    button.addEventListener('click', () => {
      if (button.classList.contains('is-open')) return void closePop();
      const items = options.map((option) => el('button', {
        type: 'button', class: 'dk-option', role: 'radio', 'data-text': option.label.toLowerCase(), 'aria-checked': String(option.value === now), onclick: () => pick(option.value),
      }, el('span', {}, face(option)), el('i', { class: 'dk-option__tick', icon: 'check' })));
      const finder = options.length > 8 ? searchBox(say('Search'), (typed) => items.forEach((item) => { item.hidden = !item.dataset.text.includes(typed.toLowerCase()); })) : null;
      const pop = openPop(button, [
        finder,
        el('div', { class: 'dk-pop__list dk-form__list dk-pop__list--short' }, items),
        isRequired || now === '' ? null : el('div', { class: 'dk-pop__foot' }, el('button', { type: 'button', class: 'dk-text-button', onclick: () => pick('') }, say('Clear'))),
      ], { label: entry.dataset.label, width: button.offsetWidth });
      (finder?.querySelector('input') || pop.node.querySelector('[aria-checked="true"]') || pop.node.querySelector('button')).focus();
    });
    paint();
    return { get: () => now, set: (value) => { now = value; paint(); }, focus: () => button.focus(), mark: button };
  }

  function searchBox(label, typed) {
    return el('div', { class: 'dk-form__row' }, el('label', { class: 'dk-input' }, el('i', { icon: 'search' }).firstChild,
      el('input', { type: 'text', autocomplete: 'off', placeholder: label, 'aria-label': label, oninput: (event) => typed(event.target.value.trim()) })));
  }

  function relationKind(entry, changed) {
    const box = entry.querySelector('[data-control]');
    const button = box.querySelector('button');
    const isMany = 'many' in box.dataset;
    const isRequired = button.getAttribute('aria-required') === 'true';
    const chips = el('div', { class: 'dk-relation__chips' });
    let chosen = JSON.parse(box.dataset.chosen);
    const get = () => chosen.map((item) => item.value).sort();
    const paint = () => {
      const [first] = chosen;
      const label = isMany ? say(':count picked', { count: number.format(chosen.length) }) : first?.label;
      button.querySelector('span').replaceWith(chosen.length
        ? el('span', {}, label, !isMany && first.note ? el('small', {}, first.note) : null)
        : el('span', { class: 'is-blank' }, box.dataset.placeholder));
      if (!isMany) return;
      chips.hidden = chosen.length === 0;
      chips.replaceChildren(...chosen.map((item) => el('span', { class: 'dk-chosen' }, item.label, button.disabled ? null : el('button', {
        type: 'button', icon: 'close', 'aria-label': say('Remove :name', { name: item.label }),
        onclick: () => { chosen = chosen.filter((other) => other !== item); paint(); button.focus(); changed(); },
      }))));
    };
    const toggle = (item) => {
      const has = chosen.some((other) => other.value === item.value);
      if (isMany) chosen = has ? chosen.filter((other) => other.value !== item.value) : [...chosen, item];
      else chosen = [item];
      paint();
      changed();
      if (!isMany) { closePop(); button.focus(); }
    };

    button.addEventListener('click', () => {
      if (button.classList.contains('is-open')) return void closePop();
      const list = el('div', { class: 'dk-pop__list dk-form__list dk-pop__list--short' }, el('p', { class: 'dk-pop__note' }, say('Loading…')));
      let timer;
      let turn = 0;
      let choices = [];
      let typed = '';
      const show = () => {
        const focused = document.activeElement?.dataset?.value;
        const top = list.scrollTop;
        const items = typed ? choices : [...chosen.filter((item) => !choices.some((choice) => choice.value === item.value)), ...choices];
        list.replaceChildren(...items.map((item) => {
          const isOn = chosen.some((other) => other.value === item.value);
          return el('button', {
            type: 'button', class: 'dk-option', role: isMany ? 'checkbox' : 'radio', 'data-value': item.value, 'aria-checked': String(isOn),
            onclick: () => { toggle(item); if (isMany) show(); },
          }, isMany ? el('i', { class: 'dk-option__box', icon: 'check' }) : null,
          el('span', {}, item.label), item.note ? el('small', {}, item.note) : null, isMany ? null : el('i', { class: 'dk-option__tick', icon: 'check' }));
        }), items.length ? '' : el('p', { class: 'dk-pop__note' }, typed ? say('Nothing found for ":text"', { text: typed }) : say('There is nothing to pick yet.')));
        if (focused != null) list.querySelector(`[data-value="${CSS.escape(focused)}"]`)?.focus();
        list.scrollTop = top;
      };
      const search = async () => {
        const mine = ++turn;
        try {
          const data = await load('choices', { name: entry.dataset.field, key: schema.record, search: typed }, pop.abort.signal);
          if (mine !== turn) return;
          choices = data.choices;
          show();
        } catch (error) {
          if (error.name !== 'AbortError' && mine === turn) list.replaceChildren(el('p', { class: 'dk-pop__note' }, say('The list could not be loaded.')));
        }
      };
      const finder = searchBox(say('Search :names', { names: inside(entry.dataset.label) }), (text) => { typed = text; clearTimeout(timer); timer = setTimeout(search, 160); });
      const clear = isRequired || isMany || !chosen.length ? null : el('div', { class: 'dk-pop__foot' }, el('button', {
        type: 'button', class: 'dk-text-button', onclick: () => { chosen = []; paint(); closePop(); button.focus(); changed(); },
      }, say('Clear')));
      const pop = openPop(button, [finder, list, clear], { label: entry.dataset.label, width: Math.max(260, button.offsetWidth) });
      finder.querySelector('input').focus();
      search();
    });
    if (isMany) box.append(chips);
    paint();
    return {
      get, focus: () => button.focus(), mark: button,
      set: (value) => { chosen = value; paint(); },
      settle: (saved, isTouched) => { if (!isTouched) { chosen = saved; paint(); } return saved.map((item) => item.value).sort(); },
    };
  }

  function dateKind(entry, changed) {
    const box = entry.querySelector('[data-control]');
    const button = entry.querySelector('[data-calendar]');
    const hasTime = 'time' in box.dataset;
    const day = () => (dayOf(box.value.slice(0, 10)) ? box.value.slice(0, 10) : '');
    button.addEventListener('click', () => {
      if (box.parentElement.classList.contains('is-open')) return void closePop();
      const month = dayOf(day()) || new Date();
      month.setDate(1);
      const time = hasTime ? el('input', { type: 'time', value: box.value.slice(11, 16) || '00:00', 'aria-label': say('Time'), oninput: () => { if (day() && time.value) { box.value = `${day()} ${time.value}`; changed(); } } }) : null;
      const choose = (text) => {
        box.value = hasTime ? `${text} ${time.value || '00:00'}` : text;
        changed();
        if (hasTime) calendar.paint();
        else { closePop(); box.focus(); }
      };
      const calendar = monthView({ month, range: () => [day(), day()], choose });
      const now = () => {
        const date = new Date();
        month.setFullYear(date.getFullYear(), date.getMonth(), 1);
        if (time) time.value = `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
        choose(dayText(date));
      };
      const pop = openPop(box.parentElement, [
        el('div', { class: 'dk-date__calendar' }, calendar.head, calendar.days, time ? el('label', { class: 'dk-input dk-date__time' }, el('i', { icon: 'clock' }).firstChild, time) : null),
        el('div', { class: 'dk-pop__foot' },
          el('button', { type: 'button', class: 'dk-text-button', onclick: now }, hasTime ? say('Now') : say('Today')),
          el('button', { type: 'button', class: 'dk-text-button dk-text-button--quiet', onclick: () => { box.value = ''; closePop(); box.focus(); changed(); } }, say('Clear'))),
      ], { label: entry.dataset.label, width: 290, back: button });
      calendar.paint();
      pop.node.querySelector('.dk-days [tabindex="0"]').focus();
    });
    return { get: () => plain(box.value).replace('T', ' '), set: (value) => { box.value = value; }, focus: () => box.focus(), mark: box };
  }

  const upload = (name, file, onprogress, stopped) => sendFile(`${schema.url}/upload?${new URLSearchParams({ name, key: schema.record })}`, file, { onprogress, stops: [stopped, signal] });

  const typeOf = (name) => (name.includes('.') ? name.split('.').pop().toLowerCase() : '');

  function fileKind(entry, changed) {
    const box = entry.querySelector('[data-control]');
    const pick = box.querySelector('.dk-file__pick');
    const { types, limit, tooLarge, wrongType, note } = box.dataset;
    const name = entry.dataset.field;
    const isLocked = pick.disabled;
    const library = JSON.parse(box.dataset.library || 'null');
    const chooser = el('input', { type: 'file', accept: types.split(',').map((type) => `.${type}`).join(','), hidden: true, onchange: () => { if (chooser.files[0]) send(chooser.files[0]); chooser.value = ''; } });
    let state = JSON.parse(box.dataset.state);
    let sending = null;
    let preview = '';

    const address = () => (state.web ? state.value : preview || (state.value && !state.value.startsWith('desk:') && (schema.copied || !isNew) ? `${schema.copied || schema.submit}/file?${new URLSearchParams({ name, v: state.value })}` : ''));
    const forget = () => { if (preview.startsWith('blob:')) URL.revokeObjectURL(preview); preview = ''; };
    const paint = () => {
      box.classList.toggle('is-filled', state.value !== '' || sending !== null);
      if (sending) {
        const bar = el('i', { style: `width:${Math.round(sending.part * 100)}%` });
        sending.bar = bar;
        return void box.replaceChildren(chooser, el('div', { class: 'dk-file__item' },
          el('span', { class: 'dk-file__type', icon: 'file' }),
          el('div', { class: 'dk-file__text' }, el('strong', {}, sending.name), el('div', { class: 'dk-file__bar', role: 'progressbar', 'aria-label': say('Sending :file', { file: sending.name }) }, bar)),
          el('button', { type: 'button', class: 'dk-round', icon: 'close', 'aria-label': say('Stop'), onclick: stop })));
      }
      if (!state.value) {
        pick.replaceChildren(el('i', { icon: 'upload' }).firstChild, el('span', {}, el('strong', {}, say('Choose a file')), ' ', say('or drop it here')), el('small', {}, note));
        return void box.replaceChildren(...[chooser, pick, library && el('button', { type: 'button', class: 'dk-file__library', icon: 'image', onclick: browse }, say('Choose from the media library'))].filter(Boolean));
      }
      const url = address();
      const open = (...children) => (url ? el('a', { href: url, target: '_blank', rel: 'noopener' }, children) : el('span', {}, children));
      box.replaceChildren(chooser,
        state.image && url ? el('a', { class: 'dk-file__picture', href: url, target: '_blank', rel: 'noopener', 'aria-label': say('Open :name', { name: state.name }) }, el('img', { src: url, alt: '' })) : null,
        el('div', { class: 'dk-file__item' },
          state.image && url ? null : el('span', { class: 'dk-file__type', icon: state.image ? 'image' : 'file' }),
          el('div', { class: 'dk-file__text' }, open(el('strong', {}, state.name)), el('small', {}, state.size || (state.web ? say('On another site') : say('This file is missing')))),
          isLocked ? null : el('button', { type: 'button', class: 'dk-button', 'data-file-replace': true, 'aria-haspopup': library ? 'dialog' : null, onclick: replace }, say('Replace')),
          isLocked ? null : el('button', { type: 'button', class: 'dk-round', icon: 'trash', 'aria-label': say('Remove :name', { name: state.name }), title: say('Remove'), onclick: () => { forget(); state = { value: '' }; paint(); changed(); pick.focus(); } })));
    };
    const browse = async () => {
      closePop();
      const [file] = await pickMedia(library, { types: types.split(','), title: say('Choose :name', { name: inside(entry.dataset.label) }) });
      if (!file) return;
      if (file.bytes > Number(limit)) return void fail(tooLarge);
      sending?.abort.abort();
      sending = null;
      forget();
      state = { value: `media:${file.id}`, name: file.name, size: file.size, image: file.image, web: false };
      preview = file.url;
      paint();
      changed();
      box.querySelector('[data-file-replace]').focus();
    };
    const replace = (event) => {
      if (!library) return void chooser.click();
      const button = event.currentTarget;
      if (button.classList.contains('is-open')) return void closePop();
      const option = (icon, label, onclick) => el('button', { type: 'button', class: 'dk-option', onclick }, el('i', { icon }).firstChild, el('span', {}, label));
      openPop(button, el('div', { class: 'dk-pop__list' },
        option('upload', say('Send another file'), () => { closePop(); chooser.click(); }),
        option('image', say('Media library'), browse)), { label: say('Replace') }).node.querySelector('button').focus();
    };
    const stop = () => {
      sending?.abort.abort();
      sending = null;
      paint();
      changed();
      (box.querySelector('[data-file-replace]') || pick).focus();
    };
    const fail = (message) => { changed(); setError(fields.get(name), message); };
    const send = async (file) => {
      if (!types.split(',').includes(typeOf(file.name))) return void fail(wrongType);
      if (file.size > Number(limit)) return void fail(tooLarge);
      sending?.abort.abort();
      const mine = sending = { name: file.name, part: 0, abort: new AbortController() };
      paint();
      changed();
      let problem = '';
      try {
        const next = await upload(name, file, (part) => { mine.part = part; if (mine.bar) mine.bar.style.width = `${Math.round(part * 100)}%`; }, mine.abort.signal);
        if (sending !== mine) return;
        forget();
        state = next;
        if (next.image) preview = URL.createObjectURL(file);
      } catch (error) {
        if (sending !== mine) return;
        problem = error.message;
      }
      sending = null;
      paint();
      if (problem) fail(problem);
      else changed();
      (box.querySelector('[data-file-replace]') || pick).focus();
    };

    if (!isLocked) {
      pick.addEventListener('click', () => chooser.click());
      let depth = 0;
      const over = (is) => box.classList.toggle('is-over', is);
      box.addEventListener('dragenter', (event) => { if (event.dataTransfer?.types.includes('Files')) { depth++; over(true); } });
      box.addEventListener('dragleave', () => { depth = Math.max(0, depth - 1); if (!depth) over(false); });
      box.addEventListener('dragover', (event) => event.preventDefault());
      box.addEventListener('drop', (event) => {
        event.preventDefault();
        depth = 0;
        over(false);
        const [file] = event.dataTransfer.files;
        if (file) send(file);
      });
    }
    paint();
    return {
      get: () => state.value,
      settle: (saved, isTouched) => { if (!isTouched) { state = saved; paint(); } return saved.value; },
      focus: () => (box.querySelector('[data-file-replace]') || pick).focus(),
      mark: pick,
      problem: () => (sending ? say('Wait until the file is sent.') : ''),
    };
  }

  const richKind = (entry, changed) => window.Desk.editor(entry, changed, { upload, typeOf, fail: (message) => setError(fields.get(entry.dataset.field), message) });

  const kinds = { ...window.Desk.kinds, file: fileKind, rich: richKind, toggle: toggleKind, radio: radioKind, select: selectKind, relation: relationKind, date: dateKind };
  const make = (entry, changed) => (kinds[entry.dataset.type] || textKind)(entry, changed, { make, textKind, searchBox });
  const fields = new Map([...form.querySelectorAll('[data-field]')].map((entry) => {
    const name = entry.dataset.field;
    const kind = make(entry, () => change(name));
    return [name, { ...kind, entry, when: JSON.parse(entry.dataset.when || 'null'), error: entry.querySelector('.dk-entry__error') }];
  }));
  const read = () => Object.fromEntries([...fields].map(([name, field]) => [name, field.get()]));
  let before = read();

  /* What is shown and what has changed */

  function isShown(field) {
    if (!field.when) return true;
    const other = fields.get(field.when.field);
    return isShown(other) && [other.get()].flat().some((value) => field.when.values.includes(value));
  }

  const isDirty = () => [...fields].some(([name, field]) => !same(field.get(), before[name]) || field.problem?.());

  function paint() {
    fields.forEach((field) => { field.entry.hidden = !isShown(field); });
    const dirty = isDirty();
    if (find('state')) {
      find('state').textContent = isSaving ? say('Saving…') : dirty && !isNew ? say('Unsaved changes') : '';
      find('state').classList.toggle('is-dirty', dirty && !isNew && !isSaving);
    }
    form.querySelectorAll('[data-dk-submit]').forEach((button) => { button.disabled = isSaving || (!isNew && !dirty); });
    if (find('discard')) {
      find('discard').hidden = !dirty;
      find('discard').disabled = isSaving;
    }
  }

  function setError(field, message) {
    field.error.textContent = message;
    field.error.hidden = !message;
    if (message) field.mark.setAttribute('aria-invalid', 'true');
    else field.mark.removeAttribute('aria-invalid');
  }

  function change(name) {
    setError(fields.get(name), '');
    writeSlugs(name);
    paint();
  }

  form.addEventListener('input', (event) => {
    const name = event.target.closest('[data-field]')?.dataset.field;
    if (name) change(name);
  }, { signal });

  /* A slug follows its source until somebody writes one */

  const slugs = [...form.querySelectorAll('[data-slug]')].filter((box) => !box.closest('[data-cell]')).map((box) => ({ box, name: box.closest('[data-field]').dataset.field, source: box.dataset.slug, isOwn: box.value !== '' && !schema.copied }));
  const slugOf = (text) => text.normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-|-$/g, '');

  function writeSlugs(name) {
    slugs.forEach((slug) => {
      if (slug.name === name) slug.isOwn = slug.box.value !== '';
      if (slug.source !== name || slug.isOwn) return;
      const limit = slug.box.maxLength > 0 ? slug.box.maxLength : undefined;
      slug.box.value = slugOf(fields.get(name).get()).slice(0, limit);
      setError(fields.get(slug.name), '');
    });
  }

  /* Sending */

  function leave(url, message = '', undo = []) {
    isLeaving = true;
    if (message) memory.set('desk-flash', message);
    if (undo?.length) memory.set('desk-undo', undo.join(','));
    location.assign(url);
  }

  function showErrors(errors, message) {
    fields.forEach((field, name) => setError(field, errors[name] || ''));
    const [first] = [...fields.entries()].filter(([name]) => errors[name]);
    toast(message, 'danger');
    first?.[1].focus();
    first?.[1].entry.scrollIntoView({ block: 'center' });
  }

  async function save(again = false, force = false) {
    if (isSaving || (!isNew && !isDirty())) return;
    closePop();
    const shown = [...fields].filter(([, field]) => isShown(field));
    const wrong = Object.fromEntries(shown.map(([name, field]) => [name, field.problem?.() || '']).filter(([, problem]) => problem));
    if (Object.keys(wrong).length) return void showErrors(wrong, say('One field needs your attention.'));

    const sent = read();
    const focused = document.activeElement;
    isSaving = true;
    hold(true);
    paint();
    let answer;
    try {
      answer = await post(schema.submit, { values: Object.fromEntries(shown.map(([name]) => [name, sent[name]])), versions, force });
    } catch {
      answer = { status: 0, data: { message: say('There is no connection. Nothing was saved.') } };
    }
    isSaving = false;
    hold(false);
    if (modal) focused?.focus();
    paint();
    const { status, data } = answer;

    if (status === 409) {
      if (await ask({ title: say('Changed by somebody else'), text: `${data.message} ${say('Do you want to replace it with what you wrote?')}`, button: say('Replace it') })) save(again, true);
      return;
    }
    if (data.errors) return void showErrors(data.errors, data.message);
    if (status < 200 || status > 299) return void toast(data.message, 'danger');
    if (modal) return void modal.saved(data, again);
    if (data.url) return void leave(again ? location.href : data.url, data.message);

    versions = data.versions;
    schema.actions = data.actions;
    fields.forEach((field, name) => {
      setError(field, '');
      const isTouched = !same(field.get(), sent[name]);
      if (field.settle) return void (before[name] = field.settle(data.values[name], isTouched));
      const typed = isTouched ? field.get() : null;
      field.set(data.values[name]);
      before[name] = field.get();
      if (isTouched) field.set(typed);
    });
    Object.entries(data.details).forEach(([name, html]) => { form.querySelector(`[data-detail="${CSS.escape(name)}"]`).innerHTML = html; });
    find('title').textContent = data.title;
    document.title = document.title.replace(/^.* - /s, `${data.title} - `);
    toast(data.message);
    paint();
  }

  async function runAction(name) {
    const action = schema.actions[name];
    if (isDirty()) return void toast(say('Save or discard your changes first.'), 'danger');
    if (action.question != null && !(await ask({ title: action.label, text: action.question, button: action.label, danger: action.danger }))) return;
    const { status, data } = await post(`${schema.submit}/run`, { name }).catch(() => ({ status: 0, data: { message: say('There is no connection. Nothing was changed.') } }));
    if (status === 200) leave(data.url, data.message, data.undo);
    else toast(data.message, 'danger');
  }

  async function discard() {
    if (!(await ask({ title: say('Discard your changes?'), text: say('The form goes back to what was saved last.'), button: say('Discard'), danger: true }))) return;
    leave(location.href);
  }

  /* Events of the page */

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    save();
  }, { signal });
  form.querySelector('[data-dk-submit="again"]')?.addEventListener('click', () => save(true), { signal });
  find('discard')?.addEventListener('click', discard);
  const listed = () => Object.entries(schema.actions).filter(([name]) => !form.querySelector(`[data-dk-do="${CSS.escape(name)}"]`));
  const duplicate = () => {
    if (isDirty()) return void toast(say('Save or discard your changes first.'), 'danger');
    leave(schema.duplicate);
  };
  find('actions')?.addEventListener('click', (event) => {
    const button = event.currentTarget;
    if (button.classList.contains('is-open')) return void closePop();
    const pop = openPop(button, [el('div', { class: 'dk-pop__list' }, schema.duplicate ? el('button', {
      type: 'button', class: 'dk-option', onclick: () => { closePop(); duplicate(); },
    }, el('i', { icon: 'copy' }).firstChild, el('span', {}, say('Duplicate'))) : null, listed().map(([name, action]) => el('button', {
      type: 'button', class: `dk-option${action.danger ? ' is-danger' : ''}`, onclick: () => { closePop(); runAction(name); },
    }, el('i', { icon: action.icon || 'right' }).firstChild, el('span', {}, action.label))))], { label: say('Actions') });
    pop.node.querySelector('button')?.focus();
  });
  if (find('actions')) find('actions').hidden = !schema.duplicate && listed().length === 0;

  find('history')?.addEventListener('click', () => window.Desk.openHistory({
    url: schema.submit,
    isBusy: isDirty,
    done: (message) => { leave(location.href, message); return false; },
  }));

  form.querySelectorAll('[data-dk-do]').forEach((button) => button.addEventListener('click', () => runAction(button.dataset.dkDo)));

  find('print')?.addEventListener('click', () => window.print());

  const faces = [...form.querySelectorAll('[data-dk-face]')];
  const openFace = (chosen) => {
    faces.forEach((tab) => {
      const isOn = tab === chosen;
      tab.setAttribute('aria-selected', String(isOn));
      tab.tabIndex = isOn ? 0 : -1;
      isOn ? tab.setAttribute('aria-current', 'true') : tab.removeAttribute('aria-current');
      document.getElementById(tab.getAttribute('aria-controls')).hidden = !isOn;
    });
    const address = new URL(location.href);
    address.searchParams.set('tab', chosen.dataset.dkFace);
    history.replaceState(history.state, '', address);
  };
  faces.forEach((tab, place) => {
    tab.tabIndex = tab.getAttribute('aria-selected') === 'true' ? 0 : -1;
    tab.addEventListener('click', (event) => {
      if (event.ctrlKey || event.metaKey || event.shiftKey) return;
      event.preventDefault();
      openFace(tab);
    });
    tab.addEventListener('keydown', (event) => {
      const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key] * (window.Desk.isMirrored ? -1 : 1);
      if (!step) return;
      event.preventDefault();
      const next = faces[(place + step + faces.length) % faces.length];
      openFace(next);
      next.focus();
    });
  });

  form.addEventListener('click', (event) => {
    const button = event.target.closest('[data-reveal]');
    if (!button) return;
    const box = button.parentElement.querySelector('input');
    const isOpen = box.type === 'password';
    box.type = isOpen ? 'text' : 'password';
    button.setAttribute('aria-pressed', String(isOpen));
    button.setAttribute('aria-label', isOpen ? say('Hide the password') : say('Show the password'));
  }, { signal });
  document.addEventListener('keydown', (event) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's' && topDialog() === form.closest('dialog')) {
      event.preventDefault();
      if (find('submit')) save();
    }
  }, { signal });
  ['dragover', 'drop'].forEach((name) => window.addEventListener(name, (event) => { if (event.dataTransfer?.types.includes('Files')) event.preventDefault(); }, { signal }));
  window.addEventListener('beforeunload', (event) => { if (!isLeaving && fields.size && isDirty()) event.preventDefault(); }, { signal });
  window.addEventListener('pageshow', (event) => { if (event.persisted) isLeaving = false; }, { signal });

  if (find('list')) find('list').href += memory.get(`desk-list:${schema.url}`) || '';
  if (isNew) [...fields.values()].find((field) => !field.mark.disabled)?.focus();
  paint();
  return { isDirty, isSaving: () => isSaving, stop: () => alive.abort() };
};

if (document.querySelector('[data-dk-form]')) window.Desk.form = window.Desk.mount(document.querySelector('[data-dk-form]'), window.Desk.schema);
