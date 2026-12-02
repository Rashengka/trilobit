<?php

declare(strict_types=1);

namespace Trilobit\Tests\Architecture;

use Nette\Utils\FileSystem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleList;

/**
 * deptrac.yaml is written by hand, and every module declared in
 * config/modules.neon has to be written into it - in four places.
 *
 * The file stays hand-written on purpose: a layer per module is meant to be a
 * line somebody wrote, see the comment above the module layers in it. What
 * this test takes away is the chance of writing only some of the lines. A
 * module needs a layer for its source, a layer for its own suites, both of
 * them in the ruleset, and its suites kept out of the shared Tests layer -
 * miss the last one and the module's suites sit in two layers at once, miss a
 * ruleset entry and deptrac reads the layer as allowed to depend on nothing,
 * which passes until the module has its first line of code.
 *
 * Tests/Architecture/DeptracCoversEverythingTest asks the same of every
 * directory under src/; this asks it of every declared module, including the
 * half of a module that lives under tests/, and asks the opposite direction
 * too - a layer for the suites of a module nobody declares any more.
 *
 * The paths are probed the way deptrac probes them: a directory collector is
 * a case-insensitive regular expression matched anywhere in a file's path.
 */
final class DeptracFollowsTheModuleListTest extends TestCase
{
    /** Stands in for where the checkout is; deptrac matches a collector anywhere in the path. */
    private const string PROBE_ROOT = '/checkout';

    public function testEveryDeclaredModuleIsWrittenIntoDeptrac(): void
    {
        $root = $this->root();

        self::assertSame([], $this->disagreementsIn(
            $root . '/deptrac.yaml',
            ModuleList::fromNeon($root . '/config/modules.neon', $root)->names(),
        ));
    }

    /**
     * The detector against a configuration that has one module written in
     * full, one written halfway and one forgotten, and a layer left behind by
     * a module that is gone, so that a detector looking in the wrong place
     * fails here rather than reporting agreement it never checked.
     */
    public function testTheDetectorSeesEveryHalfOfAModuleLeftOut(): void
    {
        $directory = sys_get_temp_dir() . '/trilobit-deptrac-modules-' . bin2hex(random_bytes(6));
        FileSystem::write($directory . '/deptrac.yaml', <<<'YAML'
            deptrac:
              layers:
                - name: Shop
                  collectors:
                    - type: directory
                      value: src/Shop/.*
                - name: Halfway
                  collectors:
                    - type: directory
                      value: src/Halfway/.*
                - name: ShopTests
                  collectors:
                    - type: directory
                      value: tests/[A-Za-z0-9_]+/Shop/.*
                - name: GoneTests
                  collectors:
                    - type: directory
                      value: tests/[A-Za-z0-9_]+/Gone/.*
                - name: Tests
                  collectors:
                    - type: directory
                      value: tests/(?![A-Za-z0-9_]+/(?:Shop)/).*
              ruleset:
                Shop: ~
                Halfway: ~
                ShopTests: ~
                GoneTests: ~
                Tests: ~
            YAML);

        try {
            self::assertSame(
                [
                    'forgotten: no layer collects src/Forgotten',
                    'forgotten: no layer of its own collects its suites under tests/',
                    'forgotten: the shared Tests layer still collects its suites',
                    'gone: GoneTests is a layer for a module nobody declares',
                    'halfway: no layer of its own collects its suites under tests/',
                    'halfway: the shared Tests layer still collects its suites',
                ],
                $this->disagreementsIn($directory . '/deptrac.yaml', ['forgotten', 'halfway', 'shop']),
            );
        } finally {
            FileSystem::delete($directory);
        }
    }

    /**
     * @param list<string> $modules
     * @return list<string> sorted
     */
    private function disagreementsIn(string $configurationFile, array $modules): array
    {
        $layers = $this->layers($configurationFile);
        $ruleset = $this->ruleset($configurationFile);
        $found = [];

        foreach ($modules as $name) {
            $label = Module::named($name, self::PROBE_ROOT)->label();

            $source = $this->layersCollecting($layers, sprintf('%s/src/%s/Probe.php', self::PROBE_ROOT, $label));
            $suites = $this->layersCollecting($layers, sprintf('%s/tests/Integration/%s/ProbeTest.php', self::PROBE_ROOT, $label));

            if ($source !== [$label]) {
                $found[] = sprintf('%s: no layer collects src/%s', $name, $label);
            }

            if (!in_array($label . 'Tests', $suites, true)) {
                $found[] = sprintf('%s: no layer of its own collects its suites under tests/', $name);
            }

            if (in_array('Tests', $suites, true)) {
                $found[] = sprintf('%s: the shared Tests layer still collects its suites', $name);
            }

            foreach ([$label, $label . 'Tests'] as $layer) {
                if (isset($layers[$layer]) && !array_key_exists($layer, $ruleset)) {
                    $found[] = sprintf('%s: its layer %s has no ruleset entry', $name, $layer);
                }
            }
        }

        foreach (array_keys($layers) as $layer) {
            if (preg_match('#^([A-Z][a-z0-9]*)Tests$#', $layer, $match) === 1 && !in_array(lcfirst($match[1]), $modules, true)) {
                $found[] = sprintf('%s: %s is a layer for a module nobody declares', lcfirst($match[1]), $layer);
            }
        }

        sort($found);

        return $found;
    }

    /**
     * @param array<string, list<string>> $layers
     * @return list<string> the names of the layers whose directory collectors match $path
     */
    private function layersCollecting(array $layers, string $path): array
    {
        $matching = [];
        foreach ($layers as $layer => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match('#' . $pattern . '#i', $path) === 1) {
                    $matching[] = $layer;
                    break;
                }
            }
        }

        return $matching;
    }

    /** @return array<string, list<string>> layer name => the patterns of its directory collectors */
    private function layers(string $file): array
    {
        $layers = $this->section($file, 'layers');

        $patterns = [];
        foreach ($layers as $layer) {
            self::assertIsArray($layer);
            $name = $layer['name'] ?? null;
            self::assertIsString($name);
            $collectors = $layer['collectors'] ?? null;
            self::assertIsArray($collectors);

            $patterns[$name] = [];
            foreach ($collectors as $collector) {
                self::assertIsArray($collector);
                if (($collector['type'] ?? null) !== 'directory') {
                    continue;
                }

                $value = $collector['value'] ?? null;
                self::assertIsString($value);
                $patterns[$name][] = $value;
            }
        }

        return $patterns;
    }

    /** @return array<mixed> */
    private function ruleset(string $file): array
    {
        return $this->section($file, 'ruleset');
    }

    /** @return array<mixed> */
    private function section(string $file, string $key): array
    {
        $parsed = Yaml::parseFile($file);
        self::assertIsArray($parsed);
        $deptrac = $parsed['deptrac'] ?? null;
        self::assertIsArray($deptrac);
        $section = $deptrac[$key] ?? null;
        self::assertIsArray($section);

        return $section;
    }

    private function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
