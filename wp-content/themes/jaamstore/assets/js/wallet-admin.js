(function () {
  'use strict';

  function genToken() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return window.crypto.randomUUID();
    }
    return `tok-${Date.now()}-${Math.random().toString(16).slice(2, 14)}`;
  }

  function postForm(url, fields) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = url;
    Object.entries(fields).forEach(([name, value]) => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = String(value ?? '');
      form.append(input);
    });
    document.body.append(form);
    form.submit();
  }

  document.addEventListener('submit', (e) => {
    if (!(e.target instanceof Element)) return;
    const form = e.target.closest('.jaam-wa-dialog form');
    if (!form) return;
    const btn = form.querySelector('button[type="submit"]');
    if (btn) btn.disabled = true;
  });

  window.addEventListener('pageshow', () => {
    document
      .querySelectorAll('.jaam-wa-dialog button[type="submit"], [data-wa-profile-submit], [data-wa-profile-freeze], [data-wallet-refund-submit]')
      .forEach((btn) => {
        btn.disabled = false;
      });
  });

  document.addEventListener('click', (e) => {
    if (!(e.target instanceof Element)) return;
    const closeBtn = e.target.closest('[data-wa-close]');
    if (closeBtn) {
      closeBtn.closest('dialog')?.close();
      return;
    }

    const topupApproveBtn = e.target.closest('[data-wa-topup-approve]');
    if (topupApproveBtn) {
      const dlg = document.getElementById('jaam-wa-topup-approve-dialog');
      if (dlg) {
        document.getElementById('jaam-wa-topup-approve-id').value = topupApproveBtn.dataset.waTopupApprove;
        const amtLabel = document.getElementById('jaam-wa-topup-approve-amount');
        if (amtLabel) amtLabel.textContent = topupApproveBtn.dataset.amountLabel || '';
        const noteEl = document.getElementById('jaam-wa-topup-approve-note');
        if (noteEl) noteEl.value = '';
        const btn = dlg.querySelector('button[type="submit"]');
        if (btn) btn.disabled = false;
        dlg.showModal();
      }
      return;
    }

    const topupRejectBtn = e.target.closest('[data-wa-topup-reject]');
    if (topupRejectBtn) {
      const dlg = document.getElementById('jaam-wa-topup-reject-dialog');
      if (dlg) {
        document.getElementById('jaam-wa-topup-reject-id').value = topupRejectBtn.dataset.waTopupReject;
        const reasonEl = document.getElementById('jaam-wa-topup-reject-reason');
        if (reasonEl) reasonEl.value = '';
        const btn = dlg.querySelector('button[type="submit"]');
        if (btn) btn.disabled = false;
        dlg.showModal();
      }
      return;
    }

    const approveBtn = e.target.closest('[data-wa-approve]');
    if (approveBtn) {
      const dlg = document.getElementById('jaam-wa-approve-dialog');
      if (dlg) {
        document.getElementById('jaam-wa-approve-id').value = approveBtn.dataset.waApprove;
        document.getElementById('jaam-wa-approve-amount').value = approveBtn.dataset.amount || '';
        const noteEl = document.getElementById('jaam-wa-approve-note');
        if (noteEl) noteEl.value = '';
        const btn = dlg.querySelector('button[type="submit"]');
        if (btn) btn.disabled = false;
        dlg.showModal();
      }
      return;
    }

    const rejectBtn = e.target.closest('[data-wa-reject]');
    if (rejectBtn) {
      const dlg = document.getElementById('jaam-wa-reject-dialog');
      if (dlg) {
        document.getElementById('jaam-wa-reject-id').value = rejectBtn.dataset.waReject;
        const reasonEl = document.getElementById('jaam-wa-reject-reason');
        if (reasonEl) reasonEl.value = '';
        const btn = dlg.querySelector('button[type="submit"]');
        if (btn) btn.disabled = false;
        dlg.showModal();
      }
      return;
    }

    const receiptBtn = e.target.closest('[data-wa-receipt]');
    if (receiptBtn) {
      const dlg = document.getElementById('jaam-wa-receipt-dialog');
      if (dlg) {
        const url = receiptBtn.dataset.waReceipt;
        document.getElementById('jaam-wa-receipt-img').src = url;
        document.getElementById('jaam-wa-receipt-full').href = url;
        dlg.showModal();
      }
      return;
    }

    const adjustBtn = e.target.closest('[data-wa-adjust]');
    if (adjustBtn) {
      const dlg = document.getElementById('jaam-wa-adjust-dialog');
      if (dlg) {
        document.getElementById('jaam-wa-adjust-uid').value = adjustBtn.dataset.waAdjust;
        document.getElementById('jaam-wa-adjust-user').textContent = adjustBtn.dataset.userLabel || '';
        const dirEl = document.getElementById('jaam-wa-adjust-dir');
        if (dirEl) dirEl.value = 'credit';
        const amtEl = document.getElementById('jaam-wa-adjust-amount');
        if (amtEl) amtEl.value = '';
        const noteEl = document.getElementById('jaam-wa-adjust-note');
        if (noteEl) noteEl.value = '';
        const idemEl = document.getElementById('jaam-wa-adjust-idem');
        if (idemEl) idemEl.value = genToken();
        const btn = dlg.querySelector('button[type="submit"]');
        if (btn) btn.disabled = false;
        dlg.showModal();
      }
      return;
    }

    const profileSubmit = e.target.closest('[data-wa-profile-submit]');
    if (profileSubmit) {
      const dir = document.getElementById('jaam-wap-dir')?.value || 'credit';
      const amount = document.getElementById('jaam-wap-amount')?.value.trim() || '';
      const note = document.getElementById('jaam-wap-note')?.value.trim() || '';
      if (!amount || !note) {
        window.alert('مبلغ و دلیل تراکنش الزامی است.');
        return;
      }
      profileSubmit.disabled = true;
      postForm(profileSubmit.dataset.url, {
        action: 'jaam_wallet_adjust',
        _wpnonce: profileSubmit.dataset.nonce,
        user_id: profileSubmit.dataset.uid,
        redirect: profileSubmit.dataset.redirect,
        direction: dir,
        amount,
        note,
        idem_token: genToken(),
      });
      return;
    }

    const freezeBtn = e.target.closest('[data-wa-profile-freeze]');
    if (freezeBtn) {
      freezeBtn.disabled = true;
      postForm(freezeBtn.dataset.url, {
        action: 'jaam_wallet_freeze',
        _wpnonce: freezeBtn.dataset.nonce,
        user_id: freezeBtn.dataset.uid,
        freeze: freezeBtn.dataset.freeze,
        redirect: freezeBtn.dataset.redirect,
        reason: freezeBtn.dataset.freeze === '1' ? 'مسدودسازی توسط مدیر' : 'رفع مسدودی توسط مدیر',
      });
      return;
    }

    const orderRefundBtn = e.target.closest('[data-wallet-refund-submit]');
    if (orderRefundBtn) {
      const amount = document.getElementById('jaam-wr-amount')?.value.trim() || '';
      const reason = document.getElementById('jaam-wr-reason')?.value.trim() || '';
      if (!amount || !reason) {
        window.alert('مبلغ و دلیل بازگشت وجه الزامی است.');
        return;
      }
      orderRefundBtn.disabled = true;
      postForm(orderRefundBtn.dataset.url, {
        action: 'jaam_wallet_order_refund',
        _wpnonce: orderRefundBtn.dataset.nonce,
        order_id: orderRefundBtn.dataset.order,
        amount,
        reason,
      });
    }
  });
})();
