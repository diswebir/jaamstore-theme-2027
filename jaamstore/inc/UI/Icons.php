<?php
/**
 * موتور آیکون‌های SVG جم استور (Lucide).
 *
 * پلن: فاز ۱ گام ۳ — همه آیکون‌های Lucide به‌کاررفته در رفرنس با
 * stroke-width="1.85" (هم‌تراز با CSS رفرنس) به همراه نشان اختصاصی
 * چندضلعی زردرنگ برند (Brand) و نشان AppleMark.
 *
 * مسیرهای SVG از بسته رسمی lucide-static (نسخه ۱.۹۲) استخراج شده‌اند؛
 * برای افزودن آیکون جدید، فایل SVG همان نام را از بسته Lucide بگیرید
 * و inner markup آن را به PATHS اضافه کنید.
 *
 * @package JaamStore
 * @subpackage UI
 */

declare( strict_types=1 );

namespace JaamStore\UI;

/**
 * Icons.
 */
class Icons {

	/**
	 * نام نرمال‌شده (kebab-case) => inner markup ناشناخته svg.
	 *
	 * @var array<string,string>
	 */
	private const PATHS = array(
		'alert-circle'        => '<circle cx="12" cy="12" r="10" /> <line x1="12" x2="12" y1="8" y2="12" /> <line x1="12" x2="12.01" y1="16" y2="16" />',
		'arrow-left'          => '<path d="m12 19-7-7 7-7" /> <path d="M19 12H5" />',
		'arrow-right'         => '<path d="M5 12h14" /> <path d="m12 5 7 7-7 7" />',
		'arrow-right-left'    => '<path d="m16 3 4 4-4 4" /> <path d="M20 7H4" /> <path d="m8 21-4-4 4-4" /> <path d="M4 17h16" />',
		'arrow-up'            => '<path d="m5 12 7-7 7 7" /> <path d="M12 19V5" />',
		'arrow-up-down'       => '<path d="m21 16-4 4-4-4" /> <path d="M17 20V4" /> <path d="m3 8 4-4 4 4" /> <path d="M7 4v16" />',
		'arrow-up-left'       => '<path d="M7 17V7h10" /> <path d="M17 17 7 7" />',
		'badge-check'         => '<path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76" /> <path d="m16 9-5.5 5.5L8 12" />',
		'book-open'           => '<path d="M12 5v16" /> <path d="M20.001 19A2 2 0 0 0 22 17V5a2 2 0 0 0-1.999-2L16 3.002A5 5 0 0 0 12 5a5 5 0 0 0-4-2H4a2 2 0 0 0-2 2v12a2 2 0 0 0 1.999 2H8a5 5 0 0 1 4 2 5 5 0 0 1 4-2z" />',
		'calendar-days'       => '<path d="M8 2v3" /> <path d="M16 2v3" /> <rect x="3" y="3" width="18" height="18" rx="2" /> <path d="M3 9h18" /> <path d="M8 13h.01" /> <path d="M12 13h.01" /> <path d="M16 13h.01" /> <path d="M8 17h.01" /> <path d="M12 17h.01" /> <path d="M16 17h.01" />',
		'check'               => '<path d="M20 6 9 17l-5-5" />',
		'chevron-down'        => '<path d="m6 9 6 6 6-6" />',
		'chevron-left'        => '<path d="m15 18-6-6 6-6" />',
		'chevron-right'       => '<path d="m9 18 6-6-6-6" />',
		'chevron-up'          => '<path d="m18 15-6-6-6 6" />',
		'chevrons-left-right' => '<path d="m9 7-5 5 5 5" /> <path d="m15 7 5 5-5 5" />',
		'circle-check-big'    => '<path d="M21.801 10A10 10 0 1 1 17 3.335" /> <path d="m9 11 3 3L22 4" />',
		'clipboard'           => '<rect width="8" height="4" x="8" y="2" rx="1" ry="1" /> <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />',
		'copy'                => '<rect width="14" height="14" x="8" y="8" rx="2" ry="2" /> <path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2" />',
		'corner-down-left'    => '<path d="M20 4v7a4 4 0 0 1-4 4H4" /> <path d="m9 10-5 5 5 5" />',
		'download'            => '<path d="M12 15V3" /> <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" /> <path d="m7 10 5 5 5-5" />',
		'expand'              => '<path d="m15 15 6 6" /> <path d="m15 9 6-6" /> <path d="M21 16v5h-5" /> <path d="M21 8V3h-5" /> <path d="M3 16v5h5" /> <path d="m3 21 6-6" /> <path d="M3 8V3h5" /> <path d="M9 9 3 3" />',
		'external-link'       => '<path d="M15 3h6v6" /> <path d="M10 14 21 3" /> <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />',
		'eye'                 => '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" /> <circle cx="12" cy="12" r="3" />',
		'eye-off'             => '<path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.8 10.8 0 0 1-1.444 2.49" /> <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242" /> <path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143" /> <path d="m2 2 20 20" />',
		'file-badge'          => '<path d="M13 22h5a2 2 0 0 0 2-2V8a2.4 2.4 0 0 0-.706-1.706l-3.588-3.588A2.4 2.4 0 0 0 14 2H6a2 2 0 0 0-2 2v3.3" /> <path d="M14 2v5a1 1 0 0 0 1 1h5" /> <path d="m7.69 16.479 1.29 4.88a.5.5 0 0 1-.698.591l-1.843-.849a1 1 0 0 0-.879.001l-1.846.85a.5.5 0 0 1-.692-.593l1.29-4.88" /> <circle cx="6" cy="14" r="3" />',
		'folder-archive'      => '<circle cx="15" cy="19" r="2" /> <path d="M20.9 19.8A2 2 0 0 0 22 18V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h5.1" /> <path d="M15 11v-1" /> <path d="M15 17v-2" />',
		'grid-2x2'            => '<path d="M12 3v18" /> <path d="M3 12h18" /> <rect x="3" y="3" width="18" height="18" rx="2" />',
		'hash'                => '<line x1="4" x2="20" y1="9" y2="9" /> <line x1="4" x2="20" y1="15" y2="15" /> <line x1="10" x2="8" y1="3" y2="21" /> <line x1="16" x2="14" y1="3" y2="21" />',
		'headphones'          => '<path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3" />',
		'headset'             => '<path d="M3 11h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zm0 0a9 9 0 1 1 18 0m0 0v5a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2z" /> <path d="M21 16v2a4 4 0 0 1-4 4h-5" />',
		'heart'               => '<path d="M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5" />',
		'home'                => '<path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8" /> <path d="M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />',
		'info'                => '<circle cx="12" cy="12" r="10" /> <path d="M12 16v-4" /> <path d="M12 8h.01" />',
		'key-round'           => '<path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z" /> <circle cx="16.5" cy="7.5" r=".5" fill="currentColor" />',
		'laptop'              => '<path d="M18 5a2 2 0 0 1 2 2v8.526a2 2 0 0 0 .212.897l1.068 2.127a1 1 0 0 1-.9 1.45H3.62a1 1 0 0 1-.9-1.45l1.068-2.127A2 2 0 0 0 4 15.526V7a2 2 0 0 1 2-2z" /> <path d="M20.054 15.987H3.946" />',
		'layers'              => '<path d="M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83z" /> <path d="M2 12a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 12" /> <path d="M2 17a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 17" />',
		'layout-grid'         => '<rect width="7" height="7" x="3" y="3" rx="1" /> <rect width="7" height="7" x="14" y="3" rx="1" /> <rect width="7" height="7" x="14" y="14" rx="1" /> <rect width="7" height="7" x="3" y="14" rx="1" />',
		'list'                => '<path d="M3 5h.01" /> <path d="M3 12h.01" /> <path d="M3 19h.01" /> <path d="M8 5h13" /> <path d="M8 12h13" /> <path d="M8 19h13" />',
		'list-filter'         => '<path d="M2 5h20" /> <path d="M6 12h12" /> <path d="M9 19h6" />',
		'loader-circle'       => '<path d="M21 12a9 9 0 1 1-6.219-8.56" />',
		'mail'                => '<path d="m22 7-8.991 5.727a2 2 0 0 1-2.009 0L2 7" /> <rect x="2" y="4" width="20" height="16" rx="2" />',
		'map-pin'             => '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0" /> <circle cx="12" cy="10" r="3" />',
		'menu'                => '<path d="M4 5h16" /> <path d="M4 12h16" /> <path d="M4 19h16" />',
		'minus'               => '<path d="M5 12h14" />',
		'package-check'       => '<path d="M12 22V12" /> <path d="m16 17 2 2 4-4" /> <path d="M21 11.127V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.729l7 4a2 2 0 0 0 2 .001l1.32-.753" /> <path d="M3.29 7 12 12l8.71-5" /> <path d="m7.5 4.27 8.997 5.148" />',
		'phone'               => '<path d="M13.832 16.568a1 1 0 0 0 1.213-.303l.355-.465A2 2 0 0 1 17 15h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2A18 18 0 0 1 2 4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v3a2 2 0 0 1-.8 1.6l-.468.351a1 1 0 0 0-.292 1.233 14 14 0 0 0 6.392 6.384" />',
		'plus'                => '<path d="M5 12h14" /> <path d="M12 5v14" />',
		'refresh-ccw'         => '<path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" /> <path d="M3 3v5h5" /> <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16" /> <path d="M16 16h5v5" />',
		'refresh-cw'          => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8" /> <path d="M21 3v5h-5" /> <path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16" /> <path d="M8 16H3v5" />',
		'rotate-ccw'          => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" /> <path d="M3 3v5h5" />',
		'search'              => '<path d="m21 21-4.34-4.34" /> <circle cx="11" cy="11" r="8" />',
		'search-x'            => '<path d="m13.5 8.5-5 5" /> <path d="m8.5 8.5 5 5" /> <circle cx="11" cy="11" r="8" /> <path d="m21 21-4.3-4.3" />',
		'send'                => '<path d="M10.03 15.76a3 3 0 0 0-1.8-1.8l-5.71-2.08a1 1 0 0 1 .1-1.8l17-7a1 1 0 0 1 1.3 1.3l-7 17a1 1 0 0 1-1.86-.04z" /> <path d="M20.7 3.3 9.34 14.66" />',
		'shield-check'        => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" /> <path d="m9 12 2 2 4-4" />',
		'shopping-bag'        => '<path d="M16 10a4 4 0 0 1-8 0" /> <path d="M3.103 6.034h17.794" /> <path d="M3.4 5.467a2 2 0 0 0-.4 1.2V20a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6.667a2 2 0 0 0-.4-1.2l-2-2.667A2 2 0 0 0 17 2H7a2 2 0 0 0-1.6.8z" />',
		'shopping-cart'       => '<path d="m2.05 2.05 1.099-.028a1 1 0 0 1 1.008.815l2.69 14.347A1 1 0 0 0 7.83 18H18" /> <path d="M4.563 5h16.435a1 1 0 0 1 .981 1.204l-1.026 6.226A2 2 0 0 1 18.962 14H6.25" /> <circle cx="18" cy="20" r="2" /> <circle cx="8" cy="20" r="2" />',
		'sliders-horizontal'  => '<path d="M10 5H3" /> <path d="M12 19H3" /> <path d="M14 3v4" /> <path d="M16 17v4" /> <path d="M21 12h-9" /> <path d="M21 19h-5" /> <path d="M21 5h-7" /> <path d="M8 10v4" /> <path d="M8 12H3" />',
		'smartphone'          => '<rect x="6" y="2" width="12" height="20" rx="2" ry="2" /> <path d="M12 18h.01" />',
		'sparkles'            => '<path d="M11.017 2.814a1 1 0 0 1 1.966 0l1.051 5.558a2 2 0 0 0 1.594 1.594l5.558 1.051a1 1 0 0 1 0 1.966l-5.558 1.051a2 2 0 0 0-1.594 1.594l-1.051 5.558a1 1 0 0 1-1.966 0l-1.051-5.558a2 2 0 0 0-1.594-1.594l-5.558-1.051a1 1 0 0 1 0-1.966l5.558-1.051a2 2 0 0 0 1.594-1.594z" /> <path d="M20 2v4" /> <path d="M22 4h-4" /> <circle cx="4" cy="20" r="2" />',
		'trending-up'         => '<path d="M16 7h6v6" /> <path d="m22 7-8.5 8.5-5-5L2 17" />',
		'truck'               => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2" /> <path d="M15 18H9" /> <path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14" /> <circle cx="17" cy="18" r="2" /> <circle cx="7" cy="18" r="2" />',
		'type'                => '<path d="M12 4v16" /> <path d="M4 7V5a1 1 0 0 1 1-1h14a1 1 0 0 1 1 1v2" /> <path d="M9 20h6" />',
		'user-round'          => '<circle cx="12" cy="8" r="5" /> <path d="M20 21a8 8 0 0 0-16 0" />',
		'wallet-cards'        => '<path d="M3 11h3.75a2 2 0 0 1 1.6.8l.45.6a4 4 0 0 0 6.4 0l.45-.6a2 2 0 0 1 1.6-.8H21" /> <path d="M3 7h18" /> <rect x="3" y="3" width="18" height="18" rx="2" />',
		'wifi'                => '<path d="M12 20h.01" /> <path d="M2 8.82a15 15 0 0 1 20 0" /> <path d="M5 12.859a10 10 0 0 1 14 0" /> <path d="M8.5 16.429a5 5 0 0 1 7 0" />',
		'x'                   => '<path d="M18 6 6 18" /> <path d="m6 6 12 12" />',
		'zap'                 => '<path d="M15.914 4a1.5 1.5 0 0 0-2.474-1.561l-9 9A1.5 1.5 0 0 0 5.5 14h4.002a.5.5 0 0 1 .471.666L8.086 20a1.5 1.5 0 0 0 2.475 1.56l9-9A1.5 1.5 0 0 0 18.5 10h-3.997a.5.5 0 0 1-.472-.667z" />',
		'apple'               => '<path d="M12 6.528V3a1 1 0 0 1 1-1" /> <path d="M18.237 21A15 15 0 0 0 22 11a6 6 0 0 0-10-4.472A6 6 0 0 0 2 11a15.1 15.1 0 0 0 3.763 10 3 3 0 0 0 3.648.648 5.5 5.5 0 0 1 5.178 0A3 3 0 0 0 18.237 21" />',
		'battery-charging'    => '<path d="m11 7-3 5h4l-3 5" /> <path d="M14.856 6H16a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.935" /> <path d="M22 14v-4" /> <path d="M5.14 18H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h2.936" />',
		'bluetooth'           => '<path d="m7 7 10 10-5 5V2l5 5L7 17" />',
		'camera'              => '<path d="M13.997 4a2 2 0 0 1 1.76 1.05l.486.9A2 2 0 0 0 18.003 7H20a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h1.997a2 2 0 0 0 1.759-1.048l.489-.904A2 2 0 0 1 10.004 4z" /> <circle cx="12" cy="13" r="3" />',
		'cpu'                 => '<path d="M12 20v2" /> <path d="M12 2v2" /> <path d="M17 20v2" /> <path d="M17 2v2" /> <path d="M2 12h2" /> <path d="M2 17h2" /> <path d="M2 7h2" /> <path d="M20 12h2" /> <path d="M20 17h2" /> <path d="M20 7h2" /> <path d="M7 20v2" /> <path d="M7 2v2" /> <rect x="4" y="4" width="16" height="16" rx="2" /> <rect x="8" y="8" width="8" height="8" rx="1" />',
		'memory-stick'        => '<path d="M12 12v-2" /> <path d="M12 18v-2" /> <path d="M16 12v-2" /> <path d="M16 18v-2" /> <path d="M2 11h1.5" /> <path d="M20 18v-2" /> <path d="M20.5 11H22" /> <path d="M4 18v-2" /> <path d="M8 12v-2" /> <path d="M8 18v-2" /> <rect x="2" y="6" width="20" height="10" rx="2" />',
		'monitor'             => '<rect width="20" height="14" x="2" y="3" rx="2" /> <line x1="8" x2="16" y1="21" y2="21" /> <line x1="12" x2="12" y1="17" y2="21" />',
		'watch'               => '<path d="M12 10v2.2l1.6 1" /> <path d="m16.13 7.66-.81-4.05a2 2 0 0 0-2-1.61h-2.68a2 2 0 0 0-2 1.61l-.78 4.05" /> <path d="m7.88 16.36.8 4a2 2 0 0 0 2 1.61h2.72a2 2 0 0 0 2-1.61l.81-4.05" /> <circle cx="12" cy="12" r="6" />',
		'tablet'              => '<rect width="16" height="20" x="4" y="2" rx="2" ry="2" /> <line x1="12" x2="12.01" y1="18" y2="18" />',
		'gamepad-2'           => '<line x1="6" x2="10" y1="11" y2="11" /> <line x1="8" x2="8" y1="9" y2="13" /> <line x1="15" x2="15.01" y1="12" y2="12" /> <line x1="18" x2="18.01" y1="10" y2="10" /> <path d="M17.32 5H6.68a4 4 0 0 0-3.978 3.59l-.017.152C2.604 9.416 2 14.456 2 16a3 3 0 0 0 3 3c1 0 1.5-.5 2-1l1.414-1.414A2 2 0 0 1 9.828 16h4.344a2 2 0 0 1 1.414.586L17 18c.5.5 1 1 2 1a3 3 0 0 0 3-3c0-1.545-.604-6.584-.685-7.258q-.01-.075-.017-.151A4 4 0 0 0 17.32 5" />',
		'speaker'             => '<rect width="16" height="20" x="4" y="2" rx="2" /> <path d="M12 6h.01" /> <circle cx="12" cy="14" r="4" /> <path d="M12 14h.01" />',
		'mic'                 => '<path d="M12 19v3" /> <path d="M19 10v2a7 7 0 0 1-14 0v-2" /> <rect x="9" y="2" width="6" height="13" rx="3" />',
		'image'               => '<rect width="18" height="18" x="3" y="3" rx="2" ry="2" /> <circle cx="9" cy="9" r="2" /> <path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21" />',
		'video'               => '<path d="m16 13 5.223 3.482a.5.5 0 0 0 .777-.416V7.87a.5.5 0 0 0-.752-.432L16 10.5" /> <rect x="2" y="6" width="14" height="12" rx="2" />',
		'gift'                => '<path d="M12 7v14" /> <path d="M20 11v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-8" /> <path d="M7.5 7a1 1 0 0 1 0-5A4.8 8 0 0 1 12 7a4.8 8 0 0 1 4.5-5 1 1 0 0 1 0 5" /> <rect x="3" y="7" width="18" height="4" rx="1" />',
		'star'                => '<path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.12 2.12 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.12 2.12 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.12 2.12 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.12 2.12 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.12 2.12 0 0 0 1.597-1.16z" />',
		'tag'                 => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z" /> <circle cx="7.5" cy="7.5" r=".5" fill="currentColor" />',
		'percent'             => '<line x1="19" x2="5" y1="5" y2="19" /> <circle cx="6.5" cy="6.5" r="2.5" /> <circle cx="17.5" cy="17.5" r="2.5" />',
		'credit-card'         => '<rect width="20" height="14" x="2" y="5" rx="2" /> <line x1="2" x2="22" y1="10" y2="10" /> <path d="M6 14h2" />',
		'map-pinned'          => '<path d="M18 8c0 3.613-3.869 7.429-5.393 8.795a1 1 0 0 1-1.214 0C9.87 15.429 6 11.613 6 8a6 6 0 0 1 12 0" /> <path d="M4.474 15h-.197a1 1 0 0 0-.969.753l-1.097 4.35a1.5 1.5 0 0 0 1.444 1.898L20.344 22a1.5 1.5 0 0 0 1.446-1.897l-1.098-4.35a1 1 0 0 0-.969-.753h-.197" /> <circle cx="12" cy="8" r="2" />',
		'message-circle'      => '<path d="M2.992 16.342a2 2 0 0 1 .094 1.167l-1.065 3.29a1 1 0 0 0 1.236 1.168l3.413-.998a2 2 0 0 1 1.099.092 10 10 0 1 0-4.777-4.719" />',
		'settings'            => '<path d="M9.671 4.136a2.34 2.34 0 0 1 4.659 0 2.34 2.34 0 0 0 3.319 1.915 2.34 2.34 0 0 1 2.33 4.033 2.34 2.34 0 0 0 0 3.831 2.34 2.34 0 0 1-2.33 4.033 2.34 2.34 0 0 0-3.319 1.915 2.34 2.34 0 0 1-4.659 0 2.34 2.34 0 0 0-3.32-1.915 2.34 2.34 0 0 1-2.33-4.033 2.34 2.34 0 0 0 0-3.831A2.34 2.34 0 0 1 6.35 6.051a2.34 2.34 0 0 0 3.319-1.915" /> <circle cx="12" cy="12" r="3" />',
		'sliders'             => '<path d="M10 8h4" /> <path d="M12 21v-9" /> <path d="M12 8V3" /> <path d="M17 16h4" /> <path d="M19 12V3" /> <path d="M19 21v-5" /> <path d="M3 14h4" /> <path d="M5 10V3" /> <path d="M5 21v-7" />',
		'circle-help'         => '<circle cx="12" cy="12" r="10" /> <path d="M9 9.5a3 2.5 0 0 1 6 0c0 2-2 2-3 3.5" /> <path d="M12 17h.01" />',

		'clock-3'             => '<circle cx="12" cy="12" r="10" /> <path d="M12 6v6h4" />',
		'trash-2'             => '<path d="M10 11v6" /> <path d="M14 11v6" /> <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6" /> <path d="M3 6h18" /> <path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />',
		'share-2'             => '<circle cx="18" cy="5" r="3" /> <circle cx="6" cy="12" r="3" /> <circle cx="18" cy="19" r="3" /> <line x1="8.59" x2="15.42" y1="13.51" y2="17.49" /> <line x1="15.41" x2="8.59" y1="6.51" y2="10.49" />',
	);

	/**
	 * نام فارسی آیکون‌ها برای انتخابگر آیکون در پنل کلاسیک ادمین.
	 *
	 * @var array<string,string>
	 */
	private const LABELS = array(
		'alert-circle'        => 'هشدار دایره‌ای',
		'arrow-left'          => 'فلش چپ',
		'arrow-right'         => 'فلش راست',
		'arrow-right-left'    => 'مقایسه',
		'arrow-up'            => 'فلش بالا',
		'arrow-up-down'       => 'مرتب‌سازی عمودی',
		'arrow-up-left'       => 'فلش بالا-چپ',
		'badge-check'         => 'نشان تأیید',
		'book-open'           => 'مجله',
		'calendar-days'       => 'تقویم',
		'check'               => 'تیک',
		'chevron-down'        => 'شورون پایین',
		'chevron-left'        => 'شورون چپ',
		'chevron-right'       => 'شورون راست',
		'chevron-up'          => 'شورون بالا',
		'chevrons-left-right' => 'باز و بسته',
		'circle-check-big'    => 'تیک بزرگ',
		'clipboard'           => 'کلیپ‌بورد',
		'copy'                => 'کپی',
		'corner-down-left'    => 'ورود',
		'download'            => 'دانلود',
		'expand'              => 'بزرگ‌نمایی',
		'external-link'       => 'لینک خارجی',
		'eye'                 => 'مشاهده',
		'eye-off'             => 'پنهان',
		'file-badge'          => 'مجوز',
		'folder-archive'      => 'آرشیو',
		'grid-2x2'            => 'جدول',
		'hash'                => 'هشتگ',
		'headphones'          => 'هدفون',
		'headset'             => 'هدست پشتیبانی',
		'heart'               => 'علاقه‌مندی',
		'home'                => 'خانه',
		'info'                => 'اطلاعات',
		'key-round'           => 'کلید',
		'laptop'              => 'لپ‌تاپ',
		'layers'              => 'لایه‌ها',
		'layout-grid'         => 'شبکه دسته‌ها',
		'list'                => 'فهرست',
		'list-filter'         => 'فیلتر فهرستی',
		'loader-circle'       => 'در حال بارگذاری',
		'mail'                => 'ایمیل',
		'map-pin'             => 'موقعیت',
		'menu'                => 'منو',
		'minus'               => 'کم کردن',
		'package-check'       => 'بسته تأییدشده',
		'phone'               => 'تلفن',
		'plus'                => 'افزودن',
		'refresh-ccw'         => 'تلاش دوباره',
		'refresh-cw'          => 'بروزرسانی (کارکرده)',
		'rotate-ccw'          => 'بازنشانی',
		'search'              => 'جستجو',
		'search-x'            => 'بدون نتیجه',
		'send'                => 'ارسال',
		'shield-check'        => 'ضمانت',
		'shopping-bag'        => 'کیسه خرید',
		'shopping-cart'       => 'سبد خرید',
		'sliders-horizontal'  => 'تنظیمات',
		'smartphone'          => 'گوشی موبایل',
		'sparkles'            => 'منتخب',
		'trending-up'         => 'پیشنهاد ویژه',
		'truck'               => 'ارسال',
		'type'                => 'متن',
		'user-round'          => 'کاربر',
		'wallet-cards'        => 'پیگیری سفارش',
		'wifi'                => 'وای‌فای',
		'x'                   => 'بستن',
		'zap'                 => 'پیشنهاد برق‌آسا',
		'apple'               => 'اپل',
		'battery-charging'    => 'شارژ',
		'bluetooth'           => 'بلوتوث',
		'camera'              => 'دوربین',
		'cpu'                 => 'پردازنده',
		'memory-stick'        => 'حافظه',
		'monitor'             => 'نمایشگر',
		'watch'               => 'ساعت',
		'tablet'              => 'تبلت',
		'gamepad-2'           => 'کنسول بازی',
		'speaker'             => 'اسپیکر',
		'mic'                 => 'میکروفون',
		'image'               => 'تصویر',
		'video'               => 'ویدیو',
		'gift'                => 'هدیه',
		'star'                => 'ستاره',
		'tag'                 => 'برچسب',
		'percent'             => 'تخفیف',
		'credit-card'         => 'کارت پرداخت',
		'map-pinned'          => 'نقشه',
		'message-circle'      => 'پیام',
		'settings'            => 'تنظیمات',
		'sliders'             => 'اسلایدرها',
		'circle-help'         => 'راهنما',

		'clock-3'             => 'ساعت',
		'trash-2'             => 'حذف',
		'share-2'             => 'اشتراک',
	);

	/** ساختار مسیر لوگ جنگی برند — عین کامپوننت Brand در رفرنس (navigation.tsx). */
	private const BRAND_MAIN  = 'M13.5 3H41c1.2 0 2 .45 2.6 1.3l8.3 11.3a3 3 0 0 1-.1 3.65L29 45a2.7 2.7 0 0 1-4.1-.03L2.3 19.28a3 3 0 0 1-.12-3.66L10.7 4.3C11.3 3.5 12.3 3 13.5 3Z';
	private const BRAND_SHADE = 'M4.2 18H18l9 26-22.8-26Zm45.8 0H36l-9 26 23-26Z';
	private const BRAND_TOP   = 'm12.8 3 5.4 14.2L27 3l9 14.2L41.7 3H12.8Z';
	private const BRAND_LINES = 'm3.8 16.8 46.6.1M12.4 3.2l5.3 13.6 9.3 27 9.6-27 5.2-13.6M17.7 16.8 27 3l9.6 13.8';

	/** ساختار AppleMark — عین کامپوننت AppleMark در رفرنس (home.tsx). */
	private const APPLE_MARK = 'M29.4 22.19c.05-3.23 1.78-6.22 4.57-7.91a9.99 9.99 0 0 0-7.84-4.3c-3.32-.34-6.5 1.97-8.18 1.97-1.7 0-4.3-1.93-7.08-1.87a10.45 10.45 0 0 0-8.84 5.34C-1.8 21.98 1.07 31.8 4.72 37.1c1.82 2.58 3.94 5.31 6.72 5.21 2.7-.1 3.72-1.73 6.98-1.73 3.23 0 4.18 1.73 6.98 1.66 2.91-.04 4.77-2.59 6.53-5.2a21.39 21.39 0 0 0 3.01-6.13 9.29 9.29 0 0 1-5.54-8.72ZM23.83 6.49A9.32 9.32 0 0 0 25.91 0a9.62 9.62 0 0 0-6.14 3.1 8.87 8.87 0 0 0-2.13 6.32 7.92 7.92 0 0 0 6.19-2.93Z';

	/**
	 * نرمال‌سازی نام آیکون: ArrowLeft، arrowLeft و arrow-left هر سه پذیرفته می‌شوند.
	 */
	/**
	 * Normalize name.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function normalize_name( string $name ): string {
		$name = trim( $name );
		if ( '' === $name ) {
			return '';
		}
		$aliases = array(
			'clock3'    => 'clock-3',
			'trash2'    => 'trash-2',
			'share2'    => 'share-2',
			'grid2x2'   => 'grid-2x2',
			'grid2-x2'  => 'grid-2x2',
			'applemark' => 'apple-mark',
		);
		$lower   = strtolower( $name );
		if ( isset( $aliases[ $lower ] ) ) {
			return $aliases[ $lower ];
		}
		if ( false !== strpos( $name, '-' ) ) {
			return strtolower( $name );
		}
		$name = preg_replace( '/([a-z0-9])([A-Z])/', '$1-$2', $name );
		$name = preg_replace( '/([A-Z]+)([A-Z][a-z])/', '$1-$2', $name );
		return strtolower( (string) $name );
	}

	/**
	 * Has.
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	public static function has( string $name ): bool {
		$key = self::normalize_name( $name );
		return isset( self::PATHS[ $key ] ) || 'brand' === $key || 'apple-mark' === $key || 'applemark' === $key;
	}

	/**
	 * رندر SVG یک آیکون.
	 *
	 * @param string              $name  نام آیکون (kebab یا PascalCase).
	 * @param int                 $size  عرض/ارتفاع بر حسب پیکسل.
	 * @param array<string,mixed> $attrs ویژگی‌های اضافه svg (class، title، data-* و...).
	 */
	/**
	 * Get.
	 *
	 * @param string       $name Name.
	 * @param int          $size Size.
	 * @param array<mixed> $attrs Attrs.
	 * @return string
	 */
	public static function get( string $name, int $size = 20, array $attrs = array() ): string {
		$key = self::normalize_name( $name );

		if ( 'brand' === $key ) {
			return self::brand_svg( $size, $attrs );
		}
		if ( 'apple-mark' === $key ) {
			return self::apple_mark_svg( $size, $attrs );
		}
		if ( ! isset( self::PATHS[ $key ] ) ) {
			return '';
		}

		$title = isset( $attrs['title'] ) ? (string) $attrs['title'] : '';
		unset( $attrs['title'] );

		$defaults = array(
			'width'           => $size,
			'height'          => $size,
			'viewBox'         => '0 0 24 24',
			'fill'            => 'none',
			'stroke'          => 'currentColor',
			'stroke-width'    => '1.85',
			'stroke-linecap'  => 'round',
			'stroke-linejoin' => 'round',
		);
		if ( '' === $title ) {
			$defaults['aria-hidden'] = 'true';
			$defaults['focusable']   = 'false';
		} else {
			$defaults['role']       = 'img';
			$defaults['aria-label'] = $title;
		}
		$merged = array_merge( $defaults, $attrs );

		return '<svg ' . self::attributes_to_string( $merged ) . '>' . self::PATHS[ $key ] . '</svg>';
	}

	/** نشان چندضلعی زردرنگ لوگوی جم استور (قابل جایگزینی با لوگوی آپلودشده در پنل). */
	/**
	 * Brand svg.
	 *
	 * @param int          $width Width.
	 * @param array<mixed> $attrs Attrs.
	 * @return string
	 */
	public static function brand_svg( int $width = 52, array $attrs = array() ): string {
		$height = isset( $attrs['height'] ) ? (int) $attrs['height'] : (int) round( $width * 48 / 54 );
		unset( $attrs['height'] );
		$defaults = array(
			'width'       => $width,
			'height'      => $height,
			'viewBox'     => '0 0 54 48',
			'fill'        => 'none',
			'aria-hidden' => 'true',
			'focusable'   => 'false',
		);
		$merged   = array_merge( $defaults, $attrs );
		return '<svg ' . self::attributes_to_string( $merged ) . '>'
			. '<path fill="#FFD510" d="' . self::BRAND_MAIN . '"/>'
			. '<path d="' . self::BRAND_SHADE . '" fill="#FFB800"/>'
			. '<path d="' . self::BRAND_TOP . '" fill="#FFE971"/>'
			. '<path d="' . self::BRAND_LINES . '" stroke="white" stroke-width="1.7" stroke-linejoin="round"/>'
			. '</svg>';
	}

	/** نشان سیب اپل (AppleMark رفرنس). */
	/**
	 * Apple mark svg.
	 *
	 * @param int          $size Size.
	 * @param array<mixed> $attrs Attrs.
	 * @return string
	 */
	public static function apple_mark_svg( int $size = 20, array $attrs = array() ): string {
		// نسبت ابعاد اصلی 36x42 است؛ ارتفاع متناسب با عرض محاسبه می‌شود.
		$height = isset( $attrs['height'] ) ? (int) $attrs['height'] : (int) round( $size * 42 / 36 );
		unset( $attrs['height'] );
		$defaults = array(
			'width'       => $size,
			'height'      => $height,
			'viewBox'     => '0 0 36 42',
			'fill'        => 'currentColor',
			'aria-hidden' => 'true',
			'focusable'   => 'false',
		);
		$merged   = array_merge( $defaults, $attrs );
		return '<svg ' . self::attributes_to_string( $merged ) . '><path d="' . self::APPLE_MARK . '" transform="scale(.99 .96)"/></svg>';
	}

	/** همه نام‌های ثبت‌شده آیکون‌ها. */
	/**
	 * Names.
	 *
	 * @return array<mixed>
	 */
	public static function names(): array {
		return array_keys( self::PATHS );
	}

	/** لیست انتخابی برای انتخابگر آیکون پنل کلاسیک: نام => [label، svg]. */
	/**
	 * All choices.
	 *
	 * @return array<mixed>
	 */
	public static function all_choices(): array {
		$choices = array();
		foreach ( self::PATHS as $key => $inner ) {
			$choices[ $key ] = array(
				'label' => self::LABELS[ $key ],
				'svg'   => self::get( $key, 20 ),
			);
		}
		$choices['brand']      = array(
			'label' => 'لوگوی جم استور',
			'svg'   => self::brand_svg( 28 ),
		);
		$choices['apple-mark'] = array(
			'label' => 'نشان اپل',
			'svg'   => self::apple_mark_svg( 18 ),
		);
		return $choices;
	}

	/**
	 * Label for.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function label_for( string $name ): string {
		$key = self::normalize_name( $name );
		if ( 'brand' === $key ) {
			return 'لوگوی جم استور';
		}
		if ( 'apple-mark' === $key ) {
			return 'نشان اپل';
		}
		return self::LABELS[ $key ] ?? $key;
	}

	/**
	 * Attributes to string.
	 *
	 * @param array<string,mixed> $attrs Attrs.
	 * @return string
	 */
	private static function attributes_to_string( array $attrs ): string {
		$parts = array();
		foreach ( $attrs as $attr => $value ) {
			if ( null === $value || false === $value ) {
				continue;
			}
			$parts[] = $attr . '="' . self::escape_attr( (string) $value ) . '"';
		}
		return implode( ' ', $parts );
	}

	/**
	 * Escape attr.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function escape_attr( string $value ): string {
		if ( function_exists( 'esc_attr' ) ) {
			return esc_attr( $value );
		}
		return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
	}
}
