<?php

declare(strict_types=1);

namespace Trilobit\Tests\Combination;

use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Bootstrap;
use Trilobit\Core\Module\ModuleList;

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
    public function testTheSwitchableModulesAreTheDeclaredOnes(): void
    {
        $root = Bootstrap::rootDirectory();

        self::assertSame(
            ModuleList::fromNeon($root . '/config/modules.neon', $root)->names(),
            Build::switchable(),
        );
    }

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

    public function testEveryModuleWithAnAdministrationIsSwitchable(): void
    {
        $withAnAdministration = Build::withAnAdministration();

        self::assertNotSame([], $withAnAdministration, 'no module has an administration, so the menu claims assert nothing');
        self::assertSame([], array_values(array_diff($withAnAdministration, Build::switchable())));
    }
}
