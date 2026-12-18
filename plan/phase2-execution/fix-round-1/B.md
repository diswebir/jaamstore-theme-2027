# فیکس راند ۱ — ایجنت B (پنل قالب / UX / JS / CSS)

> دامنه: `wp-content/themes/jaamstore/inc/Admin/{Panel,FieldRenderer,CoreOptions,PriceEditor,NotificationsTab}.php`
> + `assets/js/admin-panel.js` + `assets/css/admin-panel.css` (+ باندل‌های ادمین بازساخته‌شده).
> فایل‌های core دست نخورده‌اند؛ اینترفیس‌های لازم از A/C در انتها آمده است.
> بدون commit/push. ادعای عبور از گیت G2 نیست؛ این فقط سهم B از فیکس راند ۱ است.

## چه چیزی درست شد (به تفکیک یافته‌های آدیت راند ۱)

### ۱) فرم‌های تودرتو در تب‌های ۵ و ۶ — معماری تک‌فرم
- اسلات‌های `jaam_panel_tab5_extra` / `jaam_panel_tab6_extra` حالا **بعد از `</form>`**
  فرم اسکیما رندر می‌شوند (خواهر فرم، نه داخل آن). مرورگر دیگر تگ فرم داخلی را
  دور نمی‌اندازد و دکمه ذخیره/اعمال قیمت/تست ایمیل داخل فرم خودش است.
- تست رگرسیون: اسکن کل HTML پنل، حداکثر عمق فرم = ۱ و عمق نهایی = ۰
  (`testNoNestedFormsAndSlotsOutsideSchemaForm`).

### ۲) ورودی‌های تکراری قیمت (دسکتاپ/موبایل) — یک منبع
- جدول + کارت موبایلِ جدا حذف شد؛ یک جدول واحد که در موبایل با CSS
  (`data-label`) کارت می‌شود. هر `jaam_regular[id]` / `jaam_sale[id]` /
  `jaam_stock[id]` / `jaam_selected[]` دقیقاً یک بار در DOM است؛ ویرایش
  دسکتاپ دیگر با کارت مخفی موبایل بازنویسی نمی‌شود.
- استایل inline حذف و به `admin-panel.css` با توکن منتقل شد.
- تست رگرسیون شمارش ورودی‌ها در `testPriceEditorSingleMarkupLabelsPaginationEmpty`.

### ۳) UI دوگانه اعلان‌ها — یک UI
- فرم دوم `NotificationsTab` (با `jaam_notifications_save`) حذف شد. تنها منبع
  تنظیمات، فیلدهای اسکیمای تب ۶ است. اسلات حالا فقط: راهنمای placeholderها،
  نتیجه آخرین تست ایمیل (از transient خوانده و پاک می‌شود)، توضیح فقط‌خواندنی
  برای غیرمدیر، و فرم تست ایمیل با دیالوگ تأیید.
- امضا عوض شد: `NotificationsTab::html(bool $canEdit, ?array $result = null)`.

### ۴) تب فعال، roving tabindex، کلیدهای جهت‌دار، hashchange
- استایل تب فعال روی `[aria-selected='true']` و `[aria-current='page']`؛
  `tabindex` چرخان ۰/۱-؛ ArrowLeft=بعدی و ArrowRight=قبلی (RTL)، Home/End؛
  شنونده `hashchange` تب را فعال می‌کند (لینک‌های آنبوردینگ/بنر کار می‌کنند)؛
  اگر جابه‌جایی dirty رد شود، hash به تب فعال برمی‌گردد.
- تب‌های عمودی در دسکتاپ ≥960px، اسکرول افقی در موبایل.

### ۵) برچسب‌ها، aria-invalid، describedby
- `<label for>` واقعی فقط برای کنترل‌های labelable؛ گروه رادیو/تکرارگر/تصویر
  `fieldset`+`legend` است؛ bool یک برچسب دارد.
- `aria-describedby` فقط به idهایی اشاره می‌کند که واقعاً رندر شده‌اند
  (hint اگر هست، یادداشت فقط‌خواندنی اگر هست، اسلات خطا همیشه)؛ زیرفیلدها هم
  hint+error دارند.
- فقط‌خواندنی متنی `readonly` است (در ترتیب Tab می‌ماند)؛ select/checkbox/radio
  `disabled`. خلاصه خطا برچسب فیلد را دارد، `aria-invalid=true` می‌گذارد و
  فوکوس را با `data-jaam-error-target` به کنترل درست می‌برد.

### ۶) برچسب فارسی enumها + راهنمای فیلد
- نگاشت نمایشی در `CoreOptions::enumLabels()` (مقدار اسکیما دست نمی‌خورد؛
  برچسب خود اسکیما همیشه برنده است): `order_mode`، `promo_style`، کلید بخش‌های
  خانه، و `mode` مگامنو (خودکار/دستی) در برابر `mode` ریل (دستی/ویژه/حراج/
  تازه‌ترین دسته) با والد از هم جدا می‌شوند. دیگر `inquiry`/`promo-phones` خام
  به فروشنده نشان داده نمی‌شود.
- `fieldHint()` برای حدود ۴۰ کلید راهنمای فروشنده می‌دهد (چه بنویسد، خالی یعنی
  چه)؛ `description`/`help` اسکیما برنده است.
- فیلدهای بلند (`max_length >= 200` از جمله قالب ایمیل/درباره/پیام موفقیت)
  `textarea` می‌شوند؛ placeholder موضوع/متن ایمیل از پیش‌فرض core پر می‌شود.

### ۷) ذخیره dirty-gated، دیالوگ تأیید، مدیریت فوکوس
- دکمه ذخیره با `disabled` شروع می‌شود و فقط وقتی dirty + مجاز + نشست قفل‌نشده
  است فعال می‌شود. dirty اسنپ‌شاتی است: برگرداندن مقدار، dirty را پاک می‌کند؛
  ویرایش حین ذخیره بعد از موفقیت همچنان dirty می‌ماند.
- هیچ `window.confirm` در فایل نیست (فقط در کامنت)؛ نبود دیالوگ = fail-closed
  با toast. فرم‌های `data-jaam-confirm-submit` (اعمال/برگرداندن قیمت، تست
  ایمیل) قبل از submit تأیید می‌گیرند. تله فوکوس، فوکوس روی لغو، برگشت فوکوس.
- انقضای nonce ذخیره را قفل می‌کند تا `heartbeat-tick` با
  `wp-auth-check === true` برسد.

### ۸) آنبوردینگ راستگو
- دیگر روی پیش‌فرض اسکیما تیک نمی‌خورد: برند = لوگو + نام؛ تماس = موبایل
  مشاوره + (تلفن ثابت یا ایمیل) + آدرس؛ نگاشت ویژگی = هر چهار `attr_*`؛
  مگامنو = گروهی با `category_id > 0`؛ حالت سفارش = حالت + حداقل یک گیرنده.
- فروشنده موجود ولی بدون داده امنیت = `null` (بررسی‌نشده)، نه تیک دروغ.
- خلاصه بالا فقط موارد باز را می‌گوید؛ فهرست کامل در تب ابزارها؛ متن
  screen-reader برای هر وضعیت؛ شمارش با رقم فارسی.

### ۹) پیش‌نمایش صادقانه
- برچسب دامنه واقعی: هدر = placeholder جستجو زنده، مگامنو بعد از ذخیره؛
  خانه = عنوان اسلاید اول زنده، بقیه بعد از ذخیره. تایم‌اوت لود فقط وقتی تب
  دیده می‌شود؛ فعال‌سازی تب مقیاس را دوباره حساب و فیلدهای ذخیره‌نشده را
  دوباره می‌فرستد؛ resize هم مقیاس را تازه می‌کند.

### ۱۰) reindex تکرارگر تو‌در‌تو
- reindex آگاه از عمق (عمق = شمار تکرارگرهای جد) نام‌ها، idها، `label[for]`،
  `aria-describedby`، `aria-controls`، شماره legend، aria-label دکمه‌ها و
  وضعیت up/down در دو سر را به‌روز می‌کند؛ `__INDEX__` فقط در عمق خودش حل
  می‌شود. گارد دکمه تو‌در‌تو، فوکوس روی اولین کنترل کلون تازه، اعلام موقعیت
  بعد از جابه‌جایی، حذف با تأیید و فوکوس جایگزین، درگ فقط با دسته و فقط
  داخل همان والد، شمارنده فارسی، حالت خالی، add در سقف disabled.
- تست DOM: جابه‌جایی ستون شاخص گروه را نگه می‌دارد، جابه‌جایی گروه شاخص
  ستون را نگه می‌دارد، add از template در عمق ۲ درست حل می‌شود.

### ۱۱) تب ابزارها سیم‌کشی شد
- غیرمدیر فقط توضیح + آنبوردینگ می‌بیند (نه متادیتای revision، نه دکمه
  disabled). مدیر: revisionها با برچسب فارسی تب و رقم فارسی و aria-label
  یکتا؛ export/import؛ بخش سیستم همیشه رندر می‌شود (وضعیت صفحات ووکامرس با
  `wc_get_page_id`، دکمه flush پیوندهای یکتا، اسلات `jaam_panel_tools_extra`
  یا متن صادقانه «هنوز در core سیم‌کشی نشده»)؛ بخش بازنشانی همه با
  `data-jaam-reset-all`.
- AJAXهای تازه `ajaxResetAll` و `ajaxFlushRewrite`؛ بازنشانی تب و همه فقط
  `manage_options`؛ rollback توکن CAS (`revision_token`) می‌فرستد؛ export
  مهر `jaam_last_export_at` می‌زند؛ import قبل از خواندن، خطای آپلود و سقف
  262144 بایت را چک می‌کند.
- قابلیت ذخیره تب فروشگاه اصلاح شد: نگاشت ویژگی = `jaam_manage_storefront`
  (نه `jaam_edit_prices` که مال فرم قیمت است). قابلیت منو `read` شد تا مدیر
  `manage_options` بدون capهای jaam بیرون نماند؛ `renderPage` هنوز 403 می‌دهد.

### ۱۲) ویرایشگر قیمت: صفحه‌بندی، حالت خالی، برچسب
- فیلتر در `<details>` با GET به `admin.php#jaam-tab-shop`؛ دسته با select از
  `get_terms(product_cat)` (نه شناسه خام)؛ caption و `th scope=col`؛
  انتخاب‌همه با برچسب sr و شمارش زنده فارسی و حالت indeterminate؛
  aria-label هر ردیف با عنوان محصول؛ نشان استعلامی؛ پسوند متغیر.
- حالت خالی پیام دارد و نوار اعمال ندارد؛ صفحه‌بندی قبلی/بعدی فیلتر و hash
  تب را نگه می‌دارد و رقم فارسی دارد؛ نوار اعمال sticky با ورودی‌های درصدی
  برچسب‌دار؛ نتیجه diff واکنش‌گرا با رقم فارسی؛ چک‌باکس `jaam_apply_held`
  فقط برای مدیر وقتی ردیف نگه‌داشته هست؛ فرم برگرداندن وقتی نتیجه
  `batch_id` دارد (core فعلاً نمی‌فرستد — اینترفیس پایین).

### ۱۳) کنتراست، قالب ایمیل، رقم فارسی
- مرز ورودی‌ها `--line` → `--gray`؛ هایلایت outline `--focus` + پس‌زمینه کرم؛
  hint/شمارنده 13px؛ نشان dirty ‏12px؛ `aria-invalid` مرز قرمز؛ پس‌زمینه
  فقط‌خواندنی؛ کنترل‌های 44px گسترش یافت (جستجو/فایل/رنگ/قیمت/اعلان/import)؛
  چک‌باکس 24px.
- رنگ: مقدار ارسالی ورودی متنی hex است (خالی، خالی می‌ماند؛ `#000000` اجباری
  نیست) و پیکر بی‌نام `type=color` با JS همگام می‌شود.
- `CoreOptions::faDigits()` و `toFaDigits()` در JS؛ شمارنده‌ها، صفحه‌بندی،
  پول/درصد/شماره خط CSV و جستجو رقم فارسی دارند.
- جستجوی تنظیمات combobox واقعی است: listbox/option با id،
  `aria-activedescendant`، جهت‌دار بالا/پایین، Enter، Escape، وضعیت زنده با
  شمارش فارسی و یادداشت «فقط ۲۰ نتیجه اول»، حالت خالی. جستجوی آیتم هم
  combobox با حداقل ۲ حرف و اعلام شمارش است.
- رسانه: alt از پیوست پر می‌شود؛ حذف تأیید می‌خواهد و alt/focal/decorative
  را پاک می‌کند؛ حالت خالی و disabled بودن حذف همگام است؛ فوکوس برمی‌گردد.
- JS متاباکس (همان فایل): پیش‌نمایش‌ها `aria-hidden`، دیالوگ تأیید پویا اگر
  نباشد ساخته می‌شود، حذف ردیف با دیالوگ نه `window.confirm`، reindex
  `aria-describedby`/`aria-controls` را هم به‌روز می‌کند.

## شواهد تست (عدد واقعی، همین جلسه)

- پایه قبل از ویرایش: PHP پنل 17 تست/126 assertion سبز؛ Vitest پنل 31 تست سبز.
- بعد از ویرایش:
  - `php vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/php/Phase2PanelTest.php`
    → **OK (24 tests, 210 assertions)** (۷ تست تازه رگرسیون/رفتار).
  - `npx vitest run` (کل) → **13 فایل، 332 تست، همه سبز**؛ از جمله
    `phase2-panel.test.mjs` ‏13 تست و `phase2-panel-dom.test.mjs` ‏25 تست.
  - `node scripts/build-css-bundles.mjs --check` → **18 فایل، بدون drift**.
  - اندازه gzip: `bundle-admin.css` ‏4665 بایت (سقف 10240)؛ سورس
    `admin-panel.js` ‏16629 بایت (سقف پنل 18432 با tinymce-table؛ تست بودجه
    در اجرای کامل Vitest سبز بود).
  - `php -l` روی هر پنج فایل PHP و `node --check` روی JS: تمیز.
- **PHPUnit کامل اجرا نشد**: core در حال ویرایش هم‌زمان ایجنت A است و
  `JaamStoreCore\Pricing\PriceHistoryStore` فعلاً یافت نمی‌شود
  (`InMemoryPriceHistoryStore.php:6` از `Phase2PricingTest.php:25`). این
  شکستِ پارتیشن B نیست؛ بعد از فرود A باید دوباره اجرا شود.
- راستی‌آزمایی مرورگر زنده وردپرس در این تسک انجام نشده است (ایجنت عمومی
  مرورگر زنده ندارد)؛ رفتار فرم تودرتو/ورودی تکراری با تست ساختاری روی HTML
  رندرشده پوشش داده شده و برای اطمینان نهایی باید در مرورگر واقعی روی
  تب‌های ۵ و ۶ کلیک شود.

## فایل‌های تغییرکرده (همه uncommitted)

- `wp-content/themes/jaamstore/inc/Admin/Panel.php`
- `wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php` (بازنویسی، همان API عمومی)
- `wp-content/themes/jaamstore/inc/Admin/CoreOptions.php`
- `wp-content/themes/jaamstore/inc/Admin/PriceEditor.php` (بازنویسی)
- `wp-content/themes/jaamstore/inc/Admin/NotificationsTab.php` (بازنویسی)
- `wp-content/themes/jaamstore/assets/js/admin-panel.js`
- `wp-content/themes/jaamstore/assets/css/admin-panel.css`
- باندل‌های ادمین + manifest (بازساخته با اسکریپت)
- `tests/php/Phase2PanelTest.php`، `tests/js/phase2-panel.test.mjs`،
  `tests/js/phase2-panel-dom.test.mjs`

## اینترفیس‌های لازم از A/C (core دست نخورده)

1. **اسکیما core**: در نهایت `description` و برچسب choiceها را در
   `OptionsSchema` بدهد تا نگاشت‌های نمایشی `CoreOptions` حذف شوند؛ پیش‌فرض
   `notification_subject/template` در اسکیما با پیش‌فرض core یکی شود (فعلاً
   پنل placeholder + راهنمای «خالی = پیش‌فرض» دارد).
2. **core/C**: روی تأیید موفق تست ایمیل، `jaam_test_email_confirmed_at` نوشته
   شود؛ کلیدهای آنبوردینگ `seller_security`، `test_order`، `sku_health` از
   فیلتر `jaam_panel_onboarding_context` پر شوند.
3. **core**: برای `jaam_panel_tools_extra` اکشن‌های ساخت صفحات سیستم، پاک‌کردن
   کش و بازسازی ایندکس ثبت شود (اسلات + متن صادقانه آماده است)؛ audit/fail-closed
   و T55/T57 مال core می‌ماند.
4. **قیمت core**: در transient نتیجه apply، `batch_id` بیاید تا فرم برگرداندن
   رندر شود؛ endpoint بارگذاری/بازیابی پیش‌نویس قیمت برای autosave ‏(T61)؛
   داده صف ردیف‌های نگه‌داشته/تشدید (T53)؛ کارایی `rows()`/`currentRow`
   صفحه‌محور مال core است.
5. **سند پیش‌نمایش** (Setup قالب، بیرون پارتیشن B): فیلدهای ذخیره‌نشده بیشتری
   اعمال شود (گروه‌های مگامنو، اسلایدهای بعد از عنوان اول، بخش‌ها) وگرنه
   برچسب دامنه پنل همین‌قدر محدود می‌ماند.
6. **متاباکس‌ها (C)**: مارکاپ/ enqueue CSS در صفحه‌های post/term، پیکر رسانه
   در فیلد تصویر متاباکس، لینک‌های مرده خلاصه خطا؛ سمت JS در `admin-panel.js`
   دیالوگ/aria-hidden/reindex را انجام می‌دهد.
7. **مالکیت تست**: assertionهای `tests/php/Phase2PricingTest.php` برای کارت
   قیمت/چسبان inline/readonly اعلان، رفتار قبل از فیکس را رمزگذاری کرده‌اند و
   باید به قرارداد تک‌مارکاپ/تک-UI به‌روز شوند (از جمله فراخوانی قدیمی
   `NotificationsTab::html(OrderNotificationSettings::defaults(), false)`).
