<?php
/**
 * تست واحد OrderService (فاز ۶ گام ۳): نرمال‌سازی موبایل، قالب کد JM و
 * اعتبارسنجی فیلدهای مشتری با پیام عمومی رفرنس.
 *
 * @package JaamStore\Tests\Unit
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Orders\OrderService;
use PHPUnit\Framework\TestCase;

final class OrderServiceTest extends TestCase {

	public function test_normalize_phone_latinizes_and_strips_separators(): void {
		self::assertSame( '09121234567', OrderService::normalize_phone( '۰۹۱۲۱۲۳۴۵۶۷' ) );
		self::assertSame( '09121234567', OrderService::normalize_phone( '0912 123-4567' ) );
		self::assertSame( '09121234567', OrderService::normalize_phone( '  09121234567 ' ) );
		self::assertSame( '09121234567', OrderService::normalize_phone( '٠٩١٢١٢٣٤٥٦٧' ) );
	}

	public function test_is_valid_phone_requires_11_digits_starting_09(): void {
		self::assertTrue( OrderService::is_valid_phone( '09121234567' ) );
		self::assertFalse( OrderService::is_valid_phone( '08121234567' ) );
		self::assertFalse( OrderService::is_valid_phone( '0912123456' ) );
		self::assertFalse( OrderService::is_valid_phone( '091212345678' ) );
		self::assertFalse( OrderService::is_valid_phone( '۰۹۱۲۱۲۳۴۵۶۷' ) );
		self::assertFalse( OrderService::is_valid_phone( '' ) );
	}

	public function test_generate_code_matches_reference_formula(): void {
		for ( $i = 0; $i < 20; $i++ ) {
			$code = OrderService::generate_code();
			self::assertMatchesRegularExpression( '/^JM\d{7}[0-9A-F]{4}$/', $code );
			self::assertSame( 13, strlen( $code ) );
		}
	}

	public function test_validate_fields_boundaries(): void {
		$msg = 'لطفاً نام، شماره موبایل، نشانی و سبد خرید را بررسی کنید.';
		$ok_name = 'علی رضایی';
		$ok_phone = '09121234567';
		$ok_addr = 'تهران، خیابان ولیعصر، پلاک ۱۲';

		self::assertNull( OrderService::validate_fields( $ok_name, $ok_phone, $ok_addr ) );
		// نام کوتاه‌تر از ۳ نویسه.
		self::assertSame( $msg, OrderService::validate_fields( 'عل', $ok_phone, $ok_addr ) );
		// موبایل نامعتبر.
		self::assertSame( $msg, OrderService::validate_fields( $ok_name, '123', $ok_addr ) );
		// نشانی کوتاه‌تر از ۱۰ نویسه.
		self::assertSame( $msg, OrderService::validate_fields( $ok_name, $ok_phone, 'تهران ۱۲' ) );
		// نام بلندتر از ۱۰۰ نویسه.
		self::assertSame( $msg, OrderService::validate_fields( str_repeat( 'ا', 101 ), $ok_phone, $ok_addr ) );
	}
}
