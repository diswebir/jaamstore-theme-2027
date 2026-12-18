# ممیزی دور ۳ فاز ۳ — QA/تست (لاغر)

- مبنا: HEAD `466f47a`. خوانده شد: `audit-round-2/qa-test.md` (8.6) و `fix-round-2/E-integration.md` + خروجی خام `live-output.txt` و `stampede.json`.
- شواهد داده‌شده: PHPUnit ‏942/15942، Vitest سبز، زنده 94/94 با 1 SKIP (multisite). راستی‌آزمایی خودم: Phase3C تکی 20 تست/272 assertion سبز؛ YAML workflow سالم؛ grep گیت e2e.

## نمره و رأی

**9.3/10 — رأی: نه (زیر آستانه ۹٫۵).**

بیشتر remaining دور ۲ واقعاً بسته شده و در خروجی خام قابل دیدن است: ماتریس زنده bulk-edit و CSV (insert/update-by-sku/قیمت ایندکس)، بک‌فیل ۷۵۲ با kill وسط چانک دوم + revive + dedupe اجرای دوم (gen_sum ثابت)، rename ترم >۵۰۰، self-heal جدول، rollback MySQL، uninstall با residue صفر، خروجی خام زنده داخل ریپو، stampede ‏۱۰۰ پروسه‌ای هر دو حالت، و جاب `e2e-partials` در workflow با env واقعی و ضد skip خاموش. جهش از 8.6 واقعی است.

## نقص‌های اثبات‌شده (فقط همین‌ها)

1. **سه PASS زنده بدون assert معنایی — عدد 94/94 باد کرده است:**
   - تسویه: `tests/live/phase3-live-probe.py:490` فقط `s1 in (200,201,400,409)` را چک می‌کند؛ تلاش دوم اصلاً assert نمی‌شود. خروجی خام: هر دو 400 `missing_payment_method` — مسیر ۴۰۹ واقعی/عدم تکرار سفارش هنوز اثبات نشده (remaining دور ۲، بند ۶).
   - RSS: `phase3-live-probe.py:383` فقط `s == 200`؛ نشت قیمت در بدنه فید grep نمی‌شود (خود متن PASS می‌گوید «integrator: grep…»).
   - collection-data: `phase3-live-probe.py:378` فقط `s == 200`؛ null بودن price_range برای دسته استعلامی چک نمی‌شود.
2. **جاب e2e-partials در CI هرگز اجرا نشده** — خود E-integration صادقانه نوشته «CI e2e job not actually run in CI». workflow از نظر YAML سالم و منطق ضد-skip درست است، ولی T47 هنوز در هیچ اجرای خودکار واقعی سبز نشده؛ یک اجرای CI لازم است تا گیت اثبات شود.
3. **multisite زنده SKIP** — تنها SKIP خروجی خام؛ گارد multisite روی نصب واقعی تمرین نشده (محیطی و صادقانه ثبت شده، ولی اثبات نیست).
4. **stampede حالت transient در holder-crash از بودجه p95 رد شده** — `stampede.json`: p95=588ms (و cold ‏299.9ms) در برابر سقف انتظار 150ms؛ خود E هم «p95 over budget (degraded mode)» نوشته. حالت object سالم است (cold p95=128.7ms، computes=1). رفتار degrade درست است، بودجه زمانی در حالت transient اثبات نشده.

## جمع‌بندی

نقص محصولی اثبات‌شده‌ای در سوئیت/زنده نیست (0 FAIL واقعی در چک‌های معنایی)؛ آنچه مانده اثبات گیت است: سه assert ضعیف پروب، یک اجرای واقعی CI، multisite و بودجه p95 transient. تا این‌ها، سقف QA ‏9.3 است و رأی نه.
