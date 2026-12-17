<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * G0 tool-lock smoke test: proves the locked PHPUnit runner executes on the
 * pinned PHP (README §8). Real unit/integration suites land with JS-P0-T49.
 */
final class ToolingSmokeTest extends TestCase
{
    public function testPhpVersionIsThePinnedOne(): void
    {
        self::assertSame('8.4.23', PHP_VERSION);
    }
}
