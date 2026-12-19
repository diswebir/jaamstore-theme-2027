// Package unmodified Chrome captures in a self-contained offline comparison document.
const fs = require('node:fs');
const path = require('node:path');
const folder = process.env.JAAM_SHOTS;
const image = (file,title,root=folder) => `<figure><figcaption>${title}</figcaption><a href="${file}.jpg"><img alt="${title}" src="data:image/jpeg;base64,${fs.readFileSync(path.join(root,file+'.jpg')).toString('base64')}"></a></figure>`;
fs.copyFileSync(path.join(__dirname,'reference.jpg'),path.join(folder,'reference.jpg'));
const pages = [['home','خانه'],['compare','مقایسه'],['blog','وبلاگ'],['faq','سوالات متداول'],['contact','ارتباط با ما']];
fs.writeFileSync(path.join(folder,'index.html'),`<!doctype html><html dir="rtl" lang="fa"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>ممیزی بصری جم استور</title><style>body{font:16px/2 Tahoma,sans-serif;background:#f4f5f6;color:#18191e;margin:3vw}section{display:grid;grid-template-columns:1fr 1fr;gap:2vw}figure{margin:0}figcaption{font-weight:bold;padding:1em 0}img{width:100%;box-shadow:0 3px 18px #0001} @media(max-width:800px){section{display:block}}</style>
<h1>ممیزی بصری جم استور</h1><p>Chrome • ۱۴۴۰ × ۱۰۰۰ • تمام‌صفحه • وردپرس ۷٫۲ • ووکامرس ۱۱٫۳٫۲</p>
<p>تصویر مرجع از نسخهٔ جداگانهٔ Next.js با داده‌های خودش است. تبلیغ دانلود سورس، داده‌های نمونه، تصاویر محصول و بنرهای تنظیم‌نشده به قالب منتقل نشده‌اند. مقایسهٔ چیدمان است، نه ادعای تطابق پیکسلی.</p>
<section>${image('reference','مرجع Next.js')}${image('home','وردپرس، شش محصول آزمایشی')}</section>
<h2>قبل و بعد از افزودن محصول، بدون تنظیم پنل قالب</h2>
${pages.map(([slug,title])=>`<section>${image('empty-'+slug,title+' · خالی، پیوند ساده')}${image(slug,title+' · شش محصول، پیوند یکتا')}</section>`).join('')}</html>`);
