'use strict';

/* The buttons at the top of a page. */
(() => {
  const { say, el, memory, toast, ask, post, openModal, schema } = window.Desk;
  let isBusy = false;

  const failed = { status: 0, data: { message: say('There is no connection. Nothing was changed.') } };
  const send = (url, values = {}) => post(url, { values }).catch(() => failed);

  function leave(message) {
    memory.set('desk-flash', message);
    location.reload();
  }

  async function askFor(url, button) {
    const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!response.ok) throw new Error(`Request failed: ${response.status}`);
    const data = await response.json();
    const body = el('div', { class: 'dk-modal' });
    const label = button.textContent.trim();
    const isDanger = 'danger' in button.dataset;
    const submit = el('button', { type: 'submit', class: `dk-button ${isDanger ? 'dk-button--danger' : 'dk-button--main'}`, 'data-dk-submit': '' }, label);
    let form = null;
    const dialog = openModal({
      title: label, text: button.dataset.question, size: 'lg', body, submit,
      guard: async () => !form.isSaving() && (!form.isDirty() || Boolean(await ask({ title: say('Leave without running?'), text: say('What you wrote in this form will be lost.'), button: say('Leave'), danger: true }))),
      onsubmit: () => false,
      onclose: () => form.stop(),
    });
    body.innerHTML = data.html;
    form = window.Desk.mount(body.closest('form'), data.schema, { saved: (answer) => { dialog.close('yes'); leave(answer.message); } });
  }

  async function run(button) {
    if (isBusy) return;
    if (window.Desk.form?.isDirty()) return void toast(say('Save or discard your changes first.'), 'danger');
    const url = `${schema.url}/button/${encodeURIComponent(button.dataset.dkButton)}`;
    const { question } = button.dataset;
    isBusy = true;

    try {
      if ('form' in button.dataset) {
        await askFor(url, button).catch(() => toast(say('This could not be loaded.'), 'danger'));
        return;
      }
      if (question && !(await ask({ title: button.textContent.trim(), text: question, button: button.textContent.trim(), danger: 'danger' in button.dataset }))) return;
      button.disabled = true;
      const { status, data } = await send(url);
      if (status === 200) leave(data.message);
      else toast(data.message, 'danger');
    } finally {
      isBusy = false;
      button.disabled = false;
    }
  }

  document.querySelectorAll('[data-dk-button]').forEach((button) => button.addEventListener('click', () => run(button)));
})();
