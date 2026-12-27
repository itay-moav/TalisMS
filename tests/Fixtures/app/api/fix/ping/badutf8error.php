<?php

declare(strict_types=1);

namespace Api;

use Talis\Chain\Errors\aError;

/**
 * Fixture for route /fix/ping/badutf8error. A 400 whose message is not valid UTF-8.
 */
final class FixPingBadutf8error extends aError
{
    #[\Override]
    protected int $httpCode = 400;

    #[\Override]
    protected function formatHumanMessage(): string
    {
        return "bad \xB1\xFF bytes";
    }
}
