# ممیزی تأییدی دور ۵ فاز ۳ — متخصص ارشد وردپرس/ووکامرس

- مبنا: HEAD `46ec8c3`. خوانده شد: `fix-round-4/STATUS.md`؛
  دور ۴ همین صندلی 9.6/بله بود، با نقص جدیدِ لاگ بدون throttle.
- راستی‌آزمایی من: diff ‏`d90294a..46ec8c3` خوانده شد؛
  `php -l` هسته و `PriceGuardClassicArchive.php` سالم؛
  PHPUnit هدفمند Fix4+Fix3 ‏**OK 34/100**. کد تغییر نکرد.

## نمره و رأی

**نمره: 9.7/10 — رأی تکمیل فاز: بله.**

نقص دور ۴ این صندلی بسته است: لاگ گارد قالب در
`jaamstore-core.php` حالا زیر همان throttle ساعتیِ transient
است (کلید template|version، یک خط در ساعت؛ قالب ناسازگارِ
ایستاده دیگر لاگ را پر نمی‌کند). دو اوراکل دیگر هم درست
سیم‌کشی شده‌اند: HEAD در `guardRestPreDispatch` کنار GET
مسلح می‌شود (هدر `X-WP-Total` دیگر باینری‌سرچ نمی‌دهد) و
آرشیو کلاسیک با seam جدید `PriceGuardClassicArchive`
(`pre_get_posts` در PHP_INT_MAX، فقط کوئری اصلی محصول/
`wc_query=product_query`، با min/max_price یا orderby=price*
و معافیت `edit_products`) همان حذف پیش‌کوئری را می‌گیرد؛
شاهد زنده هدفمند 6/6 و کامل 101 PASS/0 FAIL/1 SKIP در
STATUS ثبت است.

## نقص اثبات‌شده باقی‌مانده (فقط جزئی، هیچ‌کدام مسدودکننده نیست)

1. بدهی دور ۳ سر جاست: فیلتر `jaam_catalog_backfill_chunk` در
   سازنده خوانده می‌شود پیش از لود قالب؛ flush صف
   `IndexQueue` ‏re-entrant نیست — گم نمی‌شود، تا هوک بعد می‌ماند.
2. `classicOracleArmed` پس از کوئری خلع‌سلاح نمی‌شود (برخلاف
   مسیر REST)؛ در همان درخواست، کوئری محصول بعدی با همان
   object-id بازیافتی ممکن است بیش‌ازحد حذف کند — جهت امنِ
   حریم خصوصی است، فقط دقت نمایش.
3. شاهد/کاغذبازی ناتمام (نه نقص کد محصول): multisite زنده و
   CI e2e ‏SKIP محیطی؛ یک تست دفتریِ ازپیش‌موجود
   (`Phase3Fix2DTest::testLedgerArithmeticAndRows`) در PHPUnit
   کامل قرمز است و تصمیمش با یکپارچه‌ساز/مالک است.
