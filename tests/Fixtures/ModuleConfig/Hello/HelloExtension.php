<?php

declare(strict_types=1);

namespace Trilobit\Tests\Fixtures\ModuleConfig\Hello;

use Nette\DI\CompilerExtension;

/**
 * The extension of an invented module that is described rather than built
 * in, so that a suite can boot a build with it and ask what its
 * configuration file became. It registers nothing: what is under test is the
 * file, not the module.
 */
final class HelloExtension extends CompilerExtension {}
