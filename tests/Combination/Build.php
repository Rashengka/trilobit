<?php

declare(strict_types=1);

namespace Trilobit\Tests\Combination;

use Nette\Application\IPresenterFactory;
use Nette\Application\Request;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;
use Nette\DI\Container;
use Nette\Http\UrlScript;
use Nette\Routing\Router;
use Trilobit\Core\Bootstrap;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleList;
use Trilobit\Core\Security\Landlords;
use Trilobit\Tests\Architecture\AdministrationViews;
use Trilobit\Tests\Boot;
use Trilobit\Tests\Double\Security\NobodySignedIn;
use Trilobit\Tests\Double\Security\StandInAuthorizator;
use Trilobit\Tests\Modules;

/**
 * One build of the application: a set of switched-on modules, the container
 * that comes out of it, and the two questions this suite is allowed to ask of
 * it.
 *
 * Deliberately not a test case. What belongs here is the machinery every
 * combination shares; what belongs in a test case is the claim. Business
 * behaviour belongs in neither - a combination test asks whether the
 * application starts at all in this shape, and the moment it starts asking
 * more it stops being quick and stops being run.
 */
final class Build
{
    /** @var list<string>|null */
    private static ?array $withAnAdministration = null;

    /**
     * The modules that can be switched off: every built-in one
     * config/modules.neon declares, read out of the same file the boot reads,
     * so that a module is part of every combination the day it is declared.
     * Core is always on and is not one of them.
     *
     * @return list<string>
     */
    public static function switchable(?string $rootDirectory = null): array
    {
        return self::switchableOf(Modules::declaredList($rootDirectory));
    }

    /**
     * Of $modules, the ones every combination switches on and off: the
     * built-in ones. Each of them doubles the number of builds, which is
     * affordable for the handful that ship in src/ and is not for every
     * add-on somebody installs beside them, so a module that is not built in
     * is not switched by any combination; see BudgetTest for the limit. An
     * add-on is asked about in two builds instead, every declared module with
     * it and the same without it - see AnAddOnIsBuiltWithItAndWithoutItTest.
     *
     * @return list<string>
     */
    public static function switchableOf(ModuleList $modules): array
    {
        return array_values(array_map(
            static fn(Module $module): string => $module->name,
            array_filter($modules->modules(), static fn(Module $module): bool => $module->isBuiltIn()),
        ));
    }

    /**
     * Of those, the ones that have an administration to put on the bar.
     *
     * A module contributes a menu entry when it has an administration page to
     * contribute one for, and not every module has one - a module used to put
     * its own public page on the bar, which was an entry leading out of the
     * administration and is gone. Which modules have one is read off the
     * source: a module has an administration when it carries a presenter of
     * the administration, found the way
     * Trilobit\Tests\Architecture\AdministrationViews finds them for the
     * gates. It is deliberately not read off the menu, because deriving it
     * from the menu would make every claim about the menu agree with whatever
     * the menu happens to hold.
     *
     * @return list<string>
     */
    public static function withAnAdministration(): array
    {
        if (self::$withAnAdministration !== null) {
            return self::$withAnAdministration;
        }

        $rootDirectory = Bootstrap::rootDirectory();

        return self::$withAnAdministration = array_values(array_filter(
            self::switchable($rootDirectory),
            static function (string $name) use ($rootDirectory): bool {
                $module = Module::named($name, $rootDirectory);

                return AdministrationViews::presentersUnder($module->directory(), $module->namespace() . '\\') !== [];
            },
        ));
    }

    /** @var array<string, Container> */
    private static array $containers = [];

    /**
     * Every subset of the switchable modules, named after what is on, so that
     * a failing case says which build it was.
     *
     * @return iterable<string, array{list<string>}>
     */
    public static function everyCombination(): iterable
    {
        $modules = self::switchable();

        for ($mask = 0; $mask < 2 ** count($modules); $mask++) {
            $enabled = [];
            foreach ($modules as $bit => $module) {
                if (($mask & (1 << $bit)) !== 0) {
                    $enabled[] = $module;
                }
            }

            yield ($enabled === [] ? 'core alone' : implode(' + ', $enabled)) => [$enabled];
        }
    }

    /**
     * The build, kept between cases so that eight containers are compiled once
     * rather than once per claim.
     *
     * Safe for every question that is answered out of the container itself.
     * Not safe for one that is answered out of a database: see freshly().
     *
     * @param list<string> $enabled
     */
    public static function container(array $enabled): Container
    {
        $key = implode(',', $enabled);
        if (isset(self::$containers[$key])) {
            return self::$containers[$key];
        }

        return self::$containers[$key] = self::freshly($enabled);
    }

    /**
     * The same build, put together again from nothing.
     *
     * A test that makes itself a schema has to have one of these, because a
     * container remembers which database it was pointed at when it was built:
     * rendering a page constructs Nette\Security\User, which constructs the
     * authenticator, which constructs the entity manager and its connection -
     * and the connection takes its database name from the environment at that
     * moment. A container made before Trilobit\Tests\Database created the
     * schema would run the migrations somewhere else entirely, report success,
     * and leave the new schema empty.
     *
     * **Every build here admits everybody, and nobody here administers the
     * installation**, and that is the one thing a reader of this suite has to
     * know about it. The pages of the administration are behind gates, and a
     * gate is answered out of what somebody holds in a business - rows, and
     * therefore a schema and the migrations. Asking eight builds whether they
     * start and what their menus hold would then cost eight databases, which
     * would turn the cheapest suite in the project into the slowest and would
     * be paying for an answer nobody asked it for here. What is given up is
     * said out loud on Trilobit\Tests\Double\Security\StandInAuthorizator and
     * on Trilobit\Tests\Double\Security\NobodySignedIn: nothing in this suite
     * proves anything about admission, and nothing in it should try to.
     *
     * The second of the two is the newer and the less obvious. The menu is
     * drawn through Trilobit\Core\Admin\Menu\ReachableMenu, which asks each
     * entry's page who may open it - and the entry leading to the section of
     * the installation's own administrator is answered by
     * Trilobit\Core\Security\Landlords, out of the account row. Left to answer
     * for real, this suite would read a table, which means it would pass where
     * a database happened to have been migrated and fail where it had not.
     *
     * @param list<string> $enabled
     */
    public static function freshly(array $enabled): Container
    {
        $root = Bootstrap::rootDirectory();
        $modules = [];
        foreach (self::switchable($root) as $module) {
            $modules[$module] = in_array($module, $enabled, true);
        }

        return self::freshlyOf(ModuleList::of($modules, $root));
    }

    /**
     * A build of exactly $modules, made the way freshly() makes one - every
     * visitor admitted, nobody administering - for a suite whose build is
     * not one of the combinations: one with an add-on in it, say.
     */
    public static function freshlyOf(ModuleList $modules): Container
    {
        return Boot::container(
            $modules,
            config: ['services' => [
                'core.authorizator' => StandInAuthorizator::class,
                // Not autowired: a second Nette\Security\User in the container
                // would leave the framework's own with two candidates to
                // choose between. It is reached by name and by one service.
                'test.nobodySignedIn' => ['factory' => NobodySignedIn::class, 'autowired' => false],
                'core.landlords' => [
                    'factory' => Landlords::class,
                    'arguments' => ['@core.accounts', '@test.nobodySignedIn'],
                ],
            ]],
        );
    }

    /**
     * The names of every service in the build, which is where a switched-off
     * module has to be invisible.
     *
     * @return list<string>
     */
    public static function serviceNames(Container $container): array
    {
        return array_keys($container->getServiceDescriptors());
    }

    /**
     * What the router makes of a path, or null when nobody claimed it. There
     * is no catch-all route, so null is a real answer and not an oversight.
     *
     * @return array<string, mixed>|null
     */
    public static function match(Container $container, string $path): ?array
    {
        $router = $container->getByType(Router::class);

        return $router->match(new \Nette\Http\Request(new UrlScript('http://localhost' . $path, '/')));
    }

    /**
     * Renders a page the way the application would, without an HTTP server in
     * the way. A response that is not text is a failure of the caller's
     * expectations, so it is reported as an exception rather than returned.
     *
     * The action is named because a presenter is not a page: one class answers
     * at several addresses and they need not be drawn alike - see
     * Trilobit\Tests\Integration\Preference\ContentWidthTest.
     */
    public static function render(Container $container, string $presenterName, string $action = 'default'): string
    {
        return self::renderRequest($container, $presenterName, ['action' => $action]);
    }

    /**
     * Renders whatever the router sends a path to, with the parameters it
     * read out of the path.
     *
     * For the pages whose presenter and action say less than their address
     * does - a page of the style guide is told which page it is by the
     * parameters its route carries. Asking by path is also asking the way a
     * visitor does, so a page nobody routed fails here rather than rendering in
     * a test and nowhere else.
     */
    public static function renderPath(Container $container, string $path): string
    {
        $parameters = self::match($container, $path);
        if ($parameters === null) {
            throw new \LogicException(sprintf('Nothing in this build answers at %s.', $path));
        }

        $presenterName = $parameters['presenter'] ?? null;
        if (!is_string($presenterName)) {
            throw new \LogicException(sprintf('The route answering at %s names no presenter.', $path));
        }

        unset($parameters['presenter']);

        return self::renderRequest($container, $presenterName, $parameters);
    }

    /** @param array<string, mixed> $parameters */
    private static function renderRequest(Container $container, string $presenterName, array $parameters): string
    {
        $presenter = $container->getByType(IPresenterFactory::class)->createPresenter($presenterName);
        if (!$presenter instanceof Presenter) {
            throw new \LogicException(sprintf('%s is not a %s.', $presenterName, Presenter::class));
        }

        $presenter->autoCanonicalize = false;
        $response = $presenter->run(new Request($presenterName, 'GET', $parameters));
        if (!$response instanceof TextResponse) {
            throw new \LogicException(sprintf('%s answered with a %s.', $presenterName, $response::class));
        }

        $source = $response->getSource();
        if (!$source instanceof \Stringable) {
            throw new \LogicException(sprintf('%s answered with a %s body.', $presenterName, get_debug_type($source)));
        }

        return (string) $source;
    }
}
