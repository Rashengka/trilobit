<?php

declare(strict_types=1);

namespace Trilobit\Tests;

use Trilobit\Core\Bootstrap;
use Trilobit\Core\Module\ModuleList;

/**
 * The modules config/modules.neon declares, for every suite that needs them.
 *
 * A suite that wants "every module on" asks here rather than writing the names
 * out, so that a module declared tomorrow is switched on in those builds
 * tomorrow, without a line of any suite changing. A suite that wants one
 * particular combination - this module on, that one off - still writes it
 * out: there the names are the point of the test, not a copy of the list.
 *
 * It sits beside Boot rather than in one suite's directory because every
 * level of the suite builds containers, and every module's own suites may use
 * what is here, where they may not use another module's.
 */
final class Modules
{
    /** @return list<string> every declared module, switched on or not */
    public static function declared(?string $rootDirectory = null): array
    {
        $rootDirectory ??= Bootstrap::rootDirectory();

        return ModuleList::fromNeon($rootDirectory . '/config/modules.neon', $rootDirectory)->names();
    }

    /** Every declared module, switched on. */
    public static function allOn(): ModuleList
    {
        $rootDirectory = Bootstrap::rootDirectory();

        return ModuleList::of(array_fill_keys(self::declared($rootDirectory), true), $rootDirectory);
    }
}
