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
  let doing = '';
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

  const draft = (isNew && schema.draft) || null;
  const waiting = (token) => (draft ? `${schema.url}/draft/file?${new URLSearchParams({ v: token })}` : '');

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
    let preview = state.preview || '';

    const address = () => (state.web ? state.value : preview || (state.value?.startsWith('desk:') ? waiting(state.value) : '') || (state.value && !state.value.startsWith('desk:') && (schema.copied || !isNew) ? `${schema.copied || schema.submit}/file?${new URLSearchParams({ name, v: state.value })}` : ''));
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

  const richKind = (entry, changed) => window.Desk.editor(entry, changed, { upload, typeOf, waiting, fail: (message) => setError(fields.get(entry.dataset.field), message) });

  const kinds = { ...window.Desk.kinds, file: fileKind, rich: richKind, toggle: toggleKind, radio: radioKind, select: selectKind, relation: relationKind, date: dateKind };
  const make = (entry, changed) => (kinds[entry.dataset.type] || textKind)(entry, changed, { make, textKind, searchBox });
  const whensOf = (section) => JSON.parse(section?.dataset.whens || '[]');
  const fields = new Map([...form.querySelectorAll('[data-field]')].map((entry) => {
    const name = entry.dataset.field;
    const kind = make(entry, () => change(name));
    const when = JSON.parse(entry.dataset.when || 'null');
    return [name, { ...kind, entry, whens: [...(when ? [when] : []), ...whensOf(entry.closest('[data-whens]'))], error: entry.querySelector('.dk-entry__error') }];
  }));
  const read = () => Object.fromEntries([...fields].map(([name, field]) => [name, field.get()]));
  let before = read();

  /* What is shown and what has changed */

  function isShown(field) {
    return field.whens.every((when) => {
      const other = fields.get(when.field);
      return isShown(other) && [other.get()].flat().some((value) => when.values.includes(value));
    });
  }

  const isDirty = () => [...fields].some(([name, field]) => !same(field.get(), before[name]) || field.problem?.());

  function paint() {
    fields.forEach((field) => { field.entry.hidden = !isShown(field); });
    form.querySelectorAll('[data-whens]').forEach((section) => { section.hidden = !isShown({ whens: whensOf(section) }); });
    paintSteps();
    const dirty = isDirty();
    if (find('state')) {
      find('state').textContent = isSaving ? doing : dirty && !isNew ? say('Unsaved changes') : isKept && !dirty ? say('Draft saved') : '';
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
    keepSoon();
  }

  form.addEventListener('input', (event) => {
    const name = event.target.closest('[data-field]')?.dataset.field;
    if (name) change(name);
  }, { signal });

  /* A slug follows its source until somebody writes one */

  const slugs = [...form.querySelectorAll('[data-slug]')].filter((box) => !box.closest('[data-cell]')).map((box) => ({ box, name: box.closest('[data-field]').dataset.field, source: box.dataset.slug, isOwn: box.value !== '' && !schema.copied && !(draft && box.value === slugOf(fields.get(box.dataset.slug)?.get() || '')) }));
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

  /* Steps. A new row takes them one by one, and a row that exists has them all open. */

  const nav = find('steps');
  const steps = nav ? [...nav.querySelectorAll('[data-dk-step]')].map((tab) => {
    const panel = form.querySelector(`[data-dk-panel="${tab.dataset.dkStep}"]`);
    return { key: tab.dataset.dkStep, tab, panel, names: [...fields].filter(([, field]) => panel.contains(field.entry)).map(([name]) => name) };
  }) : [];
  const isGuided = isNew && steps.length > 0;
  const done = new Set();
  let current = steps[0] || null;
  let isReturning = false;
  const shownSteps = () => steps.filter((step) => step.key === 'review' || step.names.some((name) => fields.get(name).entry.dataset.type !== 'hidden' && isShown(fields.get(name))));
  const isLast = () => !isGuided || current === shownSteps().at(-1);
  const back = isGuided ? el('button', { type: 'button', class: 'dk-button', 'data-dk-back': '', 'aria-label': say('Back'), onclick: () => { const shown = shownSteps(); go(shown[shown.indexOf(current) - 1]); } }, el('i', { icon: 'arrow-left' }).firstChild, el('span', {}, say('Back'))) : null;
  const next = isGuided ? el('button', { type: 'button', class: 'dk-button dk-button--main', 'data-dk-next': '', onclick: () => forward() }) : null;

  function paintSteps() {
    if (!nav) return;
    const shown = shownSteps();
    if (!shown.includes(current)) [current] = shown;
    const place = shown.indexOf(current);
    steps.forEach((step) => {
      const at = shown.indexOf(step);
      step.tab.parentElement.hidden = at < 0;
      step.panel.hidden = step !== current;
      step.tab.disabled = isGuided && !shown.slice(0, Math.max(0, at)).every((other) => done.has(other));
      step.tab.classList.toggle('is-done', isGuided && done.has(step) && step !== current);
      step.tab.classList.toggle('is-wrong', step.names.some((name) => !fields.get(name).error.hidden));
      step === current ? step.tab.setAttribute('aria-current', 'step') : step.tab.removeAttribute('aria-current');
    });
    const now = say('Step :now of :all', { now: number.format(place + 1), all: number.format(shown.length) });
    if (find('now').textContent !== now) find('now').textContent = now;
    if (!isGuided) return;
    back.hidden = place <= 0;
    next.hidden = isLast();
    next.textContent = isReturning ? say('Back to the review') : say('Next');
    back.disabled = next.disabled = isSaving;
    form.querySelectorAll('[data-dk-submit]').forEach((button) => { button.hidden = !isLast(); });
  }

  function go(step, hasFocus = true) {
    if (!step || isSaving) return;
    closePop();
    if (step.key === 'review') isReturning = false;
    else if (current?.key === 'review') isReturning = true;
    current = step;
    isMoved = true;
    paint();
    keepSoon();
    (form.querySelector('.dk-resume') || nav).scrollIntoView({ block: 'start' });
    step.tab.scrollIntoView({ block: 'nearest', inline: 'center' });
    if (!hasFocus) return;
    if (step.key === 'review') {
      step.panel.tabIndex = -1;
      step.panel.focus({ preventScroll: true });
    }
    else firstField()?.focus();
  }

  const firstField = () => [...fields.values()].find((field) => !field.mark.disabled && isShown(field) && (!current || current.panel.contains(field.entry)));

  async function forward(target = null) {
    if (isSaving) return;
    const shown = shownSteps();
    const step = current;
    const wanted = target || (isReturning ? shown.at(-1) : shown[shown.indexOf(step) + 1]);
    const isReview = wanted.key === 'review';
    const values = shownFields();
    const wrong = problemsOf(isReview ? values : values.filter(([name]) => step.names.includes(name)));
    if (Object.keys(wrong).length) return void showErrors(wrong, say('One field needs your attention.'));

    step.panel.inert = true;
    const { status, data } = await deliver(`${schema.url}/check`, { name: isReview ? 'review' : step.key, original: schema.original || '', values: valuesOf(values) }, say('Checking…'));
    step.panel.inert = false;
    if (signal.aborted) return;
    if (data.errors) return void showErrors(data.errors, data.message);
    if (status !== 200) return void toast(data.message, 'danger');
    (isReview ? shown.slice(0, -1) : [step]).forEach((other) => done.add(other));
    if (isReview) {
      wanted.panel.innerHTML = data.html.replaceAll(/ src="(desk:[^"]*)"/g, ' data-token="$1"');
      wanted.panel.querySelectorAll('img[data-token]').forEach((image) => {
        image.src = form.querySelector(`.dk-step:not([data-dk-panel="review"]) img[data-token="${CSS.escape(image.dataset.token)}"]`)?.src || waiting(image.dataset.token);
      });
    }
    go(wanted);
  }

  nav?.addEventListener('click', (event) => {
    const step = steps.find(({ tab }) => tab === event.target.closest('[data-dk-step]'));
    if (!step || step === current || isSaving) return;
    if (isGuided && current.key !== 'review' && steps.indexOf(step) > steps.indexOf(current)) forward(step);
    else go(step);
  }, { signal });
  if (isGuided) {
    const submit = find('submit');
    submit.before(back, next);
    signal.addEventListener('abort', () => { back.remove(); next.remove(); });
    form.addEventListener('click', (event) => {
      const button = event.target.closest('[data-dk-to]');
      if (button) go(steps.find((step) => step.key === button.dataset.dkTo));
    }, { signal });
  }

  /* What somebody filled in is kept until the row is created */

  let isMoved = false;
  let isKept = false;
  let keeping = null;
  let timer = 0;
  const stepKey = () => (current?.key === 'review' ? steps.filter((step) => done.has(step)).at(-1)?.key : current?.key) || '';
  const sendDraft = (extra) => {
    const values = read();
    isMoved = false;
    return post(`${schema.url}/draft`, { values, step: stepKey() }, extra).catch(() => ({ status: 0, data: {} })).then(({ status, data }) => {
      if (status === 200) { before = values; isKept = data.kept; }
      return status === 200;
    });
  };
  const keepSoon = () => {
    if (!draft) return;
    clearTimeout(timer);
    timer = setTimeout(keep, 1200);
  };

  /** Keep the draft now, and tell if nothing would be lost by leaving. */
  async function keep() {
    clearTimeout(timer);
    if (keeping) await keeping;
    if (!draft || isSaving || signal.aborted) return false;
    if (isDirty() || isMoved) {
      keeping = sendDraft();
      await keeping;
      keeping = null;
      if (!signal.aborted) paint();
    }
    return !isDirty();
  }

  /** Send the draft while the page goes away. A browser takes only so much at that moment. */
  function keepAtOnce() {
    if (!draft || isLeaving || isSaving || signal.aborted || !(isDirty() || isMoved)) return;
    clearTimeout(timer);
    const values = read();
    if (new Blob([JSON.stringify(values)]).size > 60000) return;
    const last = before;
    before = values;
    sendDraft({ keepalive: true }).then((isSent) => { if (!isSent) before = last; });
  }

  async function startOver() {
    if (!(await ask({ title: say('Start over?'), text: say('What you filled in so far will be removed.'), button: say('Start over'), danger: true }))) return;
    clearTimeout(timer);
    if (keeping) await keeping;
    const { status, data } = await post(`${schema.url}/draft/delete`, {}).catch(() => ({ status: 0, data: { message: say('There is no connection. Nothing was changed.') } }));
    if (status !== 200) return void toast(data.message, 'danger');
    isLeaving = true;
    if (modal) modal.restart();
    else leave(location.href);
  }

  if (draft) {
    signal.addEventListener('abort', () => clearTimeout(timer));
    window.addEventListener('pagehide', keepAtOnce, { signal });
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') keepAtOnce(); }, { signal });
  }
  if (draft?.saved) {
    (modal ? form.querySelector('.dk-modal') : form.querySelector('.dk-record__main')).prepend(el('div', { class: 'dk-resume' },
      el('i', { icon: 'clock' }).firstChild, el('p', {}, el('b', {}, say('You can go on where you stopped.')), ' ', say('Last change: :time', { time: draft.saved })),
      el('button', { type: 'button', class: 'dk-text-button', onclick: startOver }, say('Start over'))));
    const shown = shownSteps();
    const at = shown.findIndex((step) => step.key === draft.step);
    if (at > 0) {
      shown.slice(0, at).forEach((step) => done.add(step));
      current = shown[at];
    }
  }

  /* Sending */

  const shownFields = () => [...fields].filter(([, field]) => isShown(field));
  const valuesOf = (some) => Object.fromEntries(some.map(([name, field]) => [name, field.get()]));
  const problemsOf = (some) => Object.fromEntries(some.map(([name, field]) => [name, field.problem?.() || '']).filter(([, problem]) => problem));

  async function deliver(url, body, what) {
    const focused = document.activeElement;
    doing = what;
    isSaving = true;
    hold(true);
    paint();
    let answer;
    try {
      answer = await post(url, body);
    } catch {
      answer = { status: 0, data: { message: say('There is no connection. Nothing was saved.') } };
    }
    isSaving = false;
    hold(false);
    if (modal) focused?.focus();
    paint();
    return answer;
  }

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
    const step = steps.find((item) => first && item.names.includes(first[0]));
    steps.filter((item) => item.names.some((name) => errors[name])).forEach((item) => done.delete(item));
    if (step && step !== current) go(step, false);
    paint();
    first?.[1].focus();
    first?.[1].entry.scrollIntoView({ block: 'center' });
  }

  async function save(again = false, force = false) {
    if (isSaving || (!isNew && !isDirty())) return;
    closePop();
    const shown = shownFields();
    const wrong = problemsOf(shown);
    if (Object.keys(wrong).length) return void showErrors(wrong, say('One field needs your attention.'));

    clearTimeout(timer);
    if (keeping) await keeping;
    const sent = read();
    const { status, data } = await deliver(schema.submit, { values: valuesOf(shown), versions, force }, say('Saving…'));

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
    isLast() ? save() : forward();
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
      if (!isLast()) keep().then((isSafe) => { if (isSafe) toast(say('Draft saved')); });
      else if (find('submit')) save();
    }
  }, { signal });
  ['dragover', 'drop'].forEach((name) => window.addEventListener(name, (event) => { if (event.dataTransfer?.types.includes('Files')) event.preventDefault(); }, { signal }));
  window.addEventListener('beforeunload', (event) => {
    keepAtOnce();
    if (!isLeaving && fields.size && isDirty()) event.preventDefault();
  }, { signal });
  window.addEventListener('pageshow', (event) => { if (event.persisted) isLeaving = false; }, { signal });

  if (find('list')) find('list').href += memory.get(`desk-list:${schema.url}`) || '';
  paint();
  form.classList.add('is-ready');
  if (isNew) firstField()?.focus();
  return { isDirty, keep, isKept: () => isKept, isSaving: () => isSaving, stop: () => alive.abort() };
};

if (document.querySelector('[data-dk-form]')) window.Desk.form = window.Desk.mount(document.querySelector('[data-dk-form]'), window.Desk.schema);
