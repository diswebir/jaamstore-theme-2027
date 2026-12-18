<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/** Option-backed backfill state: jaam_catalog_backfill_state (§3.7). */
final class BackfillWpState implements BackfillState
{
    public const OPTION = 'jaam_catalog_backfill_state';

    public function read(): array
    {
        if (!function_exists('get_option')) {
            return [];
        }
        $value = get_option(self::OPTION, []);
        return is_array($value) ? $value : [];
    }

    public function write(array $state): void
    {
        if (function_exists('update_option')) {
            update_option(self::OPTION, $state, false);
        }
    }
}
