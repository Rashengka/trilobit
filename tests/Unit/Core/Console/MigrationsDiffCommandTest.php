<?php

declare(strict_types=1);

namespace Trilobit\Tests\Unit\Core\Console;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Console\MigrationsDiffCommand;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleList;

/**
 * Which tables a generated migration is allowed to touch, worked out from the
 * namespace it is being generated into.
 *
 * Doctrine's own --namespace decides where the file is written and nothing
 * else: asked for a migration in one module's namespace it happily writes
 * every table in the mapping into it, which in a build with several modules
 * means one module's migration creating another one's tables. The build that
 * then switches that module off runs a migration for it anyway.
 *
 * So the namespace picks the filter as well, and the filter is a table prefix:
 * the namespace is looked up among the modules of the build, and the module
 * whose migrations it is gives its name.
 */
#[CoversClass(MigrationsDiffCommand::class)]
final class MigrationsDiffCommandTest extends TestCase
{
    private const string ROOT = '/opt/app';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function namespaces(): iterable
    {
        yield 'core' => ['Trilobit\Core\Migrations', '/^core_/'];
        yield 'a built-in module' => ['Trilobit\Shop\Migrations', '/^shop_/'];
        yield 'a built-in module that is switched off' => ['Trilobit\Cms\Migrations', '/^cms_/'];
        // A described module's migrations are in its own namespace, which
        // says nothing about its name; the list does.
        yield 'a described module' => ['Example\Greeting\Migrations', '/^hello_/'];
        // PHP does not tell the two apart in a namespace, and neither does
        // the directory a migration is written to on most checkouts.
        yield 'a described module in other letters' => ['example\greeting\MIGRATIONS', '/^hello_/'];
        yield 'core in other letters' => ['trilobit\core\migrations', '/^core_/'];
    }

    #[DataProvider('namespaces')]
    public function testTheNamespaceDecidesWhichTablesTheDiffMaySee(string $namespace, string $expected): void
    {
        self::assertSame($expected, MigrationsDiffCommand::filterFor($namespace, $this->modules()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namespacesThatNameNoModule(): iterable
    {
        yield 'empty' => [''];
        yield 'somebody else\'s' => ['App\Migrations'];
        yield 'not a migrations namespace' => ['Trilobit\Shop\Domain'];
        yield 'no module in it' => ['Trilobit\Migrations'];
        yield 'deeper than the rule' => ['Trilobit\Shop\Migrations\Old'];
        yield 'a module this build does not list' => ['Trilobit\Blog\Migrations'];
        yield 'where a described module would be by convention' => ['Trilobit\Hello\Migrations'];
        yield 'with a trailing newline' => ["Trilobit\\Shop\\Migrations\n"];
    }

    /**
     * A namespace the list cannot place has to be refused rather than guessed
     * at. Guessing here would mean a diff with no filter, which is the
     * behaviour this command exists to prevent.
     */
    #[DataProvider('namespacesThatNameNoModule')]
    public function testANamespaceThatNamesNoModuleIsRefused(string $namespace): void
    {
        self::assertNull(MigrationsDiffCommand::filterFor($namespace, $this->modules()));
    }

    private function modules(): ModuleList
    {
        return ModuleList::of(['shop' => true, 'cms' => false], self::ROOT)->with(
            Module::described('hello', self::ROOT, 'addons/greeting', 'Example\Greeting', 'Example\Greeting\GreetingExtension'),
            true,
        );
    }
}
