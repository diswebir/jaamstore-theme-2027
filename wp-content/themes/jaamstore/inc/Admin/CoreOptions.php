<?php
declare(strict_types=1);

namespace JaamStore\Admin;

/**
 * Thin presentation-side adapter over the jaamstore-core options domain
 * (phase 2 step 1, §3–§4). The theme owns NO domain logic: schema,
 * storage, decoder, revision/CAS and import/export live in
 * JaamStoreCore\Options (agent A). This class only normalises the
 * shapes the panel renders and degrades with a Persian notice instead
 * of a fatal when core (or a method) is absent (README §6, C4).
 *
 * Assumed core contract (documented for the integrator):
 *   OptionsSchema::tabs():   list of {id|key, label|title, capability?}
 *   OptionsSchema::fields(): list|map of {key, type, label, tab,
 *                            default?, description?, options?,
 *                            max_length?/max_items?, subfields?,
 *                            capability?, readonly?}
 *   OptionsStore::get():     values map, or {values, corrupt?, warnings?}
 *   OptionsStore::save_tab(string $tab, array $fields, string $token):
 *                            bool|{ok, errors?, warnings?,
 *                            revision_token?, message?, code?, status?}
 *   OptionsStore::revision_token(): string
 *   OptionsStore::revisions(): list of {id|revision, tab?, user?,
 *                            created_at|time?, summary?}
 *   OptionsStore::rollback(int|string $id): bool|{ok, ...}
 *   ImportExport::export():  array|string (JSON payload)
 *   ImportExport::dry_run(array $data): {ok, diff?, apply_token?,
 *                            errors?, message?}
 *   ImportExport::apply(string $token[, array $data]): {ok, ...}
 * Every call is guarded (class_exists + method_exists + try/catch);
 * a missing piece yields the degrade result, never an exception page.
 */
final class CoreOptions
{
    public const SCHEMA_CLASS = 'JaamStoreCore\\Options\\OptionsSchema';
    public const STORE_CLASS = 'JaamStoreCore\\Options\\OptionsStore';
    public const IMPORT_EXPORT_CLASS = 'JaamStoreCore\\Options\\ImportExport';

    /**
     * Test seam: name => callable replacing the core call of the same
     * name ('tabs','fields','values','revision_token','save_tab',
     * 'revisions','rollback','export','dry_run','apply'). Production
     * never sets it; unit tests use it instead of faking core classes,
     * so the suite stays green whether or not core has landed.
     *
     * @var array<string,callable>|null
     */
    private static ?array $double = null;

    /** @param array<string,callable>|null $double */
    public static function setDoubleForTests(?array $double): void
    {
        self::$double = $double;
    }

    /** True when the schema+store pair the panel needs is present. */
    public static function available(): bool
    {
        if (null !== self::$double) {
            return true;
        }
        return self::has(self::SCHEMA_CLASS, 'fields')
            && self::has(self::STORE_CLASS, 'get');
    }

    private static function has(string $class, string $method): bool
    {
        return class_exists($class) && method_exists($class, $method);
    }

    /**
     * Call a core method defensively. Returns [ok, result]; ok=false
     * means "degrade" (missing class/method or core threw) and the
     * caller renders the Persian fallback instead of fataling.
     *
     * @param mixed[] $args
     * @return array{0:bool,1:mixed}
     */
    private static function call(string $name, string $class, string $method, array $args = []): array
    {
        try {
            if (null !== self::$double && isset(self::$double[$name])) {
                return [true, (self::$double[$name])(...$args)];
            }
            if (!self::has($class, $method)) {
                return [false, null];
            }
            return [true, $class::$method(...$args)];
        } catch (\Throwable) {
            return [false, null];
        }
    }

    /**
     * The 7 dashboard tabs (§6). Schema tabs win for labels/order;
     * any of the seven the schema does not declare is appended from
     * the plan fallback so the panel skeleton is always complete.
     *
     * @return list<array{id:string,label:string,capability:?string}>
     */
    public static function tabs(): array
    {
        $fallback = self::fallbackTabs();
        [$ok, $raw] = self::call('tabs', self::SCHEMA_CLASS, 'tabs');
        $tabs = $ok ? self::normalizeTabs($raw) : [];
        if ([] === $tabs) {
            $tabs = $fallback;
        } else {
            $known = array_column($tabs, 'id');
            foreach ($fallback as $tab) {
                if (!in_array($tab['id'], $known, true)) {
                    $tabs[] = $tab;
                }
            }
            $order = array_flip(array_column($fallback, 'id'));
            usort($tabs, static fn ($a, $b) => ($order[$a['id']] ?? 99) <=> ($order[$b['id']] ?? 99));
        }
        // Capability truth is the matrix, not schema/fallback
        // data (fix round 3, architect C1).
        $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
        if (class_exists($matrix)) {
            foreach ($tabs as $i => $tab) {
                $tabs[$i]['capability'] = $matrix::tabSaveCapability((string) $tab['id']);
            }
        }
        return $tabs;
    }

    /**
     * Tab labels/order only — NO capability truth here (fix
     * round 3, architect C1: fallback caps disagreed with the
     * matrix on shop/orders and were dead truth). Capability is
     * derived from CapabilityMatrix in tabs() when core exists,
     * null (view-only label data) when it does not.
     *
     * @return list<array{id:string,label:string,capability:?string}>
     */
    public static function fallbackTabs(): array
    {
        return [
            ['id' => 'identity', 'label' => 'هویت برند و تنظیمات عمومی', 'capability' => null],
            ['id' => 'contact', 'label' => 'اطلاعات تماس، مشاوره و شبکه‌های اجتماعی', 'capability' => null],
            ['id' => 'header', 'label' => 'هدر، جستجوی زنده و مگامنو', 'capability' => null],
            ['id' => 'home', 'label' => 'صفحه اصلی‌ساز', 'capability' => null],
            ['id' => 'shop', 'label' => 'فروشگاه، نگاشت ویژگی‌ها و قیمت گروهی', 'capability' => null],
            ['id' => 'orders', 'label' => 'سبد، سفارش، پیگیری و اعلان سفارش', 'capability' => null],
            ['id' => 'tools', 'label' => 'ابزارهای سیستم، پشتیبان‌گیری و راه‌اندازی', 'capability' => null],
        ];
    }

    /**
     * Normalise schema tab shapes (list of maps, map id=>label, or
     * list of strings) into the panel shape.
     *
     * @param mixed $raw
     * @return list<array{id:string,label:string,capability:?string}>
     */
    public static function normalizeTabs($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $tabs = [];
        foreach ($raw as $key => $tab) {
            if (is_string($tab)) {
                $id = is_string($key) ? $key : (string) (count($tabs) + 1);
                $tabs[] = ['id' => $id, 'label' => $tab, 'capability' => null];
                continue;
            }
            if (!is_array($tab)) {
                continue;
            }
            $id = $tab['id'] ?? $tab['key'] ?? $tab['slug'] ?? $key;
            $label = $tab['label'] ?? $tab['title'] ?? $tab['name'] ?? '';
            if (!is_scalar($id) || '' === trim((string) $id) || !is_string($label) || '' === trim($label)) {
                continue;
            }
            $cap = $tab['capability'] ?? null;
            $tabs[] = [
                'id' => (string) $id,
                'label' => $label,
                'capability' => is_string($cap) && '' !== $cap ? $cap : null,
            ];
        }
        return $tabs;
    }

    /**
     * All schema fields, normalised. The panel renders ONLY these —
     * no field is hard-coded in the theme (C1).
     *
     * @return list<array<string,mixed>>
     */
    public static function fields(): array
    {
        [$ok, $raw] = self::call('fields', self::SCHEMA_CLASS, 'fields');
        return $ok ? self::normalizeFields($raw) : [];
    }

    /**
     * @param mixed $raw list of field maps, or map key=>field map
     * @return list<array<string,mixed>>
     */
    public static function normalizeFields($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $fields = [];
        foreach ($raw as $key => $field) {
            if (!is_array($field)) {
                continue;
            }
            $normalized = self::normalizeField($field, is_string($key) ? $key : null);
            if (null !== $normalized) {
                $fields[] = $normalized;
            }
        }
        return $fields;
    }

    /** Persian digits for merchant-facing numbers (audit UX §7). */
    public static function faDigits(string $text): string
    {
        return strtr($text, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ]);
    }

    /**
     * Generic merchant hint only when the schema ships no
     * description. Fix round 3 (architect C7): core schema is the
     * single source of truth — every field/subfield carries a
     * Persian description and enum choices are value=>label, so
     * the theme hint/enum fallback maps were removed (dead truth
     * that could drift from core). Only type-level guidance that
     * names no specific field remains, for a future core field
     * that forgets its description.
     */
    private static function fieldHint(string $key, string $type): string
    {
        if (str_starts_with($key, 'social_')) {
            return 'لینک کامل پروفایل (https)؛ خالی یعنی این شبکه در سایت نشان داده نمی‌شود.';
        }
        if ('repeater' === $type) {
            return 'هر مورد یک ردیف است؛ فهرست خالی یعنی این بخش در سایت نشان داده نمی‌شود.';
        }
        if ('image' === $type) {
            return 'از رسانه وردپرس انتخاب کنید؛ متن جایگزین برای دسترس‌پذیری لازم است مگر تصویر تزئینی باشد.';
        }
        return '';
    }

    /**
     * @param array<string,mixed> $field
     * @return array<string,mixed>|null
     */
    public static function normalizeField(array $field, ?string $mapKey = null, ?string $parentKey = null): ?array
    {
        $key = $field['key'] ?? $field['name'] ?? $field['id'] ?? $mapKey;
        if (!is_string($key) || '' === trim($key)) {
            return null;
        }
        $type = is_string($field['type'] ?? null) ? strtolower($field['type']) : 'string';
        $label = $field['label'] ?? $field['title'] ?? $key;
        $tab = $field['tab'] ?? '1';
        $options = [];
        foreach ((array) ($field['options'] ?? $field['choices'] ?? []) as $value => $text) {
            if (is_array($text)) {
                $value = $text['value'] ?? $value;
                $text = $text['label'] ?? $text['title'] ?? (string) $value;
            } elseif (is_int($value)) {
                $value = $text; // plain choices list: value is its own label
            }
            if (is_scalar($value) && is_scalar($text)) {
                $options[(string) $value] = (string) $text;
            }
        }
        $subfields = [];
        foreach ((array) ($field['subfields'] ?? $field['fields'] ?? $field['item'] ?? $field['item_fields'] ?? []) as $subKey => $sub) {
            if (is_array($sub)) {
                $n = self::normalizeField($sub, is_string($subKey) ? $subKey : null, $key);
                if (null !== $n) {
                    $subfields[] = $n;
                }
            }
        }
        $cap = $field['capability'] ?? (!empty($field['sensitive']) ? 'manage_options' : null);
        $description = is_string($field['description'] ?? null)
            ? $field['description']
            : (is_string($field['help'] ?? null) ? $field['help'] : '');
        if ('' === $description) {
            $description = self::fieldHint($key, $type);
        }
        $placeholder = is_string($field['placeholder'] ?? null) ? $field['placeholder'] : '';
        if ('' === $placeholder && in_array($key, ['notification_subject', 'notification_template'], true)
            && class_exists('JaamStoreCore\\Notifications\\OrderNotificationSettings')) {
            // Single notification UI (schema form): show core's
            // effective default as the placeholder, never a second form.
            try {
                $defaults = \JaamStoreCore\Notifications\OrderNotificationSettings::defaults();
                $placeholder = (string) ($defaults['notification_template' === $key ? 'body' : 'subject'] ?? '');
            } catch (\Throwable) {
                $placeholder = '';
            }
        }
        return [
            'key' => $key,
            'type' => $type,
            'label' => is_string($label) ? $label : $key,
            'tab' => is_scalar($tab) ? (string) $tab : 'identity',
            'default' => $field['default'] ?? null,
            'description' => $description,
            'placeholder' => $placeholder,
            'options' => $options,
            'subfields' => $subfields,
            'max_length' => isset($field['max_length']) && is_numeric($field['max_length'])
                ? (int) $field['max_length']
                : (isset($field['max']) && is_numeric($field['max']) ? (int) $field['max'] : null),
            'max_items' => isset($field['max_items']) && is_numeric($field['max_items'])
                ? (int) $field['max_items'] : null,
            'min' => isset($field['min']) && is_numeric($field['min']) ? $field['min'] + 0 : null,
            'max_value' => isset($field['max_value']) && is_numeric($field['max_value'])
                ? $field['max_value'] + 0
                : (isset($field['max_int']) && is_numeric($field['max_int']) ? $field['max_int'] + 0 : null),
            'rows' => isset($field['rows']) && is_numeric($field['rows']) ? (int) $field['rows'] : null,
            'capability' => is_string($cap) && '' !== $cap ? $cap : null,
            'format' => is_string($field['format'] ?? null) ? $field['format'] : '',
            'readonly' => !empty($field['readonly']),
            'aspect' => is_string($field['aspect'] ?? null) ? $field['aspect'] : '',
        ];
    }

    /** Core store instance (OptionsStore::make()), or null in degrade. */
    private static function store(): ?object
    {
        static $store = false;
        if (false !== $store) {
            return $store;
        }
        $store = null;
        try {
            if (self::has(self::STORE_CLASS, 'make')) {
                $made = self::STORE_CLASS::make();
                $store = is_object($made) ? $made : null;
            }
        } catch (\Throwable) {
            $store = null;
        }
        return $store;
    }

    private static function importExport(): ?object
    {
        $store = self::store();
        if (null === $store || !class_exists(self::IMPORT_EXPORT_CLASS)) {
            return null;
        }
        try {
            $class = self::IMPORT_EXPORT_CLASS;
            return new $class($store);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function userId(): int
    {
        return function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
    }

    /**
     * Current values + corrupt-data report (§3.1). Values fall back to
     * schema defaults per field at render time; corrupt field names
     * drive the Persian banner, never a white screen.
     *
     * @return array{values:array<string,mixed>,corrupt:list<string>,warnings:list<array>,migration:?array,available:bool,revision_token:string}
     */
    public static function values(): array
    {
        if (null !== self::$double && isset(self::$double['values'])) {
            try {
                $raw = (self::$double['values'])();
            } catch (\Throwable) {
                $raw = null;
            }
            return self::normalizeValues(is_array($raw) ? $raw : null);
        }
        $store = self::store();
        if (null === $store || !method_exists($store, 'get_with_meta')) {
            return ['values' => [], 'corrupt' => [], 'warnings' => [], 'migration' => null, 'available' => false, 'revision_token' => ''];
        }
        try {
            return self::normalizeValues($store->get_with_meta());
        } catch (\Throwable) {
            return ['values' => [], 'corrupt' => [], 'warnings' => [], 'migration' => null, 'available' => false, 'revision_token' => ''];
        }
    }

    /**
     * @param array<string,mixed>|null $raw core get_with_meta() shape:
     *        {values, revision, corrupted, warnings[{field,reason,
     *        from?,to?}], revision_token}
     * @return array{values:array<string,mixed>,corrupt:list<string>,
     *        warnings:list<array{field:string,reason:string,from:?int,to:?int}>,
     *        migration:?array{from:int,to:int,unknown_keys:list<string>},
     *        available:bool,revision_token:string}
     */
    public static function normalizeValues(?array $raw): array
    {
        if (null === $raw) {
            return ['values' => [], 'corrupt' => [], 'warnings' => [], 'migration' => null, 'available' => false, 'revision_token' => ''];
        }
        $values = isset($raw['values']) && is_array($raw['values']) ? $raw['values'] : $raw;
        // Structured warnings pass through (fix round 4,
        // ADR-027e): reason/field/from/to, not just field
        // names — the migration banner needs the versions and
        // the unknown keys, and schema_migrated must not read
        // as «کل تنظیمات» corruption.
        $warnings = [];
        foreach ((array) ($raw['warnings'] ?? []) as $warning) {
            if (is_array($warning) && is_string($warning['field'] ?? null)) {
                $warnings[] = [
                    'field' => $warning['field'],
                    'reason' => is_string($warning['reason'] ?? null)
                        ? $warning['reason'] : '',
                    'from' => isset($warning['from']) && is_numeric($warning['from'])
                        ? (int) $warning['from'] : null,
                    'to' => isset($warning['to']) && is_numeric($warning['to'])
                        ? (int) $warning['to'] : null,
                ];
            }
        }
        $migration = null;
        foreach ($warnings as $warning) {
            if ('schema_migrated' === $warning['reason']
                && null !== $warning['from'] && null !== $warning['to']) {
                $migration = ['from' => $warning['from'],
                    'to' => $warning['to'], 'unknown_keys' => []];
            }
        }
        if (null !== $migration) {
            foreach ($warnings as $warning) {
                if ('unknown_key' === $warning['reason']) {
                    $migration['unknown_keys'][] = $warning['field'];
                }
            }
            $migration['unknown_keys'] = array_values(
                array_unique($migration['unknown_keys']));
        }
        $corrupt = [];
        foreach ((array) ($raw['warnings'] ?? $raw['corrupt'] ?? $raw['corrupt_fields'] ?? []) as $warning) {
            if (is_array($warning)) {
                $reason = (string) ($warning['reason'] ?? '');
                // Migration + its unknown keys belong to the
                // migration banner, not the corrupt banner.
                if ('schema_migrated' === $reason
                    || (null !== $migration && 'unknown_key' === $reason)) {
                    continue;
                }
            }
            $name = is_string($warning) ? $warning
                : (is_array($warning) && is_string($warning['field'] ?? null) ? $warning['field'] : '');
            if ('' !== $name) {
                $corrupt[] = '*' === $name ? 'کل تنظیمات' : $name;
            }
        }
        if (!empty($raw['corrupted']) && [] === $corrupt && null === $migration) {
            $corrupt[] = 'کل تنظیمات';
        }
        return [
            'values' => $values,
            'corrupt' => array_values(array_unique($corrupt)),
            'warnings' => $warnings,
            'migration' => $migration,
            'available' => true,
            'revision_token' => is_string($raw['revision_token'] ?? null) ? $raw['revision_token'] : '',
        ];
    }

    /**
     * Dismissal identity for one migration (fix round 4): the
     * banner stays until the first post-migration save stamps
     * the new version (then the warning itself is gone), but a
     * merchant who has read it may dismiss THIS migration;
     * a later migration (different from/to/keys) shows again.
     *
     * @param array{from:int,to:int,unknown_keys:list<string>} $migration
     */
    public static function migrationDismissKey(array $migration): string
    {
        return $migration['from'] . '->' . $migration['to'] . ':'
            . hash('sha256', implode(',', $migration['unknown_keys']));
    }

    public static function revisionToken(): string
    {
        if (null !== self::$double && isset(self::$double['revision_token'])) {
            try {
                $token = (self::$double['revision_token'])();
                return is_string($token) ? $token : '';
            } catch (\Throwable) {
                return '';
            }
        }
        $store = self::store();
        if (null === $store || !method_exists($store, 'revision_token')) {
            return '';
        }
        try {
            return (string) $store->revision_token();
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Save one tab through core (atomic validation + CAS live there).
     *
     * @param array<string,mixed> $fields
     * @return array{ok:bool,status:int,errors:array<string,string>,warnings:list<string>,revision_token:string,message:string,code:string}
     */
    public static function saveTab(string $tab, array $fields, string $token, string $contactConfirmation = ''): array
    {
        if (null !== self::$double && isset(self::$double['save_tab'])) {
            try {
                return self::normalizeResult((self::$double['save_tab'])($tab, $fields, $token));
            } catch (\Throwable) {
                return self::degradeResult();
            }
        }
        $store = self::store();
        if (null === $store || !method_exists($store, 'save_tab')) {
            return self::degradeResult();
        }
        try {
            return self::normalizeResult($store->save_tab($tab, $fields, $token, self::userId(), [
                'can_manage_options' => function_exists('current_user_can')
                    && current_user_can('manage_options'),
                // T57 (integration E): without forwarding, a 428
                // contact confirmation could never be completed.
                'contact_confirmation' => $contactConfirmation,
            ]));
        } catch (\Throwable) {
            return self::degradeResult();
        }
    }

    /** Reset one tab to schema defaults through core (§4.1). */
    public static function resetTab(string $tab, string $token): array
    {
        if (null !== self::$double && isset(self::$double['reset_tab'])) {
            try {
                return self::normalizeResult((self::$double['reset_tab'])($tab, $token));
            } catch (\Throwable) {
                return self::degradeResult();
            }
        }
        $store = self::store();
        if (null === $store || !method_exists($store, 'reset_tab')) {
            return self::degradeResult();
        }
        try {
            return self::normalizeResult($store->reset_tab($tab, self::userId(), $token));
        } catch (\Throwable) {
            return self::degradeResult();
        }
    }

    /** Reset ALL settings to schema defaults through core (§4.1, tools tab). */
    public static function resetAll(string $token): array
    {
        if (null !== self::$double && isset(self::$double['reset_all'])) {
            try {
                return self::normalizeResult((self::$double['reset_all'])($token));
            } catch (\Throwable) {
                return self::degradeResult();
            }
        }
        $store = self::store();
        if (null === $store || !method_exists($store, 'reset_all')) {
            return self::degradeResult();
        }
        try {
            return self::normalizeResult($store->reset_all(self::userId(), $token));
        } catch (\Throwable) {
            return self::degradeResult();
        }
    }

    /** @return list<array{id:string,tab:string,user:string,time:string,summary:string}> */
    public static function revisions(): array
    {
        $raw = null;
        if (null !== self::$double && isset(self::$double['revisions'])) {
            try {
                $raw = (self::$double['revisions'])();
            } catch (\Throwable) {
                $raw = null;
            }
        } else {
            $store = self::store();
            if (null !== $store && method_exists($store, 'revisions')) {
                try {
                    $raw = $store->revisions();
                } catch (\Throwable) {
                    $raw = null;
                }
            }
        }
        if (!is_array($raw)) {
            return [];
        }
        $revisions = [];
        foreach ($raw as $revision) {
            if (!is_array($revision)) {
                continue;
            }
            $id = $revision['id'] ?? $revision['revision'] ?? null;
            if (!is_scalar($id)) {
                continue;
            }
            $revisions[] = [
                'id' => (string) $id,
                'tab' => is_scalar($revision['tab'] ?? null) ? (string) $revision['tab'] : '',
                'user' => is_string($revision['user'] ?? null) ? $revision['user']
                    : (isset($revision['user_id']) ? 'کاربر ' . $revision['user_id'] : ''),
                'time' => is_string($revision['created_at'] ?? null) ? $revision['created_at']
                    : (is_string($revision['time'] ?? null) ? $revision['time'] : ''),
                'summary' => is_string($revision['summary'] ?? null) ? $revision['summary'] : '',
            ];
        }
        return $revisions;
    }

    /** @return array{ok:bool,status:int,errors:array<string,string>,warnings:list<string>,revision_token:string,message:string,code:string} */
    public static function rollback(string $id, string $token = ''): array
    {
        if (null !== self::$double && isset(self::$double['rollback'])) {
            try {
                return self::normalizeResult((self::$double['rollback'])($id));
            } catch (\Throwable) {
                return self::degradeResult();
            }
        }
        $store = self::store();
        if (null === $store || !method_exists($store, 'rollback') || !is_numeric($id)) {
            return self::degradeResult();
        }
        try {
            return self::normalizeResult(
                $store->rollback((int) $id, self::userId(), '' !== $token ? $token : null)
            );
        } catch (\Throwable) {
            return self::degradeResult();
        }
    }

    /**
     * Export payload (JSON string + filename), or null in degrade
     * (§4.3: download itself is POST+nonce in Panel, with warning).
     *
     * @return array{json:string,filename:string}|null
     */
    public static function exportPayload(): ?array
    {
        if (null !== self::$double && isset(self::$double['export'])) {
            try {
                $result = (self::$double['export'])();
            } catch (\Throwable) {
                return null;
            }
            return self::normalizeExport($result);
        }
        $ie = self::importExport();
        if (null === $ie || !method_exists($ie, 'export')) {
            return null;
        }
        try {
            return self::normalizeExport($ie->export(self::userId()));
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param mixed $result @return array{json:string,filename:string}|null */
    private static function normalizeExport($result): ?array
    {
        if (is_string($result) && '' !== $result) {
            return ['json' => $result, 'filename' => 'jaamstore-settings.json'];
        }
        if (!is_array($result)) {
            return null;
        }
        if (isset($result['ok']) && empty($result['ok'])) {
            return null;
        }
        $json = is_string($result['json'] ?? null) ? $result['json'] : null;
        if (null === $json) {
            $encoded = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $json = false === $encoded ? null : $encoded;
        }
        if (null === $json) {
            return null;
        }
        $filename = is_string($result['filename'] ?? null)
            && preg_match('/^[A-Za-z0-9._-]+$/', $result['filename'])
            ? $result['filename'] : 'jaamstore-settings.json';
        return ['json' => $json, 'filename' => $filename];
    }

    /**
     * Dry-run an import. The raw JSON string is passed through
     * untouched: core binds the apply token to its exact hash (§4.3).
     *
     * @return array<string,mixed> normalised: ok, diff (list of
     *         {field,change,before,after}), apply_token, message, errors
     */
    public static function importDryRun(string $json): array
    {
        $result = null;
        if (null !== self::$double && isset(self::$double['dry_run'])) {
            try {
                $result = (self::$double['dry_run'])($json);
            } catch (\Throwable) {
                $result = null;
            }
        } else {
            $ie = self::importExport();
            if (null !== $ie && method_exists($ie, 'dry_run')) {
                try {
                    $result = $ie->dry_run($json, self::userId());
                } catch (\Throwable) {
                    $result = null;
                }
            }
        }
        if (!is_array($result)) {
            return ['ok' => false, 'diff' => [], 'apply_token' => '',
                'message' => self::degradeMessage(), 'errors' => []];
        }
        // Persian field labels for the diff (fix round 4): raw
        // English keys never reach the merchant; an unknown key
        // is named honestly instead of leaking its slug.
        $labels = [];
        foreach (self::fields() as $schemaField) {
            $labels[(string) $schemaField['key']] = (string) $schemaField['label'];
        }
        $diff = [];
        foreach ((array) ($result['diff'] ?? []) as $field => $row) {
            $key = is_array($row) && is_string($row['field'] ?? null)
                ? $row['field'] : (string) $field;
            $label = $labels[$key] ?? 'تنظیم ناشناخته';
            if (is_array($row)) {
                $diff[] = [
                    'field' => $key,
                    'label' => $label,
                    'change' => is_string($row['change'] ?? null) ? $row['change'] : 'changed',
                    'before' => $row['before'] ?? null,
                    'after' => $row['after'] ?? null,
                ];
            } elseif (is_string($row)) {
                $diff[] = ['field' => $key, 'label' => $label, 'change' => 'changed', 'before' => null, 'after' => $row];
            }
        }
        return [
            'ok' => !empty($result['ok']) || !empty($result['success']),
            'diff' => $diff,
            'apply_token' => is_string($result['apply_token'] ?? null) ? $result['apply_token'] : '',
            'message' => is_string($result['message'] ?? null) ? $result['message'] : '',
            'errors' => is_array($result['errors'] ?? null) ? $result['errors'] : [],
        ];
    }

    /**
     * Apply a previewed import with its one-time token (§4.3). The
     * exact previewed JSON must be resent; core hash-checks it.
     *
     * @return array{ok:bool,status:int,errors:array<string,string>,warnings:list<string>,revision_token:string,message:string,code:string}
     */
    public static function importApply(string $token, string $json): array
    {
        if (null !== self::$double && isset(self::$double['apply'])) {
            try {
                return self::normalizeResult((self::$double['apply'])($token, $json));
            } catch (\Throwable) {
                return self::degradeResult();
            }
        }
        $ie = self::importExport();
        if (null === $ie || !method_exists($ie, 'apply')) {
            return self::degradeResult();
        }
        try {
            return self::normalizeResult($ie->apply($token, $json, self::userId()));
        } catch (\Throwable) {
            return self::degradeResult();
        }
    }


    public static function degradeMessage(): string
    {
        return 'افزونه همراه «جم استور کور» در دسترس نیست؛ تنظیمات فعلاً قابل ویرایش نیستند. لطفاً برای فعال‌سازی آن با مدیر فروشگاه هماهنگ کنید.';
    }

    /** @return array{ok:bool,status:int,errors:array<string,string>,warnings:list<string>,revision_token:string,message:string,code:string} */
    private static function degradeResult(): array
    {
        return [
            'ok' => false, 'status' => 503, 'errors' => [], 'warnings' => [],
            'revision_token' => '', 'message' => self::degradeMessage(), 'code' => 'core_unavailable',
        ];
    }

    /**
     * Normalise core result shapes (bool, or map with ok/success,
     * field errors as map or list, warnings, CAS 409 passthrough).
     *
     * @param mixed $result
     * @return array{ok:bool,status:int,errors:array<string,string>,warnings:list<string>,revision_token:string,message:string,code:string}
     */
    /** @return list<array{field:string,label:string,before:string,after:string,domain:string}> */
    private static function normalizeChanges($changes): array
    {
        $out = [];
        foreach ((array) $changes as $change) {
            if (!is_array($change)) {
                continue;
            }
            $out[] = [
                'field' => is_string($change['field'] ?? null) ? $change['field'] : '',
                'label' => is_string($change['label'] ?? null) ? $change['label'] : '',
                'before' => is_scalar($change['before'] ?? null) ? (string) $change['before'] : '',
                'after' => is_scalar($change['after'] ?? null) ? (string) $change['after'] : '',
                'domain' => is_string($change['domain'] ?? null) ? $change['domain'] : '',
            ];
        }
        return $out;
    }

    public static function normalizeResult($result): array
    {
        if (is_bool($result)) {
            return [
                'ok' => $result, 'status' => $result ? 200 : 422, 'errors' => [],
                'warnings' => [], 'revision_token' => self::revisionToken(),
                'message' => $result ? 'ذخیره شد.' : 'ذخیره انجام نشد.', 'code' => '',
            ];
        }
        if (!is_array($result)) {
            return self::degradeResult();
        }
        $ok = !empty($result['ok']) || !empty($result['success']);
        $errors = [];
        foreach ((array) ($result['errors'] ?? $result['field_errors'] ?? []) as $field => $message) {
            if (is_array($message)) {
                $message = $message['message'] ?? reset($message);
            }
            if (is_string($message) && '' !== $message) {
                $errors[is_string($field) ? $field : ''] = $message;
            }
        }
        $warnings = [];
        foreach ((array) ($result['warnings'] ?? []) as $warning) {
            if (is_string($warning) && '' !== $warning) {
                $warnings[] = $warning;
            } elseif (is_array($warning) && is_string($warning['field'] ?? null)) {
                $warnings[] = $warning['field'];
            }
        }
        $status = isset($result['status']) && is_numeric($result['status'])
            ? (int) $result['status'] : ($ok ? 200 : 422);
        return [
            'ok' => $ok,
            'status' => $status,
            'errors' => $errors,
            'warnings' => $warnings,
            'revision_token' => is_string($result['revision_token'] ?? null)
                ? $result['revision_token'] : self::revisionToken(),
            'message' => is_string($result['message'] ?? null) && '' !== $result['message']
                ? $result['message'] : ($ok ? 'ذخیره شد.' : 'ذخیره انجام نشد؛ خطاها را بررسی کنید.'),
            'code' => is_string($result['code'] ?? null) ? $result['code'] : '',
            // T57 428 payload (masked before/after + bound token).
            'changes' => self::normalizeChanges($result['changes'] ?? []),
            'confirmation_token' => is_string($result['confirmation_token'] ?? null)
                ? $result['confirmation_token'] : '',
        ];
    }
}
