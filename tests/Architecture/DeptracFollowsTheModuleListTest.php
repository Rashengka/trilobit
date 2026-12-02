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
 * too - a layer for the source or the suites of a module nobody declares
 * any more.
 *
 * The paths are probed the way deptrac probes them: a directory collector is
 * a case-insensitive regular expression matched anywhere in a file's path. A
 * module's suites are probed at every level phpunit.xml runs - tests/Unit,
 * tests/Integration and the rest - because a collector written for one level
 * leaves the module's suites at another in the shared layer.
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
            $this->suiteLevelsIn($root . '/phpunit.xml'),
        ));
    }

    public function testEverySuiteLevelIsProbed(): void
    {
        self::assertContains('Integration', $this->suiteLevelsIn($this->root() . '/phpunit.xml'));
        self::assertContains('Unit', $this->suiteLevelsIn($this->root() . '/phpunit.xml'));
    }

    /**
     * The detector against a configuration that has one module written in
     * full, one written halfway, one with both layers and no ruleset line for
     * either, one forgotten, and a layer left behind by a module that is gone,
     * so that a detector looking in the wrong place fails here rather than
     * reporting agreement it never checked.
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
                - name: Unruled
                  collectors:
                    - type: directory
                      value: src/Unruled/.*
                - name: Narrow
                  collectors:
                    - type: directory
                      value: src/Narrow/.*
                - name: Gone
                  collectors:
                    - type: directory
                      value: src/Gone/.*
                - name: UnruledTests
                  collectors:
                    - type: directory
                      value: tests/[A-Za-z0-9_]+/Unruled/.*
                - name: ShopTests
                  collectors:
                    - type: directory
                      value: tests/[A-Za-z0-9_]+/Shop/.*
                - name: NarrowTests
                  collectors:
                    - type: directory
                      value: tests/Integration/Narrow/.*
                - name: GoneTests
                  collectors:
                    - type: directory
                      value: tests/[A-Za-z0-9_]+/Gone/.*
                - name: Tests
                  collectors:
                    - type: directory
                      value: tests/(?![A-Za-z0-9_]+/(?:Shop|Unruled|Gone)/|Integration/Narrow/).*
              ruleset:
                Shop: ~
                Halfway: ~
                Narrow: ~
                Gone: ~
                ShopTests: ~
                NarrowTests: ~
                GoneTests: ~
                Tests: ~
            YAML);

        try {
            self::assertSame(
                [
                    'forgotten: no layer collects src/Forgotten',
                    'forgotten: no layer of its own collects its suites under tests/Integration/',
                    'forgotten: no layer of its own collects its suites under tests/Unit/',
                    'forgotten: the shared Tests layer still collects its suites under tests/Integration/',
                    'forgotten: the shared Tests layer still collects its suites under tests/Unit/',
                    'gone: Gone collects src/Gone/ for a module nobody declares',
                    'gone: GoneTests is a layer for a module nobody declares',
                    'halfway: no layer of its own collects its suites under tests/Integration/',
                    'halfway: no layer of its own collects its suites under tests/Unit/',
                    'halfway: the shared Tests layer still collects its suites under tests/Integration/',
                    'halfway: the shared Tests layer still collects its suites under tests/Unit/',
                    'narrow: no layer of its own collects its suites under tests/Unit/',
                    'narrow: the shared Tests layer still collects its suites under tests/Unit/',
                    'unruled: its layer Unruled has no ruleset entry',
                    'unruled: its layer UnruledTests has no ruleset entry',
                ],
                $this->disagreementsIn(
                    $directory . '/deptrac.yaml',
                    ['forgotten', 'halfway', 'narrow', 'shop', 'unruled'],
                    ['Integration', 'Unit'],
                ),
            );
        } finally {
            FileSystem::delete($directory);
        }
    }

    /**
     * @param list<string> $modules
     * @param list<string> $suiteLevels the directories under tests/ a module's
     *     suites may sit in, one level each: Unit, Integration and so on
     * @return list<string> sorted
     */
    private function disagreementsIn(string $configurationFile, array $modules, array $suiteLevels): array
    {
        $layers = $this->layers($configurationFile);
        $ruleset = $this->ruleset($configurationFile);
        $found = [];

        foreach ($modules as $name) {
            $label = Module::named($name, self::PROBE_ROOT)->label();

            $source = $this->layersCollecting($layers, sprintf('%s/src/%s/Probe.php', self::PROBE_ROOT, $label));
            if ($source !== [$label]) {
                $found[] = sprintf('%s: no layer collects src/%s', $name, $label);
            }

            foreach ($suiteLevels as $level) {
                $suites = $this->layersCollecting($layers, sprintf('%s/tests/%s/%s/ProbeTest.php', self::PROBE_ROOT, $level, $label));

                if (!in_array($label . 'Tests', $suites, true)) {
                    $found[] = sprintf('%s: no layer of its own collects its suites under tests/%s/', $name, $level);
                }

                if (in_array('Tests', $suites, true)) {
                    $found[] = sprintf('%s: the shared Tests layer still collects its suites under tests/%s/', $name, $level);
                }
            }

            foreach ([$label, $label . 'Tests'] as $layer) {
                if (isset($layers[$layer]) && !array_key_exists($layer, $ruleset)) {
                    $found[] = sprintf('%s: its layer %s has no ruleset entry', $name, $layer);
                }
            }
        }

        foreach ($layers as $layer => $patterns) {
            if (preg_match('#^([A-Z][a-z0-9]*)Tests$#', $layer, $match) === 1 && !in_array(lcfirst($match[1]), $modules, true)) {
                $found[] = sprintf('%s: %s is a layer for a module nobody declares', lcfirst($match[1]), $layer);
            }

            // A layer collecting src/<X>/ is a module's, unless X is Core:
            // Core and its dispatcher are the only layers of src/ that are not.
            foreach ($patterns as $pattern) {
                if (
                    preg_match('#^src/([A-Za-z0-9_]+)/#', $pattern, $match) === 1
                    && $match[1] !== 'Core'
                    && !in_array(lcfirst($match[1]), $modules, true)
                ) {
                    $found[] = sprintf('%s: %s collects src/%s/ for a module nobody declares', lcfirst($match[1]), $layer, $match[1]);
                }
            }
        }

        sort($found);

        return $found;
    }

    /**
     * The levels a module's suites may sit in are the directories phpunit.xml
     * runs, so a level added there is probed here without a line changing.
     *
     * @return list<string>
     */
    private function suiteLevelsIn(string $file): array
    {
        $configuration = simplexml_load_file($file);
        self::assertInstanceOf(\SimpleXMLElement::class, $configuration);

        $levels = [];
        $directories = $configuration->xpath('//testsuite/directory');
        self::assertIsArray($directories);

        foreach ($directories as $directory) {
            if (preg_match('#^tests/([A-Za-z0-9_]+)/?$#', trim((string) $directory), $match) === 1) {
                $levels[] = $match[1];
            }
        }

        $levels = array_values(array_unique($levels));
        sort($levels);

        return $levels;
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
