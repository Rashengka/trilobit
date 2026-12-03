<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;

// The add-on the suite describes outside src/ (Trilobit\Tests\AddOns), taught
// to the autoloader here and nowhere else: the application's own
// composer.json does not know the module, as it would not know a module an
// installation adds. Read by tests/bootstrap.php for the suite and by
// phpstan.neon for the analyser, which reflects on the module's classes too.

$loader = require __DIR__ . '/../vendor/autoload.php';
if (!$loader instanceof ClassLoader) {
    throw new LogicException('vendor/autoload.php did not hand back the class loader.');
}

$loader->addPsr4('Hello\\', __DIR__ . '/Fixtures/addons/hello/src/');
