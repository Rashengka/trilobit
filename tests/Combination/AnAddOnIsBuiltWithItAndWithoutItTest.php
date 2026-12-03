<?php

declare(strict_types=1);

namespace Trilobit\Tests\Combination;

use Dom\HTMLDocument;
use Hello\DI\HelloExtension;
use Nette\Application\InvalidPresenterException;
use Nette\Application\IPresenterFactory;
use Nette\DI\Container;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Build\BuildManifest;
use Trilobit\Core\Content\ReservedSegments;
use Trilobit\Core\DI\CoreExtension;
use Trilobit\Core\Module\ContributionOwners;
use Trilobit\Core\Module\ModuleList;
use Trilobit\Tests\AddOns;
use Trilobit\Tests\Modules;

/**
 * A module that does not live under src/ and whose namespace is not
 * Trilobit's is a module like any other: the boot registers it, the router
 * sends its address to it, its page is drawn inside Core's front layout with
 * its own script after the shared one, and the asset build is told about it.
 *
 * The module is tests/Fixtures/addons/hello, described rather than built in.
 * The combination suite does not switch an add-on on and off with everything
 * else - every module doubles the number of builds, see BudgetTest - so it
 * is asked about here in two builds: every declared module with it, and the
 * same modules without it. What the first has, the second must not. The
 * reservation of its address is asked of a third, with the add-on listed and
 * switched off.
 *
 * The migrations and the tables of the same module are asked about in
 * Trilobit\Tests\Integration\Doctrine\AnAddOnMigratesItsOwnTablesTest, because
 * that question needs a database and these do not.
 */
#[CoversNothing]
final class AnAddOnIsBuiltWithItAndWithoutItTest extends TestCase
{
    private static ?Container $with = null;

    private static ?Container $without = null;

    private static ?Container $switchedOff = null;

    public function testTheBuildWithItHasItsServicesUnderItsName(): void
    {
        $services = array_keys($this->with()->getServiceDescriptors());

        self::assertContains('hello.routes', $services);

        $listed = [];
        foreach ($this->with()->getByType(ModuleList::class)->enabled() as $module) {
            $listed[$module->name] = $module->extensionClass();
        }

        self::assertSame(HelloExtension::class, $listed['hello'] ?? null);
    }

    public function testTheBuildWithoutItHasNoneOfItsServices(): void
    {
        $services = array_keys($this->without()->getServiceDescriptors());

        self::assertSame([], array_values(array_filter(
            $services,
            static fn(string $name): bool => str_starts_with($name, 'hello.'),
        )));
    }

    /** Core reads the owner of a contribution off its name, and the add-on's name is one it knows. */
    public function testItsContributionsBelongToIt(): void
    {
        $owners = $this->with()->getByType(ContributionOwners::class);
        $contributions = array_combine(
            $owners->servicesOf(CoreExtension::TAG_ROUTE_PROVIDER),
            $owners->ownersOf(CoreExtension::TAG_ROUTE_PROVIDER),
        );

        self::assertSame('hello', $contributions['hello.routes'] ?? null);
    }

    public function testTheRouterSendsItsAddressToIt(): void
    {
        $match = Build::match($this->with(), '/hello');

        self::assertNotNull($match, '/hello is not routed in the build with the add-on');
        self::assertSame('Hello:Front:Status', $match['presenter'] ?? null);
        self::assertSame('default', $match['action'] ?? null);
    }

    /**
     * Listed and switched off, the add-on's name is reserved, as every listed
     * module's is, so its address is never looked up as content: nobody
     * routes /hello in that build, and no page could be put there. The
     * reservation is asked about directly, because the router alone answers
     * null for a reserved segment and for a path the content registry happens
     * not to have, and only the first is the claim.
     */
    public function testItsAddressIsReservedWhenItIsSwitchedOff(): void
    {
        self::assertTrue(
            $this->switchedOff()->getByType(ReservedSegments::class)->isReserved('hello'),
            'the name of a listed, switched-off add-on is not reserved',
        );
        self::assertNull(Build::match($this->switchedOff(), '/hello'));
    }

    /**
     * A build that has never heard of the add-on reserves nothing for it:
     * /hello is an address like any other there. Without this, a list of
     * reservations that held every word would pass the test above.
     */
    public function testItsAddressIsNotReservedWithoutIt(): void
    {
        self::assertFalse($this->without()->getByType(ReservedSegments::class)->isReserved('hello'));
    }

    public function testItsPageIsDrawnInsideCoresFrontLayout(): void
    {
        $page = $this->page();

        self::assertNotNull($page->querySelector('body[data-testid="layout"]'), 'the page is not drawn in the front layout');
        self::assertNotNull(
            $page->querySelector('[data-testid="layout-content"] [data-testid="hello-status"]'),
            'the page\'s content is not where the layout draws content',
        );
    }

    /** The shared bundle first, then the add-on's own; nothing else, nothing twice. */
    public function testItsPageLoadsTheSharedScriptAndThenItsOwn(): void
    {
        $sources = [];
        foreach ($this->page()->querySelectorAll('script[src]') as $script) {
            $sources[] = (string) preg_replace('~\?.*\z~', '', (string) $script->getAttribute('src'));
        }

        self::assertSame(['app-test-fixture.js', 'hello-entry-test-fixture.js'], array_map(basename(...), $sources));
    }

    public function testItsPresenterIsUnknownWithoutIt(): void
    {
        $this->expectException(InvalidPresenterException::class);

        $this->without()->getByType(IPresenterFactory::class)->createPresenter('Hello:Front:Status');
    }

    /**
     * What the asset build reads: the add-on by the directory its descriptor
     * gives, marked as not built in. In memory only - written, it would be the
     * file the real build of this checkout reads.
     */
    public function testTheAssetBuildIsToldWhereItIs(): void
    {
        $hello = $this->manifestEntry(AddOns::allOnWithHello(), 'hello');

        self::assertNotNull($hello, 'the manifest of the build with the add-on does not list it');
        self::assertSame(AddOns::HELLO_DIRECTORY, $hello['directory'] ?? null);
        self::assertSame(AddOns::HELLO_NAMESPACE, $hello['namespace'] ?? null);
        self::assertSame(AddOns::HELLO_DIRECTORY . '/config/services.neon', $hello['config'] ?? null);
        self::assertFalse($hello['builtIn'] ?? null);
    }

    public function testTheAssetBuildHearsNothingOfItWithoutIt(): void
    {
        $manifest = new BuildManifest(Modules::allOn());

        self::assertNull($this->manifestEntry(Modules::allOn(), 'hello'));
        self::assertStringNotContainsString(AddOns::HELLO_DIRECTORY, $manifest->modulesJson());
        self::assertStringNotContainsString(AddOns::HELLO_DIRECTORY, $manifest->sourcesCss());
    }

    public function testTheStylesheetBuildLooksInItsDirectory(): void
    {
        self::assertStringContainsString(
            '@source "../../' . AddOns::HELLO_DIRECTORY . '";',
            new BuildManifest(AddOns::allOnWithHello())->sourcesCss(),
        );
    }

    private function page(): HTMLDocument
    {
        return HTMLDocument::createFromString(Build::render($this->with(), 'Hello:Front:Status'), LIBXML_NOERROR);
    }

    /** @return array<mixed>|null */
    private function manifestEntry(ModuleList $modules, string $name): ?array
    {
        $manifest = json_decode(new BuildManifest($modules)->modulesJson(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertIsArray($manifest['modules'] ?? null);

        foreach ($manifest['modules'] as $entry) {
            if (is_array($entry) && ($entry['name'] ?? null) === $name) {
                return $entry;
            }
        }

        return null;
    }

    private function with(): Container
    {
        return self::$with ??= Build::freshlyOf(AddOns::allOnWithHello());
    }

    private function without(): Container
    {
        return self::$without ??= Build::freshlyOf(Modules::allOn());
    }

    private function switchedOff(): Container
    {
        return self::$switchedOff ??= Build::freshlyOf(Modules::allOn()->with(AddOns::hello(), false));
    }
}
