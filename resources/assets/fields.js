(() => {
  'use strict';

  const { say, inside, dateWords, number, isMirrored, el, openPop, closePop, monthView, dayOf, dayText } = window.Desk;
  const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
  const two = (number) => String(number).padStart(2, '0');
  const between = (number, least, most) => Math.min(most, Math.max(least, number));

  /** Show what was saved, unless somebody went on writing. Get what counts as saved from now on. */
  const settle = (get, set) => (saved, isTouched) => {
    if (isTouched) return saved;
    if (!same(get(), saved)) set(saved);
    return get();
  };

  /* Fields with a panel to pick from */

  function picker(entry, changed, open, painted = () => {}) {
    const box = entry.querySelector('[data-control]');
    const button = entry.querySelector('[data-open]');
    const wrap = box.parentElement;
    const put = (value) => { box.value = value; painted(value); changed(); };
    const finish = (value) => { closePop(); put(value); box.focus(); };
    button.addEventListener('click', () => { if (wrap.classList.contains('is-open')) closePop(); else open({ box, wrap, button, put, finish }); });
    box.addEventListener('input', () => painted(box.value.trim()));
    painted(box.value);
    return { get: () => box.value.trim(), set: (value) => { box.value = value; painted(value); }, focus: () => box.focus(), mark: box };
  }

  const foot = (label, now, clear) => el('div', { class: 'dk-pop__foot' },
    el('button', { type: 'button', class: 'dk-text-button', onclick: now }, label),
    el('button', { type: 'button', class: 'dk-text-button dk-text-button--quiet', onclick: clear }, say('Clear')));

  const timeKind = (entry, changed) => picker(entry, changed, ({ box, wrap, button, put, finish }) => {
    const parts = () => /^(\d{1,2}):(\d{2})$/.exec(box.value.trim())?.slice(1) || ['', ''];
    const step = Number(box.dataset.step) || 5;
    const column = (label, amount, by, choose) => {
      const list = el('div', { role: 'radiogroup', 'aria-label': label }, Array.from({ length: Math.ceil(amount / by) }, (_, index) => el('button', { type: 'button', class: 'dk-option', role: 'radio', 'data-part': two(index * by), onclick: () => choose(two(index * by)) }, two(index * by))));
      list.addEventListener('keydown', (event) => {
        const move = { ArrowUp: -1, ArrowDown: 1 }[event.key];
        const other = { [isMirrored ? 'ArrowRight' : 'ArrowLeft']: 'previousElementSibling', [isMirrored ? 'ArrowLeft' : 'ArrowRight']: 'nextElementSibling' }[event.key];
        if (!move && !other) return;
        event.preventDefault();
        event.stopPropagation();
        const all = [...list.children];
        const next = move ? all[(all.indexOf(event.target) + move + all.length) % all.length] : list[other]?.querySelector('[aria-checked="true"]') || list[other]?.firstElementChild;
        next?.focus();
      });
      return list;
    };
    const hours = column(say('Hours'), 24, 1, (hour) => { put(`${hour}:${parts()[1] || '00'}`); paint(); });
    const minutes = column(say('Minutes'), 60, step, (minute) => finish(`${parts()[0].padStart(2, '0')}:${minute}`));
    const paint = () => [hours, minutes].forEach((list, index) => [...list.children].forEach((item) => item.setAttribute('aria-checked', String(item.dataset.part === parts()[index].padStart(2, '0') && parts()[index] !== ''))));
    openPop(wrap, [el('div', { class: 'dk-time' }, hours, minutes), foot(say('Now'), () => { const now = new Date(); finish(`${two(now.getHours())}:${two(now.getMinutes())}`); }, () => finish(''))], { label: entry.dataset.label, width: 220, back: button });
    paint();
    [hours, minutes].forEach((list) => { const item = list.querySelector('[aria-checked="true"]'); if (item) list.scrollTop = item.offsetTop - list.offsetTop - 70; });
    (hours.querySelector('[aria-checked="true"]') || hours.firstElementChild).focus({ preventScroll: true });
  });

  const monthKind = (entry, changed) => picker(entry, changed, ({ box, wrap, button, finish }) => {
    const chosen = /^\d{4}-(0[1-9]|1[0-2])$/.test(box.value.trim()) ? box.value.trim() : '';
    const today = dayText(new Date()).slice(0, 7);
    let year = Number((chosen || today).slice(0, 4));
    const title = el('strong', { 'aria-live': 'polite' });
    const list = el('div', { class: 'dk-months' });
    const paint = () => {
      title.textContent = String(year);
      list.replaceChildren(...Array.from({ length: 12 }, (_, index) => {
        const value = `${String(year).padStart(4, '0')}-${two(index + 1)}`;
        const date = new Date(2000, index, 1);
        return el('button', { type: 'button', class: value === today ? 'is-today' : '', 'aria-pressed': String(value === chosen), 'aria-label': `${dateWords(date, { month: 'long' })} ${year}`, onclick: () => finish(value) }, dateWords(date, { month: 'short' }));
      }));
    };
    const step = (by) => { year = between(year + by, 1, 9999); paint(); };
    list.addEventListener('keydown', (event) => {
      const move = { ArrowLeft: isMirrored ? 1 : -1, ArrowRight: isMirrored ? -1 : 1, ArrowUp: -3, ArrowDown: 3 }[event.key];
      if (!move) return;
      event.preventDefault();
      event.stopPropagation();
      const next = [...list.children].indexOf(event.target) + move;
      if (next < 0 || next > 11) step(Math.sign(move));
      list.children[(next + 12) % 12].focus();
    });
    openPop(wrap, [el('div', { class: 'dk-date__calendar' }, el('div', { class: 'dk-date__month' },
      el('button', { type: 'button', class: 'dk-round', icon: 'left', 'aria-label': say('Previous year'), onclick: () => step(-1) }), title,
      el('button', { type: 'button', class: 'dk-round', icon: 'right', 'aria-label': say('Next year'), onclick: () => step(1) })), list), foot(say('This month'), () => finish(today), () => finish(''))], { label: entry.dataset.label, width: 270, back: button });
    paint();
    (list.querySelector('[aria-pressed="true"]') || list.querySelector('.is-today') || list.firstElementChild).focus();
  });

  const monday = (date) => new Date(date.getFullYear(), date.getMonth(), date.getDate() - ((date.getDay() + 6) % 7));
  const weekOf = (date) => {
    const thursday = monday(date);
    thursday.setDate(thursday.getDate() + 3);
    const first = monday(new Date(thursday.getFullYear(), 0, 4));
    return `${String(thursday.getFullYear()).padStart(4, '0')}-W${two(1 + Math.round((monday(date) - first) / 604800000))}`;
  };
  const startOf = (week) => {
    const [, year, number] = /^(\d{4})-W(\d{2})$/i.exec(week) || [];
    if (!year) return null;
    const date = monday(new Date(Number(year), 0, 4));
    date.setDate(date.getDate() + (Number(number) - 1) * 7);
    return weekOf(date) === week.toUpperCase() ? date : null;
  };

  const weekKind = (entry, changed) => picker(entry, changed, ({ box, wrap, button, finish }) => {
    const start = startOf(box.value.trim());
    const end = start && new Date(start.getFullYear(), start.getMonth(), start.getDate() + 6);
    const month = new Date(start || Date.now());
    month.setDate(1);
    const calendar = monthView({ month, first: 1, range: () => (start ? [dayText(start), dayText(end)] : ['', '']), choose: (day) => finish(weekOf(dayOf(day))) });
    const pop = openPop(wrap, [el('div', { class: 'dk-date__calendar dk-weeks' }, calendar.head, calendar.days), foot(say('This week'), () => finish(weekOf(new Date())), () => finish(''))], { label: entry.dataset.label, width: 290, back: button });
    calendar.paint();
    pop.node.querySelector('.dk-days [tabindex="0"]').focus();
  });

  /* Colors */

  const toHex = ({ h, s, v }) => `#${[5, 3, 1].map((n) => {
    const k = (n + h / 60) % 6;
    return Math.round(255 * (v - v * s * Math.max(0, Math.min(k, 4 - k, 1)))).toString(16).padStart(2, '0');
  }).join('')}`;
  const hexOf = (text) => {
    const digits = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(text)?.[1].toLowerCase();
    return digits ? `#${digits.length === 3 ? digits.replace(/./g, '$&$&') : digits}` : '';
  };
  const toHsv = (hex) => {
    const [r, g, b] = [1, 3, 5].map((at) => parseInt(hex.slice(at, at + 2), 16) / 255);
    const v = Math.max(r, g, b);
    const d = v - Math.min(r, g, b);
    const h = d === 0 ? 0 : v === r ? ((g - b) / d + 6) % 6 : v === g ? (b - r) / d + 2 : (r - g) / d + 4;
    return { h: h * 60, s: v === 0 ? 0 : d / v, v };
  };

  function colorKind(entry, changed) {
    const chip = el('i', { class: 'dk-color', 'aria-hidden': 'true' });
    entry.querySelector('.dk-input').prepend(chip);
    const swatches = (entry.querySelector('[data-control]').dataset.swatches || '').split(',').filter(Boolean);
    const paintChip = (value) => { chip.style.background = hexOf(value) || ''; chip.classList.toggle('is-none', !hexOf(value)); };
    return picker(entry, changed, ({ box, wrap, button, put, finish }) => {
      let color = toHsv(hexOf(box.value.trim()) || swatches[0] || '#8486ff');
      const thumb = el('button', { type: 'button', 'aria-label': say('Shade of the color. Use the arrow keys.') });
      const area = el('div', { class: 'dk-colors__area' }, thumb);
      const hue = el('input', { type: 'range', class: 'dk-hue', min: '0', max: '359', step: '1', 'aria-label': say('Hue') });
      const paint = () => {
        area.style.setProperty('--hue', color.h);
        thumb.style.cssText = `left:${color.s * 100}%;top:${(1 - color.v) * 100}%;background:${toHex(color)}`;
        hue.value = color.h;
      };
      const move = (next) => { color = { ...color, ...next }; paint(); put(toHex(color)); };
      const drag = (event) => {
        const at = area.getBoundingClientRect();
        move({ s: between((event.clientX - at.left) / at.width, 0, 1), v: 1 - between((event.clientY - at.top) / at.height, 0, 1) });
      };
      area.addEventListener('pointerdown', (event) => { event.preventDefault(); area.setPointerCapture(event.pointerId); thumb.focus(); drag(event); });
      area.addEventListener('pointermove', (event) => { if (area.hasPointerCapture(event.pointerId)) drag(event); });
      thumb.addEventListener('keydown', (event) => {
        const [s, v] = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, 1], ArrowDown: [0, -1] }[event.key] || [];
        if (s == null) return;
        event.preventDefault();
        event.stopPropagation();
        const by = event.shiftKey ? 0.1 : 0.01;
        move({ s: between(color.s + s * by, 0, 1), v: between(color.v + v * by, 0, 1) });
      });
      hue.addEventListener('input', (event) => { event.stopPropagation(); move({ h: Number(hue.value) }); });
      openPop(wrap, [el('div', { class: 'dk-colors' }, area, hue, swatches.length ? el('div', { class: 'dk-swatches' }, swatches.map((value) => el('button', { type: 'button', style: `background:${value}`, title: value, 'aria-label': value, onclick: () => finish(value) }))) : null),
        el('div', { class: 'dk-pop__foot' }, el('button', { type: 'button', class: 'dk-text-button', onclick: () => { closePop(); box.focus(); } }, say('Done')), el('button', { type: 'button', class: 'dk-text-button dk-text-button--quiet', onclick: () => finish('') }, say('Clear')))], { label: entry.dataset.label, width: 250, back: button });
      paint();
      thumb.focus();
    }, paintChip);
  }

  function sliderKind(entry) {
    const box = entry.querySelector('[data-control]');
    const output = entry.querySelector('output');
    let now = box.dataset.value || '';
    const paint = () => {
      output.textContent = now === '' ? say('Not set') : `${box.dataset.prefix || ''}${now}${box.dataset.suffix || ''}`;
      box.style.setProperty('--part', `${now === '' ? 0 : ((box.value - box.min) / (box.max - box.min)) * 100}%`);
      box.setAttribute('aria-valuetext', output.textContent);
    };
    const take = () => { now = box.value; paint(); };
    box.addEventListener('input', take);
    box.addEventListener('click', () => { if (now === '') { take(); box.dispatchEvent(new Event('input', { bubbles: true })); } });
    paint();
    return { get: () => now, set: (value) => { now = value; box.value = value === '' ? box.min : value; paint(); }, focus: () => box.focus(), mark: box };
  }

  /* Fields with many values */

  function checkboxesKind(entry) {
    const box = entry.querySelector('[data-control]');
    const boxes = [...box.querySelectorAll('input')];
    const get = () => boxes.filter((item) => item.checked).map((item) => item.value);
    const set = (values) => boxes.forEach((item) => { item.checked = values.includes(item.value); });
    return { get, set, settle: settle(get, set), focus: () => boxes[0]?.focus(), mark: box };
  }

  /** Allowing anything allows seeing it as well, and hiding a page takes the rest away. */
  function permissionsKind(entry) {
    const box = entry.querySelector('[data-control]');
    const boxes = [...box.querySelectorAll('input')];
    const rows = [...box.querySelectorAll('[data-row]')].map((row) => ({ all: row.querySelector('[data-row-all]'), boxes: [...row.querySelectorAll('input')] }));
    const open = (row) => row.boxes.filter((item) => !item.disabled);
    const isFull = (row) => open(row).length > 0 && open(row).every((item) => item.checked);
    const paint = () => rows.forEach((row) => { row.all.textContent = isFull(row) ? say('None') : say('All'); });
    const get = () => boxes.filter((item) => item.checked).map((item) => item.value);
    const set = (values) => { boxes.forEach((item) => { item.checked = values.includes(item.value); }); paint(); };
    rows.forEach((row) => {
      const view = row.boxes.find((item) => item.dataset.ability === 'view');
      row.boxes.forEach((item) => item.addEventListener('input', () => {
        if (view && item === view && !item.checked) open(row).forEach((other) => { other.checked = false; });
        else if (item.checked && view) view.checked = true;
        paint();
      }));
      row.all.addEventListener('click', () => {
        const isOn = !isFull(row);
        open(row).forEach((item) => { item.checked = isOn; });
        paint();
        box.dispatchEvent(new Event('input', { bubbles: true }));
      });
    });
    paint();
    return { get, set, settle: settle(get, set), focus: () => boxes.find((item) => !item.disabled)?.focus(), mark: box };
  }

  function multiselectKind(entry, changed, { searchBox }) {
    const box = entry.querySelector('[data-control]');
    const button = box.querySelector('button');
    const options = JSON.parse(box.dataset.options);
    const chips = el('div', { class: 'dk-relation__chips' });
    let now = JSON.parse(box.dataset.value);
    const order = (values) => [...options.map((option) => option.value).filter((value) => values.includes(value)), ...values.filter((value) => !options.some((option) => option.value === value))];
    const paint = () => {
      button.querySelector('span').replaceWith(now.length ? el('span', {}, say(':count picked', { count: number.format(now.length) })) : el('span', { class: 'is-blank' }, box.dataset.placeholder));
      chips.hidden = !now.length;
      chips.replaceChildren(...now.map((value) => {
        const label = options.find((option) => option.value === value)?.label ?? value;
        return el('span', { class: 'dk-chosen' }, label, button.disabled ? null : el('button', { type: 'button', icon: 'close', 'aria-label': say('Remove :name', { name: label }), onclick: () => { put(now.filter((other) => other !== value)); button.focus(); } }));
      }));
    };
    const put = (values) => { now = order(values); paint(); changed(); };
    button.addEventListener('click', () => {
      if (button.classList.contains('is-open')) return void closePop();
      const mark = () => items.forEach((item) => item.setAttribute('aria-checked', String(now.includes(item.dataset.value))));
      const items = options.map((option) => el('button', {
        type: 'button', class: 'dk-option', role: 'checkbox', 'data-value': option.value, 'data-text': option.label.toLowerCase(),
        onclick: () => { put(now.includes(option.value) ? now.filter((value) => value !== option.value) : [...now, option.value]); mark(); },
      }, el('i', { class: 'dk-option__box', icon: 'check' }), el('span', {}, option.label)));
      const finder = options.length > 8 ? searchBox(say('Search'), (typed) => items.forEach((item) => { item.hidden = !item.dataset.text.includes(typed.toLowerCase()); })) : null;
      openPop(button, [finder, el('div', { class: 'dk-pop__list dk-form__list dk-pop__list--short' }, items), el('div', { class: 'dk-pop__foot' },
        el('button', { type: 'button', class: 'dk-text-button', onclick: () => { put([...new Set([...now, ...items.filter((item) => !item.hidden).map((item) => item.dataset.value)])]); mark(); } }, say('Pick all')),
        el('button', { type: 'button', class: 'dk-text-button dk-text-button--quiet', onclick: () => { put([]); mark(); } }, say('Clear')))], { label: entry.dataset.label, width: Math.max(220, button.offsetWidth) });
      mark();
      (finder?.querySelector('input') || items[0])?.focus();
    });
    box.append(chips);
    paint();
    const get = () => now;
    const set = (values) => { now = order(values); paint(); };
    return { get, set, settle: settle(get, set), focus: () => button.focus(), mark: button };
  }

  function tagsKind(entry, changed) {
    const box = entry.querySelector('[data-control]');
    const input = box.querySelector('input');
    const suggestions = JSON.parse(box.dataset.suggestions);
    const separator = box.dataset.separator || ',';
    const list = el('div', { class: 'dk-words__list', role: 'listbox', id: `${input.id}-options`, hidden: true });
    let words = JSON.parse(box.dataset.value);
    let active = -1;
    const split = (text) => text.split(/[\n\t]/).flatMap((part) => part.split(separator)).map((word) => word.trim().replace(/\s+/g, ' ')).filter(Boolean);
    const get = () => [...new Set([...words, ...split(input.value)])];
    const paint = () => {
      box.querySelectorAll('.dk-chosen').forEach((chip) => chip.remove());
      input.before(...words.map((word) => el('span', { class: 'dk-chosen' }, word, input.disabled ? null : el('button', { type: 'button', icon: 'close', 'aria-label': say('Remove :name', { name: word }), onclick: () => { words = words.filter((other) => other !== word); paint(); input.focus(); changed(); } }))));
    };
    const offer = () => {
      const typed = input.value.trim().toLowerCase();
      const found = document.activeElement === input ? suggestions.filter((word) => !words.includes(word) && word.toLowerCase().includes(typed)).slice(0, 8) : [];
      active = between(active, -1, found.length - 1);
      list.hidden = !found.length;
      list.replaceChildren(...found.map((word, index) => el('button', { type: 'button', class: `dk-option${index === active ? ' is-active' : ''}`, role: 'option', id: `${list.id}-${index}`, tabindex: '-1', 'aria-selected': String(index === active), onpointerdown: (event) => event.preventDefault(), onclick: () => add(word) }, word)));
      input.setAttribute('aria-expanded', String(!list.hidden));
      if (active < 0) input.removeAttribute('aria-activedescendant');
      else input.setAttribute('aria-activedescendant', `${list.id}-${active}`);
    };
    const add = (text) => {
      const before = words.length;
      words = [...new Set([...words, ...split(text)])];
      input.value = '';
      active = -1;
      paint();
      offer();
      if (words.length !== before) changed();
    };
    input.addEventListener('input', () => { active = -1; if (input.value.includes(separator)) add(input.value); else offer(); });
    input.addEventListener('focus', offer);
    input.addEventListener('blur', () => { if (input.value.trim()) add(input.value); active = -1; list.hidden = true; input.setAttribute('aria-expanded', 'false'); });
    input.addEventListener('paste', (event) => {
      const text = event.clipboardData.getData('text/plain');
      if (split(text).length < 2) return;
      event.preventDefault();
      add(`${input.value}${separator}${text}`);
    });
    input.addEventListener('keydown', (event) => {
      if (event.isComposing) return;
      if (event.key === 'Enter') { event.preventDefault(); add(active < 0 ? input.value : list.children[active].textContent); }
      else if (event.key === 'Backspace' && !input.value && words.length) { words = words.slice(0, -1); paint(); offer(); changed(); }
      else if (event.key === 'Escape' && !list.hidden) { event.stopPropagation(); list.hidden = true; }
      else if (['ArrowDown', 'ArrowUp'].includes(event.key) && list.children.length) { event.preventDefault(); active += event.key === 'ArrowDown' ? 1 : -1; offer(); }
    });
    box.addEventListener('pointerdown', (event) => { if (event.target === box) { event.preventDefault(); input.focus(); } });
    if (suggestions.length) Object.entries({ role: 'combobox', 'aria-autocomplete': 'list', 'aria-controls': list.id, 'aria-expanded': 'false' }).forEach(([name, value]) => input.setAttribute(name, value));
    box.append(list);
    paint();
    const set = (values) => { words = values; input.value = ''; paint(); };
    return { get, set, settle: settle(get, set), focus: () => input.focus(), mark: input };
  }

  function keyvalueKind(entry, changed) {
    const box = entry.querySelector('[data-control]');
    const isLocked = 'locked' in box.dataset;
    const list = el('div', { class: 'dk-pairs__list' });
    const rows = () => [...list.children].map((row) => [...row.querySelectorAll('input, textarea')].map((part) => part.value.trim()));
    const get = () => rows().filter(([name, value]) => name || value);
    const add = (name = '', value = '') => {
      const row = el('div', { class: 'dk-pairs__row' },
        el('input', { type: 'text', class: 'dk-area', autocomplete: 'off', 'aria-label': box.dataset.key, value: name, disabled: isLocked }),
        el('textarea', { class: 'dk-area', rows: '1', 'aria-label': box.dataset.value, disabled: isLocked }, value),
        isLocked ? null : el('button', { type: 'button', class: 'dk-round', icon: 'trash', title: say('Remove'), 'aria-label': say('Remove this line'), onclick: () => {
          const next = row.nextElementSibling || row.previousElementSibling;
          row.remove();
          if (!next) add();
          (next || list.firstElementChild).querySelector('input').focus();
          changed();
        } }));
      list.append(row);
      return row;
    };
    const set = (pairs) => { list.replaceChildren(); (pairs.length ? pairs : [['', '']]).forEach(([name, value]) => add(name, value)); };
    list.addEventListener('keydown', (event) => { if (event.key === 'Enter' && event.target.tagName === 'INPUT') { event.preventDefault(); event.target.nextElementSibling.focus(); } });
    box.append(el('div', { class: 'dk-pairs__head', 'aria-hidden': 'true' }, el('span', {}, box.dataset.key), el('span', {}, box.dataset.value)), list);
    if (!isLocked) box.append(el('button', { type: 'button', class: 'dk-append', onclick: () => add().querySelector('input').focus() }, el('i', { icon: 'plus' }).firstChild, say('Add a line')));
    set(JSON.parse(box.dataset.state));
    return { get, set, settle: settle(get, set), focus: () => list.querySelector('input').focus(), mark: box };
  }

  function repeaterKind(entry, changed, { make }) {
    const box = entry.querySelector('[data-control]');
    const { item: label, title } = box.dataset;
    const template = box.querySelector('template');
    const blank = JSON.parse(box.dataset.blank);
    const least = Number(box.dataset.least) || 0;
    const most = Number(box.dataset.most) || Infinity;
    const isLocked = 'locked' in box.dataset;
    const list = el('div', { class: 'dk-items__list' });
    const more = el('button', { type: 'button', class: 'dk-append', onclick: () => { insert(blank).focus(); paint(); changed(); } }, el('i', { icon: 'plus' }).firstChild, say('Add :name', { name: inside(label) }));
    let rows = [];
    let count = 0;

    const isShown = (cell, cells) => {
      if (!cell.when) return true;
      const other = cells.get(cell.when.field);
      return isShown(other, cells) && [other.get()].flat().some((value) => cell.when.values.includes(value));
    };
    const read = (row) => Object.fromEntries([...row.cells].map(([name, cell]) => [name, cell.get()]));
    const get = () => rows.map(read);
    const paint = () => {
      rows.forEach((row, index) => {
        list.children[index] === row.node || list.insertBefore(row.node, list.children[index] || null);
        row.cells.forEach((cell) => { cell.entry.hidden = !isShown(cell, row.cells); });
        const name = title ? [row.cells.get(title)?.get() ?? ''].flat().join(', ') : '';
        row.title.replaceChildren(`${label} ${number.format(index + 1)}`, name ? el('span', {}, name) : '');
        const [up, down, copy, remove] = row.tools;
        if (!up) return;
        up.disabled = index === 0;
        down.disabled = index === rows.length - 1;
        copy.disabled = rows.length >= most;
        remove.disabled = rows.length <= least;
      });
      more.hidden = rows.length >= most;
    };
    const move = (row, by) => {
      const from = rows.indexOf(row);
      const to = between(from + by, 0, rows.length - 1);
      rows.splice(to, 0, ...rows.splice(from, 1));
      paint();
      const [up, down] = row.tools;
      (by < 0 ? (up.disabled ? down : up) : (down.disabled ? up : down)).focus();
      changed();
    };
    const insert = (state, at = rows.length) => {
      const turn = ++count;
      const fields = template.content.cloneNode(true);
      fields.querySelectorAll('*').forEach((node) => ['id', 'for', 'name', 'list', 'aria-labelledby', 'aria-describedby'].forEach((name) => {
        if (node.hasAttribute(name)) node.setAttribute(name, node.getAttribute(name).split(' ').map((id) => `${id}-${turn}`).join(' '));
      }));
      const tool = (icon, text, onclick) => el('button', { type: 'button', class: 'dk-round', icon, title: text, 'aria-label': text, onclick });
      const row = { cells: new Map(), title: el('strong', {}), tools: [] };
      if (!isLocked) row.tools = [
        tool('up', say('Move up'), () => move(row, -1)),
        tool('down', say('Move down'), () => move(row, 1)),
        tool('copy', say('Copy'), () => { insert(read(row), rows.indexOf(row) + 1).focus(); paint(); changed(); }),
        tool('trash', say('Remove'), () => {
          const index = rows.indexOf(row);
          rows.splice(index, 1);
          row.node.remove();
          paint();
          const next = rows[Math.min(index, rows.length - 1)];
          if (next) next.focus();
          else more.focus();
          changed();
        }),
      ];
      row.node = el('div', { class: 'dk-item', role: 'group' }, el('header', {}, row.title, el('div', {}, row.tools)), el('div', { class: 'dk-section__fields' }, fields));
      row.node.querySelectorAll('[data-field]').forEach((cell) => {
        const name = cell.dataset.field;
        cell.dataset.cell = name;
        delete cell.dataset.field;
        const kind = make(cell, () => { paint(); changed(); });
        row.cells.set(name, { ...kind, entry: cell, when: JSON.parse(cell.dataset.when || 'null') });
        kind.set(state[name]);
      });
      row.focus = () => ([...row.cells.values()].find((cell) => !cell.mark.disabled && !cell.entry.hidden) || row.tools[2])?.focus();
      row.node.addEventListener('input', paint);
      rows.splice(at, 0, row);
      return row;
    };
    const set = (states) => {
      rows = [];
      list.replaceChildren();
      states.forEach((state) => insert(state));
      while (!isLocked && rows.length < least) insert(blank);
      paint();
    };
    box.append(list);
    if (!isLocked) box.append(more);
    set(JSON.parse(box.dataset.state));
    return {
      get, set, settle: settle(get, set), mark: box,
      focus: () => (rows[0] || more).focus(),
      problem: () => {
        for (const [index, row] of rows.entries()) {
          for (const cell of row.cells.values()) {
            const problem = isShown(cell, row.cells) && cell.problem?.();
            if (problem) return say(':item :number, :field: :problem', { item: label, number: index + 1, field: inside(cell.entry.dataset.label), problem });
          }
        }
        return '';
      },
    };
  }

  /* Code and Markdown */

  function codeKind(entry, changed, { textKind }) {
    const box = entry.querySelector('[data-control]');
    const lines = entry.querySelector('.dk-code__lines');
    const least = Number(box.getAttribute('rows'));
    let isLeaving = false;
    const paint = () => {
      const amount = box.value.split('\n').length;
      box.rows = Math.max(amount, least);
      if (lines.childElementCount !== amount) lines.replaceChildren(...Array.from({ length: amount }, (_, index) => el('span', {}, index + 1)));
    };
    box.addEventListener('input', paint);
    box.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        if (!isLeaving && box.closest('dialog')) { event.preventDefault(); event.stopPropagation(); }
        isLeaving = true;
        return;
      }
      if (event.key === 'Tab' && !isLeaving && !event.shiftKey && !box.disabled) { event.preventDefault(); document.execCommand('insertText', false, '  '); }
      if (event.key === 'Enter' && !event.isComposing && !event.ctrlKey && !event.metaKey) {
        const indent = /^[ \t]*/.exec(box.value.slice(box.value.lastIndexOf('\n', box.selectionStart - 1) + 1, box.selectionStart))[0];
        if (indent) { event.preventDefault(); document.execCommand('insertText', false, `\n${indent}`); }
      }
      if (event.key !== 'Shift') isLeaving = false;
    });
    paint();
    const kind = textKind(entry);
    return { ...kind, set: (value) => { kind.set(value); paint(); } };
  }

  const escape = (text) => text.replace(/[&<>"]/g, (sign) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[sign]);
  const isSafe = (address) => /^(https?:|mailto:|tel:)/i.test(address) || !/^[^/?#]*:/.test(address);

  /** Turn Markdown into HTML for the preview. All text is escaped first, so nothing in it can run. */
  function render(source) {
    const kept = [];
    const keep = (html) => `\u0000${kept.push(html) - 1}\u0000`;
    const inline = (text) => escape(text)
      .replace(/`([^`]+)`/g, (_, code) => keep(`<code>${code}</code>`))
      .replace(/!\[([^\]]*)\]\(([^)\s]+)\)/g, (all, alt, address) => (isSafe(address) ? keep(`<img src="${address}" alt="${alt}">`) : all))
      .replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, (all, label, address) => (isSafe(address) ? `${keep(`<a href="${address}" target="_blank" rel="noopener">`)}${label}${keep('</a>')}` : all))
      .replace(/\*\*(?=\S)(.+?)(?<=\S)\*\*/g, '<strong>$1</strong>')
      .replace(/(?<![\w*])\*(?=[^\s*])(.+?)(?<=\S)\*(?![\w*])/g, '<em>$1</em>')
      .replace(/(?<!\w)_(?=\S)(.+?)(?<=\S)_(?!\w)/g, '<em>$1</em>')
      .replace(/~~(?=\S)(.+?)(?<=\S)~~/g, '<s>$1</s>');
    const blocks = (lines) => {
      let html = '';
      while (lines.length) {
        const line = lines[0];
        const take = (test) => { const found = []; while (lines.length && test(lines[0])) found.push(lines.shift()); return found; };
        const heading = /^(#{1,6})\s+(.+?)\s*#*$/.exec(line);
        if (!line.trim()) lines.shift();
        else if (/^```/.test(line)) { lines.shift(); html += `<pre>${escape(take((next) => !/^```/.test(next)).join('\n'))}</pre>`; lines.shift(); }
        else if (heading) { lines.shift(); const size = between(heading[1].length, 2, 4); html += `<h${size}>${inline(heading[2])}</h${size}>`; }
        else if (/^\s*([-*_])(\s*\1){2,}\s*$/.test(line)) { lines.shift(); html += '<hr>'; }
        else if (/^>/.test(line)) html += `<blockquote>${blocks(take((next) => /^>/.test(next)).map((next) => next.replace(/^>\s?/, '')))}</blockquote>`;
        else if (/^\s*[-*+]\s+/.test(line)) html += `<ul>${take((next) => /^\s*[-*+]\s+/.test(next)).map((next) => `<li>${inline(next.replace(/^\s*[-*+]\s+/, ''))}</li>`).join('')}</ul>`;
        else if (/^\s*\d+[.)]\s+/.test(line)) html += `<ol>${take((next) => /^\s*\d+[.)]\s+/.test(next)).map((next) => `<li>${inline(next.replace(/^\s*\d+[.)]\s+/, ''))}</li>`).join('')}</ol>`;
        else html += `<p>${[lines.shift(), ...take((next) => next.trim() && !/^(#{1,6}\s|```|>|\s*[-*+]\s+|\s*\d+[.)]\s+)/.test(next))].map(inline).join('<br>')}</p>`;
      }
      return html;
    };
    return blocks(source.replace(/\u0000/g, '').split('\n')).replace(/\u0000(\d+)\u0000/g, (_, index) => kept[index]).replace(/\u0000(\d+)\u0000/g, (_, index) => kept[index]);
  }

  function markdownKind(entry, changed, { textKind }) {
    const box = entry.querySelector('[data-control]');
    const shell = box.parentElement;
    const view = el('div', { class: 'dk-prose', hidden: true, tabindex: '0', role: 'region', 'aria-label': say('Preview') });
    const write = (text, from, to) => {
      box.focus();
      box.setRangeText(box.value.slice(from, to), from, to, 'select');
      box.setSelectionRange(from, to);
      if (text) document.execCommand('insertText', false, text);
      else document.execCommand('delete');
    };
    const around = (sign) => () => {
      const { selectionStart: from, selectionEnd: to, value } = box;
      const isOn = value.slice(from - sign.length, from) === sign && value.slice(to, to + sign.length) === sign;
      const chosen = value.slice(from, to);
      if (isOn) write(chosen, from - sign.length, to + sign.length);
      else write(`${sign}${chosen}${sign}`, from, to);
      const start = isOn ? from - sign.length : from + sign.length;
      box.setSelectionRange(start, start + chosen.length);
    };
    const before = (mark, test) => () => {
      const from = box.value.lastIndexOf('\n', box.selectionStart - 1) + 1;
      const end = box.value.indexOf('\n', box.selectionEnd);
      const to = end < 0 ? box.value.length : end;
      const lines = box.value.slice(from, to).split('\n');
      const isOn = lines.every((line) => test.test(line));
      const text = lines.map((line, index) => (isOn ? line.replace(test, '') : `${typeof mark === 'function' ? mark(index) : mark}${line}`)).join('\n');
      write(text, from, to);
      if (lines.length > 1) box.setSelectionRange(from, from + text.length);
    };
    const link = () => {
      const { selectionStart: from, selectionEnd: to, value } = box;
      const label = value.slice(from, to) || 'text';
      write(`[${label}](https://)`, from, to);
      box.setSelectionRange(from + label.length + 3, from + label.length + 11);
    };
    const groups = [
      [['text', say('Heading'), before('## ', /^#{1,6}\s+/)]],
      [['bold', `${say('Bold')} (Ctrl B)`, around('**')], ['italic', `${say('Italic')} (Ctrl I)`, around('*')], ['strike', say('Strike through'), around('~~')], ['code', say('Code'), around('`')], ['link', `${say('Link')} (Ctrl K)`, link]],
      [['list', say('List'), before('- ', /^[-*+]\s+/)], ['numbers', say('Numbered list'), before((index) => `${index + 1}. `, /^\d+[.)]\s+/)], ['quote', say('Quote'), before('> ', /^>\s?/)]],
    ];
    const tools = groups.map((group) => el('div', {}, group.map(([icon, label, onclick]) => el('button', { type: 'button', class: 'dk-round', icon, title: label, 'aria-label': label.replace(/ \(.*/, ''), disabled: box.disabled, onclick }))));
    const preview = el('button', { type: 'button', class: 'dk-pill', 'aria-pressed': 'false', onclick: () => {
      const isOn = view.hidden;
      if (isOn) view.style.minHeight = `${box.offsetHeight}px`;
      if (isOn) view.innerHTML = render(box.value);
      if (isOn && !view.childNodes.length) view.append(el('p', {}, say('There is nothing to show yet.')));
      view.hidden = !isOn;
      box.hidden = isOn;
      preview.setAttribute('aria-pressed', String(isOn));
      tools.forEach((group) => group.querySelectorAll('button').forEach((button) => { button.disabled = isOn || box.disabled; }));
    } }, say('Preview'));
    shell.prepend(el('div', { class: 'dk-rich__bar', role: 'toolbar', 'aria-label': say('Format :field', { field: entry.dataset.label }) }, tools, el('div', { class: 'dk-rich__end' }, preview)));
    shell.append(view);
    box.addEventListener('keydown', (event) => {
      const action = (event.ctrlKey || event.metaKey) && !event.shiftKey && { b: around('**'), i: around('*'), k: link }[event.key.toLowerCase()];
      if (action) { event.preventDefault(); action(); }
    });
    const kind = textKind(entry);
    return { ...kind, focus: () => { if (box.hidden) preview.click(); box.focus(); } };
  }

  window.Desk.kinds = { time: timeKind, month: monthKind, week: weekKind, color: colorKind, slider: sliderKind, checkboxes: checkboxesKind, permissions: permissionsKind, multiselect: multiselectKind, tags: tagsKind, keyvalue: keyvalueKind, repeater: repeaterKind, code: codeKind, markdown: markdownKind };
})();
