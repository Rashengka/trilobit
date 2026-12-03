<?php

declare(strict_types=1);

namespace Trilobit\Tests\Integration\Module;

use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Bootstrap;
use Trilobit\Core\DI\CoreExtension;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleList;
use Trilobit\Tests\Boot;
use Trilobit\Tests\Fixtures\ModuleConfig\Hello\HelloExtension;

/**
 * A module that is described rather than built in is the same module inside
 * the container as it was outside it.
 *
 * The boot hands the container the list of modules as a static parameter,
 * and the container's own list - core.modules, which everything inside it
 * asks - is read back from that parameter. A parameter carrying only names
 * and switches would turn every module back into a built-in one of the same
 * name, looked for under src/, and would leave its descriptor out of the
 * container's cache key: two builds differing only in where a module lives
 * would be handed one cached container.
 */
#[CoversClass(Bootstrap::class)]
#[CoversClass(CoreExtension::class)]
#[CoversClass(ModuleList::class)]
final class TheContainerKnowsADescribedModuleTest extends TestCase
{
    private const string FIXTURE = 'tests/Fixtures/ModuleConfig/Hello';

    public function testTheContainersListHoldsTheModuleAsItWasDescribed(): void
    {
        $hello = $this->hello();

        $listed = Boot::container(ModuleList::of(['shop' => true], Bootstrap::rootDirectory())->with($hello, true))
            ->getByType(ModuleList::class);

        self::assertSame(['hello', 'shop'], $listed->enabledNames());
        $module = $listed->modules()[0];
        self::assertFalse($module->isBuiltIn(), 'the module came back as a built-in one');
        self::assertSame(self::FIXTURE, $module->relativeDirectory());
        self::assertSame($hello->namespace(), $module->namespace());
        self::assertSame(HelloExtension::class, $module->extensionClass());
    }

    public function testTheStaticParameterCarriesTheWholeDescriptor(): void
    {
        $hello = $this->hello();

        $parameters = Boot::container(ModuleList::of([], Bootstrap::rootDirectory())->with($hello, true))->getParameters();

        self::assertIsArray($parameters['modules'] ?? null);
        self::assertSame(['enabled' => true, ...$hello->toParameter()], $parameters['modules']['hello'] ?? null);
    }

    /**
     * Static parameters a caller of the boot adds are there before any
     * module's file is read, so a module's includes may name them as every
     * other file's may. The suite compiles into a directory of its own
     * through one of them, and a module's file that included something from
     * it would otherwise be reading the directory the suite did not use.
     */
    public function testAModulesIncludeIsGivenTheStaticParametersOfTheCaller(): void
    {
        $root = Bootstrap::rootDirectory();
        $temp = sys_get_temp_dir() . '/trilobit-module-include-' . bin2hex(random_bytes(6));
        FileSystem::write($temp . '/hello-through-the-temp-directory.neon', "parameters:\n    helloThroughTheTempDirectory: true\n");

        try {
            $container = Boot::container(
                ModuleList::of([], $root)->with(
                    Module::described('hello', $root, self::FIXTURE, 'Trilobit\Tests\Fixtures\ModuleConfig\Hello', HelloExtension::class, 'config/through-the-temp-directory.neon'),
                    true,
                ),
                tempDirectory: $temp,
            );

            self::assertTrue($container->getParameter('helloThroughTheTempDirectory'));
        } finally {
            FileSystem::delete($temp);
        }
    }

    private function hello(): Module
    {
        return Module::described(
            'hello',
            Bootstrap::rootDirectory(),
            self::FIXTURE,
            'Trilobit\Tests\Fixtures\ModuleConfig\Hello',
            HelloExtension::class,
        );
    }
}
