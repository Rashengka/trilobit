<?php

declare(strict_types=1);

namespace Trilobit\Tests\Unit\Core\Module;

use Nette\DI\Definitions\Statement;
use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleConfiguration;

/**
 * A module's configuration file as the boot hands it to the framework: read
 * by the framework's own loader, with `%module.dir%` replaced by the module's
 * directory in every string, key or value, and in nothing else.
 */
#[CoversClass(ModuleConfiguration::class)]
final class ModuleConfigurationTest extends TestCase
{
    private string $temporary;

    private string $root;

    protected function setUp(): void
    {
        $this->temporary = sys_get_temp_dir() . '/trilobit-module-config-' . bin2hex(random_bytes(6));
        $this->root = $this->temporary;
    }

    protected function tearDown(): void
    {
        FileSystem::delete($this->temporary);
    }

    public function testThePlaceholderBecomesTheModulesDirectoryInKeysAndValues(): void
    {
        $this->file('config/services.neon', <<<'NEON'
            application:
                scanDirs:
                    - %module.dir%/Presentation
            nettrine.migrations:
                directories:
                    'Example\Hello\Migrations': %module.dir%/Migrations
            parameters:
                '%module.dir%': key
                sentence: 'in %module.dir% and again in %module.dir%'
                other: %rootDir%/var
                count: 3
                on: true
                nothing: null
            NEON);

        $directory = $this->root . '/addons/hello';

        self::assertSame(
            [[
                'application' => ['scanDirs' => [$directory . '/Presentation']],
                'nettrine.migrations' => ['directories' => ['Example\Hello\Migrations' => $directory . '/Migrations']],
                'parameters' => [
                    $directory => 'key',
                    'sentence' => 'in ' . $directory . ' and again in ' . $directory,
                    'other' => '%rootDir%/var',
                    'count' => 3,
                    'on' => true,
                    'nothing' => null,
                ],
            ]],
            ModuleConfiguration::load($this->module())->sections(),
        );
    }

    /**
     * Included files are read by the framework's loader as they always were,
     * the include path may itself use the placeholder, and what they say is
     * replaced the same way. They come first, so that the file including them
     * wins a repeated key, as it does when the framework reads it.
     */
    public function testAnIncludedFileIsReadTheSameWayAndComesFirst(): void
    {
        $this->file('config/services.neon', "includes:\n    - %module.dir%/config/included.neon\nparameters:\n    own: %module.dir%/own\n");
        $this->file('config/included.neon', "parameters:\n    included: %module.dir%/included\n");

        $configuration = ModuleConfiguration::load($this->module());
        $directory = $this->root . '/addons/hello';

        self::assertSame(
            [
                ['parameters' => ['included' => $directory . '/included']],
                ['parameters' => ['own' => $directory . '/own']],
            ],
            $configuration->sections(),
        );
        self::assertSame(
            [$directory . '/config/services.neon', $directory . '/config/included.neon'],
            $configuration->files(),
            'both files are handed to the compiler to watch',
        );
    }

    /**
     * Only strings are replaced. An entity arrives from the loader as an
     * object and is handed on exactly as it came, so the placeholder inside
     * it reaches the compiler - which reads it as a parameter nobody defined
     * and stops the build. Documented on the class; asserted here so that the
     * documentation cannot drift from what happens.
     */
    public function testAPlaceholderInsideAnEntityIsLeftForTheCompilerToRefuse(): void
    {
        $this->file('config/services.neon', "services:\n    - Example\\Hello\\Thing(%module.dir%/x)\n");

        $sections = ModuleConfiguration::load($this->module())->sections();
        $services = $sections[0]['services'] ?? null;
        self::assertIsArray($services);
        $entity = $services[0] ?? null;

        self::assertInstanceOf(Statement::class, $entity);
        self::assertSame(['%module.dir%/x'], $entity->arguments);
    }

    /**
     * The framework expands what it reads, so a `%` in the directory itself
     * would be taken for the start of a parameter. It is escaped the way the
     * framework escapes values it is given rather than reads.
     */
    public function testAPercentSignInTheDirectoryIsEscaped(): void
    {
        $this->root .= '/100%';
        $this->file('config/services.neon', "parameters:\n    own: %module.dir%/own\n");

        self::assertSame(
            [['parameters' => ['own' => str_replace('%', '%%', $this->root) . '/addons/hello/own']]],
            ModuleConfiguration::load($this->module())->sections(),
        );
    }

    private function module(): Module
    {
        return Module::described('hello', $this->root, 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension');
    }

    private function file(string $path, string $contents): void
    {
        FileSystem::write($this->root . '/addons/hello/' . $path, $contents);
    }
}
