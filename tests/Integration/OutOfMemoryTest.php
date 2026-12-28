<?php

declare(strict_types=1);

namespace Talis\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Talis\Tests\Integration\Support\DemoServer;

/**
 * What really happens when a request needs more than memory_limit. PHP
 * can not catch this, so it runs in other processes. The library has no body
 * size limit: the web server or the producer must set one. These tests check
 * that only the bad request is lost.
 */
final class OutOfMemoryTest extends TestCase
{
    private string $varDir = '';

    private ?DemoServer $server = null;

    #[\Override]
    protected function tearDown(): void
    {
        $this->server?->stop();
        if ($this->varDir !== '') {
            self::removeTree($this->varDir);
        }
    }

    /**
     * 4 MB of JSON that needs about 250 MB once decoded.
     */
    private static function jsonBomb(string $start): string
    {
        return $start . '"a":[' . str_repeat('[0],', 1_048_576) . '0]}';
    }

    /**
     * @return iterable<string, array{non-empty-string}>
     */
    public static function methods(): iterable
    {
        yield 'POST' => ['POST'];
        yield 'PUT' => ['PUT'];
    }

    /**
     * @param non-empty-string $method
     */
    #[DataProvider('methods')]
    public function testJsonBombOverHttpOnlyLosesThatRequest(string $method): void
    {
        $this->server = new DemoServer(['-d', 'memory_limit=64M', '-d', 'display_errors=0', '-d', 'log_errors=0']);
        $this->varDir = $this->server->varDir();
        $this->server->start();
        $url = $this->server->baseUrl() . '/api/demo/user';

        $bomb = $this->send($method, $url, self::jsonBomb('{'));
        self::assertSame(['status' => 500, 'raw' => ''], $bomb);

        $next = $this->send('POST', $url, '{"params":{"name":"Ann","email":"ann@example.com"}}');
        self::assertSame(201, $next['status']);
    }

    /**
     * The worker dies, but the bomb is already claimed. A restart skips it, so there is no crash loop.
     */
    public function testJsonBombInTheSpoolDoesNotCrashTheNextRun(): void
    {
        $this->varDir = sys_get_temp_dir() . '/talis-integration-oom-' . bin2hex(random_bytes(6));
        $spool = "{$this->varDir}/spool";
        mkdir("{$spool}/incoming", 0775, true);
        file_put_contents("{$spool}/incoming/1-bomb.json", self::jsonBomb('{"url":"/demo/user/read",'));
        file_put_contents("{$spool}/incoming/2-good.json", '{"url":"/demo/user/read"}');

        self::assertSame(255, $this->runWorker());
        self::assertFileExists("{$spool}/processing/1-bomb.json");
        self::assertFileExists("{$spool}/incoming/2-good.json");

        self::assertSame(0, $this->runWorker());
        self::assertFileExists("{$spool}/processing/1-bomb.json");
        self::assertFileExists("{$spool}/done/2-good.json");
    }

    private function runWorker(): int
    {
        $root = dirname(__DIR__, 2);
        putenv("TALIS_DEMO_VAR={$this->varDir}");
        $process = proc_open(
            [PHP_BINARY, '-d', 'memory_limit=64M', "{$root}/demo/doors/daemon/worker.php", '--once'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            $root,
        );
        putenv('TALIS_DEMO_VAR');
        if ($process === false) {
            throw new \RuntimeException('Could not start the worker');
        }
        return proc_close($process);
    }

    /**
     * @param non-empty-string $method
     * @return array{status: int, raw: string}
     */
    private function send(string $method, string $url, string $body): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new \RuntimeException("Could not init curl for [{$url}]");
        }
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Expect:']);
        $raw = curl_exec($ch);
        self::assertIsString($raw, curl_error($ch));

        return ['status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'raw' => $raw];
    }

    private static function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $name) {
            $child = "{$path}/{$name}";
            if (is_dir($child)) {
                self::removeTree($child);
            } else {
                unlink($child);
            }
        }
        rmdir($path);
    }
}
