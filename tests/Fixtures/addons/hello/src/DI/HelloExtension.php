<?php

declare(strict_types=1);

namespace Hello\DI;

use Hello\Routing\HelloRoutes;
use Nette\DI\CompilerExtension;
use Trilobit\Core\DI\CoreExtension;

/**
 * Everything the hello module puts into the container: one route provider,
 * under the module's own prefix like every service a module registers.
 *
 * The module is a fixture of the suite. It stands for a module that does not
 * ship in src/ and is not in Trilobit's namespace, and it uses nothing a
 * module like that could not use: Core's public classes and its own.
 */
final class HelloExtension extends CompilerExtension
{
    public function loadConfiguration(): void
    {
        $this->getContainerBuilder()->addDefinition($this->prefix('routes'))
            ->setFactory(HelloRoutes::class)
            ->setAutowired(false)
            ->addTag(CoreExtension::TAG_ROUTE_PROVIDER);
    }
}
