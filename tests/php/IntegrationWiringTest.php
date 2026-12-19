<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Phase-1 integration wiring: module script, core autoloader, editor style. */
final class IntegrationWiringTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
        require_once $this->root . '/wp-content/themes/jaamstore/inc/Setup/Enqueue.php';
    }

    public function testMainScriptIsModuleAndOthersUntouched(): void
    {
        $tag = '<script src="https://example.test/main.js" defer></script>';
        $out = \JaamStore\Setup\Enqueue::module_tag($tag, 'jaamstore-main', 'x');
        self::assertStringContainsString('type="module"', $out);
        self::assertSame($tag, \JaamStore\Setup\Enqueue::module_tag($tag, 'jquery', 'x'));
        // Idempotent: never a second type attribute.
        self::assertSame($out, \JaamStore\Setup\Enqueue::module_tag($out, 'jaamstore-main', 'x'));
    }

    public function testEnqueueDefaultsToMainModuleEntry(): void
    {
        $php = file_get_contents($this->root . '/wp-content/themes/jaamstore/inc/Setup/Enqueue.php');
        // Phase 5 E: route entries, main always first.
        self::assertStringContainsString('self::routeScripts($route, $context)', $php);
        self::assertStringContainsString("'strategy' => 'defer'", $php);
        self::assertFileExists($this->root . '/wp-content/themes/jaamstore/assets/js/main.js');
    }

    public function testBootstrapRegistersEnqueueAndEditorStyleExists(): void
    {
        $boot = file_get_contents($this->root . '/wp-content/themes/jaamstore/inc/Bootstrap.php');
        self::assertStringContainsString('Enqueue::register()', $boot);
        $classic = file_get_contents($this->root . '/wp-content/themes/jaamstore/inc/Setup/ClassicMode.php');
        // Fix round 3 (WP-woo #10): editor styles are cache-busted
        // versioned URLs, not bare relative paths.
        self::assertStringContainsString("versioned_editor_style('assets/css/editor-style.css')", $classic);
        self::assertFileExists($this->root . '/wp-content/themes/jaamstore/assets/css/editor-style.css');
    }

    public function testCoreAutoloaderMapsJaamStoreCoreToSrc(): void
    {
        $main = file_get_contents($this->root . '/wp-content/plugins/jaamstore-core/jaamstore-core.php');
        self::assertStringContainsString('spl_autoload_register', $main);
        self::assertStringContainsString("'JaamStoreCore\\\\'", $main);
        self::assertStringContainsString("__DIR__ . '/src/'", $main);
        // The mapped file for the first consumer exists at the PSR-4 path.
        self::assertFileExists($this->root . '/wp-content/plugins/jaamstore-core/src/Media/SvgSanitizer.php');
        // No Requires Plugins header: degrade contract (ADR-026).
        self::assertStringNotContainsString("\n * Requires Plugins:", $main);
    }
}
