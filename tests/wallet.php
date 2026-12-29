<?php
/** Standalone unit tests for pure JaamStore Wallet validation, currency, Jalali, CSV, and HMAC helpers. */
declare(strict_types=1);

require __DIR__ . '/../wp-content/themes/jaamstore/inc/Catalog/Normalizer.php';
require __DIR__ . '/../wp-content/themes/jaamstore/inc/Commerce/PersianDate.php';
require __DIR__ . '/../wp-content/themes/jaamstore/inc/Wallet/Ledger.php';
require __DIR__ . '/../wp-content/themes/jaamstore/inc/Wallet/Wallet.php';
require __DIR__ . '/../wp-content/themes/jaamstore/inc/Wallet/Admin/Export.php';

use JaamStore\Commerce\PersianDate;
use JaamStore\Wallet\Admin\Export;
use JaamStore\Wallet\{Ledger, Wallet};

$checks = 0;
$expect = static function ( bool $condition, string $message ) use ( &$checks ): void {
	++$checks;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
};

// Amount parsing (Persian, Arabic, Latin, separators, malformed rejections).
$expect( Ledger::parse_amount( 150000 ) === 150000, 'int amount preserved' );
$expect( Ledger::parse_amount( '۲٬۵۰۰٬۰۰۰' ) === 2500000, 'Persian digits with thousands separator' );
$expect( Ledger::parse_amount( '١,٠٠٠,٠٠٠' ) === 1000000, 'Arabic digits with ASCII comma' );
$expect( Ledger::parse_amount( ' 0050000 ' ) === 50000, 'leading zeroes stripped' );
$expect( Ledger::parse_amount( 0 ) === 0, 'zero rejected' );
$expect( Ledger::parse_amount( -500 ) === 0, 'negative int rejected' );
$expect( Ledger::parse_amount( '-500' ) === 0, 'negative string rejected' );
$expect( Ledger::parse_amount( '100.5' ) === 0, 'decimal string rejected' );
$expect( Ledger::parse_amount( 100.5 ) === 0, 'decimal float rejected' );
$expect( Ledger::parse_amount( '100abc' ) === 0, 'garbage string rejected' );
$expect( Ledger::parse_amount( PHP_INT_MAX . '9' ) === 0, 'integer overflow rejected' );

// Card Luhn validation, formatting, masking.
$expect( Ledger::valid_card( '6037991199512843' ), 'valid Luhn card accepted' );
$expect( Ledger::valid_card( '۶۰۳۷-۹۹۱۱-۹۹۵۱-۲۸۴۳' ), 'Persian formatted valid card accepted' );
$expect( ! Ledger::valid_card( '6037991199512841' ), 'bad Luhn checksum rejected' );
$expect( ! Ledger::valid_card( '60379911995128' ), 'short card rejected' );
$expect( Ledger::format_card( '6037991199512843' ) === '6037 9911 9951 2843', 'card formatted into 4-digit groups' );
$expect( Ledger::mask_card( '6037991199512843' ) === '6037 •••• •••• 2843', 'card masked keeping first and last 4' );

// Iranian IBAN (Sheba) ISO 7064 mod-97 validation.
$expect( Ledger::valid_iban( 'IR820540102680020817909002' ), 'valid Iranian IBAN accepted' );
$expect( Ledger::valid_iban( 'ir 82 0540 1026 8002 0817 9090 02' ), 'lowercase spaced valid IBAN accepted' );
$expect( ! Ledger::valid_iban( 'IR830540102680020817909002' ), 'bad IBAN checksum rejected' );
$expect( ! Ledger::valid_iban( 'DE89370400440532013000' ), 'non-Iranian IBAN rejected' );
$expect( ! Ledger::valid_iban( 'IR8205401026800208179090' ), 'short IBAN rejected' );

// Currency conversions (IRT, IRR, IRHR, IRHT).
$expect( Wallet::toman_from_wc( 50000.0, 'IRT' ) === 50000, 'IRT to Toman' );
$expect( Wallet::wc_from_toman( 50000, 'IRT' ) === 50000.0, 'Toman to IRT' );
$expect( Wallet::toman_from_wc( 500000.0, 'IRR' ) === 50000, 'IRR to Toman' );
$expect( Wallet::wc_from_toman( 50000, 'IRR' ) === 500000.0, 'Toman to IRR' );
$expect( Wallet::toman_from_wc( 500.0, 'IRHR' ) === 50000, 'IRHR (thousand Rial) to Toman' );
$expect( Wallet::wc_from_toman( 50000, 'IRHR' ) === 500.0, 'Toman to IRHR' );
$expect( Wallet::toman_from_wc( 50.0, 'IRHT' ) === 50000, 'IRHT (thousand Toman) to Toman' );
$expect( Wallet::wc_from_toman( 50000, 'IRHT' ) === 50.0, 'Toman to IRHT' );

// CSV formula injection neutralization.
$expect( Export::safe_cell( '=SUM(A1:A2)' ) === "'=SUM(A1:A2)", 'CSV formula = neutralized' );
$expect( Export::safe_cell( '+1+1' ) === "'+1+1", 'CSV formula + neutralized' );
$expect( Export::safe_cell( '-2+3' ) === "'-2+3", 'CSV formula - neutralized' );
$expect( Export::safe_cell( '@cmd' ) === "'@cmd", 'CSV formula @ neutralized' );
$expect( Export::safe_cell( "\t=1" ) === "'\t=1", 'CSV formula tab neutralized' );
$expect( Export::safe_cell( "\r=1" ) === "'\r=1", 'CSV formula CR neutralized' );
$expect( Export::safe_cell( 'شارژ کیف پول' ) === 'شارژ کیف پول', 'normal Persian CSV cell untouched' );

// Jalali date validation & leap year handling.
$expect( PersianDate::is_leap_jalali( 1403 ), '1403 is Jalali leap year' );
$expect( ! PersianDate::is_leap_jalali( 1404 ), '1404 is not Jalali leap year' );
$expect( '' !== PersianDate::parse_jalali_to_gregorian( '1403/12/30' ), '1403/12/30 leap day valid' );
$expect( '' === PersianDate::parse_jalali_to_gregorian( '1404/12/30' ), '1404/12/30 non-leap day rejected' );
$expect( '' !== PersianDate::parse_jalali_to_gregorian( '۱۴۰۵/۱۰/۰۹' ), 'Persian digit Jalali date parsed' );
$expect( '' === PersianDate::parse_jalali_to_gregorian( '1405/13/01' ), 'invalid month rejected' );

// Chained HMAC-SHA256 digest determinism & tamper sensitivity.
$h1 = Ledger::compute_hash( '', 42, 'credit', 500000, 500000, 'topup:1', 1735500000, 'unit-test-secret-key' );
$h2 = Ledger::compute_hash( '', 42, 'credit', 500000, 500000, 'topup:1', 1735500000, 'unit-test-secret-key' );
$h3 = Ledger::compute_hash( '', 42, 'credit', 500001, 500001, 'topup:1', 1735500000, 'unit-test-secret-key' );
$h4 = Ledger::compute_hash( $h1, 42, 'debit', 200000, 300000, 'pay:9', 1735500100, 'unit-test-secret-key' );
$expect( strlen( $h1 ) === 64 && hash_equals( $h1, $h2 ), 'HMAC hash is deterministic 64-hex' );
$expect( ! hash_equals( $h1, $h3 ), 'HMAC hash detects amount tampering' );
$expect( ! hash_equals( $h1, $h4 ), 'HMAC hash chains previous entry digest' );

echo "{$checks} wallet unit checks passed\n";
