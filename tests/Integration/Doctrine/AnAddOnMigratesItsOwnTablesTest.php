<?php

declare(strict_types=1);

namespace Trilobit\Tests\Integration\Doctrine;

use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Generator\Exception\NoChangesDetected;
use Nette\DI\Container;
use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Console\MigrationsDiffCommand;
use Trilobit\Core\Module\ModuleList;
use Trilobit\Tests\AddOns;
use Trilobit\Tests\Boot;
use Trilobit\Tests\Database;
use Trilobit\Tests\Migrations;
use Trilobit\Tests\Modules;

/**
 * A module outside src/, in a namespace of its own, brings its tables the way
 * a built-in module does: its migrations run when it is switched on, and only
 * then, and what they make is what its mapping says.
 *
 * The module is tests/Fixtures/addons/hello; its one table is hello_marker.
 */
#[CoversNothing]
final class AnAddOnMigratesItsOwnTablesTest extends TestCase
{
    private const string TABLE = 'hello_marker';

    private string $schema = '';

    private string $probeDirectory = '';

    protected function setUp(): void
    {
        $this->schema = Database::schemaFor(self::class);
        $this->probeDirectory = sys_get_temp_dir() . '/trilobit-addon-diff-' . bin2hex(random_bytes(6));
        FileSystem::createDir($this->probeDirectory);
    }

    protected function tearDown(): void
    {
        if ($this->probeDirectory !== '') {
            FileSystem::delete($this->probeDirectory);
        }

        if ($this->schema !== '') {
            Database::drop($this->schema);
        }
    }

    public function testABuildWithItMakesItsTable(): void
    {
        Migrations::run(Boot::container(AddOns::allOnWithHello()));

        self::assertSame([self::TABLE], $this->tablesOfHello());
    }

    public function testABuildWithoutItMakesNoneOfItsTables(): void
    {
        Migrations::run(Boot::container(Modules::allOn()));

        self::assertSame([], $this->tablesOfHello());
    }

    /**
     * After its migrations have run, its mapping and its tables agree: the
     * generator, restricted to its tables as migrations:diff restricts it,
     * finds nothing to write.
     */
    public function testAfterMigratingItsMappingAndItsTablesAgree(): void
    {
        $with = Boot::container(AddOns::allOnWithHello());
        Migrations::run($with);

        self::assertNull($this->migrationGeneratedBy($with));
    }

    /**
     * The comparison above sees the add-on's mapping at all: in a database
     * that never had it switched on, the same comparison writes its table.
     * Without this, a comparison blind to the add-on would pass the test
     * above.
     */
    public function testBeforeMigratingTheComparisonWouldMakeItsTable(): void
    {
        Migrations::run(Boot::container(Modules::allOn()));

        $generated = $this->migrationGeneratedBy(Boot::container(AddOns::allOnWithHello()));

        self::assertNotNull($generated, 'the comparison does not see the add-on\'s mapping');
        self::assertStringContainsString('CREATE TABLE ' . self::TABLE, $generated);
    }

    /** @return list<string> */
    private function tablesOfHello(): array
    {
        return array_values(array_filter(
            Database::tablesIn($this->schema),
            static fn(string $table): bool => str_starts_with($table, 'hello_'),
        ));
    }

    /**
     * The source of the migration the generator writes for the add-on in
     * $build, or null when it finds nothing to write. Written into a directory
     * of its own, never the add-on's.
     */
    private function migrationGeneratedBy(Container $build): ?string
    {
        $filter = MigrationsDiffCommand::filterFor(AddOns::HELLO_NAMESPACE . '\Migrations', $build->getByType(ModuleList::class));
        self::assertNotNull($filter, 'migrations:diff does not know the add-on\'s migrations');

        $factory = $build->getByType(DependencyFactory::class);
        $factory->getConfiguration()->addMigrationsDirectory(self::class, $this->probeDirectory);

        try {
            $path = $factory->getDiffGenerator()->generate(self::class . '\VersionUnderTest', $filter);
        } catch (NoChangesDetected) {
            return null;
        }

        return FileSystem::read($path);
    }
}
