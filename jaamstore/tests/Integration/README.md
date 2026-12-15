# Integration tests — فعال‌سازی در فاز ۵/۶

این پوشه فعلاً فقط راهنما دارد. تست‌های یکپارچه (WP_UnitTestCase) در فاز ۵ (صفحه اصلی/فروشگاه) و فاز ۶ (سبد/سفارش) نوشته می‌شوند و به نصب وردپرس تست (`WP_TESTS_DIR`) نیاز دارند:

- `CollectionQueryIntegrationTest`: کوئری واقعی روی محصول تست ووکامرسی (زندگانی, in_stock, has_image, جستجو با ایندکس `_jaam_search_index`, فیلتر برند/ظرفیت, مرتب‌سازی).
- `OptionsPageIntegrationTest`: ذخیره AJAX هر تب با نانس معتبر/نامعتبر و capability ناکافی.
- `ServicePagesIntegrationTest`: ذخیره FAQ/قوانین/مجوزها/تماس بدون پاک‌شدن داده قالب دیگر.

در فازهای ۱ تا ۳ فقط تست‌های Unit خالص نوشته شده‌اند (طبق پلن: اجرا با خود کاربر).
