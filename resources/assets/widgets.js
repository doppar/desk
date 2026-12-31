(() => {
  'use strict';

  const { el, store, schema } = window.Desk;
  const SVG = 'http://www.w3.org/2000/svg';
  const COLORS = ['violet', 'teal', 'pink', 'amber', 'sky'];
  const TONES = { success: 'good', warning: 'amber', danger: 'bad', info: 'sky', accent: 'violet', neutral: 'other' };
  const cards = new Map();
  const picker = document.querySelector('[data-dk-period]');
  let period = schema.period;

  const svg = (tag, props = {}, ...children) => {
    const node = document.createElementNS(SVG, tag);
    for (const [name, value] of Object.entries(props)) if (value != null) node.setAttribute(name, value);
    node.append(...children.flat(Infinity).filter(Boolean));
    return node;
  };

  /* Numbers */

  function writer({ prefix, suffix, decimals }) {
    const sign = (value) => (value < 0 ? '−' : '') + prefix;
    const full = new Intl.NumberFormat('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    const short = new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 2 });
    return {
      full: (value) => (value == null ? '—' : sign(value) + full.format(Math.abs(value)) + suffix),
      short: (value) => sign(value) + short.format(Math.abs(value)) + suffix,
    };
  }

  /** Get round marks for an axis that covers all values and zero. */
  function marks(values, isWhole) {
    const most = Math.max(0, ...values);
    const least = Math.min(0, ...values);
    const rough = (most - least || 1) / 4;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step = Math.max([1, 2, 2.5, 5, 10].find((size) => size * power >= rough) * power, isWhole ? 1 : 0);
    const gap = isWhole ? Math.ceil(step) : step;
    const from = Math.floor(least / gap);
    const to = Math.max(Math.ceil(most / gap), from + 1);
    return Array.from({ length: to - from + 1 }, (_, place) => (from + place) * gap);
  }

  const paint = (name) => `var(--chart-${name})`;
  const colorOf = (series, place) => paint(series.color ? TONES[series.color] || 'other' : series.label === 'Other' && place > 0 ? 'other' : COLORS[place] || 'other');

  /** Give each series a color of its own. When two of them would share one, all follow the usual order. */
  function colorsOf(list) {
    const named = list.map(colorOf);
    return new Set(named).size === named.length ? named : list.map(({ label }, place) => colorOf({ label }, place));
  }

  /* The box that follows the pointer */

  const tip = el('div', { class: 'dk-tip', role: 'status', hidden: true });
  document.body.append(tip);

  function showTip(title, lines, x, y) {
    tip.replaceChildren(el('b', {}, title), ...lines.map(({ color, label, value }) => el('p', {}, color ? swatch(color) : null, el('span', {}, label), el('strong', {}, value))));
    tip.hidden = false;
    const left = x + 14 + tip.offsetWidth > innerWidth - 8 ? x - 14 - tip.offsetWidth : x + 14;
    tip.style.left = `${Math.max(8, left)}px`;
    tip.style.top = `${Math.max(8, Math.min(y - tip.offsetHeight / 2, innerHeight - tip.offsetHeight - 8))}px`;
  }

  const hideTip = () => { tip.hidden = true; };
  addEventListener('scroll', hideTip, true);

  function swatch(color) {
    const mark = el('i', { class: 'dk-swatch' });
    mark.style.background = color;
    return mark;
  }

  /* Numbers with a small line */

  function drawNumber(body, data) {
    const { change } = data;
    const value = data.url ? el('a', { class: 'dk-widget__value', href: data.url, title: 'Show the rows' }, data.value) : el('b', { class: 'dk-widget__value' }, data.value);
    const note = change ? el('p', { class: 'dk-widget__change' },
      el('span', { class: `is-${change.tone}`, icon: change.direction === 'same' ? null : `arrow-${change.direction}` }, change.text),
      el('small', {}, `from ${change.before}`)) : null;
    body.replaceChildren(value, ...[note, spark(data.trend)].filter(Boolean));
  }

  function spark(values) {
    const known = values.filter((value) => value != null);
    if (known.length < 2) return null;
    const most = Math.max(...known);
    const least = Math.min(0, ...known);
    const x = (place) => (place / (values.length - 1)) * 100;
    const y = (value) => 30 - ((value - least) / (most - least || 1)) * 28;
    const line = pathOf(values.map((value, place) => (value == null ? null : [x(place), y(value)])));
    return svg('svg', { class: 'dk-spark', viewBox: '0 0 100 32', preserveAspectRatio: 'none', 'aria-hidden': 'true' },
      svg('path', { class: 'dk-chart__area', d: `${line}L100 32L0 32Z` }),
      svg('path', { class: 'dk-chart__line', d: line, 'vector-effect': 'non-scaling-stroke' }));
  }

  /** Join points with a line that stops where a value is missing. */
  function pathOf(points) {
    let isOpen = false;
    return points.map((point) => {
      if (!point) { isOpen = false; return ''; }
      const part = `${isOpen ? 'L' : 'M'}${point[0].toFixed(2)} ${point[1].toFixed(2)}`;
      isOpen = true;
      return part;
    }).join('');
  }

  /* Charts */

  function drawChart(card, data) {
    const { body } = card;
    const write = writer(data.format);
    const isEmpty = data.series.every((series) => series.values.every((value) => !value));
    card.stop?.();
    card.stop = null;

    if (isEmpty) return void body.replaceChildren(blank('There is nothing to show for this period'));
    if (card.isTable) return void body.replaceChildren(tableOf(data, write));
    if (data.shape === 'bars') return void body.replaceChildren(bars(data, write));
    if (data.shape === 'ring') return void body.replaceChildren(ring(data, write));

    const colors = colorsOf(data.series);
    const stage = el('div', { class: 'dk-chart' });
    const legend = data.series.length > 1 ? el('ul', { class: 'dk-legend' }, data.series.map((series, place) => el('li', {}, swatch(colors[place]), series.label))) : null;
    body.replaceChildren(...[legend, stage].filter(Boolean));
    let drawn = '';
    const observer = new ResizeObserver(() => {
      const size = `${stage.clientWidth} ${stage.clientHeight}`;
      if (size === drawn || !stage.clientWidth) return;
      drawn = size;
      stage.replaceChildren(axes(card, data, write, colors, stage.clientWidth, stage.clientHeight));
    });
    observer.observe(stage);
    card.stop = () => observer.disconnect();
  }

  function axes(card, data, write, colors, width, height) {
    const { steps, series, shape } = data;
    const isStacked = shape === 'columns' && series.length > 1;
    const sums = isStacked ? steps.map((_, place) => [true, false].map((isUp) => series.reduce((sum, { values }) => sum + (isUp ? Math.max(0, values[place] || 0) : Math.min(0, values[place] || 0)), 0))).flat() : [];
    const all = [...sums, ...series.flatMap(({ values }) => values.filter((value) => value != null))];
    const ticks = marks(all, data.format.decimals === 0);
    const texts = ticks.map(write.short);
    const left = Math.max(...texts.map((text) => text.length)) * 7 + 12;
    const right = 8;
    const top = 8;
    const bottom = 26;
    const inner = Math.max(1, width - left - right);
    const tall = height - top - bottom;
    const low = ticks[0];
    const high = ticks.at(-1);
    const band = inner / steps.length;
    const isBand = shape === 'columns' || steps.length === 1;
    const x = (place) => left + (isBand ? band * (place + 0.5) : (place / (steps.length - 1)) * inner);
    const y = (value) => top + tall - ((value - low) / (high - low)) * tall;
    const every = Math.max(1, Math.ceil(steps.length / Math.max(1, Math.floor(inner / 64))));

    const grid = ticks.map((tick, place) => [
      svg('line', { class: tick === 0 ? 'dk-chart__base' : 'dk-chart__rule', x1: left, x2: width - right, y1: y(tick), y2: y(tick) }),
      svg('text', { class: 'dk-chart__text', x: left - 10, y: y(tick) + 4, 'text-anchor': 'end' }, texts[place]),
    ]);
    const names = steps.map((step, place) => {
      if (place % every) return null;
      const anchor = !isBand && place === 0 ? 'start' : (!isBand && place === steps.length - 1 ? 'end' : 'middle');
      return svg('text', { class: 'dk-chart__text', x: x(place), y: height - 6, 'text-anchor': anchor }, step.label);
    });

    const cursor = svg('line', { class: 'dk-chart__cursor', y1: top, y2: top + tall, hidden: '' });
    const glow = svg('rect', { class: 'dk-chart__glow', y: top, height: tall, width: band, hidden: '' });
    const dots = svg('g', {});
    const drawing = shape === 'columns' ? columns(series, steps, colors, { x, y, band, isStacked }) : series.flatMap(({ values }, place) => {
      const points = values.map((value, at) => (value == null ? null : [x(at), y(value)]));
      const line = pathOf(points);
      const isWhole = series.length === 1 && points.length > 1 && points.every(Boolean);
      const lonely = points.map((point, at) => (point && !points[at - 1] && !points[at + 1] ? svg('circle', { cx: point[0], cy: point[1], r: 4, fill: colors[place] }) : null));
      return [
        isWhole ? svg('path', { class: 'dk-chart__area', d: `${line}L${x(steps.length - 1)} ${y(0)}L${x(0)} ${y(0)}Z`, style: `fill: ${colors[place]}` }) : null,
        svg('path', { class: 'dk-chart__line', d: line, style: `stroke: ${colors[place]}` }),
        ...lonely,
      ];
    });

    const label = `${card.title}. ${steps.length} steps from ${steps[0].title} to ${steps.at(-1).title}. Use the arrow keys to read them.`;
    const picture = svg('svg', { width, height, viewBox: `0 0 ${width} ${height}`, role: 'img', tabindex: 0, 'aria-label': label }, grid, glow, drawing, cursor, dots, names);
    let at = null;

    const point = (place, touch = null) => {
      at = Math.max(0, Math.min(steps.length - 1, place));
      const lines = series.map((line, index) => ({ color: series.length > 1 ? colors[index] : null, label: line.label, value: write.full(line.values[at]), number: line.values[at] }));
      const frame = picture.getBoundingClientRect();
      const mark = shape === 'columns' ? glow : cursor;
      mark.removeAttribute('hidden');
      if (mark === glow) glow.setAttribute('x', x(at) - band / 2);
      else ['x1', 'x2'].forEach((side) => cursor.setAttribute(side, x(at)));
      dots.replaceChildren(...(shape === 'columns' ? [] : lines.flatMap(({ number }, index) => (number == null ? [] : [svg('circle', { class: 'dk-chart__dot', cx: x(at), cy: y(number), r: 4.5, style: `fill: ${colors[index]}` })]))));
      const total = isStacked && data.isAdditive ? [{ label: 'Total', value: write.full(series.reduce((sum, { values }) => sum + (values[at] || 0), 0)) }] : [];
      showTip(steps[at].title, [...lines, ...total], touch?.clientX ?? frame.left + x(at), touch?.clientY ?? frame.top + height / 2);
      picture.classList.toggle('is-link', Boolean(steps[at].url));
    };
    const leave = () => { at = null; [cursor, glow].forEach((mark) => mark.setAttribute('hidden', '')); dots.replaceChildren(); hideTip(); };
    const nearest = (event) => {
      const place = event.clientX - picture.getBoundingClientRect().left - left;
      return isBand ? Math.floor(place / band) : Math.round((place / inner) * (steps.length - 1));
    };

    picture.addEventListener('pointermove', (event) => point(nearest(event), event));
    picture.addEventListener('pointerleave', leave);
    picture.addEventListener('blur', leave);
    picture.addEventListener('click', (event) => { point(nearest(event), event); if (event.pointerType !== 'touch' && steps[at].url) location.assign(steps[at].url); });
    picture.addEventListener('keydown', (event) => {
      const move = { ArrowLeft: (at ?? steps.length) - 1, ArrowRight: (at ?? -1) + 1, Home: 0, End: steps.length - 1 }[event.key];
      if (event.key === 'Escape') leave();
      if (event.key === 'Enter' && at !== null && steps[at].url) location.assign(steps[at].url);
      if (move === undefined) return;
      event.preventDefault();
      point(move);
    });

    return picture;
  }

  function columns(series, steps, colors, { x, y, band, isStacked }) {
    const wide = Math.max(1, Math.min(36, band - Math.min(8, band * 0.3)));
    return steps.flatMap((_, place) => {
      let up = 0;
      let down = 0;
      const last = series.findLastIndex(({ values }) => values[place]);
      return series.map(({ values }, index) => {
        const value = values[place];
        if (!value) return null;
        const from = isStacked ? (value > 0 ? up : down) : 0;
        if (value > 0) up += value; else down += value;
        const [start, end] = [y(from), y(from + value)];
        const gap = isStacked && from !== 0 && Math.abs(start - end) > 4 ? 2 : 0;
        const tall = Math.max(1, Math.abs(start - end) - gap);
        const round = index === last ? Math.min(4, wide / 2, tall) : 0;
        const left = x(place) - wide / 2;
        const right = left + wide;
        const shape = value > 0
          ? `M${left} ${end + tall}V${end + round}Q${left} ${end} ${left + round} ${end}H${right - round}Q${right} ${end} ${right} ${end + round}V${end + tall}Z`
          : `M${left} ${end - tall}V${end - round}Q${left} ${end} ${left + round} ${end}H${right - round}Q${right} ${end} ${right} ${end - round}V${end - tall}Z`;
        return svg('path', { d: shape, style: `fill: ${colors[index]}` });
      });
    });
  }

  /* Groups */

  function bars({ steps, series, colors }, write) {
    const { values } = series[0];
    const most = Math.max(...values.map((value) => Math.abs(value || 0)), 0) || 1;
    return el('ul', { class: 'dk-bars' }, steps.map((step, place) => {
      const fill = el('i', {});
      fill.style.width = `${(Math.abs(values[place] || 0) / most) * 100}%`;
      fill.style.background = colorsOfGroups(steps, colors, true)[place];
      const inside = [el('span', { class: 'dk-bars__name', title: step.label }, step.label), el('b', {}, write.full(values[place])), el('span', { class: 'dk-bars__track' }, fill)];
      return el('li', {}, step.url ? el('a', { href: step.url }, inside) : el('div', {}, inside));
    }));
  }

  function colorsOfGroups(steps, colors, isPlain = false) {
    if (colors.length) {
      const named = colorsOf(steps.map(({ label }, place) => ({ label, color: colors[place] })));
      if (!isPlain || new Set(named).size === named.length) return named;
    }
    return steps.map(({ label }, place) => (label === 'Other' ? paint('other') : (isPlain ? paint('violet') : colorOf({ label }, place))));
  }

  function ring({ steps, series, colors, url }, write) {
    const { values } = series[0];
    const total = values.reduce((sum, value) => sum + Math.max(0, value || 0), 0);
    const shades = colorsOfGroups(steps, colors);
    const round = 2 * Math.PI * 42;
    let done = 0;
    const share = (value) => `${((Math.max(0, value || 0) / total) * 100).toFixed(value / total < 0.1 ? 1 : 0)}%`;
    const list = el('ul', { class: 'dk-ring__list' });
    const parts = steps.map((step, place) => {
      const size = (Math.max(0, values[place] || 0) / total) * round;
      if (!size) return null;
      const gap = size > 3 && size < round ? 1.5 : 0;
      const part = svg('circle', { cx: 50, cy: 50, r: 42, 'stroke-dasharray': `${size - gap} ${round - size + gap}`, 'stroke-dashoffset': -done, style: `stroke: ${shades[place]}` });
      done += size;
      const focus = (isOn) => { list.children[place].classList.toggle('is-on', isOn); part.classList.toggle('is-on', isOn); };
      part.addEventListener('pointermove', (event) => { focus(true); showTip(step.label, [{ label: share(values[place]), value: write.full(values[place]) }], event.clientX, event.clientY); });
      part.addEventListener('pointerleave', () => { focus(false); hideTip(); });
      if (step.url) part.addEventListener('click', () => location.assign(step.url));
      return part;
    });
    list.append(...steps.map((step, place) => {
      const inside = [swatch(shades[place]), el('span', {}, step.label), el('b', {}, write.full(values[place])), el('small', {}, share(values[place]))];
      return el('li', {}, step.url ? el('a', { href: step.url }, inside) : el('div', {}, inside));
    }));
    const middle = [el('b', {}, write.short(total)), el('small', {}, 'Total')];
    return el('div', { class: 'dk-ring' },
      el('div', { class: 'dk-ring__face' }, svg('svg', { viewBox: '0 0 100 100', 'aria-hidden': 'true' }, parts), url ? el('a', { href: url }, middle) : el('div', {}, middle)),
      list);
  }

  /* The same numbers as a table */

  function tableOf({ steps, series }, write) {
    const link = (step) => (step.url ? el('a', { class: 'dk-link', href: step.url }, step.title) : step.title);
    return el('div', { class: 'dk-table dk-widget__table' }, el('table', {},
      el('thead', {}, el('tr', {}, el('th', { scope: 'col' }, el('span', { class: 'dk-hidden' }, 'Name')), series.map(({ label }) => el('th', { scope: 'col', class: 'dk-align-end' }, label || 'Value')))),
      el('tbody', {}, steps.map((step, place) => el('tr', {}, el('td', {}, link(step)), series.map(({ values }) => el('td', { class: 'dk-align-end dk-number' }, write.full(values[place]))))))));
  }

  /* Cards */

  const blank = (text) => el('p', { class: 'dk-widget__blank' }, text);

  function draw(card, data) {
    card.data = data;
    const { body } = card;
    if (card.kind === 'number') drawNumber(body, data);
    else if (card.kind === 'chart') drawChart(card, data);
    else if (card.kind === 'rows' && !data.html) body.replaceChildren(blank(data.empty));
    else if (card.kind === 'rows') body.innerHTML = `<div class="dk-table dk-widget__table">${data.html}</div>`;
    else body.innerHTML = data.html;
    paintTools(card);
  }

  function paintTools(card) {
    const { data, kind } = card;
    const label = card.isTable ? 'Show as a chart' : 'Show as a table';
    const flip = kind === 'chart' ? el('button', {
      type: 'button', class: 'dk-round', icon: 'table', title: label, 'aria-label': `${label}: ${card.title}`, 'aria-pressed': String(card.isTable),
      onclick: () => { card.isTable = !card.isTable; draw(card, card.data); card.tools.querySelector('button')?.focus(); },
    }) : null;
    const all = data.url && kind !== 'number' ? el('a', { class: 'dk-text-button', href: data.url, 'aria-label': `View all: ${card.title}` }, 'View all') : null;
    const isHeld = card.tools.contains(document.activeElement);
    card.tools.replaceChildren(...[flip, all].filter(Boolean));
    if (isHeld) card.tools.firstChild?.focus();
  }

  async function read(card, isQuiet = false) {
    const mine = ++card.turn;
    card.abort?.abort();
    card.abort = new AbortController();
    card.isRead = true;
    if (!isQuiet) card.box.classList.add('is-loading');
    card.body.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(`${schema.widgets || schema.url}/${encodeURIComponent(card.name)}?period=${encodeURIComponent(period)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: card.abort.signal });
      if (response.status === 401) return void location.reload();
      if (!response.ok) throw new Error(`Request failed: ${response.status}`);
      const data = await response.json();
      if (mine === card.turn) draw(card, data);
    } catch {
      if (mine !== card.turn || (isQuiet && card.data)) return;
      card.stop?.();
      card.data = null;
      card.tools.replaceChildren();
      card.body.replaceChildren(el('div', { class: 'dk-widget__blank' }, el('p', {}, 'This could not be loaded.'), el('button', { type: 'button', class: 'dk-text-button', onclick: () => read(card) }, 'Try again')));
    } finally {
      if (mine === card.turn) {
        card.box.classList.remove('is-loading');
        card.body.setAttribute('aria-busy', 'false');
        card.at = Date.now();
      }
    }
  }

  const seen = new IntersectionObserver((entries) => entries.forEach(({ target, isIntersecting }) => {
    const card = cards.get(target);
    card.isSeen = isIntersecting;
    if (isIntersecting && !card.isRead) read(card);
  }), { rootMargin: '200px' });

  document.querySelectorAll('[data-widget]').forEach((box) => {
    const { widget: name, kind, refresh } = box.dataset;
    cards.set(box, {
      box, name, kind, refresh: Number(refresh) * 1000, isDated: 'dated' in box.dataset, title: box.getAttribute('aria-label'),
      body: box.querySelector('.dk-widget__body'), tools: box.querySelector('.dk-widget__tools'),
      isTable: false, isRead: false, isSeen: false, turn: 0, at: 0, data: null, stop: null, abort: null,
    });
  });

  function choose(next) {
    period = next;
    store.set('desk-period', next);
    const address = new URL(location.href);
    address.searchParams.set('period', next);
    history.replaceState({}, '', address);
    cards.forEach((card) => {
      if (!card.isDated) return;
      card.isRead = false;
      if (card.isSeen) read(card);
    });
  }

  if (picker) {
    const kept = store.get('desk-period');
    const isAsked = new URLSearchParams(location.search).has('period');
    if (!isAsked && kept && [...picker.options].some((option) => option.value === kept)) period = kept;
    picker.value = period;
    picker.addEventListener('change', () => choose(picker.value));
  }

  cards.forEach((card) => seen.observe(card.box));
  setInterval(() => {
    if (document.hidden) return;
    cards.forEach((card) => { if (card.refresh && card.isSeen && card.at && Date.now() - card.at >= card.refresh && card.body.getAttribute('aria-busy') === 'false') read(card, true); });
  }, 1000);

  document.addEventListener('click', (event) => {
    const row = event.target.closest('.dk-widget tr[data-url]');
    if (row && !event.target.closest('a, button') && getSelection().isCollapsed) location.assign(row.dataset.url);
  });
})();
