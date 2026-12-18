<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

use JaamStoreCore\Options\Grapheme;

/**
 * Cheap-substitute product guard (§7.1): renaming, recategorizing,
 * keeping the old product and waiting are not escape routes. Name
 * similarity uses the canon formulas exactly: token overlap
 * |A∩B|/min(|A|,|B|) >= 0.8, edit similarity
 * 1 - levenshtein/max(len) >= 0.85 on the full normalized string,
 * same brand_key + same numeric model tokens, or same SKU prefix
 * + model. A similar product that exists (published, out of
 * stock, hidden, inquiry) or was trashed/unpublished within 180
 * days makes the new product a substitute: its cumulative
 * baseline is the lowest baseline of the similar products.
 *
 * Fix round 3 (security §3.5): similarity runs on CANONICAL
 * bilingual tokens. The catalog is Persian; a substitute named
 * in the other language («آیفون 17 پرو مکس 256» vs
 * "iPhone 17 Pro Max 256", "Apple iPhone seventeen pro max",
 * long shop-style Persian titles) previously escaped every
 * route. Brands, model qualifiers, number words and glued
 * forms map to one canonical token set, and shop filler words
 * (گوشی/مدل/ظرفیت/…) drop out, before the canon formulas run.
 */
final class SubstituteProductGuard
{
    public const WINDOW_DAYS = 180;

    /** Canon normalization: NFC, drop ZWNJ/diacritics/tatweel, fold ي/ك, digits to Latin, drop punctuation, squeeze spaces. */
    public static function normalizeName(string $name): string
    {
        $s = Grapheme::nfc($name);
        $s = strtr($s, [
            'ي' => 'ی', 'ك' => 'ک', "\u{200C}" => '', "\u{0640}" => '',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $s = (string) preg_replace('/[\x{064B}-\x{0652}\x{0670}]/u', '', $s);
        // Glued CamelCase (iPhone17ProMax) splits before lowering.
        $s = (string) preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $s);
        $s = mb_strtolower($s, 'UTF-8');
        $s = (string) preg_replace('/[^\p{L}\p{N}\s\-_\/]+/u', ' ', $s);
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    /** Tokens split on space, -, _, / and letter/digit boundaries (A56 -> a, 56). @return string[] */
    public static function tokens(string $normalized): array
    {
        $spaced = (string) preg_replace('/([\p{L}])(\d)/u', '$1 $2', $normalized);
        $spaced = (string) preg_replace('/(\d)([\p{L}])/u', '$1 $2', $spaced);
        $parts = preg_split('/[\s\-_\/]+/u', $spaced) ?: [];
        return array_values(array_unique(array_filter($parts, static fn (string $p): bool => '' !== $p)));
    }

    public static function tokenOverlap(string $a, string $b): float
    {
        $ta = self::canonicalTokens($a);
        $tb = self::canonicalTokens($b);
        if ([] === $ta || [] === $tb) {
            return 0.0;
        }
        return count(array_intersect($ta, $tb)) / min(count($ta), count($tb));
    }

    public static function editSimilarity(string $a, string $b): float
    {
        $la = mb_strlen($a, 'UTF-8');
        $lb = mb_strlen($b, 'UTF-8');
        if (0 === $la || 0 === $lb) {
            return 0.0;
        }
        return 1.0 - self::levenshteinUtf8($a, $b) / max($la, $lb);
    }

    /** Character-level Levenshtein (PHP's is byte-level). */
    public static function levenshteinUtf8(string $a, string $b): int
    {
        $ca = mb_str_split($a);
        $cb = mb_str_split($b);
        $prev = range(0, count($cb));
        foreach ($ca as $i => $charA) {
            $cur = [$i + 1];
            foreach ($cb as $j => $charB) {
                $cur[] = min(
                    $prev[$j + 1] + 1,
                    $cur[$j] + 1,
                    $prev[$j] + ($charA === $charB ? 0 : 1)
                );
            }
            $prev = $cur;
        }
        return $prev[count($cb)];
    }

    /** @return string[] numeric model tokens */
    public static function modelTokens(string $normalized): array
    {
        return array_values(array_filter(
            self::canonicalTokens($normalized),
            static fn (string $t): bool => 1 === preg_match('/^\d+$/', $t)
        ));
    }

    /**
     * Digit-bearing canonical tokens that name the model, not
     * the storage variant (17, a54, s24 — not 256/512).
     *
     * @return string[]
     */
    private static function modelNumberTokens(string $normalized): array
    {
        $capacity = ['32', '64', '128', '256', '512', '1024', '2048'];
        return array_values(array_unique(array_filter(
            self::canonicalTokens($normalized),
            static fn (string $t): bool => 1 === preg_match('/\d/', $t)
                && !in_array($t, $capacity, true)
        )));
    }

    /**
     * Canonical bilingual tokens of a normalized name: Persian
     * and English spellings of the same brand/model collapse to
     * one token, number words become digits, glued forms expand,
     * shop filler drops. This is the set every similarity route
     * judges — the canon thresholds are unchanged.
     *
     * @return string[]
     */
    public static function canonicalTokens(string $normalized): array
    {
        // Camel-split pairs re-join BEFORE stopword dropping
        // (iPhone -> i + phone, and phone alone is filler).
        $raw = self::tokens($normalized);
        $merged = [];
        for ($i = 0; $i < count($raw); $i++) {
            $pair = ($raw[$i] ?? '') . ' ' . ($raw[$i + 1] ?? '');
            $joinedPair = ['i phone' => 'iphone', 'mac book' => 'macbook',
                'air pods' => 'airpods', 'i pad' => 'ipad',
                'one plus' => 'oneplus'][$pair] ?? null;
            if (null !== $joinedPair) {
                $merged[] = $joinedPair;
                $i++;
            } else {
                $merged[] = $raw[$i];
            }
        }
        $out = [];
        foreach ($merged as $token) {
            $mapped = self::TOKEN_MAP[$token] ?? $token;
            foreach (explode(' ', $mapped) as $piece) {
                if ('' === $piece || isset(self::STOPWORDS[$piece])) {
                    continue;
                }
                $out[] = $piece;
            }
        }
        // 'i phone' (camel-split iPhone) and friends re-join.
        $joined = implode(' ', $out);
        $joined = strtr($joined, [
            'i phone' => 'iphone', 'mac book' => 'macbook',
            'air pods' => 'airpods', 'i pad' => 'ipad',
            'one plus' => 'oneplus', 'apple watch' => 'applewatch',
        ]);
        return '' === $joined ? []
            : array_values(array_unique(explode(' ', $joined)));
    }

    /** Brand key in either language -> one canonical brand. */
    public static function canonicalBrand(string $brandKey): string
    {
        $tokens = self::canonicalTokens(self::normalizeName($brandKey));
        return implode(' ', $tokens);
    }

    /** Shop filler that carries no product identity. */
    private const STOPWORDS = [
        'گوشی' => true, 'موبایل' => true, 'مدل' => true, 'ظرفیت' => true,
        'خرید' => true, 'قیمت' => true, 'فروشگاه' => true, 'اصل' => true,
        'گارانتی' => true, 'حافظه' => true, 'داخلی' => true, 'جدید' => true,
        'phone' => true, 'mobile' => true, 'model' => true,
        'capacity' => true, 'buy' => true, 'price' => true,
        'original' => true, 'warranty' => true, 'storage' => true,
        'gb' => true, 'tb' => true, 'ram' => true, 'inch' => true,
        'گیگابایت' => true, 'گیگ' => true, 'ترابایت' => true,
        'اینچ' => true, 'رم' => true, 'the' => true, 'with' => true,
    ];

    /**
     * Persian/English token -> canonical token (space = expand).
     * Brands and model lines of the real catalog first.
     */
    private const TOKEN_MAP = [
        // Brands / product lines.
        'اپل' => 'apple', 'آیفون' => 'iphone', 'ایفون' => 'iphone',
        'آیپد' => 'ipad', 'ایرپاد' => 'airpods', 'مکبوک' => 'macbook',
        'ایمک' => 'imac', 'سامسونگ' => 'samsung', 'گلکسی' => 'galaxy',
        'شیائومی' => 'xiaomi', 'ردمی' => 'redmi', 'پوکو' => 'poco',
        'هواوی' => 'huawei', 'آنر' => 'honor', 'ریلمی' => 'realme',
        'وانپلاس' => 'oneplus', 'ناتینگ' => 'nothing', 'گوگل' => 'google',
        'پیکسل' => 'pixel', 'سونی' => 'sony', 'انکر' => 'anker',
        'بوز' => 'bose', 'جیبیال' => 'jbl', 'الجی' => 'lg',
        'نوکیا' => 'nokia', 'موتورولا' => 'motorola', 'اوپو' => 'oppo',
        'ویوو' => 'vivo', 'ایسوس' => 'asus', 'لنوو' => 'lenovo',
        'اچپی' => 'hp', 'دل' => 'dell', 'اماسای' => 'msi',
        // Model qualifiers.
        'پرو' => 'pro', 'مکس' => 'max', 'پرومکس' => 'pro max',
        'پلاس' => 'plus', 'اولترا' => 'ultra', 'مینی' => 'mini',
        'ایر' => 'air', 'نوت' => 'note', 'لایت' => 'lite',
        'فولد' => 'fold', 'فلیپ' => 'flip', 'واچ' => 'watch',
        'ساعت' => 'watch', 'هوشمند' => 'smart', 'اسپیکر' => 'speaker',
        'هدفون' => 'headphone', 'هندزفری' => 'earbuds',
        'لپتاپ' => 'laptop', 'تبلت' => 'tablet', 'کارکرده' => 'used',
        'دوسیم' => 'dual', 'سیمکارت' => 'sim', 'وایفای' => 'wifi',
        'سلولار' => 'cellular', 'اس' => 's', 'ای' => 'a', 'مشکی' => 'black', 'سفید' => 'white',
        'آبی' => 'blue', 'قرمز' => 'red', 'سبز' => 'green',
        'خاکستری' => 'gray', 'نقره‌ای' => 'silver', 'طلایی' => 'gold',
        'بنفش' => 'purple', 'صورتی' => 'pink', 'زرد' => 'yellow',
        'نارنجی' => 'orange', 'تیتانیوم' => 'titanium',
        // English number words (seventeen -> 17).
        'zero' => '0', 'two' => '2', 'three' => '3',
        'four' => '4', 'five' => '5', 'six' => '6', 'seven' => '7',
        'eight' => '8', 'nine' => '9', 'ten' => '10',
        'eleven' => '11', 'twelve' => '12', 'thirteen' => '13',
        'fourteen' => '14', 'fifteen' => '15', 'sixteen' => '16',
        'seventeen' => '17', 'eighteen' => '18', 'nineteen' => '19',
        'twenty' => '20', 'thirty' => '30', 'forty' => '40',
        'fifty' => '50', 'sixty' => '60', 'seventy' => '70',
        'eighty' => '80', 'ninety' => '90', 'hundred' => '100',
        // Persian number words.
        'دو' => '2', 'سه' => '3', 'چهار' => '4',
        'پنج' => '5', 'شش' => '6', 'هفت' => '7', 'هشت' => '8',
        'نه' => '9', 'ده' => '10', 'یازده' => '11', 'دوازده' => '12',
        'سیزده' => '13', 'چهارده' => '14', 'پانزده' => '15',
        'شانزده' => '16', 'هفده' => '17', 'هجده' => '18',
        'نوزده' => '19', 'بیست' => '20',
    ];

    /**
     * @param array{title:string,brand_key?:string,sku?:string} $a
     * @param array{title:string,brand_key?:string,sku?:string} $b
     * @return string|null similarity route or null
     */
    public static function similar(array $a, array $b): ?string
    {
        $na = self::normalizeName((string) $a['title']);
        $nb = self::normalizeName((string) $b['title']);
        if ('' === $na || '' === $nb) {
            return null;
        }
        // Model-number veto (fix round 3): iPhone 16 vs iPhone 17
        // token-overlaps 0.8, but a different generation is a
        // genuinely different product — blocking its creation as
        // a "substitute" would be a false positive. Digit tokens
        // are model tokens except storage capacities (256 vs 512
        // is the same model, another variant). Veto only when
        // both sides name model numbers and neither set contains
        // the other (a title that merely omits the number still
        // matches).
        $numbersA = self::modelNumberTokens($na);
        $numbersB = self::modelNumberTokens($nb);
        if ([] !== $numbersA && [] !== $numbersB
            && [] !== array_diff($numbersA, $numbersB)
            && [] !== array_diff($numbersB, $numbersA)) {
            return null;
        }
        if (self::tokenOverlap($na, $nb) >= 0.8) {
            return 'token_overlap';
        }
        $ca = implode(' ', self::canonicalTokens($na));
        $cb = implode(' ', self::canonicalTokens($nb));
        if ('' !== $ca && '' !== $cb && self::editSimilarity($ca, $cb) >= 0.85) {
            return 'edit_similarity';
        }
        $brandA = self::canonicalBrand((string) ($a['brand_key'] ?? ''));
        $brandB = self::canonicalBrand((string) ($b['brand_key'] ?? ''));
        $modelA = self::modelTokens($na);
        $modelB = self::modelTokens($nb);
        sort($modelA);
        sort($modelB);
        if ('' !== $brandA && $brandA === $brandB && [] !== $modelA && $modelA === $modelB) {
            return 'brand_model';
        }
        $skuA = strtolower(trim((string) ($a['sku'] ?? '')));
        $skuB = strtolower(trim((string) ($b['sku'] ?? '')));
        if ('' !== $skuA && '' !== $skuB && [] !== $modelA && $modelA === $modelB) {
            $prefixA = (string) preg_replace('/\d+.*$/', '', $skuA);
            $prefixB = (string) preg_replace('/\d+.*$/', '', $skuB);
            if ('' !== $prefixA && $prefixA === $prefixB) {
                return 'sku_prefix_model';
            }
        }
        return null;
    }

    /**
     * Creation/first-pricing decision (fix round 2, security T6:
     * the guard existed but no creation hook called it, so a
     * seller could publish a cheap same-name substitute and the
     * price guard never entered the game).
     *
     * Canon (§7.1): a genuinely new product's initial price is
     * exempt from percent comparison — zero/negative and
     * sale>=regular still reject — but a product similar to one
     * that exists (any status incl. out-of-stock/hidden/inquiry)
     * or was trashed/unpublished/renamed-away within 180 days
     * inherits the lowest cumulative baseline of the similar
     * products: >20% below it rejects for the seller, 10-20%
     * needs second confirm + reason, and only manage_options
     * releases the transfer (audited by the caller).
     *
     * @param array{title:string,brand_key?:string,sku?:string,
     *              regular_price:?int,sale_price:?int} $new
     * @param array<int,array{id:int,title:string,brand_key?:string,sku?:string,
     *              baseline_regular:?int,baseline_sale:?int,
     *              abandoned_at:?int,names?:string[]}> $candidates
     *              abandoned_at null = product still exists;
     *              names = historical titles still in the window
     * @return array{decision:string,reasons:string[],similar_id:?int,
     *               route:?string,baseline_regular:?int,baseline_sale:?int}
     */
    public static function creationDecision(
        array $new,
        array $candidates,
        bool $isAdmin = false,
        bool $confirmedWithReason = false,
        ?int $now = null
    ): array {
        $now = $now ?? time();
        $windowStart = $now - self::WINDOW_DAYS * 86400;
        $similarId = null;
        $route = null;
        $baseRegular = null;
        $baseSale = null;
        foreach ($candidates as $candidate) {
            $abandonedAt = $candidate['abandoned_at'] ?? null;
            if (null !== $abandonedAt && (int) $abandonedAt < $windowStart) {
                continue; // outside the 180-day window
            }
            $titles = array_merge(
                [(string) ($candidate['title'] ?? '')],
                array_map('strval', (array) ($candidate['names'] ?? []))
            );
            $hit = null;
            foreach ($titles as $title) {
                $hit = self::similar($new, [
                    'title' => $title,
                    'brand_key' => (string) ($candidate['brand_key'] ?? ''),
                    'sku' => (string) ($candidate['sku'] ?? ''),
                ]);
                if (null !== $hit) {
                    break;
                }
            }
            if (null === $hit) {
                continue;
            }
            $similarId = (int) ($candidate['id'] ?? 0);
            $route = $hit;
            $reg = $candidate['baseline_regular'] ?? null;
            $sale = $candidate['baseline_sale'] ?? null;
            if (null !== $reg && (int) $reg > 0) {
                $baseRegular = null === $baseRegular
                    ? (int) $reg : min($baseRegular, (int) $reg);
            }
            if (null !== $sale && (int) $sale > 0) {
                $baseSale = null === $baseSale
                    ? (int) $sale : min($baseSale, (int) $sale);
            }
        }
        $decision = CouponCapGuard::singlePriceDecision(
            null,
            isset($new['regular_price']) ? (int) $new['regular_price'] : null,
            null,
            isset($new['sale_price']) ? (int) $new['sale_price'] : null,
            $baseRegular,
            $baseSale,
            $isAdmin,
            $confirmedWithReason
        );
        $reasons = $decision['reasons'];
        if (null !== $similarId && 'allow' !== $decision['decision']) {
            $reasons[] = 'substitute_product';
        }
        return [
            'decision' => $decision['decision'],
            'reasons' => array_values(array_unique($reasons)),
            'similar_id' => $similarId,
            'route' => $route,
            'baseline_regular' => $baseRegular,
            'baseline_sale' => $baseSale,
        ];
    }
}
