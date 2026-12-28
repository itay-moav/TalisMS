<?php

declare(strict_types=1);

namespace Talis\Tests\Unit\Memory;

use PHPUnit\Framework\Attributes\DataProvider;
use Talis\Doors\Cli;
use Talis\Doors\CliEmbedded;
use Talis\Doors\Daemon;
use Talis\Message\Renderers\HTTP as HttpRenderer;
use Talis\Message\Request;
use Talis\Message\Response;
use Talis\Router\DefaultRouter;
use Talis\TalisMain;
use Talis\Tests\Fixtures\Doors\RecordingHTTP;
use Talis\Tests\Fixtures\Doors\RecordingRest;
use Talis\Tests\Support\NullEmitter;

/**
 * Requests made to blow up memory, the stack or the parser. Each one must
 * end as a normal response, and use memory in proportion to its size.
 */
final class HostileInputTest extends MemoryTestCase
{
    private function daemon(string $raw): Response
    {
        return (new Daemon(new NullEmitter()))->gogogo($raw);
    }

    private function http(string $uri, string $body = '', string $contentType = 'application/json'): Response
    {
        $_SERVER['REQUEST_URI'] = $uri;
        $_SERVER['CONTENT_TYPE'] = $contentType;
        $door = new RecordingHTTP(new NullEmitter());
        $door->input = $body;
        return $door->gogogo('');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nestingBombs(): iterable
    {
        $depth = 200_000;
        yield 'closed arrays' => ['{"a":' . str_repeat('[', $depth) . str_repeat(']', $depth) . '}'];
        yield 'arrays never closed' => ['{"a":' . str_repeat('[', $depth)];
        yield 'objects' => [str_repeat('{"a":', $depth) . '1' . str_repeat('}', $depth)];
        yield 'arrays and objects in turn' => ['{"a":' . str_repeat('[{"a":', $depth) . '1' . str_repeat('}]', $depth) . '}'];
    }

    #[DataProvider('nestingBombs')]
    public function testNestingBombIsACheap400(string $bomb): void
    {
        $codes = [];
        $peak = self::peakOf(function () use ($bomb, &$codes): void {
            $codes[] = self::code($this->daemon($bomb));
            $codes[] = self::code($this->http('/fix/ping/read', $bomb));
            $codes[] = (new Cli(new NullEmitter()))->gogogo('/fix/ping/read', $bomb);
        });

        self::assertSame([400, 400, Cli::EXIT_ERROR], $codes);
        self::assertLessThan(self::MB, $peak);
    }

    /**
     * With the form content type, a body that is not JSON is left to $_POST.
     */
    public function testNestingBombSentAsAFormIsIgnored(): void
    {
        $bomb = str_repeat('{"a":', 200_000) . '1' . str_repeat('}', 200_000);

        self::assertSame(200, self::code($this->http('/fix/ping/read', $bomb, 'application/x-www-form-urlencoded')));
    }

    /**
     * The deepest body that decodes is too deep to encode again once it is
     * inside a payload. That must be one clean 500, with no half response.
     */
    public function testBodyThatIsTooDeepToEchoBackIsOneClean500(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/echo';
        $_SERVER['CONTENT_TYPE'] = 'application/json';
        $headers = [];
        $door = new RecordingHTTP(new HttpRenderer(static function (string $header) use (&$headers): void {
            $headers[] = $header;
        }));
        $door->input = '{"a":' . str_repeat('[', 510) . str_repeat(']', 510) . '}';

        ob_start();
        $Response = $door->gogogo('');
        $output = (string) ob_get_clean();

        self::assertInstanceOf(\stdClass::class, $door->seenBody);
        self::assertSame(500, self::code($Response));
        self::assertSame(['HTTP/1.1 500 Server Error', 'Content-Type: application/json; charset=utf-8'], $headers);
        self::assertSame(
            ['status' => '500 Server Error', 'type' => 'error', 'message' => 'An error has occurred.', 'payload' => []],
            json_decode($output, true),
        );
    }

    public function testBodyThatHoldsItselfIsA500(): void
    {
        $body = new \stdClass();
        $body->self = $body;

        ob_start();
        $Response = (new CliEmbedded())->gogogo('/fix/ping/echo', $body);
        $output = (string) ob_get_clean();
        unset($body->self);

        self::assertSame(500, self::code($Response));
        self::assertSame(1, substr_count($output, 'FIN with'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function floodedUrls(): iterable
    {
        yield 'slashes' => ['/fix/ping/read' . str_repeat('/', 262_144) . 'x', 200];
        yield 'one key many times' => ['/fix/ping/read' . str_repeat('/a', 131_072), 200];
        yield 'slashes on an unknown route' => [str_repeat('/', 262_144) . 'x', 404];
        yield 'question marks' => ['/fix/ping/read' . str_repeat('?', 262_144), 200];
        yield 'only slashes' => [str_repeat('/', 262_144), 404];
        yield 'huge route segment' => ['/fix/ping/' . str_repeat('a', 262_144), 404];
        yield 'dot dot flood' => [str_repeat('/..', 87_381), 404];
    }

    #[DataProvider('floodedUrls')]
    public function testFloodedUrlUsesLittleMemory(string $url, int $code): void
    {
        $codes = [];
        $peak = self::peakOf(function () use ($url, &$codes): void {
            $codes[] = self::code($this->http($url));
        });

        self::assertSame([$code], $codes);
        // Splitting costs 16 bytes per slash (4 MB), and the array may double while it grows.
        self::assertLessThan(16 * self::MB, $peak);
    }

    /**
     * A huge bad value may be echoed once, but never many times over.
     */
    public function testErrorMessageDoesNotMultiplyTheInput(): void
    {
        $size = 262_144;
        $url = str_repeat('x', $size);

        foreach (["/no/such/{$url}", "/fix/ping/needsuint/id/{$url}"] as $uri) {
            self::assertLessThan($size + 200, strlen($this->http($uri)->getMessage()));
        }
        // Broken JSON is not echoed at all.
        self::assertLessThan(200, strlen($this->daemon($url)->getMessage()));
    }

    public function testMillionDigitsAreStillAUInt(): void
    {
        self::assertSame(200, self::code($this->http('/fix/ping/needsuint/id/' . str_repeat('9', 1_000_000))));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function oddMessages(): iterable
    {
        $ok = '{"url":"/fix/ping/echo"}';
        yield 'byte order mark' => ["\xEF\xBB\xBF{$ok}", 400];
        yield 'utf-16' => [mb_convert_encoding($ok, 'UTF-16LE', 'UTF-8'), 400];
        yield 'gzip bytes' => ["\x1f\x8b\x08\x00\x00\x00\x00\x00", 400];
        yield 'nul bytes only' => [str_repeat("\0", 1000), 400];
        yield 'two messages in one file' => ["{$ok}\n{$ok}", 400];
        yield 'nul at the start of a key' => ['{"url":"/fix/ping/echo","\u0000*\u0000body":1}', 400];
        yield 'half of a surrogate pair' => ['{"url":"/fix/ping/echo","a":"\ud800"}', 400];
        yield 'overlong utf-8 slash' => ["{\"url\":\"/fix/ping/echo\",\"a\":\"\xC0\xAF\"}", 400];
        yield 'number too big for a float' => ['{"url":"/fix/ping/read","n":1e999}', 200];
        yield 'number too big for an int' => ['{"url":"/fix/ping/echo","n":99999999999999999999}', 200];
        yield 'empty key' => ['{"url":"/fix/ping/echo","":1}', 200];
        yield 'last url wins' => ['{"url":"/no/such/route","url":"/fix/ping/echo"}', 200];
        yield 'escaped url key' => ['{"\u0075rl":"/fix/ping/echo"}', 200];
        yield 'names of php internals' => ['{"url":"/fix/ping/echo","params":{"this":1,"__construct":2,"__destruct":3}}', 200];
        yield 'nul in a route segment' => ['{"url":"/fix/ping/echo\u0000"}', 404];
        yield 'nul in a param' => ['{"url":"/fix/ping/echo/\u0000/\u0000"}', 200];
        yield 'full width letters in the route' => ['{"url":"/fix/ping/\uff45cho"}', 404];
        yield 'stream wrapper as route' => ['{"url":"/php:/filter/resource=x"}', 404];
        yield 'namespace separator in the route' => ['{"url":"/Talis/Chain/\\\\DoneSuccessful"}', 404];
    }

    #[DataProvider('oddMessages')]
    public function testOddMessageGetsANormalAnswer(string $raw, int $code): void
    {
        self::assertSame($code, self::code($this->daemon($raw)));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function oddUris(): iterable
    {
        yield 'empty' => ['', 404];
        yield 'asterisk form' => ['*', 404];
        yield 'absolute form' => ['http://evil.example/fix/ping/read', 404];
        yield 'double slash at the start' => ['//fix/ping/read', 404];
        yield 'double slash inside' => ['/fix//ping/read', 404];
        yield 'encoded nul' => ['/fix/ping/read%00', 404];
        yield 'encoded slash' => ['/fix/ping%2Fread', 404];
        yield 'fragment' => ['/fix/ping/read#x', 404];
        yield 'line break' => ["/fix/ping/read\r\nX-Evil: 1", 404];
        yield 'semicolon params' => ['/fix/ping/read;id=1', 404];
        yield 'dot dot after the route is only a param' => ['/fix/ping/read/../../etc/passwd', 200];
        yield 'url inside the query' => ['/fix/ping/read?next=/a/b/c?d=/e', 200];
    }

    #[DataProvider('oddUris')]
    public function testOddUriGetsANormalAnswer(string $uri, int $code): void
    {
        self::assertSame($code, self::code($this->http($uri)));
    }

    /**
     * The method becomes a file name, so a made-up one must not get into the path.
     */
    public function testMadeUpHttpMethodsAreRead(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping';
        $_SERVER['CONTENT_TYPE'] = '';
        foreach (['../boom', "GET\0", '', 'BOOM', str_repeat('A', 100_000)] as $method) {
            $_SERVER['REQUEST_METHOD'] = $method;
            $door = new RecordingRest(new NullEmitter());

            self::assertSame(200, self::code($door->gogogo('')));
            self::assertSame(['', 'fix', 'ping', 'read'], $door->seenParts);
        }
    }

    public function testArrayBombInTheQueryStringIsA400(): void
    {
        parse_str('id' . str_repeat('[]', 60) . '=1', $_GET);

        self::assertSame(400, self::code($this->http('/fix/ping/needsuint')));
    }

    public function testParamKeysAtTheIntLimitsStayApart(): void
    {
        $router = new DefaultRouter(explode('/', '/a/b/c/9223372036854775807/max/9223372036854775808/over/08/padded/8/plain'), []);
        $Request = new Request('/x', $router->generateQuery());

        self::assertSame('max', $Request->getParamOrFail('9223372036854775807'));
        self::assertSame('over', $Request->getParamOrFail('9223372036854775808'));
        self::assertSame('padded', $Request->getParamOrFail('08'));
        self::assertSame('plain', $Request->getParamOrFail('8'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function serializeBombs(): iterable
    {
        yield 'array that claims two billion items' => ['a:2000000000:{}'];
        yield 'object that claims two billion properties' => ['O:8:"stdClass":2000000000:{}'];
        yield 'string that claims two billion bytes' => ['s:2000000000:"a";'];
        yield 'nested 50,000 deep' => [str_repeat('a:1:{i:0;', 50_000) . 'N;' . str_repeat('}', 50_000)];
    }

    #[DataProvider('serializeBombs')]
    public function testSerializeBombIsRejectedCheaply(string $bomb): void
    {
        $good = ['headers' => [], 'fullUri' => '/x', 'body' => serialize(new \stdClass()), 'getParams' => serialize([])];

        foreach (['body', 'getParams'] as $field) {
            $message = '';
            $peak = self::peakOf(static function () use ($good, $field, $bomb, &$message): void {
                $Request = (new \ReflectionClass(Request::class))->newInstanceWithoutConstructor();
                try {
                    @$Request->__unserialize([$field => $bomb] + $good); // unserialize() also warns
                } catch (\UnexpectedValueException $e) {
                    $message = $e->getMessage();
                }
            });

            self::assertSame("Bad serialized Request data: {$field}", $message);
            self::assertLessThan(4 * self::MB, $peak);
        }
    }

    /**
     * On a case-insensitive disk both URLs reach one file. On other disks a
     * hard link gives the same: one file, two paths. Loading it twice is a
     * fatal error that would kill a worker.
     */
    public function testSameFileUnderAnotherPathIsNotLoadedTwice(): void
    {
        $app = sys_get_temp_dir() . '/talis-case-' . bin2hex(random_bytes(6));
        $lower = "{$app}/api/casing/one/read.php";
        $upper = "{$app}/api/CASING/one/read.php";
        mkdir(dirname($lower), 0775, true);
        file_put_contents($lower, '<?php namespace Api; final class CasingOneRead extends \Talis\Chain\DoneSuccessful {}');
        $isLinked = !file_exists($upper);
        if ($isLinked) {
            mkdir(dirname($upper), 0775, true);
            link($lower, $upper);
        }
        TalisMain::$appPath = $app;

        try {
            self::assertSame(200, self::code($this->daemon('{"url":"/casing/one/read"}')));
            self::assertSame(200, self::code($this->daemon('{"url":"/CASING/one/read"}')));
        } finally {
            unlink($lower);
            rmdir(dirname($lower));
            rmdir(dirname($lower, 2));
            if ($isLinked) {
                unlink($upper);
                rmdir(dirname($upper));
                rmdir(dirname($upper, 2));
            }
            rmdir("{$app}/api");
            rmdir($app);
        }
    }
}
