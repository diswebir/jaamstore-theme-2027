# فاز ۳ — اصلاح دور ۲، سازنده E (شاهد زنده)

- مبنا: HEAD `af93a88`؛ خوانده شد audit-round-2/{qa-test,
  wp-woo-senior, merchant-advocate, seo-performance}.md.
- مالکیت E: فقط `tests/live/phase3-live-probe.py` (گسترش)،
  `tests/php/Phase3Fix2ETest.php` (جدید) و همین گزارش. کد تولیدی
  A–D دست نخورد؛ تست زنده وردپرس اجرا نشد (یکپارچه‌ساز سریالی بعد
  از A–D)؛ کامیت/پوش نشد؛ `refrence/`/BUILD-STATE/WATCHDOG دست
  نخورد. تغییرات بقیه درخت مال سازنده‌های موازی است.

## چه ساخته شد

پروب زنده از ۱۵ گروه چک به ۱۵ گروه + **۱۲ سناریوی نام‌دار** رسید:

```
python3 tests/live/phase3-live-probe.py --list        # فهرست
python3 tests/live/phase3-live-probe.py --list-json   # رجیستری JSON
python3 tests/live/phase3-live-probe.py --scenario bulk-edit --mutate
python3 tests/live/phase3-live-probe.py --all-scenarios --mutate \
    --destructive   # + JAAM_LIVE_ALLOW_DESTRUCTIVE=1 + wp-cli env
```

گیت ایمنی: سناریوی mutate بدون `--mutate` و سناریوی مخرب بدون
`--destructive` + `JAAM_LIVE_ALLOW_DESTRUCTIVE=1` + wp-cli، SKIP با
دلیل می‌شود (نه پاس جعلی). هر سناریو assert عددی دارد (شمارش/
وضعیت/قیمت دقیق) و در `finally` بازگردانی می‌کند. ترتیب
`--all-scenarios`: خواندنی‌ها، بعد mutate، مخرب‌ها، و uninstall
مطلقاً آخر.

| سناریو | گیت | assertهای عددی کلیدی | بازگردانی |
|---|---|---|---|
| `aliases-canonical` | خواندنی | هر ۹ alias: جهت از `AliasRedirects::resolve()` زنده، ۳۰۱ تک‌پرش به canonical دقیق، canonical بدون حلقه؛ شمارش فعال/۹؛ canonical فروشگاه دقیقاً ۱ تگ در ۳ حالت plain/presentation/search + robots درست (presentation و search ‏noindex) | — |
| `uppercase-route` | خواندنی | `JAAMSTORE/V1/CATALOG` و `CATALOG`: یا ۴۰۴ یا total برابر lowercase و صفر نشت؛ Store API حروف‌بزرگ محصول استعلامی leak=0؛ `/FAQ/` ‏۳۰۱/۴۰۴ نه ۲۰۰ تکراری | حذف محصول استعلامی دورریختنی |
| `wpv2-guest` | خواندنی | wp/v2 تکی+لیست مهمان: leak=0، متای قیمت صفر؛ نوشتن مهمان ۴۰۱/۴۰۳ | حذف دورریختنی |
| `bulk-edit` | mutate | فرم واقعی `edit.php` با هر دو nonce (WP + Woo): ۳ محصول قیمت ۷۷۷۰۰۰ و موجودی ۷ در wc/v3 **و** `price_min` ایندکس؛ جستجو ۳→۰ بعد پاک‌سازی | حذف هر ۳ |
| `csv-import` | mutate | کلاس `WC_Product_CSV_Importer` واقعی: درج ۲ با SKU، به‌روزرسانی ۱ با SKU، `price_min` ایندکس ۳۳۳۰۰۰/۲۲۲۰۰۰، جستجو ۲→۰ | حذف با SKU |
| `backfill-752-interrupt` | مخرب | seed دقیق ۷۵۲ از فیکسچر؛ truncate+start؛ چانک۱ done بین ۲۵–۵۰۰؛ **kill واقعی چانک۲ وسط کار** (قفل WRITE جدول ایندکس + SIGKILL پروسه چانک)؛ حالت کرش: done/cursor ثابت + قفل نگه‌داشته؛ انقضای قفل + حذف ادامه AS + احیای init با HTTP واقعی + drain تا `index_rows == published` و done≥۷۵۲؛ پاس دوم dedupe: ردیف و `gen_sum` ثابت | حذف ۷۵۲ + drain و برابری ایندکس/منتشرشده |
| `term-rename-500` | مخرب | ترم دسته با ۵۰۱ محصول؛ rename نام+slug ⇒ بک‌فیل کامل (finished=false یا restart_requested)؛ فست برچسب جدید ۵۰۱ و قدیمی ۰ | حذف ترم + ۷۵۲ |
| `table-self-heal` | مخرب | DROP جدول توکن با stamp سالم «4» ⇒ init بعدی بازسازی؛ بک‌فیل توکن‌ها را برمی‌گرداند (`token_rows>0`، ایندکس=منتشرشده، جستجو≥۱) | drain |
| `degrade-theme` | مخرب | تعویض واقعی قالب به خارجی: خانه ۲۰۰، Store API و wc/v3 ادمین leak=0، روت کاتالوگ ۴۰۴ | برگشت قالب + کاتالوگ ۲۰۰ |
| `mysql-rollback` | مخرب | تزریق خطا: VIEW روی `jaam_transient_ledger` ⇒ گام ۰۰۴ وسط اجرا می‌افتد؛ stamp روی «2» می‌ماند، health=failed؛ درخواست حین backoff ‏۲۰۰؛ تعمیر ⇒ ادامه تا stamp «4»، مهاجرت‌ها ۴، کاتالوگ سالم | تعمیر+دrain داخل سناریو |
| `multisite` | خواندنی | با نصب multisite دورریختنی جدا (`JAAM_LIVE_MULTISITE_*`): خانه ۲۰۰، کاتالوگ ۴۰۴، leak=0، خودغیرفعال‌سازی بعد از hit ادمین | — (نصب جدا) |
| `uninstall-clean` | مخرب | callback دقیق `register_uninstall_hook`: آپشن‌های شمرده‌شده ۰، پیشوندهای `jaam_cat_/lock_/deg_` صفر، جدول‌های jaam صفر، AS pending صفر، cron صفر، متای `_jaam_*` صفر | init اسکیما را برمی‌گرداند + drain؛ برگشت کامل با بکاپ DB یکپارچه‌ساز |

محصول استعلامی: اگر `JAAM_LIVE_INQUIRY_ID` نباشد، پروب خودش یکی
با قیمت ذخیره‌شده متمایز `987654321` می‌سازد و حذف می‌کند؛ نشت هم
با کلیدهای قیمتی و هم با شمارش رشته خام قیمت سنجیده می‌شود.

## محدودیت‌های صریح (SKIP ≠ شاهد)

1. **multisite**: نصب تک‌سایته تستی درجا تبدیل نمی‌شود (ناامن).
   بدون `JAAM_LIVE_MULTISITE_BASE/USER/PASS/INQUIRY_ID` سناریو SKIP
   با دستور دقیق است؛ یکپارچه‌ساز باید نصب دورریختنی جدا بدهد.
2. **CSV**: کلاس importer ووکامرس همان کد مسیر ادمین است، ولی
   گام‌های آپلود/نگاشت UI ادمین رانده نمی‌شود. bulk edit برعکس،
   فرم واقعی ادمین است.
3. **uninstall**: حذف فایل افزونه (`wp plugin uninstall`) اجرا
   نمی‌شود چون در محیط تست سورس لینک‌شده را پاک می‌کرد؛ callback
   ثبت‌شده دقیقاً همان است. آپشن‌های پنل و متای `_jaam_*` طبق
   طراحی حذف می‌شوند؛ برگشت کامل فقط با بکاپ DB پروتکل است.
4. **rollback مای‌اس‌کیوال**: DDL در MySQL ‏implicit-commit دارد؛
   «rollback» واقعی DDL ممکن نیست. قرارداد سنجیده‌شده: stamp
   جلو نمی‌رود، health/backoff، و ادامه idempotent بعد از تعمیر.
5. **قطع چانک۲**: kill واقعی پروسه است، ولی انسداد با قفل جدول
   ساخته می‌شود و انقضای TTL قفل (۱۲۰ث) با ویرایش state شبیه‌سازی
   می‌شود تا اجرا ۲ دقیقه نخوابد. اگر قفل جدول در محیط ممکن
   نباشد سناریو SKIP می‌شود و جایگزین ساختگی نمی‌نشیند.
6. **seed ‏۷۵۲**: درج مستقیم پست+متا با هوک‌های ایندکس جداشده در
   همان پروسه seed (تا بک‌فیل ایندکس کند، نه seed)؛ دسته/ویژگی
   فیکسچر وارد نمی‌شود، عنوان/قیمت واقعی است. SKUها
   `JAAMPROBE752-{id}` و پاک‌سازی با همان پیشوند.
7. alias برخوردکرده (مثلاً برگه هم‌نام) SKIP با دلیل collision
   می‌شود، نه FAIL؛ شمارش فعال/۹ در خروجی هست تا ممیز قضاوت کند.

## راستی‌آزمایی خودم (بدون WP زنده)

- `python3 -m py_compile tests/live/phase3-live-probe.py` سبز.
- `--list` ‏۱۵ گروه + ۱۲ سناریو با گیت‌ها؛ `--list-json` رجیستری.
- نحو ۳۶ اسنیپت PHP جاسازی‌شده با `php -l` (PHP قابل‌حمل) چک شد؛
  ۲ مورد «بد» کاذب بود (فایل چانک که خودش `<?php` دارد و تکه
  f-string) — اسنیپت واقعی خراب صفر.
- `Phase3Fix2ETest` (جدید، مال E): رجیستری ۱۲ سناریو با گیت و
  ترتیب دقیق (uninstall آخر) + آینه alias پروب برابر
  `AliasRedirects::PAIRS` هر ۹ تا + `--list` کامل. اجرا:
  **OK ‏3 tests, 50 assertions**.
- اجرای زنده سناریوها مال یکپارچه‌ساز است؛ هیچ PASS زنده‌ای ادعا
  نمی‌شود. خروجی خام اجرای یکپارچه‌ساز باید کنار همین گزارش
  بایگانی شود (بند QA دور ۲: خروجی خام در ریپو نیست).

## نقص تولیدی دیده‌شده؟

در خواندن قراردادها نقص تازه‌ای ثابت نشد. دو نکته برای
یکپارچه‌ساز: (۱) فیلتر `jaam_catalog_backfill_chunk` در سازنده
خوانده می‌شود و سرویس در `plugins_loaded` ساخته می‌شود، پس اندازه
چانک از قالب قابل تنظیم نیست (همان جزئی wp-woo دور ۲) — پروب
done چانک۱ را بازه‌ای (۲۵–۵۰۰) می‌سنجد نه دقیق ۱۰۰. (۲) در
degrade، روت کاتالوگ ۴۰۴ انتظار پروب است؛ اگر A–D رفتار دیگری
ساخته‌اند، FAIL سناریو همان را نشان می‌دهد و باید داوری شود، نه
اینکه پروب بی‌صدا شل شود.
