<?php
declare(strict_types=1);
namespace JaamStore\UI;

use JaamStore\Catalog\Normalizer;

/**
 * Gregorian to Jalali conversion for order dates, ported from the
 * Borkowski leap-cycle algorithm used by jalaali-js (MIT).
 */
final class Jalali
{
    private const BREAKS = [
        -61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181,
        1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178,
    ];

    /** Persian digits, zero padded: ۱۴۰۵/۰۹/۲۵ */
    public static function date(int $timestamp): string
    {
        // Native ICU Persian calendar when the intl extension is loaded —
        // IntlDateFormatter first, IntlCalendar fields as a cross-check —
        // with the ported algorithm below as the always-available fallback.
        // Every path reads the same Gregorian timestamp, so wp-parsidate's
        // Persianized output filters can never double-convert these dates.
        if (class_exists(\IntlDateFormatter::class) && class_exists(\IntlCalendar::class)) {
            $zone = function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('UTC');
            $native = self::icuDate($timestamp, $zone);
            if ($native !== null) {
                return $native;
            }
        }
        $zone = function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('UTC');
        $local = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($zone)->format('Y-n-j');
        [$year, $month, $day] = self::parts($local);
        [$jy, $jm, $jd] = self::convert((int) $year, (int) $month, (int) $day);
        return Normalizer::fa(sprintf('%04d/%02d/%02d', $jy, $jm, $jd));
    }

    /**
     * ICU rendering of the Persian date, or null when the extension cannot
     * produce a plausible Jalali year (a Gregorian result means the calendar
     * was ignored, and the algorithmic path takes over).
     */
    private static function icuDate(int $timestamp, \DateTimeZone $zone): ?string
    {
        $calendar = \IntlCalendar::createInstance($zone, 'persian');
        if (!$calendar instanceof \IntlCalendar) {
            return null;
        }
        // Named arguments keep us safe from constructor-signature shifts.
        $formatter = new \IntlDateFormatter(
            locale: 'fa_IR',
            dateType: \IntlDateFormatter::NONE,
            timeType: \IntlDateFormatter::NONE,
            timezone: $zone,
            pattern: 'yyyy/MM/dd',
            calendar: $calendar,
        );
        $candidates = [];
        $formatted = $formatter->format($timestamp);
        if (is_string($formatted) && $formatted !== '') {
            $candidates[] = $formatted;
        }
        $calendar->setTime((int) ($timestamp * 1000));
        $candidates[] = sprintf(
            '%04d/%02d/%02d',
            (int) $calendar->get(\IntlCalendar::FIELD_YEAR),
            (int) $calendar->get(\IntlCalendar::FIELD_MONTH) + 1,
            (int) $calendar->get(\IntlCalendar::FIELD_DAY_OF_MONTH),
        );
        foreach ($candidates as $candidate) {
            $latin = Normalizer::digits(strtr($candidate, ['-' => '/', '.' => '/']));
            if (
                preg_match('/^(\d{4})\/(\d{2})\/(\d{2})$/D', $latin, $matches)
                && (int) $matches[1] >= 1100
                && (int) $matches[1] < 1600
            ) {
                return Normalizer::fa($latin);
            }
        }
        return null;
    }

    private static function parts(string $date): array
    {
        $bits = explode('-', $date);
        return [$bits[0] ?? '1970', $bits[1] ?? '1', $bits[2] ?? '1'];
    }

    /** @return array{0:int,1:int,2:int} */
    public static function convert(int $gy, int $gm, int $gd): array
    {
        return self::dayToJalali(self::gregorianToDay($gy, $gm, $gd));
    }

    private static function gregorianToDay(int $gy, int $gm, int $gd): int
    {
        $day = self::div(($gy + self::div($gm - 8, 6) + 100100) * 1461, 4)
            + self::div(153 * self::mod($gm + 9, 12) + 2, 5)
            + $gd - 34840408;
        $day = $day - self::div(self::div($gy + 100100 + self::div($gm - 8, 6), 100) * 3, 4) + 752;
        return $day;
    }

    /** @return array{0:int,1:int,2:int} */
    private static function dayToJalali(int $jdn): array
    {
        $gy = self::dayToGregorian($jdn);
        $jy = min($gy['gy'] - 621, (int) self::BREAKS[count(self::BREAKS) - 1] - 1);
        [$leap, $march, $cycleYear] = self::jalCal($jy);
        $k = $jdn - self::gregorianToDay($cycleYear, 3, $march);
        if ($k >= 0) {
            if ($k <= 185) {
                return [$jy, 1 + self::div($k, 31), self::mod($k, 31) + 1];
            }
            $k -= 186;
        } else {
            $jy -= 1;
            $k += 179;
            if ($leap === 1) {
                $k += 1;
            }
        }
        return [$jy, 7 + self::div($k, 30), self::mod($k, 30) + 1];
    }

    /** @return array{gy:int,gm:int,gd:int} */
    private static function dayToGregorian(int $jdn): array
    {
        $j = 4 * $jdn + 139361631;
        $j = $j + self::div(self::div(4 * $jdn + 183187720, 146097) * 3, 4) * 4 - 3908;
        $i = self::div(self::mod($j, 1461), 4) * 5 + 308;
        $gd = self::div(self::mod($i, 153), 5) + 1;
        $gm = self::mod(self::div($i, 153), 12) + 1;
        return [
            'gy' => self::div($j, 1461) - 100100 + self::div(8 - $gm, 6),
            'gm' => $gm,
            'gd' => $gd,
        ];
    }

    /** @return array{0:int,1:int,2:int} leap offset, Farvardin 1 march date, gregorian year */
    private static function jalCal(int $jy): array
    {
        $gy = $jy + 621;
        $leapJ = -14;
        $jp = self::BREAKS[0];
        $jump = 0;
        for ($i = 1; $i < count(self::BREAKS); $i++) {
            $jm = self::BREAKS[$i];
            $jump = $jm - $jp;
            if ($jy < $jm) {
                break;
            }
            $leapJ = $leapJ + self::div($jump, 33) * 8 + self::div(self::mod($jump, 33), 4);
            $jp = $jm;
        }
        $n = $jy - $jp;
        $leapJ = $leapJ + self::div($n, 33) * 8 + self::div(self::mod($n, 33) + 3, 4);
        if (self::mod($jump, 33) === 4 && $jump - $n === 4) {
            $leapJ += 1;
        }
        $leapG = self::div($gy, 4) - self::div((self::div($gy, 100) + 1) * 3, 4) - 150;
        return [self::leapFromCycle($jump, $n), 20 + $leapJ - $leapG, $gy];
    }

    private static function leapFromCycle(int $jump, int $n): int
    {
        $adjusted = $n;
        if ($jump - $n < 6) {
            $adjusted = $n - $jump + self::div($jump + 4, 33) * 33;
        }
        $leap = self::mod(self::mod($adjusted + 1, 33) - 1, 4);
        return $leap === -1 ? 4 : $leap;
    }

    private static function div(int $a, int $b): int
    {
        return intdiv($a, $b);
    }

    private static function mod(int $a, int $b): int
    {
        return $a - intdiv($a, $b) * $b;
    }
}
