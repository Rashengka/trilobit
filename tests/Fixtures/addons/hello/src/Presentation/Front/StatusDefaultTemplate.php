<?php

declare(strict_types=1);

namespace Hello\Presentation\Front;

use Trilobit\Core\Presentation\Front\FrontTemplate;

/**
 * What Hello:Front:Status:default renders with.
 */
final class StatusDefaultTemplate extends FrontTemplate
{
    public string $headline = '';

    /** @var list<string> */
    public array $facts = [];
}
