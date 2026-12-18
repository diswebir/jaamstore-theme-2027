<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Canonical brand resolution — governing priority 00/04 §7:
 * manual > taxonomy (product_brand) > attribute > title alias.
 * Category is NEVER a brand source: this class does not even
 * accept categories (regression JS-P3-T06: a Samsung product in
 * an "Apple" category must not become Apple).
 *
 * Result: {key:?string,label:?string,source:?string,warnings:list}
 * where source may be 'ambiguous' (index-only; DTO brand=null).
 * An invalid manual choice (deleted/non-brand term) falls
 * through to the next source with a health warning; a manual vs
 * taxonomy conflict keeps manual and is reported.
 */
final class BrandResolver
{
    /** Accessory words: an alias right after one is not the brand (§3.4). */
    private const ACCESSORY = ['قاب', 'کاور', 'محافظ', 'گلس', 'شارژر', 'کابل', 'بند',
        'case', 'cover', 'charger', 'cable'];

    /**
     * @param array{term_id?:int,slug?:string,name?:string,valid?:bool}|null $manual
     *        manual metabox choice (_jaam_brand_term_id resolved by caller)
     * @param list<array{term_id?:int,slug?:string,name?:string,term_order?:int}> $taxonomyTerms
     * @param list<array{term_id?:int,slug?:string,name?:string,term_order?:int}> $attributeTerms
     * @return array{key:?string,label:?string,source:?string,warnings:list<string>}
     */
    public function resolve(?array $manual, array $taxonomyTerms, array $attributeTerms, string $title): array
    {
        $warnings = [];
        $taxonomy = $this->firstTerm($taxonomyTerms);
        if (null !== $manual && (false === ($manual['valid'] ?? true)
            || '' !== trim((string) ($manual['slug'] ?? $manual['name'] ?? '')))) {
            if (false === ($manual['valid'] ?? true)) {
                $warnings[] = 'manual_brand_invalid';
            } else {
                $brand = $this->fromTerm($manual, 'manual');
                if (null !== $brand) {
                    if (null !== $taxonomy) {
                        $taxBrand = $this->fromTerm($taxonomy, 'taxonomy');
                        if (null !== $taxBrand && $taxBrand['key'] !== $brand['key']) {
                            $warnings[] = 'manual_brand_conflict';
                        }
                    }
                    return $brand + ['warnings' => $warnings];
                }
                $warnings[] = 'manual_brand_invalid';
            }
        }
        if (null !== $taxonomy) {
            $brand = $this->fromTerm($taxonomy, 'taxonomy');
            if (null !== $brand) {
                return $brand + ['warnings' => $warnings];
            }
        }
        $attribute = $this->firstTerm($attributeTerms);
        if (null !== $attribute) {
            $brand = $this->fromTerm($attribute, 'attribute');
            if (null !== $brand) {
                return $brand + ['warnings' => $warnings];
            }
        }
        return $this->fromTitle($title) + ['warnings' => $warnings];
    }

    /**
     * Deterministic first term: term_order ASC, then term_id ASC
     * (00/04 §7 tie-break, same for taxonomy and attribute).
     *
     * @param list<array<string,mixed>> $terms
     * @return array<string,mixed>|null
     */
    private function firstTerm(array $terms): ?array
    {
        $terms = array_values(array_filter($terms, static fn ($t): bool => is_array($t)
            && '' !== trim((string) ($t['slug'] ?? $t['name'] ?? ''))));
        if ([] === $terms) {
            return null;
        }
        usort($terms, static fn (array $a, array $b): int =>
            [(int) ($a['term_order'] ?? 0), (int) ($a['term_id'] ?? 0)]
            <=> [(int) ($b['term_order'] ?? 0), (int) ($b['term_id'] ?? 0)]);
        return $terms[0];
    }

    /**
     * Canonical key for a brand term: alias table wins (term named
     * «گلکسی»/slug galaxy -> samsung), else the slug itself.
     *
     * @param array<string,mixed> $term
     * @return array{key:string,label:string,source:string}|null
     */
    private function fromTerm(array $term, string $source): ?array
    {
        $slug = BrandAliases::fold((string) ($term['slug'] ?? ''));
        $name = trim((string) ($term['name'] ?? ''));
        $table = BrandAliases::table();
        foreach ([$slug, BrandAliases::fold($name)] as $candidate) {
            if (isset($table[$candidate])) {
                return ['key' => $table[$candidate][0],
                    'label' => '' !== $name ? $name : $table[$candidate][1],
                    'source' => $source];
            }
        }
        $key = str_replace(' ', '-', $slug);
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $key)) {
            // Non-latin slug with no alias: derive nothing, guess nothing.
            return null;
        }
        return ['key' => $key, 'label' => '' !== $name ? $name : $key, 'source' => $source];
    }

    /** @return array{key:?string,label:?string,source:?string} */
    private function fromTitle(string $title): array
    {
        $tokens = BrandAliases::tokens($title);
        $table = BrandAliases::table();
        $found = []; // unguarded brand_key => label
        $seen = []; // every brand mentioned, accessory-guarded too
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            // Two-token aliases first (مک بوک), then single token.
            $candidates = [];
            if ($i + 1 < $count) {
                $candidates[] = $tokens[$i] . ' ' . $tokens[$i + 1];
            }
            $candidates[] = $tokens[$i];
            foreach ($candidates as $candidate) {
                if (!isset($table[$candidate])) {
                    continue;
                }
                [$key, $label] = $table[$candidate];
                $seen[$key] = $label;
                // Accessory guard: «قاب آیفون» is not an Apple
                // product — but «قاب آیفون و سامسونگ» still names
                // two brands and stays ambiguous (§3.4 example).
                if ($i > 0 && in_array($tokens[$i - 1], self::ACCESSORY, true)) {
                    break;
                }
                $found[$key] = $label;
                break;
            }
        }
        if (count($seen) > 1) {
            return ['key' => null, 'label' => null, 'source' => 'ambiguous'];
        }
        if (1 === count($found)) {
            $key = array_key_first($found);
            return ['key' => $key, 'label' => $found[$key], 'source' => 'title'];
        }
        return ['key' => null, 'label' => null, 'source' => null];
    }
}
