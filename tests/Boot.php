<?php

declare(strict_types=1);

namespace Trilobit\Tests;

use Doctrine\DBAL\Connection;
use FilesystemIterator;
use Nette\DI\Container;
use Nette\Utils\FileSystem;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Trilobit\Core\Bootstrap;
use Trilobit\Core\Config\Environment;
use Trilobit\Core\Module\ModuleList;
use Trilobit\Tests\Double\Mail\CapturingMailer;
use Trilobit\Tests\Runner\KeepingUnitTestsAwayFromTheDatabase;
use WeakReference;

/**
 * Starting the application from inside a test runner.
 *
 * There is one thing to get right and it is easy to get wrong. Booting enables
 * Tracy, which installs a global error handler and a global exception handler
 * - right for the application, and inside a runner a way to swallow whatever
 * the next case was trying to observe. So the suite hands them back.
 *
 * The subtlety is that Tracy installs them once per process and does nothing on
 * every boot after that, while a suite compiling one container per combination
 * boots many times. Restoring after each of those would pop the runner's own
 * handlers instead, which the runner notices and reports as a risky test. One
 * restore, on the boot that actually took them, is the whole of it.
 *
 * The second thing a boot leaves behind is a database connection, and that one
 * is not given back here but by Trilobit\Tests\Runner\ClosingConnections after
 * every test - see letGoOfEveryConnection() for why it is not left to each
 * test to remember.
 *
 * That connection is also why a unit test is not given a container at all: it
 * would be handed a live one for the database on the machine the suite happens
 * to be running on. See
 * Trilobit\Tests\Runner\KeepingUnitTestsAwayFromTheDatabase.
 */
final class Boot
{
    /**
     * A manifest the real build produces, without running the real build.
     *
     * A suite that renders a real page renders through ViteMapper, which in
     * production reads www/build/.vite/manifest.json - a file `npm run
     * build` writes and `composer test` must not need, because it runs
     * without Node and CI never runs npm. Pointing every test-built
     * container at this fixture instead, rather than teaching ViteMapper to
     * tolerate a missing manifest, keeps a real missing manifest a real
     * error in production - see vendor/nette/assets' ViteMapper::
     * readChunks(). tests/Combination/NoRealBuildRequiredTest asserts this
     * holds even when a real www/build happens to sit on the machine
     * `composer test` runs on.
     */
    private const string ASSET_MANIFEST_FIXTURE = __DIR__ . '/Fixtures/vite-manifest.json';

    /**
     * The code a build of the suite is compiled from, relative to the root:
     * the application's, which a checkout always has, and the add-ons the
     * suite describes outside src/ (Trilobit\Tests\AddOns), whose classes a
     * build compiles in as much as any module's, and which a copy of the
     * checkout made of src/ alone does not have.
     */
    private const string SOURCE_DIRECTORY = 'src';

    private const string ADD_ON_DIRECTORY = 'tests/Fixtures/addons';

    private static bool $handlersTaken = false;

    /**
     * What the source this process runs said when the process started; see
     * takeTheSourceAsItIsNow().
     */
    private static ?string $sourceHash = null;

    /**
     * Every build this class has handed out and that somebody still holds.
     *
     * Weak on purpose: a reference kept here would be the one thing stopping a
     * finished test's container from being collected, so the register meant to
     * save connections would spend memory instead. What is dead is dropped on
     * the next pass.
     *
     * @var list<WeakReference<Container>>
     */
    private static array $built = [];

    /**
     * @param bool|null $styleguide whether this build has the style guide
     *     page, or null to leave it to the mode the build is made in. Stated by
     *     default rather than left to the mode, because the mode comes from
     *     the machine - dev where its .env says so and prod in a fresh clone -
     *     so a suite taking it would assert one thing on a developer's machine
     *     and another in CI.
     * @param array<string, mixed> $config anything else this build is to be
     *     given - a service a module would have registered, say. It is the one
     *     way a suite can stand in for a module that has not been written yet
     *     without a directory under src/ pretending to be one.
     * @param Environment|null $environment what the build reads instead of
     *     the machine's .env and process environment, for a suite whose
     *     question is what a mode does.
     * @param array<mixed>|null $cookies the request's cookies the build is
     *     made for, or null for what the boot itself reads - none, in a
     *     runner, as in any console.
     * @param string|null $tempDirectory where the build is compiled to instead
     *     of var/tmp, for a suite whose question is what happens while a
     *     container is compiled - which in var/tmp happens once per build and
     *     then never again on that machine.
     * @param bool $capturingMail whether the build keeps its mail in a
     *     Trilobit\Tests\Double\Mail\CapturingMailer rather than sending it -
     *     true for every build but the one a suite makes to ask which mailer
     *     the environment would have given it. A test sending real mail would
     *     send it from a developer's machine to whoever the fixture names, or,
     *     with nothing listening, fail for a reason it is not about.
     */
    public static function container(
        ?ModuleList $modules = null,
        ?bool $styleguide = false,
        array $config = [],
        ?Environment $environment = null,
        ?array $cookies = null,
        ?string $tempDirectory = null,
        bool $capturingMail = true,
    ): Container {
        // The second door into a database, and the one that opens without
        // saying so: a built container carries a connection pointed at whatever
        // TRILOBIT_DB_NAME happens to be, which on a developer's machine is the
        // database they are working in. See the guard for why a unit test is
        // turned away here rather than at the socket.
        KeepingUnitTestsAwayFromTheDatabase::refuse('a built application container');

        // Handed to the boot rather than added to what it returns, so that a
        // module's file is given them for its includes as every other file is.
        // A build is cached by its static parameters, so sourceHash makes the
        // cache key say which code the container was compiled from as well as
        // which configuration; see takeTheSourceAsItIsNow() for why the
        // framework's own check is not enough on a working copy.
        $configurator = Bootstrap::configurator($modules, $environment, $cookies, [
            'sourceHash' => self::takeTheSourceAsItIsNow(),
            ...($tempDirectory !== null ? ['tempDir' => $tempDirectory] : []),
        ]);
        $configurator->addConfig([
            'assets' => [
                'mapping' => [
                    'vite' => [
                        'manifest' => self::ASSET_MANIFEST_FIXTURE,
                    ],
                ],
            ],
        ]);

        if ($styleguide !== null) {
            $configurator->addConfig(['parameters' => ['trilobit' => ['styleguide' => $styleguide]]]);
        }

        // Before the suite's own config, so that a suite may still say
        // something else about it. The services section is read after every
        // extension has registered its own, so this changes how Core's mailer
        // is made rather than adding a second one beside it.
        if ($capturingMail) {
            $configurator->addConfig(['services' => ['core.mailer' => ['create' => CapturingMailer::class]]]);
        }

        if ($config !== []) {
            $configurator->addConfig($config);
        }

        if (!self::$handlersTaken) {
            self::$handlersTaken = true;
            restore_error_handler();
            restore_exception_handler();
        }

        $container = $configurator->createContainer();
        self::$built[] = WeakReference::create($container);

        return $container;
    }

    /**
     * Reads what the application's source says, once per process, and from
     * then on answers with that.
     *
     * A working copy keeps its compiled containers in var/tmp from one run to
     * the next, and the framework compiles one again in two cases only.
     * Outside debug mode never - right on a server, which is deployed with an
     * empty cache, and on a working copy the reason a production-mode build
     * goes on serving a constructor that has since changed. In debug mode when
     * the modification time of a file the compilation used has moved - but the
     * times are taken after compiling, and what was compiled is the code the
     * process had loaded, perhaps before the files changed. A suite running
     * across a merge therefore writes a container of the old code beside the
     * new times, and every later run takes it as current. Both fail loudly,
     * and both read as a fault in the code under test rather than in a cache.
     *
     * So the suite keys its builds by the contents of src/ as well - and of
     * the add-ons it describes, see ADD_ON_DIRECTORY. It is
     * taken once, when the process starts - tests/bootstrap.php calls this
     * before any test has loaded anything - because that is the code this
     * process compiles from; a value taken again at each build would be the
     * code on disk, which is the very thing a long run cannot be assumed to
     * have loaded. Contents rather than times, so that a checkout of the same
     * code finds the containers it compiled before.
     *
     * This lives in the suite rather than in Trilobit\Core\Bootstrap on
     * purpose. Production compiles once into an empty cache and must not read
     * its whole source on every request to learn something it already knows.
     *
     * The directories read are the ones the application's classes are loaded
     * from, in Trilobit\Core\Bootstrap's own checkout.
     */
    public static function takeTheSourceAsItIsNow(): string
    {
        return self::$sourceHash ??= self::hashOfTheSourceIn(Bootstrap::rootDirectory());
    }

    /**
     * What the code under $root that a build is compiled from says, as one
     * value: every file under src/ and under the add-ons' directory, by its
     * path from the root and its contents. A missing add-ons' directory is
     * skipped - a copy of the checkout made of src/ alone is still a source
     * to compile from - and a missing src/ is refused, as a tree that is not
     * a checkout.
     */
    public static function hashOfTheSourceIn(string $root): string
    {
        $directories = [self::SOURCE_DIRECTORY];
        if (is_dir($root . '/' . self::ADD_ON_DIRECTORY)) {
            $directories[] = self::ADD_ON_DIRECTORY;
        }

        $files = [];
        foreach ($directories as $directory) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file instanceof SplFileInfo && $file->isFile()) {
                    $files[] = $file->getPathname();
                }
            }
        }

        // The order a directory is listed in is the filesystem's, and two
        // listings of the same tree are not promised to agree.
        sort($files);

        $contents = '';
        foreach ($files as $file) {
            $contents .= substr($file, strlen($root)) . "\0" . FileSystem::read($file) . "\0";
        }

        return hash('xxh128', $contents);
    }

    /** The build the application is in when no optional module is switched on. */
    public static function coreAlone(): Container
    {
        return self::container(ModuleList::of([], Bootstrap::rootDirectory()));
    }

    /**
     * Hands the server back every connection the builds of this process have
     * opened and not closed.
     *
     * A container holds its connection until the process ends, and the process
     * here outlives every test in it, so a suite that builds a container per
     * case walks towards the server's max_connections and arrives there without
     * saying so - the failure reads as one broken test and a handful of skips.
     *
     * It is not left to each test to close what it opened, and that is the
     * point rather than a convenience: "remember to do it everywhere" includes
     * the tests nobody has written yet, and the first one that forgets brings
     * the ceiling back. The register is kept here and emptied from outside, so
     * a test cannot opt out of it by being new.
     *
     * Closing is not disposing. DBAL opens a fresh connection the next time it
     * is asked for one, so a build deliberately kept across cases - see
     * Trilobit\Tests\Combination\Build - keeps working and simply reconnects.
     * What it costs is an open transaction: one left running at the end of a
     * test is rolled back by the server rather than carried into the next case,
     * which is what a test spanning cases would have been relying on. Nothing
     * here does that, and a test that wants to should say so out loud.
     *
     * A connection is only closed if the build ever made one. Asking the
     * container for a service that has not been created yet would open a
     * connection in order to close it.
     */
    public static function letGoOfEveryConnection(): void
    {
        $stillHeld = [];
        foreach (self::$built as $reference) {
            $container = $reference->get();
            if ($container === null) {
                continue;
            }

            $stillHeld[] = $reference;
            foreach ($container->findByType(Connection::class) as $name) {
                $connection = $container->isCreated($name) ? $container->getService($name) : null;
                if ($connection instanceof Connection) {
                    $connection->close();
                }
            }
        }

        self::$built = $stillHeld;
    }
}
