(() => {
  const fa = value => String(value).replace(/\d/g, digit => '۰۱۲۳۴۵۶۷۸۹'[digit]);
  const fold = value => String(value).toLowerCase().replace(/[يى]/g, 'ی').replace(/ك/g, 'ک').replace(/\s+/g, ' ').trim();

  // ---------- reading type size (15–22px, remembered per browser) ----------
  const articleBody = document.querySelector('.article-body');
  const sizeLabel = document.querySelector('[data-size-value]');
  if (articleBody && sizeLabel) {
    const clamp = value => Math.max(15, Math.min(22, value));
    let size = 17;
    try {
      size = clamp(parseInt(localStorage.getItem('jaam-article-size') || '17', 10) || 17);
    } catch (error) { size = 17; }
    const paint = () => {
      articleBody.style.fontSize = size + 'px';
      sizeLabel.textContent = fa(size);
      const down = document.querySelector('[data-size="down"]');
      const up = document.querySelector('[data-size="up"]');
      if (down) down.disabled = size <= 15;
      if (up) up.disabled = size >= 22;
      try { localStorage.setItem('jaam-article-size', String(size)); } catch (error) { /* private mode */ }
    };
    document.addEventListener('click', event => {
      const button = event.target.closest('[data-size]');
      if (!button) return;
      size = clamp(size + (button.dataset.size === 'up' ? 1 : -1));
      paint();
    });
    paint();
  }

  // ---------- magazine live search over the rendered cards ----------
  const magazineSearch = document.querySelector('[data-mag-search]');
  if (magazineSearch) {
    const cards = Array.from(document.querySelectorAll('.article-grid .article-card, .article-feature'));
    const grid = document.querySelector('[data-mag-grid]');
    const empty = document.querySelector('[data-mag-empty]');
    const pagination = document.querySelector('[data-mag-pagination]');
    const feature = document.querySelector('.article-feature');
    const filter = () => {
      const query = fold(magazineSearch.value);
      let matches = 0;
      cards.forEach(card => {
        const hit = !query || fold(card.dataset.search || '').includes(query);
        card.hidden = !hit;
        if (hit) matches += 1;
      });
      if (feature) feature.hidden = query !== '';
      if (grid) grid.hidden = query !== '' && matches === 0;
      if (empty) empty.hidden = !(query !== '' && matches === 0);
      if (pagination) pagination.hidden = query !== '';
    };
    magazineSearch.addEventListener('input', filter);
    document.querySelectorAll('[data-mag-reset]').forEach(button => {
      button.addEventListener('click', event => {
        if (magazineSearch.value === '') return;
        event.preventDefault();
        magazineSearch.value = '';
        filter();
        magazineSearch.focus();
      });
    });
    filter();
  }

  // ---------- FAQ live filter (no refresh) ----------
  const faqSearch = document.querySelector('[data-faq-search]');
  if (faqSearch) {
    const groups = Array.from(document.querySelectorAll('.faq-group'));
    const lists = groups.length ? [] : Array.from(document.querySelectorAll('.service-main .faq-list'));
    const empty = document.querySelector('[data-faq-empty]');
    const filter = () => {
      const query = fold(faqSearch.value);
      let matches = 0;
      const consider = details => {
        const hit = !query || fold(details.textContent).includes(query);
        details.hidden = !hit;
        if (hit) matches += 1;
      };
      if (groups.length) {
        groups.forEach(group => {
          Array.from(group.querySelectorAll('details')).forEach(consider);
          const heading = group.querySelector('h2');
          const visible = Array.from(group.querySelectorAll('details')).some(details => !details.hidden);
          group.hidden = !visible;
          if (heading) heading.hidden = !visible;
        });
      } else {
        lists.forEach(list => Array.from(list.querySelectorAll('details')).forEach(consider));
      }
      if (empty) empty.hidden = !(query !== '' && matches === 0);
    };
    faqSearch.addEventListener('input', filter);
    filter();
  }
})();
