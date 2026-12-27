<?php

declare(strict_types=1);

namespace Api;

use Talis\Chain\aChainLink;
use Talis\commons\iEmitter;
use Talis\commons\iRenderable;

/**
 * Fixture for route /fix/ping/ownoutput. Writes its own output, with no status and no emitter.
 */
final class FixPingOwnoutput extends aChainLink implements iRenderable
{
    #[\Override]
    public function process(): aChainLink
    {
        return $this;
    }

    #[\Override]
    public function render(iEmitter $emitter): void
    {
        echo 'own output';
    }
}
