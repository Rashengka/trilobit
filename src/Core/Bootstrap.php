<?php

declare(strict_types=1);

namespace Trilobit\Core;

use Nette\Bootstrap\Configurator;
use Nette\DI\Compiler;
use Nette\DI\Container;
use Nette\Utils\FileSystem;
use Tracy\Debugger;
use Tracy\ILogger;
use Trilobit\Core\Config\DebugGate;
use Trilobit\Core\Config\EditorLinks;
use Trilobit\Core\Config\Environment;
use Trilobit\Core\Config\Mode;
use Trilobit\Core\Config\TracyScrubber;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleConfiguration;
use Trilobit\Core\Module\ModuleList;

/**
 * Turns a checkout into a compiled container.
 *
 * Everything that differs between two deployments of the same code arrives
 * through the environment file, and everything that differs between two builds
 * of the application arrives through the configuration files. Nothing is
 * decided by detection: debug mode follows the mode the environment names -
 * see Trilobit\Core\Config\Mode - rather than a check on the visitor's address,
 * because an address check is unreliable in production and would mean an
 * address written down in a public repository. The one request-dependent part
 * is staging's, where a cookie holding a secret the environment names opens
 * the debugger; see Trilobit\Core\Config\DebugGate for why that is a check of
 * its own rather than the framework's.
 *
 * Two things are decided here rather than in configuration, and both for the
 * same reason: they are needed before there is a container to read a
 * configuration file out of. Which modules the build contains has to be known
 * before the configuration can be assembled at all - an enabled module
 * contributes a file to load and a compiler extension to run, and a disabled
 * one contributes neither. And Tracy is switched on a line before that, so what
 * its links have to know about this machine cannot come from config/local.neon
 * either; see pointTheEditorLinksAtThisMachine().
 */
final class Bootstrap
{
    /**
     * The static parameters the boot sets itself and a caller may not; see
     * configurator(). debugMode and productionMode are among them because
     * the boot sets them through setDebugMode(), from the mode the
     * environment names. tempDir is not: where a build is compiled to says
     * nothing about which build it is, and a suite compiling into a directory
     * of its own has to be able to say so before a module's file is read.
     */
    private const array OWN_PARAMETERS = [
        'rootDir',
        'wwwDir',
        'appDir',
        'modules',
        'mode',
        'configHash',
        'debugSecretTooShort',
        'debugMode',
        'productionMode',
    ];

    public static function boot(?ModuleList $modules = null): Container
    {
        return self::configurator($modules)->createContainer();
    }

    /**
     * @param ModuleList|null $modules which modules to build with; by default
     *     the ones config/modules.neon declares. A caller passing its own list
     *     gets a different container - the list is part of the cache key - so
     *     that a suite can compile one build per combination without them
     *     overwriting each other. The list also says which checkout it is a
     *     list of, and that checkout is the one booted - its configuration,
     *     its environment file and its var/ - as configurationFiles() already
     *     takes it to be.
     * @param Environment|null $environment what this deployment says about
     *     itself; by default the .env beside the application, overlaid with the
     *     process environment. A suite passes its own to build in a mode the
     *     machine it runs on is not in.
     * @param array<mixed>|null $cookies the request's cookies, which on
     *     staging decide debug mode; by default $_COOKIE, which a console does
     *     not have, so a command run on staging is built as production is.
     * @param array<string, mixed> $staticParameters static parameters of the
     *     caller's own, added before any module's file is read so that its
     *     includes may name them as every other file's may - `tempDir`
     *     among them, for a caller compiling somewhere other than var/tmp.
     *     One the boot sets itself is refused; it says which build this is.
     */
    public static function configurator(
        ?ModuleList $modules = null,
        ?Environment $environment = null,
        ?array $cookies = null,
        array $staticParameters = [],
    ): Configurator {
        $taken = array_intersect_key($staticParameters, array_flip(self::OWN_PARAMETERS));
        if ($taken !== []) {
            throw new \InvalidArgumentException(sprintf(
                'The boot sets %s itself, so a caller may not; they say which build this is, and the compiled container is cached by them.',
                implode(', ', array_keys($taken)),
            ));
        }

        $root = $modules?->rootDirectory() ?? self::rootDirectory();
        $modules ??= ModuleList::fromNeon($root . '/config/modules.neon', $root);
        $environment ??= Environment::load($root . '/.env');

        // Read before anything is written or switched on, so that a deployment
        // still carrying the retired flag stops here with the sentence that
        // says what to change, rather than half-way through a boot.
        $mode = Mode::fromEnvironment($environment);

        // var/ holds only generated files, so it is not in the repository and a
        // fresh clone does not have it. Creating it here rather than asking for
        // a mkdir in the installation instructions is the difference between an
        // application that starts and one that starts once you have read a page
        // of documentation.
        $logDirectory = $root . '/var/log';
        $tempDirectory = $root . '/var/tmp';
        FileSystem::createDir($logDirectory);
        FileSystem::createDir($tempDirectory);

        $files = self::configurationFiles($modules);

        $gate = DebugGate::check($environment, $cookies ?? $_COOKIE);
        // Only staging reads the secret, so only there is a short one a
        // mistake worth a word; see the onCompile handler below.
        $misconfiguration = $mode === Mode::Staging ? $gate->misconfiguration() : null;

        // The framework's own, with one thing added: the static parameters it
        // was given, defaults included, readable from outside. The framework
        // hands every configuration file's includes exactly those, and a
        // module's file is read here rather than by the framework, so it is
        // handed them from here; see where ModuleConfiguration loads it.
        $configurator = new class extends Configurator {
            /** @return array<string, mixed> */
            public function staticParameters(): array
            {
                return $this->staticParameters;
            }
        };
        // The framework registers a mailer of its own the moment nette/mail is
        // installed, and it sends through PHP's mail() - which in a container
        // with no sendmail hands the message to nothing and reports success.
        // Core's is the one mailer, read from the environment (see
        // Trilobit\Core\Mail\Mailers); two would also leave anything asking by
        // type with no answer. A `mail:` section written into a configuration
        // file is then an unknown extension, which stops the build rather than
        // being quietly ignored.
        unset($configurator->defaultExtensions['mail']);
        $configurator->setDebugMode($mode->debugMode($gate));
        $configurator->enableTracy($logDirectory);
        self::pointTheEditorLinksAtThisMachine($environment, $root);
        TracyScrubber::install();
        $configurator->setTempDirectory($tempDirectory);

        $parameters = [
            'rootDir' => $root,
            'wwwDir' => $root . '/www',
            // Where the framework looks for presenters. It would otherwise be
            // guessed from the file that constructed the configurator, which
            // happens to be right and would stop being right the moment this
            // class moved. A module adds its own directory from its own
            // configuration file, so a switched-off module's presenters are
            // never scanned and never become services.
            'appDir' => $root . '/src/Core',
            // A static parameter rather than a dynamic one, because the
            // compiled container is cached by its static parameters: two
            // builds that differ only in which modules are on have to be two
            // cached containers, not one.
            //
            // Every module with its whole descriptor rather than only its
            // name, so that the container's own list is made of the same
            // modules - a described one stays described - and a change to
            // where a module lives is a change to the key.
            'modules' => $modules->toParameter(),
            // Which of the three deployments this is, for the parts inside the
            // container that ask. Static for the same reason as the modules:
            // what it decides is compiled in - the style guide's routes are
            // registered or they are not - so two modes are two cached
            // containers.
            'mode' => $mode->value,
            // What the configuration files say, as one value.
            //
            // Outside debug mode the framework does not look at whether a
            // configuration file has changed since the container was compiled;
            // it hands back the cached container, which is right in production
            // and wrong on a working copy, where it means a change to a NEON
            // file has no effect and no error either. The compiled container is
            // cached by its static parameters, so putting the contents in one
            // makes the cache key say what it is a cache of.
            'configHash' => self::configurationHash($files),
            // Whether staging's debug secret is set and too short, so that
            // the warning below is written once per compiled container - and
            // written at all when a good secret is shortened on a deployment
            // whose container is already compiled. Without it in the cache key
            // that deployment would be handed its old container, compile
            // nothing and say nothing. Only the yes or no; not the secret.
            'debugSecretTooShort' => $misconfiguration !== null,
        ];
        $configurator->addStaticParameters($parameters);
        $configurator->addStaticParameters($staticParameters);
        // The environment is deliberately not a parameter. Nothing read it,
        // and the debug bar's container panel prints every parameter as it
        // is, passwords included, with nothing in between that could hide
        // them. Configuration asks @core.environment::value() for a setting,
        // which also names the fallback on the same line.

        // A module brings its own configuration with it. A switched-off module
        // contributes no file, which is why it ends up with no services, no
        // presenter mapping, no entity mapping and no migration directory
        // without anything having to know its name.
        //
        // A module's file is read here rather than handed over by path,
        // because in it `%module.dir%` means that module's directory, and a
        // parameter cannot mean one thing per file; see ModuleConfiguration.
        // Which file is a module's is taken from the module, never from the
        // path: a descriptor may name any file in the module's directory, and
        // one recognised by its path would turn a shared file of the same path
        // into a module's wherever it appears. The order is loadOrder()'s,
        // which configurationFiles() reads as well - shared, modules, local -
        // and the hash above is still taken over those files.
        //
        // Read means parsed: every request now parses the enabled modules'
        // files before the framework looks for a cached container, where they
        // used to be only hashed. It is cheap for three files, and it grows
        // with every add-on.
        $moduleFiles = [];
        foreach (self::loadOrder($modules) as $source) {
            if (!$source instanceof Module) {
                $configurator->addConfig($source);

                continue;
            }

            // Every static parameter set so far - the framework's defaults
            // (vendorDir, tempDir, debugMode and the rest), the ones above and
            // the caller's - which is what the framework gives any other file.
            $configuration = ModuleConfiguration::load($source, $configurator->staticParameters());
            foreach ($configuration->sections() as $section) {
                $configurator->addConfig($section);
            }
            $moduleFiles = [...$moduleFiles, ...$configuration->files()];
        }

        // A second safeguard, not the guard. A change to a module's file or to
        // any file it includes already changes the cache key: the files are
        // parsed above on every request, and the sections they yield are the
        // arrays handed over, which are part of the key. This names the same
        // files to the framework's own freshness check in debug mode, which
        // compares the modification times of the files a container was
        // compiled from and otherwise knows only the files handed over by
        // path - so that check sees them as it sees every other file.
        $configurator->onCompile[] = static function (Configurator $configurator, Compiler $compiler) use ($moduleFiles): void {
            $compiler->addDependencies($moduleFiles);
        };

        // onCompile is the documented point at which an extension can be added
        // to a compilation that is already under way, which is what registering
        // extensions decided at run time needs. Doing it from inside another
        // extension's loadConfiguration() would be shorter, and is not known to
        // work; this does.
        $configurator->onCompile[] = static function (Configurator $configurator, Compiler $compiler) use ($modules): void {
            foreach ($modules->enabled() as $module) {
                $compiler->addExtension($module->name, $module->createExtension());
            }
        };

        // A secret too short to be taken leaves staging without its debugger,
        // exactly as no secret does, so the browser cannot tell the mistake
        // from the choice. The log can. It is written while the container is
        // compiled rather than on every request, which on a busy staging would
        // bury everything else in the file.
        $configurator->onCompile[] = static function () use ($misconfiguration): void {
            if ($misconfiguration !== null) {
                Debugger::log($misconfiguration, ILogger::WARNING);
            }
        };

        return $configurator;
    }

    public static function rootDirectory(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * What Tracy has to know before it can turn a line of a stack trace into a
     * link that opens that line in an editor.
     *
     * It is set here rather than in configuration because of when it is needed:
     * Tracy is switched on above, before the container has been compiled, so
     * config/local.neon does not exist yet as anything the boot can read. The
     * environment file does, and it is already open a few lines up - so the two
     * settings live there, beside debug mode, which is the other thing about
     * this machine rather than about this build.
     *
     * What the two settings are and why one of them defaults and the other may
     * not is Trilobit\Core\Config\EditorLinks's business; all that happens
     * here is that its answers reach the two static properties Tracy reads.
     */
    private static function pointTheEditorLinksAtThisMachine(Environment $environment, string $root): void
    {
        Debugger::$editor = EditorLinks::pattern($environment);
        Debugger::$editorMapping = [
            ...Debugger::$editorMapping,
            ...EditorLinks::mapping($environment, $root),
        ];
    }

    /**
     * The configuration files a build made of $modules is assembled from, in
     * the order they are loaded: the shared file, the application's own, one
     * per enabled module, and last the machine-local override so that it wins
     * over everything else.
     *
     * A module that is switched off contributes nothing here, which is what
     * leaves it without services, without a presenter mapping, without an
     * entity mapping and without a migration directory - none of which
     * anything had to know its name to arrange.
     *
     * @return list<string>
     */
    public static function configurationFiles(ModuleList $modules): array
    {
        return array_map(
            static fn(string|Module $source): string => $source instanceof Module ? $source->configFile() : $source,
            self::loadOrder($modules),
        );
    }

    /**
     * What a build made of $modules is assembled from, in the order it is
     * loaded: a file handed to the framework by path, or a module whose file
     * the boot reads itself. The one place the order is written down, so the
     * files the boot loads and the files the cache key is taken over cannot
     * come to disagree.
     *
     * @return list<string|Module>
     */
    private static function loadOrder(ModuleList $modules): array
    {
        $root = $modules->rootDirectory();

        return [...self::sharedFiles($root), ...$modules->enabled(), ...self::localFiles($root)];
    }

    /** @return list<string> the files every build loads first: the shared one and the application's own */
    private static function sharedFiles(string $root): array
    {
        return [$root . '/config/common.neon', $root . '/config/services.neon'];
    }

    /** @return list<string> the machine-local override, when this machine has one; loaded last so that it wins */
    private static function localFiles(string $root): array
    {
        $local = $root . '/config/local.neon';

        return is_file($local) ? [$local] : [];
    }

    /**
     * What those files say, as one value.
     *
     * Their order is part of it, because order decides which file wins a
     * repeated key: the same files read in a different sequence are a
     * different configuration.
     *
     * @param list<string> $files
     */
    public static function configurationHash(array $files): string
    {
        $contents = '';
        foreach ($files as $file) {
            $contents .= $file . "\0" . FileSystem::read($file) . "\0";
        }

        return hash('xxh128', $contents);
    }
}
