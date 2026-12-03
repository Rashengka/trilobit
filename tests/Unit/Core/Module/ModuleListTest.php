<?php

declare(strict_types=1);

namespace Trilobit\Tests\Unit\Core\Module;

use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleList;

/**
 * Which modules a build is made of.
 *
 * The list is read once, at the very start of the boot, and everything else -
 * the configuration files that get loaded, the extensions that get compiled in,
 * the manifest the frontend build reads - follows from it. That is why a
 * malformed list is an exception rather than a default: a build that quietly
 * decides for itself which modules it contains is a build nobody can reason
 * about afterwards.
 */
#[CoversClass(ModuleList::class)]
final class ModuleListTest extends TestCase
{
    private const string ROOT = '/opt/app';

    public function testOnlyTheModulesSwitchedOnAreEnabled(): void
    {
        $list = ModuleList::of(['shop' => true, 'cms' => false, 'crm' => true], self::ROOT);

        self::assertSame(['cms', 'crm', 'shop'], $list->names());
        self::assertSame(['crm', 'shop'], $list->enabledNames());
        self::assertTrue($list->isEnabled('shop'));
        self::assertFalse($list->isEnabled('cms'));
    }

    public function testAModuleNobodyDeclaredIsNotEnabled(): void
    {
        self::assertFalse(ModuleList::of([], self::ROOT)->isEnabled('shop'));
    }

    public function testTheEnabledModulesComeBackInAStableOrder(): void
    {
        $list = ModuleList::of(['shop' => true, 'cms' => true, 'crm' => true], self::ROOT);

        self::assertSame(
            ['cms', 'crm', 'shop'],
            array_map(static fn(Module $module): string => $module->name, $list->enabled()),
        );
    }

    public function testTheListedModulesAreBuiltInWhenOnlyTheirNamesWereGiven(): void
    {
        $list = ModuleList::of(['shop' => true, 'cms' => false], self::ROOT);

        self::assertSame(
            [['cms', true, '/opt/app/src/Cms'], ['shop', true, '/opt/app/src/Shop']],
            array_map(
                static fn(Module $module): array => [$module->name, $module->isBuiltIn(), $module->directory()],
                $list->modules(),
            ),
        );
    }

    /**
     * A described module joins the list on the same terms as a built-in one:
     * sorted in by name, switched on or off, and handed back as itself - its
     * own directory, not one derived from its name.
     */
    public function testADescribedModuleJoinsTheListAsItself(): void
    {
        $hello = Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension');

        $list = ModuleList::of(['shop' => true, 'cms' => false], self::ROOT)->with($hello, true);

        self::assertSame(['cms', 'hello', 'shop'], $list->names());
        self::assertSame(['hello', 'shop'], $list->enabledNames());
        self::assertTrue($list->isEnabled('hello'));
        self::assertSame($hello, $list->enabled()[0]);
        self::assertSame($hello, $list->modules()[1]);
    }

    public function testAddingAModuleLeavesTheListItWasAddedToAsItWas(): void
    {
        $before = ModuleList::of(['shop' => true], self::ROOT);

        $before->with(Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension'), true);

        self::assertSame(['shop'], $before->names());
    }

    public function testADescribedModuleSwitchedOffIsListedButNotEnabled(): void
    {
        $list = ModuleList::of([], self::ROOT)
            ->with(Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension'), false);

        self::assertSame(['hello'], $list->names());
        self::assertSame([], $list->enabled());
    }

    /**
     * Two modules of one name would be two sets of services under one prefix
     * and two sets of tables under one prefix. Which of them wins is not a
     * question the list gets to answer quietly.
     */
    public function testASecondModuleOfTheSameNameIsRefused(): void
    {
        $list = ModuleList::of(['shop' => true], self::ROOT);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'shop'");

        $list->with(Module::described('shop', self::ROOT, 'addons/shop', 'Example\Shop', 'Example\Shop\ShopExtension'), false);
    }

    /**
     * Two modules sharing a directory, or one inside the other, would scan
     * each other's presenters, map each other's entities and run each other's
     * migrations - and Core's, when the directory is Core's. The list says so
     * by name rather than letting the second module quietly take part of the
     * first.
     */
    #[DataProvider('directoriesTakenAlready')]
    public function testAModuleInADirectoryAnotherOneAlreadyHasIsRefused(string $directory, string $takenBy): void
    {
        $list = ModuleList::of(['shop' => true], self::ROOT)
            ->with(Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension'), true);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($takenBy);

        $list->with(Module::described('widget', self::ROOT, $directory, 'Example\Widget', 'Example\Widget\WidgetExtension'), true);
    }

    /** @return iterable<string, array{string, string}> */
    public static function directoriesTakenAlready(): iterable
    {
        yield 'the same as a built-in module' => ['src/Shop', "'shop'"];
        yield 'inside a built-in module' => ['src/Shop/Addon', "'shop'"];
        yield 'around a built-in module' => ['src', "'shop'"];
        yield 'the same as a described module' => ['addons/hello', "'hello'"];
        yield 'inside a described module' => ['addons/hello/more', "'hello'"];
        yield 'around a described module' => ['addons', "'hello'"];
        yield 'the same as Core' => ['src/Core', 'Core'];
        yield 'inside Core' => ['src/Core/Widget', 'Core'];
        // The filesystem a checkout is most often on does not tell the two apart.
        yield 'a built-in module in other letters' => ['src/shop', "'shop'"];
        yield 'a described module in other letters' => ['Addons/Hello', "'hello'"];
        yield 'Core in other letters' => ['src/core', 'Core'];
    }

    /**
     * Two modules sharing a namespace, or one under the other's, would
     * answer for each other's classes - the presenter mapping, the entity
     * mapping and the migrations are all found by namespace.
     */
    #[DataProvider('namespacesTakenAlready')]
    public function testAModuleInANamespaceAnotherOneAlreadyHasIsRefused(string $namespace, string $takenBy): void
    {
        $list = ModuleList::of(['shop' => true], self::ROOT)
            ->with(Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension'), true);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($takenBy);

        $list->with(Module::described('widget', self::ROOT, 'addons/widget', $namespace, $namespace . '\WidgetExtension'), true);
    }

    /** @return iterable<string, array{string, string}> */
    public static function namespacesTakenAlready(): iterable
    {
        yield 'the same as a built-in module' => ['Trilobit\Shop', "'shop'"];
        yield 'under a built-in module' => ['Trilobit\Shop\Addon', "'shop'"];
        yield 'above a built-in module' => ['Trilobit', "'shop'"];
        yield 'the same as a described module' => ['Example\Hello', "'hello'"];
        yield 'under a described module' => ['Example\Hello\More', "'hello'"];
        yield 'above a described module' => ['Example', "'hello'"];
        yield 'the same as Core' => ['Trilobit\Core', 'Core'];
        yield 'under Core' => ['Trilobit\Core\Widget', 'Core'];
        // Neither does PHP, in a class name.
        yield 'a built-in module in other letters' => ['trilobit\shop', "'shop'"];
        yield 'a described module in other letters' => ['example\hello\More', "'hello'"];
        yield 'Core in other letters' => ['trilobit\core', 'Core'];
    }

    /**
     * Only a whole segment is a collision: a directory or a namespace that
     * merely begins with the same letters is somewhere else.
     */
    public function testANeighbourThatOnlySharesTheFirstLettersIsAccepted(): void
    {
        $list = ModuleList::of(['shop' => true], self::ROOT)->with(
            Module::described('widget', self::ROOT, 'src/Shopping', 'Trilobit\Shopping', 'Trilobit\Shopping\WidgetExtension'),
            true,
        );

        self::assertSame(['shop', 'widget'], $list->names());
    }

    /**
     * A module is a path under the root every tool reads it from. One
     * described against another checkout would be a module the boot finds and
     * the asset build, reading this checkout, does not.
     */
    public function testAModuleDescribedAgainstAnotherRootIsRefused(): void
    {
        $list = ModuleList::of([], self::ROOT);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('/opt/elsewhere');

        $list->with(Module::described('hello', '/opt/elsewhere', 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension'), true);
    }

    /**
     * Places in a checkout that are something already - the configuration,
     * what the build writes, what the web server serves. A module in one of
     * them, around one or inside one would be scanned, mapped and served
     * together with what is there.
     */
    #[DataProvider('directoriesThatAreSomethingAlready')]
    public function testAModuleInADirectoryTheCheckoutUsesIsRefused(string $directory, string $occupied): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($occupied);

        ModuleList::of([], self::ROOT)->with(
            Module::described('hello', self::ROOT, $directory, 'Example\Hello', 'Example\Hello\HelloExtension'),
            true,
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function directoriesThatAreSomethingAlready(): iterable
    {
        yield 'the configuration' => ['config', 'which overlaps config;'];
        yield 'inside the configuration' => ['config/hello', 'which overlaps config;'];
        yield 'what the build writes' => ['var', 'which overlaps var;'];
        yield 'inside what the build writes' => ['var/tmp/hello', 'which overlaps var;'];
        yield 'what is served' => ['www', 'which overlaps www;'];
        yield 'inside what is served' => ['www/hello', 'which overlaps www;'];
        yield 'the configuration in other letters' => ['Config/hello', 'which overlaps config;'];
        yield 'the dependencies' => ['vendor', 'which overlaps vendor;'];
        yield 'the dependencies in other letters' => ['Vendor', 'which overlaps vendor;'];
        // A directory one level under vendor/ holds a vendor's whole
        // namespace of packages, not one package.
        yield 'a vendor\'s namespace of packages' => ['vendor/example', 'which overlaps vendor;'];
        yield 'a vendor\'s namespace of packages in other letters' => ['Vendor/Example', 'which overlaps vendor;'];
    }

    /**
     * A package Composer installed is one directory of its own under
     * vendor/, and that is a place a module may come from.
     */
    public function testAModuleInsideAnInstalledPackageIsAccepted(): void
    {
        $list = ModuleList::of([], self::ROOT)->with(
            Module::described('hello', self::ROOT, 'vendor/example/hello', 'Example\Hello', 'Example\Hello\HelloExtension'),
            true,
        );

        self::assertSame(['hello'], $list->names());
    }

    /**
     * Core is taken whether or not any module is listed beside it: a module
     * around it would pick up Core's own presenters, entities and migrations.
     */
    public function testAModuleAroundCoreIsRefusedInAnOtherwiseEmptyList(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Core');

        ModuleList::of([], self::ROOT)->with(
            Module::described('widget', self::ROOT, 'src', 'Example\Widget', 'Example\Widget\WidgetExtension'),
            true,
        );
    }

    /**
     * What the boot hands the container, and what the container makes of it
     * again: every module with its switch and its whole descriptor, so that a
     * described module stays described and is part of the container's cache
     * key.
     */
    public function testTheListSurvivesBeingAParameter(): void
    {
        $hello = Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension', 'wiring.neon');
        $list = ModuleList::of(['shop' => true, 'cms' => false], self::ROOT)->with($hello, true);

        self::assertSame(
            [
                'cms' => ['enabled' => false, ...Module::named('cms', self::ROOT)->toParameter()],
                'hello' => ['enabled' => true, ...$hello->toParameter()],
                'shop' => ['enabled' => true, ...Module::named('shop', self::ROOT)->toParameter()],
            ],
            $list->toParameter(),
        );

        $again = ModuleList::fromParameter($list->toParameter(), self::ROOT);

        self::assertEquals($list, $again);
        self::assertSame(['hello', 'shop'], $again->enabledNames());
        self::assertFalse($again->modules()[1]->isBuiltIn());
        self::assertSame('addons/hello', $again->modules()[1]->relativeDirectory());
    }

    /**
     * Read back, the list is put together through with() again, so what the
     * list refuses from a caller it refuses from a parameter.
     */
    public function testAListReadFromAParameterIsCheckedAgain(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Core');

        ModuleList::fromParameter([
            'hello' => [
                'enabled' => true,
                'builtIn' => false,
                'directory' => 'src/Core/Hello',
                'namespace' => 'Example\Hello',
                'extension' => 'Example\Hello\HelloExtension',
                'config' => 'config/services.neon',
            ],
        ], self::ROOT);
    }

    /**
     * A parameter of any other shape is refused with a sentence naming what
     * is wrong, rather than read as far as it goes.
     */
    #[DataProvider('parametersOfTheWrongShape')]
    public function testAParameterOfTheWrongShapeIsRefused(mixed $value, string $named): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($named);

        ModuleList::fromParameter($value, self::ROOT);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function parametersOfTheWrongShape(): iterable
    {
        $valid = [
            'enabled' => true,
            'builtIn' => false,
            'directory' => 'addons/hello',
            'namespace' => 'Example\Hello',
            'extension' => 'Example\Hello\HelloExtension',
            'config' => 'config/services.neon',
        ];
        $without = static function (string $key) use ($valid): array {
            unset($valid[$key]);

            return $valid;
        };

        yield 'not a list' => ['shop', 'string'];
        yield 'a module without a name' => [[$valid], '0'];
        yield 'only a switch, as it used to be' => [['hello' => true], 'hello'];
        yield 'a missing switch' => [['hello' => $without('enabled')], 'enabled'];
        yield 'a missing descriptor value' => [['hello' => $without('namespace')], 'namespace'];
        yield 'an unknown key' => [['hello' => [...$valid, 'priority' => 1]], 'priority'];
        yield 'a switch that is not a boolean' => [['hello' => [...$valid, 'enabled' => 'no']], 'enabled'];
        yield 'built in that is not a boolean' => [['hello' => [...$valid, 'builtIn' => 0]], 'builtIn'];
        yield 'a directory that is not a string' => [['hello' => [...$valid, 'directory' => ['addons', 'hello']]], 'directory'];
    }

    /**
     * Every module switched on, each still the module it was - a described
     * one is not turned into a built-in one of the same name on the way.
     */
    public function testSwitchingEverythingOnKeepsEveryDescriptor(): void
    {
        $hello = Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension');
        $list = ModuleList::of(['shop' => false, 'cms' => true], self::ROOT)->with($hello, false);

        $on = $list->allSwitchedOn();

        self::assertSame(['cms', 'hello', 'shop'], $on->enabledNames());
        self::assertSame($list->modules(), $on->modules());
        self::assertSame(['cms'], $list->enabledNames(), 'the list it was made from is left as it was');
    }

    public function testTheDeclaredListIsReadFromTheConfigurationFile(): void
    {
        $file = $this->neon(<<<'NEON'
            parameters:
                trilobit:
                    modules:
                        shop: true
                        cms: false
            NEON);

        try {
            $list = ModuleList::fromNeon($file, self::ROOT);

            self::assertSame(['cms', 'shop'], $list->names());
            self::assertSame(['shop'], $list->enabledNames());
        } finally {
            FileSystem::delete(dirname($file));
        }
    }

    public function testAMissingConfigurationFileIsRefusedRatherThanTreatedAsNoModules(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('modules.neon');

        ModuleList::fromNeon(self::ROOT . '/config/modules.neon', self::ROOT);
    }

    public function testAFileWithoutTheModuleListIsRefused(): void
    {
        $file = $this->neon("parameters:\n    trilobit:\n        something: else\n");

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('parameters.trilobit.modules');

            ModuleList::fromNeon($file, self::ROOT);
        } finally {
            FileSystem::delete(dirname($file));
        }
    }

    /**
     * A value that is not a boolean is refused rather than coerced. `crm: no`
     * reads as false to a person and as the string "no" - and therefore as
     * true - to anything that coerces, and that is the one mistake in this file
     * that would ship a module nobody meant to ship.
     */
    public function testAValueThatIsNotABooleanIsRefused(): void
    {
        $file = $this->neon("parameters:\n    trilobit:\n        modules:\n            crm: 'no'\n");

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('crm');

            ModuleList::fromNeon($file, self::ROOT);
        } finally {
            FileSystem::delete(dirname($file));
        }
    }

    private function neon(string $contents): string
    {
        $directory = sys_get_temp_dir() . '/trilobit-modules-' . bin2hex(random_bytes(6));
        $file = $directory . '/modules.neon';
        FileSystem::write($file, $contents);

        return $file;
    }
}
