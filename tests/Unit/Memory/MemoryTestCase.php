<?php

declare(strict_types=1);

namespace Talis\Tests\Unit\Memory;

use Talis\commons\NullLogger;
use Talis\TalisMain;
use Talis\Tests\Unit\Doors\DoorTestCase;

/**
 * Setup for the memory tests. The logger keeps nothing, and the garbage
 * collector is off, so a reference cycle shows up as a leak.
 */
abstract class MemoryTestCase extends DoorTestCase
{
    protected const int MB = 1048576;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        TalisMain::setLogger(new NullLogger());
        gc_collect_cycles();
        gc_disable();
    }

    #[\Override]
    protected function tearDown(): void
    {
        TalisMain::$registeredInitFunc = null;
        gc_enable();
        parent::tearDown();
    }

    /**
     * Runs $work and returns how many bytes the memory rose above the start, at the worst moment.
     *
     * @param \Closure(): void $work
     */
    protected static function peakOf(\Closure $work): int
    {
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $work();
        return memory_get_peak_usage() - $before;
    }
}
