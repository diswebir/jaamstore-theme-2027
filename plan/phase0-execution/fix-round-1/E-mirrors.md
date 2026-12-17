# اصلاح دور ۱ — ایجنت E: بستن آینه‌های بیرون‌دامنه A/C/D

تاریخ: ۲۰۲۶-۱۲-۱۷. دامنه: آینه‌های صریح گزارش‌های `A-contracts.md` و `C-ux-seo.md` و
`D-pm-merchant-security.md` (در D آینه بیرون‌دامنه‌ای علامت نخورده بود؛ grep «آینه/بیرون دامنه»
روی هر سه گزارش فقط موارد A و C زیر را داد). فایل‌های قفل ابزار/CI و `plan-consistency.py`
دست نخوردند؛ از `00/06` فقط بخش نقاط شکست §۵ (یک عبارت در خط ۷۵) ویرایش شد. بدون push و بدون کامیت.

## ۱. کد JM فاز ۶ (از A)

- قبل (grep): تنها رخداد متن بازنده `plan/06-phase-6-interactive-state-compare-and-orders/03-wishlist-cart-checkout-and-order-admin.md:74` بود: «حداقل ۸۰ بیت … `JM` + ۱۶ نویسه». رخداد دیگر «۱۶ نویسه» در `:86` نامک وضعیت `wc-jaam-awaiting` است و درست بود، دست نخورد.
- اصلاح `03-wishlist-cart-checkout-and-order-admin.md:74`: دست‌کم **۱۲۸ بیت** آنتروپی از `random_bytes(16)` و `JM` + دقیقاً **۲۶ نویسه** الفبای ۳۲تایی بدون ابهام، با ارجاع حکم حاکم ADR-022 و `00/04 §6`.
- بعد (grep): «۸۰ بیت آنتروپی» و «JM + ۱۶ نویسه» در اسناد فاز ۶ صفر؛ «۱۲۸ بیت / ۲۶ نویسه / `random_bytes(16)`» در `:74` حاضر.

## ۲. شمار نامشخص ماتریس (از C)

- قبل (grep): `plan/phase0-execution/architect-ux.md:16` و `:48` عدد ۸ حالت/سلکتور نامشخص داشتند؛ در `FINAL-REPORT.md` و `plan/gate-records/G0.md` هیچ رخدادی از «نامشخص/V-A16/V-A53/۸ حالت» نبود، پس آن دو فایل دست نخوردند.
- اصلاح `architect-ux.md:16`: شمار نامشخص **صفر**؛ ادعای قدیمی هشت‌حالتی باطل بود (**۷ ردیف** بود، `V-A30` معلوم بود و لنگرش `dialog.modal` است) و سلکتور هر ۷ ردیف نوشته شد (`V-A16` ‏`.pages-links`، `V-A23`/`V-A25` ‏`.daily-list`، `V-A27` تا `V-A29` ‏`.comparison-board`، `V-A53` ‏`.jaam-skeleton` با ADR-UX-1).
- اصلاح `architect-ux.md:48`: مورد باز این برش از «۸ `anchor_selector` نامشخص» به «`anchor_selector` نامشخص صفر است» تغییر کرد؛ بقیه موارد باز همان خط دست نخورد.
- بعد (grep): «۸ حالت» و «۸ `anchor_selector` نامشخص» در هر سه فایل صفر.

## ۳. پل نقاط شکست (از C)

- قبل (grep): فهرست ۸ جفتی (`960/959` تا `651/650`) در `plan/README.md:31` (§۲.۱) و `plan/00-discovery-and-architecture/06-test-strategy-and-fixtures.md:75` (§۵) بود؛ پل کامل در `plan/01-phase-1-foundation-and-design-system/02-typography-tokens-and-css-pipeline.md:221` (§۵.۲) است.
- اصلاح `plan/README.md:31`: فهرست ۸ جفتی حذف و به «همه جفت‌های مرزی پل کامل نقاط شکست (`01/02 §5.2`؛ فهرست کامل همان‌جاست و اینجا بازچاپ نمی‌شود)» ارجاع داده شد.
- اصلاح `06-test-strategy-and-fixtures.md:75` (فقط عبارت پل در §۵): «assert پل کامل نقاط شکست (`01/02 §5.2`؛ همه جفت‌های مرزی موجودی CSS، نه فهرست ۸ جفتی سابق)».
- بعد (grep): `960/959` در هر دو فایل صفر؛ ارجاع `01/02 §5.2` در هر دو حاضر.

## ۴. سقف موقت فونت در README §۷ (از C)

- قبل (grep): `plan/README.md:135` ردیف فونت فقط «سقف عددی ثبت‌شده در ADR اسپایک» بود و عددی نداشت؛ سقف موقت در `01/02 §3` (خط ۳۸) قفل بود.
- اصلاح `plan/README.md:135`: ردیف فونت وزیرمتن Variable **سقف موقت ۱۲۸KB** تا اسپایک `JS-P1-T41` گرفت، با همان پیامد `01/02 §3` (ردشدن = subset اجباری همان یک فایل، باز هم رد = G1 قرمز تا ADR مالک) و عدد نهایی همچنان در ADR اسپایک پیش از G1.
- بعد (grep): `۱۲۸KB` در README خط ۱۳۵ حاضر.

## ۵. اسلش انتهایی canonical و نتیجه جستجو (از C)

حکم حاکم `00/03 §1` (قفل اسلش انتهایی) و `00/03 §5` (نتیجه جستجو `/shop/?s=…` ‏`noindex,follow` با canonical `/shop/`).

### ۵.۱ مسیرهای صفحه بی‌اسلش — ۵۴ جایگزینی در README و اسناد فاز ۲/۴/۵/۷/۸

روش: اسکن ماشینی همه توکن‌های بک‌تیکی مسیر در دامنه؛ فقط مسیر صفحه/alias دقیق اسلش‌دار شد.
فایل:خط هر اصلاح:

- `plan/README.md:112` ‏`/shop` ← `/shop/`
- `plan/02-phase-2-classic-admin-dashboard-and-metaboxes/01-classic-theme-options-panel.md:168` ‏`/daily-price/`؛ `03-magazine-and-service-pages-metaboxes.md:34` ‏`/blog/`
- `plan/04-phase-4-shell-header-and-megamenu/01-header-and-live-ajax-search.md:45` ‏`/cart/` و `/my_account/` و `/wishlist/`
- `plan/04-phase-4-shell-header-and-megamenu/03-mobile-navigation-and-footer.md:48` ‏`/cart/` و `/compare/` و `/my_account/`؛ `:96` ‏`/blog/` و `/compare/` و `/contact/` و `/faq/` و `/licenses/` و `/my-account/` و `/my_account/` و `/terms/` و `/wishlist/` و aliasهای فارسی `/وبلاگ/` و `/مقایسه/` و `/لیست-علاقه-مندی/` و `/سوالات-متداول/` و `/قوانین-و-مقررات/` و `/مجوز-ها/` و `/ارتباط-با-ما/` (عین شکل اسلش‌دار `00/03 §2`)
- `plan/05-phase-5-storefront-shop-and-product-templates/04-single-product-and-daily-price.md:79` و `:106` ‏`/daily-price/` (هر دو canonical پایه قیمت روز بودند و با `/daily-price/` حاکم `00/03 §5` متناقض بودند)
- `plan/07-phase-7-magazine-and-service-templates/01-jaam-magazine-classic-templates.md:22` ‏`/blog/` و `/blog/{post-slug}/`؛ `:44` ‏`/blog/x/#…`
- `plan/07-phase-7-magazine-and-service-templates/02-service-pages-and-404.md:5` ‏`/contact/` و `/faq/` و `/licenses/` و `/terms/`؛ `:33` ‏`/terms/`؛ `:66` ‏`/contact/`؛ `:84` ‏`/terms/`
- `plan/08-phase-8-optimization-security-and-qa/01-seo-schema-and-accessibility.md:24` ‏`/faq/`؛ `:43` ‏`/shop/`؛ `:74` ‏`/daily-price/`؛ `:75` ‏`/categories/`؛ `:76` ‏`/contact/` و `/faq/` و `/licenses/` و `/terms/`؛ `:91` ‏`/categories/` و `/daily-price/`
- `plan/08-phase-8-optimization-security-and-qa/02-performance-security-and-qa-checklist.md:28` ‏`/categories/` و `/daily-price/` (دو بار در همان خط)؛ `:50` ‏`/categories/` و `/daily-price/`؛ `:132` ‏`/daily-price/`؛ `:239` ‏`/daily-price/`

دست‌نخورده‌های عمدی (endpoint/فایل/بیرونی/دمو، نه مسیر صفحه): `/my_account/…` (وایلدکارت endpointهای وو، `08/01:79`)،
`/csp-report` و `/magazine/search` (REST، `08/02:88`)، `/sitemap.xml` و `/sitemap-{section}-{n}.xml` و `/sitemap-products-1.xml` (فایل، `08/01:88` و `:180`)،
`/wp-admin` و `/wp-json` و `/wp-login.php` و `//host` (`08/01:109` و `:187`)، `/xmlrpc.php` (`02/01:270` و `:340`)،
`/feed` (`08/01:116`)، `/author/…` (الگوی آرشیو نویسنده، `08/01:66`)، `/embed` و `/maps/embed` و `/maps/iframe` (بیرونی، `07/02:49` و `:50`) و
`/telegram` (مسیر دموی حذف‌شونده، `plan/README.md:15`). نام فایل‌هایی مثل `template-daily-price.php` و `session/cart` هم مسیر صفحه نیستند و دست نخوردند.

بعد (اسکن ماشینی دوباره): مسیر صفحه بک‌تیکی بی‌اسلش در دامنه صفر است، به‌جز وایلدکارت endpoint ‏`/my_account/…` بالا.

### ۵.۲ نتیجه جستجو — دو تناقض واقعی پیدا و هم‌متن شد

- `plan/05-phase-5-storefront-shop-and-product-templates/03-shop-archive-categories-and-filters.md:52`: جستجوی `s` را `noindex,follow` با canonical «خودشِ نرمال‌شده» می‌گفت، خلاف حکم حاکم. اصلاح شد: فیلتر فست canonical خودشِ نرمال‌شده می‌ماند و نتیجه جستجو (`/shop/?s=…`) ‏`noindex,follow` با canonical پایه `/shop/` نرمال‌شده بدون `s` است (ارجاع `00/03 §5`؛ در sitemap نیست).
- `plan/08-phase-8-optimization-security-and-qa/01-seo-schema-and-accessibility.md:84`: ردیف «جستجو/سیستمی/…» canonical را مبهم «خودش یا پایه طبق جدول بالا» می‌گفت و جدول پارامتر ردیف جستجو نداشت. اصلاح شد: «نتیجه جستجو: پایه `/shop/` نرمال‌شده بدون `s` (حکم حاکم `00/03 §5`)؛ بقیه خودش یا پایه طبق جدول بالا» و قاعده «نتیجه جستجو فرود ایندکس‌شونده نمی‌سازد».
- بعد (grep): «جستجوی `s` … خودش» در اسناد فاز ۵/۸ صفر.

## ۶. آینه دیگری در A/C/D نبود

grep «آینه/بیرون دامنه» روی هر سه گزارش فقط موارد ۱ تا ۵ بالا را داد؛ در D هیچ آینه‌ای علامت نخورده بود.

## راستی‌آزمایی نهایی

- grepهای قبل/بعد هر مورد در بخش خودش آمده است؛ شمار اسلش‌ها با اسکن ماشینی قبل (۵۴ توکن صفحه بی‌اسلش) و بعد (صفر، به‌جز وایلدکارت endpoint) مقابله شد.
- `python3 plan/phase0-execution/plan-consistency.py` در پایان دو بار اجرا شد: اجرای نخست وسط ویرایش اسکریپت توسط ایجنت موازی قرمز بود (۲۳ شکست، هیچ‌کدام روی خط ویرایشی این ایجنت؛ mtime اسکریپت پس از شروع آن اجرا تازه شد) و اجرای دوم پس از آن **سبز** شد: ۰ شکست، ۱ هشدار شناخته‌شده (manifest بصری هنوز نیست)، برخورد نامجاز مقابله ۸ صفر و ۳۸۹ تسک پارس شد. این ایجنت اسکریپت و خروجی‌اش را دست نزد.
