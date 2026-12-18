<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Attribute mapping (phase-3 step-1 §3.3, JS-P3-T03). Priority:
 * 1) manual tab-5 mapping from the classic panel (always wins),
 * 2) auto-detection by attribute name/slug,
 * 3) classic metabox data (colors / custom specs) as complement.
 * Unknown attributes are never dropped: they land in
 * «سایر مشخصات»; empty spec groups are omitted.
 *
 * Attribute row shape (from IndexSource):
 * {slug,name,taxonomy:bool,terms:list<{slug,name,term_id,term_order}>}
 * Config shape (panel options): {attr_brand,attr_storage,attr_ram,
 * attr_color,filter_attributes:list<{slug,label}>,
 * spec_groups:list<{title,attributes:list<{slug}>}>}
 */
final class AttributeMapper
{
    /** Auto-detection vocabularies (§3.3), folded names + slugs. */
    private const AUTO = [
        'brand' => ['برند', 'شرکت سازنده', 'brand'],
        'ram' => ['حافظه رم', 'رم', 'ram'],
        'storage' => ['حافظه داخلی', 'ظرفیت', 'حافظه', 'storage'],
        'color' => ['رنگ', 'رنگ بندی', 'color', 'colour'],
    ];

    /**
     * @param list<array<string,mixed>> $attributes
     * @param array<string,mixed> $config panel tab-5 config
     * @param list<array{name:string,hex:string}> $metaColors decoded _jaam_colors
     * @param list<array{group:string,key:string,value:string}> $customSpecs decoded _jaam_custom_specs
     * @return array<string,mixed> mapped structure (see file docblock)
     */
    public function map(array $attributes, array $config, array $metaColors = [], array $customSpecs = []): array
    {
        $attributes = array_values(array_filter($attributes, static fn ($a): bool => is_array($a)
            && '' !== trim((string) ($a['slug'] ?? ''))));
        $roles = ['brand' => null, 'storage' => null, 'ram' => null, 'color' => null];
        // 1) Manual tab-5 mapping wins over everything.
        foreach (array_keys($roles) as $role) {
            $wanted = $this->slugKey((string) ($config['attr_' . $role] ?? ''));
            if ('' === $wanted) {
                continue;
            }
            foreach ($attributes as $attr) {
                if ($this->slugKey((string) $attr['slug']) === $wanted) {
                    $roles[$role] = $attr;
                    break;
                }
            }
        }
        // 2) Auto-detection fills the unmapped roles (ram before
        // storage so «حافظه رم» never becomes storage).
        foreach (['brand', 'ram', 'storage', 'color'] as $role) {
            if (null !== $roles[$role]) {
                continue;
            }
            foreach ($attributes as $attr) {
                if ($this->isRole($attr, $role) && !in_array($attr, $roles, true)) {
                    $roles[$role] = $attr;
                    break;
                }
            }
        }

        $storageMb = $this->capacities($roles['storage'], 'storage');
        $ramMb = $this->capacities($roles['ram'], 'ram');
        // Combined 8/256 values contribute both sides (§3.5).
        foreach ([$roles['storage'], $roles['ram']] as $attr) {
            foreach ($this->termNames($attr) as $name) {
                $pair = AttributeCapacity::parsePair($name);
                if (null !== $pair['storage']) {
                    $storageMb[] = $pair['storage'];
                }
                if (null !== $pair['ram']) {
                    $ramMb[] = $pair['ram'];
                }
            }
        }

        return [
            'roles' => $roles,
            'storage_mb' => $this->uniqueInts($storageMb),
            'ram_mb' => $this->uniqueInts($ramMb),
            'colors' => $this->colors($roles['color'], $metaColors),
            'extra' => $this->extraAttributes($attributes, $config),
            'spec_groups' => $this->specGroups($attributes, $config, $customSpecs),
            'attributes' => $attributes,
        ];
    }

    /** @param array<string,mixed>|null $attr @return list<int> */
    private function capacities(?array $attr, string $role): array
    {
        $out = [];
        foreach ($this->termNames($attr) as $name) {
            $pair = AttributeCapacity::parsePair($name);
            if (null !== $pair[$role]) {
                $out[] = $pair[$role];
                continue;
            }
            $mb = AttributeCapacity::parse($name);
            if (null !== $mb) {
                $out[] = $mb;
            }
        }
        return $out;
    }

    /**
     * Colors: color-attribute terms merged with metabox colors
     * (metabox hex wins for the same label). Key = term slug, or
     * folded label when only the metabox knows the color.
     *
     * @param array<string,mixed>|null $colorAttr
     * @param list<array{name:string,hex:string}> $metaColors
     * @return list<array{key:string,label:string,hex:string}>
     */
    private function colors(?array $colorAttr, array $metaColors): array
    {
        $byLabel = [];
        foreach ($this->terms($colorAttr) as $term) {
            $label = trim((string) ($term['name'] ?? ''));
            if ('' === $label) {
                continue;
            }
            $slug = trim((string) ($term['slug'] ?? ''));
            $byLabel[BrandAliases::fold($label)] = [
                'key' => '' !== $slug ? $slug : str_replace(' ', '-', BrandAliases::fold($label)),
                'label' => $label, 'hex' => '',
            ];
        }
        foreach ($metaColors as $row) {
            $label = trim((string) ($row['name'] ?? ''));
            if ('' === $label) {
                continue;
            }
            $folded = BrandAliases::fold($label);
            if (isset($byLabel[$folded])) {
                $byLabel[$folded]['hex'] = (string) ($row['hex'] ?? '');
            } else {
                $byLabel[$folded] = [
                    'key' => str_replace(' ', '-', $folded),
                    'label' => $label, 'hex' => (string) ($row['hex'] ?? ''),
                ];
            }
        }
        return array_values($byLabel);
    }

    /**
     * Registered tab-5 extra filter attributes present on the
     * product (facet attr:{slug}); unregistered ones get no
     * filterable facet row (§3.2ج).
     *
     * @param list<array<string,mixed>> $attributes
     * @param array<string,mixed> $config
     * @return list<array{slug:string,label:string,terms:list<array<string,mixed>>}>
     */
    private function extraAttributes(array $attributes, array $config): array
    {
        $registered = is_array($config['filter_attributes'] ?? null) ? $config['filter_attributes'] : [];
        $out = [];
        foreach (array_slice($registered, 0, 8) as $row) { // max 8 (00/04 §2)
            if (!is_array($row)) {
                continue;
            }
            $slug = $this->slugKey((string) ($row['slug'] ?? ''));
            if ('' === $slug) {
                continue;
            }
            foreach ($attributes as $attr) {
                if ($this->slugKey((string) $attr['slug']) === $slug) {
                    $out[] = ['slug' => $slug,
                        'label' => trim((string) ($row['label'] ?? '')) ?: (string) ($attr['name'] ?? $slug),
                        'terms' => $this->terms($attr)];
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * @param list<array<string,mixed>> $attributes
     * @param array<string,mixed> $config
     * @param list<array{group:string,key:string,value:string}> $customSpecs
     * @return list<array{title:string,rows:list<array{label:string,value:string}>}>
     */
    private function specGroups(array $attributes, array $config, array $customSpecs): array
    {
        $groupOf = []; // slugKey => group title
        $order = [];
        $groups = is_array($config['spec_groups'] ?? null) ? $config['spec_groups'] : [];
        foreach ($groups as $group) {
            if (!is_array($group)) {
                continue;
            }
            $title = trim((string) ($group['title'] ?? ''));
            if ('' === $title) {
                continue;
            }
            $order[] = $title;
            foreach ((array) ($group['attributes'] ?? []) as $row) {
                $slug = is_array($row) ? (string) ($row['slug'] ?? '') : (string) $row;
                if ('' !== $this->slugKey($slug)) {
                    $groupOf[$this->slugKey($slug)] = $title;
                }
            }
        }
        $rows = []; // title => rows
        foreach ($attributes as $attr) {
            $values = $this->termNames($attr);
            if ([] === $values) {
                continue;
            }
            $title = $groupOf[$this->slugKey((string) $attr['slug'])] ?? 'سایر مشخصات';
            $rows[$title][] = ['label' => (string) ($attr['name'] ?? $attr['slug']),
                'value' => implode('، ', $values)];
        }
        foreach ($customSpecs as $spec) {
            $title = '' !== trim($spec['group']) ? trim($spec['group']) : 'سایر مشخصات';
            $rows[$title][] = ['label' => $spec['key'], 'value' => $spec['value']];
        }
        $out = [];
        foreach (array_merge($order, array_keys($rows)) as $title) {
            if (!empty($rows[$title]) && !in_array($title, array_column($out, 'title'), true)) {
                $out[] = ['title' => $title, 'rows' => $rows[$title]];
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $attr */
    private function isRole(array $attr, string $role): bool
    {
        $name = BrandAliases::fold((string) ($attr['name'] ?? ''));
        $slug = $this->slugKey((string) ($attr['slug'] ?? ''));
        foreach (self::AUTO[$role] as $word) {
            if ($name === BrandAliases::fold($word) || $slug === $word) {
                return true;
            }
        }
        return false;
    }

    /** pa_brand / brand / «برند» slug keys compare equal. */
    private function slugKey(string $slug): string
    {
        $slug = mb_strtolower(trim($slug), 'UTF-8');
        return str_starts_with($slug, 'pa_') ? substr($slug, 3) : $slug;
    }

    /** @param array<string,mixed>|null $attr @return list<array<string,mixed>> */
    private function terms(?array $attr): array
    {
        if (null === $attr || !is_array($attr['terms'] ?? null)) {
            return [];
        }
        return array_values(array_filter($attr['terms'], 'is_array'));
    }

    /** @param array<string,mixed>|null $attr @return list<string> */
    private function termNames(?array $attr): array
    {
        $names = [];
        foreach ($this->terms($attr) as $term) {
            $name = trim((string) ($term['name'] ?? ''));
            if ('' !== $name) {
                $names[] = $name;
            }
        }
        return $names;
    }

    /** @param list<int> $values @return list<int> */
    private function uniqueInts(array $values): array
    {
        $values = array_values(array_unique(array_filter($values, static fn (int $v): bool => $v > 0)));
        sort($values);
        return $values;
    }
}
