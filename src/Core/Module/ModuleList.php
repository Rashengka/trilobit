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
     * Directories of the checkout that are something already, which no
     * module may share, sit inside or sit around; see with().
     */
    private const array OCCUPIED_DIRECTORIES = ['config', 'var', 'www'];

    /**
     * Where Composer installs packages. A module may be one of them, in a
     * package's own directory two levels under it, so vendor/ itself, what is
     * around it and a directory one level under it - a vendor's whole
     * namespace of packages - are refused.
     */
    private const string DEPENDENCY_DIRECTORY = 'vendor';

    /** The keys of one module in the static parameter; see toParameter(). */
    private const array PARAMETER_KEYS = [
        'enabled' => 'bool',
        'builtIn' => 'bool',
        'directory' => 'string',
        'namespace' => 'string',
        'extension' => 'string',
        'config' => 'string',
    ];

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
     * The list toParameter() was made from, made again through with(), so
     * every check a module and a list make is made again - at compile time,
     * where a wrong value stops the build with a sentence, rather than later.
     *
     * The shape is checked strictly: a module with a key missing, a key
     * nobody reads or a value of another type is refused rather than read as
     * far as it goes, because a value read as far as it goes is a module put
     * together from part of what it said.
     */
    public static function fromParameter(mixed $value, string $rootDirectory): self
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException(sprintf(
                "The parameter 'modules' has to map every module's name to its switch and its descriptor; it is %s.",
                get_debug_type($value),
            ));
        }

        $list = self::of([], $rootDirectory);
        foreach ($value as $name => $entry) {
            if (!is_string($name)) {
                throw new \InvalidArgumentException(sprintf(
                    "The parameter 'modules' lists a module under %s, which is not a module name.",
                    var_export($name, true),
                ));
            }

            if (!is_array($entry)) {
                throw new \InvalidArgumentException(sprintf(
                    "The parameter 'modules' says '%s' is %s; a module is its switch and its descriptor (%s).",
                    $name,
                    get_debug_type($entry),
                    implode(', ', array_keys(self::PARAMETER_KEYS)),
                ));
            }

            $missing = array_diff_key(self::PARAMETER_KEYS, $entry);
            $unknown = array_diff_key($entry, self::PARAMETER_KEYS);
            if ($missing !== [] || $unknown !== []) {
                throw new \InvalidArgumentException(sprintf(
                    "The parameter 'modules' describes '%s' with %s; a module is described by exactly %s.",
                    $name,
                    implode('; ', [
                        ...($missing === [] ? [] : ['no ' . implode(', ', array_keys($missing))]),
                        ...($unknown === [] ? [] : ['the unknown ' . implode(', ', array_map(strval(...), array_keys($unknown)))]),
                    ]),
                    implode(', ', array_keys(self::PARAMETER_KEYS)),
                ));
            }

            foreach (self::PARAMETER_KEYS as $key => $type) {
                if (get_debug_type($entry[$key]) !== $type) {
                    throw new \InvalidArgumentException(sprintf(
                        "The parameter 'modules' gives '%s' a %s of type %s; it has to be %s.",
                        $name,
                        $key,
                        get_debug_type($entry[$key]),
                        $type,
                    ));
                }
            }

            /** @var array{enabled: bool, builtIn: bool, directory: string, namespace: string, extension: string, config: string} $entry */
            $enabled = $entry['enabled'];
            unset($entry['enabled']);

            $list = $list->with(Module::fromParameter($name, $rootDirectory, $entry), $enabled);
        }

        return $list;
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
     *
     * The same holds for the directories of the checkout that are something
     * already - its configuration, what the build writes and what the web
     * server serves. vendor/ is taken as itself and one level down: a
     * package Composer installed is a directory of its own two levels under
     * it, vendor/<vendor>/<package>, and a module may be one.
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

        foreach ([...self::OCCUPIED_DIRECTORIES, self::DEPENDENCY_DIRECTORY] as $occupied) {
            $refused = $occupied === self::DEPENDENCY_DIRECTORY
                ? $this->overlaps($module->relativeDirectory(), $occupied, '/', inside: false)
                    || (substr_count($module->relativeDirectory(), '/') === 1
                        && $this->overlaps($module->relativeDirectory(), $occupied, '/'))
                : $this->overlaps($module->relativeDirectory(), $occupied, '/');
            if ($refused) {
                throw new \InvalidArgumentException(sprintf(
                    "Module '%s' lives in %s, which overlaps %s; that directory is the checkout's own, and a module %s.",
                    $module->name,
                    $module->relativeDirectory(),
                    $occupied,
                    $occupied === self::DEPENDENCY_DIRECTORY
                        ? 'installed by Composer lives in a package\'s own directory under it, vendor/<vendor>/<package>'
                        : 'can neither share it nor sit inside it or around it',
                ));
            }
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
     * prefix of the other - or, with $inside false, whether they are the same
     * or $one is around $other, with $one inside $other allowed. Without
     * regard to case: the filesystem a checkout most often sits on does not
     * tell addons/hello from addons/Hello, and PHP does not tell
     * Example\hello from Example\Hello.
     */
    private function overlaps(string $one, string $other, string $separator, bool $inside = true): bool
    {
        $one = strtolower($one);
        $other = strtolower($other);

        return $one === $other
            || ($inside && str_starts_with($one, $other . $separator))
            || str_starts_with($other, $one . $separator);
    }

    /**
     * What the boot hands the container as the static parameter `modules`,
     * and what the container's own list (core.modules) is made from again
     * with fromParameter(): every module, switched on or not, with its switch
     * and its whole descriptor. Being a static parameter, it is part of the
     * compiled container's cache key, so two builds that differ in where a
     * module lives or what it is called by are two containers.
     *
     * @return array<string, array{enabled: bool, builtIn: bool, directory: string, namespace: string, extension: string, config: string}>
     */
    public function toParameter(): array
    {
        $parameter = [];
        foreach ($this->modules as $name => $module) {
            $parameter[$name] = ['enabled' => $this->enabled[$name], ...$module->toParameter()];
        }

        return $parameter;
    }

    /**
     * The same modules, every one of them switched on and each still the
     * module it was: a described one stays described.
     */
    public function allSwitchedOn(): self
    {
        return new self($this->modules, array_fill_keys(array_keys($this->modules), true), $this->rootDirectory);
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
