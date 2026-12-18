<?php
declare(strict_types=1);

// Phase-2 integration regression: live WP fataled on the panel page
// because WpdbPriceBatchStore (and WpdbOptionsDb) shared a file with
// their interface, so the PSR-4 autoloader in jaamstore-core.php
// could not find them. Unit tests passed (test bootstrap loads files
// directly), so the invariant is locked here: every production PHP
// file under core src/ and theme inc/ declares exactly one
// class/interface/trait/enum whose name equals the file basename.

use PHPUnit\Framework\TestCase;

final class Phase2AutoloadTest extends TestCase
{
    public function testOneClassPerFileMatchingBasename(): void
    {
        $root = dirname(__DIR__, 2);
        $dirs = [
            $root . '/wp-content/plugins/jaamstore-core/src',
            $root . '/wp-content/themes/jaamstore/inc',
        ];
        $checked = 0;
        foreach ($dirs as $dir) {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir)
            );
            foreach ($it as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $src = (string) file_get_contents($file->getPathname());
                preg_match_all(
                    '/^(?:final |abstract )?(?:class|interface|trait|enum) (\w+)/m',
                    $src,
                    $m
                );
                if ($m[1] === []) {
                    // Named data-file exception: icon path data, no type.
                    $this->assertSame('icons-data.php', $file->getFilename());
                    continue;
                }
                $this->assertCount(
                    1,
                    $m[1],
                    $file->getPathname() . ' must declare exactly one type'
                );
                $this->assertSame(
                    $file->getBasename('.php'),
                    $m[1][0],
                    $file->getPathname() . ' type name must match basename (PSR-4)'
                );
                $checked++;
            }
        }
        $this->assertGreaterThanOrEqual(50, $checked);
    }
}
