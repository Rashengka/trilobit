<?php

declare(strict_types=1);

namespace Trilobit\Tests\Combination;

use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The combinations are made of the modules config/modules.neon declares, and
 * of no list written anywhere else.
 *
 * A second list is a list that drifts: a module added to the configuration and
 * not to this suite is a module nobody ever builds switched off, and the suite
 * stays green about a build it never made. Reading the same file the boot
 * reads is what makes a fifth module part of every combination the day it is
 * declared.
 */
#[CoversNothing]
final class BuildFollowsTheModuleListTest extends TestCase
{
    /**
     * Against a configuration that declares a module this checkout does not
     * have, so that a list written down somewhere and merely equal to today's
     * configuration fails here.
     */
    public function testAModuleDeclaredTomorrowIsSwitchableTomorrow(): void
    {
        $root = sys_get_temp_dir() . '/trilobit-build-' . bin2hex(random_bytes(6));
        FileSystem::write(
            $root . '/config/modules.neon',
            "parameters:\n    trilobit:\n        modules:\n            widget: true\n            shop: false\n",
        );

        try {
            self::assertSame(['shop', 'widget'], Build::switchable($root));
        } finally {
            FileSystem::delete($root);
        }
    }

    /**
     * The menu claims in AllModuleCombinationsTest expect exactly the enabled
     * modules that have an administration. Were the detector to find none -
     * looking in the wrong directory, say - every one of those claims would
     * shrink to "only Core is on the bar" and would still have a chance to
     * pass in a build where no module contributes; this is what makes that
     * shrinking fail here, by name.
     */
    public function testSomeModuleHasAnAdministration(): void
    {
        self::assertNotSame([], Build::withAnAdministration(), 'no module has an administration, so the menu claims assert nothing');
    }
}
