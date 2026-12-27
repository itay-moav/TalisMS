<?php

declare(strict_types=1);

namespace Talis\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs bin/check-coverage.php, the script that fails the build under 100% coverage.
 */
final class CheckCoverageTest extends TestCase
{
    private string $file = '';

    #[\Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/talis-clover-' . bin2hex(random_bytes(6)) . '.xml';
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function reports(): array
    {
        $metrics = static fn (int $all, int $covered): string =>
            "<coverage><project><metrics statements=\"{$all}\" coveredstatements=\"{$covered}\"/></project></coverage>";

        return [
            'all lines covered' => [$metrics(200, 200), 0, 'Line coverage: 100%'],
            'one line missing' => [$metrics(200, 199), 1, 'Line coverage: 99.5%'],
            'nothing to cover' => [$metrics(0, 0), 0, 'Line coverage: 100%'],
            'no metrics' => ['<coverage><project/></coverage>', 1, 'No project metrics found'],
            'no project' => ['<coverage/>', 1, 'No project metrics found'],
            'not XML' => ['nope', 1, 'Could not parse clover file'],
        ];
    }

    #[DataProvider('reports')]
    public function testExitCodeFollowsTheReport(string $xml, int $exitCode, string $text): void
    {
        file_put_contents($this->file, $xml);

        [$exit, $output] = $this->runScript([$this->file, '100']);

        self::assertSame($exitCode, $exit, $output);
        self::assertStringContainsString($text, $output);
    }

    public function testMissingFileFails(): void
    {
        [$exit, $output] = $this->runScript([$this->file, '100']);

        self::assertSame(1, $exit);
        self::assertStringContainsString('Could not read clover file', $output);
    }

    public function testMissingArgumentsFail(): void
    {
        [$exit, $output] = $this->runScript([]);

        self::assertSame(1, $exit);
        self::assertStringContainsString('Usage:', $output);
    }

    /**
     * @param list<string> $args
     *
     * @return array{int, string} exit code, stdout and stderr together
     */
    private function runScript(array $args): array
    {
        $command = [PHP_BINARY, __DIR__ . '/../../bin/check-coverage.php', ...$args];
        exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1', $lines, $exit);
        return [$exit, implode("\n", $lines)];
    }
}
