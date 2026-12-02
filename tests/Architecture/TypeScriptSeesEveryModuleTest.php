<?php

declare(strict_types=1);

namespace Trilobit\Tests\Architecture;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleList;

/**
 * The type checker reads the frontend of every module config/modules.neon
 * declares.
 *
 * tsconfig.json reaches the modules by a pattern rather than by a list, so
 * that a new module needs no line in it. The pattern is still a place where
 * the knowledge of where modules live is written down, and a list typed over
 * it one day would quietly leave a module's TypeScript unchecked - `tsc`
 * reports nothing about a file it was never shown. This asks, for every
 * declared module with an assets directory, whether an include of
 * tsconfig.json reaches it.
 *
 * An include is read the way TypeScript reads one that names no file: as a
 * directory, with `*` standing for one path segment. A pattern this does not
 * understand reaches nothing here, so it fails loudly rather than passing on
 * a coverage it never checked.
 */
final class TypeScriptSeesEveryModuleTest extends TestCase
{
    public function testEveryDeclaredModuleWithAFrontendIsIncluded(): void
    {
        $root = $this->root();

        self::assertSame([], $this->unreachedIn($root, ModuleList::fromNeon($root . '/config/modules.neon', $root)->names()));
    }

    /**
     * The detector against an include that names one module where the
     * application has a pattern, so that a detector looking in the wrong place
     * fails here rather than reporting agreement it never checked.
     */
    public function testTheDetectorSeesAModuleNoIncludeReaches(): void
    {
        $root = sys_get_temp_dir() . '/trilobit-tsconfig-' . bin2hex(random_bytes(6));
        FileSystem::write($root . '/tsconfig.json', Json::encode(['include' => ['assets', 'src/Shop/assets']]));
        FileSystem::write($root . '/src/Shop/assets/entry.ts', "export {};\n");
        FileSystem::write($root . '/src/Widget/assets/entry.ts', "export {};\n");
        FileSystem::createDir($root . '/src/Plain');

        try {
            self::assertSame(['src/Widget/assets'], $this->unreachedIn($root, ['plain', 'shop', 'widget']));
        } finally {
            FileSystem::delete($root);
        }
    }

    /**
     * @param list<string> $modules
     * @return list<string> the assets directories, relative to $root, that no include reaches
     */
    private function unreachedIn(string $root, array $modules): array
    {
        $configuration = Json::decode(FileSystem::read($root . '/tsconfig.json'), forceArrays: true);
        self::assertIsArray($configuration);
        $includes = $configuration['include'] ?? null;
        self::assertIsArray($includes);

        $unreached = [];
        foreach ($modules as $name) {
            $assets = Module::named($name, $root)->relativeDirectory() . '/assets';
            if (!is_dir($root . '/' . $assets)) {
                continue;
            }

            if (!$this->reached($assets, $includes)) {
                $unreached[] = $assets;
            }
        }

        return $unreached;
    }

    /** @param array<mixed> $includes */
    private function reached(string $directory, array $includes): bool
    {
        foreach ($includes as $include) {
            self::assertIsString($include);

            // A directory is reached by an include naming it or any directory above it.
            for ($candidate = $directory; $candidate !== '.' && $candidate !== ''; $candidate = dirname($candidate)) {
                if (fnmatch(rtrim($include, '/'), $candidate, FNM_PATHNAME)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
