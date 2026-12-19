<?php
/**
 * Persian user-facing error catalog (plan 08/02 §1.7 is the single
 * catalog; implementation lives here per plan 01/03 §6).
 *
 * Fix round 1 (merchant D5): the SVG logo path must never show a raw
 * machine code or English text to the merchant. Every SvgSanitizer /
 * SvgUploadGate code maps below to a Persian "what happened + what to
 * do" message; an unknown code falls back to the catalog's generic
 * upload/internal text, never to the raw code. Fix round 3
 * (architect C7): meta/notification errors live here too, as
 * parameterized templates ({label}/{max}/{row}/…) — MetaRegistry
 * and MetaSaver carried ~60 inline Persian strings with zero
 * catalog references. The remaining catalog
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

		// Phase 2 options panel rows (08/02 §1.7 verbatim; builder A).
		'validation_failed'  => 'بعضی اطلاعات درست وارد نشده است؛ موارد مشخص‌شده را بررسی و دوباره تلاش کنید.',
		'revision_conflict'  => 'نسخه تازه‌تری از این تنظیمات ذخیره شده است؛ صفحه را تازه کنید تا تغییرات دیگری از دست نرود.',
		'import_file_invalid' => 'فایل درون‌ریزی معتبر نیست یا بیش از حد بزرگ است؛ فایل درست را با قالب اعلام‌شده بارگذاری کنید.',
		'import_conflict'    => 'از زمان پیش‌نمایش، اطلاعات تغییر کرده است؛ پیش‌نمایش را دوباره بگیرید و سپس اعمال کنید.',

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

		// Meta registry/saver (fix round 3, architect C7).
		'meta_unknown_field' => 'این فیلد در رجیستری متا تعریف نشده و ذخیره نمی‌شود.',
		'meta_must_be_text' => '«{label}» باید متن باشد.',
		'meta_html_forbidden' => 'در «{label}» کد HTML مجاز نیست؛ متن ساده بنویسید.',
		'meta_too_long' => '«{label}» بیش از سقف {max} نویسه است (الان {len} نویسه)؛ کوتاه‌ترش کنید، چیزی ذخیره نشد.',
		'meta_soft_warn' => '«{label}» از {max} نویسه بلندتر است و روی کارت ممکن است بریده دیده شود.',
		'meta_invalid_choice' => 'مقدار «{label}» معتبر نیست؛ یکی از گزینه‌های فهرست را انتخاب کنید.',
		'meta_invalid_value' => 'مقدار «{label}» معتبر نیست.',
		'meta_must_be_int' => '«{label}» باید عدد صحیح باشد.',
		'meta_out_of_range' => '«{label}» باید بین {min} تا {max} باشد؛ مقدار بیرون بازه ذخیره نمی‌شود.',
		'meta_too_many_images' => '«{label}» حداکثر {max} تصویر می‌پذیرد.',
		'meta_badge_rejected' => 'کد نماد پذیرفته نشد: فقط الگوی شناخته‌شده نماد (لینک و تصویر با دامنه مجاز همان نهاد) قبول است؛ اسکریپت، رویداد و دامنه ناشناخته رد می‌شود و نماد قبلی سر جایش ماند.',
		'meta_map_rejected' => 'نقشه پذیرفته نشد: فقط iframe دامنه‌های مجاز نقشه (گوگل مپ، نشان، بلد) با نشانی https قبول است و مقدار قبلی سر جایش ماند.',
		'meta_unknown_type' => 'نوع این فیلد شناخته‌شده نیست و ذخیره نمی‌شود.',
		'meta_unknown_key_ignored' => 'کلید متای ناشناخته نادیده گرفته شد.',
		'meta_colors_invalid' => 'رنگ‌بندی محصول معتبر نیست.',
		'meta_colors_too_many' => 'حداکثر {max} رنگ می‌شود گذاشت؛ رنگ اضافه ذخیره نشد.',
		'meta_color_name_required' => 'رنگ بدون نام ذخیره نمی‌شود؛ برای هر رنگ نام فارسی بنویسید (ردیف {row}).',
		'meta_color_name_too_long' => 'نام رنگ حداکثر ۳۲ نویسه است (ردیف {row}).',
		'meta_color_code_invalid' => 'کد رنگ باید به شکل #rrggbb باشد (ردیف {row}).',
		'meta_specs_invalid' => 'جدول مشخصات معتبر نیست.',
		'meta_specs_too_many' => 'جدول مشخصات حداکثر {max} ردیف می‌پذیرد؛ ردیف اضافه ذخیره نشد.',
		'meta_spec_row_incomplete' => 'ردیف مشخصات ناقص ذخیره نمی‌شود؛ کلید و مقدار هر دو لازم‌اند (ردیف {row}).',
		'meta_spec_too_long' => 'طول گروه/کلید/مقدار مشخصات از سقف گذشته است (ردیف {row})؛ کوتاه‌ترش کنید.',
		'meta_spec_duplicate_key' => 'کلید مشخصه «{key}» تکراری است؛ در فرانت فقط یک ردیف دیده می‌شود.',
		'meta_image_invalid' => '«{label}» معتبر نیست.',
		'meta_image_preset_invalid' => 'تصویر آماده «{label}» معتبر نیست.',
		'meta_image_gate_invalid' => 'تصویر «{label}» معتبر نیست ({gate})؛ تصویر دیگری انتخاب کنید.',
		'meta_image_alt_required' => 'برای «{label}» متن جایگزین (alt) لازم است؛ یا alt بنویسید یا «تصویر تزئینی» را روشن کنید.',
		'meta_image_alt_too_long' => 'متن جایگزین «{label}» حداکثر ۱۶۰ نویسه است.',
		'meta_image_focal_range' => 'نقطه کانونی «{label}» باید بین ۰ تا ۱۰۰ باشد.',
		'meta_faq_invalid' => 'سوالات متداول معتبر نیست.',
		'meta_faq_too_many_sections' => 'سوالات متداول حداکثر {max} بخش می‌پذیرد.',
		'meta_faq_section_title_too_long' => 'عنوان بخش سوالات متداول حداکثر ۱۲۰ نویسه است.',
		'meta_faq_too_many_questions' => 'در هر بخش حداکثر ۳۰ پرسش می‌شود گذاشت؛ پرسش اضافه ذخیره نشد.',
		'meta_faq_question_too_long' => 'هر پرسش حداکثر ۱۶۰ نویسه است؛ کوتاه‌ترش کنید.',
		'meta_faq_answer_too_long' => 'هر پاسخ حداکثر ۲۰۰۰ نویسه است؛ کوتاه‌ترش کنید.',
		'meta_faq_question_empty' => 'پرسش خالی ذخیره نمی‌شود؛ متن پرسش را بنویسید.',
		'meta_faq_no_answer' => 'پرسش «{question}» پاسخ ندارد؛ ذخیره می‌شود ولی در سایت و اسکیما نمایش داده نمی‌شود.',
		'meta_terms_invalid' => 'بندهای قوانین معتبر نیست.',
		'meta_terms_too_many' => 'قوانین حداکثر {max} بند می‌پذیرد.',
		'meta_term_incomplete' => 'بند قوانین ناقص ذخیره نمی‌شود؛ سرفصل و متن هر دو لازم‌اند (بند {row}).',
		'meta_term_too_long' => 'سرفصل بند حداکثر ۱۲۰ و متن بند حداکثر ۴۰۰۰ نویسه است (بند {row}).',
		'meta_badges_invalid' => 'نمادهای اعتماد معتبر نیست.',
		'meta_badges_too_many' => 'حداکثر {max} نماد می‌شود گذاشت.',
		'meta_badge_provider_invalid' => 'نهاد نماد معتبر نیست (ردیف {row}).',
		'meta_badge_id_invalid' => 'شناسه نماد معتبر نیست (ردیف {row}).',
		'meta_badge_image_invalid' => 'تصویر نماد معتبر نیست؛ SVG و تصویر متحرک مجاز نیست (ردیف {row}).',
		'meta_badge_link_invalid' => 'لینک نماد باید https و روی دامنه مجاز همان نهاد باشد (ردیف {row}).',
		'meta_channels_invalid' => 'کانال‌ها و شعب معتبر نیست.',
		'meta_channels_too_many' => 'حداکثر {max} کانال/شعبه می‌شود گذاشت.',
		'meta_channel_incomplete' => 'کانال ناقص ذخیره نمی‌شود؛ نام و نشانی هر دو لازم‌اند (ردیف {row}).',
		'meta_channel_label_too_long' => 'نام کانال حداکثر ۶۴ و توضیح آن حداکثر ۱۲۰ نویسه است (ردیف {row}).',
		'meta_channel_url_invalid' => 'نشانی کانال باید https یا tel یا mailto تمیز و بدون فاصله/نقل‌قول باشد (ردیف {row}).',
		'meta_channel_domain_mismatch' => 'نشانی کانال با نام آن نمی‌خواند؛ لینک هر شبکه باید روی دامنه همان شبکه باشد (ردیف {row}).',
		'meta_page_forbidden' => 'این صفحه با حساب شما ویرایش نمی‌شود؛ چیزی ذخیره نشد.',
		'meta_nonce_expired' => 'نشست ویرایش منقضی شده است؛ صفحه را تازه کنید و دوباره ذخیره کنید.',
		'meta_capability_denied' => 'شما اجازه ویرایش این مورد را ندارید؛ چیزی ذخیره نشد.',
		'meta_unknown_field_ignored' => 'فیلد ناشناخته «{field}» نادیده گرفته شد.',
		'meta_sensitive_audit_failed' => 'ثبت گزارش حسابرسی انجام نشد؛ فیلد حساس ذخیره نشد.',
		'meta_stored_truncated' => '«{label}» ذخیره‌شده {before} نویسه بود و برای نمایش تا سقف {max} نویسه بریده شد؛ لطفاً کوتاه‌ترش کنید و دوباره ذخیره کنید.',
		'meta_stored_cleaned' => '«{label}» ذخیره‌شده معتبر نبود و پاک‌سازی شد؛ بررسی و دوباره ذخیره کنید.',
		'meta_stored_rows_dropped' => 'در «{label}» {dropped} ردیف خراب یا اضافه حذف شد و بقیه سالم ماندند؛ بررسی و دوباره ذخیره کنید.',
		'meta_stored_defaulted' => 'مقدار ذخیره‌شده «{label}» معتبر نبود و به پیش‌فرض برگشت؛ بقیه فیلدها سالم‌اند.',
		'meta_sensitive_ignored' => 'فیلد حساس «{label}» فقط با دسترسی مدیر کل ذخیره می‌شود؛ مقدار ارسالی نادیده گرفته شد و مقدار قبلی ماند.',
		'meta_save_failed' => '«{label}» ذخیره نشد؛ دوباره تلاش کنید یا با مدیر فروشگاه هماهنگ کنید.',

		// Phase 6 REST codes (08/02 §1.7 verbatim; envelope codes
		// of the closed governing list 00/04 §5.2).
		'unauthorized'           => 'برای ادامه باید وارد حساب کاربری شوید.',
		'not_found'              => 'موردی که دنبالش هستید پیدا نشد؛ نشانی را بررسی کنید یا از جستجو استفاده کنید.',
		'rate_limited'           => 'تعداد تلاش‌ها زیاد شده است؛ چند دقیقه دیگر دوباره تلاش کنید.',
		'nonce_expired'          => 'مجوز این درخواست منقضی شده است؛ صفحه را تازه کنید و دوباره تلاش کنید.',
		'core_unavailable'       => 'این بخش موقتاً در دسترس نیست؛ چند دقیقه دیگر دوباره تلاش کنید.',
		'out_of_stock'           => 'موجودی این کالا تمام شده است؛ کالای دیگری انتخاب کنید یا بعداً دوباره سر بزنید.',
		'insufficient_stock'     => 'موجودی کافی نیست؛ تعداد را به حداکثر موجودی مشخص‌شده کمتر کنید.',
		'quantity_cap'           => 'تعداد درخواستی بیش از سقف مجاز هر قلم است؛ تعداد را کمتر کنید.',
		'invalid_variation'      => 'این ترکیب ویژگی برای این کالا معتبر نیست؛ گزینه‌های کالا را دوباره انتخاب کنید.',
		'not_purchasable'        => 'این کالا از این مسیر قابل خرید نیست؛ برای خرید با فروشگاه تماس بگیرید.',
		'cart_empty'             => 'سبد خرید خالی است؛ ابتدا کالایی به سبد اضافه کنید.',
		'idempotency_conflict'   => 'این درخواست قبلاً با اطلاعات دیگری ثبت شده است؛ صفحه را تازه کنید و وضعیت سفارش را بررسی کنید.',
		'idempotency_in_progress' => 'همین درخواست در حال ثبت است؛ چند لحظه صبر کنید و وضعیت را بررسی کنید، دوباره ثبت نکنید.',
		'limit_exceeded'         => 'این درخواست از سقف مجاز گذشته است؛ تعداد یا موارد انتخابی را کمتر کنید.',
		'coupon_invalid'         => 'این کد تخفیف معتبر نیست، منقضی شده یا سقف مصرفش تمام شده است؛ کد را بررسی کنید یا بدون کد ادامه دهید.',

		// Order-notification settings codes.
		'secret_not_allowed_in_option' => 'کلید یا رمز محرمانه در تنظیمات اعلان ذخیره نمی‌شود.',
		'invalid_email' => 'نشانی ایمیل گیرنده معتبر نیست؛ ایمیل کامل و درست بنویسید.',
		'too_many_recipients' => 'تعداد گیرنده‌های ایمیل اعلان از سقف مجاز گذشته است.',
		'subject_length' => 'موضوع ایمیل اعلان بیش از حد بلند است؛ کوتاه‌ترش کنید.',
		'body_length' => 'متن ایمیل اعلان بیش از حد بلند است؛ کوتاه‌ترش کنید.',
		'unknown_placeholder' => 'جای‌نگهدار ناشناخته در متن اعلان هست؛ فقط {name} و {amount} و {tracking_last4} مجاز است.',
	];

	/**
	 * Persian text for a machine code; never returns the raw
	 * code. Parameterized templates substitute {name} params.
	 *
	 * @param array<string,scalar> $params
	 */
	public static function message(string $code, array $params = []): string
	{
		if (isset(self::MESSAGES[$code])) {
			$text = self::MESSAGES[$code];
			foreach ($params as $name => $value) {
				$text = str_replace('{' . $name . '}', (string) $value, $text);
			}
			return $text;
		}
		if (0 === strpos($code, 'unknown_placeholder:')) {
			return self::MESSAGES['unknown_placeholder'];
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
