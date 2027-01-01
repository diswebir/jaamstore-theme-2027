export function openModal(id) {
  const dialog = document.getElementById(id);
  if (!(dialog instanceof HTMLDialogElement) || dialog.open) return;
  dialog.showModal();
  dialog.querySelector('[data-initial-focus]')?.focus();
}

document.addEventListener('click', event => {
  const target = event.target;
  if (!(target instanceof Element)) return;
  const copyBtn = target.closest('[data-copy]');
  if (copyBtn) {
    const value = copyBtn.dataset.copy;
    if (!value) return;
    if (navigator.clipboard?.writeText) {
      navigator.clipboard.writeText(value).then(() => toast('کپی شد')).catch(() => toast('کپی انجام نشد'));
    } else {
      const area = document.createElement('textarea');
      area.value = value;
      area.style.position = 'fixed';
      area.style.opacity = '0';
      const host = target.closest('dialog[open]') || document.body;
      host.append(area);
      area.select();
      try {
        toast(document.execCommand('copy') ? 'کپی شد' : 'کپی انجام نشد');
      } catch {
        toast('کپی انجام نشد');
      }
      area.remove();
    }
    return;
  }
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

// Catalog search rules mirror Catalog/Normalizer.php, including ASCII-only case folding.
export function normalizeSearch(value) {
  const aliases = {
    'اپل': 'apple',
    'سامسونگ': 'samsung',
    'گلکسی': 'galaxy',
    'شیائومی': 'xiaomi',
    'شیایومی': 'xiaomi',
    'شیاومی': 'xiaomi',
    'ردمی': 'redmi',
    'پوکو': 'poco',
    'هانر': 'honor',
    'هواوی': 'huawei',
    'هواووی': 'huawei',
    'موتورولا': 'motorola',
    'واتچ': 'watch',
    'واچ': 'watch',
    'بادز': 'buds',
    'پرو': 'pro',
    'مکس': 'max',
    'اولترا': 'ultra',
    'پلاس': 'plus',
    'مینی': 'mini',
    'لایت': 'lite',
    'نوت': 'note',
    'ایر': 'air',
  };
  const letters = { ي: 'ی', ى: 'ی', ك: 'ک', آ: 'ا' };
  return value.replace(/[A-Z]/g, ch => ch.toLowerCase())
    .replace(/[۰-۹٠-٩]/g, ch => String(ch.charCodeAt(0) & 15))
    .replace(/[يىكآ]/g, ch => letters[ch])
    .replace(/[\u064b-\u065fـ]/gu, '')
    .replace(/[^\p{L}\p{N}]+/gu, ' ')
    .replace(/ای *فون|i +phone/g, ' iphone ')
    .replace(/مک *بوک|mac +book/g, ' macbook ')
    .replace(/ایر *پاد|air *pods?/g, ' airpod ')
    .replace(/پاور *بانک|power +bank/g, ' powerbank ')
    .replace(/هندز *فری|هدفون|headphones?/g, ' headphone ')
    .replace(/ساعت *هوشمند|smart *watch/g, 'watch')
    .replace(/(?<!\p{L})انر(?!\p{L})/gu, 'honor')
    .replace(new RegExp(Object.keys(aliases).join('|'), 'gu'), word => aliases[word])
    .replace(/(?<!\p{L})(?:ای|ا) *(?=\p{Nd})/gu, 'a')
    .replace(/(?<!\p{L})اس *(?=\p{Nd})/gu, 's')
    .replace(/(?<!\p{L})ایکس *(?=\p{Nd})/gu, 'x')
    .replace(/(?<=\p{L})(?=\p{Nd})|(?<=\p{Nd})(?=\p{L})/gu, ' ')
    .replace(/\s+/g, ' ').trim();
}

for (const faq of document.querySelectorAll('[data-faq]')) {
  const normalize = text => text.toLowerCase().replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/[\s\u200c]/g,'');
  faq.querySelector('input').addEventListener('input', event => {
    const query = normalize(event.target.value);
    const catalogQuery = normalizeSearch(event.target.value);
    for (const item of faq.querySelectorAll('details')) item.hidden = !normalize(item.textContent).includes(query) &&
      !(catalogQuery && normalizeSearch(item.textContent).includes(catalogQuery));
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
