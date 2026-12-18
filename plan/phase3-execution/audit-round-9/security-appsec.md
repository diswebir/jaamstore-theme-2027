# ممیزی دور ۹ فاز ۳ — امنیت/AppSec (تأییدی نهایی)

- مبنا: HEAD `6531893`؛ `fix-round-8/STATUS.md`. شواهد زندهٔ
  ثبت‌شده را قبول دارم (هدفمند 7/7، دودویی 0/31، کامل
  104/104، ۱ SKIP multisite)؛ خودم زدم: `Phase3Fix8Test`
  OK ‏6/27.

## نمره و رأی

**نمره: 8.8/10 — رأی تکمیل فاز ۳ از منظر امنیت: نه، تا یک
اصلاح ارزان.** fix8 نشت grouped دور ۸ را روی همهٔ سطوح
آزموده‌شده واقعاً بسته است، ولی همان نشت با یک پارامتر
عمومی `_fields` برمی‌گردد؛ نقص اثبات‌شده است و طبق قاعدهٔ
«بدون نقص اثبات‌شده» مانع تکمیل.

## تأیید fix8 (خواندن diff ‏`a71a935..6531893`)

- Store: `groupedChildIds/groupedChildState`
  (‏`PriceGuardStoreTransform.php:46-92`) آینهٔ
  `classicBadProduct` است؛ `collectIds` فرزندان را جمع
  می‌کند، والد بدفرزند `neutraliseProduct` و آیتم سبد حذف
  می‌شود؛ حالت گمشده fail-closed.
- prepare با `get_children()` شیء (نه فقط نود)، کاتالوگ در
  منبع (`isInquiry` والد grouped) و egress DTO با
  metaFallback، اوراکل مسلح و ویجت با
  `groupedBadChildExclusion` (توکن دقیق `i:<id>;` /
  `:"<id>";`، inquiry + hidden متا/term + غیرpublish)،
  on-sale با metaFallback، و re-index والد grouped هنگام
  تغییر فرزند — همه سر جاست. چک تازهٔ سالم: inquiry روی
  variation پیکربندی پشتیبانی‌شده نیست (متا context=product،
  منبع inquiry والد است) و range وو فقط فرزندان visible را
  می‌گیرد، پس variable+variation غیرعمومی نشت نیست.

## دورزدن تازه — `_fields` چک فرزند grouped را حذف می‌کند (اثبات‌شده)

گارد روی `rest_post_dispatch` با اولویت `PHP_INT_MAX` است
(‏`StoreApiPriceGuard.php:237`)، ولی هسته
`rest_filter_response_fields` را روی همان هوک با اولویت ۱۰
اجرا می‌کند (`wp-includes/rest-api.php:254`؛ نه وو Store و
نه گارد `data_processing.fields` را خاموش نکرده‌اند). پس
درخواست عمومی بدون احراز هویت:

```
GET /wp-json/wc/store/v1/products?_fields=id,prices
```

نود grouped را بدون `type` و بدون `grouped_products` به
گارد می‌رساند. آن‌وقت `groupedChildIds` نه لیستی دارد و نه
metaFallback (فقط با `type=grouped` یا فراخوان صریح:
`PriceGuardStoreTransform.php:58`)؛ `collectIds:114` و
`transform:191` هم بدون fallback صدا می‌زنند. حالت خود والد
عمومی/غیرinquiry است، پس `prices.price` و
`price_range.min/max_amount` — قیمت تجمیعی/دقیق فرزند
inquiry — دست‌نخورده می‌ماند. همین ریشه در آیتم سبد grouped
با `_fields=items.id,items.prices`. سطوح دیگر امن‌اند:
prepare شیءمحور، کاتالوگ/on-sale با metaFallback، اوراکل
در سطح کوئری.

اثبات اجرایی خودم (stubهای تست، متای `_children=[11]` و
فرزند 11 inquiry): نود کامل (type+grouped_items) تمیز شد،
نود بعد از `_fields=id,prices,on_sale` قیمت
`765432100` را در هر پنج فیلد نگه داشت — LEAK.

اصلاح لازم (ارزان): در `groupedChildIds` وقتی لیست خالی
است، fallback متای `_children` برای هر نود id‌دار
product/cart_item اجرا شود (حذف گیت `type`)؛ `collectIds`
خودبه‌خود فرزندان را جمع می‌کند. بعد پروب زندهٔ grouped با
`_fields=id,prices` (لیست/تکی/سبد) سبز شود. تا آن‌وقت رأی
من نه است، هرچند بقیهٔ فاز از منظر امنیت کامل است.

## پذیرفته/بازِ قبلی (تغییر نکرده)

فیلتر پلاگین بعد از PHP_INT_MAX؛ عنوان آیتم حذف‌شده در پیام
سبد؛ معافیت ویرایشگر (بازبینی با page-cache)؛ multisite و
CI e2e ‏SKIP ‏(T47 partial).
