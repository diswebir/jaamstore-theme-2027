<?php
/**
 * jaamstore — موتور آیکون‌های SVG (مجموعه Lucide)
 *
 * رندر ماژولار آیکون‌ها با stroke-width استاندارد رفرنس (۱.۸۵) برای استفاده
 * در فرانت‌اند و همچنین تولید لیست «انتخابگر آیکون» داشبورد کلاسیک ادمین
 * (هنگام ساخت آیتم مگامنو، اسلاید یا آیتم نوار مزایا).
 *
 * @package JaamStore
 */

namespace JaamStore\UI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Icons {

	/**
	 * مسیرهای SVG داخلی هر آیکون (Lucide — stroke based, 24×24).
	 *
	 * @var array<string, string>
	 */
	private const PATHS = [
		'AlertCircle' => '<circle cx="12" cy="12" r="10" /> <line x1="12" x2="12" y1="8" y2="12" /> <line x1="12" x2="12.01" y1="16" y2="16" />',
		'ArrowLeft' => '<path d="m12 19-7-7 7-7" /> <path d="M19 12H5" />',
		'ArrowRight' => '<path d="M5 12h14" /> <path d="m12 5 7 7-7 7" />',
		'ArrowRightLeft' => '<path d="m16 3 4 4-4 4" /> <path d="M20 7H4" /> <path d="m8 21-4-4 4-4" /> <path d="M4 17h16" />',
		'ArrowUp' => '<path d="m5 12 7-7 7 7" /> <path d="M12 19V5" />',
		'ArrowUpDown' => '<path d="m21 16-4 4-4-4" /> <path d="M17 20V4" /> <path d="m3 8 4-4 4 4" /> <path d="M7 4v16" />',
		'ArrowUpLeft' => '<path d="M7 17V7h10" /> <path d="M17 17 7 7" />',
		'BadgeCheck' => '<path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76" /> <path d="m16 9-5.5 5.5L8 12" />',
		'BookOpen' => '<path d="M12 5v16" /> <path d="M20.001 19A2 2 0 0 0 22 17V5a2 2 0 0 0-1.999-2L16 3.002A5 5 0 0 0 12 5a5 5 0 0 0-4-2H4a2 2 0 0 0-2 2v12a2 2 0 0 0 1.999 2H8a5 5 0 0 1 4 2 5 5 0 0 1 4-2z" />',
		'CalendarDays' => '<path d="M8 2v3" /> <path d="M16 2v3" /> <rect x="3" y="3" width="18" height="18" rx="2" /> <path d="M3 9h18" /> <path d="M8 13h.01" /> <path d="M12 13h.01" /> <path d="M16 13h.01" /> <path d="M8 17h.01" /> <path d="M12 17h.01" /> <path d="M16 17h.01" />',
		'Check' => '<path d="M20 6 9 17l-5-5" />',
		'ChevronDown' => '<path d="m6 9 6 6 6-6" />',
		'ChevronLeft' => '<path d="m15 18-6-6 6-6" />',
		'ChevronRight' => '<path d="m9 18 6-6-6-6" />',
		'ChevronUp' => '<path d="m18 15-6-6-6 6" />',
		'ChevronsLeftRight' => '<path d="m9 7-5 5 5 5" /> <path d="m15 7 5 5-5 5" />',
		'CircleCheckBig' => '<path d="M21.801 10A10 10 0 1 1 17 3.335" /> <path d="m9 11 3 3L22 4" />',
		'Clipboard' => '<rect width="8" height="4" x="8" y="2" rx="1" ry="1" /> <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />',
		'Clock3' => '<circle cx="12" cy="12" r="10" /> <path d="M12 6v6h4" />',
		'Copy' => '<rect width="14" height="14" x="8" y="8" rx="2" ry="2" /> <path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2" />',
		'CornerDownLeft' => '<path d="M20 4v7a4 4 0 0 1-4 4H4" /> <path d="m9 10-5 5 5 5" />',
		'Download' => '<path d="M12 15V3" /> <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" /> <path d="m7 10 5 5 5-5" />',
		'Expand' => '<path d="m15 15 6 6" /> <path d="m15 9 6-6" /> <path d="M21 16v5h-5" /> <path d="M21 8V3h-5" /> <path d="M3 16v5h5" /> <path d="m3 21 6-6" /> <path d="M3 8V3h5" /> <path d="M9 9 3 3" />',
		'ExternalLink' => '<path d="M15 3h6v6" /> <path d="M10 14 21 3" /> <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />',
		'Eye' => '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" /> <circle cx="12" cy="12" r="3" />',
		'EyeOff' => '<path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.8 10.8 0 0 1-1.444 2.49" /> <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242" /> <path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143" /> <path d="m2 2 20 20" />',
		'FileBadge' => '<path d="M13 22h5a2 2 0 0 0 2-2V8a2.4 2.4 0 0 0-.706-1.706l-3.588-3.588A2.4 2.4 0 0 0 14 2H6a2 2 0 0 0-2 2v3.3" /> <path d="M14 2v5a1 1 0 0 0 1 1h5" /> <path d="m7.69 16.479 1.29 4.88a.5.5 0 0 1-.698.591l-1.843-.849a1 1 0 0 0-.879.001l-1.846.85a.5.5 0 0 1-.692-.593l1.29-4.88" /> <circle cx="6" cy="14" r="3" />',
		'FolderArchive' => '<circle cx="15" cy="19" r="2" /> <path d="M20.9 19.8A2 2 0 0 0 22 18V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h5.1" /> <path d="M15 11v-1" /> <path d="M15 17v-2" />',
		'Grid2X2' => '<path d="M12 3v18" /> <path d="M3 12h18" /> <rect x="3" y="3" width="18" height="18" rx="2" />',
		'Headphones' => '<path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3" />',
		'Headset' => '<path d="M3 11h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zm0 0a9 9 0 1 1 18 0m0 0v5a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2z" /> <path d="M21 16v2a4 4 0 0 1-4 4h-5" />',
		'Heart' => '<path d="M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5" />',
		'Home' => '<path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8" /> <path d="M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />',
		'Info' => '<circle cx="12" cy="12" r="10" /> <path d="M12 16v-4" /> <path d="M12 8h.01" />',
		'KeyRound' => '<path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z" /> <circle cx="16.5" cy="7.5" r=".5" fill="currentColor" />',
		'Laptop' => '<path d="M18 5a2 2 0 0 1 2 2v8.526a2 2 0 0 0 .212.897l1.068 2.127a1 1 0 0 1-.9 1.45H3.62a1 1 0 0 1-.9-1.45l1.068-2.127A2 2 0 0 0 4 15.526V7a2 2 0 0 1 2-2z" /> <path d="M20.054 15.987H3.946" />',
		'Layers' => '<path d="M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83z" /> <path d="M2 12a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 12" /> <path d="M2 17a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 17" />',
		'LayoutGrid' => '<rect width="7" height="7" x="3" y="3" rx="1" /> <rect width="7" height="7" x="14" y="3" rx="1" /> <rect width="7" height="7" x="14" y="14" rx="1" /> <rect width="7" height="7" x="3" y="14" rx="1" />',
		'List' => '<path d="M3 5h.01" /> <path d="M3 12h.01" /> <path d="M3 19h.01" /> <path d="M8 5h13" /> <path d="M8 12h13" /> <path d="M8 19h13" />',
		'ListFilter' => '<path d="M2 5h20" /> <path d="M6 12h12" /> <path d="M9 19h6" />',
		'LoaderCircle' => '<path d="M21 12a9 9 0 1 1-6.219-8.56" />',
		'Mail' => '<path d="m22 7-8.991 5.727a2 2 0 0 1-2.009 0L2 7" /> <rect x="2" y="4" width="20" height="16" rx="2" />',
		'MapPin' => '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0" /> <circle cx="12" cy="10" r="3" />',
		'Menu' => '<path d="M4 5h16" /> <path d="M4 12h16" /> <path d="M4 19h16" />',
		'Minus' => '<path d="M5 12h14" />',
		'PackageCheck' => '<path d="M12 22V12" /> <path d="m16 17 2 2 4-4" /> <path d="M21 11.127V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.729l7 4a2 2 0 0 0 2 .001l1.32-.753" /> <path d="M3.29 7 12 12l8.71-5" /> <path d="m7.5 4.27 8.997 5.148" />',
		'Phone' => '<path d="M13.832 16.568a1 1 0 0 0 1.213-.303l.355-.465A2 2 0 0 1 17 15h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2A18 18 0 0 1 2 4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v3a2 2 0 0 1-.8 1.6l-.468.351a1 1 0 0 0-.292 1.233 14 14 0 0 0 6.392 6.384" />',
		'Plus' => '<path d="M5 12h14" /> <path d="M12 5v14" />',
		'RefreshCcw' => '<path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" /> <path d="M3 3v5h5" /> <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16" /> <path d="M16 16h5v5" />',
		'RefreshCw' => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8" /> <path d="M21 3v5h-5" /> <path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16" /> <path d="M8 16H3v5" />',
		'RotateCcw' => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" /> <path d="M3 3v5h5" />',
		'Search' => '<path d="m21 21-4.34-4.34" /> <circle cx="11" cy="11" r="8" />',
		'SearchX' => '<path d="m13.5 8.5-5 5" /> <path d="m8.5 8.5 5 5" /> <circle cx="11" cy="11" r="8" /> <path d="m21 21-4.3-4.3" />',
		'Send' => '<path d="M10.03 15.76a3 3 0 0 0-1.8-1.8l-5.71-2.08a1 1 0 0 1 .1-1.8l17-7a1 1 0 0 1 1.3 1.3l-7 17a1 1 0 0 1-1.86-.04z" /> <path d="M20.7 3.3 9.34 14.66" />',
		'ShieldCheck' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" /> <path d="m9 12 2 2 4-4" />',
		'ShoppingBag' => '<path d="M16 10a4 4 0 0 1-8 0" /> <path d="M3.103 6.034h17.794" /> <path d="M3.4 5.467a2 2 0 0 0-.4 1.2V20a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6.667a2 2 0 0 0-.4-1.2l-2-2.667A2 2 0 0 0 17 2H7a2 2 0 0 0-1.6.8z" />',
		'ShoppingCart' => '<path d="m2.05 2.05 1.099-.028a1 1 0 0 1 1.008.815l2.69 14.347A1 1 0 0 0 7.83 18H18" /> <path d="M4.563 5h16.435a1 1 0 0 1 .981 1.204l-1.026 6.226A2 2 0 0 1 18.962 14H6.25" /> <circle cx="18" cy="20" r="2" /> <circle cx="8" cy="20" r="2" />',
		'SlidersHorizontal' => '<path d="M10 5H3" /> <path d="M12 19H3" /> <path d="M14 3v4" /> <path d="M16 17v4" /> <path d="M21 12h-9" /> <path d="M21 19h-5" /> <path d="M21 5h-7" /> <path d="M8 10v4" /> <path d="M8 12H3" />',
		'Smartphone' => '<rect x="6" y="2" width="12" height="20" rx="2" ry="2" /> <path d="M12 18h.01" />',
		'Sparkles' => '<path d="M11.017 2.814a1 1 0 0 1 1.966 0l1.051 5.558a2 2 0 0 0 1.594 1.594l5.558 1.051a1 1 0 0 1 0 1.966l-5.558 1.051a2 2 0 0 0-1.594 1.594l-1.051 5.558a1 1 0 0 1-1.966 0l-1.051-5.558a2 2 0 0 0-1.594-1.594l-5.558-1.051a1 1 0 0 1 0-1.966l5.558-1.051a2 2 0 0 0 1.594-1.594z" /> <path d="M20 2v4" /> <path d="M22 4h-4" /> <circle cx="4" cy="20" r="2" />',
		'Trash2' => '<path d="M10 11v6" /> <path d="M14 11v6" /> <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6" /> <path d="M3 6h18" /> <path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />',
		'TrendingUp' => '<path d="M16 7h6v6" /> <path d="m22 7-8.5 8.5-5-5L2 17" />',
		'Truck' => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2" /> <path d="M15 18H9" /> <path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14" /> <circle cx="17" cy="18" r="2" /> <circle cx="7" cy="18" r="2" />',
		'Type' => '<path d="M12 4v16" /> <path d="M4 7V5a1 1 0 0 1 1-1h14a1 1 0 0 1 1 1v2" /> <path d="M9 20h6" />',
		'UserRound' => '<circle cx="12" cy="8" r="5" /> <path d="M20 21a8 8 0 0 0-16 0" />',
		'WalletCards' => '<path d="M3 11h3.75a2 2 0 0 1 1.6.8l.45.6a4 4 0 0 0 6.4 0l.45-.6a2 2 0 0 1 1.6-.8H21" /> <path d="M3 7h18" /> <rect x="3" y="3" width="18" height="18" rx="2" />',
		'Wifi' => '<path d="M12 20h.01" /> <path d="M2 8.82a15 15 0 0 1 20 0" /> <path d="M5 12.859a10 10 0 0 1 14 0" /> <path d="M8.5 16.429a5 5 0 0 1 7 0" />',
		'X' => '<path d="M18 6 6 18" /> <path d="m6 6 12 12" />',
		'Zap' => '<path d="M15.914 4a1.5 1.5 0 0 0-2.474-1.561l-9 9A1.5 1.5 0 0 0 5.5 14h4.002a.5.5 0 0 1 .471.666L8.086 20a1.5 1.5 0 0 0 2.475 1.56l9-9A1.5 1.5 0 0 0 18.5 10h-3.997a.5.5 0 0 1-.472-.667z" />',
	];

	/**
	 * برچسب‌های فارسی آیکون‌ها (برای انتخابگر پنل ادمین).
	 *
	 * @var array<string, string>
	 */
	private const LABELS = [
		'AlertCircle' => 'هشدار',
		'ArrowLeft' => 'فلش چپ',
		'ArrowRight' => 'فلش راست',
		'ArrowRightLeft' => 'جابه‌جایی مقایسه',
		'ArrowUp' => 'بازگشت به بالا',
		'ArrowUpDown' => 'مرتب‌سازی',
		'ArrowUpLeft' => 'فلش بالا چپ',
		'BadgeCheck' => 'نشان تأیید',
		'BookOpen' => 'مجله جم',
		'CalendarDays' => 'تقویم',
		'Check' => 'تأیید',
		'ChevronDown' => 'فلش پایین',
		'ChevronLeft' => 'فلش چپ',
		'ChevronRight' => 'فلش راست',
		'ChevronUp' => 'فلش بالا',
		'ChevronsLeftRight' => 'کشیدن افقی',
		'CircleCheckBig' => 'دایره تأیید',
		'Clipboard' => 'کلیپ‌بورد',
		'Clock3' => 'ساعت',
		'Copy' => 'کپی',
		'CornerDownLeft' => 'ورود',
		'Download' => 'دانلود',
		'Expand' => 'بزرگ‌نمایی',
		'ExternalLink' => 'لینک خارجی',
		'Eye' => 'نمایش',
		'EyeOff' => 'پنهان‌سازی',
		'FileBadge' => 'برچسب فایل',
		'FolderArchive' => 'آرشیو',
		'Grid2X2' => 'شبکه دو در دو',
		'Headphones' => 'هدفون',
		'Headset' => 'پشتیبانی مشتریان',
		'Heart' => 'علاقه‌مندی',
		'Home' => 'خانه',
		'Info' => 'اطلاعات',
		'KeyRound' => 'کلید فعال‌سازی',
		'Laptop' => 'لپ‌تاپ',
		'Layers' => 'لایه‌ها',
		'LayoutGrid' => 'نمای شبکه‌ای',
		'List' => 'نمای فهرستی',
		'ListFilter' => 'فیلترها',
		'LoaderCircle' => 'در حال بارگذاری',
		'Mail' => 'ایمیل',
		'MapPin' => 'موقعیت مکانی',
		'Menu' => 'منو',
		'Minus' => 'کاهش',
		'PackageCheck' => 'تحویل شده',
		'Phone' => 'تلفن',
		'Plus' => 'افزودن',
		'RefreshCcw' => 'به‌روزرسانی',
		'RefreshCw' => 'تازه‌سازی',
		'RotateCcw' => 'بازگشت',
		'Search' => 'جستجو',
		'SearchX' => 'بدون نتیجه',
		'Send' => 'ارسال',
		'ShieldCheck' => 'ضمانت و امنیت',
		'ShoppingBag' => 'کیف خرید',
		'ShoppingCart' => 'سبد خرید',
		'SlidersHorizontal' => 'فیلترهای پیشرفته',
		'Smartphone' => 'گوشی موبایل',
		'Sparkles' => 'پیشنهاد ویژه',
		'Trash2' => 'حذف',
		'TrendingUp' => 'پرطرفدار',
		'Truck' => 'ارسال مرسوله',
		'Type' => 'تایپوگرافی',
		'UserRound' => 'حساب کاربری',
		'WalletCards' => 'پرداخت',
		'Wifi' => 'وای‌فای',
		'X' => 'بستن',
		'Zap' => 'رعد',
	];

	/**
	 * نشان اختصاصی چندضلعی زردرنگ لوگوی جم استور (قابل جایگزینی با لوگوی آپلودشده در پنل تنظیمات).
	 */
	private const BRAND = '<path fill="#FFD510" d="M13.5 3H41c1.2 0 2 .45 2.6 1.3l8.3 11.3a3 3 0 0 1-.1 3.65L29 45a2.7 2.7 0 0 1-4.1-.03L2.3 19.28a3 3 0 0 1-.12-3.66L10.7 4.3C11.3 3.5 12.3 3 13.5 3Z"/><path d="M4.2 18H18l9 26-22.8-26Zm45.8 0H36l-9 26 23-26Z" fill="#FFB800"/><path d="m12.8 3 5.4 14.2L27 3l9 14.2L41.7 3H12.8Z" fill="#FFE971"/><path d="m3.8 16.8 46.6.1M12.4 3.2l5.3 13.6 9.3 27 9.6-27 5.2-13.6M17.7 16.8 27 3l9.6 13.8" stroke="white" stroke-width="1.7" stroke-linejoin="round" fill="none"/>';

	/**
	 * نشان اختصاصی اپل (AppleMark) برای کارت‌های خانواده اپل و مگامنو.
	 */
	private const APPLE_MARK = '<path fill="currentColor" d="M12.152 6.896c-.948 0-2.415-1.078-3.96-1.04-2.04.027-3.91 1.183-4.961 3.014-2.117 3.675-.546 9.103 1.519 12.09 1.013 1.454 2.208 3.09 3.792 3.039 1.52-.065 2.09-.987 3.935-.987 1.831 0 2.35.987 3.96.948 1.637-.026 2.676-1.48 3.676-2.948 1.156-1.688 1.636-3.325 1.662-3.415-.039-.013-3.182-1.221-3.22-4.857-.026-3.04 2.48-4.494 2.597-4.559-1.429-2.09-3.623-2.324-4.39-2.376-2-.156-3.675 1.088-4.61 1.088zM15.53 3.83c.843-1.012 1.4-2.427 1.245-3.83-1.207.052-2.662.805-3.532 1.818-.78.896-1.454 2.338-1.273 3.714 1.338.104 2.715-.688 3.56-1.702"/>';

	/**
	 * آیا آیکونی با این نام وجود دارد؟
	 */
	public static function has( string $name ): bool {
		return isset( self::PATHS[ $name ] ) || in_array( $name, array( 'Brand', 'AppleMark' ), true );
	}

	/**
	 * رندر یک آیکون SVG.
	 *
	 * @param string $name  نام آیکون (مثلاً «Smartphone»).
	 * @param int    $size  اندازه پیکسلی.
	 * @param array  $attrs ویژگی‌های اضافی HTML (مثل class، fill و...).
	 * @return string
	 */
	public static function get( string $name, int $size = 20, array $attrs = array() ): string {
		$extra = '';

		foreach ( $attrs as $key => $value ) {
			$extra .= sprintf( ' %s="%s"', self::esc( (string) $key ), self::esc( (string) $value ) );
		}

		if ( 'Brand' === $name ) {
			return sprintf(
				'<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 54 48" fill="none" aria-hidden="true"%s>%s</svg>',
				$size,
				(int) round( $size * 48 / 54 ),
				$extra,
				self::BRAND
			);
		}

		if ( 'AppleMark' === $name ) {
			return sprintf(
				'<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 24 24" fill="none" aria-hidden="true"%s>%s</svg>',
				$size,
				$size,
				$extra,
				self::APPLE_MARK
			);
		}

		if ( ! isset( self::PATHS[ $name ] ) ) {
			return '';
		}

		return sprintf(
			'<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"%s>%s</svg>',
			$size,
			$size,
			$extra,
			self::PATHS[ $name ]
		);
	}

	/**
	 * برچسب فارسی آیکون.
	 */
	public static function label( string $name ): string {
		if ( 'Brand' === $name ) {
			return 'لوگوی جم استور';
		}
		if ( 'AppleMark' === $name ) {
			return 'نشان اپل';
		}

		return self::LABELS[ $name ] ?? $name;
	}

	/**
	 * لیست کامل نام فارسی + پیش‌نمایش SVG آیکون‌ها برای انتخابگر آیکون پنل ادمین.
	 *
	 * @return array<int, array{name: string, label: string, preview: string}>
	 */
	public static function all_choices(): array {
		$choices = array();

		foreach ( array( 'Brand', 'AppleMark' ) as $special ) {
			$choices[] = array(
				'name'    => $special,
				'label'   => self::label( $special ),
				'preview' => self::get( $special, 22 ),
			);
		}

		foreach ( array_keys( self::PATHS ) as $name ) {
			$choices[] = array(
				'name'    => $name,
				'label'   => self::label( $name ),
				'preview' => self::get( $name, 22 ),
			);
		}

		return $choices;
	}

	/**
	 * خروجی امن برای ویژگی‌های HTML (بدون وابستگی به توابع وردپرس در تست‌ها).
	 */
	private static function esc( string $value ): string {
		return htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}
}
