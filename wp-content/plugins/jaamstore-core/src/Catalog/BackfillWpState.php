<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Option-backed backfill state: jaam_catalog_backfill_state
 * (§3.7), CAS-mutated via IndexOptionStore so lock acquisition,
 * cursor reset and chunk completion are atomic across requests
 * (phase-3 fix round 1, builder A).
 */
final class BackfillWpState implements BackfillStateAtomic
{
    public const OPTION = 'jaam_catalog_backfill_state';

    private IndexOptionStore $store;

    public function __construct(?IndexOptionStore $store = null)
    {
        $this->store = $store ?? new IndexOptionStore();
    }

    public function read(): array
    {
        $value = $this->store->read(self::OPTION, []);
        return is_array($value) ? $value : [];
    }

    public function write(array $state): void
    {
        $this->store->mutate(self::OPTION,
            static fn (mixed $current): array => [$state, null]);
    }

    public function mutate(callable $mutator): mixed
    {
        return $this->store->mutate(self::OPTION,
            static function (mixed $current) use ($mutator): array {
                return $mutator(is_array($current) ? $current : []);
            });
    }
}
