/**
 * ui.js — ابزارهای پایه (UI Primitives) رابط کاربری جم استور (فاز ۱ گام ۳)
 *
 * - دیالوگ مودال استاندارد (<dialog class="modal">): باز/بسته، قفل اسکرول body،
 *   بستن با کلیک روی پس‌زمینه و Escape (رفتار بومی dialog + cancel).
 * - قفل اسکرول شمارنده‌دار است: با چند دیالوگ هم‌زمان، اسکرول فقط پس از
 *   بسته‌شدن آخرین دیالوگ آزاد می‌شود؛ فوکوس هنگام بسته‌شدن به عنصر
 *   بازکننده برمی‌گردد (دسترس‌پذیری کیبورد).
 * - اعلان سراسری Toast با نمایش ۲٫۲۵ ثانیه‌ای در پایین صفحه.
 *
 * در دسترس سراسری: window.JaamUI.open(id) / close(dialog) / toast(message)
 * دکمه‌های بازکننده: [data-jaam-open="modal-id"]، بستن: [data-jaam-close]
 */
(function () {
  'use strict';

  var toastTimer = null;
  var openDialogs = 0;
  var returnFocus = null;

  function syncScrollLock() {
    document.body.style.overflow = openDialogs > 0 ? 'hidden' : '';
  }

  function handleDialogClosed() {
    openDialogs = Math.max(0, openDialogs - 1);
    syncScrollLock();
    if (returnFocus && document.contains(returnFocus)) {
      returnFocus.focus();
    }
    returnFocus = null;
  }

  function openDialog(dialog, opener) {
    if (!dialog || dialog.open) return;
    returnFocus = opener || document.activeElement;
    openDialogs++;
    syncScrollLock();
    if (typeof dialog.showModal === 'function') {
      try {
        dialog.showModal();
      } catch (e) {
        /* dialog قبلاً باز است */
      }
    } else {
      dialog.setAttribute('open', '');
    }
    var target = dialog.querySelector('[data-initial-focus]') || dialog.querySelector('button, input, select, textarea, a[href]');
    if (target) target.focus();
  }

  function closeDialog(dialog) {
    if (!dialog) return;
    if (dialog.open && typeof dialog.close === 'function') {
      // رویداد close (پایین) قفل اسکرول و بازگشت فوکوس را مدیریت می‌کند.
      dialog.close();
    } else if (dialog.hasAttribute('open')) {
      // فال‌بک مرورگر بدون dialog.close: رویداد close نمی‌آید، پس دستی حساب می‌کنیم؛
      // اگر dialog باز نیست چیزی کم نمی‌شود (ضد شمارش مضاعف).
      dialog.removeAttribute('open');
      handleDialogClosed();
    }
  }

  function toast(message) {
    var el = document.getElementById('jaam-toast');
    if (!el) {
      el = document.createElement('div');
      el.className = 'toast';
      el.id = 'jaam-toast';
      el.setAttribute('role', 'status');
      el.setAttribute('aria-live', 'polite');
      document.body.appendChild(el);
    }
    var text = el.querySelector('.toast-message');
    if (!text) {
      text = document.createElement('span');
      text.className = 'toast-message';
      el.appendChild(text);
    }
    text.textContent = message;
    el.hidden = false;
    if (toastTimer) window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(function () {
      el.hidden = true;
    }, 2250);
  }

  document.addEventListener('click', function (event) {
    var opener = event.target.closest('[data-jaam-open]');
    if (opener) {
      event.preventDefault();
      var dialog = document.getElementById(opener.getAttribute('data-jaam-open'));
      openDialog(dialog, opener);
      return;
    }
    var closer = event.target.closest('[data-jaam-close]');
    if (closer) {
      event.preventDefault();
      var dlg = closer.closest('dialog');
      closeDialog(dlg);
      return;
    }
    // کلیک روی پس‌زمینه خود dialog (عین رفتار Modal رفرنس).
    if (event.target && event.target.tagName === 'DIALOG') {
      closeDialog(event.target);
    }
  });

  document.addEventListener('close', function (event) {
    if (event.target && event.target.tagName === 'DIALOG') {
      handleDialogClosed();
    }
  }, true);

  window.JaamUI = {
    open: function (idOrEl) {
      var el = typeof idOrEl === 'string' ? document.getElementById(idOrEl) : idOrEl;
      openDialog(el, null);
    },
    close: closeDialog,
    toast: toast
  };
})();
