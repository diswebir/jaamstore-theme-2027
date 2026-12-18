<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Drift reconcile (JS-P3-T15, §3.9): daily + manual/CLI/
 * activation/empty-table triggers. In 500-id chunks it finds
 * and fixes missing (published, no row), orphan (row, not
 * published/indexable) and stale (old index_version) rows by
 * comparing id ranges — never loading all products in memory.
 * The report {missing,orphan,stale,checked,started_at,duration}
 * is handed to the report store (tools tab). Zero drift is the
 * healthy expectation; repeated drift means a hook bug.
 */
final class SelfHealReconciler
{
    public const CHUNK = 500;

    /** @var callable():int */
    private $clock;
    /** @var null|callable(array<string,mixed>):void */
    private $reportStore;

    /**
     * @param null|callable():int $clock
     * @param null|callable(array<string,mixed>):void $reportStore
     */
    public function __construct(
        private IndexDb $db,
        private IndexSource $source,
        private IndexWriter $writer,
        ?callable $clock = null,
        ?callable $reportStore = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
        $this->reportStore = $reportStore;
    }

    /**
     * One full reconcile pass.
     *
     * @param array<string,mixed> $config panel tab-5 config
     * @return array{missing:int,orphan:int,stale:int,checked:int,started_at:int,duration:int}
     */
    public function reconcile(array $config = []): array
    {
        $started = ($this->clock)();
        $report = ['missing' => 0, 'orphan' => 0, 'stale' => 0,
            'checked' => 0, 'started_at' => $started, 'duration' => 0];

        // Published side: missing + stale.
        $cursor = 0;
        do {
            $ids = $this->source->publishedIdsAfter($cursor, self::CHUNK);
            if ([] === $ids) {
                break;
            }
            $cursor = (int) end($ids);
            $meta = $this->db->rowMetaMany($ids);
            foreach ($ids as $id) {
                $report['checked']++;
                $isMissing = !isset($meta[$id]);
                $isStale = !$isMissing
                    && $meta[$id]['index_version'] !== IndexSchema::INDEX_VERSION;
                if (!$isMissing && !$isStale) {
                    continue;
                }
                // A published-but-hidden product has no row by
                // design; only indexable products count as drift.
                $product = $this->source->product((int) $id);
                if (null === $product || !IndexBuilder::isIndexable($product)) {
                    continue;
                }
                $report[$isMissing ? 'missing' : 'stale']++;
                $this->writer->indexProduct((int) $id, $config);
            }
        } while (count($ids) === self::CHUNK);

        // Index side: orphans (row without an indexable product).
        $cursor = 0;
        do {
            $ids = $this->db->idsAfter($cursor, self::CHUNK);
            if ([] === $ids) {
                break;
            }
            $cursor = (int) end($ids);
            foreach ($ids as $id) {
                $product = $this->source->product((int) $id);
                if (null === $product || !IndexBuilder::isIndexable($product)) {
                    $report['orphan']++;
                    $this->writer->removeProduct((int) $id);
                }
            }
        } while (count($ids) === self::CHUNK);

        $report['duration'] = max(0, ($this->clock)() - $started);
        if (null !== $this->reportStore) {
            ($this->reportStore)($report);
        }
        return $report;
    }
}
