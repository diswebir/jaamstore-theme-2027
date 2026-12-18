<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 5, agent C (perf/QA):
 *  - chunked apply continuation (25-row slices) preserving the
 *    claim lease, one-time token and row idempotency of the
 *    sync path (seo-perf §1: 50-row sync apply ~20s/3,417q);
 *  - batched current-row prefetch (rowsByIds) in executeApply;
 *  - pure apply-chunk JSON response shape for the JS loop.
 */

use JaamStoreCore\Pricing\BulkPriceBatch;
use JaamStoreCore\Pricing\BulkPriceEditor;
use JaamStoreCore\Pricing\InMemoryPriceBatchStore;
use JaamStoreCore\Pricing\PricingHooks;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Pricing/PriceBatchStore.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Pricing/PriceHistoryStore.php';
foreach (glob(__DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Pricing/*.php') as $f) {
    require_once $f;
}

final class Phase2FixRound5CTest extends TestCase
{
    private int $now = 1_800_000_000;
    /** @var array<int,array<string,mixed>> live prices by id */
    private array $live = [];
    /** @var int[] writer call ids, in order */
    private array $writes = [];
    /** @var string[] audit events, in order */
    private array $audits = [];
    /** @var array<int,int[]> rowsByIds call id lists */
    private array $prefetchCalls = [];
    private int $currentRowCalls = 0;

    /** Build a batch service + preview of $n changed rows. */
    private function fixture(int $n, int $heldEvery = 0): array
    {
        $this->live = [];
        $rows = [];
        $changes = [];
        for ($id = 1; $id <= $n; $id++) {
            $row = ['id' => $id, 'parent_id' => 0, 'type' => 'simple',
                'title' => 'p' . $id, 'sku' => 'S-' . $id, 'category_ids' => [],
                'regular_price' => 1_000_000, 'sale_price' => null,
                'stock_status' => 'instock', 'inquiry' => false,
                'baseline_regular' => 1_000_000, 'baseline_sale' => null];
            $rows[] = $row;
            $this->live[$id] = ['regular_price' => 1_000_000,
                'sale_price' => null, 'stock_status' => 'instock'];
            // +10% changed; every $heldEvery-th row +50% => held.
            $changes[$id] = ['regular_price' => ($heldEvery > 0 && 0 === $id % $heldEvery)
                ? 1_500_000 : 1_100_000];
        }
        $store = new InMemoryPriceBatchStore();
        $batch = new BulkPriceBatch($store,
            fn (): int => $this->now,
            function (string $event): bool {
                $this->audits[] = $event;
                return true;
            });
        $issued = $batch->createPreview(
            BulkPriceEditor::preview($rows, $changes), 7);
        return [$store, $batch, $issued];
    }

    private function currentRow(): callable
    {
        return function (int $id): ?array {
            $this->currentRowCalls++;
            return $this->live[$id] ?? null;
        };
    }

    private function rowsByIds(): callable
    {
        return function (array $ids): array {
            $this->prefetchCalls[] = array_values($ids);
            // Real WooPriceRepository::rowsByIds shape: a LIST
            // of rows in input order, each carrying its id —
            // never an id-keyed map (live-caught regression).
            $out = [];
            foreach ($ids as $id) {
                if (isset($this->live[$id])) {
                    $out[] = ['id' => $id] + $this->live[$id];
                }
            }
            return $out;
        };
    }

    private function writer(): callable
    {
        return function (array $item): bool {
            $this->writes[] = (int) $item['id'];
            $this->live[(int) $item['id']] = [
                'regular_price' => $item['new_regular'] ?? null,
                'sale_price' => $item['new_sale'] ?? null,
                'stock_status' => (string) ($item['new_stock_status'] ?? 'instock'),
            ];
            return true;
        };
    }

    public function testChunkConstantsAreTheSharedBound(): void
    {
        // Literal lock: panel UI text reads these constants, so
        // a silent change must turn this test red first.
        self::assertSame(25, BulkPriceEditor::APPLY_CHUNK_ROWS);
        self::assertSame(1000, BulkPriceEditor::MAX_APPLY_ROWS);
        self::assertSame(10, BulkPriceEditor::APPLY_CHUNK_EST_SECONDS);
    }

    public function testSixtyRowsApplyInThreeSlicesWithProgress(): void
    {
        [$store, $batch, $issued] = $this->fixture(60);
        $args = [$issued['batch_id'], $issued['token'], 7,
            $this->currentRow(), $this->writer(), false,
            BulkPriceEditor::APPLY_CHUNK_ROWS, $this->rowsByIds()];

        $r1 = $batch->apply(...$args);
        self::assertTrue($r1['ok']);
        self::assertFalse($r1['complete']);
        self::assertSame(['total' => 60, 'done' => 25, 'remaining' => 35,
            'chunk_rows' => 25, 'complete' => false], $r1['progress']);
        self::assertCount(25, $r1['applied']);
        self::assertCount(25, $this->writes);
        // Batch stays applying, token unconsumed, progress persisted.
        $stored = $store->get($issued['batch_id']);
        self::assertSame('applying', $stored['status']);
        self::assertNotNull($stored['apply_token_hash']);
        self::assertSame(35, $stored['report']['progress']['remaining']);

        $r2 = $batch->apply(...$args);
        self::assertFalse($r2['complete']);
        self::assertSame(50, $r2['progress']['done']);
        self::assertCount(50, $r2['applied']); // cumulative

        $r3 = $batch->apply(...$args);
        self::assertTrue($r3['complete']);
        self::assertSame(60, $r3['progress']['done']);
        self::assertSame(0, $r3['progress']['remaining']);
        self::assertCount(60, $r3['applied']);
        self::assertCount(60, $this->writes); // each row written once
        self::assertSame($this->writes, array_unique($this->writes));
        $stored = $store->get($issued['batch_id']);
        self::assertSame('applied', $stored['status']);
        self::assertNull($stored['apply_token_hash']); // consumed at seal

        // Audit: intent once, chunk per continuation, seal once.
        self::assertSame(['price_batch_intent', 'price_batch_chunk',
            'price_batch_chunk', 'price_batch_applied'], $this->audits);
        // Prefetch: one batched call per slice, no per-row reads.
        self::assertSame([25, 25, 10],
            array_map('count', $this->prefetchCalls));
        self::assertSame(0, $this->currentRowCalls);

        // Token replay after seal is refused.
        $replay = $batch->apply(...$args);
        self::assertFalse($replay['ok']);
        self::assertSame('token_consumed', $replay['error']);
        self::assertCount(60, $this->writes);
    }

    public function testContinuationRequiresSameActorAndToken(): void
    {
        [, $batch, $issued] = $this->fixture(30);
        $base = [$issued['batch_id'], $issued['token'], 7,
            $this->currentRow(), $this->writer(), false, 25, $this->rowsByIds()];
        self::assertFalse($batch->apply(...$base)['complete']);

        $wrongActor = $base;
        $wrongActor[2] = 8;
        $r = $batch->apply(...$wrongActor);
        self::assertSame('actor_mismatch', $r['error']);

        $wrongToken = $base;
        $wrongToken[1] = str_repeat('0', 64);
        $r = $batch->apply(...$wrongToken);
        self::assertSame('token_invalid', $r['error']);
        self::assertCount(25, $this->writes); // refusals wrote nothing

        self::assertTrue($batch->apply(...$base)['complete']);
        self::assertCount(30, $this->writes);
    }

    public function testSyncApplyWithoutChunkLimitStillSealsInOneCall(): void
    {
        [, $batch, $issued] = $this->fixture(30);
        $r = $batch->apply($issued['batch_id'], $issued['token'], 7,
            $this->currentRow(), $this->writer(), false, null,
            $this->rowsByIds());
        self::assertTrue($r['ok']);
        self::assertTrue($r['complete']);
        self::assertCount(30, $r['applied']);
        self::assertSame([30], array_map('count', $this->prefetchCalls));
    }

    public function testHeldRowsDoNotConsumeSliceBudget(): void
    {
        // 30 rows, every 3rd held => 20 writable + 10 held.
        [, $batch, $issued] = $this->fixture(30, 3);
        $r = $batch->apply($issued['batch_id'], $issued['token'], 7,
            $this->currentRow(), $this->writer(), false, 25,
            $this->rowsByIds());
        self::assertTrue($r['complete']); // one slice: 20 writes
        self::assertCount(20, $r['applied']);
        self::assertCount(10, $r['held']);
        self::assertCount(20, $this->writes);
    }

    public function testConflictRowIsTerminalAcrossSlices(): void
    {
        [, $batch, $issued] = $this->fixture(30);
        // Row 1 moved after preview: conflict in slice 1.
        $this->live[1]['regular_price'] = 999_000;
        $args = [$issued['batch_id'], $issued['token'], 7,
            $this->currentRow(), $this->writer(), false, 25,
            $this->rowsByIds()];
        $r1 = $batch->apply(...$args);
        self::assertCount(1, $r1['conflicts']);
        self::assertSame(1, $r1['conflicts'][0]['id']);
        // Even if the price moves back to expected, the recorded
        // conflict is terminal: slice 2 counts it, never writes it.
        $this->live[1]['regular_price'] = 1_000_000;
        $r2 = $batch->apply(...$args);
        self::assertTrue($r2['complete']);
        self::assertCount(1, $r2['conflicts']);
        self::assertNotContains(1, $this->writes);
        self::assertCount(29, $r2['applied']);
    }

    public function testAbandonedChunkedBatchRecoversAfterLeaseExpiry(): void
    {
        [$store, $batch, $issued] = $this->fixture(60);
        $r = $batch->apply($issued['batch_id'], $issued['token'], 7,
            $this->currentRow(), $this->writer(), false, 25,
            $this->rowsByIds());
        self::assertFalse($r['complete']);
        self::assertCount(25, $this->writes);

        // Client never returns; lease expires; recovery is
        // bounded to one 25-write slice per call (fix round
        // 6): first call writes 25 of the remaining 35 and
        // stays incomplete, second finishes and seals.
        $this->now += BulkPriceBatch::CLAIM_LEASE + 60;
        $outcomes = $batch->recoverStuck($this->currentRow(),
            $this->writer(), $this->rowsByIds());
        self::assertCount(1, $outcomes);
        self::assertTrue($outcomes[0]['ok']);
        self::assertFalse($outcomes[0]['complete']);
        self::assertSame(25, $outcomes[0]['writes']);
        self::assertCount(50, $this->writes);
        $this->now += BulkPriceBatch::CLAIM_LEASE + 60;
        $outcomes = $batch->recoverStuck($this->currentRow(),
            $this->writer(), $this->rowsByIds());
        self::assertCount(1, $outcomes);
        self::assertTrue($outcomes[0]['ok']);
        self::assertTrue($outcomes[0]['complete']);
        self::assertCount(60, $this->writes);
        self::assertSame($this->writes, array_unique($this->writes));
        self::assertSame('applied', $store->get($issued['batch_id'])['status']);
    }

    public function testCrashAfterWriteRowCountsAppliedWithoutRewrite(): void
    {
        [, $batch, $issued] = $this->fixture(30);
        $args = [$issued['batch_id'], $issued['token'], 7,
            $this->currentRow(), $this->writer(), false, 25,
            $this->rowsByIds()];
        self::assertFalse($batch->apply(...$args)['complete']);
        // Simulate crash-after-write on a pending row (26): its
        // live price already equals the new value.
        $this->live[26]['regular_price'] = 1_100_000;
        $r = $batch->apply(...$args);
        self::assertTrue($r['complete']);
        self::assertContains(26, $r['applied']);
        self::assertNotContains(26, $this->writes);
        self::assertCount(29, $this->writes);
    }

    public function testApplyChunkResponseShape(): void
    {
        $ok = PricingHooks::applyChunkResponse([
            'ok' => true, 'error' => null, 'complete' => false,
            'progress' => ['total' => 60, 'done' => 25, 'remaining' => 35],
            'applied' => range(1, 25), 'held' => [1, 2],
            'conflicts' => [], 'invalid' => [3],
        ]);
        self::assertTrue($ok['ok']);
        self::assertSame(200, $ok['status']);
        self::assertSame(25, $ok['body']['applied']);
        self::assertSame(2, $ok['body']['held']);
        self::assertFalse($ok['body']['complete']);
        self::assertArrayNotHasKey('token', $ok['body']);

        $bad = PricingHooks::applyChunkResponse([
            'ok' => false, 'error' => 'claim_lost', 'complete' => false,
            'progress' => [], 'applied' => [], 'held' => [],
            'conflicts' => [], 'invalid' => [],
        ]);
        self::assertFalse($bad['ok']);
        self::assertSame(409, $bad['status']);
        self::assertSame('claim_lost', $bad['body']['error']);
    }
}
