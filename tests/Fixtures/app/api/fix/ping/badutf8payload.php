<?php

declare(strict_types=1);

namespace Api;

use Talis\Chain\aChainLink;
use Talis\Chain\PayloadToJson200;

/**
 * Fixture for route /fix/ping/badutf8payload. A 200 whose payload is not valid UTF-8, so it can't be sent.
 */
final class FixPingBadutf8payload extends PayloadToJson200
{
    #[\Override]
    public function process(): aChainLink
    {
        $this->Response->setPayload((object) ['name' => "bad \xFF"]);
        return parent::process();
    }
}
