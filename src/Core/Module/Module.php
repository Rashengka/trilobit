<?php

declare(strict_types=1);

namespace Trilobit\Core\Module;

use Nette\DI\CompilerExtension;

/**
 * One module, as a descriptor: what it is called, where it lives, which
 * namespace its classes are in, which configuration file the boot loads for
 * it and which compiler extension registers it.
 *
 * Core works with a module through this and through nothing else. It holds no
 * list of module names, no map from a name to a class and no branch on one
 * being enabled; it asks the descriptor, and the answer is the same kind of
 * answer for the fourth module somebody writes as for the first three.
 *
 * There are two ways to come by one. A built-in module - one that ships in
 * this repository under src/ - is declared by a single word in
 * config/modules.neon, and everything else follows from that word by
 * convention; see named(). A module that does not live under src/ cannot be
 * found by that convention, so it is described instead: every value is given,
 * checked once, and from then on answered as given; see described(). Nothing
 * downstream asks which of the two a module is, with one exception that is the
 * point of asking: the suite building every combination of modules builds
 * them for the built-in ones only; see isBuiltIn().
 *
 * The name is more than a label. It is the prefix of the module's services in
 * the container and the prefix of its tables in the database (see
 * Trilobit\Core\Doctrine\TableName::prefixOf()), which is why the list refuses
 * a second module of a name it already has rather than merging the two.
 */
final readonly class Module
{
    /** Where a built-in module keeps its configuration, and where a described one does unless it says otherwise. */
    public const string DEFAULT_CONFIG_FILE = 'config/services.neon';

    /**
     * A module name is one lower-case word, because it becomes a service
     * prefix, a table prefix and - for a built-in module - a directory name and
     * a namespace segment at once. Refusing anything else here is cheaper than
     * discovering half way through a compile that a name was a path fragment.
     */
    private const string NAME_PATTERN = '#^[a-z][a-z0-9]*\z#';

    /**
     * Names something other than a module already answers to: Core's
     * service and table prefix, the application's, and the style guide's
     * segment of an address. A module of one of them would be registered
     * over what is there.
     */
    private const array RESERVED_NAMES = ['core', 'app', 'styleguide'];

    /**
     * One segment of a path inside a directory. The path is written one way
     * only: segments joined by a single forward slash, none of them empty, `.`
     * or `..`, and no drive. Anything else either leaves the directory or names
     * the same place a second way, and a module some tools find under one
     * spelling and others under another is a module half of them do not find.
     */
    private const string SEGMENT_PATTERN = '#^[A-Za-z0-9_][A-Za-z0-9_.-]*\z#';

    /** A namespace or a class name, written without the leading separator. */
    private const string PHP_NAME_PATTERN = '#^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*(?:\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)*\z#';

    /**
     * @param string $relativeDirectory relative to $rootDirectory
     * @param string $configFile relative to the module's own directory
     */
    private function __construct(
        public string $name,
        private string $rootDirectory,
        private string $relativeDirectory,
        private string $namespace,
        private string $extensionClass,
        private string $configFile,
        private bool $builtIn,
    ) {}

    /**
     * A built-in module, everything about which follows from its name by the
     * convention every module under src/ keeps: `blog` lives in src/Blog, its
     * classes are in Trilobit\Blog, its configuration is
     * src/Blog/config/services.neon and it is registered by
     * Trilobit\Blog\DI\BlogExtension. Nothing about it is configured twice.
     */
    public static function named(string $name, string $rootDirectory): self
    {
        self::assertName($name);

        $label = ucfirst($name);
        $namespace = 'Trilobit\\' . $label;

        return new self(
            $name,
            $rootDirectory,
            'src/' . $label,
            $namespace,
            $namespace . '\DI\\' . $label . 'Extension',
            self::DEFAULT_CONFIG_FILE,
            true,
        );
    }

    /**
     * A module that says where it is rather than having it derived.
     *
     * Every value is checked here, once and loudly, so that a mistake in a
     * descriptor is a sentence at the start of the boot rather than a missing
     * service half way through a compile. The directory has to be inside the
     * root, because every tool - the boot, the asset build, the stylesheet,
     * the architecture rules - sees a module as one path from the root; a
     * module that does not ship in src/ lives under addons/ or vendor/.
     *
     * The check is on the path as written, not on where it leads. A symlink
     * or a mount under the root that points to a tree outside it is accepted
     * on purpose: that is how an add-on kept in a repository of its own is
     * put into a checkout, and every tool still reaches it by the one path
     * under the root. Whether it overlaps another module is checked by the
     * list it joins; see ModuleList::with().
     *
     * @param string $relativeDirectory relative to $rootDirectory, e.g. "addons/hello"
     * @param string $configFile relative to the module's own directory
     */
    public static function described(
        string $name,
        string $rootDirectory,
        string $relativeDirectory,
        string $namespace,
        string $extensionClass,
        string $configFile = self::DEFAULT_CONFIG_FILE,
    ): self {
        self::assertName($name);
        self::assertInside($name, 'directory', $relativeDirectory, 'the root');
        self::assertInside($name, 'configuration file', $configFile, 'its directory');
        self::assertPhpName($name, 'namespace', $namespace);
        self::assertPhpName($name, 'extension class', $extensionClass);

        // The extension is registered under this module's name. One named
        // from outside its namespace - another module's, say - would register
        // that module under this one's prefix, switched on or not. Compared
        // without regard to case, as PHP compares class names.
        if (!str_starts_with(strtolower($extensionClass), strtolower($namespace) . '\\')) {
            throw new \InvalidArgumentException(sprintf(
                "The extension class of module '%s' is %s, which is not in the module's namespace %s; a module is registered by a class of its own.",
                $name,
                $extensionClass,
                $namespace,
            ));
        }

        return new self($name, $rootDirectory, $relativeDirectory, $namespace, $extensionClass, $configFile, false);
    }

    /**
     * The module as the boot hands it to the container in the static
     * parameter `modules`: everything it was described by, as written - the
     * directory relative to the root, the configuration file relative to the
     * module. A built-in module carries the values its name leads to, so the
     * parameter says the same thing about every module, and two builds that
     * differ in where a module lives differ in it.
     *
     * @return array{builtIn: bool, directory: string, namespace: string, extension: string, config: string}
     */
    public function toParameter(): array
    {
        return [
            'builtIn' => $this->builtIn,
            'directory' => $this->relativeDirectory,
            'namespace' => $this->namespace,
            'extension' => $this->extensionClass,
            'config' => $this->configFile,
        ];
    }

    /**
     * The module toParameter() was made from, made the same way again: a
     * built-in one by its name, a described one by its descriptor, so every
     * check either of them makes is made again. A module said to be built in
     * whose values are not the ones its name leads to is refused rather than
     * put back where the name leads.
     *
     * @param array{builtIn: bool, directory: string, namespace: string, extension: string, config: string} $value
     */
    public static function fromParameter(string $name, string $rootDirectory, array $value): self
    {
        if (!$value['builtIn']) {
            return self::described(
                $name,
                $rootDirectory,
                $value['directory'],
                $value['namespace'],
                $value['extension'],
                $value['config'],
            );
        }

        // Compared regardless of the order of the keys: a configuration file
        // merged into the parameter may hand them back in another one.
        $module = self::named($name, $rootDirectory);
        $expected = $module->toParameter();
        ksort($expected);
        ksort($value);
        if ($expected !== $value) {
            throw new \InvalidArgumentException(sprintf(
                "Module '%s' is said to be built in, but is described as something other than what its name leads to (%s in %s); a module that does not follow the convention is described, not built in.",
                $name,
                $module->namespace,
                $module->relativeDirectory,
            ));
        }

        return $module;
    }

    /**
     * Whether this module ships in this repository under src/ and is found by
     * the convention named() keeps, rather than being described.
     */
    public function isBuiltIn(): bool
    {
        return $this->builtIn;
    }

    /**
     * The name as the built-in convention writes it in class names and
     * directories: `blog` becomes `Blog`, as in Trilobit\Blog and src/Blog.
     * For a described module it is the same ucfirst() of its name and
     * nothing more - not a segment of its namespace or of its directory,
     * which are whatever its descriptor says.
     */
    public function label(): string
    {
        return ucfirst($this->name);
    }

    public function namespace(): string
    {
        return $this->namespace;
    }

    /** The checkout this module is a module of; its directory is under it. */
    public function rootDirectory(): string
    {
        return $this->rootDirectory;
    }

    public function directory(): string
    {
        return $this->rootDirectory . '/' . $this->relativeDirectory;
    }

    /** The directory as the manifest and the asset build refer to it. */
    public function relativeDirectory(): string
    {
        return $this->relativeDirectory;
    }

    /**
     * The configuration a module brings with it: its own services, its own
     * entity mapping and its own migration directory. A switched-off module's
     * file is never loaded, which is what keeps its tables out of reach of the
     * schema tools rather than merely out of the menu. Inside it,
     * `%module.dir%` stands for directory(); see ModuleConfiguration.
     */
    public function configFile(): string
    {
        return $this->directory() . '/' . $this->configFile;
    }

    /** The same file as the manifest refers to it: relative to the root. */
    public function relativeConfigFile(): string
    {
        return $this->relativeDirectory . '/' . $this->configFile;
    }

    public function extensionClass(): string
    {
        return $this->extensionClass;
    }

    public function createExtension(): CompilerExtension
    {
        $class = $this->extensionClass;
        if (!class_exists($class) || !is_subclass_of($class, CompilerExtension::class)) {
            throw new \RuntimeException(sprintf(
                "Module '%s' is switched on, but %s is not a %s. %s",
                $this->name,
                $class,
                CompilerExtension::class,
                $this->builtIn
                    ? sprintf('Every module is registered by a class of that name in %s/DI.', $this->relativeDirectory)
                    : "It is the class the module's descriptor names as its extension.",
            ));
        }

        return new $class();
    }

    private static function assertName(string $name): void
    {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new \InvalidArgumentException(sprintf(
                "'%s' is not a module name; a module name is one lower-case word starting with a letter.",
                $name,
            ));
        }

        if (in_array($name, self::RESERVED_NAMES, true)) {
            throw new \InvalidArgumentException(sprintf(
                "'%s' cannot be a module name; %s are taken by Core, the application and the style guide.",
                $name,
                implode(', ', self::RESERVED_NAMES),
            ));
        }
    }

    private static function assertInside(string $name, string $what, string $path, string $inside): void
    {
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..' || preg_match(self::SEGMENT_PATTERN, $segment) !== 1) {
                throw new \InvalidArgumentException(sprintf(
                    "The %s of module '%s' is '%s'; it has to be a relative path inside %s, its segments joined by single forward slashes, none of them '.' or '..'.",
                    $what,
                    $name,
                    $path,
                    $inside,
                ));
            }
        }
    }

    private static function assertPhpName(string $name, string $what, string $value): void
    {
        if (preg_match(self::PHP_NAME_PATTERN, $value) !== 1) {
            throw new \InvalidArgumentException(sprintf(
                "The %s of module '%s' is '%s', which is not a PHP name; it is written without a leading backslash.",
                $what,
                $name,
                $value,
            ));
        }
    }
}
