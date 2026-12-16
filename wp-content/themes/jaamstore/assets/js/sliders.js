(() => {
  const all = (selector,root=document) => [...root.querySelectorAll(selector)];
  const smooth = () => matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth';
  for (const slider of all('[data-slider]')) {
    const slides = all('[data-slide]',slider), dots = all('[data-dot]',slider);
    let selected = 0, start;
    const show = i => {
      selected = (i+slides.length)%slides.length;
      slides.forEach((slide,n) => slide.hidden = n !== selected);
      dots.forEach((button,n) => button.setAttribute('aria-current', String(n === selected)));
    };
    dots.forEach((button,n) => button.onclick = () => show(n));
    all('[data-step]',slider).forEach(button => button.onclick = () => show(selected+Number(button.dataset.step)));
    slider.addEventListener('keydown',e => {
      if (!['ArrowLeft','ArrowRight'].includes(e.key)) return;
      e.preventDefault(); show(selected+(e.key === 'ArrowLeft' ? 1 : -1));
    });
    slider.addEventListener('touchstart',e => { start=e.touches.length===1 ? e.touches[0] : null; },{passive:true});
    slider.addEventListener('touchend',e => {
      if (!start) return;
      const dx=e.changedTouches[0].clientX-start.clientX, dy=e.changedTouches[0].clientY-start.clientY;
      if (Math.abs(dx)>Math.max(45,Math.abs(dy))) show(selected+(dx>0 ? 1 : -1));
      start=null;
    });
  }
  for (const button of all('[data-rail-step]')) button.onclick = () => {
    const rail=button.closest('.rail-section').querySelector('.product-rail');
    const step=Number(button.dataset.railStep);
    const distance=Math.abs(rail.children[0].offsetLeft-rail.children[1].offsetLeft)*2;
    const max=rail.scrollWidth-rail.clientWidth;
    const current=Math.abs(rail.scrollLeft);
    const next=step>0 && current>=max-2 ? 0 : step<0 && current<2 ? max : current+step*distance;
    rail.scrollTo({left:-Math.min(max,Math.max(0,next)),behavior:smooth()});
  };
  for (const select of all('[data-sort]')) select.onchange=()=>location.assign(select.value);
  const digits = text => text.replace(/[۰-۹٠-٩]/g,c=>c.charCodeAt(0)%16).replace(/\D/g,'').slice(0,15);
  for (const form of all('.filter-form')) {
    const min=form.elements.namedItem('min'), max=form.elements.namedItem('max');
    for (const input of [min,max]) {
      const format=()=>{
        const value=digits(input.value);
        input.value=value ? Number(value).toLocaleString('fa-IR') : '';
        const a=digits(min.value), b=digits(max.value);
        max.setCustomValidity(a && b && Number(a)>Number(b) ? 'حداکثر قیمت باید برابر یا بیشتر از حداقل باشد.' : '');
      };
      input.oninput=format; format();
    }
    form.addEventListener('formdata', e=>{
      for (const name of ['min','max']) {
        const value=digits(e.formData.get(name)||'');
        if (value) e.formData.set(name,value); else e.formData.delete(name);
      }
    });
  }
  for (const visual of all('.detail-visual')) {
    const images=all('[data-hero-image]',visual), thumbs=all('[data-thumb]',visual);
    const display=url=>{
      for (const img of images) { delete img.dataset.jaamReplaced; img.src=url; }
      thumbs.forEach(btn=>btn.setAttribute('aria-pressed',String(btn.dataset.thumb===url)));
    };
    thumbs.forEach(btn=>btn.onclick=()=>display(btn.dataset.thumb));
    const original=images[0]?.getAttribute('src');
    if (window.jQuery && original) window.jQuery(visual.closest('.detail-layout')).find('.variations_form')
      .on('found_variation',(_,v)=>display(v.image?.full_src||original)).on('reset_data',()=>display(original));
  }
  for (const panel of all('.specs-panel:has([data-spec])')) {
    const choose=key=>{
      all('[data-panel]',panel).forEach(node=>node.hidden=node.dataset.panel!==key);
      all('[data-spec]',panel).forEach(btn=>btn.setAttribute('aria-pressed',String(btn.dataset.spec===key)));
    };
    all('[data-spec]',panel).forEach(btn=>btn.onclick=()=>choose(btn.dataset.spec));
    all('[data-spec-link]').forEach(a=>a.onclick=()=>choose('technical'));
    choose('technical');
  }
})();
