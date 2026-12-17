# JS-P0-T03 — حذف المان‌های دمو (قرارداد منفی)

منبع: `plan/00-discovery-and-architecture/01-reference-audit-and-assets.md` §۲ و README اصل C3. این سند قرارداد است، نه پیاده‌سازی: در قالب نهایی هر ۷ شناسه زیر باید grep=صفر بدهند؛ شواهد زیر حضورشان در `refrence/` (مبدأ) است تا نقطه‌های تماس هنگام انتقال گم نشوند. `refrence/` دست‌نخورده می‌ماند.

| # | شناسه دمو (طبق 00/01 §۲) | فایل مبدأ در رفرنس | خطوط فایل مبدأ |
|---|---|---|---|
| 1 | `src/components/download-bar.tsx` (`ProjectDownloadBar`, `FooterDownloadButton`) | `refrence/src/components/download-bar.tsx` | 99 |
| 2 | `src/components/telegram-sender.tsx` (`TelegramSender`) | `refrence/src/components/telegram-sender.tsx` | 549 |
| 3 | مسیر `/telegram` | `refrence/src/app/telegram/page.tsx` | 16 |
| 4 | `src/app/styles/telegram.css` | `refrence/src/app/styles/telegram.css` | 438 |
| 5 | `src/lib/archive.ts` | `refrence/src/lib/archive.ts` | 140 |
| 6 | `src/app/api/download-project/route.ts` | `refrence/src/app/api/download-project/route.ts` | 52 |
| 7 | `src/app/api/send-telegram/route.ts` | `refrence/src/app/api/send-telegram/route.ts` | 365 |

## شواهد grep در رفرنس (نقطه‌های تماس)

دستور بازتولید هر ردیف: `grep -rnE '<الگو>' refrence/src` (خروجی زیر عین اجرای همین دستور، فقط `فایل:خط`).

### download-bar.tsx — 53 نتیجه
الگو: `ProjectDownloadBar|FooterDownloadButton|download-bar|footer-download`

- `refrence/src/app/styles/navigation.css:2`
- `refrence/src/app/styles/navigation.css:9`
- `refrence/src/app/styles/navigation.css:10`
- `refrence/src/app/styles/navigation.css:11`
- `refrence/src/app/styles/navigation.css:12`
- `refrence/src/app/styles/navigation.css:14`
- `refrence/src/app/styles/navigation.css:18`
- `refrence/src/app/styles/navigation.css:22`
- `refrence/src/app/styles/navigation.css:28`
- `refrence/src/app/styles/navigation.css:34`
- `refrence/src/app/styles/navigation.css:37`
- `refrence/src/app/styles/navigation.css:42`
- `refrence/src/app/styles/navigation.css:49`
- `refrence/src/app/styles/navigation.css:54`
- `refrence/src/app/styles/navigation.css:66`
- `refrence/src/app/styles/navigation.css:70`
- `refrence/src/app/styles/navigation.css:74`
- `refrence/src/app/styles/navigation.css:80`
- `refrence/src/app/styles/navigation.css:85`
- `refrence/src/app/styles/navigation.css:90`
- `refrence/src/app/styles/navigation.css:97`
- `refrence/src/app/styles/navigation.css:106`
- `refrence/src/app/styles/navigation.css:117`
- `refrence/src/app/styles/navigation.css:120`
- `refrence/src/app/styles/navigation.css:126`
- `refrence/src/app/styles/navigation.css:130`
- `refrence/src/app/styles/navigation.css:138`
- `refrence/src/app/styles/navigation.css:143`
- `refrence/src/app/styles/navigation.css:147`
- `refrence/src/app/styles/navigation.css:151`
- `refrence/src/app/styles/navigation.css:154`
- `refrence/src/app/styles/navigation.css:158`
- `refrence/src/app/styles/navigation.css:161`
- `refrence/src/app/styles/navigation.css:166`
- `refrence/src/app/styles/navigation.css:167`
- `refrence/src/app/styles/navigation.css:170`
- `refrence/src/app/styles/navigation.css:189`
- `refrence/src/app/styles/navigation.css:192`
- `refrence/src/components/download-bar.tsx:20`
- `refrence/src/components/download-bar.tsx:26`
- `refrence/src/components/download-bar.tsx:27`
- `refrence/src/components/download-bar.tsx:28`
- `refrence/src/components/download-bar.tsx:31`
- `refrence/src/components/download-bar.tsx:33`
- `refrence/src/components/download-bar.tsx:37`
- `refrence/src/components/download-bar.tsx:39`
- `refrence/src/components/download-bar.tsx:48`
- `refrence/src/components/download-bar.tsx:72`
- `refrence/src/components/download-bar.tsx:77`
- `refrence/src/components/download-bar.tsx:85`
- `refrence/src/components/site-shell.tsx:21`
- `refrence/src/components/site-shell.tsx:31`
- `refrence/src/components/site-shell.tsx:153`

### telegram-sender.tsx — 3 نتیجه
الگو: `telegram-sender|TelegramSender`

- `refrence/src/app/telegram/page.tsx:2`
- `refrence/src/app/telegram/page.tsx:15`
- `refrence/src/components/telegram-sender.tsx:79`

### /telegram — 4 نتیجه
الگو: `['\"]/telegram['\"]|redirect\('/telegram'\)|app/telegram`

- `refrence/src/components/download-bar.tsx:23`
- `refrence/src/components/download-bar.tsx:40`
- `refrence/src/components/download-bar.tsx:78`
- `refrence/src/components/pages.tsx:80`

### telegram.css — 1 نتیجه
الگو: `telegram\.css`

- `refrence/src/app/globals.css:8`

### archive.ts — 17 نتیجه
الگو: `lib/archive|archiveSizeLabel|getPrebuiltArchive`

- `refrence/src/app/api/download-project/route.ts:3`
- `refrence/src/app/api/send-telegram/route.ts:8`
- `refrence/src/app/layout.tsx:12`
- `refrence/src/app/layout.tsx:20`
- `refrence/src/app/layout.tsx:25`
- `refrence/src/app/telegram/page.tsx:3`
- `refrence/src/app/telegram/page.tsx:14`
- `refrence/src/components/site-shell.tsx:24`
- `refrence/src/components/site-shell.tsx:31`
- `refrence/src/components/site-shell.tsx:141`
- `refrence/src/components/site-shell.tsx:144`
- `refrence/src/components/site-shell.tsx:153`
- `refrence/src/components/site-shell.tsx:156`
- `refrence/src/components/telegram-sender.tsx:24`
- `refrence/src/lib/archive.ts:61`
- `refrence/src/lib/archive.ts:79`
- `refrence/src/lib/archive.ts:80`

### api/download-project — 2 نتیجه
الگو: `download-project`

- `refrence/src/components/download-bar.tsx:7`
- `refrence/src/components/telegram-sender.tsx:531`

### api/send-telegram — 2 نتیجه
الگو: `send-telegram`

- `refrence/src/components/pages.tsx:28`
- `refrence/src/components/telegram-sender.tsx:147`

## قرارداد گیت (قالب نهایی، فاز ۱)

```sh
grep -rnE 'ProjectDownloadBar|FooterDownloadButton|download-bar|footer-download|download-btn-label|telegram-sender|TelegramSender|/telegram|telegram\.css|lib/archive|archiveSizeLabel|getPrebuiltArchive|download-project|send-telegram|['"'"'"]telegram['"'"'"]|(تلگرام|ارسال-تلگرام|ارسال-به-تلگرام|دانلود)['"'"'"]?\s*:|Project archive download' <theme-dir> <core-dir>
# انتظار: صفر نتیجه (exit 1)
```

- هدر/فوتر نهایی فقط ساختار فروشگاهی رفرنس را دارند؛ جای خالی/لینک مرده از حذف نمی‌ماند (00/01 §۲).
- CSS دمو داخل `refrence/src/app/styles/navigation.css` هم هست ولی **حذف بازه‌ای خط ۲ تا `/* Desktop header */` (خط ۱۹۷) ممنوع است**، چون داخل همان بازه قواعد سالم فوتر هست. حذف سلکتوربه‌سلکتور است (جدول زیر).
- ایمپورت `telegram.css` در `refrence/src/app/globals.css:8` نیز حذف می‌شود (globals منتقل‌شده نباید آن را ایمپورت کند).
- وابستگی‌های جانبی که با حذف این ۷ شناسه باید پاک شوند، از شواهد بالا خوانده می‌شوند: مصرف در `site-shell.tsx` و `layout.tsx` (برچسب حجم آرشیو)، ریدایرکت `pages.tsx:80` به `/telegram` و **جدول alias همان فایل (`pages.tsx:28-33`)**: ‏`'send-telegram': 'telegram'`، `download: 'telegram'` و aliasهای فارسی `تلگرام`، `ارسال-تلگرام`، `ارسال-به-تلگرام`، `دانلود` (همه به `'telegram'`)؛ حذف ریدایرکت بدون حذف جدول alias مسیر مرده `/telegram` را از alias زنده نگه می‌دارد، پس هر شش ردیف alias جزو حذف‌اند و الگوی گیت بالا آن‌ها را با `['"]telegram['"]` و شکل کلیدی alias فارسی می‌گیرد. کامنت `/* Project archive download bar */` در `navigation.css:1` هم با حذف بخش دمو می‌رود و در الگوست. شکل کلیدی (نام alias + `:`) عمدی است تا متن مشروع «دانلودها» یا نام تلگرام فروشگاه در محتوا گیت را قرمز نکند؛ آنچه ممنوع است alias مسیریابی به ابزار دموست، نه واژه.

## حذف سلکتوربه‌سلکتور navigation.css (خط‌های رفرنس)

حذف شود (دمو): `.download-bar` (۲)، سلکتور گروهی خط‌های ۹ تا ۱۴ **فقط با برداشتن اعضای دمو** (`.download-bar-inner`، `.download-bar-text`، `.download-bar-actions`، `.download-bar-btn`، `.footer-download`)، و قواعد ۱۸، ۲۲، ۲۸، ۳۴، ۳۷، ۴۲، ۴۹، ۵۴، ۶۶، ۷۰، ۷۴، ۸۰، ۸۵، ۹۰، ۹۷، ۱۰۶، ۱۱۷، ۱۲۰، ۱۲۶، ۱۳۰، کل `@media (max-width: 960px)` خط ۱۳۷، از `@media (max-width: 650px)` خط ۱۴۲ فقط قواعد دمو (۱۴۳، ۱۴۷، ۱۵۱، ۱۵۴، ۱۵۸، ۱۶۱، ۱۶۶ تا ۱۷۴)، و کل `@media (max-width: 390px)` خط ۱۸۸ (شامل `.download-btn-label` خط ۱۸۹).

**حفظ شود (سالم، داخل همان بازه):** `.footer-head-actions` در سلکتور گروهی خط ۱۳ و قاعده خط ۱۰۱، و داخل مدیای 650px قواعد `.footer-head` (۱۷۵)، `.footer-head-actions` (۱۷۹) و `.footer-head-actions .back-top` (۱۸۴) — مصرفشان در `refrence/src/components/site-shell.tsx:28` تا `:32` است و حذفشان چیدمان فوتر و دکمه بازگشت به بالا را در موبایل خراب می‌کند. تست پذیرش انتقال: در عرض 390px فوتر `flex-wrap` دارد و `.back-top` با `margin-right: auto` در انتهای ردیف است.

## کامل‌بودن الگوی گیت و تست منفی

الگوی گیت بالا همه شناسه‌های شواهد همین سند را دارد، از جمله `getPrebuiltArchive` (شواهد archive.ts)، `download-btn-label` (navigation.css:189)، alias برهنه `'telegram'` و aliasهای فارسی جدول `pages.tsx:28-33` و کامنت `Project archive download` که پیش‌تر در گیت نبودند. تست منفی اجباری در CI: یک نمونه آلوده موقت با هر شناسه الگو ساخته می‌شود و گیت باید روی آن **شکست** بخورد (نتیجه غیرصفر)؛ گیت فقط روی قالب تمیز صفر می‌دهد. نمونه آلوده جزو قالب نیست و پس از تست پاک می‌شود. **اجرای واقعی تست منفی (دور اصلاح ۲):** نمونه آلوده با هر سه نمونه تازه (ردیف `download: 'telegram'`، چهار ردیف alias فارسی و کامنت `/* Project archive download bar */` کنار `.download-bar`) با همین الگو گرفته شد: ۷ خط نتیجه، exit ‏0؛ نمونه تمیز دارای متن مشروع «دانلودها و تلگرام فروشگاه» صفر نتیجه داد، exit ‏1؛ و روی خود رفرنس، الگو هر شش ردیف alias ‏`pages.tsx:28-33` و ریدایرکت خط 80 را گرفت.
