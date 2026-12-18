/* Shared classic-admin helpers (fix round 2 split): pure helpers + */

export function normalizeFa(text) {
  return String(text ?? '')
    .normalize('NFC')
    .replace(/[يى]/g, 'ی')
    .replace(/ك/g, 'ک')
    .replace(/ة/g, 'ه')
    .replace(/[ً-ٰٟ]/g, '') // harakat / diacritics
    .replace(/‌/g, ' ') // ZWNJ -> space so «می‌شود» ~ «می شود»
    .replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
    .replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
    .replace(/\s+/g, ' ')
    .trim()
    .toLowerCase();
}

/* Search a settings index [{key,label,tab,tabLabel,description,hidden}] */
export function searchSettings(index, query) {
  const needle = normalizeFa(query);
  if (!needle) return [];
  const words = needle.split(' ');
  return index.filter((item) => {
    if (item.hidden) return false;
    const haystack = normalizeFa(
      `${item.label} ${item.key} ${item.description ?? ''} ${item.tabLabel ?? ''}`,
    );
    return words.every((word) => haystack.includes(word));
  });
}

export function createDirtyTracker() {
  const dirty = new Set();
  return {
    mark(tab) { dirty.add(String(tab)); },
    clear(tab) { dirty.delete(String(tab)); },
    isDirty(tab) { return tab === undefined ? dirty.size > 0 : dirty.has(String(tab)); },
    tabs() { return [...dirty]; },
  };
}

export function moveItem(list, from, to) {
  const next = [...list];
  if (from < 0 || from >= next.length || to < 0 || to >= next.length || from === to) {
    return next;
  }
  const [item] = next.splice(from, 1);
  next.splice(to, 0, item);
  return next;
}

export function graphemeLength(text) {
  const value = String(text ?? '').normalize('NFC');
  if (typeof Intl !== 'undefined' && Intl.Segmenter) {
    return [...new Intl.Segmenter('fa', { granularity: 'grapheme' }).segment(value)].length;
  }
  return [...value].length;
}

/* Form entries ([name, value] pairs, fields[key][sub] naming) into */
export function entriesToObject(entries) {
  const root = {};
  const isIndex = (part) => /^\d+$/.test(part);
  for (const [name, value] of entries) {
    const parts = String(name).replace(/\]/g, '').split('[').filter((p) => p !== '');
    let node = root;
    parts.forEach((part, i) => {
      if (i === parts.length - 1) {
        node[part] = value;
      } else {
        if (typeof node[part] !== 'object' || node[part] === null) {
          node[part] = isIndex(parts[i + 1]) ? [] : {};
        }
        node = node[part];
      }
    });
  }
  return root;
}

export function previewMessage(nonce, fields) {
  return { type: 'jaam-preview', nonce, fields };
}

export function isValidPreviewMessage(event, origin, nonce) {
  return Boolean(event)
    && event.origin === origin
    && event.data
    && event.data.type === 'jaam-preview'
    && nonce !== ''
    && event.data.nonce === nonce;
}

export function saveFailureKind(status, code) {
  if (code === 'nonce_expired' || status === 403) return 'nonce_expired';
  if (status === 409) return 'conflict';
  if (status === 428 || code === 'contact_confirmation_required') return 'contact_confirmation';
  if (status === 0) return 'network';
  return 'validation';
}

/* Depth-aware repeater reindex (panel nested repeaters + metabox */
export function reindexBracketName(name, depth, index) {
  let seen = 0;
  return String(name).replace(/\[(\d+|__INDEX__)\]/g, (match) => {
    seen += 1;
    return seen === depth ? `[${index}]` : match;
  });
}

export function reindexId(id, depth, index) {
  let seen = 0;
  return String(id).replace(/-(\d+|__INDEX__)(?=-|$)/g, (match) => {
    seen += 1;
    return seen === depth ? `-${index}` : match;
  });
}

export function toFaDigits(text) {
  return String(text ?? '').replace(/(\d)\.(\d)/g, '$1٫$2')
    .replace(/[0-9]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
}

export function rowHasContent(values) {
  return (values ?? []).some((value) => {
    const text = String(value ?? '').trim();
    return text !== '' && text !== '0';
  });
}

export function directChild(el, attr) {
  return [...(el?.children ?? [])].find((c) => c.hasAttribute?.(attr)) ?? null;
}

/* §5.2 confirm dialog: named action, focus on cancel, focus trap, */
export function createConfirm(doc, scope, onUnavailable) {
  let dialog = scope?.querySelector?.('[data-jaam-confirm]')
    ?? doc.querySelector?.('[data-jaam-confirm]');
  if (!dialog && typeof doc.createElement === 'function') {
    dialog = doc.createElement('dialog');
    dialog.className = 'jaam-confirm';
    dialog.setAttribute('data-jaam-confirm', '');
    dialog.setAttribute('aria-labelledby', 'jaam-confirm-title');
    const title = doc.createElement('h2');
    title.id = 'jaam-confirm-title';
    title.setAttribute('data-jaam-confirm-title', '');
    const message = doc.createElement('p');
    message.setAttribute('data-jaam-confirm-message', '');
    const actions = doc.createElement('div');
    actions.className = 'jaam-confirm-actions';
    const cancel = doc.createElement('button');
    cancel.type = 'button';
    cancel.className = 'button jaam-touch';
    cancel.setAttribute('data-jaam-confirm-cancel', '');
    cancel.textContent = 'انصراف';
    const ok = doc.createElement('button');
    ok.type = 'button';
    ok.className = 'button button-primary jaam-touch';
    ok.setAttribute('data-jaam-confirm-ok', '');
    actions.append(cancel, ok);
    dialog.append(title, message, actions);
    (doc.body ?? doc.root)?.appendChild(dialog);
  }
  let resolvePending = null;
  let returnFocus = null;
  if (dialog) {
    const finish = (value) => {
      dialog.close();
      returnFocus?.focus?.();
      resolvePending?.(value);
      resolvePending = null;
    };
    dialog.querySelector('[data-jaam-confirm-ok]')
      ?.addEventListener('click', () => finish(true));
    dialog.querySelector('[data-jaam-confirm-cancel]')
      ?.addEventListener('click', () => finish(false));
    dialog.addEventListener('cancel', (event) => {
      event.preventDefault(); finish(false);
    });
    dialog.addEventListener('keydown', (event) => {
      if (event.key !== 'Tab') return; // focus trap
      const focusables = [...dialog.querySelectorAll('button:not([disabled])')];
      const first = focusables[0];
      const last = focusables[focusables.length - 1];
      if (event.shiftKey && doc.activeElement === first) {
        event.preventDefault(); last.focus();
      } else if (!event.shiftKey && doc.activeElement === last) {
        event.preventDefault(); first.focus();
      }
    });
  }
  return (title, message, okLabel) => new Promise((resolve) => {
    if (!dialog || typeof dialog.showModal !== 'function') {
      onUnavailable?.();
      resolve(false);
      return;
    }
    resolvePending = resolve;
    returnFocus = doc.activeElement;
    dialog.querySelector('[data-jaam-confirm-title]').textContent = title;
    dialog.querySelector('[data-jaam-confirm-message]').textContent = message;
    dialog.querySelector('[data-jaam-confirm-ok]').textContent = okLabel;
    dialog.showModal();
    dialog.querySelector('[data-jaam-confirm-cancel]')?.focus();
  });
}
