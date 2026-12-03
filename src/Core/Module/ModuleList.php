<?php

declare(strict_types=1);

namespace Trilobit\Core\Module;

use Nette\Neon\Neon;

/**
 * Which modules this build is made of.
 *
 * There is one source of truth for that - config/modules.neon - and it is read
 * once, at the very start of the boot. Everything downstream follows from the
 * answer: which configuration files get loaded, which compiler extensions get
 * added, what the manifest the asset build reads says. Nothing later gets to
 * decide again.
 *
 * A list that cannot be read is an exception rather than a default. A build
 * that quietly settles on "no modules, then" starts, answers on the homepage,
 * and is missing the shop - and the first person to notice is a customer.
 */
final readonly class ModuleList
{
    private const string PARAMETER_PATH = 'parameters.trilobit.modules';

    /** Where Core lives, which no module may share; see with(). */
    private const string CORE_DIRECTORY = 'src/Core';

    private const string CORE_NAMESPACE = 'Trilobit\\Core';

    /**
     * @param array<string, Module> $modules sorted by name
     * @param array<string, bool> $enabled sorted by name, the same keys
     */
    private function __construct(
        private array $modules,
        private array $enabled,
        private string $rootDirectory,
    ) {}

    /**
     * Built-in modules, by name; see Module::named(). A module that is not
     * built in joins the list through with().
     *
     * @param array<string, bool> $modules name => switched on
     */
    public static function of(array $modules, string $rootDirectory): self
    {
        $descriptors = [];
        foreach (array_keys($modules) as $name) {
            $descriptors[$name] = Module::named($name, $rootDirectory);
        }

        ksort($descriptors);
        ksort($modules);

        return new self($descriptors, $modules, $rootDirectory);
    }

    public static function fromNeon(string $file, string $rootDirectory): self
    {
        if (!is_file($file)) {
            throw new \RuntimeException(sprintf(
                'There is no %s, so this build does not say which modules it is made of.',
                $file,
            ));
        }

        $declared = Neon::decodeFile($file);
        $declared = is_array($declared) ? ($declared['parameters'] ?? null) : null;
        $declared = is_array($declared) ? ($declared['trilobit'] ?? null) : null;
        $declared = is_array($declared) ? ($declared['modules'] ?? null) : null;

        if (!is_array($declared)) {
            throw new \RuntimeException(sprintf('%s has no %s.', $file, self::PARAMETER_PATH));
        }

        $modules = [];
        foreach ($declared as $name => $enabled) {
            if (!is_string($name)) {
                throw new \RuntimeException(sprintf('%s in %s is not a module name.', var_export($name, true), $file));
            }

            // Coercion is refused rather than applied. In NEON `crm: no` is the
            // string "no", which reads as false to a person and as true to
            // anything that coerces - and that is the one mistake in this file
            // that would ship a module nobody meant to ship.
            if (!is_bool($enabled)) {
                throw new \RuntimeException(sprintf(
                    "%s in %s says '%s: %s'; a module is either true or false.",
                    self::PARAMETER_PATH,
                    $file,
                    $name,
                    get_debug_type($enabled),
                ));
            }

            $modules[$name] = $enabled;
        }

        return self::of($modules, $rootDirectory);
    }

    /**
     * The same list with one more module in it, switched on or not.
     *
     * The way a module that is not built in - one described rather than named
     * - joins a build. A second module of a name already listed is refused:
     * the name is the prefix of its services and of its tables, so two of them
     * would be two modules writing into one another, and which one wins is not
     * a question this list gets to answer quietly. A module described against
     * another checkout is refused too, because every tool reads a module as a
     * path under the one root this list is a list of.
     *
     * So is a module that would share a directory or a namespace with one
     * already listed, or with Core - the same one, one inside the other or one
     * around the other. Presenters are scanned, entities mapped and migrations
     * run by directory and by namespace, so two modules overlapping in either
     * would each pick up part of the other. Only a whole segment counts:
     * addons/greeting is beside addons/greet, not inside it.
     */
    public function with(Module $module, bool $enabled): self
    {
        if (isset($this->modules[$module->name])) {
            throw new \InvalidArgumentException(sprintf(
                "There already is a module called '%s' in this build; a module name is the prefix of its services and its tables, so it can belong to one module only.",
                $module->name,
            ));
        }

        if ($module->rootDirectory() !== $this->rootDirectory) {
            throw new \InvalidArgumentException(sprintf(
                "Module '%s' is described against %s, but this build is of %s.",
                $module->name,
                $module->rootDirectory(),
                $this->rootDirectory,
            ));
        }

        $taken = [
            ...array_map(
                static fn(Module $listed): array => [$listed->relativeDirectory(), $listed->namespace()],
                $this->modules,
            ),
            'Core' => [self::CORE_DIRECTORY, self::CORE_NAMESPACE],
        ];
        foreach ($taken as $name => [$directory, $namespace]) {
            $whom = $name === 'Core' ? 'Core' : sprintf("module '%s'", $name);

            if ($this->overlaps($module->relativeDirectory(), $directory, '/')) {
                throw new \InvalidArgumentException(sprintf(
                    "Module '%s' lives in %s, which overlaps %s in %s; two modules cannot share a directory or sit one inside the other.",
                    $module->name,
                    $module->relativeDirectory(),
                    $whom,
                    $directory,
                ));
            }

            if ($this->overlaps($module->namespace(), $namespace, '\\')) {
                throw new \InvalidArgumentException(sprintf(
                    "Module '%s' has the namespace %s, which overlaps %s in %s; two modules cannot share a namespace or sit one under the other.",
                    $module->name,
                    $module->namespace(),
                    $whom,
                    $namespace,
                ));
            }
        }

        $modules = [...$this->modules, $module->name => $module];
        $enabledFlags = [...$this->enabled, $module->name => $enabled];
        ksort($modules);
        ksort($enabledFlags);

        return new self($modules, $enabledFlags, $this->rootDirectory);
    }

    public function rootDirectory(): string
    {
        return $this->rootDirectory;
    }

    /**
     * Whether $one and $other are the same path, or one is a whole-segment
     * prefix of the other. Without regard to case: the filesystem a checkout
     * most often sits on does not tell addons/hello from addons/Hello, and
     * PHP does not tell Example\hello from Example\Hello.
     */
    private function overlaps(string $one, string $other, string $separator): bool
    {
        $one = strtolower($one);
        $other = strtolower($other);

        return $one === $other
            || str_starts_with($one, $other . $separator)
            || str_starts_with($other, $one . $separator);
    }

    /**
     * Names and switches only, which is what the boot hands the container as
     * a static parameter and what the container's own list (core.modules) is
     * put together again from - with of(), so as built-in modules. A described
     * module has no way into that second list yet.
     *
     * @return array<string, bool> every declared module, switched on or not
     */
    public function all(): array
    {
        return $this->enabled;
    }

    /**
     * Every module in the list as its descriptor, switched on or not, so that
     * a caller can ask each one what it is - built in or described.
     *
     * @return list<Module>
     */
    public function modules(): array
    {
        return array_values($this->modules);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->modules);
    }

    public function isEnabled(string $name): bool
    {
        return $this->enabled[$name] ?? false;
    }

    /** @return list<string> */
    public function enabledNames(): array
    {
        return array_keys(array_filter($this->enabled));
    }

    /** @return list<Module> */
    public function enabled(): array
    {
        return array_values(array_filter(
            $this->modules,
            fn(Module $module): bool => $this->enabled[$module->name],
        ));
    }
}
