<?php

declare(strict_types=1);

namespace Trilobit\Tests\Architecture;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleList;

/**
 * tsconfig.json reaches the frontend of every module config/modules.neon
 * declares.
 *
 * It reaches the modules by a pattern rather than by a list, so that a new
 * module needs no line in it. The pattern is still a place where the
 * knowledge of where modules live is written down, and a list typed over it
 * one day would leave a module's TypeScript out of whatever reads
 * tsconfig.json - the editor, and `tsc` when somebody runs it; `tsc` reports
 * nothing about a file it was never shown. This asks, for every declared
 * module with an assets directory, whether an include of tsconfig.json
 * reaches it. It asks nothing about the types themselves: no gate runs `tsc`.
 *
 * An include is read the way TypeScript reads it. One whose last segment
 * holds no `*`, `?` or `.` names a directory and reaches everything under it,
 * with `*` in an earlier segment standing for one path segment - which is how
 * the include tsconfig.json has for the modules reaches every one of them.
 * One whose last segment does hold one of them is a pattern for files and not
 * a directory: TypeScript reads `src/*` as the files directly in src/, so it
 * reaches no module's assets. (Measured with `tsc --listFilesOnly` on
 * TypeScript 7.0: `src/*` and `src/Sh*` find no input, `src/Shop` finds the
 * module's entry.) Such a pattern, and any other this does not understand,
 * reaches nothing here, so it fails loudly rather than passing on a coverage
 * it never checked - and so does an include holding a bracket anywhere, which
 * fnmatch() would read as a set of characters and TypeScript does not.
 *
 * Only `include` is read, so a configuration that also says what to leave out
 * or where else to look - `exclude`, `files`, `extends` - is refused rather
 * than judged by half of what it says.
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
        FileSystem::write($root . '/tsconfig.json', Json::encode(['include' => ['assets', 'src/Shop/assets', 'src/*', 'src/Wid*', 'src/[W]idget/assets', 'src/Widge[t]']]));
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
     * A key this does not read would decide what TypeScript sees without this
     * test knowing, so it fails here with the reason rather than passing.
     */
    public function testTheDetectorRefusesAConfigurationItReadsOnlyHalfOf(): void
    {
        foreach (['exclude' => ['src/Shop'], 'files' => ['src/Shop/assets/entry.ts'], 'extends' => './base.json'] as $key => $value) {
            $root = sys_get_temp_dir() . '/trilobit-tsconfig-' . bin2hex(random_bytes(6));
            FileSystem::write($root . '/tsconfig.json', Json::encode(['include' => ['src/*/assets'], $key => $value]));
            FileSystem::write($root . '/src/Shop/assets/entry.ts', "export {};\n");

            try {
                $this->unreachedIn($root, ['shop']);
                $refused = false;
            } catch (AssertionFailedError $failure) {
                $refused = str_contains($failure->getMessage(), sprintf("'%s'", $key));
            } finally {
                FileSystem::delete($root);
            }

            self::assertTrue($refused, sprintf('a tsconfig.json with %s was judged by its include alone', $key));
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
        foreach (['exclude', 'files', 'extends'] as $key) {
            self::assertArrayNotHasKey($key, $configuration, sprintf(
                "tsconfig.json has '%s', which this test does not read; teach it to before relying on it, or it would call a module reached that TypeScript does not see.",
                $key,
            ));
        }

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

            // An include whose last segment could match a file is a pattern
            // for files, not a directory, and reaches no directory below it.
            // A bracket is fnmatch()'s and not TypeScript's, so an include
            // holding one anywhere is not understood and reaches nothing.
            if (strpbrk(basename(rtrim($include, '/')), '*?.') !== false || str_contains($include, '[')) {
                continue;
            }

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
