<?php

declare(strict_types=1);

namespace Talis\Tests\Unit\Doors;

use PHPUnit\Framework\Attributes\DataProvider;
use Talis\Doors\HTTP;
use Talis\Message\Renderers\HTTP as HTTPRenderer;
use Talis\Message\Response;
use Talis\Message\ResponseType;
use Talis\Tests\Fixtures\Doors\RecordingHTTP;

final class HTTPTest extends DoorTestCase
{
    private function door(bool $showExceptions = false): RecordingHTTP
    {
        return new RecordingHTTP($this->emitter, $showExceptions);
    }

    public function testDefaultEmitterIsHttpRenderer(): void
    {
        $door = new HTTP();

        self::assertInstanceOf(HTTPRenderer::class, (new \ReflectionProperty(HTTP::class, 'emitter'))->getValue($door));
        self::assertFalse((new \ReflectionProperty(HTTP::class, 'showExceptions'))->getValue($door));
    }

    public function testGogogoUsesInjectedEmitter(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/echo';

        $Response = $this->door()->gogogo('');

        self::assertSame($Response, $this->emittedOnce());
        self::assertSame(200, self::code($Response));
    }

    public function testRootUriIsStripped(): void
    {
        $_SERVER['REQUEST_URI'] = '/api/x/y/z/id/5';
        $door = $this->door();

        $door->gogogo('/api');

        self::assertSame(['', 'x', 'y', 'z', 'id', '5'], $door->seenParts);
        self::assertSame('/x/y/z/id/5', $door->seenUri);
    }

    public function testRootUriNotAPrefixLeavesUri(): void
    {
        $_SERVER['REQUEST_URI'] = '/other/x/y/z';
        $door = $this->door();

        $door->gogogo('/api');

        self::assertSame(['', 'other', 'x', 'y', 'z'], $door->seenParts);
        self::assertSame('/other/x/y/z', $door->seenUri);
    }

    public function testUriOutsideRootIs404(): void
    {
        // left as is, so it does not match a route; no crash, no 500
        $_SERVER['REQUEST_URI'] = '/other/fix/ping/echo';

        $Response = $this->door()->gogogo('/api');

        self::assertSame(404, self::code($Response));
        self::assertSame(ResponseType::Error, $Response->getResponseType());
    }

    public function testRootUriMustEndAtASegmentBoundary(): void
    {
        $_SERVER['REQUEST_URI'] = '/apiary/x/y';
        $door = $this->door();

        $door->gogogo('/api');

        self::assertSame(['', 'apiary', 'x', 'y'], $door->seenParts);
        self::assertSame('/apiary/x/y', $door->seenUri);
    }

    public function testRootUriLookalikeIs404(): void
    {
        // a plain prefix strip would leave 'ary/fix/ping/echo' and route to fix/ping/echo
        $_SERVER['REQUEST_URI'] = '/apiary/fix/ping/echo';

        $Response = $this->door()->gogogo('/api');

        self::assertSame(404, self::code($Response));
    }

    public function testRootUriAloneIsStripped(): void
    {
        $_SERVER['REQUEST_URI'] = '/api';
        $door = $this->door();

        $Response = $door->gogogo('/api');

        self::assertSame('', $door->seenUri);
        self::assertSame(404, self::code($Response));
    }

    public function testRootUriFollowedByQueryStringIsStripped(): void
    {
        $_SERVER['REQUEST_URI'] = '/api?a=1';
        $door = $this->door();

        $door->gogogo('/api');

        self::assertSame('?a=1', $door->seenUri);
        self::assertSame([''], $door->seenParts);
    }

    public function testRootUriWithRouteStillRoutes(): void
    {
        $_SERVER['REQUEST_URI'] = '/api/fix/ping/echo';

        $Response = $this->door()->gogogo('/api');

        self::assertSame(200, self::code($Response));
    }

    public function testEmptyRootUriUsesWholeUri(): void
    {
        $_SERVER['REQUEST_URI'] = '/api/x/y/z';
        $door = $this->door();

        $door->gogogo('');

        self::assertSame('/api/x/y/z', $door->seenUri);
    }

    public function testUriOutsideRootIsLogged(): void
    {
        $_SERVER['REQUEST_URI'] = '/api01/fix/ping/echo?a=1';

        $Response = $this->door()->gogogo('/api');

        self::assertSame(404, self::code($Response));
        self::assertSame(
            ['Request URI [/api01/fix/ping/echo?a=1] is outside the root URI [/api]'],
            $this->logged('info'),
        );
        self::assertSame([], $this->logged('warning'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function rootsWithTrailingSlash(): array
    {
        return [
            'one slash' => ['/api/', '/api/fix/ping/echo'],
            'more slashes' => ['/api//', '/api/fix/ping/echo'],
            'only a slash' => ['/', '/fix/ping/echo'],
        ];
    }

    #[DataProvider('rootsWithTrailingSlash')]
    public function testRootUriTrailingSlashIsIgnored(string $root, string $uri): void
    {
        $_SERVER['REQUEST_URI'] = $uri;
        $door = $this->door();

        $Response = $door->gogogo($root);

        self::assertSame(200, self::code($Response));
        self::assertSame('/fix/ping/echo', $door->seenUri);
        self::assertSame([], $this->logged('info'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function rootsThatMatchOrAreEmpty(): array
    {
        return [
            'root and route' => ['/api', '/api/fix/ping/echo'],
            'root alone' => ['/api', '/api'],
            'root and query string' => ['/api', '/api?a=1'],
            'no root' => ['', '/fix/ping/echo'],
        ];
    }

    #[DataProvider('rootsThatMatchOrAreEmpty')]
    public function testNoLogLineWhenRootMatchesOrIsEmpty(string $root, string $uri): void
    {
        $_SERVER['REQUEST_URI'] = $uri;

        $this->door()->gogogo($root);

        self::assertSame([], $this->logged('info'));
    }

    public function testRootUriOnlyAtStart(): void
    {
        $_SERVER['REQUEST_URI'] = '/x/api/y/z';
        $door = $this->door();

        $door->gogogo('/api');

        self::assertSame(['', 'x', 'api', 'y', 'z'], $door->seenParts);
        self::assertSame('/x/api/y/z', $door->seenUri);
    }

    public function testQueryStringRemovedFromPartsKeptInFullUri(): void
    {
        $_SERVER['REQUEST_URI'] = '/x/y/z?a=1';
        $door = $this->door();

        $door->gogogo('');

        self::assertSame(['', 'x', 'y', 'z'], $door->seenParts);
        self::assertSame('/x/y/z?a=1', $door->seenUri);
    }

    public function testMissingRequestUriDefaultsToSlash(): void
    {
        unset($_SERVER['REQUEST_URI']);
        $door = $this->door();

        $door->gogogo('');

        self::assertSame([''], $door->seenParts);
        self::assertSame('/', $door->seenUri);
    }

    public function testNonStringServerValueUsesDefault(): void
    {
        $_SERVER['REQUEST_URI'] = 5;
        $door = $this->door();

        $door->gogogo('');

        self::assertSame([''], $door->seenParts);
    }

    public function testJsonBodyReachesRequest(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/echo';
        $door = $this->door();
        $door->input = '{"params":{"a":1}}';

        $Response = $door->gogogo('');

        $body = self::payloadBody($Response);
        self::assertInstanceOf(\stdClass::class, $body);
        self::assertInstanceOf(\stdClass::class, $body->params);
        self::assertSame(1, $body->params->a);
    }

    public function testEmptyBodyIsNull(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/echo';
        $door = $this->door();

        $door->gogogo('');

        self::assertSame(1, $door->dispatchCalls);
        self::assertNull($door->seenBody);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function urlencodedContentTypes(): array
    {
        return [
            'plain' => ['application/x-www-form-urlencoded'],
            'with charset' => ['application/x-www-form-urlencoded; charset=UTF-8'],
            'upper case' => ['Application/X-WWW-Form-Urlencoded'],
        ];
    }

    #[DataProvider('urlencodedContentTypes')]
    public function testUrlencodedFormBodyStaysNull(string $contentType): void
    {
        $door = $this->doorWithBody($contentType, 'a=1&b=2');

        $Response = $door->gogogo('');

        self::assertSame(200, self::code($Response));
        self::assertNull($door->seenBody);
        self::assertSame(1, $door->readInputCalls);
        $this->assertOnlyDebugLogged();
    }

    public function testMultipartFormBodyIsNotRead(): void
    {
        $door = $this->doorWithBody('Multipart/form-data; boundary=x', '{"a":1}');

        $Response = $door->gogogo('');

        self::assertSame(200, self::code($Response));
        self::assertNull($door->seenBody);
        self::assertSame(0, $door->readInputCalls);
        $this->assertOnlyDebugLogged();
    }

    #[DataProvider('urlencodedContentTypes')]
    public function testJsonObjectWithUrlencodedContentTypeIsDecoded(string $contentType): void
    {
        $door = $this->doorWithBody($contentType, " \n" . '{"params":{"a":1}}');

        $Response = $door->gogogo('');

        self::assertSame(200, self::code($Response));
        self::assertEquals((object) ['params' => (object) ['a' => 1]], $door->seenBody);
        self::assertSame(1, $door->readInputCalls);
        self::assertSame(
            ['JSON body sent with a form content type; the client should send application/json'],
            $this->logged('info'),
        );
        self::assertSame([], $this->logged('warning'));
    }

    public function testBrokenJsonWithUrlencodedContentTypeIsNull(): void
    {
        $door = $this->doorWithBody('application/x-www-form-urlencoded', '{a=1');

        $Response = $door->gogogo('');

        self::assertSame(200, self::code($Response));
        self::assertNull($door->seenBody);
        $this->assertOnlyDebugLogged();
    }

    public function testJsonArrayWithUrlencodedContentTypeIsNull(): void
    {
        $door = $this->doorWithBody('application/x-www-form-urlencoded', '[1]');

        $Response = $door->gogogo('');

        self::assertSame(200, self::code($Response));
        self::assertNull($door->seenBody);
        $this->assertOnlyDebugLogged();
    }

    private function doorWithBody(string $contentType, string $input): RecordingHTTP
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/echo';
        $_SERVER['CONTENT_TYPE'] = $contentType;
        $door = $this->door();
        $door->input = $input;
        return $door;
    }

    private function assertOnlyDebugLogged(): void
    {
        self::assertSame(['debug'], array_values(array_unique(array_column($this->logger->calls, 'level'))));
    }

    public function testJsonContentTypeStillDecoded(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/echo';
        $_SERVER['CONTENT_TYPE'] = 'application/json';
        $door = $this->door();
        $door->input = '{"a":2}';

        $door->gogogo('');

        self::assertInstanceOf(\stdClass::class, $door->seenBody);
        self::assertSame(2, $door->seenBody->a);
    }

    public function testInvalidJsonReturns400(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/echo';
        $door = $this->door();
        $door->input = '{n:1}';

        $Response = $door->gogogo('');

        self::assertSame(400, self::code($Response));
        self::assertSame(ResponseType::Error, $Response->getResponseType());
        self::assertStringStartsWith('Invalid JSON body', $Response->getMessage());
        self::assertSame($Response, $this->emittedOnce());
        self::assertSame(0, $door->dispatchCalls);
    }

    public function testBrokenJsonLogsOneWarningWithTheText(): void
    {
        $door = $this->doorWithBody('application/json', '{n:1}');

        $Response = $door->gogogo('');

        self::assertSame(
            [['level' => 'warning', 'inp' => $Response->getMessage(), 'full_stack' => false]],
            $this->problems(),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonJsonBodies(): array
    {
        return [
            'form data without form type' => ['a=1&b=2'],
            'json array' => ['[1]'],
            'json string' => ['"x"'],
        ];
    }

    #[DataProvider('nonJsonBodies')]
    public function testNonJsonBodyIs400(string $input): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/echo';
        $_SERVER['CONTENT_TYPE'] = 'text/plain';
        $door = $this->door();
        $door->input = $input;

        $Response = $door->gogogo('');

        self::assertSame(400, self::code($Response));
        self::assertSame(0, $door->dispatchCalls);
    }

    public function testExceptionHiddenByDefault(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/boom';

        $Response = $this->door()->gogogo('');

        self::assertSame(500, self::code($Response));
        self::assertSame('An error has occurred.', $Response->getMessage());
        $payload = $Response->getPayload();
        self::assertInstanceOf(\stdClass::class, $payload);
        self::assertFalse(property_exists($payload, 'TalisErrorStack'));
        self::assertSame($Response, $this->emittedOnce());
    }

    public function testShowExceptionsAddsStack(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/boom';

        $Response = $this->door(showExceptions: true)->gogogo('');

        self::assertSame(500, self::code($Response));
        self::assertStringContainsString('boom from fixture', $Response->getMessage());
        $payload = $Response->getPayload();
        self::assertInstanceOf(\stdClass::class, $payload);
        $stack = $payload->TalisErrorStack;
        self::assertIsArray($stack);
        self::assertTrue(array_is_list($stack));
        self::assertNotSame([], $stack);
        self::assertContainsOnlyString($stack);
    }

    public function testShowExceptionsScrubsInvalidUtf8(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/badutf8';

        $Response = $this->door(showExceptions: true)->gogogo('');

        self::assertSame(500, self::code($Response));
        self::assertJson((string) $Response);
    }

    public function testInvalidUtf8InGetParamIs400(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/needsuint?id=%FF';
        $_GET = ['id' => "\xFF"];

        [$Response, $headers, $output] = $this->sendForReal();

        self::assertSame(400, self::code($Response));
        self::assertSame(ResponseType::Dependency, $Response->getResponseType());
        self::assertSame('HTTP/1.1 400 Bad Request', $headers[0] ?? null);
        self::assertJson($output);
        self::assertSame([], $this->logged('fatal'));
    }

    public function testInvalidUtf8InErrorLinkMessageKeepsItsCode(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/badutf8error';

        [$Response, $headers, $output] = $this->sendForReal();

        self::assertSame(400, self::code($Response));
        self::assertSame('HTTP/1.1 400 Bad Request', $headers[0] ?? null);
        self::assertJson($output);
        self::assertSame([], $this->logged('fatal'));
    }

    public function testInvalidUtf8InPayloadIsStillA500AndNothingIsSentBeforeIt(): void
    {
        $_SERVER['REQUEST_URI'] = '/fix/ping/badutf8payload';

        [$Response, $headers, $output] = $this->sendForReal();

        self::assertSame(500, self::code($Response));
        self::assertSame(
            ['HTTP/1.1 500 Server Error', 'Content-Type: application/json; charset=utf-8'],
            $headers,
        );
        self::assertJson($output);
        self::assertCount(1, $this->logged('fatal'));
    }

    /**
     * Runs the door with the real HTTP renderer, which is where a bad byte makes the JSON encode fail.
     *
     * @return array{Response, list<string>, string} the Response, the headers and the output
     */
    private function sendForReal(): array
    {
        $headers = [];
        $renderer = new HTTPRenderer(static function (string $header) use (&$headers): void {
            $headers[] = $header;
        });
        ob_start();
        $Response = (new RecordingHTTP($renderer))->gogogo('');
        $output = (string) ob_get_clean();
        /** @var list<string> $headers */
        return [$Response, $headers, $output];
    }

    public function testReadInputReadsPhpInput(): void
    {
        $method = new \ReflectionMethod(HTTP::class, 'readInput');

        self::assertSame('', $method->invoke(new HTTP($this->emitter)));
    }

    public function testDebugLogsRequestStartAndRootUri(): void
    {
        $_SERVER['REQUEST_URI'] = '/api/fix/ping/echo';

        $this->door()->gogogo('/api');

        $debug = $this->logged('debug');
        self::assertContains('Request log starts here', $debug);
        self::assertContains('Root URI [/api]', $debug);
    }
}
