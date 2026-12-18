const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {pathToFileURL} = require('node:url');
const {chromium} = require('playwright-core');
const root = path.resolve(__dirname,'../wp-content/themes/jaamstore');
const markup = fs.readFileSync(0,'utf8');
// phase4.php tags every rendered fragment with `<!-- section:name -->`.
const parts = markup.split(/<!-- section:([a-z0-9-]+) -->/);
const sections = {};
for (let i=1;i<parts.length;i+=2) sections[parts[i]]=parts[i+1];

const icons = JSON.parse(fs.readFileSync(path.join(root,'inc/UI/icons.json'),'utf8'));
const bodies = { 'chevron-left': icons['chevron-left'], 'arrow-left': icons['arrow-left'] };
const styles = ['base.bundle','classic.bundle'];
const shell = body => `<!doctype html><html dir="rtl" lang="fa"><meta charset="utf-8">
${styles.map(s=>`<link rel="stylesheet" href="/assets/css/${s}.css">`).join('\n')}
${body}</html>`;
const page = () => shell(`<body>${sections.header}<main class="wrap inner-page" style="min-height:70vh"></main>${sections.footer}
<script>window.JaamIcons=${JSON.stringify({bodies})};window.JaamRest={url:'/wp-json/jaamstore/v1'};window.JaamImages={fallback:'/assets/images/fallbacks/category-tech.png'};</script>
<script src="/assets/js/ui.js"></script>
<script src="/assets/js/navigation.js"></script>
</body>`);
const bottomHome = () => shell(`<body>${sections['bottom-home']}</body>`);

const catalog = {
  items: [
    {id:1,name:'آیفون ۱۷ پرو',url:'/p/shop/iphone-17',image:'/assets/images/fallbacks/category-tech.png',caption:'۲۵۶ گیگابایت  |  رم ۸ گیگابایت',price_toman:25999000,canOrder:true,inStock:true,brand:'اپل'},
    {id:2,name:'گلکسی A56',url:'/p/shop/a56',image:'/assets/images/fallbacks/category-tech.png',caption:'۱۲۸ گیگابایت',price_toman:18490000,canOrder:false,inStock:true,brand:'سامسونگ'},
  ],
  total: 6, pages: 1, page: 1, per_page: 6,
  categories: [{name:'گوشی موبایل',url:'/p/categories/mobile'}],
};

(async()=>{
 const {default:bin}=await import(pathToFileURL(require.resolve('@sparticuz/chromium')).href);
 const browser=await chromium.launch({executablePath:await bin.executablePath(),args:bin.args,headless:true});
 const errors=[];
 const wire = async p => {
  p.on('pageerror',e=>errors.push(e.message));
  p.setDefaultTimeout(5000);
  await p.route('**/*', route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/wp-json/jaamstore/v1/catalog'){
    const q=url.searchParams.get('q')||'';
    if(q.includes('خطا')) return route.fulfill({status:500,body:'boom'});
    if(q.includes('ندارد')) return route.fulfill({json:{items:[],total:0,pages:0,page:1,per_page:6,categories:[]}});
    return route.fulfill({json:catalog});
   }
   if(url.pathname==='/p/shop') return route.fulfill({body:'shop page',contentType:'text/html; charset=utf-8'});
   if(url.pathname==='/bottom-home') return route.fulfill({body:bottomHome(),contentType:'text/html; charset=utf-8'});
   if(url.pathname==='/') return route.fulfill({body:page(),contentType:'text/html; charset=utf-8'});
   const file=path.join(root,url.pathname);
   if(file.startsWith(root+'/assets/')&&fs.existsSync(file)) return route.fulfill({path:file});
   return route.fulfill({status:404,body:''});
  });
 };
 const open = async (context, url) => {
  const p = await context.newPage();
  await wire(p);
  await p.goto(url);
  await p.evaluate(()=>document.fonts.ready);
  return p;
 };
 try {
  // ================= desktop: search + mega + footer =================
  const context=await browser.newContext({viewport:{width:1280,height:900},reducedMotion:'reduce'});
  const p=await open(context,'https://example.test/');
  const hidden=sel=>p.locator(sel).evaluate(el=>el.hidden);

  // ---- search: focus opens, states swap ----
  const input=p.locator('[data-search-input]');
  await input.click();
  assert.equal(await p.locator('[data-search-bar]').evaluate(el=>el.classList.contains('is-open')) ,true,'is-open on focus');
  assert.equal(await hidden('[data-search-panel]'),false,'panel opens');
  assert.equal(await input.getAttribute('aria-expanded'),'true','aria-expanded true');
  assert.equal(await hidden('[data-search-slash]'),true,'slash hidden when open');
  assert.equal(await hidden('[data-search-clear]'),false,'clear shown when open');
  await p.keyboard.press('Escape');
  assert.equal(await hidden('[data-search-panel]'),true,'escape closes empty search');

  // ---- "/" shortcut ----
  await p.locator('main').click();
  await p.keyboard.press('/');
  assert.equal(await p.evaluate(()=>document.activeElement.matches('[data-search-input]')) ,true,'slash focuses input');
  assert.equal(await hidden('[data-search-panel]'),false,'slash opens panel');

  // ---- live lookup (180ms debounce) ----
  await input.type('آیفون');
  await p.waitForSelector('[data-search-items] .lookup-item',{state:'visible'});
  assert.equal(await p.locator('[data-search-items] .lookup-item').count(),2,'lookup items rendered');
  assert.equal(await p.locator('[data-search-items] .lookup-item b').first().textContent(),'آیفون ۱۷ پرو','item title');
  const price=await p.locator('[data-search-items] .lookup-item .lookup-price').first().textContent();
  assert.match(price,/تومان$/,'item price with unit');
  assert.match(price,/[۰-۹]/,'persian digits in price');
  assert.equal(await p.locator('[data-search-results] [data-search-cats] a').count(),1,'category pill from the catalog');
  assert.equal(await p.locator('[data-search-results] [data-search-cats] a').first().getAttribute('href'),'/p/categories/mobile','category pill link');
  assert.equal(await hidden('[data-search-loading]'),true,'loading hidden after resolve');
  assert.equal(await hidden('[data-search-all]'),false,'results-all revealed');
  assert.match(await p.locator('[data-search-all]').textContent(),/\(۶\)/,'total in persian digits');

  // ---- arrow keys walk the visible links ----
  await input.press('ArrowDown');
  assert.equal(await p.evaluate(()=>document.activeElement.closest('[data-search-panel]')!==null),true,'arrowdown enters the panel');
  await input.press('ArrowDown');
  await input.press('ArrowUp');

  // ---- empty + error states ----
  await input.fill('ندارد');
  await p.waitForSelector('[data-search-none]:not([hidden])');
  await input.fill('خطا');
  await p.waitForSelector('[data-search-retry]:not([hidden])');

  // ---- escape clears, second escape closes ----
  await input.fill('آیفون');
  await p.waitForSelector('[data-search-items] .lookup-item',{state:'visible'});
  await input.press('Escape');
  assert.equal(await input.inputValue(),'','escape clears the query');
  assert.equal(await hidden('[data-search-empty]'),false,'suggestions return after clear');
  await input.press('Escape');
  assert.equal(await hidden('[data-search-panel]'),true,'second escape closes');

  // ---- outside click closes ----
  await input.click();
  assert.equal(await hidden('[data-search-panel]'),false,'reopened');
  await p.locator('main').click();
  assert.equal(await hidden('[data-search-panel]'),true,'outside click closes');

  // ---- submit goes to the shop lookup ----
  await input.fill('آیفون');
  await Promise.all([
    p.waitForURL(/\/p\/shop\?q=/),
    p.locator('[data-search-submit]').click(),
  ]);
  await p.goto('https://example.test/');
  await p.evaluate(()=>document.fonts.ready);

  // ---- mega: hover intent, rail, lock, keyboard, scroll ----
  const all=p.locator('[data-mega-trigger="all"]');
  await all.hover();
  await p.waitForTimeout(260);
  assert.equal(await hidden('[data-mega-container]'),false,'mega opens after 165ms hover');
  assert.equal(await hidden('[data-mega-shade]'),false,'shade follows');
  assert.equal(await all.getAttribute('aria-expanded'),'true','trigger expanded');
  assert.equal(await hidden('[data-mega-section="phones"]'),false,'default section visible');
  assert.equal(await hidden('[data-mega-section="gear"]'),true,'other sections hidden');
  await p.locator('[data-mega-trigger="gear"]').hover();
  await p.waitForTimeout(230);
  assert.equal(await hidden('[data-mega-section="gear"]'),false,'115ms hover switches section');
  assert.equal(await hidden('[data-mega-section="phones"]'),true,'previous section hidden');
  await p.locator('[data-mega-rail-trigger="used"]').click();
  assert.equal(await hidden('[data-mega-section="used"]'),false,'rail click switches section');
  assert.equal(await p.locator('[data-mega-rail-trigger="used"]').evaluate(el=>el.classList.contains('chosen')) ,true,'rail chosen state');
  // locked: clicking the open trigger closes it
  await p.locator('[data-mega-trigger="gear"]').click();
  assert.equal(await hidden('[data-mega-container]'),true,'locked click toggles closed');
  // pin open, Escape closes and restores focus
  await all.click();
  assert.equal(await hidden('[data-mega-container]'),false,'click opens pinned');
  await p.keyboard.press('Escape');
  assert.equal(await hidden('[data-mega-container]'),true,'escape closes');
  assert.equal(await p.evaluate(()=>document.activeElement.matches('[data-mega-trigger="all"]')) ,true,'focus returns to trigger');
  // scroll past the bar closes it
  await all.click();
  await p.evaluate(()=>window.scrollTo(0,700));
  await p.waitForTimeout(120);
  assert.equal(await hidden('[data-mega-container]'),true,'scroll closes the mega');
  await p.evaluate(()=>window.scrollTo(0,0));
  // ArrowDown opens and focuses the chosen rail entry
  await all.focus();
  await p.keyboard.press('ArrowDown');
  await p.waitForTimeout(60);
  assert.equal(await hidden('[data-mega-container]'),false,'keyboard opens the mega');
  assert.equal(await p.evaluate(()=>document.activeElement.matches('.mega-rail .chosen')) ,true,'chosen rail focused');
  await p.keyboard.press('Escape');

  // ---- footer + back to top ----
  assert.equal(await p.locator('.footer-grid > div').count(),4,'four footer columns');
  await p.evaluate(()=>window.scrollTo(0,document.body.scrollHeight));
  await p.locator('[data-back-top]').click();
  await p.waitForFunction(()=>window.scrollY<10,null,{timeout:4000});
  assert.ok(true,'back to top scrolls up');

  // ================= mobile: drawer + bottom bar =================
  const mobile=await browser.newContext({viewport:{width:390,height:844},reducedMotion:'reduce'});
  const mp=await open(mobile,'https://example.test/');
  const mhidden=sel=>mp.locator(sel).evaluate(el=>el.hidden);
  assert.equal(await mp.locator('.mobile-bottom').isVisible(),true,'bottom bar visible on mobile');
  assert.equal(await mp.locator('.mobile-menu-button').isVisible(),true,'hamburger visible on mobile');
  await mp.locator('.mobile-menu-button').click();
  assert.equal(await mp.locator('#jaam-drawer').evaluate(d=>d.open),true,'drawer opens');
  assert.equal(await mp.locator('[data-drawer-child]').evaluateAll(els=>els.every(el=>el.hidden)),true,'accordions reset on open');
  await mp.locator('[data-drawer-group="phones"]').click();
  assert.equal(await mhidden('[data-drawer-child="phones"]'),false,'accordion expands');
  assert.equal(await mp.locator('[data-drawer-group="phones"]').getAttribute('aria-expanded'),'true','accordion aria');
  await mp.locator('[data-drawer-group="gear"]').click();
  assert.equal(await mhidden('[data-drawer-child="phones"]'),true,'single-open accordion');
  assert.equal(await mhidden('[data-drawer-child="gear"]'),false,'second accordion open');
  await mp.locator('#jaam-drawer [data-close]').click();
  assert.equal(await mp.locator('#jaam-drawer').evaluate(d=>d.open),false,'close button closes');
  await mp.locator('.mobile-bottom [data-drawer-open]').click();
  assert.equal(await mp.locator('#jaam-drawer').evaluate(d=>d.open),true,'bottom tab opens drawer');
  await mp.keyboard.press('Escape');
  assert.equal(await mp.locator('#jaam-drawer').evaluate(d=>d.open),false,'escape closes the dialog');
  assert.equal(await mp.locator('.mobile-bottom a[aria-current="page"]').count(),0,'no current tab by default');

  // aria-current page on the home tab
  const hp=await open(mobile,'https://example.test/bottom-home');
  assert.equal(await hp.locator('.mobile-bottom a[aria-current="page"]').count(),1,'home tab marked current');
  assert.match(await hp.locator('.mobile-bottom a[aria-current="page"]').textContent(),/خانه/,'current tab is home');

  assert.deepEqual(errors,[],'no page errors: '+errors.join(' | '));
  console.log('Phase 4 browser: search combobox, mega menu, drawer and footer behaviors OK.');
 } finally {
  await browser.close();
 }
})().catch(error=>{console.error(error);process.exit(1);});
