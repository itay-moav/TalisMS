<?php

declare(strict_types=1);

namespace Api;

use Talis\Chain\aChainLink;
use Talis\commons\iEmitter;
use Talis\commons\iRenderable;

/**
 * Fixture for route /fix/ping/nostatus. Emits its Response but forgets to set a status.
 */
final class FixPingNostatus extends aChainLink implements iRenderable
{
    #[\Override]
    public function process(): aChainLink
    {
        $this->Response->setPayload((object) ['a' => 1]);
        return $this;
    }

    #[\Override]
    public function render(iEmitter $emitter): void
    {
        $emitter->emit($this->Response);
    }
}
