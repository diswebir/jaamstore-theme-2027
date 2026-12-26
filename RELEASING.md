# راهنمای نسخه‌گذاری و انتشار قالب جم استور

این مخزن از استاندارد **[Semantic Versioning 2.0.0](https://semver.org/spec/v2.0.0.html)** و **[Keep a Changelog 1.1.0](https://keepachangelog.com/en/1.1.0/)** پیروی می‌کند.

## منبع واحد حقیقت نسخه (Single Source of Truth)

فایل `wp-content/themes/jaamstore/style.css` (خط `Version:`) تنها منبع اصلی نسخهٔ قالب است.  
ابزارهای `tools/theme-pot.py`، `tools/check-version.mjs`، `tools/bump-version.mjs` و گردش‌کار گیت‌هاب اکشن همگی نسخه را از این فایل می‌خوانند.

> افزونهٔ همراه `jaamstore-orders` (`wp-content/plugins/jaamstore-orders/jaamstore-orders.php`) نسخهٔ مستقل خود را دارد و همراه قالب تغییر نمی‌کند.

## قواعد افزایش نسخه (SemVer)

- **PATCH (`1.2.x`)**: فقط رفع خطا (Bug fix) یا بهبود امنیتی سازگار با نسخهٔ قبل.
- **MINOR (`1.x.0`)**: افزودن قابلیت جدید با حفظ سازگاری کامل با تنظیمات و قالب‌های قبلی.
- **MAJOR (`x.0.0`)**: تغییرات ناسازگار (مثل بالا بردن حداقل نسخهٔ PHP/WP/WC یا تغییر ساختار ناسازگار تنظیمات).
- **Pre-release (`1.3.0-rc.1` / `1.3.0-beta.1`)**: به‌صورت خودکار در GitHub Releases با برچسب `Pre-release` منتشر می‌شود.

## فرایند انتشار نسخهٔ جدید

1. **افزایش نسخه و همگام‌سازی ترجمه‌ها و Changelog:**

   ```bash
   node tools/bump-version.mjs patch   # یا minor | major | 1.3.0-rc.1
   ```

   این اسکریپت به‌طور خودکار:
   - `Version:` را در `wp-content/themes/jaamstore/style.css` به‌روز می‌کند.
   - `Project-Id-Version:` را در `languages/fa_IR.po` همگام می‌کند.
   - `languages/jaamstore.pot` و `languages/fa_IR.mo` را بازسازی می‌کند.
   - بخش `[Unreleased]` را در `CHANGELOG.md` به نسخهٔ جدید با تاریخ روز منتقل می‌کند.

2. **تکمیل یادداشت‌های انتشار در `CHANGELOG.md`** (در صورت نیاز).

3. **بررسی محلی ثبات نسخه:**

   ```bash
   node tools/check-version.mjs
   ```

4. **کامیت، تگ و پوش:**

   ```bash
   git add -- wp-content/themes/jaamstore/style.css wp-content/themes/jaamstore/languages CHANGELOG.md
   git commit -m "Release v1.2.1"
   git tag -a v1.2.1 -m "JaamStore v1.2.1"
   git push origin main --follow-tags
   ```

## اتفاقاتی که در GitHub Actions می‌افتد

- روی هر `push`، `pull_request` و `workflow_dispatch`:
  - بررسی نسخه (`tools/check-version.mjs`) و تطابق `fa_IR.mo` و `jaamstore.pot`
  - `php -l`، `node --check`، بازسازی و مقایسهٔ CSS فشرده، `PHPCS (WordPress-Core & Security)` و `PHPStan level 6`
  - تست‌های واحد، کاتالوگ، ترجمه، بسته‌بندی، و تست‌های کامل WordPress/WooCommerce روی هر دو ماتریس **PHP 8.2 / WP 6.6 / WC 9.4.3** و **PHP 8.4 / WP 7.2 / WC 11.3.2** (شامل Elementor، Yoast، Rank Math، race test، Playwright و ممیزی DOM)
  - ساخت و راستی‌آزمایی `jaamstore-<version>.zip` و `jaamstore-<version>.zip.sha256` و آپلود به‌عنوان artifact (نگهداری ۳۰ روزه)
  - در صورت خطا در هر job، لاگ‌های دیباگ به‌صورت artifact آپلود می‌شوند (نگهداری ۷ روزه)
- روی پوش تگ `vX.Y.Z` (فقط پس از **سبز شدن کامل** همهٔ تست‌های ماتریس `checks`):
  - تطابق دقیق تگ با `style.css` (`v<version>`) کنترل می‌شود.
  - فایل زیپ آمادهٔ نصب روی وردپرس با نام `jaamstore-<version>.zip` (پوشهٔ داخلی دقیقاً `jaamstore/`) ساخته و با `unzip -tq` و بررسی نسخهٔ `style.css` داخل زیپ تأیید می‌شود.
  - فایل هش `jaamstore-<version>.zip.sha256` تولید می‌شود.
  - یادداشت‌های انتشار از `CHANGELOG.md` استخراج شده و نسخه به‌صورت خودکار در بخش **GitHub Releases** منتشر می‌شود.
