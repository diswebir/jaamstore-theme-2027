<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * Per-user bulk-price draft autosave (JS-P2-T61): unapplied grid
 * changes, recovery offer on return, 7-day expiry. A draft never
 * touches real prices. Storage is injected (option-backed on live
 * sites via PricingHooks, array in tests).
 */
final class PriceDraft
{
    public const TTL = 604800; // 7 days

    /** @var callable():int */
    private $clock;

    /**
     * @param callable(int):?array $load
     * @param callable(int,?array):bool $save null deletes;
     *        MUST return whether the write actually persisted
     *        (fix round 4, architect D3: the void seam claimed
     *        saved:true over a failed user-meta write)
     */
    public function __construct(private $load, private $save, ?callable $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public const MAX_CHANGES = 1000;
    public const MAX_BYTES = 262144;

    /** @param array<int,array<string,mixed>> $changes */
    public function autosave(int $userId, array $changes): bool
    {
        // Empty autosave never overwrites a stored draft and
        // never claims success (fix round 3: typed-but-unchecked
        // rows produced an empty "saved" draft).
        if ([] === $changes) {
            return false;
        }
        // Bounded draft (security S8): no unbounded user-meta write.
        if (count($changes) > self::MAX_CHANGES
            || strlen((string) json_encode($changes)) > self::MAX_BYTES) {
            return false;
        }
        // Real persistence result: a save closure that writes
        // nothing (or reports failure) is a failed autosave,
        // never saved:true.
        try {
            return true === ($this->save)($userId, [
                'changes' => $changes,
                'saved_at' => ($this->clock)(),
            ]);
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array{changes:array,saved_at:int}|null null when absent/expired */
    public function recover(int $userId): ?array
    {
        $draft = ($this->load)($userId);
        if (!is_array($draft) || !isset($draft['saved_at'])) {
            return null;
        }
        if (($this->clock)() - (int) $draft['saved_at'] > self::TTL) {
            ($this->save)($userId, null);
            return null;
        }
        return $draft;
    }

    public function clear(int $userId): void
    {
        ($this->save)($userId, null);
    }
}
