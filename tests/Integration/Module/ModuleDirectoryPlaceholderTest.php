<?php

declare(strict_types=1);

namespace Trilobit\Tests\Integration\Module;

use Doctrine\Migrations\DependencyFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;
use Nette\Application\UI\Presenter;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Bootstrap;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleConfiguration;
use Trilobit\Core\Module\ModuleList;
use Trilobit\Tests\Boot;
use Trilobit\Tests\Fixtures\ModuleConfig\Hello\HelloExtension;
use Trilobit\Tests\Modules;

/**
 * A module's configuration names its own directory as `%module.dir%`, and a
 * build reads that as the directory of the module the file belongs to.
 *
 * The first half is proved on an invented module that is described rather
 * than built in, and that lives where no convention would look for it - so a
 * build that went on deriving the directory from the name would put it under
 * src/ and fail here. The second half is about the three real modules: their
 * files no longer spell out where they live, and the build made from them maps
 * exactly the directories it mapped when they did.
 */
#[CoversClass(ModuleConfiguration::class)]
#[CoversClass(Bootstrap::class)]
final class ModuleDirectoryPlaceholderTest extends TestCase
{
    private const string FIXTURE = 'tests/Fixtures/ModuleConfig/Hello';

    public function testTheBuildReadsThePlaceholderAsTheDirectoryOfTheModuleWhoseFileItIs(): void
    {
        $root = Bootstrap::rootDirectory();
        $directory = $root . '/' . self::FIXTURE;

        $container = Boot::container(ModuleList::of([], $root)->with(
            Module::described('hello', $root, self::FIXTURE, 'Trilobit\Tests\Fixtures\ModuleConfig\Hello', HelloExtension::class),
            true,
        ));

        self::assertSame(
            [
                'presentation' => $directory . '/Presentation',
                'directories' => [$directory . '/One', $directory . '/Two'],
                'byDirectory' => [$directory . '/Migrations' => 'Example\Hello\Migrations'],
                'untouched' => 42,
            ],
            $container->getParameter('hello'),
        );
        self::assertSame($directory . '/Included', $container->getParameter('helloIncluded'), 'a file the module includes is read the same way');
        self::assertTrue(
            $container->getParameter('helloThroughAStaticParameter'),
            "a module's file is given the boot's static parameters for its includes, as every other file is",
        );
        self::assertTrue(
            $container->getParameter('helloThroughAFrameworkDefault'),
            "a module's file is given the framework's default parameters for its includes, as every other file is",
        );
    }

    /**
     * The real modules' files say where their presenters, entities and
     * migrations are through the placeholder only. A path spelled out from
     * the root is a path that stops being right the day the module is moved
     * out of src/, and nothing would say so until a page went missing.
     */
    public function testNoModuleSpellsOutWhereItLives(): void
    {
        foreach (Modules::allOn()->modules() as $module) {
            self::assertStringNotContainsString(
                '%rootDir%/' . $module->relativeDirectory(),
                FileSystem::read($module->configFile()),
                sprintf("%s names the module's own directory from the root; write it as %s.", $module->relativeConfigFile(), ModuleConfiguration::PLACEHOLDER),
            );
        }
    }

    /**
     * What the placeholder became in a build of every module: each module's
     * migrations, entities and presenters are found in its own directory,
     * which is where they were found when the files spelled it out.
     */
    public function testEveryModuleIsMappedFromItsOwnDirectory(): void
    {
        $modules = Modules::allOn();
        $container = Boot::container($modules);

        $migrations = $container->getByType(DependencyFactory::class)->getConfiguration()->getMigrationDirectories();
        $driver = $container->getByType(EntityManagerInterface::class)->getConfiguration()->getMetadataDriverImpl();
        self::assertInstanceOf(MappingDriverChain::class, $driver);
        $drivers = $driver->getDrivers();

        foreach ($modules->enabled() as $module) {
            self::assertSame(
                $module->directory() . '/Migrations',
                $migrations[$module->namespace() . '\Migrations'] ?? null,
                sprintf('the migrations of %s', $module->name),
            );

            $entities = $drivers[$module->namespace() . '\Domain'] ?? null;
            self::assertNotNull($entities, sprintf('the entities of %s are not mapped', $module->name));
            self::assertTrue(method_exists($entities, 'getPaths'));
            self::assertSame([$module->directory() . '/Domain'], $entities->getPaths(), sprintf('the entities of %s', $module->name));

            $presenters = $this->presentersUnder($module);
            self::assertNotSame([], $presenters, sprintf('%s has no presenters to look for', $module->name));
            foreach ($presenters as $presenter) {
                self::assertNotSame([], $container->findByType($presenter), sprintf('%s is not a service, so %s/Presentation was not scanned', $presenter, $module->relativeDirectory()));
            }
        }
    }

    /** @return list<class-string<Presenter>> */
    private function presentersUnder(Module $module): array
    {
        $directory = $module->directory() . '/Presentation';
        $presenters = [];
        foreach (Finder::findFiles('*Presenter.php')->from($directory) as $file) {
            $class = $module->namespace() . '\Presentation\\'
                . str_replace('/', '\\', substr($file->getPathname(), strlen($directory) + 1, -strlen('.php')));
            if (class_exists($class) && is_subclass_of($class, Presenter::class) && !new \ReflectionClass($class)->isAbstract()) {
                $presenters[] = $class;
            }
        }

        return $presenters;
    }
}
