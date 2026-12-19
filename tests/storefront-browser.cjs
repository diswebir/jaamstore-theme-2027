const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {pathToFileURL} = require('node:url');
const {chromium} = require('playwright-core');
const root = path.resolve(__dirname,'../wp-content/themes/jaamstore');
const markup = fs.readFileSync(0,'utf8');
const styles = ['base.bundle','storefront.min','shop.min','content.min','classic.bundle'];
const html = `<!doctype html><html dir="rtl" lang="fa"><meta charset="utf-8">${styles.map(s=>`<link rel="stylesheet" href="/assets/css/${s}.css">`).join('')}<body>${markup}${['ui','store','sliders'].map(s=>`<script src="/assets/js/${s}.js"></script>`).join('')}</body></html>`;
(async()=>{
 const {default:bin}=await import(pathToFileURL(require.resolve('@sparticuz/chromium')).href);
 const browser=await chromium.launch({executablePath:await bin.executablePath(),args:bin.args,headless:true});
 try {
  const page=await browser.newPage({reducedMotion:'reduce'});
  const errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  page.setDefaultTimeout(3500);
  await page.route('**/*',route=>{
    const url=new URL(route.request().url());
    if(url.pathname==='/') return route.fulfill({body:html,contentType:'text/html; charset=utf-8'});
    const file=path.join(root,url.pathname);
    if(file.startsWith(root+'/assets/') && fs.existsSync(file))return route.fulfill({path:file});
    return route.fulfill({status:404,body:''});
  });
  await page.goto('https://example.test/');
  await page.evaluate(()=>document.fonts.ready);
  for (const width of [360,768,959,960,1024,1440]) {
    await page.setViewportSize({width,height:900});
    await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(()=>resolve()))));
    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),`overflow ${width}`);
    await page.locator('[data-slider]').press('ArrowLeft');
    assert(await page.locator('[data-slide]').nth(1).isVisible());
    await page.locator('[data-dot="0"]').click();
    assert(await page.locator('[data-slide]').first().isVisible());
    console.log(`Chromium ${width}px: home layout + slider OK`);
  }
  const rail=page.locator('.product-rail');
  await page.locator('[data-rail-step="1"]').click();
  assert(await rail.evaluate(n=>n.scrollLeft<0),'RTL rail');
  for(let i=0;i<5;i++) await page.locator('.product-card .compare-action').nth(i).click();
  assert.equal(await page.locator('.product-card .compare-action[aria-pressed=true]').count(),4);
  await page.locator('.product-card .favorite-action').nth(2).click();
  await page.reload();
  assert.equal(await page.locator('.favorite-action[aria-pressed=true]').count(),2);
  const min=page.locator('[name=min]'),max=page.locator('[name=max]');
  await min.fill('۱۲۳۴۵۶'); await max.fill('100');
  assert.equal(await min.inputValue(),'۱۲۳٬۴۵۶');
  assert.equal(await max.evaluate(e=>e.checkValidity()),false);
  await max.fill('۱۲۳۴۵۷'); assert.equal(await max.evaluate(e=>e.checkValidity()),true);
  await page.locator('[data-thumb]').nth(1).click();
  await page.locator('.detail-zoom').click();
  assert(await page.locator('dialog[open] [data-hero-image]').evaluate(img=>img.src.endsWith('phones.webp')));
  await page.keyboard.press('Escape');
  await page.locator('[data-spec=about]').click();
  assert(await page.locator('.about-product').isVisible());
  assert(await page.locator('.specs-group').isHidden());
  assert.deepEqual(errors,[]);
  console.log('Chromium: RTL rail, local state, comparison limit, price range, zoom and tabs OK.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
