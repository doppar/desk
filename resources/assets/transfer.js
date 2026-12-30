/* Saving rows as a file, and adding rows with one. */
(() => {
  const { el, toast, ask, openPop, closePop, openModal, post, sendFile, renewToken } = window.Desk;
  const number = new Intl.NumberFormat('en');
  const rowsOf = (count) => `${number.format(count)} ${count === 1 ? 'row' : 'rows'}`;
  const linesOf = (count) => `${number.format(count)} ${count === 1 ? 'line' : 'lines'}`;

  /** Pick one of a few, side by side. */
  function choices(label, name, items, chosen) {
    return el('div', { class: 'dk-entry' },
      el('div', { class: 'dk-entry__label' }, label),
      el('div', { class: 'dk-choices', role: 'radiogroup', 'aria-label': label }, items.map(([value, text]) => el('label', { class: 'dk-choice' },
        el('input', { type: 'radio', name, value, checked: value === chosen }), el('span', {}, text)))));
  }

  /* Export */

  /** Send a form out of sight. A file is saved by the browser, and anything else that arrives is an error. */
  function download(url, values) {
    const name = `desk-export-${Date.now()}`;
    const frame = el('iframe', { name, hidden: true });
    const form = el('form', { method: 'post', action: url, target: name, hidden: true }, Object.entries(values).map(([key, value]) => el('input', { type: 'hidden', name: key, value })));
    const token = el('input', { type: 'hidden', name: '_token' });
    let isSecond = false;
    const send = () => { token.value = document.querySelector('meta[name="csrf-token"]')?.content || ''; form.submit(); };
    form.append(token);
    document.body.append(frame, form);
    frame.addEventListener('load', async () => {
      let text = '';
      try {
        if (frame.contentWindow.location.href === 'about:blank') return;
        text = frame.contentDocument.body.textContent;
      } catch {}
      if (!isSecond) {
        isSecond = true;
        if (await renewToken().catch(() => false)) return void send();
      }
      let message = 'The file could not be made. Try it again.';
      try { message = JSON.parse(text).message || message; } catch {}
      toast(message, 'danger');
    });
    send();
    setTimeout(() => { frame.remove(); form.remove(); }, 3600000);
  }

  window.Desk.openExport = ({ url, label, excel, total, filter, sort, shown, all, keys, selected }) => {
    const matching = total == null ? 'Rows that match' : `${number.format(total)} that match`;
    const rows = [
      ...(selected ? [['selected', `${number.format(selected)} selected`]] : []),
      ...(filter ? [['filter', matching]] : []),
      ['all', filter || total == null ? 'All rows' : `All ${number.format(total)}`],
    ];
    const body = el('div', { class: 'dk-transfer' },
      rows.length > 1 ? choices('Rows', 'rows', rows, rows[0][0]) : null,
      shown.length < all ? choices('Columns', 'columns', [['shown', `${shown.length} shown`], ['all', `All ${all}`]], 'shown') : null,
      choices('File', 'format', [...(excel ? [['xlsx', 'Excel']] : []), ['csv', 'CSV']], excel ? 'xlsx' : 'csv'));
    const value = (name) => body.querySelector(`[name="${name}"]:checked`)?.value ?? { rows: 'all', columns: 'shown' }[name];
    openModal({
      title: rows.length > 1 || total == null ? `Export ${label}` : `Export ${number.format(total)} ${label}`, icon: 'download', size: 'md', body,
      submit: el('button', { type: 'submit', class: 'dk-button dk-button--main', autofocus: true }, 'Export'),
      onsubmit: () => {
        download(`${url}/export`, {
          format: value('format'), sort,
          filter: value('rows') === 'all' ? '' : filter,
          keys: value('rows') === 'selected' ? keys : '',
          columns: value('columns') === 'all' ? '' : shown.join(','),
        });
        toast('Your file is on its way.');
      },
    });
  };

  /* Import */

  window.Desk.openImport = ({ url, label, limit, done }) => {
    const stop = new AbortController();
    const body = el('div', { class: 'dk-transfer' });
    const back = el('button', { type: 'button', class: 'dk-button', hidden: true, onclick: () => match() }, 'Back');
    const submit = el('button', { type: 'submit', class: 'dk-button dk-button--main', hidden: true }, 'Check');
    let file = null;
    let next = () => {};
    let isRunning = false;
    let hasSaved = false;

    const show = (children, { button = '', run = () => {}, canGoBack = false, isWaiting = false } = {}) => {
      closePop();
      body.replaceChildren(...[children].flat(Infinity).filter(Boolean));
      submit.hidden = button === '';
      submit.disabled = isWaiting;
      submit.textContent = button;
      back.hidden = !canGoBack;
      next = run;
    };
    const wrong = (message) => el('p', { class: 'dk-transfer__wrong', role: 'alert' }, message);
    const bar = (text) => {
      const line = el('i', { style: 'width: 0' });
      const words = el('p', { 'aria-live': 'polite' }, text);
      return { node: el('div', { class: 'dk-transfer__wait' }, words, el('div', { class: 'dk-file__bar' }, line)), set: (part, text) => { line.style.width = `${Math.round(part * 100)}%`; if (text) words.textContent = text; } };
    };

    function choose(message = '') {
      const picker = el('input', { type: 'file', accept: '.csv,.tsv,.txt,.xlsx', hidden: true, onchange: () => picker.files[0] && send(picker.files[0]) });
      const box = el('div', {
        class: 'dk-file',
        ondragover: (event) => { event.preventDefault(); box.classList.add('is-over'); },
        ondragleave: () => box.classList.remove('is-over'),
        ondrop: (event) => { event.preventDefault(); box.classList.remove('is-over'); if (event.dataTransfer.files[0]) send(event.dataTransfer.files[0]); },
      }, el('button', { type: 'button', class: 'dk-file__pick', autofocus: true, onclick: () => picker.click() },
        el('i', { icon: 'upload' }).firstChild, el('span', {}, el('strong', {}, 'Choose a file'), ' or drop it here'), el('small', {}, `CSV or Excel, at most ${limit} MB`)), picker);
      show([message ? wrong(message) : null, box, el('p', { class: 'dk-transfer__note' }, 'The first line holds the names of the columns. ', el('a', { href: `${url}/import`, download: '' }, 'Download an example'))]);
    }

    async function send(chosen) {
      if (chosen.size > limit * 1048576) return choose(`Choose a file of at most ${limit} MB.`);
      const wait = bar(`Sending ${chosen.name}`);
      show(wait.node);
      try {
        file = await sendFile(`${url}/import`, chosen, { stops: [stop.signal], onprogress: (part) => wait.set(part, part === 1 ? 'Reading the file' : '') });
        file.name = chosen.name;
        file.by = file.ways[0].value;
        match();
      } catch (error) {
        if (error.name !== 'AbortError') choose(error.message);
      }
    }

    /** A button that opens a list to pick from. */
    function select(title, options, value, pick) {
      const text = el('span', {});
      const paint = () => { text.textContent = options.find((option) => option.value === value)?.label ?? ''; text.classList.toggle('is-blank', value === null); };
      const button = el('button', { type: 'button', class: 'dk-select', 'aria-label': title, 'aria-haspopup': 'dialog', onclick: () => {
        openPop(button, el('div', { class: 'dk-pop__list', role: 'radiogroup', 'aria-label': title }, options.map((option) => el('button', {
          type: 'button', class: 'dk-option', role: 'radio', 'aria-checked': String(option.value === value),
          onclick: () => { value = option.value; paint(); closePop(); pick(value); button.focus(); },
        }, el('span', {}, option.label), el('i', { class: 'dk-option__tick', icon: 'check' })))), { label: title, width: button.offsetWidth });
        const list = button.ownerDocument.querySelector('.dk-pop [aria-checked="true"], .dk-pop .dk-option');
        list?.focus();
      } }, text, el('i', { icon: 'down' }).firstChild);
      paint();
      return button;
    }

    function match(message = '') {
      const columns = [{ value: null, label: 'Leave out' }, ...file.columns.map((column, index) => ({ value: index, label: column.name }))];
      const fields = file.fields.filter((field) => field.name !== '@key' || file.by === '@key');
      const unused = el('span', {});
      const paintUnused = () => {
        const names = file.columns.filter((column, index) => !fields.some((field) => field.column === index)).map((column) => column.name);
        unused.textContent = names.length ? ` Not used: ${names.join(', ')}.` : '';
      };
      paintUnused();
      const lines = fields.map((field) => {
        const sample = el('small', {});
        const paint = () => { sample.textContent = field.column === null ? '' : file.columns[field.column].samples.join(' · '); };
        paint();
        const name = el('span', { class: 'dk-match__name' }, field.label, field.required && (field.name === '@key' || file.by === '') ? el('b', { title: 'Required' }, ' *') : null);
        return el('div', { class: 'dk-match__line' }, name, el('div', {}, select(`Column for ${field.label}`, columns, field.column, (value) => { field.column = value; paint(); paintUnused(); }), sample));
      });
      show([
        message ? wrong(message) : null,
        el('p', { class: 'dk-transfer__file' }, el('i', { icon: 'table' }).firstChild, el('strong', {}, file.name), el('span', {}, linesOf(file.rows))),
        file.ways.length > 1 ? el('div', { class: 'dk-entry' }, el('div', { class: 'dk-entry__label' }, 'Rows that are here already'), select('Rows that are here already', file.ways, file.by, (value) => { file.by = value; match(); })) : null,
        el('div', { class: 'dk-match' }, el('div', { class: 'dk-match__head' }, el('span', {}, 'Field'), el('span', {}, 'Column in your file')), lines),
        el('p', { class: 'dk-transfer__note' }, file.by === '' ? 'An empty cell gets the usual value of a new row.' : 'An empty cell keeps the value that is there.', unused),
      ], { button: 'Check the file', run: check });
    }

    /** Ask for the next lines until all are done. The server knows the position, so asking twice does no harm. */
    async function work(step, wait, text) {
      const map = Object.fromEntries(file.fields.filter((field) => field.column !== null).map((field) => [field.name, field.column]));
      let body = step === 'check' ? { begin: step, map, by: file.by } : { begin: step };
      let failures = 0;
      while (!stop.signal.aborted) {
        let answer = null;
        try { answer = await post(`${url}/import/${file.token}`, body); } catch {}
        if (answer?.status === 200) {
          failures = 0;
          body = {};
          wait.set(answer.data.done / answer.data.rows, `${text} ${number.format(answer.data.done)} of ${number.format(answer.data.rows)}`);
          if (step === 'run') hasSaved = true;
          if (answer.data.finished) return answer.data;
        } else if ((answer !== null && answer.status < 500) || ++failures > 3) {
          throw new Error(answer?.data.message || 'There is no connection.');
        } else {
          await new Promise((resolve) => setTimeout(resolve, failures * 1500));
        }
      }
      throw new DOMException('Stopped', 'AbortError');
    }

    const problems = (result) => (result.failed === 0 ? null : [
      el('ul', { class: 'dk-problem-list' }, result.problems.map((problem) => el('li', {}, el('b', {}, `Line ${number.format(problem.line)}`), el('span', {}, problem.text)))),
      el('p', { class: 'dk-transfer__note' }, result.failed > result.problems.length ? `These are the first ${result.problems.length}. ` : '', el('a', { href: `${url}/import/${file.token}`, download: '' }, 'Download the lines with a problem'), ', correct them and import that file.'),
    ]);
    const summary = (icon, tone, title, text) => el('div', { class: `dk-outcome dk-outcome--${tone}` }, el('i', { icon }).firstChild, el('div', {}, el('strong', {}, title), text ? el('p', {}, text) : null));

    async function check() {
      const wait = bar('Checking');
      show(wait.node, { button: 'Check the file', isWaiting: true });
      try {
        const result = await work('check', wait, 'Checked');
        const good = result.added + result.updated;
        const parts = [result.added ? `${rowsOf(result.added)} to add` : '', result.updated ? `${rowsOf(result.updated)} to update` : ''].filter(Boolean).join(', ');
        const left = result.failed === 0 ? '' : `${linesOf(result.failed)} ${result.failed === 1 ? 'has' : 'have'} a problem and will be left out.`;
        show([
          good === 0 ? summary('warning', 'danger', 'Nothing can be imported yet', 'Every line has a problem.') : summary(result.failed ? 'warning' : 'success', result.failed ? 'warning' : 'success', parts, left || 'Every line is fine.'),
          problems(result),
        ], { button: good === 0 ? '' : `Import ${rowsOf(good)}`, run, canGoBack: true });
      } catch (error) {
        if (error.name !== 'AbortError') match(error.message);
      }
    }

    async function run() {
      const wait = bar('Importing');
      isRunning = true;
      show(wait.node, { button: 'Import', isWaiting: true });
      try {
        const result = await work('run', wait, 'Imported');
        const parts = [result.added ? `${rowsOf(result.added)} added` : '', result.updated ? `${rowsOf(result.updated)} updated` : ''].filter(Boolean).join(', ');
        show([
          summary(result.failed ? 'warning' : 'success', result.failed ? 'warning' : 'success', parts || 'Nothing was imported', result.failed ? `${linesOf(result.failed)} ${result.failed === 1 ? 'was' : 'were'} left out.` : 'Every line was imported.'),
          problems(result),
        ], { button: 'Done', run: () => dialog.close('yes') });
        submit.focus();
      } catch (error) {
        if (error.name !== 'AbortError') show(wrong(`${error.message} Lines that were imported are kept. Go on to import the rest.`), { button: 'Go on', run });
      } finally {
        isRunning = false;
      }
    }

    const dialog = openModal({
      title: `Import ${label}`, icon: 'upload', size: 'lg', body, submit: el('div', { class: 'dk-dialog__end' }, back, submit), dismiss: 'Close',
      guard: async () => !isRunning || Boolean(await ask({ title: 'Stop the import?', text: 'Rows that were imported are kept. The rest of the file is left out.', button: 'Stop', danger: true })),
      onsubmit: () => { if (!submit.hidden && !submit.disabled) next(); return false; },
      onclose: () => { stop.abort(); if (hasSaved) done(); },
    });
    choose();
  };
})();
