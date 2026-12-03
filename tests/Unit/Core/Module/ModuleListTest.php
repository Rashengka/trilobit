<?php

declare(strict_types=1);

namespace Trilobit\Tests\Unit\Core\Module;

use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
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
        self::assertSame(['cms' => false, 'hello' => true, 'shop' => true], $list->all());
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
