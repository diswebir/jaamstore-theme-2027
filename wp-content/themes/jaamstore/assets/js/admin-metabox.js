/* Classic metabox behaviour (JS-P2-T32/T35/T47): row move/remove/ */
import {
  createConfirm, moveItem, reindexBracketName, reindexId,
  rowHasContent, toFaDigits,
} from './admin-shared.js';
/* Debounced preview announcer (T28/T40): typing must not make
 * the aria-live region speak on every keystroke. input() only
 * (re)arms the timer; the latest summary is announced once when
 * typing pauses, and flush() (blur/change) announces at once. */
export function createDebouncedAnnouncer(announce, timers = {}, delay = 900) {
  const setT = timers.setTimeout ?? setTimeout;
  const clearT = timers.clearTimeout ?? clearTimeout;
  let timer = null;
  let pending = null;
  const cancel = () => { if (timer !== null) clearT(timer); timer = null; };
  return {
    input(message) {
      pending = message;
      cancel();
      timer = setT(() => { timer = null; const m = pending; pending = null; if (m) announce(m); }, delay);
    },
    flush(message) {
      cancel();
      const m = message ?? pending;
      pending = null;
      if (m) announce(m);
    },
  };
}

/* File name shown under the category orb (T34): the chosen
 * preset name wins, else the preview image URL basename, else
 * an honest empty label. Query/hash never reach the label. */
export function orbFileName(preset, previewSrc) {
  const clean = (v) => String(v ?? '').split(/[?#]/)[0].split('/').filter(Boolean).pop() ?? '';
  return clean(preset) || clean(previewSrc) || '';
}



function initMetaboxes(doc, win) {
  const hasMetabox = doc.querySelector(
    '[data-jaam-row], [data-jaam-add], .jaam-metabox-errors, '
    + '[data-jaam-image-field], [data-jaam-media-pick-row], '
    + '[data-jaam-card-preview], [data-jaam-orb-preview], '
    + '[data-jaam-article-preview]',
  );
  if (!hasMetabox) return;

  const summary = doc.querySelector('.jaam-metabox-errors[data-jaam-error-summary]');
  if (summary) summary.focus();
  // Error-summary links move focus to the field/repeater they
  // name (T47); a missing target is left as a plain anchor.
  summary?.querySelectorAll('a[href^="#jaam-field-"]').forEach((link) => {
    link.addEventListener('click', () => {
      const target = doc.querySelector(link.getAttribute('href'));
      if (target) {
        if (!target.hasAttribute('tabindex')
          && !/^(INPUT|SELECT|TEXTAREA|BUTTON|A)$/.test(target.tagName)) {
          target.setAttribute('tabindex', '-1');
        }
        target.focus?.();
      }
    });
  });

  doc.querySelectorAll('[data-jaam-card-preview], [data-jaam-orb-preview], [data-jaam-article-preview]')
    .forEach((el) => {
      el.setAttribute('aria-hidden', 'true'); // aria-hidden in markup too
    });

  const confirmFn = createConfirm(doc, doc, null);
  const confirmMetabox = (message, okLabel) => confirmFn(okLabel, message, okLabel);
  const live = doc.createElement?.('p');
  if (live) {
    live.className = 'screen-reader-text';
    live.setAttribute('aria-live', 'polite');
    live.setAttribute('data-jaam-metabox-live', '');
    (doc.body ?? doc.root)?.appendChild(live);
  }
  // Identical repeat re-reads; newer message cancels the
  // pending restore so stale text never overwrites it (r6).
  let announceSeq = 0;
  const announce = (message) => {
    if (!live) return;
    const seq = ++announceSeq;
    if (live.textContent === message) {
      live.textContent = '';
      (win.setTimeout ?? setTimeout)(() => {
        if (seq === announceSeq) live.textContent = message;
      }, 50);
    } else live.textContent = message;
  };

  let dirty = false;
  const markDirty = () => { dirty = true; };
  doc.addEventListener('input', (event) => {
    if (String(event.target?.name ?? '').startsWith('jaam_meta[')) markDirty();
  });
  doc.addEventListener('change', (event) => {
    if (String(event.target?.name ?? '').startsWith('jaam_meta[')) markDirty();
  });
  doc.addEventListener('submit', () => { dirty = false; }, true);
  win.addEventListener('beforeunload', (event) => {
    if (dirty) {
      event.preventDefault();
      event.returnValue = '';
    }
  });

  const siblingRows = (parent) => [...parent.children]
    .filter((el) => el.hasAttribute('data-jaam-row'));
  const rowDepth = (row) => {
    let depth = 0;
    let node = row;
    while (node) {
      if (node.hasAttribute?.('data-jaam-row')) depth += 1;
      node = node.parentElement;
    }
    return Math.max(1, depth);
  };
  const reindexSiblings = (parent) => {
    const rows = siblingRows(parent);
    if (!rows.length) return;
    const depth = rowDepth(rows[0]);
    rows.forEach((row, index) => {
      row.querySelectorAll('[name]').forEach((input) => {
        input.name = reindexBracketName(input.name, depth, index);
      });
      row.querySelectorAll('[id]').forEach((el) => {
        el.id = reindexId(el.id, depth, index);
      });
      row.querySelectorAll('label[for]').forEach((label) => {
        label.htmlFor = reindexId(label.htmlFor, depth, index);
      });
      row.querySelectorAll('[aria-describedby]').forEach((el) => {
        el.setAttribute('aria-describedby', el.getAttribute('aria-describedby')
          .split(/\s+/).map((id) => reindexId(id, depth, index)).join(' '));
      });
      row.querySelectorAll('[aria-controls]').forEach((el) => {
        el.setAttribute('aria-controls', reindexId(el.getAttribute('aria-controls'), depth, index));
      });
      const number = toFaDigits(index + 1);
      row.querySelectorAll('[data-jaam-move], [data-jaam-remove]').forEach((btn) => {
        if (btn.closest('[data-jaam-row]') !== row) return;
        const label = btn.getAttribute('aria-label') ?? '';
        btn.setAttribute('aria-label',
          label.replace(/[0-9۰-۹]+(?=\s|$)/, number));
        if (btn.getAttribute('data-jaam-move') === 'up') btn.disabled = index === 0;
        if (btn.getAttribute('data-jaam-move') === 'down') {
          btn.disabled = index === rows.length - 1;
        }
      });
      row.querySelectorAll('label').forEach((label) => {
        if (label.closest('[data-jaam-row]') === row) {
          label.textContent = label.textContent
            .replace(/[0-9۰-۹]+(?=\s|$)/, number);
        }
      });
      const legend = [...row.children].find((el) => el.tagName === 'LEGEND');
      if (legend) {
        legend.textContent = legend.textContent
          .replace(/[0-9۰-۹]+(?=\s|$)/, number);
      }
    });
    rows.forEach((row) => {
      row.querySelectorAll('[data-jaam-repeater]').forEach((nested) => {
        if (nested.closest('[data-jaam-row]') === row) reindexSiblings(nested);
      });
    });
  };

  // Cap/counter/empty sync (fix round 3): cap is markup
  // (data-jaam-max-items); counter counts row slots, empty
  // shows when no row has content, add disables at cap. A
  // clean first-row clone is stashed per container so add
  // still works after deleting every row.
  const rowTemplates = new WeakMap();
  const addWrapOf = (container) => {
    const siblings = container.parentElement?.children ?? [];
    for (let i = [...siblings].indexOf(container) + 1; i < siblings.length; i += 1) {
      const node = siblings[i];
      if (node.querySelector?.('[data-jaam-add]')) return node;
      if (node.hasAttribute?.('data-jaam-repeater')) return null;
    }
    return null;
  };
  const rowHasValue = (row) => [...row.querySelectorAll('input, textarea')]
    .some((el) => {
      const name = el.name ?? '';
      if (el.type === 'hidden') return false;
      if (el.type === 'color') return '' !== el.value && '#111111' !== el.value;
      if (name.includes('[focal_')) return false;
      if (el.type === 'checkbox') {
        return el.checked && !name.endsWith('[decorative]');
      }
      if (el.type === 'radio') return el.checked && '' !== el.value;
      return '' !== String(el.value ?? '').trim();
    });
  const syncRepeater = (container) => {
    if (!container) return;
    const rows = siblingRows(container);
    const max = Number(container.getAttribute('data-jaam-max-items') ?? 0);
    const wrap = addWrapOf(container);
    const counter = wrap?.querySelector('[data-jaam-repeater-counter]');
    if (counter && max) {
      counter.textContent = `جای ردیف ${toFaDigits(rows.length)} از ${toFaDigits(max)}`;
    }
    const addBtn = wrap?.querySelector('[data-jaam-add]');
    if (addBtn && max) addBtn.disabled = rows.length >= max;
    const empty = [...container.children]
      .find((el) => el.hasAttribute?.('data-jaam-repeater-empty'));
    if (empty) empty.hidden = rows.some(rowHasValue);
  };
  const syncAncestors = (target) => {
    let node = target?.closest?.('[data-jaam-repeater]');
    while (node) {
      syncRepeater(node);
      node = node.parentElement?.closest?.('[data-jaam-repeater]');
    }
  };
  // Clone stale-state reset (fix round 3): color, badge
  // button text, preset, focal, error/aria-invalid.
  const resetClone = (clone) => {
    clone.querySelectorAll('[data-jaam-row]').forEach((nested, i, all) => {
      const sameParent = [...all].filter((n) => n.parentElement === nested.parentElement);
      if (sameParent.indexOf(nested) > 0) nested.remove();
    });
    clone.querySelectorAll('input, textarea, select').forEach((el) => {
      const name = el.name ?? '';
      if (el.type === 'checkbox') el.checked = false;
      else if (el.type === 'radio') el.checked = '' === el.value;
      else if (el.tagName === 'SELECT') el.selectedIndex = 0;
      else if (el.type === 'color') el.value = '#111111';
      else if (name.includes('[focal_')) el.value = '50';
      else el.value = '';
      el.removeAttribute?.('aria-invalid');
      const described = el.getAttribute?.('aria-describedby');
      if (described) {
        const kept = described.split(/\s+/)
          .filter((id) => id && !id.endsWith('-error'));
        if (kept.length) el.setAttribute('aria-describedby', kept.join(' '));
        else el.removeAttribute('aria-describedby');
      }
    });
    clone.querySelectorAll('.jaam-field-error').forEach((el) => el.remove());
    clone.querySelectorAll('[data-jaam-image-preview]').forEach((img) => {
      img.removeAttribute('src'); img.hidden = true;
    });
    clone.querySelectorAll('[data-jaam-image-empty]').forEach((el) => {
      el.hidden = false;
    });
    clone.querySelectorAll('[data-jaam-media-clear]').forEach((btn) => {
      btn.disabled = true;
    });
    clone.querySelectorAll('[data-jaam-media-pick-row]').forEach((btn) => {
      btn.textContent = 'انتخاب تصویر نماد از رسانه';
    });
    clone.querySelectorAll('[data-jaam-badge-preview]').forEach((img) => {
      img.removeAttribute('src'); img.hidden = true;
    });
    clone.querySelectorAll('[data-jaam-badge-empty]').forEach((el) => {
      el.hidden = false;
    });
    clone.querySelectorAll('[data-jaam-badge-image-clear]').forEach((btn) => {
      btn.disabled = true;
    });
    clone.querySelectorAll('[data-jaam-focal-marker]').forEach((m) => {
      m.hidden = true; m.style.left = '50%'; m.style.top = '50%';
    });
    return clone;
  };
  const stashTemplate = (container) => {
    const first = siblingRows(container)[0];
    if (first && !rowTemplates.has(container)) {
      rowTemplates.set(container, resetClone(first.cloneNode(true)));
    }
  };
  // Initial renumber/boundary/counter/empty from first render.
  doc.querySelectorAll('[data-jaam-repeater]').forEach((container) => {
    reindexSiblings(container);
    stashTemplate(container);
    syncRepeater(container);
  });
  doc.addEventListener('input', (event) => syncAncestors(event.target));
  doc.addEventListener('change', (event) => syncAncestors(event.target));

  doc.addEventListener('click', async (event) => {
    const move = event.target.closest?.('[data-jaam-move]');
    const remove = event.target.closest?.('[data-jaam-remove]');
    const add = event.target.closest?.('[data-jaam-add]');
    if (move) {
      const row = move.closest('[data-jaam-row]');
      if (!row) return;
      const rows = siblingRows(row.parentElement);
      const from = rows.indexOf(row);
      const to = move.getAttribute('data-jaam-move') === 'up' ? from - 1 : from + 1;
      if (to < 0 || to >= rows.length) return;
      const order = moveItem(rows, from, to);
      order.forEach((el) => row.parentElement.appendChild(el));
      reindexSiblings(row.parentElement);
      markDirty();
      announce(`ردیف به جایگاه ${toFaDigits(to + 1)} از ${toFaDigits(rows.length)} رفت.`);
      move.focus();
    } else if (remove) {
      const row = remove.closest('[data-jaam-row]');
      if (!row) return;
      const values = [...row.querySelectorAll('input, textarea, select')]
        .filter((el) => el.type !== 'hidden' && el.type !== 'color')
        .map((el) => (el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value));
      if (rowHasContent(values)
        && !(await confirmMetabox(
          'این ردیف حذف می‌شود؛ تا وقتی ذخیره نکنید حذف اعمال نمی‌شود.',
          'حذف ردیف',
        ))) {
        return;
      }
      const parent = row.parentElement;
      const rows = siblingRows(parent);
      const fallback = rows[rows.indexOf(row) + 1] ?? rows[rows.indexOf(row) - 1];
      stashTemplate(parent);
      row.remove();
      reindexSiblings(parent);
      syncRepeater(parent);
      syncAncestors(parent);
      markDirty();
      announce('ردیف حذف شد.');
      (fallback?.querySelector('[data-jaam-remove], input, textarea, select')
        ?? addWrapOf(parent)?.querySelector('[data-jaam-add]'))?.focus();
    } else if (add) {
      let container = add.closest('p')?.previousElementSibling
        ?? add.parentElement?.previousElementSibling;
      while (container && !container.hasAttribute?.('data-jaam-repeater')) {
        container = container.previousElementSibling;
      }
      const rows = container ? siblingRows(container) : [];
      if (!container) return;
      const max = Number(container.getAttribute('data-jaam-max-items') ?? 0);
      if (max && rows.length >= max) {
        syncRepeater(container);
        announce(`به سقف ${toFaDigits(max)} ردیف این بخش رسیده‌اید.`);
        return;
      }
      const source = rows[rows.length - 1] ?? rowTemplates.get(container);
      if (!source) return;
      const clone = resetClone(source.cloneNode(true));
      container.appendChild(clone);
      reindexSiblings(container);
      clone.querySelectorAll('[data-jaam-repeater]').forEach((nested) => {
        stashTemplate(nested);
        syncRepeater(nested);
      });
      syncRepeater(container);
      syncAncestors(container);
      markDirty();
      announce('ردیف تازه افزوده شد.');
      clone.querySelector('input:not([type="hidden"]), textarea, select')?.focus();
    }
  });

  const openPicker = (onSelect) => {
    if (!win.wp?.media) {
      confirmMetabox('کتابخانه رسانه وردپرس در دسترس نیست.', 'متوجه شدم');
      return;
    }
    const frame = win.wp.media({
      title: 'انتخاب تصویر', multiple: false,
      library: { type: 'image' },
      button: { text: 'استفاده از این تصویر' },
    });
    frame.on('select', () => {
      onSelect(frame.state().get('selection').first().toJSON());
    });
    frame.open();
  };
  const syncImageWrap = (wrap) => {
    const idInput = wrap.querySelector('[data-jaam-image-id]');
    const empty = wrap.querySelector('[data-jaam-image-empty]');
    const clearBtn = wrap.querySelector('[data-jaam-media-clear]');
    const has = Boolean(idInput?.value)
      || Boolean(wrap.querySelector('[name$="[preset]"]:checked')?.value)
      || Boolean(wrap.querySelector('input[type="hidden"][name$="[preset]"]')?.value);
    if (empty) empty.hidden = has;
    if (clearBtn) clearBtn.disabled = !has;
    const marker = wrap.querySelector('[data-jaam-focal-marker]');
    if (marker) {
      marker.hidden = !has;
      // Marker follows axis values on (re)show (r6).
      if (has) {
        [['focal_x', 'left'], ['focal_y', 'top']].forEach(([axis, prop]) => {
          const raw = wrap.querySelector(
            `[data-jaam-focal-axis="${axis}"]`)?.value;
          const v = Number(raw);
          if (String(raw ?? '').trim() && Number.isFinite(v)) {
            marker.style[prop] = `${Math.max(0, Math.min(100, v))}%`;
          }
        });
      }
    }
    const controls = wrap.querySelector('[data-jaam-focal-controls]');
    if (controls) controls.hidden = !has;
    return has;
  };
  doc.querySelectorAll('.jaam-metabox [data-jaam-image-field]')
    .forEach(syncImageWrap);
  doc.addEventListener('click', async (event) => {
    const badgeBtn = event.target.closest?.('[data-jaam-media-pick-row]');
    const badgeClear = event.target.closest?.('[data-jaam-badge-image-clear]');
    if (badgeBtn || badgeClear) {
      const row = (badgeBtn ?? badgeClear).closest('[data-jaam-row]');
      const input = row?.querySelector('[data-jaam-badge-image-id]');
      const preview = row?.querySelector('[data-jaam-badge-preview]');
      const empty = row?.querySelector('[data-jaam-badge-empty]');
      const clearBtn = row?.querySelector('[data-jaam-badge-image-clear]');
      const pickBtn = row?.querySelector('[data-jaam-media-pick-row]');
      if (badgeClear) {
        if (input) {
          input.value = '';
          input.dispatchEvent(new win.Event('input', { bubbles: true }));
        }
        if (preview) { preview.removeAttribute('src'); preview.hidden = true; }
        if (empty) empty.hidden = false;
        badgeClear.disabled = true;
        if (pickBtn) {
          pickBtn.textContent = 'انتخاب تصویر نماد از رسانه';
          pickBtn.focus();
        }
        announce('تصویر نماد حذف شد؛ با ذخیره نکردن، حذف اعمال نمی‌شود.');
        markDirty();
        return;
      }
      openPicker((attachment) => {
        if (input) {
          input.value = attachment.id;
          input.dispatchEvent(new win.Event('input', { bubbles: true }));
        }
        if (preview) {
          preview.src = attachment.sizes?.medium?.url ?? attachment.url;
          preview.hidden = false;
        }
        if (empty) empty.hidden = true;
        if (clearBtn) clearBtn.disabled = false;
        badgeBtn.textContent = 'تغییر تصویر نماد از رسانه';
        markDirty();
      });
      return;
    }
    const pick = event.target.closest?.('[data-jaam-media-pick]');
    const clear = event.target.closest?.('[data-jaam-media-clear]');
    const wrap = (pick ?? clear)?.closest?.('[data-jaam-image-field]');
    if (!wrap || !wrap.closest('.jaam-metabox')) return;
    const idInput = wrap.querySelector('[data-jaam-image-id]');
    const preview = wrap.querySelector('[data-jaam-image-preview]');
    const altInput = wrap.querySelector('[name$="[alt]"]');
    if (pick) {
      openPicker((attachment) => {
        if (idInput) {
          idInput.value = attachment.id;
          idInput.dispatchEvent(new win.Event('input', { bubbles: true }));
        }
        wrap.querySelectorAll('[name$="[preset]"]').forEach((el) => {
          if (el.type === 'radio') el.checked = el.value === '';
          else el.value = '';
        });
        if (preview) {
          preview.src = attachment.sizes?.medium?.url ?? attachment.url;
          preview.hidden = false;
        }
        // Alt always follows the new attachment (fix round 3).
        if (altInput) altInput.value = attachment.alt ?? '';
        syncImageWrap(wrap); markDirty();
      });
    } else if (clear) {
      const confirmed = await confirmMetabox(
        'تصویر این فیلد پاک می‌شود؛ تا وقتی ذخیره نکنید حذف اعمال نمی‌شود.',
        'حذف تصویر');
      if (!confirmed) return;
      if (idInput) {
        idInput.value = '';
        idInput.dispatchEvent(new win.Event('input', { bubbles: true }));
      }
      wrap.querySelectorAll('[name$="[preset]"]').forEach((el) => {
        if (el.type === 'radio') el.checked = el.value === '';
        else el.value = '';
      });
      if (preview) { preview.removeAttribute('src'); preview.hidden = true; }
      if (altInput) altInput.value = '';
      wrap.querySelectorAll('input').forEach((el) => {
        if ((el.name ?? '').includes('[focal_')) el.value = '50';
        if ((el.name ?? '').endsWith('[decorative]')) el.checked = false;
      });
      syncImageWrap(wrap); markDirty();
      wrap.querySelector('[data-jaam-media-pick]')?.focus();
    }
  });
  doc.addEventListener('change', (event) => {
    const preset = event.target.closest?.('[name$="[preset]"]');
    const wrap = preset?.closest?.('[data-jaam-image-field]');
    if (!wrap || !wrap.closest('.jaam-metabox')) return;
    const preview = wrap.querySelector('[data-jaam-image-preview]');
    const idInput = wrap.querySelector('[data-jaam-image-id]');
    if (preset.checked && preset.value) {
      if (idInput) idInput.value = '';
      const thumb = preset.closest('label')?.querySelector('img');
      if (preview && thumb) { preview.src = thumb.src; preview.hidden = false; }
    } else if (preset.checked && !preset.value && preview
      && !idInput?.value) {
      // Empty preset clears only the preset side (fix round 3).
      preview.removeAttribute('src');
      preview.hidden = true;
    }
    syncImageWrap(wrap); markDirty();
  });

  // Visual focal picker (r4): tap preview / type numbers.
  doc.addEventListener('click', (event) => {
    const img = event.target.closest?.('[data-jaam-image-preview]');
    const wrap = img?.closest?.('[data-jaam-image-field]');
    const r = img?.getBoundingClientRect?.();
    if (!wrap || img.hidden || !r?.width) return;
    const axes = [...wrap.querySelectorAll('[data-jaam-focal-axis]')];
    if (axes.some((a) => a.readOnly || a.disabled
      || a.hasAttribute('readonly'))) {
      announce('این تصویر فقط خواندنی است و نقطه کانونی آن عوض نمی‌شود.');
      return;
    }
    const pct = (v, a, size) => Math.round(Math.max(0, Math.min(100, ((v - a) / size) * 100)));
    const x = pct(event.clientX, r.left, r.width);
    const y = pct(event.clientY, r.top, r.height);
    [['focal_x', x], ['focal_y', y]].forEach(([axis, value]) => {
      const input = wrap.querySelector(`[data-jaam-focal-axis="${axis}"]`);
      if (input) {
        input.value = String(value);
        input.dispatchEvent(new win.Event('input', { bubbles: true }));
      }
    });
    const m = wrap.querySelector('[data-jaam-focal-marker]');
    if (m) { m.hidden = false; m.style.left = `${x}%`; m.style.top = `${y}%`; }
    announce(`نقطه کانونی تنظیم شد: افقی ${toFaDigits(x)}، عمودی ${toFaDigits(y)}.`);
    markDirty();
  });
  const focalAxis = (event) => {
    const axis = event.target.closest?.('[data-jaam-focal-axis]');
    // Empty/invalid axis: marker stays put, never jumps (r6).
    if (!axis || '' === String(axis.value).trim()) return;
    const raw = Number(axis.value);
    if (!Number.isFinite(raw)) {
      if (event.type === 'change') {
        announce('عدد نقطه کانونی باید بین ۰ تا ۱۰۰ باشد.');
      }
      return;
    }
    const m = axis.closest?.('[data-jaam-image-field]')
      ?.querySelector('[data-jaam-focal-marker]');
    if (!m) return;
    const v = Math.max(0, Math.min(100, raw));
    const isX = axis.getAttribute('data-jaam-focal-axis') === 'focal_x';
    if (isX) m.style.left = `${v}%`; else m.style.top = `${v}%`;
    m.hidden = false;
    if (event.type === 'change') {
      announce(v !== raw
        ? 'عدد نقطه کانونی باید بین ۰ تا ۱۰۰ باشد.'
        : `نقطه کانونی: ${isX ? 'افقی' : 'عمودی'} ${toFaDigits(v)}.`);
    }
  };
  doc.addEventListener('input', focalAxis);
  doc.addEventListener('change', focalAxis);
  const badgeRaw = doc.querySelector(
    'textarea[name="jaam_meta[_jaam_trust_badge_raw]"]');
  if (badgeRaw) {
    const hasStored = [...doc.querySelectorAll('.jaam-metabox .description')]
      .some((el) => (el.textContent ?? '').includes('نماد فعلی ثبت شده است'));
    if (hasStored && doc.createElement) {
      // Server renders the named clear checkbox (jaam_meta[..._clear]);
      // inject an unnamed one only if it is missing (older markup).
      let box = doc.querySelector('[data-jaam-badge-raw-clear]');
      if (!box) {
        const label = doc.createElement('label');
        label.className = 'jaam-check';
        box = doc.createElement('input');
        box.type = 'checkbox';
        box.setAttribute('data-jaam-badge-raw-clear', '');
        label.append(box, ' حذف نماد کد خام فعلی (فقط با تیک این گزینه)');
        badgeRaw.after?.(label);
      }
      doc.addEventListener('submit', () => {
        if (!badgeRaw.value.trim() && !box.checked) {
          badgeRaw.removeAttribute('name');
        }
      }, true);
    }
  }

  const field = (key) => doc.querySelector(`[name="jaam_meta[${key}]"]`);
  // Preview announcements (T28/T40): visual update is instant,
  // the aria-live summary speaks once on pause / blur / change,
  // never on every keystroke.
  const previewAnnouncer = createDebouncedAnnouncer(announce, {
    setTimeout: win.setTimeout ?? setTimeout,
    clearTimeout: win.clearTimeout ?? clearTimeout,
  });
  const wirePreview = (keys, update, summary) => {
    keys.forEach((key) => {
      const el = typeof key === 'string' ? field(key) : key;
      if (!el) return;
      el.addEventListener('input', () => { update(); previewAnnouncer.input(summary()); });
      el.addEventListener('change', () => { update(); previewAnnouncer.flush(summary()); });
      el.addEventListener('blur', () => previewAnnouncer.flush(summary()));
    });
  };
  const card = doc.querySelector('[data-jaam-card-preview]');
  if (card) {
    const update = () => {
      const [title, caption, mode] = card.children;
      if (title) title.textContent = field('_jaam_short_name')?.value.trim() || 'نام محصول';
      if (caption) caption.textContent = field('_jaam_caption')?.value ?? '';
      if (mode) {
        mode.textContent = field('_jaam_price_mode')?.value === 'inquiry'
          ? 'استعلام از فروشگاه' : 'قابل خرید / خودکار';
      }
    };
    wirePreview(['_jaam_short_name', '_jaam_caption', '_jaam_price_mode'], update,
      () => `پیش‌نمایش کارت محصول: ${[...card.children].map((c) => c.textContent).filter(Boolean).join('، ')}`);
  }
  const orb = doc.querySelector('[data-jaam-orb-preview]');
  if (orb) {
    const update = () => {
      const label = field('_jaam_short_label')?.value.trim();
      const span = orb.querySelector('span');
      if (span) span.textContent = label || 'گوی دسته';
      const style = field('_jaam_orb_style')?.value;
      if (style) orb.className = `jaam-orb-preview jaam-orb--${style}`;
      // File name (T34) follows preset / media preview.
      const nameEl = doc.querySelector('[data-jaam-orb-filename] span');
      if (nameEl) {
        const preset = doc.querySelector(
          '[name="jaam_meta[_jaam_cat_art][preset]"]:checked')?.value ?? '';
        const preview = doc.querySelector(
          '#jaam-field-_jaam_cat_art [data-jaam-image-preview]');
        nameEl.textContent = orbFileName(preset, preview?.hidden ? '' : preview?.src)
          || 'بدون تصویر';
      }
    };
    ['_jaam_short_label', '_jaam_orb_style'].forEach((key) => {
      field(key)?.addEventListener('input', update);
      field(key)?.addEventListener('change', update);
    });
    doc.querySelectorAll('[name="jaam_meta[_jaam_cat_art][preset]"]').forEach((el) => {
      el.addEventListener('change', update);
    });
    // Media pick/clear swaps the preview src after dispatching
    // input, so observe it instead of guessing the order.
    const preview = doc.querySelector('#jaam-field-_jaam_cat_art [data-jaam-image-preview]');
    if (preview && typeof win.MutationObserver === 'function') {
      new win.MutationObserver(update).observe(preview, {
        attributes: true, attributeFilter: ['src', 'hidden'],
      });
    }
  }
  const article = doc.querySelector('[data-jaam-article-preview]');
  if (article) {
    const update = () => {
      const title = doc.querySelector('#title')?.value.trim();
      if (title && article.children[0]) article.children[0].textContent = title;
    };
    wirePreview([doc.querySelector('#title')], update,
      () => `پیش‌نمایش کارت مقاله: ${article.children[0]?.textContent ?? ''}`);
  }
}

if (typeof document !== 'undefined' && typeof window !== 'undefined') {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => initMetaboxes(document, window));
  } else {
    initMetaboxes(document, window);
  }
}

export { initMetaboxes };
