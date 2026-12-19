<?php
/**
 * تست‌های مشخصات‌محور اعتبارسنجی سفارش (دور ۵ — سند فاز ۶ TASKS بند T3):
 * نام ۳..۱۰۰، موبایل ^09\d{9}$ پس از لاتین‌سازی و حذف فاصله/خط تیره،
 * نشانی ۱۰..۵۰۰، کد JM + هفت رقم پایانی زمان + چهار هگز بزرگ، و پیام
 * خطای واحد فارسی عیناً.
 *
 * @package JaamStore\Tests\Unit
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Orders\OrderService;
use PHPUnit\Framework\TestCase;

final class OrderValidationSpecTest extends TestCase {

	private const VALID_NAME    = 'علی رضایی';
	private const VALID_PHONE   = '09123456789';
	private const VALID_ADDRESS = 'اصفهان، خیابان فردوسی، جنب بانک صادرات، پلاک ۷۷';

	public function test_normalize_phone_latinizes_and_strips_separators(): void {
		self::assertSame( '09123456789', OrderService::normalize_phone( '۰۹۱۲۳۴۵۶۷۸۹' ) );
		self::assertSame( '09123456789', OrderService::normalize_phone( '0912 345 6789' ) );
		self::assertSame( '09123456789', OrderService::normalize_phone( '0912-345-6789' ) );
		self::assertSame( '09123456789', OrderService::normalize_phone( '  09123456789  ' ) );
	}

	public function test_is_valid_phone_regex_from_spec(): void {
		self::assertTrue( OrderService::is_valid_phone( '09123456789' ) );
		self::assertTrue( OrderService::is_valid_phone( '09987654321' ) );

		self::assertFalse( OrderService::is_valid_phone( '9123456789' ), 'بدون صفر اول' );
		self::assertFalse( OrderService::is_valid_phone( '0912345678' ), '۱۰ رقمی' );
		self::assertFalse( OrderService::is_valid_phone( '091234567890' ), '۱۲ رقمی' );
		self::assertFalse( OrderService::is_valid_phone( '08123456789' ), 'شروع با ۰۸' );
		self::assertFalse( OrderService::is_valid_phone( '+989123456789' ), 'فرمت بین‌المللی پذیرفته نیست' );
		self::assertFalse( OrderService::is_valid_phone( '' ) );
	}

	public function test_validate_fields_accepts_valid_input(): void {
		self::assertNull( OrderService::validate_fields( self::VALID_NAME, self::VALID_PHONE, self::VALID_ADDRESS ) );
	}

	public function test_validate_fields_after_phone_normalization(): void {
		// مسیر کامل: نرمال‌سازی موبایل (ارقام فارسی + فاصله/خط تیره) سپس اعتبارسنجی.
		foreach ( [ '۰۹۱۲۳۴۵۶۷۸۹', '0912 345 6789', '0912-345-6789' ] as $raw ) {
			$phone = OrderService::normalize_phone( $raw );
			self::assertNull( OrderService::validate_fields( self::VALID_NAME, $phone, self::VALID_ADDRESS ), $raw );
		}
	}

	public function test_validate_fields_name_length_bounds(): void {
		self::assertNotNull( OrderService::validate_fields( 'اب', self::VALID_PHONE, self::VALID_ADDRESS ), 'نام ۲ نویسه‌ای رد' );
		self::assertNull( OrderService::validate_fields( 'علی', self::VALID_PHONE, self::VALID_ADDRESS ), 'نام ۳ نویسه‌ای قبول' );
		self::assertNull( OrderService::validate_fields( str_repeat( 'ا', 100 ), self::VALID_PHONE, self::VALID_ADDRESS ), 'نام ۱۰۰ نویسه‌ای قبول' );
		self::assertNotNull( OrderService::validate_fields( str_repeat( 'ا', 101 ), self::VALID_PHONE, self::VALID_ADDRESS ), 'نام ۱۰۱ نویسه‌ای رد' );
		self::assertNotNull( OrderService::validate_fields( '   ', self::VALID_PHONE, self::VALID_ADDRESS ), 'نام فقط فاصله رد' );
	}

	public function test_validate_fields_address_length_bounds(): void {
		self::assertNotNull( OrderService::validate_fields( self::VALID_NAME, self::VALID_PHONE, str_repeat( 'ا', 9 ) ), 'نشانی ۹ نویسه‌ای رد' );
		self::assertNull( OrderService::validate_fields( self::VALID_NAME, self::VALID_PHONE, str_repeat( 'ا', 10 ) ), 'نشانی ۱۰ نویسه‌ای قبول' );
		self::assertNull( OrderService::validate_fields( self::VALID_NAME, self::VALID_PHONE, str_repeat( 'ا', 500 ) ), 'نشانی ۵۰۰ نویسه‌ای قبول' );
		self::assertNotNull( OrderService::validate_fields( self::VALID_NAME, self::VALID_PHONE, str_repeat( 'ا', 501 ) ), 'نشانی ۵۰۱ نویسه‌ای رد' );
	}

	public function test_validate_fields_rejects_bad_phone_and_uses_single_message(): void {
		$error = OrderService::validate_fields( self::VALID_NAME, '12345', self::VALID_ADDRESS );
		self::assertSame( 'لطفاً نام، شماره موبایل، نشانی و سبد خرید را بررسی کنید.', $error );

		// هر خطایی همان پیام واحد است (عین رفرنس).
		self::assertSame( $error, OrderService::validate_fields( 'اب', self::VALID_PHONE, self::VALID_ADDRESS ) );
		self::assertSame( $error, OrderService::validate_fields( self::VALID_NAME, self::VALID_PHONE, 'کوتاه' ) );
	}

	public function test_generate_code_format_from_spec(): void {
		for ( $i = 0; $i < 10; $i++ ) {
			$code = OrderService::generate_code();
			self::assertMatchesRegularExpression( '/^JM\d{7}[0-9A-F]{4}$/', $code, $code );

			$digits = substr( $code, 2, 7 );
			$candidates = [ substr( (string) time(), -7 ), substr( (string) ( time() - 1 ), -7 ) ];
			self::assertContains( $digits, $candidates, 'هفت رقم پایانی تایم‌استمپ' );
		}
	}

	public function test_generate_code_is_effectively_unique(): void {
		$codes = [];
		for ( $i = 0; $i < 10; $i++ ) {
			$codes[] = OrderService::generate_code();
		}
		self::assertCount( 10, array_unique( $codes ) );
	}
}
