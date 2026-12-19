# ممیزی تأییدی امنیت فاز ۵ — دور ۴ (HEAD `a2337b7`)

**نمره: 9.7/10 — رأی تکمیل کد فاز ۵ از این صندلی: YES**
(نقص اثبات‌شدهٔ دور ۳ بسته است؛ نقص اثبات‌شدهٔ تازه‌ای پیدا نشد.
carry ‏C1–C9 نه PASS و گیت G5 قرمز می‌ماند؛ تکمیل کد ≠ پاس گیت.)

## راستی‌آزمایی بستن دور ۳

- **منبع واحد بازگشتی:** حالت resolveشدهٔ grouped حالا تجمیع همهٔ
  نواده‌هاست — `stateFromPost` (`StoreApiPriceGuard.php:346-348`)
  و مسیر آبجکت (`:425-427`) هر دو `descendantBad(childrenOf)`
  (`PriceGuardGroupedState.php:163-178`) را صدا می‌زنند و حالت هر
  فرزند خودش تجمیعی است؛ چرخه/عمق≥۳۲ در `resolveStates:251-261`
  fail-closed و الماس تمیز دیوار نمی‌خورد (کش حالت). `public`
  مال خود محصول می‌ماند (برچسب استعلامی، نه حذف از لیست).
- **Store/cart/checkout:** `groupedChildState`
  (`PriceGuardStoreTransform.php:73-82`) به `groupedDescendants`
  (`PriceGuardGroupedState.php:92-131`) می‌رود: بازگشت روی
  `_children`، visited مسیری (الماس سالم، چرخه/خودچرخه/عمق>۳۲/
  بودجهٔ ۱۰۲۴ fail-closed)، حالت گمشده fail-closed،
  hidden/search-only در هر عمق inquiry. `collectIds` با
  `expandDescendantIds:139-152` ترانزیتیو گسترش می‌یابد تا
  resolver سفارشی هم نوه را بگیرد؛ شناسهٔ همهٔ نواده‌ها برای
  جمع‌آوری مقادیر قیمت برمی‌گردد (wc prepare:
  `PriceGuardCartWc.php:217-226`). سبد/checkout
  (`PriceGuardStoreTransform.php:188-197,255-258`) و validate/
  purchasable (`PriceGuardCartWc.php:32,56,79,107`) همه از همین
  قیف می‌گذرند.
- **on-sale کلاسیک:** `classicExcludeBadMeta`
  (`PriceGuardClassicArchive.php:340-350`) هم حالت تجمیعی و هم
  `groupedChildState` بازگشتی را چک می‌کند.
- **اوراکل SQL:** `groupedBadChildExclusion`
  (`PriceGuardGroupedState.php:189-203`) بدِ عمق ۱ تا ۴ را حذف و
  زنجیرهٔ رسیده به عمق ۵ را بی‌قید حذف می‌کند (fail-closed؛
  هیچ عمقی اوراکل نمی‌دهد). مصرف: `oracleExclusion`
  (`PriceGuardClassicArchive.php:59`) و کران ویجت
  (`guardPriceFilterSql:299`). LIKE هر دو شکل int/string
  سریالایز را می‌گیرد و `;` جلوی تطابق پیشوندی (۳۱ در برابر
  ۳۱۰) را می‌گیرد.
- **ایندکس جدّها:** `enqueueGroupedParents`
  (`IndexHooks.php:120-140`) BFS روی `groupedParentIds`
  (`IndexWooSource.php:197-214`) با visited و سقف ۵۱۲؛ از
  onProduct/onTrash/onStatusChange/onMeta/onObjectTerms صدا
  زده می‌شود.
- **سطح جاافتادهٔ دیگر پیدا نشد:** همهٔ مصرف‌کننده‌های حالت
  (Store، سبد، wc/v3، core prepare، feed، DTO کاتالوگ
  `PriceGuardRestDispatch.php:202`، کلاسیک HTML/structured/
  variation) از `resolveStates`/`stateFromObject`/
  `groupedChildState` می‌گذرند که هر سه حالا بازگشتی‌اند؛
  `get_children` باقی‌مانده variable یا دیوار بازگشتی تک‌محصول
  است (تک‌محصول grouped دیواری: لیست فرزند اصلاً رندر نمی‌شود،
  `single-product.php:82-91`). فرزند variable: `childrenOf`
  (`PriceGuardGroupedState.php:19-41`) variationها را وارد
  قضاوت grouped نمی‌کند (قیمتش از variationهای مرئی است) ولی
  خودِ فرزند variable اگر inquiry/hidden/search-only باشد
  جدّ را دیوار می‌کند.

## شواهد خودم (زنده اجرا نشد)

- PHPUnit هدفمند `Phase5Fix3Test`: **6/6، 50 assertion** سبز
  (PHP قابل‌حمل).
- پروب مستقل روی خود کلاس (stub هم‌رفتار با WP): **14/14** —
  زنجیرهٔ عمق ۶ (resolve و Store، sentinel صفر)، شکل
  `_fields=id,prices` بدون type/grouped_items، اکسپلویت دور ۳
  با resolver سفارشی (نوه به resolver رسید، sentinel صفر)،
  الماس تمیز دیوار نخورد و قیمتش ماند، الماس آلوده دیوار خورد،
  خودچرخه fail-closed، variable با variation درفت دیوار نخورد،
  آیتم سبد تودرتو حذف و totals خنثی، شکل SQL (۵ سطح
  NOT EXISTS، شرط بد ×۴، عمق ۵ بی‌قید، هر دو فرم LIKE).
- پروب زندهٔ 26/26 (`fix-round-3/live-probe.txt`) سند پذیرفته
  شد، اجرا نشد؛ این بار سطح‌های Store تک/لیست، رد سبد Store،
  اوراکل SQL مرتب‌سازی و کران ویجت، on-sale کلاسیک و ایندکس
  مجدد جدّ پس از flip نوه را واقعاً می‌سنجد و sentinel همه‌جا
  صفر است.

## باقی‌مانده‌های کم (غیرمسدود، اثبات‌شده نیستند)

- اوراکل SQL فرزند `_children` بدون ردیف post را نمی‌بیند
  (در کد و STATUS صریح ثبت است)؛ همهٔ سطوح PHP fail-closed
  هستند و مبلغ فرزند گمشده در تجمیع هم نیست، پس اوراکل فقط
  حضور والد در کوئری قیمت‌محور است، نه مبلغ استعلامی.
- تغییر مستقیم متای `_children`/`_visibility` (بدون ذخیرهٔ
  محصول) ایندکس جدّها را تحریک نمی‌کند (`IndexHooks.php:15-19`
  این دو کلید را ندارد)؛ مسیر عادی Woo از
  `woocommerce_update_product` پوشش دارد. هم‌خانوادهٔ نکتهٔ
  کم دور ۳.
- BFS ایندکس به‌ازای هر جدّ یک LIKE روی `meta_value` می‌زند؛
  در مقیاس فروشگاه کوچک بی‌اثر، در درخت grouped بزرگ هزینهٔ
  ذخیره را بالا می‌برد (فقط کارایی).

## رأی

نقص اثبات‌شدهٔ مانده از این صندلی: **نه**. تکمیل کد فاز ۵ از
صندلی امنیت: **YES**. ‏C1–C9 طبق دفتر باز و نه PASS؛ G5 قرمز؛
این رأی پاس گیت یا اجازهٔ لانچ نیست.
