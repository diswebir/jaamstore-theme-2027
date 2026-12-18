<?php
declare(strict_types=1);

namespace JaamStoreCore\Meta;

/**
 * Safe trust-badge + map-iframe extraction (JS-P2-T44, T45).
 *
 * There is no "free HTML" field: pasted badge code is parsed and only
 * the recognised pattern (https link + https image, both on the
 * issuing body's allowed domain) is extracted and rebuilt by core.
 * Script, on* handlers, iframe and unknown domains are rejected and
 * the previously stored badge stays untouched (atomic replace).
 * Map iframes accept only allowlisted map domains over https; core
 * stores just the src and renders safe attributes itself.
 */
final class TrustBadgeExtractor
{
    /** provider => allowed registrable domains (subdomains included) */
    public const PROVIDERS = [
        'enamad' => ['enamad.ir'],
        'samandehi' => ['samandehi.ir'],
        'ecunion' => ['ecunion.ir'],
    ];

    private const MAP_DOMAINS = ['google.com', 'neshan.org', 'balad.ir'];

    /**
     * @return array{href:string,img_src:string,alt:string}|null
     */
    public static function extract(string $html): ?array
    {
        if (preg_match('/<\s*(script|iframe|object|embed|form|link|meta)\b/i', $html)
            || preg_match('/\son\w+\s*=/i', $html)
            || preg_match('/javascript\s*:/i', $html)) {
            return null;
        }
        if (!preg_match('/<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']/i', $html, $a)
            || !preg_match('/<img\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\']/i', $html, $img)) {
            return null;
        }
        $href = trim(html_entity_decode($a[1], ENT_QUOTES, 'UTF-8'));
        $src = trim(html_entity_decode($img[1], ENT_QUOTES, 'UTF-8'));
        $provider = self::providerForUrl($href);
        if (null === $provider || !self::urlAllowedFor($provider, $src)
            || preg_match('/\.svg(\?|#|$)/i', $src)) {
            return null; // badge image is never SVG (logo-only rule)
        }
        $alt = '';
        if (preg_match('/<img\b[^>]*\balt\s*=\s*["\']([^"\']*)["\']/i', $html, $m)) {
            $alt = trim(strip_tags(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')));
            if (MetaRegistry::graphemeLength($alt) > 160) {
                $alt = MetaRegistry::graphemeSlice($alt, 160);
            }
        }
        return ['href' => $href, 'img_src' => $src, 'alt' => $alt, 'provider' => $provider];
    }

    public static function providerForUrl(string $url): ?string
    {
        foreach (array_keys(self::PROVIDERS) as $provider) {
            if (self::urlAllowedFor($provider, $url)) {
                return $provider;
            }
        }
        return null;
    }

    public static function urlAllowedFor(string $provider, string $url): bool
    {
        $domains = self::PROVIDERS[$provider] ?? null;
        if (null === $domains || strlen($url) > 2048) {
            return false;
        }
        $host = self::httpsHost($url);
        if (null === $host) {
            return false;
        }
        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return true;
            }
        }
        return false;
    }

    /** Extract a safe map iframe src, or null when not allowlisted. */
    public static function mapIframeSrc(string $html): ?string
    {
        $src = trim($html);
        if (str_contains($src, '<')) {
            if (preg_match('/<\s*(script|object|embed|form)\b/i', $src)
                || preg_match('/\son\w+\s*=/i', $src)
                || !preg_match('/<iframe\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\']/i', $src, $m)) {
                return null;
            }
            $src = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
        }
        if (strlen($src) > 2048) {
            return null;
        }
        $host = self::httpsHost($src);
        if (null === $host) {
            return null;
        }
        foreach (self::MAP_DOMAINS as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return $src;
            }
        }
        return null;
    }

    /** Clean-URL gate: no whitespace/quotes/backtick/backslash/control. */
    public static function isCleanUrl(string $url): bool
    {
        return '' !== $url && strlen($url) <= 2048
            && !preg_match('/[\x00-\x20\x7F"\'`<>\\\\]/', $url);
    }

    private static function httpsHost(string $url): ?string
    {
        if (!self::isCleanUrl($url)) {
            return null;
        }
        $parts = parse_url($url);
        if (is_array($parts) && isset($parts['port']) && 443 !== (int) $parts['port']) {
            return null; // nonstandard port rejected
        }
        if (!is_array($parts)
            || 'https' !== strtolower((string) ($parts['scheme'] ?? ''))
            || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        return strtolower((string) $parts['host']);
    }
}
