import {
  createConfirm, createDirtyTracker, directChild, entriesToObject,
  graphemeLength, moveItem, normalizeFa, previewMessage,
  reindexBracketName, reindexId, rowHasContent, saveFailureKind,
  searchSettings, toFaDigits,
} from './admin-shared.js';
export {
  createDirtyTracker, entriesToObject, graphemeLength,
  isValidPreviewMessage, moveItem, normalizeFa, previewMessage,
  reindexBracketName, reindexId, rowHasContent, saveFailureKind,
  searchSettings, toFaDigits,
} from './admin-shared.js';
function initPanel(doc, win) {
  const root = doc.querySelector('[data-jaam-panel]');
  if (!root) return;
  const config = win.jaamPanel ?? {};
  const strings = config.strings ?? {};
  let revisionToken = config.revisionToken
    ?? root.getAttribute('data-jaam-revision-token') ?? '';
  const dirty = createDirtyTracker();
  const toast = root.querySelector('[data-jaam-toast]');
  const announcer = root.querySelector('[data-jaam-announcer]');
  // Announce re-read; newer message cancels restore (r6).
  let announceSeq = 0;
  const announce = (m) => {
    if (!announcer) return;
    const seq = ++announceSeq;
    if (announcer.textContent !== m) { announcer.textContent = m; return; }
    announcer.textContent = '';
    (win.setTimeout ?? setTimeout)(() => {
      if (seq === announceSeq) announcer.textContent = m;
    }, 50);
  };
  let toastTimer = null; let toastHover = false;
  let toastFocus = false; let toastReturn = null;
  const toastText = toast?.querySelector('[data-jaam-toast-text]') ?? toast;
  const hideToast = () => { if (toast) { toast.hidden = true; toastText.textContent = ''; } };
  const armToast = () => {
    win.clearTimeout(toastTimer);
    if (!toastHover && !toastFocus) {
      toastTimer = win.setTimeout(hideToast, 8000);
    }
  };
  const showToast = (m) => {
    if (!toastText) return;
    if (toast.hidden && !toast.contains?.(doc.activeElement)) {
      toastReturn = doc.activeElement;
    }
    toastText.textContent = toast.hidden || !toastText.textContent
      ? m : `${toastText.textContent}\n${m}`;
    toast.hidden = false; armToast();
  };
  if (toast) { // close + pause on hover/focus (r4, fixed r5)
    const pause = () => win.clearTimeout(toastTimer);
    toast.addEventListener('mouseenter', () => { toastHover = true; pause(); });
    toast.addEventListener('mouseleave', () => { toastHover = false; armToast(); });
    toast.addEventListener('focusin', () => { toastFocus = true; pause(); });
    toast.addEventListener('focusout', (e) => {
      if (e.relatedTarget && toast.contains?.(e.relatedTarget)) return;
      toastFocus = false; armToast();
    });
    toast.addEventListener('click', (e) => {
      if (!e.target.closest?.('[data-jaam-toast-close]')) return;
      pause(); hideToast();
      (toastReturn && !toastReturn.disabled
        && root.contains?.(toastReturn) ? toastReturn
        : root.querySelector(`[data-jaam-tab-link="${activeTab}"]`))?.focus();
      toastReturn = null;
    });
  }
  const confirmDestructive = createConfirm(doc, root, () => {
    showToast('دیالوگ تأیید در این مرورگر در دسترس نیست؛ اقدام انجام نشد.');
  });
  const setDirty = (tab, isDirty) => {
    if (isDirty) dirty.mark(tab); else dirty.clear(tab);
    const badge = root.querySelector(
      `[data-jaam-tab-link="${tab}"] [data-jaam-dirty-badge]`,
    );
    if (badge) badge.hidden = !isDirty;
    const form = root.querySelector(`[data-jaam-tab-form="${tab}"]`);
    const save = form?.querySelector('[data-jaam-save]');
    if (save) {
      const canSave = save.getAttribute('data-jaam-can-save') !== '0';
      save.disabled = !isDirty || !canSave || Boolean(form._jaamNonceLocked);
    }
  };
  const tabLinks = [...root.querySelectorAll('[data-jaam-tab-link]')];
  const tabPanels = [...root.querySelectorAll('[data-jaam-tab-panel]')];
  let activeTab = tabLinks[0]?.getAttribute('data-jaam-tab-link') ?? '1';
  const previewRefreshers = [];
  const activateTab = (tab, focusField) => {
    activeTab = String(tab);
    tabLinks.forEach((link) => {
      const isActive = link.getAttribute('data-jaam-tab-link') === activeTab;
      link.setAttribute('aria-selected', isActive ? 'true' : 'false');
      link.setAttribute('tabindex', isActive ? '0' : '-1');
    });
    tabPanels.forEach((panel) => {
      panel.hidden = panel.getAttribute('data-jaam-tab-panel') !== activeTab;
    });
    if (win.history?.replaceState) {
      win.history.replaceState(null, '', `#jaam-tab-${activeTab}`);
    }
    previewRefreshers.forEach((refresh) => refresh(activeTab));
    loadLazyTab(activeTab);
    if (focusField) {
      focusField.scrollIntoView?.({ block: 'center' });
      focusField.classList.add('jaam-field--highlight');
      win.setTimeout(() => focusField.classList.remove('jaam-field--highlight'), 2000);
      (focusField.querySelector('[data-jaam-error-target]')
        ?? focusField.querySelector('input,select,textarea,button'))?.focus();
    }
  };
  const requestTab = async (target) => {
    if (target === activeTab) return true;
    if (dirty.isDirty(activeTab)) {
      const confirmed = await confirmDestructive(
        'تغییر ذخیره‌نشده',
        strings.leaveDirty
          ?? 'تغییرهای ذخیره‌نشده این تب روی صفحه می‌ماند و گم نمی‌شود؛ بدون ذخیره به تب دیگر می‌روید؟',
        'رفتن به تب دیگر',
      );
      if (!confirmed) return false;
    }
    activateTab(target);
    return true;
  };
  tabLinks.forEach((link, index) => {
    link.addEventListener('click', async (event) => {
      event.preventDefault();
      await requestTab(link.getAttribute('data-jaam-tab-link'));
    });
    link.addEventListener('keydown', async (event) => {
      let target = null;
      if (event.key === 'ArrowLeft' || event.key === 'ArrowDown') {
        target = tabLinks[(index + 1) % tabLinks.length];
      } else if (event.key === 'ArrowRight' || event.key === 'ArrowUp') {
        target = tabLinks[(index - 1 + tabLinks.length) % tabLinks.length];
      } else if (event.key === 'Home') target = tabLinks[0];
      else if (event.key === 'End') target = tabLinks[tabLinks.length - 1];
      if (!target) return;
      event.preventDefault();
      if (await requestTab(target.getAttribute('data-jaam-tab-link'))) target.focus();
    });
  });
  const tabFromHash = () => {
    const hashTab = /^#jaam-tab-(.+)$/.exec(win.location?.hash ?? '')?.[1];
    return hashTab && tabPanels.some((panel) => panel.getAttribute('data-jaam-tab-panel') === hashTab)
      ? hashTab : null;
  };
  const initialTab = tabFromHash();
  if (initialTab) activateTab(initialTab);
  else if (tabLinks.length) activateTab(activeTab);
  win.addEventListener('hashchange', async () => {
    const hashTab = tabFromHash();
    if (!hashTab || hashTab === activeTab) return;
    if (!(await requestTab(hashTab)) && win.history?.replaceState) {
      win.history.replaceState(null, '', `#jaam-tab-${activeTab}`);
    }
  });
  win.addEventListener('beforeunload', (event) => {
    if (dirty.isDirty()) {
      event.preventDefault();
      event.returnValue = '';
    }
  });
  const post = async (action, data) => {
    const body = new win.FormData();
    body.append('action', action);
    body.append('_wpnonce', config.nonce ?? '');
    Object.entries(data).forEach(([key, value]) => body.append(key, value));
    let response;
    try {
      response = await win.fetch(config.ajaxUrl, {
        method: 'POST', body, credentials: 'same-origin', redirect: 'manual',
      });
    } catch {
      return { ok: false, status: 0, data: { code: 'network' } };
    }
    let payload = {};
    try { payload = await response.json(); } catch { payload = {}; }
    return { ok: response.ok && payload.success !== false, status: response.status, data: payload.data ?? payload };
  };
  const confirmPost = async (title, message, action, data, okMsg, failMsg, reload) => {
    if (!(await confirmDestructive(title, message, title))) return null;
    const result = await post(action, data);
    showToast(result.data?.message ?? (result.ok ? okMsg : failMsg));
    if (result.ok && reload) win.location.reload();
    return result;
  };
  root.addEventListener('click', async (event) => {
    const btn = event.target.closest?.('[data-jaam-migration-dismiss]');
    if (!btn || btn.disabled) return;
    const banner = root.querySelector('[data-jaam-migration-banner]');
    if (banner?.hasAttribute('data-jaam-migration-unknown')) {
      const confirmed = await confirmDestructive(
        'بستن این پیام',
        banner.getAttribute('data-jaam-migration-confirm') ?? '',
        'خواندم، بستن پیام',
      );
      if (!confirmed) { btn.focus(); return; }
    }
    setBusy([btn], true);
    const result = await post('jaam_panel_dismiss_migration', {});
    setBusy([btn], false);
    // Focus-steal guard (r7).
    const focusHere = !doc.activeElement
      || doc.activeElement === doc.body || doc.activeElement === btn;
    if (result.ok) {
      if (banner) banner.hidden = true;
      announce(result.data?.message ?? 'پیام بسته شد.');
      if (focusHere) {
        (root.querySelector('[data-jaam-panel-heading]')
          ?? root.querySelector(`[data-jaam-tab-link="${activeTab}"]`))?.focus();
      }
    } else {
      showToast(result.data?.message
        ?? 'بستن پیام انجام نشد؛ پیام همچنان اینجاست.');
      if (focusHere) btn.focus();
    }
  });
  const fieldLabel = (form, field) => {
    const wrap = form.querySelector(`[data-jaam-field="${field}"]`);
    return wrap?.querySelector('label,legend')?.textContent?.trim() ?? field;
  };
  const errorTarget = (form, field) => {
    const wrap = form.querySelector(`[data-jaam-field="${field}"]`);
    return wrap?.querySelector('[data-jaam-error-target]')
      ?? doc.getElementById(`jaam-field-${field}`)
      ?? wrap?.querySelector('input,select,textarea,button')
      ?? null;
  };
  const showErrors = (form, errors, message) => {
    const summary = form.querySelector('[data-jaam-error-summary]');
    form.querySelectorAll('.jaam-error[id]').forEach((slot) => {
      slot.hidden = true; slot.textContent = '';
    });
    form.querySelectorAll('[aria-invalid="true"]').forEach((el) => {
      el.removeAttribute('aria-invalid');
    });
    const entries = Object.entries(errors ?? {});
    if (!summary) return;
    summary.innerHTML = '';
    const heading = doc.createElement('p');
    heading.textContent = message ?? 'ذخیره انجام نشد؛ خطاها را بررسی کنید.';
    summary.appendChild(heading);
    if (entries.length) {
      const list = doc.createElement('ul');
      entries.forEach(([field, text]) => {
        const item = doc.createElement('li');
        const link = doc.createElement('a');
        link.href = `#jaam-field-${field}`;
        link.textContent = `${fieldLabel(form, field)}: ${text}`;
        link.addEventListener('click', (event) => {
          event.preventDefault();
          errorTarget(form, field)?.focus();
        });
        item.appendChild(link);
        list.appendChild(item);
        const slot = doc.getElementById(`jaam-field-${field}-error`);
        if (slot) { slot.textContent = text; slot.hidden = false; }
        const target = errorTarget(form, field);
        (target?.tagName === 'BUTTON'
          ? form.querySelector(`[data-jaam-field="${field}"]`) : target)
          ?.setAttribute('aria-invalid', 'true');
      });
      summary.appendChild(list);
    }
    summary.hidden = false;
    summary.focus(); // role=alert + tabindex=-1 (§5.3)
  };
  const serializeForm = (form) => [...form.querySelectorAll('input,select,textarea')]
    .map((el) => `${el.name ?? ''}=${el.type === 'checkbox' || el.type === 'radio'
      ? (el.checked ? el.value : '') : el.value ?? ''}`)
    .join('&');
  const refreshDirty = (form) => {
    const tab = form.getAttribute('data-jaam-tab-form');
    setDirty(tab, serializeForm(form) !== form._jaamSnapshot);
  };
  const initTabForm = (form) => {
    if (form.dataset?.jaamFormInit) return;
    if (form.dataset) form.dataset.jaamFormInit = '1';
    const tab = form.getAttribute('data-jaam-tab-form');
    form._jaamSnapshot = serializeForm(form);
    form._jaamNonceLocked = false;
    setDirty(tab, false);
    form.addEventListener('input', () => refreshDirty(form));
    form.addEventListener('change', () => refreshDirty(form));
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const saveButton = form.querySelector('[data-jaam-save]');
      const state = form.querySelector('[data-jaam-save-state]');
      const submittedSnapshot = serializeForm(form);
      if (saveButton) saveButton.disabled = true;
      if (state) state.textContent = strings.saving ?? 'در حال ذخیره…';
      const entries = Object.fromEntries([...new win.FormData(form).entries()]);
      let result = await post('jaam_panel_save_tab', {
        tab, revision_token: revisionToken, ...entries,
      });
      if (!result.ok && saveFailureKind(result.status, result.data?.code) === 'contact_confirmation'
        && result.data?.confirmation_token) {
        const lines = (result.data.changes ?? []).map((c) => {
          const domain = c.domain ? ` (دامنه: ${c.domain})` : '';
          return `${c.label || c.field}: «${c.before}» ← «${c.after}»${domain}`;
        }).join('\n');
        const confirmed = await confirmDestructive(
          'تأیید تغییر اطلاعات تماس',
          `${result.data.message ?? 'این تغییر نیازمند تأیید صریح است.'}\n${lines}`,
          'تأیید و ذخیره تغییر تماس',
        );
        if (!confirmed) {
          refreshDirty(form);
          if (state) state.textContent = '';
          showErrors(form, {}, 'تغییر اطلاعات تماس تأیید نشد و ذخیره انجام نشد.');
          return;
        }
        result = await post('jaam_panel_save_tab', {
          tab, revision_token: revisionToken, ...entries,
          contact_confirmation: result.data.confirmation_token,
        });
      }
      const data = result.data ?? {};
      if (result.ok) {
        if (data.revision_token) revisionToken = data.revision_token;
        form._jaamSnapshot = submittedSnapshot;
        refreshDirty(form); // in-flight edits remain dirty
        const summary = form.querySelector('[data-jaam-error-summary]');
        if (summary) summary.hidden = true;
        form.querySelectorAll('[aria-invalid="true"]').forEach((el) => {
          el.removeAttribute('aria-invalid');
        });
        if (state) state.textContent = data.message ?? strings.saved ?? 'ذخیره شد.';
        (data.warnings ?? []).forEach((warning) => showToast(
          `فیلد «${fieldLabel(form, warning)}» برای نقش شما ذخیره نشد و مقدار قبلی حفظ شد.`,
        ));
        sendPreview(form);
        return;
      }
      const kind = saveFailureKind(result.status, data.code);
      if (kind === 'nonce_expired') form._jaamNonceLocked = true;
      refreshDirty(form);
      const message = kind === 'nonce_expired'
        ? (strings.nonceExpired ?? data.message)
        : kind === 'network'
          ? (strings.network ?? data.message)
          : data.message;
      if (state) state.textContent = '';
      showErrors(form, data.errors, message);
    });
    form.querySelector('[data-jaam-reset-tab]')?.addEventListener('click', async () => {
      const confirmed = await confirmDestructive(
        'بازنشانی این بخش',
        'همه تنظیمات این بخش به پیش‌فرض برگردانده می‌شوند و مقدارهای فعلی این بخش از بین می‌روند. از وضعیت فعلی بازبینی گرفته می‌شود.',
        'بازنشانی این بخش',
      );
      if (!confirmed) return;
      const result = await post('jaam_panel_reset_tab', {
        tab, revision_token: revisionToken,
      });
      if (result.ok) {
        showToast(result.data?.message ?? 'بخش بازنشانی شد.');
        win.location.reload();
      } else {
        showErrors(form, result.data?.errors, result.data?.message);
      }
    });
  };
  root.querySelectorAll('[data-jaam-tab-form]').forEach(initTabForm);
  if (typeof doc.addEventListener === 'function') {
    doc.addEventListener('heartbeat-tick', (event) => {
      if (event?.detail?.['wp-auth-check'] !== true) return;
      root.querySelectorAll('[data-jaam-tab-form]').forEach((form) => {
        if (form._jaamNonceLocked) {
          form._jaamNonceLocked = false;
          refreshDirty(form);
        }
      });
    });
  }
  const searchInput = root.querySelector('[data-jaam-settings-search]');
  const searchResults = root.querySelector('[data-jaam-search-results]');
  const searchEmpty = root.querySelector('[data-jaam-search-empty]');
  const searchStatus = root.querySelector('[data-jaam-search-status]');
  if (searchInput && searchResults) {
    let index = null;
    try {
      index = JSON.parse(root.querySelector('[data-jaam-search-index]')
        ?.textContent ?? 'null');
    } catch { index = null; }
    if (!Array.isArray(index)) {
      index = [...root.querySelectorAll('[data-jaam-search]')].map((el) => {
        const panel = el.closest('[data-jaam-tab-panel]');
        return {
          el,
          key: el.getAttribute('data-jaam-field') ?? '',
          label: el.querySelector('label,legend')?.textContent?.trim() ?? '',
          description: el.getAttribute('data-jaam-search') ?? '',
          tab: panel?.getAttribute('data-jaam-tab-panel') ?? '1',
          tabLabel: panel?.getAttribute('data-jaam-tab-label') ?? '',
          hidden: el.hasAttribute('data-jaam-search-hidden'),
        };
      });
    }
    let current = [];
    let activeIndex = -1;
    const closeSearch = () => {
      searchResults.hidden = true;
      searchInput.setAttribute('aria-expanded', 'false');
      searchInput.removeAttribute('aria-activedescendant');
      activeIndex = -1;
    };
    const choose = async (item) => {
      closeSearch();
      if (!(await loadLazyTab(item.tab))) {
        const msg = `بخش «${item.tabLabel}» بارگذاری نشد؛ به «${item.label}» نرسیدیم.`;
        announce(msg); showToast(msg);
        searchInput.focus();
        return;
      }
      if (!(await requestTab(item.tab))) return;
      const panel = root.querySelector(`[data-jaam-tab-panel="${item.tab}"]`);
      const el = item.el ?? panel?.querySelector(`[data-jaam-field="${item.key}"]`);
      activateTab(item.tab, el ?? undefined);
    };
    const renderSearch = () => {
      const all = searchSettings(index, searchInput.value);
      current = all.slice(0, 20);
      activeIndex = current.length ? 0 : -1;
      searchResults.innerHTML = '';
      searchResults.hidden = current.length === 0;
      searchInput.setAttribute('aria-expanded', current.length ? 'true' : 'false');
      if (searchEmpty) {
        searchEmpty.hidden = !(searchInput.value.trim() && current.length === 0);
      }
      if (searchStatus) {
        searchStatus.textContent = !searchInput.value.trim() ? ''
          : current.length === 0 ? 'تنظیمی با این عبارت پیدا نشد.'
            : `${toFaDigits(current.length)} نتیجه پیدا شد.`
              + (all.length > current.length
                ? ` فقط ${toFaDigits(current.length)} نتیجه اول نشان داده می‌شود.` : '');
      }
      current.forEach((item, i) => {
        const li = doc.createElement('li');
        li.setAttribute('role', 'option');
        li.id = `jaam-search-option-${i}`;
        li.className = 'jaam-touch jaam-search-option';
        li.setAttribute('aria-selected', i === activeIndex ? 'true' : 'false');
        li.textContent = `${item.label} — ${item.tabLabel}`;
        li.addEventListener('click', () => choose(item));
        searchResults.appendChild(li);
      });
      if (activeIndex >= 0) {
        searchInput.setAttribute('aria-activedescendant', `jaam-search-option-${activeIndex}`);
      }
    };
    searchInput.addEventListener('input', renderSearch);
    searchInput.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') { closeSearch(); return; }
      if (!current.length) return;
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        activeIndex = event.key === 'ArrowDown'
          ? Math.min(current.length - 1, activeIndex + 1)
          : Math.max(0, activeIndex - 1);
        [...searchResults.children].forEach((li, i) => {
          li.setAttribute('aria-selected', i === activeIndex ? 'true' : 'false');
        });
        searchInput.setAttribute('aria-activedescendant', `jaam-search-option-${activeIndex}`);
      } else if (event.key === 'Enter' && activeIndex >= 0) {
        event.preventDefault();
        choose(current[activeIndex]);
      }
    });
  }
  const repeaterDepth = (repeater) => {
    let depth = 0;
    let node = repeater;
    while (node) {
      if (node.hasAttribute?.('data-jaam-repeater')) depth += 1;
      node = node.parentElement ?? node.parentNode;
    }
    return Math.max(1, depth);
  };
  const directItems = (repeater) => {
    const wrap = directChild(repeater, 'data-jaam-repeater-items');
    return wrap ? [...wrap.children].filter((el) => el.hasAttribute('data-jaam-repeater-item')) : [];
  };
  const reindexRepeater = (repeater) => {
    const depth = repeaterDepth(repeater);
    const items = directItems(repeater);
    const label = repeater.getAttribute('data-jaam-repeater-label') ?? 'مورد';
    items.forEach((item, index) => {
      const reindexScope = (scope) => {
        scope.querySelectorAll?.('[name]').forEach((input) => {
          input.name = reindexBracketName(input.name, depth, index);
        });
        scope.querySelectorAll?.('[id]').forEach((el) => {
          el.id = reindexId(el.id, depth, index);
        });
        scope.querySelectorAll?.('label[for]').forEach((el) => {
          el.htmlFor = reindexId(el.htmlFor, depth, index);
        });
        scope.querySelectorAll?.('[aria-describedby]').forEach((el) => {
          el.setAttribute('aria-describedby', el.getAttribute('aria-describedby')
            .split(/\s+/).map((id) => reindexId(id, depth, index)).join(' '));
        });
        scope.querySelectorAll?.('[aria-controls]').forEach((el) => {
          el.setAttribute('aria-controls',
            reindexId(el.getAttribute('aria-controls'), depth, index));
        });
        scope.querySelectorAll?.('template').forEach((tpl) => {
          if (tpl.content) reindexScope(tpl.content);
        });
      };
      reindexScope(item);
      const number = toFaDigits(index + 1);
      const legend = directChild(item, 'data-jaam-repeater-legend');
      if (legend) legend.textContent = `${label} ${number}`;
      const tools = [...item.children].find(
        (el) => el.classList?.contains('jaam-repeater-tools'));
      const toolBtn = (attr) => [...(tools?.children ?? [])]
        .find((el) => el.hasAttribute?.(attr)) ?? null;
      toolBtn('data-jaam-repeater-drag')
        ?.setAttribute('aria-label', `کشیدن برای جابه‌جایی ${label} ${number}`);
      const up = toolBtn('data-jaam-repeater-up');
      const down = toolBtn('data-jaam-repeater-down');
      up?.setAttribute('aria-label', `انتقال ${label} ${number} به بالا`);
      down?.setAttribute('aria-label', `انتقال ${label} ${number} به پایین`);
      toolBtn('data-jaam-repeater-remove')
        ?.setAttribute('aria-label', `حذف ${label} ${number}`);
      const ro = repeater.hasAttribute('data-jaam-readonly');
      if (up) up.disabled = ro || index === 0;
      if (down) down.disabled = ro || index === items.length - 1;
    });
    const counter = directChild(repeater, 'data-jaam-repeater-counter');
    const max = Number(repeater.getAttribute('data-jaam-max-items') ?? 0);
    if (counter && max) {
      counter.textContent = `${toFaDigits(items.length)} از ${toFaDigits(max)}`;
    }
    const add = directChild(repeater, 'data-jaam-repeater-add');
    if (add) add.disabled = repeater.hasAttribute('data-jaam-readonly')
      || (max > 0 && items.length >= max);
    const empty = directChild(repeater, 'data-jaam-repeater-empty');
    if (empty) empty.hidden = items.length > 0;
  };
  const repeaterFormState = (repeater) => {
    const form = repeater.closest('[data-jaam-tab-form]');
    return {
      markDirty: () => { if (form) refreshDirty(form); },
      announce: (message) => {
        const state = form?.querySelector('[data-jaam-save-state]');
        if (state) state.textContent = message;
      },
    };
  };
  root.querySelectorAll('[data-jaam-repeater]').forEach(reindexRepeater);
  root.addEventListener('click', async (event) => {
    const button = event.target.closest?.('button');
    const repeater = button?.closest?.('[data-jaam-repeater]');
    if (!button || !repeater) return;
    if (repeater.hasAttribute('data-jaam-readonly')
      && !button.hasAttribute('data-jaam-repeater-collapse')) return;
    const { markDirty, announce } = repeaterFormState(repeater);
    const itemsWrap = directChild(repeater, 'data-jaam-repeater-items');
    const item = button.closest('[data-jaam-repeater-item]');
    const ownItem = item && item.parentElement === itemsWrap ? item : null;
    const label = repeater.getAttribute('data-jaam-repeater-label') ?? 'مورد';
    if (button.hasAttribute('data-jaam-repeater-add')
      && button.parentElement === repeater) {
      const template = directChild(repeater, 'data-jaam-repeater-template');
      const max = Number(repeater.getAttribute('data-jaam-max-items') ?? 0);
      if (max && directItems(repeater).length >= max) {
        showToast('به سقف تعداد این بخش رسیده‌اید.'); return;
      }
      if (!template || !itemsWrap) return;
      itemsWrap.appendChild(template.content.cloneNode(true));
      reindexRepeater(repeater);
      directItems(repeater).at(-1)
        ?.querySelectorAll('[data-jaam-max-length]').forEach(updateCounter);
      const fresh = directItems(repeater).at(-1);
      fresh?.querySelectorAll('[data-jaam-repeater]').forEach(reindexRepeater);
      fresh?.querySelectorAll('[data-jaam-item-search]').forEach(enhanceItemSearch);
      markDirty();
      announce(`${label} تازه افزوده شد.`);
      fresh?.querySelector('input,select,textarea')?.focus();
    } else if (!ownItem) {
      return;
    } else if (button.hasAttribute('data-jaam-repeater-remove')) {
      const items = directItems(repeater);
      const position = items.indexOf(ownItem);
      const confirmed = await confirmDestructive(
        'حذف مورد',
        `«${label} ${toFaDigits(position + 1)}» از فهرست حذف می‌شود؛ با ذخیره نکردن، حذف اعمال نمی‌شود.`,
        'حذف مورد',
      );
      if (!confirmed) return;
      const fallback = items[position + 1] ?? items[position - 1];
      ownItem.remove();
      reindexRepeater(repeater); markDirty();
      queuePreview(button.closest?.('[data-jaam-tab-form]')); // T13 post-confirm
      announce(`${label} حذف شد.`);
      (fallback?.querySelector('[data-jaam-repeater-remove]')
        ?? directChild(repeater, 'data-jaam-repeater-add'))?.focus();
    } else if (button.hasAttribute('data-jaam-repeater-up')
      || button.hasAttribute('data-jaam-repeater-down')) {
      const items = directItems(repeater);
      const from = items.indexOf(ownItem);
      const to = button.hasAttribute('data-jaam-repeater-up') ? from - 1 : from + 1;
      if (to < 0 || to >= items.length) return;
      moveItem(items, from, to).forEach((el) => itemsWrap.appendChild(el));
      reindexRepeater(repeater); markDirty();
      announce(`${label} به جایگاه ${toFaDigits(to + 1)} از ${toFaDigits(items.length)} رفت.`);
      button.focus();
    } else if (button.hasAttribute('data-jaam-repeater-collapse')) {
      const body = directChild(ownItem, 'data-jaam-repeater-body');
      const expanded = button.getAttribute('aria-expanded') === 'true';
      button.setAttribute('aria-expanded', expanded ? 'false' : 'true');
      button.textContent = expanded ? 'بازکردن' : 'جمع‌کردن';
      if (body) body.hidden = expanded;
    }
  });
  let draggedItem = null;
  root.addEventListener('mousedown', (event) => {
    const handle = event.target.closest?.('[data-jaam-repeater-drag]');
    if (handle?.closest('[data-jaam-repeater]')?.hasAttribute('data-jaam-readonly')) return;
    const item = handle?.closest('[data-jaam-repeater-item]');
    if (item) item.setAttribute('draggable', 'true');
  });
  root.addEventListener('mouseup', () => {
    if (!draggedItem) {
      root.querySelectorAll('[data-jaam-repeater-item][draggable="true"]')
        .forEach((el) => el.setAttribute('draggable', 'false'));
    }
  });
  root.addEventListener('dragstart', (event) => {
    const handle = event.target.closest?.('[data-jaam-repeater-drag]');
    draggedItem = handle?.closest('[data-jaam-repeater-item]') ?? null;
  });
  root.addEventListener('dragover', (event) => {
    if (draggedItem && (event.target.closest?.('[data-jaam-repeater-item]')
      || event.target.closest?.('[data-jaam-repeater-items]'))) {
      event.preventDefault();
    }
  });
  root.addEventListener('drop', (event) => {
    const target = event.target.closest?.('[data-jaam-repeater-item]');
    const wrap = event.target.closest?.('[data-jaam-repeater-items]');
    if (!draggedItem || (!target && !wrap) || draggedItem === target) return;
    const parent = target?.parentNode ?? wrap;
    if (parent !== draggedItem.parentNode) return;
    event.preventDefault();
    const repeater = draggedItem.closest('[data-jaam-repeater]');
    if (target) parent.insertBefore(draggedItem, target);
    else parent.appendChild(draggedItem);
    draggedItem.setAttribute('draggable', 'false');
    const label = repeater?.getAttribute('data-jaam-repeater-label') ?? 'مورد';
    const items = repeater ? directItems(repeater) : [];
    const position = items.indexOf(draggedItem) + 1;
    draggedItem = null;
    if (repeater) {
      reindexRepeater(repeater);
      const state = repeaterFormState(repeater);
      state.markDirty();
      state.announce(`${label} به جایگاه ${toFaDigits(position)} از ${toFaDigits(items.length)} رفت.`);
    }
  });
  root.addEventListener('dragend', (event) => {
    event.target.closest?.('[data-jaam-repeater-item]')
      ?.setAttribute('draggable', 'false');
    draggedItem = null;
  });
  const imageWrapState = (wrap) => ({
    idInput: wrap.querySelector('[data-jaam-image-id]'),
    preview: wrap.querySelector('[data-jaam-image-preview]'),
    empty: wrap.querySelector('[data-jaam-image-empty]'),
    clearBtn: wrap.querySelector('[data-jaam-media-clear]'),
    altInput: [...wrap.querySelectorAll('input')]
      .find((el) => (el.name ?? '').endsWith('[alt]')),
  });
  const setImageState = (wrap, hasImage) => {
    const { preview, empty, clearBtn } = imageWrapState(wrap);
    if (preview) preview.hidden = !hasImage;
    if (empty) empty.hidden = hasImage;
    if (clearBtn) clearBtn.disabled = !hasImage;
    const marker = wrap.querySelector('[data-jaam-focal-marker]');
    if (marker) {
      marker.hidden = !hasImage;
      // Marker follows axis values on (re)show: clear->new image
      if (hasImage) {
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
    const fc = wrap.querySelector('[data-jaam-focal-controls]');
    if (fc) fc.hidden = !hasImage;
  };
  root.addEventListener('click', async (event) => {
    const pick = event.target.closest?.('[data-jaam-media-pick]');
    const clear = event.target.closest?.('[data-jaam-media-clear]');
    const wrap = (pick ?? clear)?.closest?.('[data-jaam-image-field]');
    if (!wrap) return;
    const { idInput, preview, altInput } = imageWrapState(wrap);
    const fireInput = () => idInput?.dispatchEvent(
      new win.Event('input', { bubbles: true }));
    if (pick) {
      if (!win.wp?.media) {
        showToast('کتابخانه رسانه وردپرس در دسترس نیست.');
        return;
      }
      const frame = win.wp.media({
        title: 'انتخاب تصویر', multiple: false,
        library: { type: 'image' },
        button: { text: 'استفاده از این تصویر' },
      });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first().toJSON();
        if (idInput) { idInput.value = attachment.id; fireInput(); }
        if (preview) preview.src = attachment.sizes?.medium?.url ?? attachment.url;
        wrap.querySelectorAll('[data-jaam-preset]').forEach((el) => {
          el.checked = el.value === '';
        });
        const cur = wrap.querySelector('[data-jaam-preset-current]');
        if (cur) cur.value = '';
        if (altInput) altInput.value = attachment.alt ?? '';
        setImageState(wrap, true);
        showToast('تصویر انتخاب شد؛ برای اعمال، این بخش را ذخیره کنید.');
      });
      frame.open();
    } else if (clear) {
      const confirmed = await confirmDestructive(
        'حذف تصویر',
        'تصویر این فیلد و متن جایگزین و نقطه کانونی آن پاک می‌شود؛ با ذخیره نکردن، حذف اعمال نمی‌شود.',
        'حذف تصویر',
      );
      if (!confirmed) return;
      if (idInput) { idInput.value = ''; fireInput(); }
      if (preview) preview.removeAttribute('src');
      if (altInput) altInput.value = '';
      wrap.querySelectorAll('input').forEach((el) => {
        if ((el.name ?? '').includes('[focal_')) el.value = '50';
        if ((el.name ?? '').endsWith('[decorative]')) el.checked = false;
        if (el.hasAttribute('data-jaam-preset')) el.checked = el.value === '';
        if (el.hasAttribute('data-jaam-preset-current')) el.value = '';
      });
      setImageState(wrap, false);
      showToast('تصویر حذف شد؛ برای اعمال، این بخش را ذخیره کنید.');
      wrap.querySelector('[data-jaam-media-pick]')?.focus();
    }
  });
  root.addEventListener('change', (event) => {
    const preset = event.target.closest?.('[data-jaam-preset]');
    const wrap = preset?.closest?.('[data-jaam-image-field]');
    if (!wrap || !preset.checked) return;
    const { idInput, preview } = imageWrapState(wrap);
    const cur = wrap.querySelector('[data-jaam-preset-current]');
    if (cur) cur.value = preset.value;
    if (preset.value) {
      if (idInput) {
        idInput.value = '';
        idInput.dispatchEvent(new win.Event('input', { bubbles: true }));
      }
      const thumb = preset.closest('label')?.querySelector('img');
      if (preview && thumb) preview.src = thumb.src;
      setImageState(wrap, true);
    } else if (!idInput?.value) {
      if (preview) preview.removeAttribute('src');
      setImageState(wrap, false);
    }
  });
  root.addEventListener('input', (event) => {
    const picker = event.target.closest?.('[data-jaam-color-picker]');
    const text = event.target.closest?.('[data-jaam-color-text]');
    if (picker) {
      const hex = picker.parentElement?.querySelector('[data-jaam-color-text]');
      if (hex) {
        hex.value = picker.value;
        hex.dispatchEvent(new win.Event('input', { bubbles: true }));
      }
      picker.parentElement?.classList?.remove('is-empty');
    } else if (text) {
      text.parentElement?.classList?.toggle('is-empty', !text.value);
      if (/^#[0-9a-fA-F]{6}$/.test(text.value)) {
        const swatch = text.parentElement?.querySelector('[data-jaam-color-picker]');
        if (swatch) swatch.value = text.value;
      }
    }
  });
  root.addEventListener('click', (event) => {
    const open = event.target.closest?.('[data-jaam-studio-open]');
    if (!open) return;
    const wrap = open.closest('[data-jaam-image-field]');
    const slot = wrap?.querySelector('[data-jaam-studio-slot]');
    if (!slot) return;
    const focusGallery = () => (slot.querySelector('[data-jaam-preset]:checked')
      ?? slot.querySelector('[data-jaam-preset]'))?.focus();
    if (slot.children.length) { // collapsible, never disabled (r4)
      const expanded = open.getAttribute('aria-expanded') === 'true';
      slot.hidden = expanded;
      open.setAttribute('aria-expanded', expanded ? 'false' : 'true');
      open.textContent = expanded ? 'انتخاب از گالری استودیویی جم استور' : 'بستن گالری';
      if (!expanded) focusGallery();
      return;
    }
    const tpl = root.querySelector('[data-jaam-studio-template]');
    if (!tpl?.content) { showToast('گالری استودیویی در دسترس نیست.'); return; }
    slot.appendChild(tpl.content.cloneNode(true));
    const name = open.getAttribute('data-jaam-preset-name');
    const current = wrap.querySelector('[data-jaam-preset-current]')?.value ?? '';
    slot.querySelectorAll('[data-jaam-preset]').forEach((radio) => {
      radio.name = name;
      radio.checked = radio.value === current;
    });
    slot.hidden = false;
    open.setAttribute('aria-expanded', 'true');
    open.textContent = 'بستن گالری';
    focusGallery();
  });
  root.addEventListener('change', (event) => {
    const select = event.target.closest?.('[data-jaam-icon-select]');
    if (!select) return;
    const preview = select.parentElement
      ?.querySelector('[data-jaam-icon-preview]');
    if (!preview) return;
    preview.innerHTML = '';
    const tpl = root.querySelector('[data-jaam-icon-template]');
    const holder = tpl?.content?.querySelector(
      `[data-jaam-icon-svg="${select.value}"]`);
    if (holder) preview.appendChild(holder.cloneNode(true));
  });
  const focalMarker = (wrap, x, y) => {
    const m = wrap?.querySelector('[data-jaam-focal-marker]');
    if (!m) return;
    m.hidden = false;
    if (x !== null) m.style.left = `${x}%`;
    if (y !== null) m.style.top = `${y}%`;
  };
  root.addEventListener('click', (event) => {
    const img = event.target.closest?.('[data-jaam-image-preview]');
    const wrap = img?.closest?.('[data-jaam-image-field]');
    const r = img?.getBoundingClientRect?.();
    if (!wrap || img.hidden || !r?.width) return;
    if ([...wrap.querySelectorAll('[data-jaam-focal-axis]')]
      .some((a) => a.readOnly || a.disabled || a.hasAttribute('readonly'))) {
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
    focalMarker(wrap, x, y);
    announce(`نقطه کانونی تنظیم شد: افقی ${toFaDigits(x)}، عمودی ${toFaDigits(y)}.`);
  });
  const focalAxis = (event) => {
    const axis = event.target.closest?.('[data-jaam-focal-axis]');
    if (!axis || '' === String(axis.value).trim()) return;
    const raw = Number(axis.value);
    if (!Number.isFinite(raw)) {
      if (event.type === 'change') {
        announce('عدد نقطه کانونی باید بین ۰ تا ۱۰۰ باشد.');
      }
      return;
    }
    const v = Math.max(0, Math.min(100, raw));
    const isX = axis.getAttribute('data-jaam-focal-axis') === 'focal_x';
    focalMarker(axis.closest('[data-jaam-image-field]'), isX ? v : null, isX ? null : v);
    if (event.type === 'change') {
      announce(v !== raw
        ? 'عدد نقطه کانونی باید بین ۰ تا ۱۰۰ باشد.'
        : `نقطه کانونی: ${isX ? 'افقی' : 'عمودی'} ${toFaDigits(v)}.`);
    }
  };
  root.addEventListener('input', focalAxis);
  root.addEventListener('change', focalAxis);
  function sendPreview(form) {
    const fields = form
      ? entriesToObject([...new win.FormData(form).entries()]).fields ?? {}
      : {};
    form?.querySelectorAll('[data-jaam-image-field]').forEach((wrap) => {
      const idInput = wrap.querySelector('[data-jaam-image-id]');
      const img = wrap.querySelector('[data-jaam-image-preview]');
      const path = /fields((?:\[[^\]]+\])+)\[id\]$/.exec(idInput?.name ?? '')?.[1];
      if (!path || !img?.src || img.hidden) return;
      let node = fields;
      const keys = [...path.matchAll(/\[([^\]]+)\]/g)].map((m) => m[1]);
      keys.forEach((key) => { node = node?.[key]; });
      if (node && typeof node === 'object') node.url = img.src;
    });
    root.querySelectorAll('[data-jaam-preview]').forEach((block) => {
      const frame = block.querySelector('[data-jaam-preview-frame]');
      if (!frame?.contentWindow) return;
      frame.contentWindow.postMessage(
        previewMessage(block.getAttribute('data-jaam-preview-nonce') ?? '', fields),
        win.location.origin,
      );
    });
  }
  const initPreviewBlock = (block) => {
    if (block.dataset?.jaamPreviewInit) return;
    if (block.dataset) block.dataset.jaamPreviewInit = '1';
    const frame = block.querySelector('[data-jaam-preview-frame]');
    const wrap = block.querySelector('[data-jaam-preview-wrap]');
    const error = block.querySelector('[data-jaam-preview-error]');
    const retry = block.querySelector('[data-jaam-preview-retry]');
    const zoom = block.querySelector('[data-jaam-preview-zoom]');
    let loadTimer = null;
    let loaded = false;
    const panelOf = () => block.closest('[data-jaam-tab-panel]');
    const ensureSrc = () => {
      const deferred = frame?.getAttribute('data-jaam-preview-src');
      if (frame && deferred && !frame.getAttribute('src')) {
        frame.src = deferred;
      }
    };
    const armTimeout = () => {
      win.clearTimeout(loadTimer);
      if (loaded || panelOf()?.hidden) return;
      loadTimer = win.setTimeout(() => {
        if (error) error.hidden = false;
        if (retry) retry.hidden = false;
      }, 15000);
    };
    const applyScale = () => {
      if (!frame || !wrap) return;
      const value = zoom?.value ?? 'fit';
      const scale = value === 'fit'
        ? Math.min(1, (wrap.clientWidth || frame.width) / frame.width)
        : Number(value);
      frame.style.transform = `scale(${scale})`;
      wrap.style.height = `${frame.height * scale}px`;
    };
    block.querySelectorAll('[data-jaam-preview-viewport]').forEach((button) => {
      button.addEventListener('click', () => {
        const [width, height] = button.getAttribute('data-jaam-preview-viewport')
          .split('x').map(Number);
        frame.width = width;
        frame.height = height;
        frame.title = width <= 390
          ? frame.getAttribute('data-jaam-preview-title-mobile')
          : frame.getAttribute('data-jaam-preview-title-desktop');
        block.querySelectorAll('[data-jaam-preview-viewport]').forEach((b) => {
          b.setAttribute('aria-pressed', b === button ? 'true' : 'false');
        });
        applyScale();
        sendPreview(block.closest('[data-jaam-tab-panel]')
          ?.querySelector('[data-jaam-tab-form]'));
      });
    });
    zoom?.addEventListener('change', applyScale);
    retry?.addEventListener('click', () => {
      if (error) error.hidden = true;
      retry.hidden = true;
      loaded = false;
      armTimeout();
      ensureSrc();
      if (frame.getAttribute('src')) frame.src = frame.src;
    });
    frame?.addEventListener('load', () => {
      loaded = true;
      win.clearTimeout(loadTimer);
      if (error) error.hidden = true;
      if (retry) retry.hidden = true;
      applyScale();
      sendPreview(block.closest('[data-jaam-tab-panel]')
        ?.querySelector('[data-jaam-tab-form]'));
    });
    block.querySelector('[data-jaam-preview-back]')?.addEventListener('click', () => {
      block.closest('[data-jaam-tab-panel]')
        ?.querySelector('[data-jaam-tab-form] input, [data-jaam-tab-form] select, [data-jaam-tab-form] textarea')
        ?.focus();
    });
    previewRefreshers.push((tab) => {
      if (panelOf()?.getAttribute('data-jaam-tab-panel') !== tab) return;
      ensureSrc();
      applyScale();
      armTimeout();
      sendPreview(panelOf()?.querySelector('[data-jaam-tab-form]'));
    });
    win.addEventListener('resize', applyScale);
    if (!panelOf()?.hidden) ensureSrc();
    armTimeout();
    applyScale();
  };
  root.querySelectorAll('[data-jaam-preview]').forEach(initPreviewBlock);
  let previewTimer = null;
  const queuePreview = (form) => {
    if (!form || !root.querySelector('[data-jaam-preview]')) return;
    win.clearTimeout(previewTimer);
    previewTimer = win.setTimeout(() => sendPreview(form), 400);
  };
  // Unsaved data reaches the preview (T13) on every edit kind:
  // input, change (selects/checkboxes/pickers), repeater/media
  // clicks (after the mutation handlers have run).
  ['input', 'change'].forEach((type) => root.addEventListener(type, (event) => {
    queuePreview(event.target.closest?.('[data-jaam-tab-form]'));
  }));
  root.addEventListener('click', (event) => {
    const mutates = ['data-jaam-repeater-add', 'data-jaam-repeater-remove',
      'data-jaam-repeater-up', 'data-jaam-repeater-down', 'data-jaam-media-clear',
    ].some((attr) => event.target.closest?.(`[${attr}]`));
    if (mutates) queuePreview(event.target.closest?.('[data-jaam-tab-form]'));
  });
  let toolsInit = null;
  let toolsLoading = null;
  // Busy-disable records focus BEFORE disabling (disabling the
  const setBusy = (els, busy) => els.forEach((btn) => {
    if (busy && doc.activeElement === btn) btn._jaamHadFocus = true;
    btn.disabled = busy;
    btn[busy ? 'setAttribute' : 'removeAttribute']('aria-busy', 'true');
    if (!busy && btn._jaamHadFocus) {
      btn._jaamHadFocus = false;
      // Focus-steal guard (r7).
      if (!doc.activeElement || doc.activeElement === doc.body) btn.focus();
    }
  });
  const setToolsBusy = (busy) => setBusy(
    [...root.querySelectorAll('[data-jaam-tools-control]')], busy);
  const chunkFail = (m) => { announce(m); showToast(m); return null; };
  const initTools = (scope) => {
    if (scope.dataset?.jaamToolsInit) return Promise.resolve(toolsInit);
    if (!scope.querySelector('[data-jaam-tools-control],[data-jaam-tool],'
      + '[data-jaam-export-form],[data-jaam-import-file]')) {
      return Promise.resolve(null);
    }
    if (toolsInit) { toolsInit(scope); return Promise.resolve(toolsInit); }
    setToolsBusy(true);
    announce('در حال بارگذاری ابزارها…');
    toolsLoading ??= import('./admin-tools.js')
      .then((mod) => {
        toolsInit = mod.createTools({
          doc, strings, confirmPost, confirmDestructive, post,
          showToast, revisionToken: () => revisionToken,
        });
        return toolsInit;
      })
      .catch(() => {
        toolsLoading = null;
        return chunkFail('ابزارها بارگذاری نشد؛ اتصال را بررسی کنید و دکمه را دوباره بزنید.');
      })
      .finally(() => setToolsBusy(false));
    return toolsLoading.then((init) => { init?.(scope); return init; });
  };
  initTools(root);
  root.addEventListener('submit', async (event) => {
    const form = event.target.closest?.('[data-jaam-export-form]');
    if (!form || toolsInit) return;
    event.preventDefault();
    if (await initTools(root)) {
      if (form.requestSubmit) form.requestSubmit();
      else form.dispatchEvent(new win.Event('submit', { bubbles: true }));
    }
  });
  root.addEventListener('click', (event) => {
    if (toolsInit) return;
    if (event.target.closest?.('[data-jaam-tools-control]')) initTools(root);
  });
  // Continue forms: one native submit only (r7).
  root.addEventListener('submit', (event) => {
    const form = event.target.closest?.('[data-jaam-continue-submit]');
    if (!form) return;
    if (form._jaamSubmitting) { event.preventDefault(); return; }
    form._jaamSubmitting = true;
    const btn = form.querySelector('[type="submit"]');
    if (btn) setBusy([btn], true);
  });
  root.addEventListener('submit', async (event) => {
    const form = event.target.closest?.('[data-jaam-confirm-submit]');
    if (!form) return;
    // Double-submit lock (r6): a second submit (click/Enter)
    event.preventDefault();
    if (form._jaamSubmitting) return;
    form._jaamSubmitting = true;
    const confirmed = await confirmDestructive(
      form.getAttribute('data-jaam-confirm-title') ?? 'تأیید اقدام',
      form.getAttribute('data-jaam-confirm-message') ?? '',
      form.getAttribute('data-jaam-confirm-ok') ?? 'تأیید',
    );
    if (!confirmed) { form._jaamSubmitting = false; return; }
    form._jaamConfirmed = true;
    const isPriceApply = form.querySelector(
      'input[name="action"][value="jaam_price_apply"]');
    if (isPriceApply) {
      const btn = form.querySelector('[type="submit"]');
      if (btn) setBusy([btn], true); // lock before import (r6)
      const tools = await import('./admin-apply.js')
        .then((mod) => mod.createApplyTools({ win, doc, announce }))
        .catch(() => null);
      if (tools?.applyChunked) {
        const done = await tools.applyChunked(form);
        if (done === 'unavailable') { form.submit(); return; }
        if (!done) {
          form._jaamConfirmed = false;
          form._jaamSubmitting = false;
          if (btn) setBusy([btn], false);
        }
        return;
      }
      if (btn) setBusy([btn], false);
    }
    form.submit();
  });
  let priceTools = null;
  let priceLoading = null;
  const ensurePrice = () => {
    priceLoading ??= import('./admin-price.js')
      .then((mod) => {
        priceTools = mod.createPriceTools({
          root, win, doc, activateTab, showToast, announce, post,
        });
        return priceTools;
      })
      .catch(() => {
        priceLoading = null;
        return chunkFail('ویرایشگر قیمت بارگذاری نشد؛ اتصال را بررسی کنید و دکمه را دوباره بزنید.');
      });
    return priceLoading;
  };
  function initPrice() {
    if (priceTools) { priceTools.initPrice(); return; }
    if (root.querySelector(
      '[data-jaam-price-form],[data-jaam-price-result],[data-jaam-lazy-tab5]')) {
      ensurePrice().then((tools) => tools?.initPrice());
    }
  }
  const loadLazyTab5 = () => {
    if (priceTools) { priceTools.loadLazyTab5(); return; }
    const slot = root.querySelector('[data-jaam-lazy-tab5]');
    if (!slot) return;
    const btn = slot.querySelector('[data-jaam-lazy-tab5-load]');
    const status = slot.querySelector('[role="status"]');
    if (btn?.disabled) return;
    if (btn) setBusy([btn], true);
    if (status) status.textContent = 'در حال بارگذاری ویرایشگر قیمت…';
    slot.setAttribute('aria-busy', 'true');
    announce(status?.textContent ?? 'در حال بارگذاری…');
    ensurePrice().then((tools) => {
      if (tools) { tools.loadLazyTab5(); return; }
      slot.removeAttribute('aria-busy');
      if (btn) setBusy([btn], false);
      if (status) status.textContent = 'بارگذاری نشد؛ دوباره بزنید.';
    });
  };
  initPrice();
  root.querySelector('[data-jaam-notifications-result]')?.focus?.();
  root.addEventListener('click', (event) => {
    const apply = event.target.closest?.('[data-jaam-price-draft-apply]');
    if (!apply || apply.disabled) return;
    setBusy([apply], true);
    ensurePrice().then((tools) => {
      if (tools) { tools.applyDraft(apply); return; }
      setBusy([apply], false);
    });
  });
  previewRefreshers.push((tab) => {
    if (tab === 'shop') loadLazyTab5();
  });
  root.addEventListener('click', (event) => {
    if (event.target.closest?.('[data-jaam-lazy-tab5-load]')) loadLazyTab5();
  });
  if (activeTab === 'shop') loadLazyTab5();
  let itemSearch = null;
  let itemSearchLoading = null;
  const enhanceItemSearch = (input) => {
    if (input.readOnly || input.disabled
      || input.hasAttribute?.('readonly')) return;
    if (input.dataset?.jaamPicker) return;
    if (itemSearch) { itemSearch(input); return; }
    input.setAttribute('aria-busy', 'true');
    itemSearchLoading ??= import('./admin-picker.js')
      .then((mod) => {
        itemSearch = mod.createItemSearch({ doc, win, post });
        return itemSearch;
      })
      .catch(() => {
        itemSearchLoading = null;
        return chunkFail('جستجوی محصول بارگذاری نشد؛ اتصال را بررسی کنید و روی کادر دوباره بزنید.');
      });
    itemSearchLoading.then((enhance) => {
      input.removeAttribute('aria-busy');
      enhance?.(input);
    });
  };
  root.querySelectorAll('[data-jaam-item-search]').forEach(enhanceItemSearch);
  root.addEventListener('focusin', (event) => {
    const input = event.target.closest?.('[data-jaam-item-search]');
    if (input) enhanceItemSearch(input);
  });
  const updateCounter = (input) => {
    const counter = input.parentElement?.querySelector('[data-jaam-counter]');
    if (!counter) return;
    const max = Number(input.getAttribute('data-jaam-max-length'));
    const length = graphemeLength(input.value);
    counter.textContent = `${toFaDigits(length)} از ${toFaDigits(max)}`
      + (length >= max ? ' (به سقف رسیدید)' : '');
    counter.classList.toggle('is-over', length > max);
  };
  root.querySelectorAll('[data-jaam-max-length]').forEach(updateCounter);
  root.addEventListener('input', (event) => {
    const input = event.target.closest?.('[data-jaam-max-length]');
    if (input) updateCounter(input);
  });
  const lazyTabLoads = {};
  function initScope(scope) {
    scope.querySelectorAll('[data-jaam-tab-form]').forEach(initTabForm);
    scope.querySelectorAll('[data-jaam-repeater]').forEach(reindexRepeater);
    scope.querySelectorAll('[data-jaam-item-search]').forEach(enhanceItemSearch);
    scope.querySelectorAll('[data-jaam-max-length]').forEach(updateCounter);
    scope.querySelectorAll('[data-jaam-preview]').forEach(initPreviewBlock);
    initTools(scope);
    initPrice();
  }
  async function loadLazyTab(tab) {
    const ph = root.querySelector(`[data-jaam-lazy-tab="${tab}"]`);
    if (!ph) return true;
    if (lazyTabLoads[tab]) return lazyTabLoads[tab];
    const btn = ph.querySelector('[data-jaam-lazy-tab-load]');
    const status = ph.querySelector('[role="status"]');
    const hadFocus = ph.contains?.(doc.activeElement);
    if (btn) btn.disabled = true;
    if (status) status.textContent = 'در حال بارگذاری این بخش…';
    ph.setAttribute('aria-busy', 'true');
    lazyTabLoads[tab] = (async () => {
      const result = await post('jaam_panel_tab', { tab });
      if (result.ok && typeof result.data?.html === 'string') {
        const section = ph.closest('[data-jaam-tab-panel]');
        section.innerHTML = result.data.html;
        initScope(section);
        previewRefreshers.forEach((refresh) => refresh(activeTab));
        if (tab === 'shop') loadLazyTab5();
        const label = section.getAttribute('data-jaam-tab-label') ?? '';
        announce(`بخش «${label}» بارگذاری شد.`);
        if (hadFocus) {
          (section.querySelector('[data-jaam-tab-heading]')
            ?? section.querySelector('input,select,textarea,button'))?.focus();
        }
        return true;
      }
      delete lazyTabLoads[tab];
      ph.removeAttribute('aria-busy');
      if (btn) { btn.disabled = false; if (hadFocus) btn.focus(); }
      const failMsg = result.data?.message
        ?? 'این بخش بارگذاری نشد؛ دوباره بزنید.';
      if (status) status.textContent = 'این بخش بارگذاری نشد؛ دوباره تلاش کنید.';
      announce(failMsg);
      showToast(failMsg);
      return false;
    })();
    return lazyTabLoads[tab];
  }
  root.addEventListener('click', (event) => {
    const btn = event.target.closest?.('[data-jaam-lazy-tab-load]');
    if (btn) loadLazyTab(btn.getAttribute('data-jaam-lazy-tab-load'));
  });
}

if (typeof document !== 'undefined' && typeof window !== 'undefined') {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => initPanel(document, window));
  } else {
    initPanel(document, window);
  }
}
export { initPanel };
