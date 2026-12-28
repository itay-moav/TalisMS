<?php

declare(strict_types=1);

namespace Talis\Tests\Unit\Memory;

use PHPUnit\Framework\Attributes\DataProvider;
use Talis\Chain\aChainLink;
use Talis\Doors\CliEmbedded;
use Talis\Doors\Daemon;
use Talis\Message\Request;
use Talis\Message\Response;
use Talis\TalisMain;
use Talis\Tests\Fixtures\Chain\BailingLink;
use Talis\Tests\Fixtures\Chain\ProbeLink;
use Talis\Tests\Support\NullEmitter;

/**
 * A worker handles messages for days in one process, so nothing of a
 * finished message may stay in memory.
 */
final class LeakTest extends MemoryTestCase
{
    /**
     * %d is a new number each time, so a cache keyed on client input also shows up.
     *
     * @return iterable<string, array{string}>
     */
    public static function messages(): iterable
    {
        yield 'success' => ['{"url":"/fix/ping/echo/k%d/v","params":{"a":[1,{"b":%1$d}]}}'];
        yield 'random unknown routes' => ['{"url":"/no%d/such/route%1$d"}'];
        yield 'random invalid routes' => ['{"url":"/../%d/x"}'];
        yield 'exception in a link' => ['{"url":"/fix/ping/boom","n":%d}'];
        yield 'missing param' => ['{"url":"/fix/ping/missingparam","n":%d}'];
        yield 'failed dependency' => ['{"url":"/fix/ping/needsuint/id/x%d"}'];
        yield 'passed dependency' => ['{"url":"/fix/ping/needsuint/id/%d"}'];
        yield 'last link without a status' => ['{"url":"/fix/ping/nostatus","n":%d}'];
        yield 'render that throws' => ['{"url":"/fix/ping/inf","n":%d}'];
        yield 'broken json' => ['{"n":%d'];
        yield 'no url' => ['{"n":%d}'];
    }

    #[DataProvider('messages')]
    public function testDaemonMemoryStaysFlat(string $template): void
    {
        $door = new Daemon(new NullEmitter());
        $run = static function (int $from, int $to) use ($door, $template): void {
            for ($i = $from; $i < $to; $i++) {
                $door->gogogo(sprintf($template, $i));
            }
        };

        $run(100_000, 100_100); // classes and caches load here
        $before = memory_get_usage();
        $run(200_000, 201_000);
        $growth = memory_get_usage() - $before;

        // One leaked object per message would be at least 40,000 bytes.
        self::assertLessThan(20_000, $growth);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function endings(): iterable
    {
        yield 'success' => ['/fix/ping/echo'];
        yield 'not found' => ['/no/such/route'];
        yield 'exception' => ['/fix/ping/boom'];
        yield 'failed dependency' => ['/fix/ping/needsbody'];
        yield 'render that throws' => ['/fix/ping/inf'];
    }

    #[DataProvider('endings')]
    public function testBodyIsFreedOnceTheCallerDropsTheResponse(string $url): void
    {
        $body = new \stdClass();
        $body->secret = 'only for this request';
        $ref = \WeakReference::create($body);

        $Response = (new CliEmbedded(new NullEmitter()))->gogogo($url, $body);
        unset($body, $Response);

        self::assertNull($ref->get());
    }

    public function testContextOfOneMessageIsFreedAndHiddenFromTheNext(): void
    {
        /** @var list<\WeakReference<\stdClass>> $refs */
        $refs = [];
        $seen = [];
        TalisMain::$registeredInitFunc = static function (Request $Request) use (&$refs, &$seen): void {
            $seen[] = TalisMain::$context->has('user');
            $user = new \stdClass();
            $refs[] = \WeakReference::create($user);
            TalisMain::$context->set('user', $user);
        };
        $door = new Daemon(new NullEmitter());

        $door->gogogo('{"url":"/fix/ping/read"}');
        $door->gogogo('{"url":"/fix/ping/read"}');

        self::assertSame([false, false], $seen);
        self::assertCount(2, $refs);
        self::assertNull($refs[0]->get());
    }

    /**
     * Even a request that finds no route drops the context of the one before it.
     */
    public function testNotFoundAlsoDropsTheOldContext(): void
    {
        $door = new Daemon(new NullEmitter());
        $door->gogogo('{"url":"/fix/ping/read"}');
        TalisMain::$context->set('user', 'ann');

        $door->gogogo('{"url":"/no/such/route"}');

        self::assertFalse(TalisMain::$context->has('user'));
    }

    public function testBailOutFreesTheParamsOfTheLinksItDrops(): void
    {
        $param = new \stdClass();
        $ref = \WeakReference::create($param);
        $head = new BailingLink(new Request('/x'), new Response());
        $head->appendChainLink(ProbeLink::class, [$param]);
        unset($param);
        self::assertNotNull($ref->get());

        $head->nextLinkInChain();

        self::assertNull($ref->get());
    }

    /**
     * The chain is a loop, not a recursion: a long chain must not pile up links or stack frames.
     */
    public function testLongChainDoesNotPileUp(): void
    {
        $runs = 0;
        $depths = [];
        $link = static function (Request $Request, Response $Response) use (&$runs, &$depths): void {
            $runs++;
            $depths[count(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))] = true;
        };
        $head = new class (new Request('/x'), new Response()) extends aChainLink {
            #[\Override]
            public function process(): aChainLink
            {
                return $this;
            }
        };
        for ($i = 0; $i < 5000; $i++) {
            $head->appendChainLink($link);
        }

        $peak = self::peakOf(static function () use ($head): void {
            $head->nextLinkInChain();
        });

        self::assertSame(5000, $runs);
        self::assertCount(1, $depths);
        self::assertLessThan(500_000, $peak);
    }
}
