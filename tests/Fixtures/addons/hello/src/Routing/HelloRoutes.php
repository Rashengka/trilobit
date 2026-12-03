<?php

declare(strict_types=1);

namespace Hello\Routing;

use Nette\Application\Routers\RouteList;
use Trilobit\Core\Routing\RouteProvider;

/**
 * Where the hello module answers: at its own name, as a built-in module does.
 */
final class HelloRoutes implements RouteProvider
{
    public function provide(RouteList $routes): void
    {
        $routes->addRoute('hello', 'Hello:Front:Status:default');
    }

    /**
     * Nothing beyond the module's own name, which Core reserves for every
     * module in the list.
     *
     * @return list<string>
     */
    public function reservedSegments(): array
    {
        return [];
    }
}
