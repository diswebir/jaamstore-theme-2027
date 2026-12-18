<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 3, agent D (QA/docs): SystemTools branch that
 * the in-process suite cannot reach — WooCommerce absent.
 *
 * Audit round 3 (QA mutation 3): flipping the woo-missing branch
 * of SystemTools::runSystemPages() to ok=true stayed green because
 * every stub file defines wc_get_page_id(). PHP cannot undefine a
 * function, so this test runs the real class in a clean PHP
 * subprocess with NO WordPress/Woo stubs at all and asserts the
 * honest-failure contract: ok=false, a message naming the missing
 * WooCommerce, and no page-creation claim. A fake-success mutation
 * (ok=true, or a success string) turns this red.
 */

use PHPUnit\Framework\TestCase;

final class FixRound3DTest extends TestCase
{
    /** Run $code in a stub-free PHP subprocess; return [exit, stdout]. */
    private function runCleanPhp(string $code): array
    {
        $root = dirname(__DIR__, 2);
        $script = tempnam(sys_get_temp_dir(), 'jaam-r3d-') . '.php';
        file_put_contents($script, "<?php\ndeclare(strict_types=1);\n"
            . 'require ' . var_export(
                $root . '/wp-content/plugins/jaamstore-core/src/Support/SystemTools.php',
                true) . ";\n" . $code);
        try {
            $out = [];
            $exit = 0;
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script)
                . ' 2>&1', $out, $exit);
            return [$exit, implode("\n", $out)];
        } finally {
            @unlink($script);
        }
    }

    public function testSystemPagesWithoutWooCommerceFailsHonestly(): void
    {
        // No wc_get_page_id / wp_insert_post defined in the subprocess:
        // this is exactly the branch the stubbed suite cannot reach.
        [$exit, $out] = $this->runCleanPhp(
            'echo json_encode(\\JaamStoreCore\\Support\\SystemTools::runSystemPages());'
        );
        self::assertSame(0, $exit, $out);
        $result = json_decode($out, true);
        self::assertIsArray($result, 'woo-missing must return the failure shape, not a success string: ' . $out);
        self::assertFalse($result['ok'] ?? null, 'never fake success when WooCommerce is absent');
        self::assertStringContainsString('ووکامرس در دسترس نیست', (string) ($result['message'] ?? ''));
        self::assertStringContainsString('ساخته نشد', (string) ($result['message'] ?? ''));
    }

    public function testSystemToolsRegisterWithoutWordPressIsNoOp(): void
    {
        // add_filter absent: register() must not fatal and must not
        // claim registration; the panel gate stays the only caller.
        [$exit, $out] = $this->runCleanPhp(
            '\\JaamStoreCore\\Support\\SystemTools::register(); echo "registered-noop";'
        );
        self::assertSame(0, $exit, $out);
        self::assertSame('registered-noop', trim($out));
    }

    public function testClearCacheAndRebuildWithoutWordPressStayHonest(): void
    {
        // Sibling branches in the same stub-free process: cache clear
        // reports 0 removed (no $wpdb), rebuild reports 0/0 and says
        // no catalog service is wired in this process (phase 3 E).
        [$exit, $out] = $this->runCleanPhp(
            'echo \\JaamStoreCore\\Support\\SystemTools::runClearCache(), "\n",'
            . ' \\JaamStoreCore\\Support\\SystemTools::runRebuildIndex();'
        );
        self::assertSame(0, $exit, $out);
        self::assertStringContainsString('کش پاک شد: ۰', $out);
        self::assertStringContainsString('۰ محصول منتشرشده و ۰ دسته', $out);
        self::assertStringContainsString('شروع نشد', $out);
    }
}
