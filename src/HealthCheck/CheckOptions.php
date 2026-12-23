<?php

declare(strict_types=1);

namespace Dbp\Relay\CoreBundle\HealthCheck;

class CheckOptions
{
    public function __construct(public readonly bool $isPublicInstance = false)
    {
    }
}
