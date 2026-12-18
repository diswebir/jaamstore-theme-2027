<?php
declare(strict_types=1);

/**
 * Phase-3 entry GW21 (ADR-027, ledger 1.00): the
 * 1954-line / 44-method RestDispatchGuard split into
 * dispatch refusal (RestDispatchGuard) + type-clear/
 * heal sync (TypeClearSync) + post-save check/revert/
 * lookup (PostSavePriceReview) + grouped-child sync
 * (GroupedChildSync) + validated-row proof
 * (ParentPriceSync) + type-slug resolution
 * (ProductTypeSlug), each growth-capped at split size.
 * Bodies moved verbatim; the full pre-split suites
 * (fix rounds 10-20) are the behaviour proof. This
 * suite locks what the split itself must guarantee:
 * facade and seam share one queue state, hook wiring
 * lands on the seam class at the same tags/priorities,
 * every seam class is PSR-4 autoloadable by the
 * plugin's generic autoloader convention, the growth
 * baseline caps all six files, and the disclosed
 * wp/v2/product/{id} singular force-delete residual
 * now gets the clean audited 403 at dispatch (trash
 * preserved, admin unaffected).
 */

use JaamStoreCore\Pricing\GroupedChildSync;
use JaamStoreCore\Pricing\ParentPriceSync;
use JaamStoreCore\Pricing\PostSavePriceReview;
use JaamStoreCore\Pricing\ProductTypeSlug;
use JaamStoreCore\Pricing\RestDispatchGuard;
use JaamStoreCore\Pricing\TypeClearSync;
use JaamStoreCore\Roles\AuditLog;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$jaam_gw21_src = __DIR__
    . '/../../wp-content/plugins/jaamstore-core/src';
require_once $jaam_gw21_src . '/Pricing/PriceBatchStore.php';
require_once $jaam_gw21_src . '/Pricing/PriceHistoryStore.php';
foreach (glob($jaam_gw21_src . '/*/*.php') as $jaam_gw21_file) {
    require_once $jaam_gw21_file;
}
if (!function_exists('current_user_can')) {
    function current_user_can(string $capability): bool
    {
        return in_array($capability,
            $GLOBALS['jaam_a_caps'] ?? [], true);
    }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int
    {
        return (int) ($GLOBALS['jaam_b_user_id'] ?? 0);
    }
}
if (!function_exists('get_the_terms')) {
    function get_the_terms(int $id, string $taxonomy)
    {
        $slug = $GLOBALS['jaam_test_product_types'][$id] ?? null;
        return null === $slug ? false
            : [(object) ['slug' => $slug]];
    }
}
if (!function_exists('add_action')) {
    function add_action(string $tag, callable $callback,
        int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_a_hooks'][$tag][] =
            [$callback, $priority, $args];
        $GLOBALS['jaam_test_hooks'][$tag][] = $callback;
        return true;
    }
}
if (!function_exists('add_filter')) {
    function add_filter(string $tag, callable $callback,
        int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['jaam_a_hooks'][$tag][] =
            [$callback, $priority, $args];
        $GLOBALS['jaam_test_hooks'][$tag][] = $callback;
        return true;
    }
}
if (!class_exists('WP_Error')) {
    final class WP_Error
    {
        public function __construct(
            private string $code = '',
            private string $message = '',
            private mixed $data = null
        ) {
        }
        public function get_error_code(): string
        {
            return $this->code;
        }
        public function get_error_message(): string
        {
            return $this->message;
        }
        public function get_error_data(): mixed
        {
            return $this->data;
        }
    }
}

final class JaamGw21Request
{
    /** @param array<string,mixed> $params */
    public function __construct(
        private string $route,
        private array $params = [],
        private string $method = 'DELETE'
    ) {
    }
    public function get_route(): string
    {
        return $this->route;
    }
    public function get_params(): array
    {
        return $this->params;
    }
    public function get_method(): string
    {
        return $this->method;
    }
    public function get_param(string $key): mixed
    {
        return $this->params[$key] ?? null;
    }
}

final class Phase3EntryGw21Test extends TestCase
{
    /** @var array<int,array{event:string,details:array}> */
    private array $auditRows = [];
    /** @var array<string,mixed> */
    private array $savedGlobals = [];

    protected function setUp(): void
    {
        $this->auditRows = [];
        $this->savedGlobals = [];
        foreach (['jaam_a_caps', 'jaam_b_user_id',
                  'jaam_test_transients', 'jaam_test_post_meta',
                  'jaam_test_product_types', 'jaam_a_hooks',
                  'jaam_test_hooks'] as $key) {
            $this->savedGlobals[$key] = $GLOBALS[$key] ?? null;
            $this->savedGlobals['__has_' . $key] =
                array_key_exists($key, $GLOBALS);
        }
        AuditLog::setWriterForTests(
            function (string $e, int $a, array $d): bool {
                $this->auditRows[] =
                    ['event' => $e, 'details' => $d];
                return true;
            });
        $GLOBALS['jaam_a_caps'] = ['edit_products'];
        $GLOBALS['jaam_b_user_id'] = 7;
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_post_meta'] = [];
        $GLOBALS['jaam_test_product_types'] = [];
        $GLOBALS['jaam_a_hooks'] = [];
        $GLOBALS['jaam_test_hooks'] = [];
        $this->resetQueues();
    }

    protected function tearDown(): void
    {
        $this->resetQueues();
        AuditLog::setWriterForTests(null);
        foreach ($this->savedGlobals as $key => $value) {
            if (str_starts_with($key, '__has_')) {
                continue;
            }
            if ($this->savedGlobals['__has_' . $key]) {
                $GLOBALS[$key] = $value;
            } else {
                unset($GLOBALS[$key]);
            }
        }
    }

    private function resetQueues(): void
    {
        foreach ([[TypeClearSync::class, 'pendingTypeClear'],
                  [TypeClearSync::class, 'pendingSyncHeal'],
                  [GroupedChildSync::class,
                   'pendingParentSyncShutdown']]
                 as [$class, $name]) {
            $prop = new ReflectionProperty($class, $name);
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
    }

    /* ---- facade and seam share one state ---- */

    public function testFacadeAndSeamShareQueueState(): void
    {
        // Queue through the facade, read through the seam.
        RestDispatchGuard::queueTypeClear(9101);
        self::assertSame([9101],
            TypeClearSync::pendingTypeClearIds());
        self::assertSame(
            TypeClearSync::pendingTypeClearIds(),
            RestDispatchGuard::pendingTypeClearIds());
        // Clear through the seam, facade sees it gone.
        TypeClearSync::clearTypeClear(9101);
        self::assertSame([],
            RestDispatchGuard::pendingTypeClearIds());

        RestDispatchGuard::bindSyncHeal(9102, true);
        self::assertSame([9102],
            TypeClearSync::pendingSyncHealIds());
        TypeClearSync::bindSyncHeal(9102, false);
        self::assertSame([],
            RestDispatchGuard::pendingSyncHealIds());

        // Pure proofs agree facade vs seam, incl. the
        // padded-spelling normalization Woo performs.
        $row = ['id' => 9103, 'regular_price' => 100,
            'sale_price' => null, 'sale_date_from' => null,
            'sale_date_to' => null];
        foreach (['variable', ' VARIABLE ', 'grouped.',
                  'simple', '', null] as $type) {
            self::assertSame(
                TypeClearSync::typeClears($type, $row),
                RestDispatchGuard::typeClears($type, $row),
                'typeClears parity for '
                . var_export($type, true));
        }
        self::assertTrue(
            RestDispatchGuard::typeClears('variable', $row));
        $GLOBALS['jaam_test_product_types'][9104] = 'grouped';
        self::assertSame(
            TypeClearSync::syncNeeded(9104, null),
            RestDispatchGuard::syncNeeded(9104, null));
        self::assertTrue(
            RestDispatchGuard::syncNeeded(9104, null));
        self::assertFalse(
            RestDispatchGuard::syncNeeded(9104, 'simple'));
        self::assertSame('variable',
            ProductTypeSlug::normalize(' VARIABLE.'));
        self::assertSame('grouped',
            ProductTypeSlug::persisted(9104));
    }

    /* ---- hook wiring lands on the seam class ---- */

    public function testRegisterWiresSeamCallbacks(): void
    {
        RestDispatchGuard::registerVariationParentSync();
        $expect = [
            'woocommerce_after_product_object_save' =>
                ['queueGroupedParentSync', 10, 1],
            'woocommerce_pre_delete_product' =>
                ['queueGroupedParentSyncOnDelete', 10, 2],
            'wp_trash_post' =>
                ['queueParentSyncOnChildEvent', 10, 2],
            'before_delete_post' =>
                ['queueParentSyncOnChildEvent', 10, 2],
            'untrashed_post' =>
                ['queueParentSyncOnUntrash', 10, 2],
            'transition_post_status' =>
                ['queueParentSyncOnStatusTransition', 10, 3],
        ];
        foreach ($expect as $tag => [$method, $prio, $args]) {
            $entries = $GLOBALS['jaam_a_hooks'][$tag] ?? [];
            self::assertCount(1, $entries,
                "$tag registered once");
            self::assertSame(
                [GroupedChildSync::class, $method],
                $entries[0][0], "$tag callback is the seam");
            self::assertSame($prio, $entries[0][1],
                "$tag priority unchanged");
            self::assertSame($args, $entries[0][2],
                "$tag arg count unchanged");
        }
    }

    /* ---- PSR-4 autoload convention + growth cap ---- */

    public function testSeamClassesAutoloadableAndCapped(): void
    {
        $root = dirname(__DIR__, 2);
        $pricing = $root . '/wp-content/plugins/'
            . 'jaamstore-core/src/Pricing/';
        $baseline = json_decode((string) file_get_contents(
            $root . '/scripts/growth-cap-baseline.json'),
            true);
        self::assertSame(50,
            $baseline['maxNetGrowthLines']);
        foreach ([RestDispatchGuard::class,
                  TypeClearSync::class,
                  PostSavePriceReview::class,
                  GroupedChildSync::class,
                  ParentPriceSync::class,
                  ProductTypeSlug::class] as $class) {
            $short = substr($class,
                strrpos($class, '\\') + 1);
            // The plugin autoloader maps
            // JaamStoreCore\Pricing\<Class> to exactly
            // this path; reflection must agree, so a
            // fresh WP request loads the seam with no
            // explicit require list to update.
            $file = (new ReflectionClass($class))
                ->getFileName();
            self::assertSame(
                realpath($pricing . $short . '.php'),
                realpath((string) $file),
                "$short PSR-4 path");
            $rel = 'wp-content/plugins/jaamstore-core/src/'
                . 'Pricing/' . $short . '.php';
            self::assertArrayHasKey($rel,
                $baseline['files'],
                "$short growth-capped");
            $lines = substr_count(
                (string) file_get_contents($pricing
                    . $short . '.php'), "\n");
            $delta = $lines - $baseline['files'][$rel];
            self::assertGreaterThanOrEqual(0, $delta,
                "$short baseline not above split size");
            self::assertLessThanOrEqual(50, $delta,
                "$short inside ADR-027 cap");
        }
    }

    /* ---- wp/v2/product singular force-delete ---- */

    public function testSingularProductForceDeleteRefused(): void
    {
        $refused = [
            ['/wp/v2/product/9201', ['force' => true]],
            ['/wp/v2/product/9201', ['force' => 'true']],
            ['/wp/v2/product/9201', ['force' => 1]],
            ['/WP/V2/PRODUCT/9201', ['force' => true]],
            ['/wp/v2/product/09201', ['force' => 'yes']],
        ];
        foreach ($refused as [$route, $params]) {
            $this->auditRows = [];
            $GLOBALS['jaam_test_transients'] = [];
            $result = RestDispatchGuard::guard(null, null,
                new JaamGw21Request($route, $params));
            self::assertInstanceOf('WP_Error', $result,
                "$route singular force-delete refused");
            self::assertSame('price_guard_rejected',
                $result->get_error_code(), $route);
            self::assertSame(403,
                $result->get_error_data()['status'], $route);
            self::assertSame('product_force_delete_forbidden',
                $result->get_error_data()['details']['reason'],
                $route);
            self::assertStringContainsString('زباله‌دان',
                $result->get_error_message(), $route);
            self::assertCount(1, $this->auditRows,
                "$route refusal audited once");
            self::assertSame('rest_force_delete_forbidden',
                $this->auditRows[0]['details']['surface'],
                $route);
            self::assertSame(9201,
                $this->auditRows[0]['details']['product_id'],
                $route);
        }

        // Trash preserved on the singular base, and the
        // plural Woo shape keeps its exact prior verdicts.
        $allowed = [
            ['/wp/v2/product/9201', []],
            ['/wp/v2/product/9201', ['force' => false]],
            ['/wp/v2/product/9201', ['force' => 'false']],
            ['/wp/v2/product/9201', ['force' => '0']],
            ['/wc/v3/products/9201', []],
        ];
        foreach ($allowed as [$route, $params]) {
            $this->auditRows = [];
            self::assertNull(RestDispatchGuard::guard(
                null, null,
                new JaamGw21Request($route, $params)),
                "$route trash shape passes");
            self::assertSame([], $this->auditRows,
                "$route pass unaudited");
        }

        // Admin unaffected on the singular base.
        $GLOBALS['jaam_a_caps'] = ['manage_options'];
        $this->auditRows = [];
        self::assertNull(RestDispatchGuard::guard(null, null,
            new JaamGw21Request('/wp/v2/product/9201',
                ['force' => true])),
            'admin singular force-delete unaffected');
        self::assertSame([], $this->auditRows);
    }
}
