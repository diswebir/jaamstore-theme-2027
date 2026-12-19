(() => {
  let timer;
  window.jaamToast = message => {
    const node = document.getElementById('jaam-toast');
    if (!node) return;
    clearTimeout(timer);
    node.hidden = false;
    node.querySelector('span').textContent = String(message);
    timer = setTimeout(() => { node.hidden = true; }, 2250);
  };

  document.addEventListener('click', event => {
    const target = event.target;
    const notice = target.closest('[data-toast]');
    if (notice) window.jaamToast(notice.dataset.toast);
    const opener = target.closest('[data-dialog]');
    if (opener) {
      const dialog = document.getElementById(opener.dataset.dialog);
      if (!dialog?.matches('dialog.modal') || !dialog.showModal || dialog.open) return;
      event.preventDefault();
      dialog.showModal();
      dialog.querySelector('[data-initial-focus]')?.focus();
      dialog.addEventListener('close', () => {
        if (!dialog.open && opener.isConnected) opener.focus({ preventScroll: true });
      }, { once: true });
      return;
    }
    const dialog = target.closest('dialog.modal');
    if (!dialog) return;
    if (target.closest('[data-close]')) dialog.close();
    if (target === dialog) {
      const rect = dialog.getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right ||
          event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
    }
  });
})();

// Initial image errors may precede this footer script; later replacements use capture.
function replaceBrokenImage(image) {
  if (!(image instanceof HTMLImageElement) || image.dataset.jaamReplaced) return;
  const gallery = image.closest('.woocommerce-product-gallery');
  const fallback = image.dataset.jaamFallback ||
    ((gallery || image.matches('.products .product img.attachment-woocommerce_thumbnail')) && window.JaamImages?.fallback);
  if (!fallback || image.src === fallback) return;
  image.dataset.jaamReplaced = '1';
  delete image.dataset.jaamFallback;
  image.removeAttribute('srcset');
  image.src = fallback;
  if (!gallery && !image.dataset.jaamGallery) return;
  image.dataset.large_image = fallback;
  const link = image.closest('a');
  if (link) link.href = fallback;
  const label = document.createElement('small');
  label.textContent = 'تصویر نمایشی است';
  (link || image).after(label);
}
document.addEventListener('error', event => replaceBrokenImage(event.target), true);
document.querySelectorAll('img[data-jaam-fallback], .woocommerce-product-gallery img, .products .product img.attachment-woocommerce_thumbnail').forEach(image => {
  if (image.complete && !image.naturalWidth) replaceBrokenImage(image);
});
