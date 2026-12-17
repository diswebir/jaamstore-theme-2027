const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {pathToFileURL} = require('node:url');
const {chromium} = require('playwright-core');
const root = path.resolve(__dirname,'../wp-content/themes/jaamstore');
const markup = fs.readFileSync(0,'utf8');
// phase7.php tags every rendered fragment with `<!-- section:name -->`.
const parts = markup.split(/<!-- section:([a-z0-9-]+) -->/);
const sections = {};
for (let i=1;i<parts.length;i+=2) sections[parts[i]]=parts[i+1];
const paths = {'/':'home','/article':'single','/faq':'faq','/notfound':'notfound'};
const styles = ['base.bundle','shop.min','content.min','classic.bundle'];
const page = name => `<!doctype html><html dir="rtl" lang="fa"><meta charset="utf-8">
${styles.map(s=>`<link rel="stylesheet" href="/assets/css/${s}.css">`).join('')}
<body>${sections[name]}<script src="/assets/js/magazine.js"></script></body></html>`;

(async()=>{
 const {default:bin}=await import(pathToFileURL(require.resolve('@sparticuz/chromium')).href);
 const browser=await chromium.launch({executablePath:await bin.executablePath(),args:bin.args,headless:true});
 try {
  const context=await browser.newContext({reducedMotion:'reduce'});
  const p=await context.newPage();
  const errors=[];
  p.on('pageerror',e=>errors.push(e.message));
  p.setDefaultTimeout(5000);
  await p.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(paths[url.pathname])return route.fulfill({body:page(paths[url.pathname]),contentType:'text/html; charset=utf-8'});
   const file=path.join(root,url.pathname);
   if(file.startsWith(root+'/assets/')&&fs.existsSync(file))return route.fulfill({path:file});
   return route.fulfill({status:404,body:''});
  });
  const goto=async name=>{await p.goto('https://example.test/'+(name==='home'?'':name));await p.evaluate(()=>document.fonts.ready);};
  const visibleCards=()=>p.locator('.article-grid .article-card').evaluateAll(els=>els.filter(e=>!e.hidden).length);
  const visibleDetails=()=>p.locator('.faq-list details').evaluateAll(els=>els.filter(e=>!e.hidden).length);

  // ---- reading type size: 15–22px, fa digits, persisted ----
  await goto('article');
  assert.equal(await p.locator('[data-size-value]').textContent(),'۱۷');
  assert.equal(await p.locator('.article-body').evaluate(e=>getComputedStyle(e).fontSize),'17px');
  assert.equal(await p.locator('.toc a').count(),3,'toc links');
  await p.locator('[data-size="up"]').click();
  await p.waitForTimeout(50);
  assert.equal(await p.locator('[data-size-value]').textContent(),'۱۸');
  assert.equal(await p.locator('.article-body').evaluate(e=>getComputedStyle(e).fontSize),'18px');
  while(!(await p.locator('[data-size="up"]').isDisabled())){
   await p.locator('[data-size="up"]').click();
   await p.waitForTimeout(30);
  }
  assert.equal(await p.locator('[data-size-value]').textContent(),'۲۲');
  assert.equal(await p.locator('.article-body').evaluate(e=>getComputedStyle(e).fontSize),'22px');
  while(!(await p.locator('[data-size="down"]').isDisabled())){
   await p.locator('[data-size="down"]').click();
   await p.waitForTimeout(30);
  }
  assert.equal(await p.locator('[data-size-value]').textContent(),'۱۵');
  assert.equal(await p.locator('.article-body').evaluate(e=>getComputedStyle(e).fontSize),'15px');
  assert.equal(await p.evaluate(()=>localStorage.getItem('jaam-article-size')),'15');
  await goto('article');
  assert.equal(await p.locator('[data-size-value]').textContent(),'۱۵','size survives reload');
  console.log('Chromium: type size 15–22 with fa digits and persistence OK.');

  // ---- magazine live search ----
  await goto('home');
  assert.equal(await p.locator('.article-grid').evaluate(e=>getComputedStyle(e).display),'grid','content.css loaded');
  assert.equal(await visibleCards(),8);
  assert(await p.locator('.article-feature').isVisible());
  await p.locator('[data-mag-search]').fill('شماره 3');
  await p.waitForTimeout(50);
  assert.equal(await visibleCards(),1,'only matching card');
  assert(await p.locator('.article-feature').isHidden(),'feature hides while searching');
  assert(await p.locator('[data-mag-pagination]').isHidden(),'pagination hides while searching');
  await p.locator('[data-mag-search]').fill('عبارتی که هیچ‌جا نیست');
  await p.waitForTimeout(50);
  assert(await p.locator('[data-mag-empty]').isVisible(),'empty state on no match');
  assert(await p.locator('[data-mag-grid]').isHidden(),'grid hides on no match');
  await p.locator('[data-mag-reset]').click();
  await p.waitForTimeout(50);
  assert.equal(await visibleCards(),8,'reset restores cards');
  assert(await p.locator('.article-feature').isVisible(),'reset restores feature');
  assert(await p.locator('[data-mag-empty]').isHidden());
  assert(await p.locator('[data-mag-pagination]').isVisible());
  console.log('Chromium: magazine search, feature hide, empty state and reset OK.');

  // ---- FAQ live filter ----
  await goto('faq');
  assert.equal(await visibleDetails(),3);
  assert(await p.locator('[data-faq-search]').isVisible());
  await p.locator('[data-faq-search]').fill('پرداخت');
  await p.waitForTimeout(50);
  assert.equal(await visibleDetails(),1,'one matching question');
  assert(await p.locator('.faq-group').nth(1).isHidden(),'empty group hides');
  await p.locator('[data-faq-search]').fill('چیزی که نیست');
  await p.waitForTimeout(50);
  assert(await p.locator('[data-faq-empty]').isVisible(),'faq empty state');
  assert(await p.locator('.faq-group').first().isHidden(),'all groups hidden');
  await p.locator('[data-faq-search]').fill('');
  await p.waitForTimeout(50);
  assert.equal(await visibleDetails(),3,'clear restores questions');
  assert(await p.locator('.faq-group').nth(1).isVisible());
  console.log('Chromium: FAQ filter, group hide and empty state OK.');

  // ---- overflow sweep ----
  for(const name of ['home','article','faq','notfound']){
   await goto(name);
   for(const width of [360,768,959,960,1024,1440]){
    await p.setViewportSize({width,height:900});
    await p.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(()=>resolve()))));
    assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),`overflow ${name} ${width}`);
   }
   console.log(`Chromium ${name}: layout sweep OK`);
  }
  assert.deepEqual(errors,[]);
  console.log('Chromium: phase 7 magazine and service templates OK.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
