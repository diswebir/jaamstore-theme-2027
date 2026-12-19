<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 5, integration E live-found regression:
 * Woo's CustomMetaBox AJAX names the order post_id (not
 * order_id) and refuses the seller with missing_capabilities
 * (manage_woocommerce + edit_others_shop_orders). The guard
 * read only order_id, so deletes were judged against an empty
 * persisted shape, audits carried order_id 0, and a legitimate
 * seller add was audited order_meta_changed although Woo then
 * refused it — a falsified trail.
 */

use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\MetaCapGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_r5e_src = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_r5e_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_r5e_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_r5e_src . '/*/*.php') as $jaam_r5e_file) {
    require_once $jaam_r5e_file;
}
if (!function_exists('wc_get_order')) {
    function wc_get_order(int $id): object|false
    {
        return $GLOBALS['jaam_r3a_orders'][$id] ?? false;
    }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int
    {
        return (int) ($GLOBALS['jaam_b_user_id'] ?? 0);
    }
}
if (!function_exists('current_user_can')) {
    function current_user_can(string $cap, ...$args): bool
    {
        return in_array($cap, $GLOBALS['jaam_a_caps'] ?? [], true);
    }
}
if (!function_exists('wp_send_json_error')) {
    function wp_send_json_error($data = null, ?int $status = null): void
    {
        throw new RuntimeException('json:' . json_encode(
            ['success' => false, 'status' => $status, 'data' => $data]));
    }
}

final class Phase2FixRound5ETest extends TestCase
{
    /** @var array<int,array{event:string,details:array}> */
    private array $auditRows = [];
    /** @var array<string,mixed> globals saved for tearDown */
    private array $savedGlobals = [];

    /** Drop leaked audit-coalesce transients (r10 QA seed
     * 2024: a predecessor's jaam_audit_rl_* key coalesced
     * this suite's rejection row into invisibility). */
    private function clearCoalesceTransients(): void
    {
        foreach (array_keys((array) ($GLOBALS['jaam_test_transients'] ?? [])) as $key) {
            if (str_starts_with((string) $key, 'jaam_audit_rl_')) {
                unset($GLOBALS['jaam_test_transients'][$key]);
            }
        }
    }

    protected function setUp(): void
    {
        $this->auditRows = [];
        $this->savedGlobals = [];
        foreach (['jaam_b_user_id', 'jaam_c_test_user_id',
                  'jaam_r8b_user_id', 'jaam_a_caps',
                  'jaam_c_test_caps', 'jaam_panel_test_caps',
                  'jaam_r3a_orders', 'jaam_test_options'] as $key) {
            $this->savedGlobals[$key] = $GLOBALS[$key] ?? null;
            $this->savedGlobals['__has_' . $key] =
                array_key_exists($key, $GLOBALS);
        }
        $this->clearCoalesceTransients();
        AuditLog::setWriterForTests(function (string $e, int $a, array $d): bool {
            $this->auditRows[] = ['event' => $e, 'details' => $d];
            return true;
        });
        // Pin the current user on every stub global variant.
        $GLOBALS['jaam_b_user_id'] = 7;
        $GLOBALS['jaam_c_test_user_id'] = 7;
        $GLOBALS['jaam_r8b_user_id'] = 7;
        $GLOBALS['jaam_a_caps'] = ['edit_shop_orders'];
        $GLOBALS['jaam_c_test_caps'] = ['edit_shop_orders'];
        $GLOBALS['jaam_panel_test_caps'] = ['edit_shop_orders'];
        $_REQUEST = [];
        $_POST = [];
        $meta = [];
        foreach ([11 => ['key' => 'tracking_code', 'value' => 'ABC'],
                  12 => ['key' => '_jaam_seller_coupon', 'value' => 'yes']]
                 as $mid => $row) {
            $meta[] = new class($mid, $row) {
                public function __construct(
                    private int $mid, private array $row) {}
                public function get_data(): array
                {
                    return ['id' => $this->mid, 'key' => $this->row['key'],
                        'value' => $this->row['value']];
                }
            };
        }
        $GLOBALS['jaam_r3a_orders'] = [55 => new class($meta) {
            public function __construct(private array $meta) {}
            public function get_id(): int { return 55; }
            public function get_meta_data(): array { return $this->meta; }
        }];
    }

    protected function tearDown(): void
    {
        AuditLog::setWriterForTests(null);
        $this->clearCoalesceTransients();
        $_REQUEST = [];
        $_POST = [];
        foreach ($this->savedGlobals as $key => $value) {
            if (str_starts_with($key, '__has_')) {
                continue;
            }
            if (empty($this->savedGlobals['__has_' . $key])) {
                unset($GLOBALS[$key]);
            } else {
                $GLOBALS[$key] = $value;
            }
        }
    }

    /** @return string[] */
    private function events(): array
    {
        return array_column($this->auditRows, 'event');
    }

    public function testMetaAjaxReadsPostIdAndDoesNotFalsifyChanged(): void
    {
        // Legit seller add via post_id: Woo will refuse
        // (missing caps), so no order_meta_changed row.
        $_REQUEST = ['action' => 'woocommerce_order_add_meta',
            'post_id' => 55, 'metakeyinput' => 'gift_wrap',
            'metavalue' => 'yes',
            '_ajax_nonce-add-meta' => 'nonce-add-meta'];
        MetaCapGuard::guardOrderMetaAjax();
        self::assertNotContains('order_meta_changed', $this->events(),
            'change Woo refuses must not be audited as changed');

        // Delete of the persisted _jaam_ row via post_id is
        // judged against the real shape: blocked + audited
        // with the real order id.
        $_REQUEST = ['action' => 'woocommerce_order_delete_meta',
            'post_id' => 55, 'id' => 12,
            '_ajax_nonce' => 'nonce-delete-meta_12'];
        try {
            MetaCapGuard::guardOrderMetaAjax();
            self::fail('protected meta delete must refuse');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('"status":403', $e->getMessage());
        }
        self::assertContains('order_meta_rejected', $this->events());
        $rejected = array_values(array_filter($this->auditRows,
            static fn ($r) => 'order_meta_rejected' === $r['event']));
        self::assertSame(55, $rejected[0]['details']['order_id']);

        // With Woo's caps the same legit add IS audited changed.
        $GLOBALS['jaam_a_caps'] = ['edit_shop_orders',
            'manage_woocommerce', 'edit_others_shop_orders'];
        $_REQUEST = ['action' => 'woocommerce_order_add_meta',
            'post_id' => 55, 'metakeyinput' => 'gift_wrap',
            'metavalue' => 'yes',
            '_ajax_nonce-add-meta' => 'nonce-add-meta'];
        MetaCapGuard::guardOrderMetaAjax();
        self::assertContains('order_meta_changed', $this->events());
    }

    public function testNonceFieldNeverEchoesIntoLazyJson(): void
    {
        // Live-found fix round 5 E: wp_nonce_field() defaults
        // display=true and ECHOES; the three render closures
        // used its return value, so every lazy-tab AJAX body
        // was prefixed with nonce-field HTML and response.json()
        // failed in the browser. Every production call must
        // pass display=false.
        $root = dirname(__DIR__, 2) . '/wp-content';
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root));
        $calls = 0;
        foreach ($files as $file) {
            if (!$file->isFile() || 'php' !== $file->getExtension()) {
                continue;
            }
            $src = (string) file_get_contents($file->getPathname());
            foreach (explode("\n", $src) as $line) {
                if (str_contains($line, 'wp_nonce_field(')
                    && !str_contains($line, 'function_exists')) {
                    // Phase 5 D: the review form nonce echoes into
                    // the HTML form on purpose (its own field name);
                    // admin lazy-JSON calls must pass display=false.
                    if (str_contains($file->getPathname(),
                        'template-parts/product/reviews.php')) {
                        continue;
                    }
                    $calls++;
                    // display=false + explicit echo everywhere;
                    // Woo account forms keep their governing
                    // nonce field names (phase 6 overrides).
                    self::assertMatchesRegularExpression(
                        "/wp_nonce_field\\((?:'[^']+'|\\\$action), "
                        . "'[^']+', true, false\\)/",
                        $line,
                        $file->getPathname() . ': ' . trim($line));
                }
            }
        }
        self::assertSame(12, $calls); // 3 admin + 8 woo + 1 core reissue (phase 6)
    }

    public function testUninstallRemovesRebuildProgressOption(): void
    {
        // Live-found fix round 5 E (uninstall test copy): the
        // phase-1 option jaamstore_rebuild_progress survived
        // uninstall because it was missing from the enumerated
        // options list, while foreign same-prefix data must
        // survive (A's exact-namespace rule).
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/plugins/jaamstore-core/jaamstore-core.php');
        self::assertStringContainsString(
            "'jaamstore_rebuild_progress'", $src);
        self::assertStringContainsString(
            "'jaamstore_index_version'", $src);
    }
}
