export function openModal(id) {
  const dialog = document.getElementById(id);
  if (!(dialog instanceof HTMLDialogElement) || dialog.open) return;
  dialog.showModal();
  dialog.querySelector('[data-initial-focus]')?.focus();
}

document.addEventListener('click', event => {
  const target = event.target;
  const opener = target.closest('[data-modal-open]');
  if (opener) {
    event.preventDefault();
    openModal(opener.dataset.modalOpen);
    return;
  }
  const dialog = target.closest('dialog.modal');
  if (dialog && (target === dialog || target.closest('[data-modal-close]'))) dialog.close();
});

let timer;
export function toast(message) {
  const node = document.getElementById('jaam-toast');
  if (!node) return;
  clearTimeout(timer);
  node.hidden = false;
  node.querySelector('span').textContent = message;
  timer = setTimeout(() => { node.hidden = true; }, 2250);
}

document.addEventListener('jaam:toast', event => toast(event.detail));

for (const faq of document.querySelectorAll('[data-faq]')) {
  const normalize = text => text.toLowerCase().replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/[\s\u200c]/g,'');
  faq.querySelector('input').addEventListener('input', event => {
    const query = normalize(event.target.value);
    for (const item of faq.querySelectorAll('details')) item.hidden = !normalize(item.textContent).includes(query);
    for (const group of faq.querySelectorAll('section')) group.hidden = !group.querySelector('details:not([hidden])');
    faq.querySelector('[role=status]').hidden = !!faq.querySelector('section:not([hidden])');
  });
}

// Handle late image errors as well as images that failed before this module loaded.
function productImage(event) {
  const image = event.target;
  if (!(image instanceof HTMLImageElement) || !image.dataset.jaamFallback) return;
  const fallback = image.dataset.jaamFallback;
  if (event.type === 'error' && image.getAttribute('src') !== fallback) {
    image.removeAttribute('srcset');
    image.src = fallback;
  }
  const note = image.closest('.woocommerce-product-gallery__wrapper')?.querySelector('.jaam-image-note');
  if (note) note.hidden = image.getAttribute('src') !== fallback;
}
document.addEventListener('error',productImage,true);
document.addEventListener('load',productImage,true);
for (const image of document.querySelectorAll('img[data-jaam-fallback]')) {
  if (image.complete && !image.naturalWidth) productImage({target:image,type:'error'});
}
