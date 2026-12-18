<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Bilingual search alias table (phase 3 step 2 §3.1 rule 5).
 *
 * One data table, two-way, whole-token only: every variant maps to
 * the canonical (Latin) token, so a query typed in either script
 * reaches the same canonical token the index stores. The plan names
 * this file data/search-aliases.php; builder B file ownership
 * (Catalog/Normalize*) places the same table here instead — the
 * integrator may move it, the table itself is the contract.
 *
 * Keys are POST-normalization spellings (Arabic ي/ك already folded
 * to ی/ک, آ folded to ا, digits Latin, Latin lower-case), because
 * Normalizer applies this table after those folds.
 */
final class NormalizeAliases
{
    /**
     * Canonical token => variant spellings (canonical itself implied).
     *
     * @var array<string, list<string>>
     */
    public const GROUPS = [
        'iphone'    => ['ایفون', 'آیفون'],
        'apple'     => ['اپل'],
        'samsung'   => ['سامسونگ'],
        'galaxy'    => ['گلکسی'],
        'xiaomi'    => ['شیائومی', 'شیایومی', 'شیاومی'],
        'redmi'     => ['ردمی'],
        'poco'      => ['پوکو'],
        'honor'     => ['انر', 'هانر'],
        'huawei'    => ['هواوی', 'هواووی'],
        'motorola'  => ['موتورولا'],
        'macbook'   => ['مکبوک'],
        'airpod'    => ['ایرپاد'],
        'airpods'   => ['ایرپادز'],
        'watch'     => ['واچ'],
        'buds'      => ['بادز'],
        'powerbank' => ['پاوربانک'],
        'pro'       => ['پرو'],
        'max'       => ['مکس'],
        'ultra'     => ['اولترا'],
        'plus'      => ['پلاس'],
        'mini'      => ['مینی'],
        'lite'      => ['لایت'],
        'note'      => ['نوت'],
        'air'       => ['ایر'],
        'ipad'      => ['ایپد'],
        'nokia'     => ['نوکیا'],
        'realme'    => ['ریلمی'],
        'nothing'   => ['ناتینگ'],
    ];

    /**
     * Multi-token phrases (after ZWNJ/space/hyphen splitting) that
     * collapse to one canonical token: «مک‌بوک»/«مک بوک»/mac-book,
     * «ای فون», «پاور بانک». Key is the space-joined token sequence.
     *
     * @var array<string, string>
     */
    public const PHRASES = [
        'مک بوک'   => 'macbook',
        'mac book'  => 'macbook',
        'ای فون'    => 'iphone',
        'پاور بانک' => 'powerbank',
        'power bank' => 'powerbank',
    ];

    /**
     * Series letters spoken before a model number (§3.1 rule 5):
     * «ای ۵۶» = a56, «اس ۲۶» = s26, «ایکس ۶» = x6. Applied only when
     * the next token is numeric, so the word «ای» alone is untouched.
     *
     * @var array<string, string>
     */
    public const SERIES_LETTERS = [
        'ای'   => 'a',
        'اس'   => 's',
        'ایکس' => 'x',
        'ام'   => 'm',
        'جی'   => 'g',
    ];

    /** @var array<string, string>|null variant => canonical, built once */
    private static ?array $map = null;

    /** Canonical form of one normalized token (itself if no alias). */
    public static function canonical(string $token): string
    {
        if (null === self::$map) {
            self::$map = [];
            foreach (self::GROUPS as $canonical => $variants) {
                self::$map[$canonical] = $canonical;
                foreach ($variants as $variant) {
                    // Variants are stored pre-fold for readability;
                    // fold آ→ا here so lookup keys match pipeline output.
                    self::$map[str_replace('آ', 'ا', $variant)] = $canonical;
                }
            }
        }
        return self::$map[$token] ?? $token;
    }

    /** True when the token participates in an alias group. */
    public static function isAlias(string $token): bool
    {
        return self::canonical($token) !== $token
            || isset(self::GROUPS[$token]);
    }
}
