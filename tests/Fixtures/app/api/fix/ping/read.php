<?php

declare(strict_types=1);

namespace Api;

use Talis\Chain\aChainLink;
use Talis\commons\iEmitter;
use Talis\commons\iRenderable;
use Talis\Message\Request;
use Talis\Message\Status\Code200;

/**
 * Fixture API class for route /fix/ping/read. Ends the chain with a 200 and renders.
 */
final class FixPingRead extends aChainLink implements iRenderable
{
    #[\Override]
    public function process(): aChainLink
    {
        $this->Response->setStatus(new Code200());
        return $this;
    }

    #[\Override]
    public function render(iEmitter $emitter): void
    {
        $emitter->emit($this->Response);
    }

    public function getRequest(): Request
    {
        return $this->Request;
    }
}
