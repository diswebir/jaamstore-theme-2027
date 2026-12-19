// Run against the disposable WP site before any settings fixture is imported.
const {chromium} = require('playwright-core');
const assert = require('node:assert/strict');
const path = require('node:path');
(async () => {
  const browser = await chromium.launch({channel:'chrome',args:['--no-sandbox']});
  try {
    const page = await browser.newPage({viewport:{width:1440,height:1000}});
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    page.on('console', m => { if (m.type()==='error') errors.push(m.text()); });
    const clean = process.argv.includes('--empty');
    for (const [name,slug,selector] of [
      ['home','','.home-wrap'], ['compare','مقایسه','#picker'], ['blog','وبلاگ','#journal-results'],
      ['faq','سوالات-متداول','.service-page'], ['contact','ارتباط-با-ما','.service-page'],
    ]) {
      const res = await page.goto(`http://127.0.0.1:8898/${slug ? encodeURIComponent(slug)+'/' : ''}`, {waitUntil:'networkidle'});
      assert.equal(res.status(),200,name);
      assert.equal(res.request().redirectedFrom(),null,name);
      assert.ok(await page.locator(selector).count(),name);
      assert.ok(await page.locator('header .brand :is(img,svg)').first().isVisible(),'logo');
      assert.ok(await page.locator('header .desktop-nav a').count() >= 3,'menu');
      assert.ok(await page.locator('header form[role=search] input').isVisible(),'search');
      if (name==='home' && !clean) assert.ok(await page.locator('.quick-categories .category-orb:not(.all-cats)').count()>=4,'categories');
      await page.evaluate(async () => {
        await document.fonts.ready;
        await Promise.all([...document.images].map(img => {img.loading='eager';return img.decode().catch(()=>{});}));
      });
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0,name);
      await page.screenshot({path:path.join(process.env.JAAM_SHOTS,(clean?'empty-':'')+name+'.jpg'),quality:88,fullPage:true});
      console.log(name, res.status(), await page.title(), 'overflow=0');
    }
    assert.deepEqual(errors,[]);
    console.log(`::notice::Chrome ${clean?'empty/plain':'six products/pretty'}: 5 direct HTTP 200, zero JS/console errors, no horizontal overflow`);
  } finally { await browser.close(); }
})().catch(e=>{ console.error(e); console.error(`::error::Browser: ${e.message.replaceAll("\n"," ").slice(0,450)}`); process.exitCode=1; });
