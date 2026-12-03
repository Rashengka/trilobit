<?php

declare(strict_types=1);

namespace Trilobit\Tests\Integration\Module;

use Nette\InvalidArgumentException;
use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tracy\Debugger;
use Trilobit\Core\Bootstrap;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleList;
use Trilobit\Tests\Boot;
use Trilobit\Tests\Fixtures\ModuleConfig\Hello\HelloExtension;

/**
 * A module's file is the module's because the module says so, not because of
 * where the file is.
 *
 * A descriptor may name any file inside the module's directory, including one
 * the boot also loads for everybody - config/common.neon, for a module
 * described at `config`. Were the boot to recognise module files by their
 * path, that shared file would be read as the module's wherever it appears in
 * the list, and `%module.dir%` in it would quietly mean that module's
 * directory in a file where it has to mean nothing. Read as the shared file,
 * it stops the build on an unknown parameter, as the placeholder does in every
 * file that is not a module's own.
 *
 * The root is a directory of its own for the same reason as in
 * Trilobit\Tests\Integration\FreshCheckoutTest: the shared file under test is
 * written for this test, and this checkout's is not this test's to change.
 */
#[CoversClass(Bootstrap::class)]
final class ASharedFileIsNeverReadAsAModulesTest extends TestCase
{
    private string $root;

    private ?string $logDirectory;

    /** @var array<string, string> */
    private array $editorMapping;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/trilobit-shared-file-' . bin2hex(random_bytes(6));
        FileSystem::write($this->root . '/config/common.neon', "parameters:\n    where: %module.dir%\n");
        FileSystem::write($this->root . '/config/services.neon', "parameters:\n");
        // The framework scans the application's own presenters from here.
        FileSystem::createDir($this->root . '/src/Core');

        $this->logDirectory = Debugger::$logDirectory;
        $this->editorMapping = Debugger::$editorMapping;
    }

    protected function tearDown(): void
    {
        Debugger::$logDirectory = $this->logDirectory;
        Debugger::$editorMapping = $this->editorMapping;
        FileSystem::delete($this->root);
    }

    public function testAModuleWhoseFileIsTheCommonOneDoesNotMakeTheCommonOneItsOwn(): void
    {
        $modules = ModuleList::of([], $this->root)->with(
            Module::described('hello', $this->root, 'config', 'Trilobit\Tests\Fixtures\ModuleConfig\Hello', HelloExtension::class, 'common.neon'),
            true,
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Missing parameter 'module.dir'");

        Boot::container($modules);
    }
}
