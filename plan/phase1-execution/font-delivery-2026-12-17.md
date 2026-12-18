# تحویل فونت وزیرمتن — 2026-12-17

رضا فایل را در چت اصلی فرستاد: `vazirmatn-v33.003_0_9oeh.zip` (۱۳ مگابایت، نسخه v33.003).

## بررسی انطباق با پلن

- نیاز پلن (G1 ردیف ۱، T15/T41): فایل Variable وزیرمتن با مجوز OFL، woff2 با محور وزن 400 تا 900،
  مقصد `assets/fonts/vazirmatn/vazirmatn-variable.woff2`.
- فایل انتخاب‌شده از زیپ: `fonts/webfonts/Vazirmatn[wght].woff2` — حجم 111,152 بایت.
- محور fvar خوانده‌شده با fontTools: `wght` از 100 تا 900 (پیش‌فرض 400) — بازه 400–900 پلن را کامل پوشش می‌دهد.
- نام/نسخه داخل فونت: Vazirmatn Regular، Version 33.003.
- مجوز `OFL.txt` داخل زیپ بود و کنار فونت کپی شد.
- sha256 فایل نصب‌شده: `4e3fa217d38fdafc1fea4414ceb58ca5e662cf0ab5fa735a8c8c20e8b42cad92`

## نصب

- `wp-content/themes/jaamstore/assets/fonts/vazirmatn/vazirmatn-variable.woff2` (جدید، کامیت‌نشده)
- `wp-content/themes/jaamstore/assets/fonts/vazirmatn/OFL.txt` (جدید، کامیت‌نشده)
- CSS موجود (`assets/css/fonts.css`) از قبل همین مسیر و `font-weight: 400 900` را دارد؛
  باندل‌ها فعلاً نسخه nofont هستند و با بازسازی باندل، @font-face فعال می‌شود.

## مانده برای بستن رسمی (با ارکستراتور)

- بازسازی باندل‌ها با فونت + تست بودجه/پکیج + اجرای زنده (preload، صفر 404).
- اسپایک T41 با عدد: حجم، fvar، cmap، subset تک‌فایل، diff دو رندر، CLS؛ سپس T28 و قفل بودجه/baseline در ADR.
- به‌روزرسانی دفتر فاز ۱ (T15/T41) و رکورد G1 ردیف ۱؛ تا آن شواهد، G1 قرمز می‌ماند و پاس ادعا نمی‌شود.
- نکته زمان‌بندی: نصب در حین یکپارچه‌سازی اصلاح دور ۴ فاز ۲ انجام شد؛ فایل‌ها جدیدند و با تغییرات جاری تعارض ندارند.
