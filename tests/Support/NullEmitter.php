<?php

declare(strict_types=1);

namespace Talis\Tests\Support;

use Talis\commons\iEmitter;
use Talis\Message\Response;

/**
 * Drops every Response. SpyEmitter keeps them, which would look like a leak.
 */
final class NullEmitter implements iEmitter
{
    #[\Override]
    public function emit(Response $message): void
    {
    }
}
