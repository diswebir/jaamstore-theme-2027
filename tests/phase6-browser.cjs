const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {pathToFileURL} = require('node:url');
const {chromium} = require('playwright-core');
const root = path.resolve(__dirname,'../wp-content/themes/jaamstore');
const markup = fs.readFileSync(0,'utf8');
const icons = JSON.parse(fs.readFileSync(path.join(root,'inc/UI/icons.json'),'utf8'));
const styles = ['base.bundle','storefront.min','shop.min','content.min','compare.min','orders.min','classic.bundle'];
// phase6.php tags every rendered fragment with `<!-- section:name -->`.
const parts = markup.split(/<!-- section:([a-z]+) -->/);
const sections = {};
for (let i=1;i<parts.length;i+=2) sections[parts[i]]=parts[i+1];
const trayRoutes = new Set(['home','compare','wishlist']);
const paths = {'/':'home','/compare':'compare','/wishlist':'wishlist','/my-account':'account','/cart':'cart','/checkout':'checkout','/tracing':'tracing'};
const page = name => `<!doctype html><html dir="rtl" lang="fa"><meta charset="utf-8">${styles.map(s=>`<link rel="stylesheet" href="/assets/css/${s}.css">`).join('')}
<script>window.JaamRest={url:'https://example.test/wp-json/jaamstore/v1',nonce:'test-nonce',mode:'request',cart:'/cart',checkout:'/checkout',tracing:'/tracing',compare:'/compare',wishlist:'/wishlist',account:'/my-account',shop:'/shop'};window.JaamIcons=${JSON.stringify({bodies:icons})};window.JaamShop={cart:'/cart'};</script>
<body>${sections[name]}${trayRoutes.has(name)?sections.tray:''}${sections.toast}${['ui','store','compare','orders'].map(s=>`<script src="/assets/js/${s}.js"></script>`).join('')}</body></html>`;

const product = (id, extra) => ({
 id, name:`گوشی مدل ${id}`, url:`/item/${id}`, image:'/assets/images/store/air.webp',
 fallback:'/assets/images/fallbacks/category-tech.png', caption:'۲۵۶ گیگابایت | رم ۸',
 price:12340000+id*1000, price_toman:12340000+id*1000, regular_toman:null,
 canOrder:true, inStock:true, status:'قابل خرید', brand:'سامسونگ', colors:[], type:'simple',
 specs:{'رم':'۸ گیگابایت','حافظه داخلی':'۲۵۶ گیگابایت','صفحه نمایش':'۶٫۲ اینچ','باتری':'۴۰۰۰ میلی‌آمپرساعت'},
 groups:[{name:'صفحه نمایش',keys:['صفحه نمایش','رم']},{name:'باطری',keys:['باتری']}],
 ...extra,
});
const fixture = {
 1: product(1),
 2: product(2,{name:'گوشی مدل ۲', price:13990000, price_toman:13990000, specs:{'رم':'۱۲ گیگابایت','حافظه داخلی':'۲۵۶ گیگابایت','صفحه نمایش':'۶٫۷ اینچ','باتری':'۵۰۰۰ میلی‌آمپرساعت'}}),
 3: product(3,{name:'گوشی مدل ۳', canOrder:false, status:'استعلام قیمت', price:0, price_toman:0}),
};
// The picker's search returns the compare-selected items too (they are in the
// real catalog), so they show up disabled on the first page.
const catalog = [fixture[1], fixture[2], ...Array.from({length:20},(_,i)=>product(11+i,{name:`نتیجه جستجو ${i+1}`}))];
const seed = () => ({favorites:[fixture[1]], compare:[fixture[1],fixture[2]], cart:[{...fixture[1],quantity:2}]});
let serverState = seed();
let posted = [];
let orders = [];

(async()=>{
 const {default:bin}=await import(pathToFileURL(require.resolve('@sparticuz/chromium')).href);
 const browser=await chromium.launch({executablePath:await bin.executablePath(),args:bin.args,headless:true});
 try {
  const context=await browser.newContext({reducedMotion:'reduce'});
  await context.grantPermissions(['clipboard-read','clipboard-write'],{origin:'https://example.test'});
  const p=await context.newPage();
  const errors=[];
  p.on('pageerror',e=>errors.push(e.message));
  p.setDefaultTimeout(5000);
  const json=(route,data,status=200)=>route.fulfill({status,contentType:'application/json; charset=utf-8',body:JSON.stringify(data)});
  const rebuild=(body)=>{
   const ids=list=>(Array.isArray(list)?list:[]).map(x=>Number(x)).filter(id=>fixture[id]);
   serverState={
    favorites:ids(body.favorites).map(id=>fixture[id]),
    compare:ids(body.compare).map(id=>fixture[id]),
    cart:(Array.isArray(body.cart)?body.cart:[]).filter(x=>fixture[Number(x.id)]).map(x=>({...fixture[Number(x.id)],quantity:Math.max(1,Math.min(20,Number(x.quantity)||1))})),
   };
  };
  // Playwright matches routes in reverse registration order: the catch-all
  // goes first so the REST mock (registered after) always wins.
  await p.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(paths[url.pathname])return route.fulfill({body:page(paths[url.pathname]),contentType:'text/html; charset=utf-8'});
   const file=path.join(root,url.pathname);
   if(file.startsWith(root+'/assets/')&&fs.existsSync(file))return route.fulfill({path:file});
   return route.fulfill({status:404,body:''});
  });
  await p.route('**/wp-json/jaamstore/v1/**',route=>{
   const url=new URL(route.request().url());
   const path=url.pathname.split('/wp-json/jaamstore/v1/')[1]||'';
   const method=route.request().method();
   if(path==='state'&&method==='GET')return json(route,serverState);
   if(path==='state'&&method==='POST'){
    const body=JSON.parse(route.request().postData()||'{}');
    posted.push(body);rebuild(body);
    return json(route,{ok:true,...serverState});
   }
   if(path==='catalog'){
    const page=Number(url.searchParams.get('page')||1);
    return json(route,{items:catalog.slice((page-1)*20,page*20),total:45,pages:3,page,per_page:20});
   }
   if(path==='orders'&&method==='POST'){
    const body=JSON.parse(route.request().postData()||'{}');
    orders.push(body);
    if(!body.items||!body.items.length)return json(route,{message:'سبد خرید شما خالی است.'},400);
    return json(route,{code:'JM1234567AB',id:77});
   }
   if(path==='orders'&&method==='GET'){
    const code=url.searchParams.get('code')||'';
    const phone=url.searchParams.get('phone')||'';
    if(code==='JM1234567AB'&&phone==='09121234567')
     return json(route,{code,status:'jaam-pending',label:'در انتظار تماس و تأیید',created:Math.floor(Date.now()/1000)-86400,total_toman:12340000});
    return json(route,{message:'سفارشی با این مشخصات پیدا نشد.'},404);
   }
   return json(route,{message:'درخواست نامعتبر است.'},400);
  });
  const goto=async name=>{await p.goto('https://example.test/'+(name==='home'?'':name));await p.evaluate(()=>document.fonts.ready);};

  // ---- header badges and the compare tray ----
  await goto('home');
  await p.waitForFunction(()=>document.querySelector('[data-count="favorites"]')?.textContent==='۱');
  assert.equal(await p.locator('.header-actions [data-count="cart"]').textContent(),'۲');
  assert.equal(await p.locator('[data-count="favorites"]').evaluate(e=>e.hidden),false);
  const tray=p.locator('[data-tray]');
  await tray.waitFor();
  assert.match(await p.locator('[data-tray-count]').textContent(),/۲/);
  assert.equal(await p.locator('[data-tray-products] > div').count(),2);
  await p.locator('[data-tray-fold]').click();
  assert(await tray.isHidden());
  assert(await p.locator('[data-tray-mini]').isVisible());
  assert.match(await p.locator('[data-tray-mini]').textContent(),/مقایسه \(۲\)/);
  await p.locator('[data-tray-mini]').click();
  assert(await tray.isVisible());
  console.log('Chromium: header badges, tray count, fold and restore OK.');

  // ---- wishlist grid follows the session ----
  serverState=seed();
  await goto('wishlist');
  await p.waitForFunction(()=>document.querySelector('[data-wishlist-count]')?.textContent==='۱ محصول');
  assert.equal(await p.locator('[data-wishlist-grid] .product-card').count(),1);
  await p.locator('[data-wishlist-grid] .favorite-action').click();
  await p.waitForFunction(()=>document.querySelector('[data-wishlist-grid]')?.hidden===true);
  assert(await p.locator('[data-wishlist-empty]').isVisible());
  await p.locator('[data-wishlist-rail] .favorite-action').first().click();
  await p.waitForFunction(()=>document.querySelector('[data-wishlist-grid]')?.hidden===false);
  assert.equal(await p.locator('[data-wishlist-grid] .product-card').count(),1);
  assert.equal(await p.locator('[data-wishlist-count]').textContent(),'۱ محصول');
  await p.waitForTimeout(400); // 180ms debounced POST
  assert.equal(posted.at(-1).favorites.length,1);
  console.log('Chromium: wishlist grid add, remove and empty state OK.');

  // ---- compare board, controls and picker ----
  serverState=seed();
  await goto('compare');
  await p.waitForSelector('.compare-intro');
  assert.match(await p.locator('.compare-intro .comparison-key strong').textContent(),/مقایسه ۲ محصول/);
  assert(await p.locator('.compare-group').count()>=3);
  assert.equal(await p.locator('.compare-value small:has-text("کمترین قیمت")').count(),1);
  const rows=p.locator('.compare-spec');
  const before=await rows.count();
  await p.locator('[data-diff-switch]').check();
  const after=await rows.count();
  assert(after<before,'diff switch hides equal rows');
  await p.locator('[data-diff-switch]').uncheck();
  assert.equal(await rows.count(),before);
  await p.locator('[data-spec-search]').fill('باتری');
  assert.equal(await rows.count(),1);
  await p.locator('[data-spec-search]').fill('');
  assert.equal(await rows.count(),before);
  await p.locator('[data-add-compare]').click();
  await p.locator('[data-picker-search]').fill('s24');
  await p.waitForSelector('[data-pick]');
  assert.equal(await p.locator('[data-pick]').count(),20);
  assert.equal(await p.locator('[data-pick]:disabled').count(),2);
  assert(await p.locator('[data-picker-pages]').isVisible());
  assert.match(await p.locator('[data-picker-page]').textContent(),/۱ از ۳/);
  await p.locator('[data-picker-next]').click();
  await p.waitForFunction(()=>document.querySelector('[data-picker-page]')?.textContent.includes('۲ از ۳'));
  await p.locator('[data-pick]:not(:disabled)').first().click();
  await p.waitForFunction(()=>document.querySelector('[data-tray-count]')?.textContent==='۳');
  assert.match(await p.locator('.compare-intro .comparison-key strong').textContent(),/مقایسه ۳ محصول/);
  await p.locator('.compare-product .icon-button').first().click();
  await p.waitForFunction(()=>document.querySelector('[data-tray-count]')?.textContent==='۲');
  await p.locator('[data-compare-clear]').click();
  await p.waitForSelector('.compare-start');
  assert.equal(await p.locator('[data-tray]').evaluate(e=>e.hidden),true);
  console.log('Chromium: compare board, diff switch, spec search, picker and pagination OK.');

  // ---- cart quantity, totals and empty state ----
  serverState=seed();
  await goto('cart');
  await p.waitForFunction(()=>document.querySelector('[data-summary-count]')?.textContent==='۲ عدد');
  assert.equal(await p.locator('[data-cart-item]').count(),1);
  await p.locator('[data-qty="1"]').click();
  await p.waitForFunction(()=>document.querySelector('[data-summary-count]')?.textContent==='۳ عدد');
  // 3 × 12,341,000 (fixture price of product 1)
  assert.match(await p.locator('[data-summary-total]').textContent(),/۳۷٬۰۲۳٬۰۰۰/);
  assert.equal(await p.locator('[data-qty-value]').textContent(),'۳');
  for(let i=0;i<30&&!await p.locator('[data-qty="1"]').isDisabled();i++)await p.locator('[data-qty="1"]').click();
  assert(await p.locator('[data-qty="1"]').isDisabled(),'plus stops at 20');
  assert.equal(await p.locator('[data-qty-value]').textContent(),'۲۰');
  for(let i=0;i<30&&!await p.locator('[data-qty="-1"]').isDisabled();i++)await p.locator('[data-qty="-1"]').click();
  assert(await p.locator('[data-qty="-1"]').isDisabled(),'minus stops at 1');
  await p.locator('[data-cart-remove]').click();
  await p.waitForSelector('.cart-items ~ .empty-state, .order-layout .empty-state');
  assert.match(await p.locator('.order-layout .empty-state h2').textContent(),/خالی است/);
  console.log('Chromium: cart quantity bounds, live totals and empty state OK.');

  // ---- checkout validation, submit and copy ----
  serverState=seed();
  await goto('checkout');
  await p.locator('[data-order-submit]').click();
  await p.waitForSelector('[data-form-error]:not([hidden])');
  assert.match(await p.locator('[data-form-error]').textContent(),/نام و نام خانوادگی/);
  assert.equal(await p.evaluate(()=>document.activeElement?.getAttribute('name')),'name');
  await p.locator('[name=name]').fill('علی رضایی');
  await p.locator('[name=phone]').fill('۰۹۱۲۱۲۳۴۵۶۷');
  await p.locator('[name=address]').fill('اصفهان، خیابان اصلی، پلاک ۱۲');
  await p.locator('[data-order-submit]').click();
  await p.waitForSelector('[data-success]');
  assert.match(await p.locator('[data-success] .code-box strong').textContent(),/^JM1234567AB$/);
  const last=orders.at(-1);
  assert.equal(last.phone,'09121234567');
  assert.deepEqual(last.items,[{id:1,quantity:2}]);
  await p.locator('[data-copy]').click();
  assert.equal(await p.evaluate(()=>navigator.clipboard.readText()),'JM1234567AB');
  console.log('Chromium: checkout validation, request order and code copy OK.');

  // ---- tracing lookup ----
  await goto('tracing');
  await p.locator('[name=phone]').fill('09121234567');
  await p.locator('[data-trace-submit]').click();
  await p.waitForSelector('[data-trace-result]:not([hidden])');
  assert.match(await p.locator('[data-trace-result] strong').textContent(),/در انتظار تماس و تأیید/);
  const result=await p.locator('[data-trace-result]').textContent();
  assert(result.includes('JM1234567AB')&&result.includes('تومان')&&/۱۴/.test(result),'code, jalali date and amount');
  await p.locator('[name=phone]').fill('09121234568');
  await p.locator('[data-trace-submit]').click();
  await p.waitForSelector('[data-form-error]:not([hidden])');
  assert.match(await p.locator('[data-form-error]').textContent(),/پیدا نشد/);
  console.log('Chromium: tracing lookup, Persian date and mismatch error OK.');

  // ---- account quick cards ----
  serverState=seed();
  await goto('my-account');
  await p.waitForFunction(()=>document.querySelector('[data-detail="favorites"]')?.textContent==='۱ محصول');
  assert.equal(await p.locator('.account-cards a').count(),4);
  assert.match(await p.locator('[data-detail="cart"]').textContent(),/۲ کالا/);
  console.log('Chromium: account cards counts OK.');

  // ---- overflow sweep ----
  serverState=seed();
  for(const name of ['home','compare','cart']){
   await goto(name);
   for(const width of [360,768,959,960,1024,1440]){
    await p.setViewportSize({width,height:900});
    await p.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(()=>resolve()))));
    assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),`overflow ${name} ${width}`);
   }
   console.log(`Chromium ${name}: layout sweep OK`);
  }
  assert.deepEqual(errors,[]);
  console.log('Chromium: phase 6 state engine, compare and orders OK.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
