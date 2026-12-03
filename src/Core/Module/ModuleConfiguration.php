<?php

declare(strict_types=1);

namespace Trilobit\Core\Module;

use Nette\DI\Config\Loader;

/**
 * A module's configuration file, read the way the boot reads every other
 * configuration file, except that it may name its own directory.
 *
 * In a module's file `%module.dir%` means that module's directory, absolute.
 * It is what lets the file say where its presenters, its entities and its
 * migrations are without saying where the module itself is - which a built-in
 * module could afford to, and a module living under addons/ or vendor/ cannot,
 * because its file does not know which of them it was put in.
 *
 * It looks like a parameter and is not one. Parameters are global to the
 * container, so one called `module.dir` would hold one directory for every
 * module at once. The file is therefore read here, with the framework's own
 * loader - so `includes` keep working, and an included file may use the
 * placeholder as well - and the placeholder is replaced in the array the
 * loader returns, before the framework sees it. What the boot hands the
 * framework is that array, and the framework never meets the placeholder.
 *
 * Two places where it does meet it, and fails loudly when it does:
 *
 * - **Inside a NEON entity** - `Foo(%module.dir%/x)` - the placeholder is not
 *   replaced. Only strings are: an entity arrives from the loader as an object
 *   and is left exactly as it came. It then reaches the compiler, which reads
 *   `%module.dir%` as the parameter `dir` of a parameter `module` nobody
 *   defined, and stops the build saying so. Write the path as a parameter of
 *   the module's own and pass that, or pass the module's extension the value.
 * - **In any file that is not a module's own** - config/common.neon,
 *   config/local.neon - it means nothing, for the same reason and with the
 *   same failure.
 *
 * Only the exact text `%module.dir%` is replaced, in keys and in values, as
 * deep as the array goes. Numbers, booleans and null are left as they are.
 */
final readonly class ModuleConfiguration
{
    public const string PLACEHOLDER = '%module.dir%';

    /**
     * @param list<array<string, mixed>> $sections
     * @param list<string> $files
     */
    private function __construct(
        private array $sections,
        private array $files,
    ) {}

    /**
     * @param array<string, mixed> $parameters what a path in the file's
     *     `includes` may name besides `%module.dir%` - the boot passes every
     *     static parameter of the configurator, the framework's defaults
     *     included, which is what the framework's loader is given for every
     *     other file
     */
    public static function load(Module $module, array $parameters = []): self
    {
        $directory = $module->directory();

        $loader = new Loader();
        $loader->setParameters([...$parameters, 'module' => ['dir' => $directory]]);

        // Merged by the compiler rather than here, one section after another,
        // which is how the framework itself hands it a file with includes.
        $sections = [];
        foreach ($loader->load($module->configFile(), merge: false) as $section) {
            if (!is_array($section)) {
                throw new \LogicException(sprintf('The loader read %s as something other than sections.', $module->configFile()));
            }

            /** @var array<string, mixed> $replaced a section is keyed by the names of what it configures */
            $replaced = self::replace($section, $directory);
            $sections[] = $replaced;
        }

        return new self($sections, array_values($loader->getDependencies()));
    }

    /**
     * What the file and the files it includes say, in the order the compiler
     * takes them: what an included file says first, and the file itself last,
     * so that it wins.
     *
     * @return list<array<string, mixed>>
     */
    public function sections(): array
    {
        return $this->sections;
    }

    /**
     * The file and every file it includes, for the compiler to watch: a
     * container compiled in debug mode is compiled again when one of them
     * changes, as it is when a file handed over by path does.
     *
     * @return list<string>
     */
    public function files(): array
    {
        return $this->files;
    }

    /**
     * @param array<mixed> $section
     * @return array<mixed>
     */
    private static function replace(array $section, string $directory): array
    {
        // Escaped as the framework escapes the values it is given rather than
        // reads: a directory holding a `%` would otherwise be read as the
        // start of a parameter once the compiler expands the file.
        $escaped = str_replace('%', '%%', $directory);

        $replaced = [];
        foreach ($section as $key => $value) {
            if (is_string($key)) {
                $key = str_replace(self::PLACEHOLDER, $escaped, $key);
            }

            if (is_string($value)) {
                $value = str_replace(self::PLACEHOLDER, $escaped, $value);
            } elseif (is_array($value)) {
                $value = self::replace($value, $directory);
            }

            $replaced[$key] = $value;
        }

        return $replaced;
    }
}
