(() => {
  'use strict';

  const { say, el, openPop, closePop, toast, isMirrored } = window.Desk;

  const NAMES = { B: 'STRONG', I: 'EM', STRIKE: 'S', DEL: 'S', INS: 'U', H1: 'H2', H5: 'H4', H6: 'H4' };
  const KEPT = {
    P: [], BR: [], HR: [], H2: [], H3: [], H4: [], STRONG: [], EM: [], U: [], S: [], SUB: [], SUP: [], CODE: [], UL: [], OL: ['start'], LI: [], BLOCKQUOTE: [], PRE: [],
    A: ['href', 'title', 'target'], IMG: ['src', 'alt', 'title', 'width', 'height'], FIGURE: [], FIGCAPTION: [],
    TABLE: [], CAPTION: [], THEAD: [], TBODY: [], TFOOT: [], TR: [], TH: ['colspan', 'rowspan'], TD: ['colspan', 'rowspan'],
  };
  const GONE = 'script, style, template, noscript, svg, math, iframe, object, embed, head, title, link, meta, base, button, input, select, textarea, video, audio, canvas';
  const BLOCKS = 'P, H2, H3, H4, BLOCKQUOTE, PRE, LI, TD, TH, FIGCAPTION';
  const STYLES = { p: say('Text'), h2: say('Heading'), h3: say('Small heading'), pre: say('Code') };
  const TOOLS = {
    bold: { icon: 'bold', label: say('Bold'), keys: 'Ctrl B', run: 'bold' },
    italic: { icon: 'italic', label: say('Italic'), keys: 'Ctrl I', run: 'italic' },
    strike: { icon: 'strike', label: say('Strike through'), run: 'strikeThrough' },
    code: { icon: 'code', label: say('Code') },
    link: { icon: 'link', label: say('Link'), keys: 'Ctrl K' },
    list: { icon: 'list', label: say('List'), run: 'insertUnorderedList' },
    numbers: { icon: 'numbers', label: say('Numbered list'), run: 'insertOrderedList' },
    quote: { icon: 'quote', label: say('Quote') },
    line: { icon: 'line', label: say('Line') },
    image: { icon: 'image', label: say('Picture') },
  };
  const GROUPS = [['heading'], ['bold', 'italic', 'strike', 'code', 'link'], ['list', 'numbers', 'quote'], ['image', 'line']];
  const inert = document.implementation.createHTMLDocument('');
  const escape = (text) => text.replace(/[&<>"]/g, (sign) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[sign]);
  const isSafe = (address, protocols) => !/[\x00-\x20]/.test(address) && (protocols.test(address) || !/^[^/?#]*:/.test(address));

  /** Clean pasted HTML, such as text from Word or another site. The server has the last word when it is saved. */
  function clean(html) {
    const page = new DOMParser().parseFromString(html, 'text/html');
    page.querySelectorAll(GONE).forEach((node) => node.remove());
    const walk = (parent) => [...parent.childNodes].forEach((node) => {
      if (node.nodeType === Node.TEXT_NODE) return;
      if (node.nodeType !== Node.ELEMENT_NODE) return void node.remove();
      walk(node);
      let name = NAMES[node.nodeName] || node.nodeName;
      if (name === 'STRONG' && /^(normal|400)$/.test(node.style.fontWeight)) name = 'SPAN';
      if (name === 'SPAN' && /^(bold|[6-9]00)$/.test(node.style.fontWeight)) name = 'STRONG';
      if (name === 'SPAN' && node.style.fontStyle === 'italic') name = 'EM';
      if (name === 'DIV' && !node.querySelector(BLOCKS)) name = 'P';
      const isUseful = name === 'A' ? isSafe(node.getAttribute('href') || ':', /^(https?|mailto|tel):/i) : name === 'IMG' ? /^https?:/i.test(node.getAttribute('src') || '') : true;
      if (!KEPT[name] || !isUseful) return void node.replaceWith(...node.childNodes);
      const next = page.createElement(name);
      KEPT[name].forEach((attribute) => { if (node.getAttribute(attribute)) next.setAttribute(attribute, node.getAttribute(attribute)); });
      next.append(...node.childNodes);
      node.replaceWith(next);
    });
    walk(page.body);
    return page.body.innerHTML.trim();
  }

  window.Desk.editor = (entry, changed, { upload, typeOf, waiting, fail }) => {
    const box = entry.querySelector('[data-control]');
    const text = box.querySelector('.dk-prose');
    const tools = box.dataset.tools.split(',').filter(Boolean);
    const max = Number(box.dataset.max) || 0;
    const isLocked = 'locked' in box.dataset;
    const library = JSON.parse(box.dataset.library || 'null');
    const buttons = {};
    let stored = box.dataset.value || '';
    let isTouched = false;
    let cached = null;
    let range = null;
    let sending = 0;

    const run = (name, value = null) => document.execCommand(name, false, value);
    const isBlank = () => text.textContent.trim() === '' && !text.querySelector('img, hr, li');
    const node = () => { const at = getSelection().anchorNode; return at && text.contains(at) ? (at.nodeType === Node.ELEMENT_NODE ? at : at.parentElement) : null; };
    const around = (selector) => { const found = node()?.closest(selector); return found && found !== text && text.contains(found) ? found : null; };
    const keep = () => { const now = getSelection(); if (now.rangeCount && text.contains(now.anchorNode)) range = now.getRangeAt(0).cloneRange(); };
    const back = () => {
      text.focus({ preventScroll: true });
      if (!range || !text.contains(range.startContainer)) return;
      const now = getSelection();
      now.removeAllRanges();
      now.addRange(range);
    };
    const caret = (target, atEnd = true) => { const at = document.createRange(); at.selectNodeContents(target); at.collapse(!atEnd); const now = getSelection(); now.removeAllRanges(); now.addRange(at); };
    const read = () => {
      if (!isTouched) return stored;
      if (cached !== null) return cached;
      if (isBlank()) return (cached = '');
      const copy = inert.importNode(text, true);
      copy.querySelectorAll('img[data-token]').forEach((image) => { image.setAttribute('src', image.dataset.token); });
      copy.querySelectorAll('[data-token], [class], [style]').forEach((item) => ['data-token', 'class', 'style'].forEach((name) => item.removeAttribute(name)));
      return (cached = copy.innerHTML.replace(/(?<=[^\s>])&nbsp;(?=<)|(?<=>)&nbsp;(?=[^\s<&])/g, ' '));
    };
    const count = max ? entry.querySelector('.dk-entry__label').appendChild(el('span', { class: 'dk-entry__count', 'aria-hidden': 'true' })) : null;
    const paint = () => {
      text.classList.toggle('is-blank', isBlank() && !text.querySelector('blockquote, pre, h2, h3'));
      if (count) count.textContent = text.textContent.length >= max * 0.8 ? `${text.textContent.length} / ${max}` : '';
      const isHere = document.activeElement === text;
      const states = {
        bold: isHere && document.queryCommandState('bold') && !around('h2, h3, h4'), italic: isHere && document.queryCommandState('italic'), strike: isHere && document.queryCommandState('strikeThrough'),
        code: isHere && around('code'), link: isHere && around('a'), list: isHere && around('ul, ol')?.nodeName === 'UL', numbers: isHere && around('ul, ol')?.nodeName === 'OL', quote: isHere && around('blockquote'),
      };
      if (isHere || !box.contains(document.activeElement)) Object.entries(states).forEach(([name, is]) => buttons[name]?.setAttribute('aria-pressed', String(!!is)));
      if (buttons.heading && isHere) buttons.heading.firstChild.textContent = STYLES[around('h2, h3, h4, pre')?.nodeName.toLowerCase().replace('h4', 'h3')] || STYLES.p;
    };
    const touch = () => { isTouched = true; cached = null; paint(); changed(); };
    const show = (html) => {
      stored = html;
      isTouched = false;
      cached = null;
      text.innerHTML = html.replaceAll(/ src="(desk:[^"]*)"/g, (all, token) => ` src="${escape(waiting(token))}" data-token="${token}"`);
      paint();
    };

    /* What the buttons do */

    const style = (name) => { run('formatBlock', `<${name}>`); };
    const quote = () => {
      if (!around('blockquote')) return void style('blockquote');
      run('outdent');
      if (!around(BLOCKS)) style('p');
    };
    const inlineCode = () => {
      const open = around('code');
      if (open) {
        const at = document.createRange();
        at.selectNode(open);
        const now = getSelection();
        now.removeAllRanges();
        now.addRange(at);
        return void run('insertHTML', escape(open.textContent));
      }
      const chosen = getSelection().toString();
      if (chosen) run('insertHTML', `<code>${escape(chosen)}</code>`);
      else toast(say('Select the text to show as code first.'), 'danger');
    };
    const link = () => {
      const open = around('a');
      if (!open && getSelection().isCollapsed) return void toast(say('Select the text to link first.'), 'danger');
      if (open) { const at = document.createRange(); at.selectNodeContents(open); getSelection().removeAllRanges(); getSelection().addRange(at); }
      keep();
      const input = el('input', { type: 'text', inputmode: 'url', autocomplete: 'off', placeholder: 'https://', 'aria-label': say('Address'), value: open?.getAttribute('href') || '' });
      const save = () => {
        let address = input.value.trim();
        if (/^[^\s@/]+@[^\s@/]+\.\w+$/.test(address)) address = `mailto:${address}`;
        else if (/^[\w-]+(\.[\w-]+)+([/?#:]|$)/.test(address)) address = `https://${address}`;
        if (address && !isSafe(address, /^(https?|mailto|tel):/i)) return void input.closest('.dk-input').classList.add('is-wrong');
        closePop();
        back();
        run(address ? 'createLink' : 'unlink', address || null);
        getSelection().collapseToEnd();
      };
      input.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); event.stopPropagation(); save(); } });
      openPop(buttons.link, el('div', { class: 'dk-insert' }, el('label', { class: 'dk-input' }, input),
        el('button', { type: 'button', class: 'dk-button dk-button--main', onclick: save }, say('Apply')),
        open ? el('button', { type: 'button', class: 'dk-round', icon: 'trash', title: say('Remove the link'), 'aria-label': say('Remove the link'), onclick: () => { input.value = ''; save(); } }) : null), { label: say('Link'), width: 360, back: text });
      input.focus();
      input.select();
    };
    const line = () => run('insertHTML', '<hr><p><br></p>');

    /* Pictures */

    const chooser = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/gif,image/webp,image/avif', multiple: true, hidden: true, onchange: () => { const files = [...chooser.files]; chooser.value = ''; addPictures(files); } });
    const insertPicture = (attributes) => {
      back();
      if ((around(BLOCKS) || text).textContent.trim()) run('insertParagraph');
      run('insertHTML', `<img ${attributes}>`);
      run('insertParagraph');
      keep();
    };
    const browse = async () => {
      const files = await window.Desk.pickMedia(library, { types: chooser.accept.split(',').map((type) => type.replace('image/', '')).concat('jpg'), title: say('Add pictures'), many: true });
      files.forEach((file) => insertPicture(`src="${escape(file.url)}" alt="${escape(file.alt)}"`));
      if (files.length) touch();
    };
    const addPictures = async (files) => {
      for (const file of files) {
        sending++;
        box.dataset.sending = say('Sending the picture…');
        box.classList.add('is-sending');
        changed();
        let problem = '';
        try {
          const data = await upload(entry.dataset.field, file);
          insertPicture(`src="${URL.createObjectURL(file)}" data-token="${escape(data.value)}" alt=""`);
        } catch (error) {
          problem = error.message;
        }
        sending--;
        box.classList.toggle('is-sending', sending > 0);
        touch();
        if (problem) return void fail(problem);
      }
    };
    const picture = (image) => {
      const input = el('input', { type: 'text', autocomplete: 'off', maxlength: '250', placeholder: say('What the picture shows'), 'aria-label': say('Description'), value: image.alt });
      const save = () => { if (image.alt !== input.value.trim()) { image.alt = input.value.trim(); touch(); } closePop(); };
      input.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); event.stopPropagation(); save(); } });
      openPop(image, el('div', { class: 'dk-insert' }, el('label', { class: 'dk-input' }, input),
        el('button', { type: 'button', class: 'dk-button dk-button--main', onclick: save }, say('Apply')),
        el('button', { type: 'button', class: 'dk-round', icon: 'trash', title: say('Remove the picture'), 'aria-label': say('Remove the picture'), onclick: () => { closePop(); image.remove(); touch(); text.focus(); } })), { label: say('Picture'), width: 380, back: text });
      input.focus();
    };

    const actions = { code: inlineCode, link, quote, line, image: () => { keep(); if (library) browse(); else chooser.click(); } };
    const press = (name) => { back(); if (actions[name]) actions[name](); else run(TOOLS[name].run); keep(); paint(); };

    /* The bar */

    if (!isLocked) {
      const bar = el('div', { class: 'dk-rich__bar', role: 'toolbar', 'aria-label': say('Format :field', { field: entry.dataset.label }) });
      GROUPS.map((group) => group.filter((name) => tools.includes(name))).filter((group) => group.length).forEach((group) => bar.append(el('div', {}, group.map((name) => {
        if (name === 'heading') {
          return (buttons.heading = el('button', { type: 'button', class: 'dk-rich__style', 'aria-haspopup': 'dialog', onclick: (event) => {
            const button = event.currentTarget;
            if (button.classList.contains('is-open')) return void closePop();
            keep();
            openPop(button, el('div', { class: 'dk-pop__list' }, Object.entries(STYLES).map(([tag, label]) => el('button', { type: 'button', class: `dk-option dk-style--${tag}`, onclick: () => { closePop(); back(); style(tag); keep(); paint(); } }, label))), { label: say('Style of the text'), width: 190, back: text });
          } }, el('span', {}, STYLES.p), el('i', { icon: 'down' }).firstChild));
        }
        const tool = TOOLS[name];
        return (buttons[name] = el('button', { type: 'button', class: 'dk-round', icon: tool.icon, title: tool.keys ? `${tool.label} (${tool.keys})` : tool.label, 'aria-label': tool.label, 'aria-pressed': ['line', 'image'].includes(name) ? null : 'false', onclick: () => press(name) }));
      }))));
      bar.append(el('div', { class: 'dk-rich__end' },
        el('button', { type: 'button', class: 'dk-round', icon: 'undo', title: `${say('Undo')} (Ctrl Z)`, 'aria-label': say('Undo'), onclick: () => { back(); run('undo'); } }),
        el('button', { type: 'button', class: 'dk-round', icon: 'redo', title: `${say('Redo')} (Ctrl Shift Z)`, 'aria-label': say('Redo'), onclick: () => { back(); run('redo'); } })));
      bar.addEventListener('pointerdown', (event) => { if (event.target.closest('button')) event.preventDefault(); });
      bar.addEventListener('keydown', (event) => {
        const all = [...bar.querySelectorAll('button')];
        const move = { ArrowLeft: isMirrored ? 1 : -1, ArrowRight: isMirrored ? -1 : 1 }[event.key];
        if (!move) return;
        event.preventDefault();
        all[(all.indexOf(document.activeElement) + move + all.length) % all.length].focus();
      });
      box.prepend(bar);
      box.append(chooser);
    }

    /* Typing */

    const SIGNS = { '#': 'h2', '##': 'h3', '-': 'list', '*': 'list', '1.': 'numbers', '>': 'quote', '```': 'pre' };
    const sign = () => {
      const block = around(BLOCKS);
      const now = getSelection();
      if (!block || block.nodeName !== 'P' || !now.isCollapsed) return false;
      const at = document.createRange();
      at.selectNodeContents(block);
      at.setEnd(now.anchorNode, now.anchorOffset);
      const name = SIGNS[at.toString()];
      if (!name || !(['h2', 'h3', 'pre'].includes(name) ? tools.includes('heading') : tools.includes(name))) return false;
      now.removeAllRanges();
      now.addRange(at);
      run('delete');
      if (name === 'quote') style('blockquote');
      else if (TOOLS[name]) run(TOOLS[name].run);
      else style(name);
      return true;
    };
    text.addEventListener('keydown', (event) => {
      const isCommand = event.ctrlKey || event.metaKey;
      if (isCommand && event.key.toLowerCase() === 'k' && tools.includes('link')) { event.preventDefault(); keep(); return void link(); }
      if (isCommand && { b: 'bold', i: 'italic' }[event.key.toLowerCase()] && !tools.includes({ b: 'bold', i: 'italic' }[event.key.toLowerCase()])) return void event.preventDefault();
      if (isCommand && event.key.toLowerCase() === 'u') return void event.preventDefault();
      if (event.key === 'Tab' && around('li')) { event.preventDefault(); return void run(event.shiftKey ? 'outdent' : 'indent'); }
      if (event.key !== 'Enter' || event.shiftKey) return;
      const code = around('pre');
      if (code) {
        event.preventDefault();
        const now = getSelection();
        const rest = document.createRange();
        rest.selectNodeContents(code);
        rest.setStart(now.anchorNode, now.anchorOffset);
        if (rest.toString().trim() === '' && /\n\n?$/.test(code.textContent)) {
          code.textContent = code.textContent.replace(/\n+$/, '');
          const next = el('p', {}, el('br'));
          code.after(next);
          caret(next, false);
          return void touch();
        }
        return void run('insertText', '\n');
      }
      const block = around('blockquote');
      if (block && (around(BLOCKS) || block).textContent.trim() === '') { event.preventDefault(); quote(); }
    });
    text.addEventListener('beforeinput', (event) => {
      if (event.inputType === 'insertText' && event.data === ' ' && sign()) return void event.preventDefault();
      if (['formatBold', 'formatItalic', 'formatUnderline'].includes(event.inputType) && !tools.includes(event.inputType.slice(6).toLowerCase())) event.preventDefault();
    });
    text.addEventListener('input', touch);
    text.addEventListener('focus', () => {
      if (!isBlank() || text.querySelector('p, h2, h3, blockquote, pre')) return;
      text.innerHTML = '<p><br></p>';
      caret(text.firstChild, false);
    });
    text.addEventListener('blur', () => setTimeout(paint));
    text.addEventListener('click', (event) => {
      if (event.target.nodeName === 'A') event.preventDefault();
      if (event.target.nodeName === 'IMG' && !isLocked) picture(event.target);
    });
    document.addEventListener('selectionchange', () => { if (document.activeElement === text) { keep(); paint(); } });

    /* Pasting and dropping */

    const pictures = (data) => [...(data?.files || [])].filter((file) => file.type.startsWith('image/') && typeOf(file.name));
    text.addEventListener('paste', (event) => {
      event.preventDefault();
      const data = event.clipboardData;
      const html = data.getData('text/html');
      const plain = data.getData('text/plain');
      if (!html && pictures(data).length) return void (tools.includes('image') ? (keep(), addPictures(pictures(data))) : fail(say('This text has no pictures.')));
      if (around('pre')) return void run('insertText', plain);
      if (html) {
        let safe = clean(html);
        if (!tools.includes('image')) safe = safe.replace(/<img[^>]*>/g, '');
        return void run('insertHTML', safe);
      }
      const isAddress = /^https?:\/\/\S+$/.test(plain.trim());
      if (isAddress && tools.includes('link')) return void run(getSelection().isCollapsed ? 'insertHTML' : 'createLink', getSelection().isCollapsed ? `<a href="${escape(plain.trim())}">${escape(plain.trim())}</a>` : plain.trim());
      if (!plain.includes('\n')) return void run('insertText', plain);
      run('insertHTML', plain.replace(/\r\n?/g, '\n').trim().split(/\n{2,}/).map((part) => `<p>${escape(part).replace(/\n/g, '<br>')}</p>`).join(''));
    });
    text.addEventListener('dragover', (event) => { if (event.dataTransfer?.types.includes('Files')) event.preventDefault(); });
    text.addEventListener('drop', (event) => {
      if (!event.dataTransfer?.types.includes('Files')) return;
      event.preventDefault();
      const files = pictures(event.dataTransfer);
      if (!files.length || !tools.includes('image')) return void fail(tools.includes('image') ? say('Drop a picture here.') : say('This text has no pictures.'));
      const at = document.caretRangeFromPoint?.(event.clientX, event.clientY);
      if (at && text.contains(at.startContainer)) range = at;
      addPictures(files);
    });

    run('defaultParagraphSeparator', 'p');
    run('styleWithCSS', false);
    text.contentEditable = String(!isLocked);
    text.dataset.placeholder = box.dataset.placeholder || '';
    show(stored);
    return {
      get: read,
      settle: (saved, wasTouched) => {
        if (!wasTouched && document.activeElement !== text) show(saved);
        else {
          const page = new DOMParser().parseFromString(saved, 'text/html');
          const fresh = [...page.images];
          const shown = [...text.querySelectorAll('img')];
          if (fresh.length === shown.length) shown.forEach((image, index) => { image.setAttribute('src', fresh[index].getAttribute('src')); delete image.dataset.token; });
          stored = saved;
          isTouched = wasTouched;
          cached = null;
        }
        return saved;
      },
      focus: () => text.focus(),
      mark: text,
      problem: () => (sending ? say('Wait until the picture is sent.') : ''),
    };
  };
})();
