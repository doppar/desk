(() => {
  'use strict';

  const { say, el, schema: page, memory, toast, copyText, openModal, post } = window.Desk;

  const fail = (error) => toast(error instanceof TypeError ? say('There is no connection.') : error.message, 'danger');

  /** Go on after a change. The message shows on the page that opens. */
  function leave(data) {
    if (data.message) memory.set('desk-flash', data.message);
    location.assign(data.url);
  }

  function showErrors(form, errors) {
    form.querySelectorAll('[data-entry]').forEach((entry) => {
      const message = errors[entry.dataset.entry];
      const note = entry.querySelector('[data-error]');
      note.hidden = !message;
      note.textContent = message || '';
      entry.querySelector('input').toggleAttribute('aria-invalid', Boolean(message));
    });
    form.querySelector('[aria-invalid]')?.focus();
  }

  async function send(form) {
    const button = form.querySelector('[type=submit]');
    if (button.disabled) return;
    button.disabled = true;
    try {
      const { status, data } = await post(form.getAttribute('action') || location.pathname, Object.fromEntries(new FormData(form)));
      showErrors(form, data.errors || {});
      if (status === 200 && data.url) return void leave(data);
      if (status === 200) {
        const note = document.querySelector('[data-notice]');
        note.textContent = data.notice;
        note.hidden = false;
      } else if (!data.errors) toast(data.message, 'danger');
      form.querySelectorAll('[autocomplete=one-time-code]').forEach((field) => { field.value = ''; });
    } catch (error) {
      fail(error);
    }
    button.disabled = false;
  }

  document.addEventListener('submit', (event) => {
    if (!event.target.matches('[data-dk-account]')) return;
    event.preventDefault();
    send(event.target);
  });

  document.addEventListener('click', (event) => {
    const reveal = event.target.closest('[data-reveal]');
    if (reveal) {
      const field = reveal.closest('.dk-input').querySelector('input');
      const isShown = field.type === 'password';
      field.type = isShown ? 'text' : 'password';
      reveal.setAttribute('aria-pressed', String(isShown));
      reveal.setAttribute('aria-label', isShown ? say('Hide the password') : say('Show the password'));
    }
    const step = event.target.closest('[data-two-factor]')?.dataset.twoFactor;
    if (step) twoFactor[step]();
    if (event.target.closest('[data-devices]')) {
      confirmPassword({ title: say('Log out other devices'), text: say('Everybody who uses your account somewhere else has to log in again.'), button: say('Log out'), url: 'devices', done: leave });
    }
  });

  document.addEventListener('input', (event) => {
    const field = event.target;
    if (field.autocomplete === 'one-time-code' && field.value.replace(/\D/g, '').length === 6) field.form.requestSubmit();
    const profile = field.closest('[data-dk-profile]');
    if (profile && field.name === 'email') {
      profile.querySelector('[data-entry=current_password]').hidden = field.value.trim().toLowerCase() === page.email.toLowerCase();
    }
  });

  /* Two-factor authentication */

  function entry(label, props) {
    const id = `modal-${props.name}`;
    return el('div', { class: 'dk-entry', 'data-entry': props.name },
      el('div', { class: 'dk-entry__label' }, el('label', { for: id }, label)),
      el('div', { class: 'dk-input' }, el('input', { id, autofocus: true, maxlength: '255', ...props })),
      el('p', { class: 'dk-entry__error', 'data-error': '', hidden: true }));
  }

  /** Open a modal with one field that is sent to the server. It stays open until the answer is right. */
  function askFor({ title, text, button, danger = false, body, url, done, onclose }) {
    const submit = el('button', { type: 'submit', class: `dk-button dk-button--main${danger ? ' dk-button--danger' : ''}` }, button);
    const dialog = openModal({
      title, text, submit, body, onclose,
      onsubmit: () => {
        if (submit.disabled) return false;
        submit.disabled = true;
        const field = body.querySelector('input');
        post(`${page.url}/${url}`, { [field.name]: field.value }).then(({ status, data }) => {
          if (status === 200) {
            dialog.close('yes');
            done(data);
          } else if (data.errors) showErrors(body, data.errors);
          else toast(data.message, 'danger');
        }).catch(fail).finally(() => { submit.disabled = false; });
        return false;
      },
    });
  }

  const confirmPassword = (options) => askFor({
    ...options,
    body: el('div', {}, entry(say('Your password'), { name: 'password', type: 'password', autocomplete: 'current-password' })),
  });

  function showCodes({ codes }) {
    const list = codes.join('\n');
    const link = URL.createObjectURL(new Blob([`${list}\n`], { type: 'text/plain' }));
    openModal({
      title: say('Save your recovery codes'),
      text: say('Each code logs you in once when you do not have your phone. You cannot see them again after you close this.'),
      submit: el('button', { type: 'submit', class: 'dk-button dk-button--main', autofocus: true }, say('I saved them')),
      dismiss: say('Close'),
      body: el('div', {},
        el('ol', { class: 'dk-codes' }, codes.map((code) => el('li', {}, code))),
        el('div', { class: 'dk-codes__tools' },
          el('button', { type: 'button', class: 'dk-button', onclick: () => copyText(list) }, say('Copy')),
          el('a', { class: 'dk-button', href: link, download: 'recovery-codes.txt' }, say('Download')))),
      onclose: () => { URL.revokeObjectURL(link); location.reload(); },
    });
  }

  function setUp({ secret, qr }) {
    askFor({
      title: say('Turn on two-factor authentication'),
      text: say('Scan the picture with an authenticator app, then type the 6 digits it shows.'),
      button: say('Turn on'),
      url: 'two-factor/confirm',
      done: showCodes,
      body: el('div', { class: 'dk-setup' },
        el('img', { src: qr, alt: say('QR code for your authenticator app'), width: '184', height: '184' }),
        el('p', {}, say('No camera? Type this key in the app:')),
        el('button', { type: 'button', class: 'dk-setup__key', title: say('Copy the key'), onclick: () => copyText(secret.replaceAll(' ', '')) }, secret),
        entry(say('Code'), { name: 'code', type: 'text', inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: '7', class: 'dk-code-input' })),
    });
  }

  const twoFactor = {
    start: () => confirmPassword({ title: say('Turn on two-factor authentication'), text: say('Confirm that it is you.'), button: say('Continue'), url: 'two-factor/start', done: setUp }),
    codes: () => confirmPassword({ title: say('New recovery codes'), text: say('The codes you saved before stop working.'), button: say('Create codes'), url: 'two-factor/codes', done: showCodes }),
    disable: () => confirmPassword({ title: say('Turn off two-factor authentication'), text: say('Your password alone is enough to log in after this.'), button: say('Turn off'), danger: true, url: 'two-factor/disable', done: leave }),
  };
})();
