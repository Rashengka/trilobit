<?php

declare(strict_types=1);

namespace Trilobit\Tests\Architecture;

use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Doctrine\TableName;
use Trilobit\Core\Module\ModuleList;
use Trilobit\Tests\AddOns;
use Trilobit\Tests\Modules;

/**
 * Every table says which module it belongs to, in its name.
 *
 * That is not decoration. A build without Crm still has crm_ tables sitting in
 * the customer's database, and the only thing standing between them and a
 * generated DROP TABLE is a filter that decides, from the name alone, which
 * tables this build is allowed to see. A table whose name does not carry its
 * module is a table that filter cannot place - so the naming rule and the
 * filter are one mechanism, and this is the half of it a test can state.
 *
 * The module a table belongs to is worked out here from the namespace of the
 * entity rather than from the name being checked, so that the two have to
 * agree rather than merely be consistent with each other. The namespace is
 * looked up in the build's own list of modules - plus Core's - rather than
 * read off a segment of the class name, because a module that is described
 * rather than built in has whatever namespace its descriptor gives it. The
 * rules are asked of the declared modules and of the same with an add-on
 * outside src/, which is the case a segment of the name would get wrong.
 */
#[CoversNothing]
final class TablePrefixTest extends TestCase
{
    /** The module every build contains, and the one Core's own tables belong to. */
    private const string ALWAYS_ENABLED = 'core';

    private const string CORE_NAMESPACE = 'Trilobit\\Core';

    /** @return iterable<string, array{ModuleList}> */
    public static function builds(): iterable
    {
        yield 'every declared module' => [Modules::allOn()];
        yield 'every declared module and an add-on' => [AddOns::allOnWithHello()];
    }

    #[DataProvider('builds')]
    public function testEveryTableCarriesThePrefixOfItsModule(ModuleList $modules): void
    {
        $wrong = [];
        foreach (Mapping::ofBuild($modules) as $metadata) {
            // An entity of no module is a stranger, reported on its own below.
            $module = $this->moduleOf($metadata, $modules);
            if ($module === null) {
                continue;
            }

            $expected = TableName::prefixOf($module);
            if (!str_starts_with($metadata->getTableName(), $expected)) {
                $wrong[$metadata->getName()] = sprintf('%s does not start with %s', $metadata->getTableName(), $expected);
            }
        }

        self::assertSame([], $wrong);
    }

    #[DataProvider('builds')]
    public function testTheNameAloneSaysWhichModuleATableBelongsTo(ModuleList $modules): void
    {
        $disagreeing = [];
        foreach (Mapping::ofBuild($modules) as $metadata) {
            $fromTheName = TableName::moduleOf($metadata->getTableName());
            if ($fromTheName !== $this->moduleOf($metadata, $modules)) {
                $disagreeing[$metadata->getName()] = sprintf(
                    '%s reads as module %s',
                    $metadata->getTableName(),
                    $fromTheName ?? 'nothing',
                );
            }
        }

        self::assertSame([], $disagreeing);
    }

    /**
     * The mapping is read from a build with every module of the list switched
     * on, so every entity has to belong to one of them - or to Core, which is
     * not in the list because it cannot be switched off.
     */
    #[DataProvider('builds')]
    public function testEveryEntityBelongsToAModuleOfTheBuildOrToCore(ModuleList $modules): void
    {
        $strangers = [];
        foreach (Mapping::ofBuild($modules) as $metadata) {
            if ($this->moduleOf($metadata, $modules) === null) {
                $strangers[] = $metadata->getName();
            }
        }

        self::assertSame([], $strangers);
    }

    /** The add-on's entity is among them, so the build with it really is a build with it. */
    public function testTheBuildWithTheAddOnMapsItsEntity(): void
    {
        $modules = AddOns::allOnWithHello();
        $ofHello = array_filter(
            Mapping::ofBuild($modules),
            fn(ClassMetadata $metadata): bool => $this->moduleOf($metadata, $modules) === 'hello',
        );

        self::assertSame(['hello_marker'], array_values(array_map(
            static fn(ClassMetadata $metadata): string => $metadata->getTableName(),
            $ofHello,
        )));
    }

    /** There is at least one entity to check; an empty mapping would pass everything above. */
    public function testTheApplicationHasEntities(): void
    {
        self::assertNotSame([], Mapping::ofTheApplication());
    }

    /**
     * The module whose namespace the entity is in - the longest that holds
     * it, so that a module nested in another's namespace would be told apart,
     * were the list ever to allow one - or null when it is in none.
     *
     * @param ClassMetadata<object> $metadata
     */
    private function moduleOf(ClassMetadata $metadata, ModuleList $modules): ?string
    {
        $namespaces = [self::CORE_NAMESPACE => self::ALWAYS_ENABLED];
        foreach ($modules->modules() as $module) {
            $namespaces[$module->namespace()] = $module->name;
        }

        $found = null;
        $longest = -1;
        foreach ($namespaces as $namespace => $name) {
            if (str_starts_with($metadata->getName(), $namespace . '\\') && strlen($namespace) > $longest) {
                $found = $name;
                $longest = strlen($namespace);
            }
        }

        return $found;
    }
}
