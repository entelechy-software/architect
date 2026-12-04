<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Discovery;

/** An ordinary instance builder, not a package definition factory. */
final class SampleDiscoveryInstanceBuilder
{
    public function build(): object
    {
        return new \stdClass;
    }
}
