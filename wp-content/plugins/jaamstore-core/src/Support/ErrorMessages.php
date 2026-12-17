<?php
/**
 * Persian user-facing error catalog (plan 08/02 §1.7 is the single
 * catalog; implementation lives here per plan 01/03 §6).
 *
 * Fix round 1 (merchant D5): the SVG logo path must never show a raw
 * machine code or English text to the merchant. Every SvgSanitizer /
 * SvgUploadGate code maps below to a Persian "what happened + what to
 * do" message; an unknown code falls back to the catalog's generic
 * upload/internal text, never to the raw code. The remaining catalog
 * rows (REST/domain codes of 08/02 §1.7) land with their phases
 * (JS-P8-T37). The SVG rows below are in that table since fix round 1
 * integration; a unit test parses the table and asserts every code
 * here appears there with this exact text (two-way sync).
 */

declare(strict_types=1);

namespace JaamStoreCore\Support;

final class ErrorMessages
{
	/** @var array<string, string> code => Persian user text */
	private const MESSAGES = [
		// Generic catalog rows (08/02 §1.7), verbatim.
		'forbidden'      => 'شما اجازه انجام این کار را ندارید؛ اگر فکر می‌کنید اشتباه شده با مدیر فروشگاه هماهنگ کنید.',
		'upload_invalid' => 'این فایل قابل بارگذاری نیست؛ قالب و اندازه مجاز را بررسی و فایل دیگری انتخاب کنید.',
		'internal'       => 'خطای پیش‌بینی‌نشده‌ای رخ داد؛ دوباره تلاش کنید و اگر ادامه داشت کد پیگیری خطا را به پشتیبانی بدهید.',

		// SVG logo gate (plan 01/03 §4).
		'svg_forbidden_context'    => 'فایل SVG فقط از فیلد لوگوی پنل جم استور قابل بارگذاری است؛ از کتابخانه رسانه یا فیلد تصویر محصول نمی‌شود لوگو گذاشت.',
		'svg_forbidden_capability' => 'حساب شما اجازه بارگذاری لوگوی SVG را ندارد؛ با مدیر فروشگاه هماهنگ کنید.',
		'svg_selection_forbidden'  => 'این فایل SVG برای محصول یا دسته قابل انتخاب نیست؛ فقط لوگوی خودتان در فیلد لوگوی پنل قابل استفاده است.',
		'svg_write_failed'         => 'ذخیره لوگو انجام نشد و لوگوی قبلی دست‌نخورده ماند؛ دوباره تلاش کنید و اگر ادامه داشت با پشتیبانی تماس بگیرید.',

		// SvgSanitizer codes.
		'empty'                    => 'فایل لوگو خالی است؛ یک فایل SVG سالم انتخاب کنید.',
		'too_large'                => 'حجم فایل لوگو بیش از حد مجاز (۲۵۶ کیلوبایت) است؛ فایل را سبک‌تر کنید و دوباره بارگذاری کنید. لوگوی قبلی حفظ شده است.',
		'dimension_too_large'      => 'ابعاد لوگو بیش از حد مجاز (۲۰۴۸) است؛ لوگو را با ابعاد کوچک‌تر خروجی بگیرید و دوباره بارگذاری کنید. لوگوی قبلی حفظ شده است.',
		'dimension_invalid'        => 'ابعاد لوگو خوانا نیست؛ لوگو را با عرض و ارتفاع عددی (پیکسل) خروجی بگیرید و دوباره بارگذاری کنید.',
		'doctype_forbidden'        => 'این فایل SVG به دلیل ساختار ناامن پذیرفته نشد؛ لوگو را از نرم‌افزار طراحی دوباره و بدون ارجاع خارجی خروجی بگیرید.',
		'malformed_xml'            => 'فایل لوگو خراب یا ناقص است و خوانده نشد؛ فایل سالم دیگری انتخاب کنید.',
		'root_not_svg'             => 'این فایل SVG نیست؛ فقط فایل لوگوی با قالب SVG از فیلد لوگو پذیرفته می‌شود.',
		'root_namespace_invalid'   => 'این فایل SVG معتبر نیست (فضای نام آن درست نیست)؛ لوگو را دوباره خروجی بگیرید و بارگذاری کنید.',
		'event_handler_forbidden'  => 'این فایل SVG دارای کد اجرایی است و پذیرفته نشد؛ لوگوی ساده و بدون اسکریپت بارگذاری کنید.',
		'style_forbidden'          => 'این فایل SVG دارای استایل یا ارجاع خارجی است و پذیرفته نشد؛ لوگو را بدون فونت و تصویر خارجی خروجی بگیرید.',
		'href_forbidden'           => 'این فایل SVG به نشانی بیرونی ارجاع می‌دهد و پذیرفته نشد؛ لوگوی مستقل و بدون لینک خارجی بارگذاری کنید.',
		'url_forbidden'            => 'این فایل SVG به نشانی بیرونی ارجاع می‌دهد و پذیرفته نشد؛ لوگوی مستقل و بدون ارجاع خارجی بارگذاری کنید.',
		'attr_value_forbidden'     => 'این فایل SVG دارای مقدار ناامن است و پذیرفته نشد؛ لوگوی ساده و بدون اسکریپت بارگذاری کنید.',
		'serialize_failed'         => 'پردازش لوگو انجام نشد و لوگوی قبلی حفظ شده است؛ فایل دیگری انتخاب کنید.',
		'verify_failed'            => 'راستی‌آزمایی لوگو پس از پاک‌سازی موفق نبود و لوگوی قبلی حفظ شده است؛ فایل دیگری انتخاب کنید.',
	];

	/** Persian text for a machine code; never returns the raw code. */
	public static function message(string $code): string
	{
		if (isset(self::MESSAGES[$code])) {
			return self::MESSAGES[$code];
		}
		// Parameterised sanitizer codes: element_forbidden:script etc.
		if (0 === strpos($code, 'element_forbidden:')) { // strpos, not str_starts_with: deny path is PHP 7.4-safe (S2-9).
			return 'این فایل SVG دارای بخش اجرایی یا ناامن است و پذیرفته نشد؛ لوگوی ساده و بدون اسکریپت، ویدیو یا انیمیشن بارگذاری کنید.';
		}

		return self::MESSAGES['upload_invalid'];
	}

	/** @return string[] Every code with a dedicated Persian message. */
	public static function codes(): array
	{
		return array_keys(self::MESSAGES);
	}
}
