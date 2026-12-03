<?php

declare(strict_types=1);

namespace Trilobit\Tests\Unit\Core\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Module\Module;

/**
 * One module, seen as the handful of paths and class names that describe it.
 *
 * A built-in module derives all of them from its name, which is what lets the
 * configuration say `shop: true` and nothing else. A described module is given
 * them instead, and the claims about it are that it answers with what it was
 * given and that what it was given is checked before anything uses it.
 */
#[CoversClass(Module::class)]
final class ModuleTest extends TestCase
{
    private const string ROOT = '/opt/app';

    /**
     * The module here is invented rather than one of the real ones, because
     * the claim is about the convention and not about any module honouring it.
     * A test written against a real module would keep passing if the
     * convention were dropped and that one module hard-wired instead.
     */
    public function testTheNameDecidesEveryPathAndClassName(): void
    {
        $module = Module::named('widget', self::ROOT);

        self::assertSame('widget', $module->name);
        self::assertSame('Widget', $module->label());
        self::assertSame('Trilobit\Widget', $module->namespace());
        self::assertSame('/opt/app/src/Widget', $module->directory());
        self::assertSame('src/Widget', $module->relativeDirectory());
        self::assertSame('/opt/app/src/Widget/config/services.neon', $module->configFile());
        self::assertSame('Trilobit\Widget\DI\WidgetExtension', $module->extensionClass());
    }

    /**
     * A name is a single lower-case word because it becomes a directory, a
     * namespace and a service prefix at once. Rejecting anything else here is
     * cheaper than discovering half way through a compile that the name was a
     * path fragment.
     */
    #[DataProvider('namesThatAreNotAllowed')]
    public function testANameThatWouldNotSurviveBeingAPathIsRefused(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Module::named($name, self::ROOT);
    }

    /** @return iterable<string, array{string}> */
    public static function namesThatAreNotAllowed(): iterable
    {
        yield 'empty' => [''];
        yield 'capitalised' => ['Shop'];
        yield 'with a separator' => ['shop/admin'];
        yield 'walking up the tree' => ['..'];
        yield 'starting with a digit' => ['2shop'];
        yield 'with a space' => ['web shop'];
        // A pattern ending in `$` lets one trailing newline through.
        yield 'with a trailing newline' => ["shop\n"];
    }

    /**
     * Core, the application and the style guide already answer to these
     * names: as a service prefix, as a table prefix or as a segment of an
     * address. A module of the same name would be registered over them.
     */
    #[DataProvider('reservedNames')]
    public function testANameThatIsAlreadyTakenIsRefused(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'" . $name . "'");

        Module::named($name, self::ROOT);
    }

    #[DataProvider('reservedNames')]
    public function testANameThatIsAlreadyTakenIsRefusedToADescribedModuleToo(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'" . $name . "'");

        Module::described($name, self::ROOT, 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension');
    }

    /** @return iterable<string, array{string}> */
    public static function reservedNames(): iterable
    {
        yield 'core' => ['core'];
        yield 'app' => ['app'];
        yield 'styleguide' => ['styleguide'];
    }

    public function testAModuleNamedByTheConventionIsBuiltIn(): void
    {
        self::assertTrue(Module::named('widget', self::ROOT)->isBuiltIn());
    }

    /**
     * A described module says where it is rather than having it derived, so
     * the convention above must not leak into any of its answers: the values
     * here are chosen so that none of them is what the name would imply.
     */
    public function testADescribedModuleAnswersWithWhatItsDescriptorSays(): void
    {
        $module = Module::described(
            'hello',
            self::ROOT,
            'addons/greeting',
            'Example\Greeting',
            'Example\Greeting\Wiring\GreetingExtension',
            'wiring/module.neon',
        );

        self::assertSame('hello', $module->name);
        self::assertSame('Hello', $module->label());
        self::assertSame('Example\Greeting', $module->namespace());
        self::assertSame('/opt/app/addons/greeting', $module->directory());
        self::assertSame('addons/greeting', $module->relativeDirectory());
        self::assertSame('/opt/app/addons/greeting/wiring/module.neon', $module->configFile());
        self::assertSame('addons/greeting/wiring/module.neon', $module->relativeConfigFile());
        self::assertSame('Example\Greeting\Wiring\GreetingExtension', $module->extensionClass());
        self::assertFalse($module->isBuiltIn());
    }

    public function testABuiltInModuleSaysWhereItsConfigurationIsFromTheRoot(): void
    {
        self::assertSame('src/Widget/config/services.neon', Module::named('widget', self::ROOT)->relativeConfigFile());
    }

    public function testADescribedModuleKeepsItsConfigurationWhereABuiltInOneDoesUnlessItSaysOtherwise(): void
    {
        $module = Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension');

        self::assertSame('/opt/app/addons/hello/config/services.neon', $module->configFile());
    }

    #[DataProvider('namesThatAreNotAllowed')]
    public function testADescribedModuleIsHeldToTheSameNames(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Module::described($name, self::ROOT, 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension');
    }

    /**
     * Every tool - the boot, the asset build, the stylesheet, deptrac - sees a
     * module as one path under the root. A directory that leaves the root, or
     * that names the same place two ways, would be a module some of them find
     * and others do not.
     */
    #[DataProvider('pathsThatAreNotInside')]
    public function testADescribedModuleLivesInsideTheRoot(string $directory): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'hello'");

        Module::described('hello', self::ROOT, $directory, 'Example\Hello', 'Example\Hello\HelloExtension');
    }

    #[DataProvider('pathsThatAreNotInside')]
    public function testADescribedModulesConfigurationLivesInsideTheModule(string $file): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'hello'");

        Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', 'Example\Hello\HelloExtension', $file);
    }

    /** @return iterable<string, array{string}> */
    public static function pathsThatAreNotInside(): iterable
    {
        yield 'empty' => [''];
        yield 'absolute' => ['/opt/elsewhere/hello'];
        yield 'walking up the tree' => ['../hello'];
        yield 'walking up half way' => ['addons/../../hello'];
        yield 'the same directory' => ['.'];
        yield 'not normalized' => ['addons/./hello'];
        yield 'with a doubled separator' => ['addons//hello'];
        yield 'with a trailing separator' => ['addons/hello/'];
        yield 'with a backslash' => ['addons\hello'];
        yield 'with a drive' => ['C:/hello'];
        yield 'with a trailing newline' => ["addons/hello\n"];
    }

    #[DataProvider('namesThatAreNotPhpNames')]
    public function testADescribedModulesNamespaceIsAPhpNamespace(string $namespace): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'hello'");

        Module::described('hello', self::ROOT, 'addons/hello', $namespace, 'Example\Hello\HelloExtension');
    }

    #[DataProvider('namesThatAreNotPhpNames')]
    public function testADescribedModulesExtensionIsAPhpClassName(string $class): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'hello'");

        Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', $class);
    }

    /**
     * The extension is the class the boot registers under the module's name,
     * so it has to be the module's own. One named from somewhere else - another
     * module's, say - would register that module under this one's prefix,
     * whether or not that module is switched on.
     */
    #[DataProvider('extensionsOutsideTheNamespace')]
    public function testADescribedModulesExtensionIsInItsOwnNamespace(string $class): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'hello'");

        Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', $class);
    }

    /** @return iterable<string, array{string}> */
    public static function extensionsOutsideTheNamespace(): iterable
    {
        yield 'another module\'s' => ['Example\Other\DI\OtherExtension'];
        yield 'beside the namespace' => ['Example\HelloExtension'];
        yield 'in a namespace only starting the same' => ['Example\Hellos\HelloExtension'];
        yield 'the namespace itself' => ['Example\Hello'];
    }

    /**
     * The one name that reaches the PHP-name check on its own: an extension
     * in the module's namespace, so that nothing else refuses it first.
     */
    public function testAnExtensionWithATrailingNewlineIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not a PHP name');

        Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', "Example\\Hello\\HelloExtension\n");
    }

    /** Class names are not case-sensitive in PHP, so neither is this. */
    public function testAnExtensionInItsNamespaceWrittenInOtherLettersIsAccepted(): void
    {
        $module = Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', 'example\hello\HelloExtension');

        self::assertSame('example\hello\HelloExtension', $module->extensionClass());
    }

    /** @return iterable<string, array{string}> */
    public static function namesThatAreNotPhpNames(): iterable
    {
        yield 'empty' => [''];
        yield 'with a leading separator' => ['\Example\Hello'];
        yield 'with a trailing separator' => ['Example\Hello\\'];
        yield 'with a doubled separator' => ['Example\\\\Hello'];
        yield 'with a slash' => ['Example/Hello'];
        yield 'starting with a digit' => ['Example\2Hello'];
        yield 'with a space' => ['Example\Hello World'];
        yield 'with a trailing newline' => ["Example\\Hello\n"];
    }

    /**
     * What the boot hands the container about a module, and what the
     * container makes of it again: the same descriptor, built in or not.
     */
    public function testABuiltInModuleSurvivesBeingAParameter(): void
    {
        $module = Module::named('widget', self::ROOT);

        self::assertSame(
            [
                'builtIn' => true,
                'directory' => 'src/Widget',
                'namespace' => 'Trilobit\Widget',
                'extension' => 'Trilobit\Widget\DI\WidgetExtension',
                'config' => 'config/services.neon',
            ],
            $module->toParameter(),
        );
        self::assertEquals($module, Module::fromParameter('widget', self::ROOT, $module->toParameter()));
    }

    /**
     * A configuration file merged into the parameter may hand the keys back
     * in another order; the module is the same module.
     */
    public function testABuiltInModuleIsReadFromAParameterWhateverTheOrderOfItsKeys(): void
    {
        $module = Module::named('widget', self::ROOT);

        self::assertEquals(
            $module,
            Module::fromParameter('widget', self::ROOT, array_reverse($module->toParameter(), true)),
        );
    }

    public function testADescribedModuleSurvivesBeingAParameter(): void
    {
        $module = Module::described(
            'hello',
            self::ROOT,
            'addons/greeting',
            'Example\Greeting',
            'Example\Greeting\Wiring\GreetingExtension',
            'wiring/module.neon',
        );

        self::assertSame(
            [
                'builtIn' => false,
                'directory' => 'addons/greeting',
                'namespace' => 'Example\Greeting',
                'extension' => 'Example\Greeting\Wiring\GreetingExtension',
                'config' => 'wiring/module.neon',
            ],
            $module->toParameter(),
        );

        $again = Module::fromParameter('hello', self::ROOT, $module->toParameter());

        self::assertEquals($module, $again);
        self::assertFalse($again->isBuiltIn());
    }

    /**
     * A parameter is checked as a descriptor is, because it is one: a
     * described module read back from it is described again.
     */
    public function testADescribedModuleReadFromAParameterIsCheckedAgain(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'hello'");

        Module::fromParameter('hello', self::ROOT, [
            'builtIn' => false,
            'directory' => '../hello',
            'namespace' => 'Example\Hello',
            'extension' => 'Example\Hello\HelloExtension',
            'config' => 'config/services.neon',
        ]);
    }

    /**
     * A built-in module is its name and nothing else. One said to be built
     * in and to live somewhere the name does not lead is refused rather than
     * moved quietly back to where the name leads.
     */
    public function testABuiltInModuleThatSaysItLivesElsewhereIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("'widget'");

        Module::fromParameter('widget', self::ROOT, [
            ...Module::named('widget', self::ROOT)->toParameter(),
            'directory' => 'addons/widget',
        ]);
    }

    public function testAModuleWhoseExtensionClassIsMissingSaysWhichClassItLookedFor(): void
    {
        $module = Module::named('nosuchmodule', self::ROOT);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Trilobit\Nosuchmodule\DI\NosuchmoduleExtension');

        $module->createExtension();
    }

    /**
     * The message of a built-in module points at src/<Name>/DI, because that
     * is where the convention puts the class. A described module chose its
     * own place, and being sent to a directory it never had would be a second
     * mistake on top of the first.
     */
    public function testADescribedModuleWhoseExtensionClassIsMissingIsNotSentToTheConvention(): void
    {
        $module = Module::described('hello', self::ROOT, 'addons/hello', 'Example\Hello', 'Example\Hello\NoSuchExtension');

        try {
            $module->createExtension();
            self::fail('a missing extension class was accepted');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Example\Hello\NoSuchExtension', $exception->getMessage());
            self::assertStringNotContainsString('/DI', $exception->getMessage());
            self::assertStringContainsString('descriptor', $exception->getMessage());
        }
    }
}
