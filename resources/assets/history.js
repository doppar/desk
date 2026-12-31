/* What happened to a row, and putting earlier values back. */
window.Desk.openHistory = async ({ url, isBusy = () => false, done = () => {} }) => {
  const { el, toast, ask, load, post, openModal } = window.Desk;
  const failed = { status: 0, data: { message: 'There is no connection. Nothing was changed.' } };
  let isWorking = false;

  const read = (before) => load('history', before ? { before } : {}, undefined, url);
  const list = el('ol', { class: 'dk-history' });
  const more = el('button', { type: 'button', class: 'dk-button', hidden: true, onclick: () => showMore() }, 'Show earlier changes');
  let next = null;

  function add(page) {
    list.insertAdjacentHTML('beforeend', page.html);
    next = page.next;
    more.hidden = next === null;
  }

  async function showMore() {
    if (more.disabled) return;
    const last = list.lastElementChild;
    more.disabled = true;
    try {
      add(await read(next));
      last?.nextElementSibling?.querySelector('button')?.focus();
    } catch {
      toast('The earlier changes could not be loaded.', 'danger');
    } finally {
      more.disabled = false;
    }
  }

  const questions = {
    field: null,
    change: { title: 'Undo this change?', text: 'Every field that this change touched gets its earlier value back.', button: 'Undo' },
    row: { title: 'Go back to before this change?', text: 'This also undoes everything that changed later. Going back is kept in the history, so you can undo it as well.', button: 'Go back' },
  };

  async function undo(button) {
    if (isWorking) return;
    if (isBusy()) return void toast('Save or discard your changes first.', 'danger');
    isWorking = true;

    try {
      const { undo: scope, field = '' } = button.dataset;
      const body = { change: Number(button.closest('[data-change]').dataset.change), scope, field };
      if (questions[scope] && !(await ask({ ...questions[scope], icon: 'undo' }))) return;

      let { status, data } = await post(`${url}/undo`, body).catch(() => failed);
      if (status === 409) {
        if (!(await ask({ title: 'Changed again since', text: data.message, button: 'Undo anyway' }))) return;
        ({ status, data } = await post(`${url}/undo`, { ...body, force: true }).catch(() => failed));
      }
      if (status !== 200) return void toast(data.message, 'danger');

      dialog.close('');
      if (done(data.message) !== false) toast(data.message);
    } finally {
      isWorking = false;
    }
  }

  let first;
  try {
    first = await read();
  } catch {
    return void toast('The history could not be loaded.', 'danger');
  }

  add(first);
  list.addEventListener('click', (event) => {
    const button = event.target.closest('[data-undo]');
    if (button) undo(button);
  });

  const dialog = openModal({
    title: 'History', text: first.title, icon: 'clock', size: 'lg',
    body: first.html === ''
      ? el('div', { class: 'dk-history__blank' }, el('i', { icon: 'clock' }), el('b', {}, 'Nothing has changed yet'), el('p', {}, 'Every change from now on shows here.'))
      : el('div', {}, list, el('div', { class: 'dk-history__more' }, more)),
  });
};
