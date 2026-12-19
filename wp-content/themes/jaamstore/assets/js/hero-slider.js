/**
 * JS-P5-T05 — hero slider state machine (plan 05/01 §2.3).
 * Timings come only from timings.js (01/02 §4.4 owner); no number is
 * reprinted here. Single goTo(index) path for swipe/keys/buttons/
 * dots/autoplay; last request wins (no animation queue). Autoplay
 * only with >=2 slides; pauses on hover/focus/touch, hidden tab and
 * prefers-reduced-motion (instant switch there). Without JS the
 * server-rendered first slide stays visible.
 */
import { heroDwellMs } from './timings.js?ver=1.0.0+c5f3b1ae';

export function initHeroSlider(root = document) {
  const slider = root.querySelector('[data-hero-slider]');
  if (!slider) return null;
  const slides = [...slider.querySelectorAll('[data-hero-slide]')];
  if (slides.length < 2) return null;
  const dots = [...slider.querySelectorAll('[data-hero-dot]')];
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
  let index = 0;
  let timer = null;
  let paused = false;

  function graphemes(text) {
    return [...new Intl.Segmenter('fa', { granularity: 'grapheme' }).segment(text)].length;
  }
  function schedule() {
    stop();
    if (paused || reduced.matches || document.hidden) return;
    timer = window.setTimeout(() => goTo(index + 1), heroDwellMs(graphemes(slides[index].textContent)));
  }
  function stop() {
    if (timer !== null) window.clearTimeout(timer);
    timer = null;
  }
  function goTo(next) {
    index = ((next % slides.length) + slides.length) % slides.length;
    slides.forEach((slide, i) => {
      const active = i === index;
      slide.classList.toggle('is-active', active);
      slide.toggleAttribute('aria-hidden', !active);
      if (slide.tagName === 'A') slide.tabIndex = active ? 0 : -1;
    });
    dots.forEach((dot, i) => {
      if (i === index) dot.setAttribute('aria-current', 'true');
      else dot.removeAttribute('aria-current');
    });
    slider.dataset.state = reduced.matches ? 'reduced-motion' : paused ? 'paused' : 'idle';
    schedule();
  }

  slider.querySelector('[data-hero-prev]')?.addEventListener('click', () => goTo(index - 1));
  slider.querySelector('[data-hero-next]')?.addEventListener('click', () => goTo(index + 1));
  dots.forEach((dot, i) => dot.addEventListener('click', () => goTo(i)));
  slider.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowLeft') goTo(index + 1);
    if (e.key === 'ArrowRight') goTo(index - 1);
  });
  let startX = null;
  slider.addEventListener('pointerdown', (e) => { startX = e.clientX; pause(true); });
  slider.addEventListener('pointerup', (e) => {
    if (startX !== null && Math.abs(e.clientX - startX) > 40) goTo(index + (e.clientX < startX ? 1 : -1));
    startX = null;
    pause(false);
  });
  function pause(value) {
    paused = value;
    slider.dataset.state = paused ? 'paused' : 'idle';
    if (paused) stop(); else schedule();
  }
  slider.addEventListener('mouseenter', () => pause(true));
  slider.addEventListener('mouseleave', () => pause(false));
  slider.addEventListener('focusin', () => pause(true));
  slider.addEventListener('focusout', () => pause(false));
  document.addEventListener('visibilitychange', () => (document.hidden ? stop() : schedule()));
  reduced.addEventListener?.('change', schedule);
  goTo(0);
  return { goTo, get index() { return index; } };
}

if (typeof document !== 'undefined') {
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => initHeroSlider());
  else initHeroSlider();
}
