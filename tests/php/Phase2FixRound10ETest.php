<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 10, integration E (live-found seam):
 * Woo's variable/grouped save clears sale bounds but
 * RETAINS _regular_price/_sale_price/_price meta, so the
 * judged/audited type-clear still showed price=1000000
 * purchasable in REST. RestDispatchGuard queues the purge
 * on the allowed seller type-clear (REST + form) and the
 * post-save record hooks apply it.
 */

use JaamStoreCore\Pricing\RestDispatchGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Roles/AuditLog.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Pricing/RestSaleDates.php';
require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Pricing/RestDispatchGuard.php';
if (!function_exists('delete_post_meta')) {
    function delete_post_meta(int $id, string $key): bool
    {
        unset($GLOBALS['jaam_test_post_meta'][$id][$key]);
        return true;
    }
}

final class Phase2FixRound10ETest extends TestCase
{
    private mixed $savedMeta = null;

    protected function setUp(): void
    {
        $this->savedMeta = $GLOBALS['jaam_test_post_meta'] ?? null;
        $GLOBALS['jaam_test_post_meta'] = [];
    }

    protected function tearDown(): void
    {
        if (null === $this->savedMeta) {
            unset($GLOBALS['jaam_test_post_meta']);
        } else {
            $GLOBALS['jaam_test_post_meta'] = $this->savedMeta;
        }
    }

    public function testQueuedTypeClearPurgesRetainedPriceMeta(): void
    {
        $GLOBALS['jaam_test_post_meta'][41] = [
            '_regular_price' => '1000000',
            '_sale_price' => '500000',
            '_price' => '1000000',
            '_sale_price_dates_from' => '1799569800',
            '_sale_price_dates_to' => '1800433800',
            '_sku' => 'R10-TYPE',
        ];
        // Unqueued apply is a no-op (admin/other saves).
        RestDispatchGuard::applyTypeClear(41);
        self::assertSame('1000000',
            $GLOBALS['jaam_test_post_meta'][41]['_price']);
        RestDispatchGuard::queueTypeClear(41);
        RestDispatchGuard::applyTypeClear(41);
        foreach (['_regular_price', '_sale_price', '_price',
                  '_sale_price_dates_from',
                  '_sale_price_dates_to'] as $key) {
            self::assertArrayNotHasKey($key,
                $GLOBALS['jaam_test_post_meta'][41], $key);
        }
        self::assertSame('R10-TYPE',
            $GLOBALS['jaam_test_post_meta'][41]['_sku']);
        // Idempotent: second apply does nothing.
        RestDispatchGuard::applyTypeClear(41);
        self::assertSame(['_sku' => 'R10-TYPE'],
            $GLOBALS['jaam_test_post_meta'][41]);
    }
}
