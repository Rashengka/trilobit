<?php

declare(strict_types=1);

namespace Trilobit\Tests\Integration;

use Nette\DI\Container;
use Nette\InvalidStateException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use Trilobit\Core\Admin\Menu\Menu;
use Trilobit\Core\Bootstrap;
use Trilobit\Core\DI\CoreExtension;
use Trilobit\Core\Module\ContributionOwners;
use Trilobit\Core\Module\ModuleList;
use Trilobit\Tests\Boot;
use Trilobit\Tests\Double\Admin\PublicPageMenu;
use Trilobit\Tests\Modules;

/**
 * Whatever a build collects through one of Core's tags belongs to somebody:
 * to Core itself or to a module that is switched on.
 *
 * The owner is read off the service's name - the part before the first dot,
 * which is the prefix an extension registers its services under - and it is
 * read by Core while the container is compiled, so a module cannot forget to
 * say it. What a module can do is register a service under somebody else's
 * name; nothing here stands against that, and review of the module's code
 * does.
 *
 * What is asserted is the other direction: a tagged service nobody owns - one
 * from a configuration file with no name, one under a prefix that is no
 * module's, one under the prefix of a module this build has switched off -
 * stops the compilation. A contribution without an owner could not be taken
 * away with its module, and a build that served it anyway would look exactly
 * like a healthy one.
 */
#[CoversNothing]
final class EveryContributionHasAnOwnerTest extends TestCase
{
    /**
     * The list the check reads is the one this suite walks, so it has to be
     * complete: a tag Core declares for modules to hand things through and
     * leaves out of it would carry contributions nobody checks the owner of.
     * Every public tag constant is such a tag; the console's is private,
     * because a command is the framework's to find.
     */
    public function testEveryPublicTagOfCoreIsAContributionTag(): void
    {
        $declared = [];
        foreach (new ReflectionClass(CoreExtension::class)->getReflectionConstants() as $constant) {
            if ($constant->isPublic() && str_starts_with($constant->getName(), 'TAG_')) {
                $value = $constant->getValue();
                self::assertIsString($value, $constant->getName());
                $declared[] = $value;
            }
        }

        self::assertNotSame([], $declared);
        self::assertSame([], array_values(array_diff($declared, CoreExtension::CONTRIBUTION_TAGS)));
    }

    /**
     * A filter written later asks by tag, and a misspelt tag answered with an
     * empty list would read as "nothing contributes here".
     */
    public function testATagThatIsNotAContributionTagIsRefused(): void
    {
        $owners = Boot::container(Modules::allOn())->getByType(ContributionOwners::class);

        try {
            $owners->ownersOf('console.command');
            self::fail('ownersOf() answered for a tag nothing is collected through.');
        } catch (InvalidStateException $refusal) {
            self::assertStringContainsString("'console.command'", $refusal->getMessage());
        }

        $this->expectException(InvalidStateException::class);
        $this->expectExceptionMessage("'trilobit.route_providers'");
        $owners->servicesOf('trilobit.route_providers');
    }

    public function testEveryContributionInTheWidestBuildBelongsToCoreOrAnEnabledModule(): void
    {
        $modules = Modules::allOn();
        $container = Boot::container($modules, styleguide: true);
        $owners = $container->getByType(ContributionOwners::class);
        $valid = ['core', ...$modules->enabledNames()];

        $counted = 0;
        foreach (CoreExtension::CONTRIBUTION_TAGS as $tag) {
            // The compiled container lists a tag's services by name, which is
            // not the order the collectors are handed them in; that order is
            // the next test's.
            $services = $owners->servicesOf($tag);
            $indexed = array_keys($container->findByTag($tag));
            sort($indexed);
            $listed = $services;
            sort($listed);
            self::assertSame($indexed, $listed, $tag);

            $expected = [];
            foreach ($services as $service) {
                $owner = explode('.', $service, 2)[0];
                self::assertContains($owner, $valid, sprintf('%s under %s', $service, $tag));
                $expected[] = $owner;
            }

            self::assertSame($expected, $owners->ownersOf($tag), $tag);
            $counted += count($services);
        }

        // Every enabled module contributes something, so each of them has to
        // turn up as an owner - otherwise the loop above passed on a build
        // whose modules contributed nothing it looked at.
        foreach ($valid as $owner) {
            self::assertTrue($this->ownsSomething($owners, $owner), sprintf('%s owns no contribution', $owner));
        }

        self::assertGreaterThan(count($valid), $counted);
    }

    /**
     * The order is asserted against a collector itself, because the collector
     * is what a later filter will stand beside, pairing the n-th thing it holds
     * with the n-th owner. The menu is the collector asked because in this
     * build it holds services of more than one owner.
     *
     * What the collector was handed is read out of it rather than added to its
     * interface: an accessor written only for this test would be one more way
     * for something else to reach the providers.
     */
    public function testTheServicesAreListedInTheOrderTheCollectorHoldsThem(): void
    {
        $container = Boot::container(Modules::allOn());
        $owners = $container->getByType(ContributionOwners::class);
        $services = $owners->servicesOf(CoreExtension::TAG_ADMIN_MENU_PROVIDER);

        self::assertGreaterThan(1, count(array_unique($owners->ownersOf(CoreExtension::TAG_ADMIN_MENU_PROVIDER))));
        self::assertSame(
            array_map($container->getService(...), $services),
            $this->providersHeldBy($container->getByType(Menu::class)),
        );
    }

    public function testATaggedServiceUnderAPrefixNoModuleHasStopsTheCompilation(): void
    {
        $this->expectOwnerless("'nobody\\.menu'", CoreExtension::TAG_ADMIN_MENU_PROVIDER);

        $this->buildWith(['nobody.menu' => $this->menu()]);
    }

    public function testATaggedServiceWithoutANameStopsTheCompilation(): void
    {
        // The container numbers a service it was given no name for.
        $this->expectOwnerless("'\\d+'", CoreExtension::TAG_ADMIN_MENU_PROVIDER);

        $this->buildWith([$this->menu()]);
    }

    public function testATaggedServiceNamedWithoutADotStopsTheCompilation(): void
    {
        $this->expectOwnerless("'loneMenu'", CoreExtension::TAG_ADMIN_MENU_PROVIDER);

        $this->buildWith(['loneMenu' => $this->menu()]);
    }

    /**
     * The case the whole rule is for: the prefix is a real module's, but this
     * build has that module switched off, so switching it off would not take
     * the contribution away with it.
     */
    public function testATaggedServiceUnderTheNameOfASwitchedOffModuleStopsTheCompilation(): void
    {
        $this->expectOwnerless("'shop\\.strayMenu'", CoreExtension::TAG_ADMIN_MENU_PROVIDER, ['cms', 'crm']);

        Boot::container(
            ModuleList::of(['cms' => true, 'crm' => true, 'shop' => false], Bootstrap::rootDirectory()),
            config: ['services' => ['shop.strayMenu' => $this->menu()]],
        );
    }

    /**
     * @param string $service a pattern for the service the message has to name
     * @param list<string> $modules the modules the message has to offer as owners, beside Core
     */
    private function expectOwnerless(string $service, string $tag, ?array $modules = null): void
    {
        $owners = implode(', ', ['core', ...($modules ?? Modules::allOn()->enabledNames())]);
        $this->expectException(InvalidStateException::class);
        $this->expectExceptionMessageMatches(sprintf(
            '~^Service %s is tagged %s.*\\(%s\\).*fails closed~s',
            $service,
            preg_quote($tag, '~'),
            preg_quote($owners, '~'),
        ));
    }

    /** @param array<int|string, array<string, mixed>> $services */
    private function buildWith(array $services): Container
    {
        return Boot::container(Modules::allOn(), config: ['services' => $services]);
    }

    /** @return array<string, mixed> */
    private function menu(): array
    {
        return [
            'factory' => PublicPageMenu::class,
            'autowired' => false,
            'tags' => [CoreExtension::TAG_ADMIN_MENU_PROVIDER],
        ];
    }

    /** @return list<mixed> */
    private function providersHeldBy(Menu $menu): array
    {
        $providers = new ReflectionProperty(Menu::class, 'providers')->getValue($menu);
        self::assertIsIterable($providers);

        return array_values(is_array($providers) ? $providers : iterator_to_array($providers, false));
    }

    private function ownsSomething(ContributionOwners $owners, string $owner): bool
    {
        return array_any(CoreExtension::CONTRIBUTION_TAGS, static fn(string $tag): bool => in_array($owner, $owners->ownersOf($tag), true));
    }
}
