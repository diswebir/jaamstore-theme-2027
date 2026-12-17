# assets-src — اصل‌های بیرون بسته انتشار قالب

اصل‌های `served_original: false` مانیفست دارایی (`plan/00/assets-manifest.json`)
فقط اینجا زندگی می‌کنند و هرگز روی وب سرو نمی‌شوند؛ نسخه سرو‌شده فقط
مشتق WebP سازنده `scripts/build-image-derivatives.mjs` در `assets/images/`
است. سازنده هیچ fallbackای به `refrence/public/` ندارد: اصل گمشده یا
ناهماهنگ با sha256 مانیفست یعنی شکست بیلد (دور اصلاح ۳).

۱۱ اصل مورد انتظار:

- `store/studio.webp`
- `fallbacks/category-tech.png`
- `fallbacks/hero-phones.png`
- `fallbacks/pro-studio.jpg`
- `fallbacks/product-buds.png`
- `fallbacks/product-iphone.png`
- `fallbacks/product-laptop.png`
- `fallbacks/product-powerbank.png`
- `fallbacks/product-samsung.png`
- `fallbacks/product-watch.png`
- `fallbacks/product-xiaomi.png`

هر اصل بایت‌به‌بایت برابر فایل متناظر رفرنس است و سازنده sha256 آن را با
مانیفست مقابله می‌کند؛ اصل داخل بسته انتشار قالب (`assets/images/`) حضور
ندارد و گام CI سازنده همین را هم assert می‌کند.
