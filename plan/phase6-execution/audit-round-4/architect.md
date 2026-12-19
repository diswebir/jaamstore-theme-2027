# ممیزی معماری فاز ۶ — دور ۴ (HEAD dc0a02b)

**نمره: 9.4/10 — رأی تکمیل فاز ۶: NO.** هر سه نقص دور ۳ (D1–D3) در فرم‌های نام‌برده واقعاً بسته‌اند و رفتار/اعداد سالم‌اند، اما هر سه گارد هنوز یک فرم معتبر هم‌جنس را نمی‌بینند (E1–E3، با فیکسچر خودم اثبات شد)؛ با بار >9.5 بدون نقص اثبات‌شده رأی بله نمی‌دهم. هیچ کد/کامیت/پوش نشد؛ `refrence/` دست نخورد. شواهد یکپارچه‌ساز پذیرفته شد: PHPUnit 1203/1203، Vitest 715/715، پروب زنده 39/39؛ `test:plan-consistency` کامل نشد (11/109، صریحاً PASS نیست) و چک plan-consistency سبز است. خودم اجرا کردم: `check:architecture` و `check:growth-cap` سبز، تست هدفمند `phase6-fix2-{server,client}` ‏22/22، بازحساب گراف بودجه و چرخه‌ها.

## بسته‌شده‌های واقعی (شاهد خودم)

- **D1 پارسر جهت، سه فرم نام‌برده:** `scripts/check-architecture.mjs:64-76` هر سه فرم `use JaamStoreCore\Api;`، گروهی `use JaamStoreCore\{Api\RestGuard};` و رشته‌ای تک/دوبل‌بک‌اسلش را لبه می‌کند؛ تست منفی پارسر-سطح با فیکسچر هست (`tests/js/phase6-fix2-server.test.mjs:41-63`، چهار فرم + تشخیص چرخه). گراف واقعی: `Session→∅`، `Orders→{Catalog,Options,Pricing,Roles,Security,Session}`، `Notifications→{Options,Orders,Roles}`، `Api→{Catalog,Migration,Orders,Security,Session,Support}`؛ زیرگراف فاز ۶ بی‌چرخه و سه لبهٔ ممنوع صفر.
- **D2 هاب‌های growth-cap و re-ratchetها:** هر شش هاب دقیقاً delta=0 با اندازهٔ واقعی: archive-render 355، main 283، toast 284، modal 291، megamenu 210، WooCompat 278 (`scripts/growth-cap-baseline.json:164-169`). re-ratchetهای کلاینت هم دقیق و در note با دلیل ثبت شده‌اند: compare-tray 191→195، orders 765→777، compare 346→352، ClientConfig 102→135 (`:122,157-159`)؛ هیچ baseline دیگری بالا نرفته، مجموع 167 فایل، گیت سبز. Enqueue همچنان 1714 = 1664+50 (حاشیه صفر، compliant، ریسک ثبت‌شده).
- **D3 بودجهٔ گراف چانک:** تست حالا first-load را گراف ایستا + گراف Store/tray و lazy/نشست را گراف dedup‌شده نسبت به بار اول می‌سنجد، با اثبات مکانیزم (picker گرافش compare-store/catalog-client دارد و از فایل بزرگ‌تر است؛ گراف ایستا main در مرز dynamic می‌ایستد) و قفل حاشیه ≥448 برای archive/single/**wishlist** (`tests/js/phase6-fix2-client.test.mjs:728-853`). بازحساب خودم (gzip مینیفای، سقف‌ها عوض نشده‌اند): archive ‏22045/22528 حاشیه 483، single ‏21634/22528 حاشیه 894، wishlist ‏20031/20480 حاشیه 449 (فقط ۱ بایت بالای قفل 448 — تنگ ولی قفل‌شده)، home 18737، daily 20746، compare 18007، orders 18204، content 7210؛ حاشیهٔ نشست: compare 326، orders 355، archive 402، single 409، wishlist 428. هیچ سقف route/session/lazy بالا نرفته.

## نقص‌های اثبات‌شدهٔ باز (هر سه ارزان و بدون تغییر رفتار)

### E1. پارسر جهت PHP به بزرگی/کوچکی حروف حساس است، PHP نیست
regexهای `check-architecture.mjs:64-76` پرچم `i` ندارند و نام ماژول canonical نمی‌شود، درحالی‌که نام کلاس/namespace در PHP case-insensitive است و هیچ lint سبکی در repo نیست. فیکسچر خودم: `use jaamstorecore\api\restguard;` و `class_exists('jaamstorecore\\api\\restguard')` هیچ لبه‌ای نمی‌سازند؛ `use JaamStoreCore\API\RestGuard;` لبهٔ `API` و گروهی `{api\RestGuard}` لبهٔ `api` می‌سازد که چک لبهٔ ممنوع (`:197-204`، `has('Api')`) و `moduleCycles` با subset حساس‌به‌حروف هر دو از دست می‌دهند — یعنی Session→Api با حروف کوچک امروز سبز می‌ماند، دقیقاً همان سوراخ D1 در فرم چهارم. اصلاح: `i` + canonicalize نام ماژول نسبت به فهرست ماژول‌ها + فیکسچر منفی حروف کوچک/بزرگ.

### E2. گراف بودجهٔ JS فقط import تک‌کوتیشنی را می‌بیند
regexهای گراف در `tests/js/phase6-fix2-client.test.mjs:738-741` فقط `'...'` می‌گیرند و هیچ lint کوتیشنی نیست؛ با همان regexها اثبات شد `import x from "./heavy.js"` و `import("./heavy.js")` صفر لبه می‌دهند (تک‌کوتیشن ۱). یعنی import تازهٔ دوبل‌کوتیشنی در هر چانک lazy فردا از سقف چانک و نشست فرار می‌کند — همان سوراخ D3. (گارد چرخهٔ JS در `check-architecture.mjs:170` هم همین کوری را دارد.) اصلاح: کلاس کوتیشن `['"]` در هر دو regex + فیکسچر/اثبات مکانیزم دوبل‌کوتیشن.

### E3. birth-cap «همهٔ فایل‌های فاز ۶» هنوز کامل نیست
از 65 فایل تازهٔ فاز ۶ (نسبت به 3a12a0d) فقط 43 تا در baseline‌اند؛ 22 فایل بی‌کپ مانده‌اند، از جمله منطق هستهٔ `Catalog/ComparisonBoard.php` ‏453 خط و `Catalog/SpecCanonicalizer.php` ‏136 خط و قالب سفارشی `page-templates/template-compare.php` ‏302 خط (بقیه عمدتاً overrideهای Woo و قالب‌های کوچک‌اند) — درحالی‌که اصلاح خواسته‌شدهٔ دور ۲ birth-cap همهٔ فایل‌های فاز ۶ بود و فایل‌های Catalog/قالب‌های مشابه کپ دارند. رشد +500 خطی ComparisonBoard امروز سبز می‌ماند. اصلاح: کپ هر 22 فایل در اندازهٔ فعلی delta=0، یا معافیت مکتوب overrideهای Woo با دلیل/مالک/مهلت در note و کپ بقیه.

## carry صریح (PASS نیستند، به‌تنهایی رأی نه ندادند)
سیم‌کشی تخت `jaamstore-core.php` ‏814 خط (ثبت دستی، مهلت ورود فاز ۸)؛ چرخه‌های قدیمی گراف کامل — بازحساب خودم هنوز چرخه دارد (مثل `Catalog↔Api`، `Catalog↔Options`، `Orders→…→Notifications→Orders`)، پس ادعای صادقانه فقط «زیرگراف فاز ۶ بی‌چرخه» است و گسترش گارد کار فاز ۸ می‌ماند؛ پوشش PHP (بدون درایور)، دیف بصری T17/T31 + هشدار manifest، CWV اندازه‌گیری‌نشده، گیت G6 قرمز + هفت تصمیم مالک، و `test:plan-consistency` ناتمام (11/109).

## وضعیت بندهای دور ۳ این صندلی
D1 سه فرم بسته، فرم حروف‌کوچک باز (E1)؛ D2 هاب‌ها و re-ratchetها بسته، birth-cap کامل باز (E3)؛ D3 گراف و قفل حاشیه بسته، دوبل‌کوتیشن باز (E2). هر سه اصلاح کوچک‌اند؛ بعد از آن‌ها از این صندلی مانعی برای >9.5 نمی‌ماند.
