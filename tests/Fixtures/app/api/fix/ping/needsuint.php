<?php

declare(strict_types=1);

namespace Api;

use Talis\Chain\aFilteredValidatedChainLink;
use Talis\Chain\Dependencies\GetFieldUInt;
use Talis\Chain\DoneSuccessful;

/**
 * Fixture for route /fix/ping/needsuint. Needs an unsigned int GET param "id".
 */
final class FixPingNeedsuint extends aFilteredValidatedChainLink
{
    #[\Override]
    protected array $dependencies = [[GetFieldUInt::class, ['field' => 'id']]];

    #[\Override]
    protected function getNextBl(): array
    {
        return [[DoneSuccessful::class, []]];
    }
}
