# فاز ۱ گام ۳ — آیکن SVG و اجزای پایه UI (Builder C)

مبنا: `plan/01-phase-1-foundation-and-design-system/03-svg-icons-and-ui-primitives.md` (JS-P1-T29 تا T40 + T42)، قرارداد top-layer و timing و هم‌نشینی نوارها از سند ۰۲ بندهای ۴.۴/۴.۵.۱/۴.۵.۲، کانن SVG بند ۴ همان سند. مالکیت رعایت شد: `functions.php`/`inc/Setup` (A) و `assets/css` (B) دست نخورده‌اند؛ نیازهای اتصال/CSS پایین فهرست شده‌اند. کامیت/پوش انجام نشد. G0 همچنان رد است (موارد مالک) و ادعای پاس آن نیست.

## شواهد اجرا (اندازه‌گیری‌شده، نه ادعا)

- PHP قابل‌حمل `~/workspace/wordpress-test/runtime/php/php` نسخه 8.4.23: `php -l` همه فایل‌های PHP این گام سبز.
- PHPUnit (پین‌شده): `IconsTest + SvgSanitizerTest + UiPrimitivesTest` = **47 تست، 288 assertion، OK**. (اجرای کامل مجموعه در همان لحظه 59 تست سبز بود؛ تست‌های A/B هم‌زمان در حال تغییرند.)
- Vitest: `tests/js/ui-primitives.test.mjs` = **11 تست سبز** (DOM ساختگی حداقلی، چون jsdom در lockfile نیست)؛ `node --check` هر ۵ فایل JS سبز.
- فیکسچر `tests/fixtures/ui-primitives.php` با stubهای escape رندر شد (خروجی crumbs/modal/toast دیده شد).

## تسک‌به‌تسک

| شناسه | وضعیت | شاهد |
|---|---|---|
| JS-P1-T29 استخراج آیکن‌ها | ✅ | 59 آیکن = همه importهای `lucide-react` در `refrence/src` منهای 11 آیکن فقط‌دمو (download-bar/telegram: alert-circle, copy, download, eye, eye-off, folder-archive, hash, key-round, rotate-ccw, send, wifi — حذف دمو README C3). داده داخلی هر آیکن عین پکیج `lucide-react@1.91.0` (نسخه دقیق lock رفرنس، مجوز ISC در هدر فایل) در `inc/UI/icons-data.php`؛ تست `testRegistryMatchesReferenceImports` فهرست را با grep رفرنس مقابله می‌کند. هر آیکن برچسب فارسی دارد. |
| JS-P1-T30 رجیستری | ✅ | `inc/UI/Icons.php`: `get/exists/all_choices`، پیش‌فرض stroke-width 1.85/currentColor/aria-hidden/focusable=false، نام نامعتبر = خروجی خالی (+لاگ فقط WP_DEBUG)، attrs فقط فهرست سفید class/id/aria-label/role با escape؛ تست attrs مخرب (onclick/style/javascript:) سبز. |
| JS-P1-T31 برند + AppleMark | ✅ | نشان الماس زرد و AppleMark عین رفرنس (navigation.tsx/home.tsx)؛ `Icons::brand()` بدون لوگو نشان پیش‌فرض، با `logo_url` فقط `<img>` (هرگز چاپ درون‌خطی فایل آپلودی)، نام/URL از صدا‌زننده (بدون هاردکد)، URL ناامن رد می‌شود. هر دو حالت تست شده. |
| JS-P1-T32 کانن SVG | ⚠️ هسته ✅، ماتریس زنده WP باز | `jaamstore-core/src/Media/SvgSanitizer.php` تنها پیاده‌سازی: سقف 256KB و ابعاد/viewBox حداکثر 2048 با رد سرریز هر بُعد جدا؛ DOCTYPE/ENTITY (XXE/Billion Laughs) پیش از پارس رد؛ پارس `LIBXML_NONET` بدون گسترش موجودیت؛ ریشه غیر svg (MIME جعلی) رد؛ رد کل فایل برای script/foreignObject/iframe/embed/object/audio/video، رویداد on*، href/xlink خارجی یا javascript:/data:/vbscript:، لینک خارجی، use خارجی (فقط #id)، style/@import/url خارجی/expression، SMIL، url خارجی در fill/stroke/filter/clip/mask؛ عنصر/ویژگی ناشناخته بی‌خطر حذف + گزارش `removed`؛ کامنت/PI حذف؛ رنگ/عدد اعتبارسنجی؛ خروجی دوباره سریال و دوباره پارس و راستی‌آزمایی می‌شود. ماتریس مخرب 22 نمونه در `SvgSanitizerTest` سبز (از جمله image خارجی و script تو‌در‌تو داخل عنصر ناشناخته). گیت زمینه/قابلیت `authorize()`: فقط `logo-field` با (`jaam_upload_logo_svg`+`jaam_manage_storefront`) یا `manage_options`؛ رسانه/محصول/دسته/بنر برای هر دو نقش رد؛ `upload_files` به‌تنهایی کافی نیست — تست ماتریس سبز. جایگزینی اتمیک `write_atomically()` (temp در همان پوشه + rename) تست شد و فایل قبلی هنگام رد سالم می‌ماند. **باز:** درخواست مستقیم واقعی فروشنده/مدیر از سه مسیر روی WP زنده و هوک‌های آپلود WP (mime/فیلد لوگوی پنل فاز ۲) — A مالک مارکر/WP زنده است و در این گام اجرا نشد؛ کد خطا ماشین است و متن فارسی از کاتالوگ فاز ۸ می‌آید. |
| JS-P1-T33 crumbs + page-head | ✅ | `template-parts/ui/crumbs.php` (خانه، chevron-left سایز 14، آیتم پایانی aria-current بدون لینک، ساختار span عین رفرنس/CSS گام ۲) و `page-head.php` (h1 یکتا، عنوان خالی = بدون h1 خالی). تست مسیر عمیق/خالی سبز. |
| JS-P1-T34 section-title + empty-state | ✅ | لینک «مشاهده همه» فقط با مقصد معتبر + فلش arrow-left؛ empty-state با `.empty-symbol` و دکمه زرد فقط با اقدام کامل. تست حالت خالی/کامل سبز. |
| JS-P1-T35 money | ✅ | تنها محل قالب‌بندی و تبدیل ریال→تومان (/10، گرد نیم‌بالا)؛ سه حالت جدا (قیمت‌دار شامل صفر واقعی «۰ تومان»، خالی/خراب = هیچ، استعلامی = «استعلام قیمت» بدون ۰ تومان)؛ ورودی لاتین/فارسی/عربی، خروجی فارسی با جداکننده ٬ (عین Intl fa-IR رفرنس). ماتریس قیمت×واحد×حالت تست سبز. |
| JS-P1-T36 مودال top-layer | ⚠️ واحد ✅، کیبورد مرورگر واقعی باز | `template-parts/ui/modal.php` (dialog، role/aria-modal/aria-labelledby، دکمه بستن) + `assets/js/ui/modal.js`: showModal بومی، فوکوس اولیه روی اولین کنترل معنادار (مخرب: دکمه بستن)، تله Tab، بازگشت فوکوس، بستن با پس‌زمینه/Escape فقط لایه بالا (گالری dialog دوم روی مودال تست شد)، قفل اسکرول با جبران اسکرول‌بار و آزادسازی قطعی، fallback بستن بدون transitionend (توکن --motion-base + 50ms، reduced-motion فوری)، fallback غیر-dialog با inert لینک پرش. تست واحد 4 سناریو سبز؛ پیمایش کیبورد بدون موس در مرورگر واقعی و axe جزو گیت G1 است و اینجا اجرا نشد. |
| JS-P1-T37 Toast | ⚠️ واحد ✅، صفحه‌خوان واقعی باز | `template-parts/ui/toast.php` (popover=manual) + `assets/js/ui/toast.js`: جایگزینی تکی همان گره بدون صف، موفقیت خطای خوانده‌نشده را پاک نمی‌کند، خطای اکشن‌دار تا بستن دستی، دکمه بستن همیشه، role status/alert با اعلام مجدد (پاک+درج با rAF)، تمدید hover/focus با کف ثابت تمدید، hide+show هنگام dialog تازه با حفظ فوکوس/پیام/تایمر، جابه‌جایی گوشه اگر فوکوس را بپوشاند، متن فقط textContent. مدت‌ها فقط از `assets/js/timings.js` (مالک ۰۲ §۴.۴) تزریق می‌شوند و بدون آن سازنده throw می‌کند؛ هیچ عدد مدتی در toast.js نیست. تست تایمر با ساعت ساختگی سبز؛ اعلام صفحه‌خوان واقعی باز است. |
| JS-P1-T38 گیت دسترس‌پذیری | ⚠️ جزئی | قراردادها در کد/تست واحد پوشش داده شدند (تله فوکوس، نقش‌ها، reduced-motion در JS، هدف 44 در فهرست CSS زیر). **axe serious=0، کنتراست و اندازه‌گیری هدف لمسی اجرا نشد** — نیازمند مرورگر/WP زنده (A) و CSS نهایی B؛ گیت G1 قرمز می‌ماند تا آن اجرا. |
| JS-P1-T39 قرارداد ورودی | ✅ | همه کامپوننت‌ها `$args` صریح، بدون کوئری پنهان، خروجی escape؛ تست تزریق `<script>`/javascript: در هر کامپوننت سبز. اسلات‌های `*_html` صریحاً «trusted caller slot» مستند شده‌اند (صدا‌زننده escape می‌کند). |
| JS-P1-T40 صفحه نمونه | ⚠️ فیکسچر ✅، بازبینی بصری باز | `tests/fixtures/ui-primitives.php` همه حالت‌ها (خالی/بلند/مودال/گالری/Toast/اسکلتون) را رندر می‌کند و رندرش با stub اثبات شد؛ اسکرین‌شات ماتریس §۲.۱ و axe روی آن اجرا نشد (قابل تعویق، شرط گیت نیست). |
| JS-P1-T42 هم‌نشینی نوارها | ⚠️ واحد ✅، فیکسچر بصری موبایل باز | `assets/js/ui/bars.js`: `computeBarStack` (آفست‌های بدون هم‌پوشانی) + هماهنگ‌کننده‌ای که `--jaam-bottom-nav-h/--jaam-sticky-buy-h/--jaam-tray-h` و `--scroll-pad-bottom` (مجموع + safe-area + 16px) را می‌نشاند، تری کنار نوار خرید کپسول (`is-capsule`، aria-expanded=false) می‌ماند و با پنهان‌شدن نوار خرید وضعیت ترجیحی کاربر برمی‌گردد؛ ResizeObserver+resize. تست ترکیب‌ها سبز؛ Tab تا انتهای صفحه در عرض موبایل ماتریس باز است. |

همچنین `assets/js/timings.js` ساخته شد (همه ثابت‌های ۰۲ §۴.۴: مگامنو، debounceها، Toast، نوار خرید 0، فرمول مکث هیرو، fallback گذار) چون گزارش گام ۲ مالکیت فایل را به C داده بود؛ و `assets/js/main.js` ورودی اتصال مودال/Toast/نوارها (`window.jaamUi`، نوارها با `[data-jaam-bar]`).

## فایل‌های ساخته‌شده

- قالب: `inc/UI/Icons.php`، `inc/UI/icons-data.php`، `template-parts/ui/{crumbs,page-head,section-title,empty-state,money,modal,toast,skeleton}.php`، `assets/js/ui/{modal,toast,bars}.js`، `assets/js/timings.js`، `assets/js/main.js`
- core: `wp-content/plugins/jaamstore-core/src/Media/SvgSanitizer.php` (نیم‌اسپیس `JaamStoreCore\Media`)
- تست: `tests/php/{IconsTest,SvgSanitizerTest,UiPrimitivesTest,wp-stubs}.php`، `tests/js/ui-primitives.test.mjs`، `tests/fixtures/ui-primitives.php`

## نیازهای یکپارچه‌سازی (برای ارکستراتور/A/B)

1. **Enqueue (A):** `assets/js/main.js` به فیلتر `jaamstore_front_scripts` افزوده و با `type="module"` سرو شود (script_loader_tag)؛ بدون آن importها اجرا نمی‌شوند. اسکریپت فعلی Enqueue ماژول نیست.
2. **Autoloader core (A):** فایل اصلی core هنوز autoloader ندارد؛ نگاشت PSR-4 `JaamStoreCore\` ← `src/` لازم است تا `SvgSanitizer` لود شود. قالب `JaamStore\UI\Icons` با autoloader فعلی قالب کار می‌کند.
3. **هوک آپلود SVG (فاز ۲/core):** فیلد لوگوی تب ۱ باید پیش از ذخیره `SvgSanitizer::authorize('logo-field', caps)` + `sanitize()` + `write_atomically()` را صدا بزند و mime SVG در رسانه عمومی برای هر دو نقش بسته بماند؛ متن خطای فارسی از کاتالوگ فاز ۸.
4. **CSS (B):** `.toast[hidden]{display:none}` (الان `.toast{display:flex}` روی hidden می‌نشیند)، `.toast{pointer-events:auto}` برای اکشن/بستن (الان none است)، `.toast-action/.toast-close` هدف 44×44، `.toast--top` (گوشه مقابل)، `.toast--error`، `.modal-close` ‏44×44 و مودال تمام‌عرض امن موبایل، `.modal.is-closing`، `.jaam-skeleton/.jaam-skeleton-row` با aria-busy و بدون پالس در reduced-motion، `.brand-logo` اندازه لوگوی آپلودی، `.money--inquiry`، `.compare-tray.is-capsule` و bottom نوارها با `--jaam-*-h`، `html{scroll-padding-bottom:var(--scroll-pad-bottom)}`.
5. **درخت فایل ۰۰/۰۲ §۳:** `toast.php` و `skeleton.php` در `template-parts/ui/` و ماژول‌های `assets/js/ui/` به درخت افزوده شوند (الان درخت فقط modal.php و toast.js/bars.js تخت دارد)؛ یا ارکستراتور جابه‌جایی را دستور دهد.
6. **گیت G1 باز:** ماتریس زنده SVG روی WP (سه مسیر × دو نقش)، پیمایش کیبورد مودال/گالری/Toast در مرورگر واقعی، axe serious=0 روی فیکسچر، صفحه‌خوان Toast، Tab انتهای صفحه با نوارها در عرض موبایل.

## تصمیم‌های ثبت‌شده

- آیکن‌های فقط‌دمو وارد رجیستری نشدند (حجم بی‌دلیل + حذف دمو C3)؛ اگر فاز بعد آیکنی خواست، از همان پکیج 1.91.0 افزوده شود.
- `style` بی‌خطر داخل SVG حذف و گزارش می‌شود (فهرست سفید)؛ style خطرناک کل فایل را رد می‌کند (کانن بند ۴.۴).
- ابعاد درصدی لوگو تا 100٪ مجاز، واحدهای دیگر (em/cm) رد — بدون بازنویسی خاموش ابعاد.
- تبدیل ریال با گرد نیم‌بالا به تومان صحیح؛ قیمت اعشاری تومان هم همین‌طور.
