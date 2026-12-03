<?php

declare(strict_types=1);

namespace Trilobit\Tests\Integration\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Bootstrap;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleList;
use Trilobit\Tests\Fixtures\ModuleConfig\Hello\HelloExtension;

/**
 * A module's file is the module's because the module says so, and a file the
 * boot loads for everybody can never be one.
 *
 * The files every build loads - config/common.neon, config/services.neon and
 * config/local.neon - are all in config/, and a module may not live there:
 * the list refuses it before the boot reads anything. Were it let in with
 * `common.neon` as its file, `%module.dir%` in the shared file would mean
 * that module's directory in a file where it has to mean nothing.
 *
 * The second layer - the boot not recognising a module's file by its path -
 * is not tested here, because it can no longer be reached: it holds by
 * construction. What the boot reads as a module's file is the file of a
 * Module in the list it was given (see Bootstrap::loadOrder()), and with
 * config/ occupied no module's file can be a shared one.
 */
#[CoversClass(ModuleList::class)]
final class ASharedFileIsNeverReadAsAModulesTest extends TestCase
{
    public function testAModuleWhoseFileIsTheCommonOneIsRefusedBeforeAnythingIsRead(): void
    {
        $root = Bootstrap::rootDirectory();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('which overlaps config;');

        ModuleList::of([], $root)->with(
            Module::described('hello', $root, 'config', 'Trilobit\Tests\Fixtures\ModuleConfig\Hello', HelloExtension::class, 'common.neon'),
            true,
        );
    }
}
