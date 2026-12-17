<?php
/**
 * Lucide icon registry data (JS-P1-T29).
 *
 * Source: lucide-react 1.91.0 (exact version pinned in refrence/package-lock.json;
 * refrence/package.json declares ^1.91.0), ISC licence (see package LICENSE).
 * Icon list = every lucide-react import in refrence/src EXCEPT icons used only by
 * demo surfaces removed by README C3 (download-bar / telegram-sender):
 * alert-circle, copy, download, eye, eye-off, folder-archive, hash, key-round,
 * rotate-ccw, send, wifi are deliberately absent (unused in the theme).
 * Inner SVG node markup is copied verbatim from the package icon data.
 *
 * @return array<string, array{label: string, inner: string}>
 */
declare(strict_types=1);

return [
	'arrow-left' => ['label' => 'فلش چپ', 'inner' => '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>'],
	'arrow-right' => ['label' => 'فلش راست', 'inner' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>'],
	'arrow-right-left' => ['label' => 'مقایسه', 'inner' => '<path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/>'],
	'arrow-up' => ['label' => 'فلش بالا', 'inner' => '<path d="m5 12 7-7 7 7"/><path d="M12 19V5"/>'],
	'arrow-up-down' => ['label' => 'مرتب‌سازی', 'inner' => '<path d="m21 16-4 4-4-4"/><path d="M17 20V4"/><path d="m3 8 4-4 4 4"/><path d="M7 4v16"/>'],
	'arrow-up-left' => ['label' => 'فلش بالا-چپ', 'inner' => '<path d="M7 17V7h10"/><path d="M17 17 7 7"/>'],
	'badge-check' => ['label' => 'نشان تأیید', 'inner' => '<path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76"/><path d="m16 9-5.5 5.5L8 12"/>'],
	'book-open' => ['label' => 'کتاب باز', 'inner' => '<path d="M12 5v16"/><path d="M20.001 19A2 2 0 0 0 22 17V5a2 2 0 0 0-1.999-2L16 3.002A5 5 0 0 0 12 5a5 5 0 0 0-4-2H4a2 2 0 0 0-2 2v12a2 2 0 0 0 1.999 2H8a5 5 0 0 1 4 2 5 5 0 0 1 4-2z"/>'],
	'calendar-days' => ['label' => 'تقویم', 'inner' => '<path d="M8 2v3"/><path d="M16 2v3"/><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M8 13h.01"/><path d="M12 13h.01"/><path d="M16 13h.01"/><path d="M8 17h.01"/><path d="M12 17h.01"/><path d="M16 17h.01"/>'],
	'check' => ['label' => 'تیک', 'inner' => '<path d="M20 6 9 17l-5-5"/>'],
	'chevron-down' => ['label' => 'بازشونده پایین', 'inner' => '<path d="m6 9 6 6 6-6"/>'],
	'chevron-left' => ['label' => 'جهت‌نما چپ', 'inner' => '<path d="m15 18-6-6 6-6"/>'],
	'chevron-right' => ['label' => 'جهت‌نما راست', 'inner' => '<path d="m9 18 6-6-6-6"/>'],
	'chevron-up' => ['label' => 'بازشونده بالا', 'inner' => '<path d="m18 15-6-6-6 6"/>'],
	'chevrons-left-right' => ['label' => 'کشیدن افقی', 'inner' => '<path d="m9 7-5 5 5 5"/><path d="m15 7 5 5-5 5"/>'],
	'circle-check-big' => ['label' => 'تأیید بزرگ', 'inner' => '<path d="M21.801 10A10 10 0 1 1 17 3.335"/><path d="m9 11 3 3L22 4"/>'],
	'clipboard' => ['label' => 'تخته‌یادداشت', 'inner' => '<rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>'],
	'clock-3' => ['label' => 'ساعت', 'inner' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6h4"/>'],
	'corner-down-left' => ['label' => 'ورود', 'inner' => '<path d="M20 4v7a4 4 0 0 1-4 4H4"/><path d="m9 10-5 5 5 5"/>'],
	'expand' => ['label' => 'بزرگ‌نمایی', 'inner' => '<path d="m15 15 6 6"/><path d="m15 9 6-6"/><path d="M21 16v5h-5"/><path d="M21 8V3h-5"/><path d="M3 16v5h5"/><path d="m3 21 6-6"/><path d="M3 8V3h5"/><path d="M9 9 3 3"/>'],
	'external-link' => ['label' => 'پیوند بیرونی', 'inner' => '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>'],
	'file-badge' => ['label' => 'مدرک', 'inner' => '<path d="M13 22h5a2 2 0 0 0 2-2V8a2.4 2.4 0 0 0-.706-1.706l-3.588-3.588A2.4 2.4 0 0 0 14 2H6a2 2 0 0 0-2 2v3.3"/><path d="M14 2v5a1 1 0 0 0 1 1h5"/><path d="m7.69 16.479 1.29 4.88a.5.5 0 0 1-.698.591l-1.843-.849a1 1 0 0 0-.879.001l-1.846.85a.5.5 0 0 1-.692-.593l1.29-4.88"/><circle cx="6" cy="14" r="3"/>'],
	'grid-2x2' => ['label' => 'شبکه', 'inner' => '<path d="M12 3v18"/><path d="M3 12h18"/><rect x="3" y="3" width="18" height="18" rx="2"/>'],
	'headphones' => ['label' => 'هدفون', 'inner' => '<path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3"/>'],
	'headset' => ['label' => 'پشتیبانی', 'inner' => '<path d="M3 11h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zm0 0a9 9 0 1 1 18 0m0 0v5a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2z"/><path d="M21 16v2a4 4 0 0 1-4 4h-5"/>'],
	'heart' => ['label' => 'علاقه‌مندی', 'inner' => '<path d="M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5"/>'],
	'home' => ['label' => 'خانه', 'inner' => '<path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>'],
	'info' => ['label' => 'اطلاعات', 'inner' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>'],
	'laptop' => ['label' => 'لپ‌تاپ', 'inner' => '<path d="M18 5a2 2 0 0 1 2 2v8.526a2 2 0 0 0 .212.897l1.068 2.127a1 1 0 0 1-.9 1.45H3.62a1 1 0 0 1-.9-1.45l1.068-2.127A2 2 0 0 0 4 15.526V7a2 2 0 0 1 2-2z"/><path d="M20.054 15.987H3.946"/>'],
	'layers' => ['label' => 'لایه‌ها', 'inner' => '<path d="M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83z"/><path d="M2 12a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 12"/><path d="M2 17a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 17"/>'],
	'layout-grid' => ['label' => 'همه دسته‌ها', 'inner' => '<rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/>'],
	'list' => ['label' => 'فهرست', 'inner' => '<path d="M3 5h.01"/><path d="M3 12h.01"/><path d="M3 19h.01"/><path d="M8 5h13"/><path d="M8 12h13"/><path d="M8 19h13"/>'],
	'list-filter' => ['label' => 'فیلتر فهرست', 'inner' => '<path d="M2 5h20"/><path d="M6 12h12"/><path d="M9 19h6"/>'],
	'loader-circle' => ['label' => 'در حال بارگذاری', 'inner' => '<path d="M21 12a9 9 0 1 1-6.219-8.56"/>'],
	'mail' => ['label' => 'ایمیل', 'inner' => '<path d="m22 7-8.991 5.727a2 2 0 0 1-2.009 0L2 7"/><rect x="2" y="4" width="20" height="16" rx="2"/>'],
	'map-pin' => ['label' => 'نشانی', 'inner' => '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>'],
	'menu' => ['label' => 'منو', 'inner' => '<path d="M4 5h16"/><path d="M4 12h16"/><path d="M4 19h16"/>'],
	'minus' => ['label' => 'کم کردن', 'inner' => '<path d="M5 12h14"/>'],
	'package-check' => ['label' => 'بسته تأییدشده', 'inner' => '<path d="M12 22V12"/><path d="m16 17 2 2 4-4"/><path d="M21 11.127V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.729l7 4a2 2 0 0 0 2 .001l1.32-.753"/><path d="M3.29 7 12 12l8.71-5"/><path d="m7.5 4.27 8.997 5.148"/>'],
	'phone' => ['label' => 'تلفن', 'inner' => '<path d="M13.832 16.568a1 1 0 0 0 1.213-.303l.355-.465A2 2 0 0 1 17 15h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2A18 18 0 0 1 2 4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v3a2 2 0 0 1-.8 1.6l-.468.351a1 1 0 0 0-.292 1.233 14 14 0 0 0 6.392 6.384"/>'],
	'plus' => ['label' => 'افزودن', 'inner' => '<path d="M5 12h14"/><path d="M12 5v14"/>'],
	'refresh-ccw' => ['label' => 'بازنشانی', 'inner' => '<path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/>'],
	'refresh-cw' => ['label' => 'به‌روزرسانی', 'inner' => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>'],
	'search' => ['label' => 'جستجو', 'inner' => '<path d="m21 21-4.34-4.34"/><circle cx="11" cy="11" r="8"/>'],
	'search-x' => ['label' => 'جستجوی بی‌نتیجه', 'inner' => '<path d="m13.5 8.5-5 5"/><path d="m8.5 8.5 5 5"/><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>'],
	'shield-check' => ['label' => 'ضمانت', 'inner' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>'],
	'shopping-bag' => ['label' => 'کیسه خرید', 'inner' => '<path d="M16 10a4 4 0 0 1-8 0"/><path d="M3.103 6.034h17.794"/><path d="M3.4 5.467a2 2 0 0 0-.4 1.2V20a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6.667a2 2 0 0 0-.4-1.2l-2-2.667A2 2 0 0 0 17 2H7a2 2 0 0 0-1.6.8z"/>'],
	'shopping-cart' => ['label' => 'سبد خرید', 'inner' => '<path d="m2.05 2.05 1.099-.028a1 1 0 0 1 1.008.815l2.69 14.347A1 1 0 0 0 7.83 18H18"/><path d="M4.563 5h16.435a1 1 0 0 1 .981 1.204l-1.026 6.226A2 2 0 0 1 18.962 14H6.25"/><circle cx="18" cy="20" r="2"/><circle cx="8" cy="20" r="2"/>'],
	'sliders-horizontal' => ['label' => 'فیلترها', 'inner' => '<path d="M10 5H3"/><path d="M12 19H3"/><path d="M14 3v4"/><path d="M16 17v4"/><path d="M21 12h-9"/><path d="M21 19h-5"/><path d="M21 5h-7"/><path d="M8 10v4"/><path d="M8 12H3"/>'],
	'smartphone' => ['label' => 'گوشی موبایل', 'inner' => '<rect x="6" y="2" width="12" height="20" rx="2" ry="2"/><path d="M12 18h.01"/>'],
	'sparkles' => ['label' => 'ویژه', 'inner' => '<path d="M11.017 2.814a1 1 0 0 1 1.966 0l1.051 5.558a2 2 0 0 0 1.594 1.594l5.558 1.051a1 1 0 0 1 0 1.966l-5.558 1.051a2 2 0 0 0-1.594 1.594l-1.051 5.558a1 1 0 0 1-1.966 0l-1.051-5.558a2 2 0 0 0-1.594-1.594l-5.558-1.051a1 1 0 0 1 0-1.966l5.558-1.051a2 2 0 0 0 1.594-1.594z"/><path d="M20 2v4"/><path d="M22 4h-4"/><circle cx="4" cy="20" r="2"/>'],
	'trash-2' => ['label' => 'حذف', 'inner' => '<path d="M10 11v6"/><path d="M14 11v6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>'],
	'trending-up' => ['label' => 'پربازدید', 'inner' => '<path d="M16 7h6v6"/><path d="m22 7-8.5 8.5-5-5L2 17"/>'],
	'truck' => ['label' => 'ارسال', 'inner' => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>'],
	'type' => ['label' => 'اندازه متن', 'inner' => '<path d="M12 4v16"/><path d="M4 7V5a1 1 0 0 1 1-1h14a1 1 0 0 1 1 1v2"/><path d="M9 20h6"/>'],
	'user-round' => ['label' => 'حساب کاربری', 'inner' => '<circle cx="12" cy="8" r="5"/><path d="M20 21a8 8 0 0 0-16 0"/>'],
	'wallet-cards' => ['label' => 'پرداخت', 'inner' => '<path d="M3 11h3.75a2 2 0 0 1 1.6.8l.45.6a4 4 0 0 0 6.4 0l.45-.6a2 2 0 0 1 1.6-.8H21"/><path d="M3 7h18"/><rect x="3" y="3" width="18" height="18" rx="2"/>'],
	'x' => ['label' => 'بستن', 'inner' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>'],
	'zap' => ['label' => 'سریع', 'inner' => '<path d="M15.914 4a1.5 1.5 0 0 0-2.474-1.561l-9 9A1.5 1.5 0 0 0 5.5 14h4.002a.5.5 0 0 1 .471.666L8.086 20a1.5 1.5 0 0 0 2.475 1.56l9-9A1.5 1.5 0 0 0 18.5 10h-3.997a.5.5 0 0 1-.472-.667z"/>'],
];
