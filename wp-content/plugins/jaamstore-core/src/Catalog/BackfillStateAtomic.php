<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Atomic backfill state transitions (phase-3 fix round 1,
 * builder A; audit wp-woo 6): the backfill lock, cursor reset
 * and chunk completion are compare-and-swap mutations, so two
 * concurrent runners (AS + WP-Cron residue, manual tools + AS)
 * can never both pass the lock check or clobber each other's
 * cursor. BackfillWpState implements this over IndexOptionStore
 * CAS; plain BackfillState fakes keep the read/write fallback
 * with token verification in BackfillRunner.
 */
interface BackfillStateAtomic extends BackfillState
{
    /**
     * Atomically mutate state. The mutator receives the current
     * state and returns [newState, result]; returning the state
     * unchanged performs no write. On contention the mutator
     * runs again on the fresh state, so it must be pure.
     *
     * @param callable(array<string,mixed>):array{0:array<string,mixed>,1:mixed} $mutator
     */
    public function mutate(callable $mutator): mixed;
}
