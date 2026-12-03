<?php

declare(strict_types=1);

namespace Trilobit\Tests;

use Trilobit\Core\Bootstrap;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleList;

/**
 * Modules that do not ship in src/, described the way an installation would
 * describe them, for the suites that ask whether such a module is a module
 * like any other.
 *
 * There is one: `hello`, under tests/Fixtures/addons/hello, with a namespace
 * of its own and nothing of Trilobit's in its name. Its classes are loaded
 * only in the suite - tests/bootstrap.php teaches the autoloader where they
 * are - so the application never sees it unless a suite hands it a list with
 * it in.
 */
final class AddOns
{
    /** Where the fixture lives, relative to the root, as its descriptor says. */
    public const string HELLO_DIRECTORY = 'tests/Fixtures/addons/hello';

    public const string HELLO_NAMESPACE = 'Hello';

    public static function hello(?string $rootDirectory = null): Module
    {
        return Module::described(
            'hello',
            $rootDirectory ?? Bootstrap::rootDirectory(),
            self::HELLO_DIRECTORY,
            self::HELLO_NAMESPACE,
            self::HELLO_NAMESPACE . '\DI\HelloExtension',
        );
    }

    /** Every declared module and the add-on, all of them switched on. */
    public static function allOnWithHello(): ModuleList
    {
        return Modules::allOn()->with(self::hello(), true);
    }
}
