/* Tools tab — lazy chunk (own budget line). Services
 * injected; revisionToken is a getter (saves rotate it). */
import { toFaDigits } from './admin-shared.js';

export function createTools({ doc, strings, confirmPost, confirmDestructive, post, showToast, revisionToken }) {
  const initTools = (scope) => {
    if (scope.dataset?.jaamToolsInit) return;
    if (scope.dataset) scope.dataset.jaamToolsInit = '1';
  scope.querySelectorAll('[data-jaam-rollback]').forEach((button) => {
    button.addEventListener('click', () => confirmPost('بازگردانی بازبینی',
      'تنظیمات به این بازبینی برگردانده می‌شود؛ از وضعیت فعلی هم بازبینی گرفته می‌شود تا این بازگردانی قابل برگشت باشد.',
      'jaam_panel_rollback',
      { revision_id: button.getAttribute('data-jaam-rollback'), revision_token: revisionToken() },
      'بازگردانی انجام شد.', 'بازگردانی انجام نشد.', true));
  });
  scope.querySelector('[data-jaam-export-form]')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const confirmed = await confirmDestructive(
      'برون‌بری تنظیمات',
      strings.exportWarning ?? 'فایل برون‌بری را مثل سند داخلی نگه دارید.',
      'برون‌بری تنظیمات',
    );
    if (confirmed) form.submit(); // POST + nonce (§4.3)
  });
  const importFile = scope.querySelector('[data-jaam-import-file]');
  const importDiff = scope.querySelector('[data-jaam-import-diff]');
  const importApply = scope.querySelector('[data-jaam-import-apply]');
  let importToken = '';
  let importJson = '';
  scope.querySelector('[data-jaam-import-dry-run]')?.addEventListener('click', async (event) => {
    const btn = event.currentTarget;
    // Busy + double-click guard (r6).
    if (btn.disabled) return;
    const file = importFile?.files?.[0];
    if (!file) { showToast('اول فایل درون‌ریزی را انتخاب کنید.'); return; }
    const hadFocus = doc.activeElement === btn;
    btn.disabled = true;
    btn.setAttribute('aria-busy', 'true');
    let result;
    try {
      importJson = await file.text();
      result = await post('jaam_panel_import_dry_run', { import_json: importJson });
    } catch {
      result = { ok: false, data: {} };
    } finally {
      btn.disabled = false;
      btn.removeAttribute('aria-busy');
      if (hadFocus) btn.focus();
    }
    const data = result.data ?? {};
    if (!result.ok) {
      showToast(data.message ?? 'پیش‌نمایش درون‌ریزی انجام نشد و هیچ تغییری اعمال نشد.');
      return;
    }
    importToken = data.apply_token ?? '';
    const diffRows = data.diff ?? [];
    if (importDiff) {
      importDiff.innerHTML = '';
      const heading = doc.createElement('p');
      heading.textContent = diffRows.length
        ? 'پیش‌نمایش تفاوت — هنوز هیچ تغییری اعمال نشده است:'
        : 'این فایل با تنظیمات فعلی تفاوتی ندارد؛ چیزی برای اعمال نیست.';
      importDiff.appendChild(heading);
      const list = doc.createElement('ul');
      const changeFa = { added: 'افزوده', removed: 'حذف', changed: 'تغییر' };
      const fmt = (v) => { // never [object Object] (r4)
        if (v === null || v === undefined || v === '') return 'خالی';
        if (typeof v === 'boolean') return v ? 'روشن' : 'خاموش';
        if (Array.isArray(v)) return v.length
          ? `${toFaDigits(v.length)} مورد (${v.slice(0, 3).map(fmt).join('، ')}${v.length > 3 ? '…' : ''})`
          : 'فهرست خالی';
        if (typeof v === 'object') {
          return Object.values(v).filter((x) => x !== null && x !== ''
            && typeof x !== 'object').slice(0, 3).map(fmt).join('، ') || 'مقدار ترکیبی';
        }
        return String(v);
      };
      diffRows.forEach((row) => {
        const li = doc.createElement('li');
        li.textContent = typeof row === 'string'
          ? row
          : `${row.label ?? 'تنظیم ناشناخته'} (${changeFa[row.change] ?? 'تغییر'}): `
            + `«${fmt(row.before)}» ← «${fmt(row.after)}»`;
        list.appendChild(li);
      });
      importDiff.appendChild(list);
      importDiff.hidden = false;
      importDiff.focus?.();
    }
    if (importApply) importApply.hidden = !importToken || diffRows.length === 0;
  });
  importApply?.addEventListener('click', () => confirmPost('اعمال درون‌ریزی',
    'تنظیمات فایل پیش‌نمایش‌شده اعمال می‌شود؛ پیش از اعمال از وضعیت فعلی بازبینی گرفته می‌شود.',
    'jaam_panel_import_apply', { apply_token: importToken, import_json: importJson },
    'درون‌ریزی اعمال شد.', 'درون‌ریزی اعمال نشد؛ پیش‌نمایش را دوباره انجام دهید.', true));
  scope.querySelector('[data-jaam-reset-all]')?.addEventListener('click',
    () => confirmPost('بازنشانی کل تنظیمات',
      'همه تنظیمات پنل به پیش‌فرض برگردانده می‌شود و مقدارهای فعلی از بین می‌روند. از وضعیت فعلی بازبینی گرفته می‌شود تا قابل برگشت باشد.',
      'jaam_panel_reset_all', { revision_token: revisionToken() },
      'همه تنظیمات بازنشانی شد.', 'بازنشانی انجام نشد.', true));
  scope.querySelector('[data-jaam-flush-rewrite]')?.addEventListener('click',
    () => confirmPost('بازسازی پیوندهای یکتا',
      'قواعد نشانی‌های سایت دوباره ساخته می‌شود؛ داده‌ای از بین نمی‌رود.',
      'jaam_panel_flush_rewrite', {},
      'پیوندهای یکتا بازسازی شد.', 'بازسازی انجام نشد.'));
  // Catalog health (T16): poll silently; on finish/stall
  // swap in fresh fragment (UX r2 #4), announce once.
  const health = scope.querySelector('[data-jaam-catalog-health]');
  if (health?.dataset.jaamHealthRunning === '1') {
    let lastText = '';
    const progress = () => health.querySelector('[data-jaam-health-progress]');
    const tick = async () => {
      if (!health.isConnected) return;
      const r = await post('jaam_panel_catalog_health', {});
      if (!r.ok) return;
      if (r.data?.running) {
        const el = progress();
        if (el && r.data.progress_text && r.data.progress_text !== lastText) {
          lastText = el.textContent = r.data.progress_text;
        }
        const bar = health.querySelector('[data-jaam-health-bar]');
        if (bar && Number.isFinite(r.data.percent)) bar.value = r.data.percent;
        setTimeout(tick, 5000);
        return;
      }
      health.dataset.jaamHealthRunning = '0';
      const fresh = typeof r.data?.html === 'string' && r.data.html
        ? new DOMParser().parseFromString(r.data.html, 'text/html')
          .querySelector('[data-jaam-catalog-health]') : null;
      if (fresh) health.innerHTML = fresh.innerHTML;
      else if (progress() && r.data?.progress_text) {
        progress().textContent = r.data.progress_text;
      }
      progress()?.setAttribute?.('role', 'status');
      progress()?.setAttribute?.('aria-live', 'polite');
    };
    setTimeout(tick, 5000);
  }
  scope.querySelectorAll('[data-jaam-tool]').forEach((button) => {
    button.addEventListener('click', () => confirmPost(
      button.getAttribute('data-jaam-tool-title') ?? 'ابزار سیستم',
      button.getAttribute('data-jaam-tool-message') ?? '',
      'jaam_panel_tool', { tool: button.getAttribute('data-jaam-tool') },
      'انجام شد.', 'این ابزار هنوز در افزونه همراه وصل نشده است.'));
  });
  };
  return initTools;
}
