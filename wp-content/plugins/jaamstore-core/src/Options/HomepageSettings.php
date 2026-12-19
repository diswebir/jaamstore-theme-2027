<?php
declare(strict_types=1);

namespace JaamStoreCore\Options;

/**
 * JS-P5-T01 — homepage settings DTO from the decoded panel options
 * (tab 4, OptionsSchema). Pure: no option/meta reads, no defaults
 * invented here (schema owns defaults; text caps are phase-2 canon
 * enforced by OptionsValidator/Decoder). This layer only enforces
 * item-count caps (plan 05/01 §2.2), drops invalid items with an
 * explicit warning, and keeps links http/https-only (empty = not
 * clickable, never '#'). Corrupt/legacy data never fatals.
 */
final class HomepageSettings
{
    public const SECTIONS = ['hero', 'side_banners', 'category_orbs', 'rail_1',
        'dual_banners', 'brands', 'rail_2', 'magazine_benefits'];

    /**
     * @param array<string,mixed> $options decoded OptionsStore::get()
     * @return array{sections:list<array{key:string}>,hero_slides:list<array<string,mixed>>,
     *   side_banners:list<array<string,mixed>>,category_orbs:list<array<string,mixed>>,
     *   rails:list<array<string,mixed>>,dual_banners:list<array<string,mixed>>,
     *   brand_keys:list<string>,benefits:list<array<string,mixed>>,
     *   magazine_title:string,warnings:list<string>}
     */
    public static function fromOptions(array $options): array
    {
        $warnings = [];
        $sections = self::sections($options['home_sections'] ?? null, $warnings);
        $dual = self::items($options['dual_banners'] ?? null, 2, 'dual_banners', $warnings);
        if (count($dual) !== 2) {
            if ($dual !== []) {
                $warnings[] = 'dual_banners: exactly 2 cards required, section omitted';
            }
            $dual = [];
        }
        $benefits = self::items($options['benefits'] ?? null, 4, 'benefits', $warnings);
        if (count($benefits) < 2) {
            $benefits = [];
        }
        return [
            'sections' => $sections,
            'hero_slides' => self::items($options['hero_slides'] ?? null, 6, 'hero_slides', $warnings),
            'side_banners' => self::items($options['hero_side_banners'] ?? null, 2, 'hero_side_banners', $warnings),
            'category_orbs' => self::items($options['category_orbs'] ?? null, 12, 'category_orbs', $warnings),
            'rails' => self::rails($options['home_rails'] ?? null, $warnings),
            'dual_banners' => $dual,
            'brand_keys' => self::brandKeys($options['brand_items'] ?? null, $warnings),
            'brand_items' => self::brandItems($options['brand_items'] ?? null, $warnings),
            'benefits' => $benefits,
            'magazine_title' => is_string($options['magazine_title'] ?? null) ? trim($options['magazine_title']) : '',
            'warnings' => $warnings,
        ];
    }

    /** @param list<string> $warnings @return list<array{key:string}> enabled, panel order */
    private static function sections(mixed $raw, array &$warnings): array
    {
        if (!is_array($raw) || $raw === []) {
            return array_map(static fn (string $k): array => ['key' => $k], self::SECTIONS);
        }
        $out = [];
        foreach ($raw as $row) {
            $key = is_array($row) && is_string($row['key'] ?? null) ? $row['key'] : '';
            if (!in_array($key, self::SECTIONS, true) || in_array($key, array_column($out, 'key'), true)) {
                $warnings[] = 'home_sections: unknown/duplicate section dropped';
                continue;
            }
            if (!empty($row['enabled'])) {
                $out[] = ['key' => $key];
            }
        }
        return $out;
    }

    /**
     * Normalize repeater rows: strings trimmed, url http/https-only,
     * image kept as {id,url} when valid. Rows with no title/label/name
     * and no image are dropped. Count cap truncates with a warning
     * (count cap only — text is never silently cut here).
     *
     * @param list<string> $warnings @return list<array<string,mixed>>
     */
    private static function items(mixed $raw, int $cap, string $field, array &$warnings): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                $warnings[] = "$field: non-array row dropped";
                continue;
            }
            $item = [];
            foreach ($row as $k => $v) {
                if (is_string($v)) {
                    $item[$k] = trim($v);
                } elseif (is_int($v) || is_bool($v)) {
                    $item[$k] = $v;
                } elseif ($k === 'image' && is_array($v)) {
                    $url = self::httpUrl(is_string($v['url'] ?? null) ? $v['url'] : '');
                    $item['image'] = ['id' => max(0, (int) ($v['id'] ?? 0)), 'url' => $url,
                        'alt' => is_string($v['alt'] ?? null) ? trim($v['alt']) : ''];
                }
            }
            if (isset($item['url'])) {
                $item['url'] = self::httpUrl((string) $item['url']);
            }
            $hasText = ($item['title'] ?? '') !== '' || ($item['label'] ?? '') !== '' || ($item['name'] ?? '') !== '';
            $hasImage = (($item['image']['url'] ?? '') !== '') || (($item['image']['id'] ?? 0) > 0);
            if (!$hasText && !$hasImage) {
                $warnings[] = "$field: empty row dropped";
                continue;
            }
            $out[] = $item;
        }
        if (count($out) > $cap) {
            $warnings[] = "$field: over item cap $cap, extra rows dropped";
            $out = array_slice($out, 0, $cap);
        }
        return $out;
    }

    /** @param list<string> $warnings @return list<array<string,mixed>> at most 2 rails */
    private static function rails(mixed $raw, array &$warnings): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $mode = is_string($row['mode'] ?? null) ? $row['mode'] : '';
            if (!in_array($mode, ['manual', 'featured', 'sale', 'newest_category'], true)) {
                $warnings[] = 'home_rails: unknown mode dropped';
                continue;
            }
            $ids = [];
            foreach (is_array($row['product_ids'] ?? null) ? $row['product_ids'] : [] as $p) {
                $id = is_array($p) ? (int) ($p['product_id'] ?? 0) : (int) $p;
                if ($id > 0 && !in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
            $out[] = ['title' => is_string($row['title'] ?? null) ? trim($row['title']) : '',
                'mode' => $mode, 'category_id' => max(0, (int) ($row['category_id'] ?? 0)),
                'product_ids' => array_slice($ids, 0, 48)]; // reserves: rail backfills to cap 12
            if (count($out) === 2) {
                break;
            }
        }
        return $out;
    }

    /**
     * Panel-selected brands only via canonical brand_key (05/01 §2.1):
     * a name/url row (e.g. a category link) is never a brand tile.
     *
     * @param list<string> $warnings @return list<string>
     */
    private static function brandKeys(mixed $raw, array &$warnings): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $row) {
            $key = is_array($row) && is_string($row['brand_key'] ?? null) ? trim($row['brand_key']) : '';
            if ($key === '' || preg_match('/^[a-z0-9][a-z0-9-]*$/', $key) !== 1) {
                $warnings[] = 'brand_items: row without canonical brand_key dropped';
                continue;
            }
            if (!in_array($key, $out, true)) {
                $out[] = $key;
            }
        }
        return array_slice($out, 0, 8);
    }

    /**
     * Panel brand rows with effective name/url/image overrides
     * (phase5 fix1 #12): merchant-entered label/link/logo are
     * honoured by brandTiles; key still must be canonical.
     *
     * @param list<string> $warnings
     * @return list<array{key:string,name:string,url:string,image:array{id:int,url:string,alt:string}}>
     */
    private static function brandItems(mixed $raw, array &$warnings): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = is_string($row['brand_key'] ?? null)
                ? trim($row['brand_key']) : '';
            if ('' === $key
                || 1 !== preg_match('/^[a-z0-9][a-z0-9-]*$/', $key)) {
                continue; // brandKeys() already warned
            }
            $image = is_array($row['image'] ?? null) ? $row['image'] : [];
            $out[] = ['key' => $key,
                'name' => is_string($row['name'] ?? null)
                    ? trim($row['name']) : '',
                'url' => self::httpUrl(is_string($row['url'] ?? null)
                    ? $row['url'] : ''),
                'image' => ['id' => max(0, (int) ($image['id'] ?? 0)),
                    'url' => self::httpUrl(is_string($image['url'] ?? null)
                        ? $image['url'] : ''),
                    'alt' => is_string($image['alt'] ?? null)
                        ? trim($image['alt']) : '']];
        }
        return array_slice($out, 0, 8);
    }

    public static function httpUrl(string $url): string
    {
        $url = trim($url);
        return preg_match('#^https?://#i', $url) === 1 ? $url : '';
    }
}
