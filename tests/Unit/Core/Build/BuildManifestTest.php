<?php

declare(strict_types=1);

namespace Trilobit\Tests\Unit\Core\Build;

use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Build\BuildManifest;
use Trilobit\Core\Module\Module;
use Trilobit\Core\Module\ModuleList;

/**
 * What a build writes down about itself.
 *
 * PHP learns which modules are on by compiling a container; everything else -
 * the asset bundler, the stylesheet that has to know which templates to read -
 * learns it from these two files. They are generated rather than committed,
 * because a committed copy is a second source of truth that goes stale the
 * first time somebody switches a module off.
 */
#[CoversClass(BuildManifest::class)]
final class BuildManifestTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/trilobit-build-' . bin2hex(random_bytes(6));
        FileSystem::createDir($this->root);
    }

    protected function tearDown(): void
    {
        FileSystem::delete($this->root);
    }

    /**
     * The modules are invented rather than the real ones: a Core suite may not
     * name a module's classes, and the claim is about what a descriptor says,
     * not about any module in particular.
     */
    public function testTheManifestListsExactlyTheEnabledModules(): void
    {
        $manifest = $this->manifest(['widget' => true, 'gadget' => false, 'sprocket' => true]);

        /** @var array{modules: list<array<string, mixed>>} $decoded */
        $decoded = json_decode($manifest->modulesJson(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(
            [
                [
                    'name' => 'sprocket',
                    'namespace' => 'Trilobit\Sprocket',
                    'directory' => 'src/Sprocket',
                    'extension' => 'Trilobit\Sprocket\DI\SprocketExtension',
                    'config' => 'src/Sprocket/config/services.neon',
                    'builtIn' => true,
                ],
                [
                    'name' => 'widget',
                    'namespace' => 'Trilobit\Widget',
                    'directory' => 'src/Widget',
                    'extension' => 'Trilobit\Widget\DI\WidgetExtension',
                    'config' => 'src/Widget/config/services.neon',
                    'builtIn' => true,
                ],
            ],
            $decoded['modules'],
        );
    }

    /**
     * A described module is written down as its descriptor says, not as its
     * name would imply - the asset build reads its entry point from the
     * directory given here, and a directory derived from the name would be
     * one the module is not in.
     */
    public function testADescribedModuleIsWrittenDownAsItIsDescribed(): void
    {
        $manifest = new BuildManifest(ModuleList::of([], $this->root)->with(
            Module::described('hello', $this->root, 'addons/greeting', 'Example\Greeting', 'Example\Greeting\GreetingExtension', 'wiring.neon'),
            true,
        ));

        /** @var array{modules: list<array<string, mixed>>} $decoded */
        $decoded = json_decode($manifest->modulesJson(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(
            [[
                'name' => 'hello',
                'namespace' => 'Example\Greeting',
                'directory' => 'addons/greeting',
                'extension' => 'Example\Greeting\GreetingExtension',
                'config' => 'addons/greeting/wiring.neon',
                'builtIn' => false,
            ]],
            $decoded['modules'],
        );
        self::assertStringContainsString('@source "../../addons/greeting";', $manifest->sourcesCss());
    }

    public function testAModuleThatIsSwitchedOffIsNowhereInTheManifest(): void
    {
        $json = $this->manifest(['shop' => true, 'cms' => false, 'crm' => false])->modulesJson();

        self::assertStringNotContainsString('cms', $json);
        self::assertStringNotContainsString('Crm', $json);
    }

    /**
     * The stylesheet is what tells the CSS build which templates to read. A
     * switched-off module left in it would put that module's classes into the
     * bundle of a build that cannot render them.
     */
    public function testTheStylesheetPointsAtCoreAndAtTheEnabledModulesOnly(): void
    {
        $css = $this->manifest(['shop' => true, 'cms' => false, 'crm' => false])->sourcesCss();

        self::assertStringContainsString('@source "../../src/Core";', $css);
        self::assertStringContainsString('@source "../../src/Shop";', $css);
        self::assertStringNotContainsString('Cms', $css);
        self::assertStringNotContainsString('Crm', $css);
    }

    public function testWritingPutsBothFilesUnderTheBuildDirectoryAndSaysWhereTheyWent(): void
    {
        $written = $this->manifest(['shop' => true, 'cms' => true, 'crm' => true])->write();

        self::assertSame(
            [
                $this->root . '/var/build/modules.json',
                $this->root . '/var/build/sources.css',
            ],
            $written,
        );
        self::assertFileExists($written[0]);
        self::assertFileExists($written[1]);
    }

    public function testWritingTwiceLeavesTheSameFiles(): void
    {
        $manifest = $this->manifest(['shop' => true, 'cms' => false, 'crm' => false]);
        $manifest->write();
        $first = FileSystem::read($this->root . '/var/build/modules.json');

        $manifest->write();

        self::assertSame($first, FileSystem::read($this->root . '/var/build/modules.json'));
    }

    /** @param array<string, bool> $modules */
    private function manifest(array $modules): BuildManifest
    {
        return new BuildManifest(ModuleList::of($modules, $this->root));
    }
}
