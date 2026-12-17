# اصلاح دور ۲ — ایجنت A: WP/Woo و معمار

تاریخ: ۲۰۲۶-۱۲-۱۷. دامنه: بستن R-1 تا R-6 ممیزی دور ۲ (`audit-round-2/wp-woo.md`) و آینه‌های معمار (`audit-round-2/architect.md`) در متن حاکم و اسناد فاز و گزارش‌های وضعیت. `refrence/` دست نخورد، کد فاز ۱ شروع نشد و **پوش انجام نشد**. ممیزی دوباره هنوز انجام نشده و این گزارش نمره یا پاس G0 ادعا نمی‌کند؛ تصمیم رکورد G0 همچنان **رد** است.

## R-1 — `payment-methods` و شمارش ۱۳ endpoint و ۳۵ الگو و ۳۸ نامک

- ردیف endpoint و قالبش در جدول مسیر: `plan/00-discovery-and-architecture/03-routing-permalinks-and-system-pages.md:34` (`/my_account/payment-methods` ← `woocommerce/myaccount/payment-methods.php`)، میان `customer-logout` و `add-payment-method`.
- تعریف شمارش یگانه: همان فایل `:40` — ۳۵ الگو = ۱۹ محتوایی + ۳ غیرمحتوایی + ۱۳ endpoint وو (۲ تسویه + ۱۱ حساب شامل `payment-methods`)؛ شمارش دیگر باطل.
- فهرست بسته نامک رزروشده: همان فایل `:44` — ۱۸ مسیر/برگه + ۷ alias فارسی + ۱۳ endpoint = ۳۸ نامک.
- پذیرش T19 و پروب مسیر: همان فایل `:85` (هر ۳۵ الگو و ۱۳ endpoint) و `plan/00-discovery-and-architecture/06-test-strategy-and-fixtures.md` بند `PROBE-ROUTE-01` و ردیابی `plan/00-discovery-and-architecture/08-decisions-risks-and-traceability.md` §۴.
- آینه فاز ۶: `plan/06-phase-6-interactive-state-compare-and-orders/03-wishlist-cart-checkout-and-order-admin.md:49` هر ۱۱ endpoint حساب + ۲ endpoint تسویه را نام می‌برد.
- تصحیح گزارش تاریخی دور ۱: `plan/phase0-execution/fix-round-1/A-contracts.md` بنر تصحیح دور ۲ و ردیف C-4 با ۱۸+۷+۱۳=۳۸؛ عددهای ۱۲ endpoint و ۳۴ الگو و ۱۷ نامک تاریخی و بازنده اعلام شدند.

## R-2 — نام قالب‌های override با پیشوند `form-*`

- جدول مسیر: `03-routing-permalinks-and-system-pages.md:30` تا `:35` — `form-edit-account.php`، `form-edit-address.php`، `form-lost-password.php`، `payment-methods.php`، `form-add-payment-method.php`.
- درخت فایل حاکم: `plan/00-discovery-and-architecture/02-wordpress-dynamic-architecture.md:51` تا `:54` همان پنج نام به‌همراه `form-login`.
- آینه فاز ۱: `plan/01-phase-1-foundation-and-design-system/01-theme-scaffold-and-classic-mode.md` فهرست override با همان نام‌ها و افزودن `payment-methods.php` و `form-add-payment-method.php`.
- آینه فاز ۶: `03-wishlist-cart-checkout-and-order-admin.md:49` و فهرست فایل تسک T20 همان سند با نام‌های `form-*` و هر دو قالب روش پرداخت.

## R-3 — مکانیزم رندر endpoint تسویه

- قرارداد حاکم سه‌شاخه: `03-routing-permalinks-and-system-pages.md:63` — محتوای برگه تسویه `[woocommerce_checkout]` ندارد، قالب محتوای برگه را رندر نمی‌کند، اول `order-pay`/`order-received` سنجیده می‌شود و در آن حالت در هر دو حالت پنل handler شورت‌کد تسویه صریحاً در قالب اجرا می‌شود (`do_shortcode('[woocommerce_checkout]')` یا معادل) تا شاخه endpoint داخل `WC_Shortcode_Checkout::output()` و قواعد کلید سفارش اجرا شوند؛ فقط در نبود endpoint حالت ۱ فرم JM و حالت ۲ همان handler را می‌دهد؛ هرگز دو فرم نیست. تست پذیرش همان بند: بازگشت درگاه و `order-pay` با کلید معتبر/غلط در هر دو حالت.
- آینه فاز ۱: `01-theme-scaffold-and-classic-mode.md` بند تصمیم تسویه — حالت ۲ handler صریح در قالب، نه محتوای برگه، و اولویت شاخه endpoint در هر دو حالت.
- آینه فاز ۶: `03-wishlist-cart-checkout-and-order-admin.md:45` تا `:47` قرارداد دو حالت و رندر یگانه و `:49` قواعد کلید و اولویت رندر؛ پذیرش T21 و T23 همان سند بازگشت درگاه و `order-pay` در هر دو حالت و نبود فرم دوتایی را می‌سنجند.

## R-4 — قفل‌های `add_option` فاز ۳/۴ به `INSERT IGNORE`

- قفل ضد stampede و اسلات سمافور degrade: `plan/03-phase-3-dynamic-catalog-and-search-engine/02-persian-latin-search-and-query-engine.md:151` — بدون object cache پایدار گرفتن قفل/اسلات فقط درج خام `INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')` با دقیقاً یک ردیف متأثر و ابطال کش همان کلید و `alloptions` و `notoptions`؛ `add_option` برای گرفتن هر دو صریحاً ممنوع؛ CAS باینری تصاحب/آزادسازی و انقضای ۵ ثانیه حفظ شد. پذیرش T27 همان سند همین مکانیزم و ممنوعیت را می‌سنجد.
- آینه مگامنو فاز ۴: `plan/04-phase-4-shell-header-and-megamenu/02-desktop-megamenu-system.md:74` همان درج خام و ممنوعیت `add_option` برای قفل/اسلات.
- حکم حاکم مرجع: `02-wordpress-dynamic-architecture.md:35` قفل ارتقا با همان درج خام و دلیل غیراتمیک‌بودن `add_option` در وردپرس پین‌شده.

## R-5 — آینه‌های `7.2.0` فاز ۱

- `01-theme-scaffold-and-classic-mode.md:46` قرارداد هدر قالب: پین محیط WordPress 7.2 با `$wp_db_version=64486`؛ دو آینه دیگر (پذیرش/تست T01 و بند گیت/چک‌لیست همان سند) هم به 7.2 با همان `db_version` برگشتند. `7.2.0` فقط در نفی صریح اسناد حاکم می‌ماند.

## R-6 — IRT فرانت و هدر سازگاری و اسلش endpoint

- IRT فرانت: `plan/00-discovery-and-architecture/04-contracts-and-data-model.md:11` — سنجش ارز پیش از هر رندر فرانت قیمت؛ ارز غیر `IRT` یعنی هیچ عددی با برچسب تومان و نمایش «قیمت پس از تماس»؛ هشدار ادمین و رد سفارش JM و رد ذخیره قیمت و نبود تبدیل حدسی حفظ شد.
- هدر سازگاری متقابل نام‌دار: `02-wordpress-dynamic-architecture.md:30` — هدر قالب `Requires JaamStore Core: >=1.0 <2.0` با `extra_theme_headers` و هدر core ‏`Requires JaamStore Theme: >=1.0 <2.0` با `extra_plugin_headers`، هر دو خوانده‌شده با `get_file_data()` و نام صریح خودشان؛ core خودش را نمی‌خواهد.
- استثنای اسلش: `03-routing-permalinks-and-system-pages.md:42` — endpointهای وو استثنای صریح قفل اسلش انتهایی‌اند؛ URL کانونی را API وو می‌سازد، قالب اسلش تحمیل نمی‌کند و 301 اضافه نمی‌نشاند و لینک داخلی endpoint دستی ساخته نمی‌شود.

## ADR و بازه ADR

- ADR-023 تازه: `08-decisions-risks-and-traceability.md:40` حکم‌های R-1 تا R-6 و ستون گیت بستن پنج تسک؛ بند شمارش ADR-022 در `:39` جایگزین‌شده با ADR-023 علامت خورد.
- بازه 001 تا 023 در همه آینه‌ها: `plan/README.md` §۹ چک‌لیست خروج، `08-decisions-risks-and-traceability.md` پذیرش T69 و بخش گیت، `plan/gate-records/G0.md:64` و `:68`، `plan/phase0-execution/qa-pm.md:33` و §۶ همان گزارش.

## ستون گیت بستن پنج تسک تعویقی/اجرای باز

قاعده حاکم: `plan/README.md` §۵ — سلول گیت بستن هر پنج تسک علاوه بر G0 قفل قرارداد، بستن واقعی و «در G0 بسته نیست» را صریح دارد و مقابله مکانیکی با جدول وضعیت رکورد G0 در `06-test-strategy-and-fixtures.md` §۷ تعریف شده است.

| تسک | بستن واقعی | شاهد سلول و بخش گیت |
|---|---|---|
| JS-P0-T18 | G1 | `02-wordpress-dynamic-architecture.md` ردیف T18 و بخش گیت همان سند |
| JS-P0-T26 | G1 و تأیید نهایی G8 | `03-routing-permalinks-and-system-pages.md:92` و `:100` |
| JS-P0-T40 | G6 و مقابله میانی G3 | `04-contracts-and-data-model.md` ردیف T40 و بخش گیت؛ ردیابی `08` §۴ با گیت `G0,G6` |
| JS-P0-T48 | ممیزی G8 | `plan/00-discovery-and-architecture/05-security-threat-model.md` ردیف T48 و بخش گیت |
| JS-P0-T73 | required check و اجرای واقعی PR، حداکثر پیش از G1 | `08-decisions-risks-and-traceability.md` ردیف T73 و بخش گیت؛ `06` بخش گیت؛ ردیابی `08` §۴ با گیت `G0,G1,G4` |

- بخش گیت `plan/00-discovery-and-architecture/01-reference-audit-and-assets.md` هم اصلاح شد: در G0 فقط T03/T04/T06/T07/T08 قفل قرارداد و T01/T02 فقط تعریف با بستن واقعی G1.
- جدول وضعیت رکورد G0 هر پنج تسک را با بستن واقعی و «در G0 بسته نیست» دارد: `plan/gate-records/G0.md` بخش وضعیت تسک‌ها.

## هم‌متن‌سازی گزارش‌های وضعیت

- `plan/phase0-execution/FINAL-REPORT.md:3` تا `:24` — هم‌متن پس از ممیزی/اصلاح دور ۲ بدون ادعای پاس؛ چک‌لیست شناسه‌به‌شناسه در G0، workflow و تست منفی موجود و required check باز، لنگر قطعی و سلکتور نامشخص صفر و ۵۶۷ سلول، الگوهای کامل حذف دمو، CSS ‏۲۹۰/۹/۲۸۱، C-1 تا C-14 با ADR-022 و R-1 تا R-6 با ADR-023، عددهای قفل ابزار و شکاف‌های باقی قفل؛ مسدودکننده‌ها و گام بعد با ممیزی دوباره بالای ۹٫۸ بازنویسی شدند.
- `plan/gate-records/G0.md:64` عددهای قفل ابزار (Node ‏24.22.1، Playwright ‏1.66.0، Chromium ‏160.0.8195.19 revision ‏1259، Vitest ‏5.1.2، Lighthouse ‏13.9.0، pixelmatch ‏8.0.0، axe ‏4.14.1، PHPUnit ‏13.5.4 روی PHP ‏8.4.23) و بازبودن provider پوشش و `gitleaks` و npm و Composer و پین اکشن‌ها و timeout دانلود Chromium؛ `:66` تا `:75` چک‌لیست خروج README §۹ شناسه‌به‌شناسه با وضعیت جدا و همه بدون تیک؛ موارد باز ۳ تا ۵ تکمیل قفل و required check و ممیزی دوباره و خروجی تازه.
- `plan/BUILD-STATE.md:8` و `:12` و `:24` — ادعای پوش‌شدن پلن حذف شد (خروجی فاز ۰ پوش نشده)، وضعیت صادقانه ۳۱/۳۶ و تعویق‌ها و رد G0 و میانگین ۹٫۳۲ دور ۲ و شرط ممیزی دوباره بالای ۹٫۸.
- `plan/phase0-execution/qa-pm.md:7` و `:11` و `:33` و §۶ تا §۸ و §۱۰ و §۱۲ — یک هشدار manifest، پارس ۴۰ و grep ‏۴۸ سند در اجرای ذخیره‌شده، ۲۳ ADR، فروشنده در G0 روی دفتر تصمیم و G8 برای پذیرش، جدول قفل ابزار با عدد و شکاف‌های باز، ساخته‌شدن workflow و `tests/plan-consistency/` و بازبودن required check؛ خروجی تازه پس از اصلاح دور ۲ ادعا نشده است.
- `plan/phase0-execution/architect-ux.md:8` و `:21` — الگوی کامل حذف دمو (`getPrebuiltArchive`، `download-btn-label`، `archiveSizeLabel`) و حذف سلکتوربه‌سلکتور CSS دمو؛ موجودی CSS ‏۲۹۰ کلاس یکتای سراسری و ۹ دمو و ۲۸۱ قابل انتقال به‌جای شمارش قدیمی به‌ازای فایل.

## راستی‌آزمایی و بازمانده‌ها

- اجرای `plan-consistency.py` و grep آینه‌ها در این نوبت انجام نشد: بررسی ریسک اجرای محیط، اجرای محتوای تحویل‌شده ریپو را مسدود کرد و فقط خواندن/ویرایش ساده فایل مجاز بود؛ پس سبزی خروجی تازه و صفر بودن برخورد آینه‌ها ادعا نمی‌شود و گرفتن خروجی تازه پس از اصلاح دور ۲ مورد باز رکورد G0 است.
- مسدودکننده‌های مالک همچنان بازند: امضاهای نام‌دار و پذیرش ریسک، امضا/تصمیم‌های دفتر فروشنده، تکمیل قفل ابزار (provider پوشش، `gitleaks`، npm، Composer، پین اکشن‌ها)، فعال‌سازی required check و اجرای واقعی PR، روز-نفر واقعی فاز ۰ و دسترسی موجودی مهاجرت.
- گام بعد: ممیزی دوباره سخت‌گیرانه اصلاح‌های دور ۲ تا میانگین بالای ۹٫۸ و خروجی تازه `plan-consistency`؛ تا آن وقت فاز ۰ کامل نیست و فاز ۱ شروع نمی‌شود. پوش انجام نشد.
