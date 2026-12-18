# ممیزی دور ۱۰ فاز ۳ — امنیت/AppSec (تأییدی نهایی)

- مبنا: HEAD `c25f03d`؛ `fix-round-9/STATUS.md`. شواهد زندهٔ
  ثبت‌شده را قبول دارم (هدفمند 4/4، کامل 104/104، ۱ SKIP
  multisite)؛ خودم زدم: `Phase3Fix9Test` OK ‏4/12.

## نمره و رأی

**نمره: 8.5/10 — رأی تکمیل فاز ۳ از منظر امنیت: نه، تا یک
اصلاح ارزان.** fix9 نشت `_fields=id,prices` grouped را واقعاً
بسته است، ولی حذف خودِ `id` از `_fields` همان نشت را برای
**هر** محصول inquiry (نه فقط grouped) برمی‌گرداند؛ نقص
اثبات‌شده و مانع تکمیل.

## تأیید fix9

- `groupedChildIds` (`PriceGuardStoreTransform.php:46-63`):
  گیت `type` و پارامتر metaFallback حذف؛ fallback متای
  `_children` برای هر نود id‌دار با لیست خالی. فراخوان‌های
  prepare/کاتالوگ/on-sale به امضای جدید به‌روز شده‌اند.
  کنترل خودم: نود `{id:10,prices}` با فرزند inquiry تمیز شد.

## دورزدن تازه — `_fields` بدون `id` (اثبات‌شده)

هسته `rest_filter_response_fields` را روی `rest_post_dispatch`
با اولویت ۱۰ اجرا می‌کند (`wp-includes/rest-api.php:254`)،
گارد روی `PHP_INT_MAX` است؛ نه وو Store و نه کاتالوگ
`data_processing.fields` را خاموش نکرده‌اند. پس درخواست عمومی
بدون احراز هویت:

```
GET /wp-json/wc/store/v1/products/<id>?_fields=prices
GET /wp-json/wc/store/v1/products?_fields=prices
```

نود `{prices:{price,regular_price,sale_price,price_range}}`
بدون id به گارد می‌رسد. `nodeKind`
(`PriceGuardNodeKeys.php:33-109`) بدون id نه product است نه
collection (کانتینر prices از collection مستثناست: خط 44-50)،
پس `other` و دست‌نخورده رد می‌شود — قیمت دقیق inquiry و
تجمیعی grouped هر دو. در مسیر تکی، id در URL است؛ انتساب
قیمت به محصول قطعی است.

اثبات اجرایی خودم (stubهای تست، `_children=[11]`، فرزند 11
inquiry، قیمت نشانگر `765432100`): کنترل `{id,prices}` تمیز؛
`{prices}` لیست/تکی، `{prices:{price}}`، `{price_html}`، سبد
`{items:[{prices,totals}],totals}` بدون id آیتم (جمع سبد هم
می‌ماند، چون آیتمی حذف نشده تا totals خنثی شود) و کاتالوگ
`_fields=price.price_toman` (`{price:{price_toman}}`:
`isInquiryDto` بدون `is_inquiry` و با price_toman غیرnull
false است، `PriceGuardRestDispatch.php:216-230`) — هر شش LEAK.

سطوح دیگر امن‌اند: prepareهای wc/v3 و wp/v2 قبل از فیلتر
`_fields` روی شیء کامل اجرا می‌شوند؛ اوراکل در سطح کوئری است.

اصلاح لازم (ارزان): scrub گارد یک بار هم **قبل** از فیلتر
fields (اولویت <10 روی همان `rest_post_dispatch`، نود کامل
id‌دار) اجرا شود و پاس `PHP_INT_MAX` بماند — `_fields` فقط
کلید کم می‌کند، پس زیرمجموعهٔ دادهٔ تمیزشده امن است و scrub
idempotent است. (جایگزین: fail-closed روی نود قیمت‌دار
بی-id؛ ولی قیمت محصول عادی در `_fields=prices` را هم
می‌کشد.) بعد پروب زندهٔ `_fields=prices` و
`_fields=price.price_toman` سبز شود. تا آن‌وقت رأی من نه
است، هرچند بقیهٔ فاز از منظر امنیت کامل است.

## پذیرفته/بازِ قبلی (تغییر نکرده)

فیلتر پلاگین بعد از PHP_INT_MAX؛ عنوان آیتم حذف‌شده در پیام
سبد؛ معافیت ویرایشگر (بازبینی با page-cache)؛ multisite و
CI e2e ‏SKIP ‏(T47 partial).
