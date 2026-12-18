<?php
declare(strict_types=1);

use JaamStoreCore\Migration\AliasRedirects;
use PHPUnit\Framework\TestCase;

/**
 * Phase 3 fix round 2, builder E (live-evidence scenarios).
 *
 * The live probe itself runs only under the serial integrator on
 * real WordPress; this unit test locks its contract so the
 * scenario registry cannot silently shrink: every audit-round-2
 * live-evidence item (qa T10-T13 bulk/CSV + backfill 752, wp-woo
 * degrade/rename>500/uninstall/table self-heal, seo 9 aliases +
 * canonical, merchant bulk/CSV) has a named scenario with the
 * right mutate/destructive gate, uninstall runs last, and the
 * probe's alias mirror matches AliasRedirects::PAIRS exactly.
 * It executes the probe's --list-json (no WordPress touched).
 */

require_once dirname(__DIR__, 2)
    . '/wp-content/plugins/jaamstore-core/src/Migration/'
    . 'AliasRedirects.php';

final class Phase3Fix2ETest extends TestCase
{
    /** @return list<array{name:string,mutate:bool,destructive:bool}> */
    private function scenarioMeta(): array
    {
        $probe = dirname(__DIR__) . '/live/phase3-live-probe.py';
        self::assertFileExists($probe);
        $cmd = 'python3 ' . escapeshellarg($probe) . ' --list-json'
            . ' 2>/dev/null';
        $out = shell_exec($cmd);
        self::assertIsString($out, 'probe --list-json produced no output');
        $meta = json_decode(trim($out), true);
        self::assertIsArray($meta, 'probe --list-json is not JSON: '
            . substr((string) $out, 0, 200));
        return $meta;
    }

    public function testAllAuditRound2LiveScenariosRegistered(): void
    {
        $meta = $this->scenarioMeta();
        $byName = [];
        foreach ($meta as $row) {
            $byName[$row['name']] = $row;
        }
        $expected = [
            // name => [mutate, destructive]
            'aliases-canonical' => [false, false],
            'uppercase-route' => [false, false],
            'wpv2-guest' => [false, false],
            'bulk-edit' => [true, false],
            'csv-import' => [true, false],
            'backfill-752-interrupt' => [true, true],
            'term-rename-500' => [true, true],
            'table-self-heal' => [true, true],
            'degrade-theme' => [true, true],
            'mysql-rollback' => [true, true],
            'multisite' => [false, false],
            'uninstall-clean' => [true, true],
        ];
        self::assertSame(
            array_keys($expected),
            array_keys($byName),
            'scenario registry order/content drifted'
        );
        foreach ($expected as $name => [$mutate, $destructive]) {
            self::assertSame($mutate, $byName[$name]['mutate'],
                "$name mutate gate");
            self::assertSame($destructive, $byName[$name]['destructive'],
                "$name destructive gate");
        }
        // Uninstall is destructive and must run absolutely last.
        $names = array_column($meta, 'name');
        self::assertSame('uninstall-clean', end($names));
        self::assertCount(12, $meta);
    }

    public function testProbeAliasMirrorMatchesProductionPairs(): void
    {
        $probe = dirname(__DIR__) . '/live/phase3-live-probe.py';
        $code = 'import importlib.util, json;'
            . 'spec = importlib.util.spec_from_file_location('
            . '"probe", ' . var_export($probe, true) . ');'
            . 'm = importlib.util.module_from_spec(spec);'
            . 'spec.loader.exec_module(m);'
            . 'print(json.dumps(m.ALIASES, ensure_ascii=False))';
        $out = shell_exec('python3 -c ' . escapeshellarg($code)
            . ' 2>/dev/null');
        self::assertIsString($out);
        $aliases = json_decode(trim($out), true);
        self::assertIsArray($aliases);
        $expected = [];
        foreach (AliasRedirects::PAIRS as $key => $pair) {
            $expected[] = [$key, $pair[0], $pair[1]];
        }
        self::assertCount(9, $expected);
        self::assertSame($expected, $aliases,
            'probe ALIASES mirror drifted from AliasRedirects::PAIRS');
    }

    public function testProbeListShowsEveryScenario(): void
    {
        $probe = dirname(__DIR__) . '/live/phase3-live-probe.py';
        $out = (string) shell_exec('python3 ' . escapeshellarg($probe)
            . ' --list 2>/dev/null');
        foreach ($this->scenarioMeta() as $row) {
            self::assertStringContainsString(
                'scenario:' . $row['name'], $out);
        }
        self::assertSame(12, substr_count($out, 'scenario:'));
    }
}
