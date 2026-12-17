# دور اصلاح ۱ — ایجنت B: QA و قفل ابزار

دامنه: ممیزی‌های `audit-round-1/qa.md` (۸٫۱)، `pm.md` (۷٫۴) و `seo-perf.md` (۸٫۴) در بخش QA/ابزار/CI و مقابله معنایی. سند حاکم فقط `00/06` (راهبرد تست) ویرایش شد؛ بقیه اسناد قرارداد دست نخوردند.

## ۱. قفل ابزار (README §۸، هنگام G0)

نسخه‌های واقعی محیط: Node ‏`v24.22.1`، npm ‏`10.9.4`، Python ‏`3.12.3`، PHP محیط تست ‏`8.4.23` (روی PATH سیستم نیست؛ باینری `~/workspace/wordpress-test/runtime/php/php`)، Composer و Chromium روی PATH نبودند.

| ابزار | نسخه قفل‌شده | قفل |
|---|---|---|
| Node.js | `24.22.1` دقیق | `engines` در `package.json` |
| Playwright + `@playwright/test` | `1.66.0` | `package-lock.json` |
| Chromium همراه Playwright | Chrome for Testing `160.0.8195.19`، revision `1259` | از `browsers.json` همان نسخه قفل‌شده؛ نصب: `npx playwright install chromium` |
| Vitest | `5.1.2` | `package-lock.json` |
| Lighthouse / `@lhci/cli` | `13.9.0` / `0.17.0` | `package-lock.json` |
| pixelmatch / pngjs | `8.0.0` / `7.0.0` | `package-lock.json` |
| axe-core / `@axe-core/playwright` | `4.14.1` / `4.14.1` | `package-lock.json` |
| PHPUnit | `13.5.4` روی PHP `8.4.23` | `composer.json` (platform ‏`8.4.23`) + `composer.lock` |
| Composer (ابزار نصب، نه وابستگی) | `2.11.4` | دانلود phar و اجرا با PHP پین‌شده |

همه نسخه‌ها exact pin‌اند (بدون `^`/`~`). نصب واقعی انجام شد: `npm install` ‏(۳۲۷ پکیج) و نصب PHPUnit با Composer ‏`2.11.4`. **نصب تمیز فقط از lockfile روی کپی خالی راستی‌آزمایی شد:** `npm ci` سبز (۳۲۹ پکیج) و `composer install` سبز (۲۶ پکیج) و نسخه هر چهار ابزار از همان نصب خوانده شد.

**شکست صادقانه:** دانلود باینری Chromium ‏(`npx playwright install chromium`) روی این ماشین دو بار با timeout TLS شکست خورد: `Failed to download Chrome for Testing 160.0.8195.19 (playwright chromium v1259) ... Download failure, code=1`. عدد نسخه از lockfile قطعی است و باینری در CI نصب می‌شود؛ baseline بصری روی این ماشین گرفته نشد و ادعای آن هم نیست. نصب npm با `--ignore-scripts` انجام شد.

فایل‌های تازه: `package.json`، `package-lock.json`، `composer.json`، `composer.lock`، `phpunit.xml.dist`، `playwright.config.mjs` (DPR=1، retry صفر طبق 00/06 §۱)، `.gitignore` و تست دودی قفل: `tests/js/tooling-smoke.test.mjs` (pixelmatch با `threshold=0.1` و `includeAA=false` طبق README §۲.۱؛ Vitest: ‏۲/۲ سبز) و `tests/php/ToolingSmokeTest.php` (PHPUnit: ‏۱/۱ سبز روی PHP ‏`8.4.23`). عددهای قفل در `00/06 §2` ثبت شدند؛ ثبت همان عددها در رکورد G0 کار جلسه گیت است.

## ۲. CI

`.github/workflows/plan-consistency.yml`: job یگانه با نام دقیق `plan-consistency` روی PR و push به `main`/`muse-edite`؛ اسکریپت را اجرا و خروجی را artifact می‌کند و تست‌های منفی خود اسکریپت را هم در همان job اجرا می‌کند. **فعال‌سازی required-check در branch protection تنظیم ریپو است و از داخل فایل workflow انجام نمی‌شود**؛ تا آن فعال‌سازی و یک اجرای واقعی PR، ادعای «merge بسته می‌شود» کامل نیست و این مورد باز می‌ماند.

## ۳. تکمیل مقابله معنایی `plan-consistency.py`

- **بودجه بیرون README §۷:** نشان بودجه + عدد با واحد در یک سلول/بند، بدون ارجاع README §۷؛ allowlist موردی ردیف‌های `/csp-report` و `/rum`، ریسک مقاله بلند و خط تاریخی لاگ.
- **`per_page`/`limit`:** عدد فقط چسبیده به خود پارامتر سنجیده می‌شود (`per_page` فقط ۲۴/۶۰، `limit` هدر حداکثر ۱۲) تا عددهای نامرتبط همان خط مثبت کاذب نسازند.
- **ماتریس capability دوم:** عبارت «ماتریس capability دوم»، تیتر ماتریس نقش/قابلیت و هدر جدول نقش+capability بیرون سند حاکم فاز ۲ §7.1؛ ذکر ارجاعی فقط با allowlist فایل+الگو+دلیل. شمار ردیف‌های ماتریس §7.1 از خود جدول بازشماری می‌شود (۳۵ ردیف).
- **دلیل کوپن:** `coupon_cap_exceeded` فقط در شکل‌های مجاز 00/06 §7؛ نسبت‌دادن `aggregate_cap` به همین کد در یک بند، حتی کنار فرم `seller_cap`، قرمز است.
- **manifest بصری:** وجود فایل هشدار را خاموش نمی‌کند؛ manifest موجود کامل اعتبارسنجی می‌شود: دقیقاً ۵۶۷ سلول، شناسه و لنگر برابر فهرست `00/01 §4`، لنگر و عرض داخل نام فایل، `anchor_selector` غیرخالی و یکتا به‌ازای هر شناسه در همه عرض‌ها و عرض داخل ماتریس همان خانواده. manifest خالی و ۵۶۶سلولی هر دو قرمزند (تست منفی). تا ساخت baseline فقط هشدار صادقانه می‌ماند.
- **CPM و جمع‌ها:** مقادیر مورد انتظار از README §۱۱ پارس و با مقابله دوم و بازمحاسبه جدول‌های تسک هر سه سنجیده می‌شوند؛ تغییر CPM در README به‌تنهایی قرمز است.
- **واحد برآورد:** فقط عدد خالی یا عدد + «روز-نفر»؛ «۱ روز» قرمز است.
- **یال نرم:** فقط با شرط گیت بستن contract ‏G0 در برابر probe/spike ‏G1 تا G8 شمرده می‌شود (۳۰ یال).
- **دامنه phase0-execution:** grep مقابله ۸ گزارش‌های اجرای فاز ۰ را هم می‌گیرد؛ فقط زیرپوشه‌های `audit-round-*/` و `fix-round-*/` (نقل الگو به‌عنوان شاهد) و خروجی تولیدی بیرون‌اند و همین استثنا با دلیل در `00/06 §7` ثبت شد. زیرجمع‌های سلول سند ماتریس صفحه allowlist موردی با دلیل گرفتند.
- بقیه الگوهای معنایی فهرست 00/06 §7 (نرخ، عرض بصری، جمع‌آورنده RUM فقط `JS-P8-T45`، نسخه پشتیبان آپشن، واژگان مرتب‌سازی دوم و مانند آن) regex قطعی دارند؛ جمله نفی صریح سند حاکم برخورد نیست. هشدار «بدون regex» حذف شد.
- سربرگ خروجی تاریخ اجرا (UTC) و هش HEAD و وضعیت dirty درخت را دارد.

## ۴. تست منفی ماندگار و بازاجرا

`tests/plan-consistency/test_plan_consistency.py`: ‏۱۴ تست روی کپی موقت پلن (سبزی پایه + ۱۳ جهش: بودجه بیرون §۷، سقف `per_page` و `limit`، ماتریس capability دوم با عبارت و با جدول، دلیل aggregate کوپن در دو شکل، manifest خالی و یک‌سلول‌کم، رانش CPM در README، واحد برآورد، سقف اتمیک، متن بازنده در گزارش اجرا) — **۱۴/۱۴ سبز** در ۱۶٫۳ ثانیه.

بازاجرای نهایی روی درخت فعلی: **سبز، ۰ شکست، ۱ هشدار** (manifest بصری ناموجود) و خروجی تازه در `plan/phase0-execution/plan-consistency-output.md` ذخیره شد. `qa-pm.md` هم به‌روز شد: شمار اسناد، جمله رکورد گیت، نتیجه قفل ابزار و بخش ۱۱ دور اصلاح ۱.

## ۵. بازمانده‌های صادقانه

1. دانلود باینری Chromium روی این ماشین شکست خورد (timeout شبکه)؛ نصبش در CI و گرفتن baseline کار فاز مالک است.
2. فعال‌سازی required-check در branch protection و لینک اجرای واقعی PR هنوز نیست؛ تا آن وقت بستن merge اثبات نشده است.
3. ثبت عددهای قفل ابزار در رکورد G0 و امضاهای نام‌دار کار جلسه گیت است.
4. manifest بصری هنوز وجود ندارد (هشدار اسکریپت)؛ اعتبارسنجش آماده است و manifest غلط را قرمز می‌کند.
5. اسکلت کامل تست/CI ‏(T49: یکپارچه WP، پروب، E2E، budget، a11y) probe فاز مالک ۱ می‌ماند؛ این دور فقط قفل ابزار، job بررسی پلن و تست دودی قفل را ساخت.
