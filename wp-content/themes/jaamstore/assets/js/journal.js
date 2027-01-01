const body = document.querySelector('.article-body');
if (body) {
  const key = 'jaam-reading-size';
  let size = 17;
  try {
    size = Number(localStorage.getItem(key)) || size;
  } catch {}
  const buttons = document.querySelectorAll('.type-size [data-delta]');
  function apply(value) {
    size = Math.max(15, Math.min(22, Math.round(value)));
    body.style.fontSize = `${size}px`;
    const b = document.querySelector('.type-size b');
    if (b) b.textContent = size.toLocaleString('fa-IR');
    for (const button of buttons) button.disabled = size === (button.dataset.delta === '1' ? 22 : 15);
  }
  apply(size);
  for (const button of buttons)
    button.onclick = () => {
      apply(size + Number(button.dataset.delta));
      try {
        localStorage.setItem(key, String(size));
      } catch {}
    };
}
const form = document.querySelector('[data-journal]');
if (form) {
  const input = form.elements.article_q;
  const results = document.querySelector('#journal-results');
  let timer, controller;
  function search(delay) {
    clearTimeout(timer);
    controller?.abort();
    controller = new AbortController();
    const { signal } = controller;
    const url = new URL(form.action);
    url.searchParams.delete('paged');
    url.searchParams.delete('journal_page');
    if (input.value.trim()) url.searchParams.set('article_q', input.value.trim());
    results.setAttribute('aria-busy', 'true');
    timer = setTimeout(async () => {
      try {
        const response = await fetch(url, { signal });
        if (!response.ok) throw Error();
        const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
        const next = doc.querySelector('#journal-results');
        if (!next) throw Error();
        if (signal.aborted) return;
        results.replaceChildren(...next.childNodes);
        history.replaceState(null, '', url);
      } catch {
        if (signal.aborted) return;
        const retry = document.createElement('button');
        retry.textContent = 'تلاش دوباره';
        retry.onclick = () => search(0);
        results.replaceChildren(retry);
      } finally {
        if (!signal.aborted) results.removeAttribute('aria-busy');
      }
    }, delay);
  }
  input.oninput = () => search(180);
  form.onsubmit = (event) => {
    event.preventDefault();
    search(0);
  };
}
