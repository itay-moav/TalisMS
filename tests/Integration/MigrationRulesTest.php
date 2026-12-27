<?php

declare(strict_types=1);

namespace Talis\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Takes the sed rules out of DOCS/RELEASE-NOTES.md, the way a reader does,
 * and runs them on small pieces of old app code.
 */
final class MigrationRulesTest extends TestCase
{
    private string $dir = '';

    #[\Override]
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/talis-rules-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testV3FileIsMovedToV5(): void
    {
        $old = <<<'PHP'
            \Talis\Corwin::$APP_PATH = X;
            \Talis\Corwin::$registered_router = Y::class;
            (new \Talis\Corwin)->begin($parts, $body, $uri)->nextLinkInchain();
            PHP;

        $new = $this->sed($this->sed($old, self::textRules('Corwin')), self::sedRules());

        self::assertSame(<<<'PHP'
            \Talis\TalisMain::$appPath = X;
            \Talis\TalisMain::$registeredRouter = Y::class;
            (new \Talis\TalisMain)->begin($parts, $body, $uri)->nextLinkInChain();
            PHP, $new);
    }

    public function testBareCorwinIsLeftAlone(): void
    {
        $code = 'class Corwin {} Corwin::run(); \MyApp\Corwin::run(); \MyTalis\Corwin::run(); \Talis\CorwinHelper::run();';

        self::assertSame($code, $this->sed($code, self::textRules('Corwin')));
    }

    public function testContextResourceFormsAreSplit(): void
    {
        $old = <<<'PHP'
            $db = \Talis\Corwin::$Context->resource('db');
            \Talis\Corwin::$Context->resource('db', new Db($a, $b));
            PHP;

        $new = $this->sed($this->sed($old, self::textRules('Corwin')), self::sedRules());
        $new = $this->sed($new, self::textRules('context->resource'));

        self::assertSame(<<<'PHP'
            $db = \Talis\TalisMain::$context->get('db');
            \Talis\TalisMain::$context->set('db', new Db($a, $b));
            PHP, $new);
    }

    public function testRequestPartsRuleForRouterClasses(): void
    {
        $code = '[$a] = $this->request_parts; $request_parts = $this->request_parts_count;';

        $new = $this->sed($code, self::textRules('request_parts'));

        self::assertSame('[$a] = $this->requestParts; $request_parts = $this->request_parts_count;', $new);
    }

    public function testGetParamIsNotTouchedByTheSafeRules(): void
    {
        $code = '$r->get_param("page", "1"); $r->get_param("id");';

        self::assertSame($code, $this->sed($code, self::sedRules()));
    }

    public function testRouterCallsAreRenamed(): void
    {
        $code = 'parent::generate_route(); $this->generate_query(); parent::get_chainhead($a, $b);';

        $new = $this->sed($code, self::textRules('(->|::)'));

        self::assertSame('parent::generateRoute(); $this->generateQuery(); parent::getChainHead($a, $b);', $new);
    }

    public function testDocumentedCommandsSkipVendor(): void
    {
        preg_match_all('/^grep -rl.*(?:\n  \|.*)?/m', self::notes(), $commands);

        self::assertCount(2, $commands[0]);
        foreach ($commands[0] as $command) {
            self::assertStringContainsString('--exclude-dir=vendor', $command);
        }
    }

    public function testDocumentedGrepFindsV3OnlyFiles(): void
    {
        self::assertSame(1, preg_match("/^grep -rlE '([^']+)'/m", self::notes(), $match));
        $pattern = '/' . $match[1] . '/';

        self::assertMatchesRegularExpression($pattern, 'new \Talis\Corwin()');
        self::assertMatchesRegularExpression($pattern, "\$c->resource('db')");
        self::assertMatchesRegularExpression($pattern, '$this->request_parts');
    }

    private static function notes(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../DOCS/RELEASE-NOTES.md');
    }

    /**
     * Every block marked sed: the rules that are safe on all files.
     */
    private static function sedRules(): string
    {
        $count = preg_match_all('/^```sed\n(.*?)^```/ms', self::notes(), $matches);
        self::assertGreaterThan(0, $count);
        return implode('', $matches[1]);
    }

    /**
     * The rule lines with $needle in blocks marked text: these need care, so they are kept apart.
     */
    private static function textRules(string $needle): string
    {
        preg_match_all('/^```text\n(.*?)^```/ms', self::notes(), $matches);
        $rules = array_filter(
            explode("\n", implode('', $matches[1])),
            static fn (string $line): bool => str_starts_with($line, 's/') && str_contains($line, $needle),
        );
        self::assertNotSame([], $rules, "No text rule for {$needle}");
        return implode("\n", $rules) . "\n";
    }

    /**
     * Runs the rules twice, as the release notes ask.
     */
    private function sed(string $code, string $rules): string
    {
        $script = $this->dir . '/rules.sed';
        $file = $this->dir . '/code.php';
        file_put_contents($script, $rules);
        file_put_contents($file, $code . "\n");
        for ($i = 0; $i < 2; $i++) {
            exec('sed -E -i.bak -f ' . escapeshellarg($script) . ' ' . escapeshellarg($file) . ' 2>&1', $output, $exit);
            self::assertSame(0, $exit, implode("\n", $output));
        }
        return rtrim((string) file_get_contents($file), "\n");
    }
}
