let timer;
window.jaamToast = (message) => {
  const node = document.querySelector('#jaam-toast');
  node.textContent = message;
  node.hidden = false;
  clearTimeout(timer);
  timer = setTimeout(() => (node.hidden = true), 2250);
};
document.addEventListener('click', (event) => {
  const target = event.target,
    opener = target.closest('[data-dialog]');
  if (opener) document.getElementById(opener.dataset.dialog)?.showModal();
  if (target.matches('dialog.modal') || target.closest('[data-close]')) target.closest('dialog')?.close();
});

// Initial image errors may precede this footer script; later replacements use capture.
function replaceBrokenImage(image) {
  if (!(image instanceof HTMLImageElement) || !image.dataset.jaamFallback) return;
  const fallback = image.dataset.jaamFallback;
  delete image.dataset.jaamFallback;
  image.removeAttribute('srcset');
  image.src = fallback;
  if (!image.dataset.jaamGallery) return;
  image.dataset.large_image = fallback;
  const link = image.closest('a');
  if (link) link.href = fallback;
  const label = document.createElement('small');
  label.textContent = 'تصویر نمایشی است';
  (link || image).after(label);
}
document.addEventListener('error', event => replaceBrokenImage(event.target), true);
document.querySelectorAll('img[data-jaam-fallback]').forEach(image => {
  if (image.complete && !image.naturalWidth) replaceBrokenImage(image);
});
