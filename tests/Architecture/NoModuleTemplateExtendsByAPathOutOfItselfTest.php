<?php

declare(strict_types=1);

namespace Trilobit\Tests\Architecture;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Trilobit\Tests\Modules;

/**
 * No template of a module extends a layout by a path that leads out of the
 * module.
 *
 * Such a path is written against where the module happens to sit beside
 * Core - `../../../../Core/...` from src/<Name>/ - and it leads nowhere from a
 * module that sits anywhere else. Core's layouts are asked for by name
 * instead, `{layout core('front')}`, which means the same thing from every
 * directory (Trilobit\Core\Presentation\Layout\CoreLayouts).
 *
 * The modules are the ones config/modules.neon declares, each at the
 * directory its descriptor gives, so a module declared tomorrow is held to
 * this without a line here changing - and without the suite naming one.
 *
 * Only a path written as a string is judged. An expression - the name of a
 * layout, a variable - says nothing about where the module lives.
 */
#[CoversNothing]
final class NoModuleTemplateExtendsByAPathOutOfItselfTest extends TestCase
{
    /** {layout ...} or {extends ...} with a quoted path, the quote kept so that the closing one is the same. */
    private const string PATTERN = '~\{(?:layout|extends)\s+([\'"])([^\'"]+)\1~';

    public function testNoDeclaredModuleExtendsALayoutOutOfItself(): void
    {
        $found = [];
        foreach (Modules::declaredList()->modules() as $module) {
            foreach ($this->leavingIn($module->directory()) as $line) {
                $found[] = $module->relativeDirectory() . '/' . $line;
            }
        }

        self::assertSame([], $found, 'a module extends a layout by a path out of itself; extend Core\'s by name, {layout core(\'front\')}');
    }

    /**
     * The detector against a tree written for it, so that one looking in the
     * wrong place, or reading the paths wrongly, fails here instead of
     * reporting a clean tree it never saw.
     */
    public function testTheDetectorSeesAPathOutOfTheModuleAndNothingElse(): void
    {
        $directory = sys_get_temp_dir() . '/trilobit-module-layouts-' . bin2hex(random_bytes(6));
        $tree = [
            'Presentation/Front/templates/@layout.latte' => "{layout '../../../../Core/Presentation/Front/templates/@layout.latte'}\n",
            'Presentation/Front/templates/Page/extends.latte' => "{extends \"../../../../../Core/x.latte\"}\n",
            'Presentation/Front/templates/Page/inside.latte' => "{layout '../@layout.latte'}\n",
            'Presentation/Front/templates/Page/named.latte' => "{layout core('front')}\n",
            'Presentation/Front/templates/Page/none.latte' => "{layout none}\n",
            'Presentation/Front/templates/Page/plain.latte' => "<p>{\$text}</p>\n",
        ];
        foreach ($tree as $path => $source) {
            FileSystem::write($directory . '/' . $path, $source);
        }

        try {
            self::assertSame([
                "Presentation/Front/templates/@layout.latte: {layout '../../../../Core/Presentation/Front/templates/@layout.latte'",
                'Presentation/Front/templates/Page/extends.latte: {extends "../../../../../Core/x.latte"',
            ], $this->leavingIn($directory));
        } finally {
            FileSystem::delete($directory);
        }
    }

    /** @return list<string> every offending tag under $directory, as "<file relative to it>: <tag>", sorted */
    private function leavingIn(string $directory): array
    {
        $found = [];
        foreach (Finder::findFiles('*.latte')->from($directory) as $file) {
            $path = (string) $file;
            preg_match_all(self::PATTERN, FileSystem::read($path), $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                if (!$this->isInside(FileSystem::resolvePath(dirname($path), $match[2]), $directory)) {
                    $found[] = substr($path, strlen($directory) + 1) . ': ' . $match[0];
                }
            }
        }

        sort($found);

        return $found;
    }

    private function isInside(string $path, string $directory): bool
    {
        return str_starts_with($path, rtrim($directory, '/') . '/');
    }
}
