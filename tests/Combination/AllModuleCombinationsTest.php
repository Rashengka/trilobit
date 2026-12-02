<?php

declare(strict_types=1);

namespace Trilobit\Tests\Combination;

use Doctrine\Migrations\DependencyFactory;
use Dom\HTMLDocument;
use Nette\Application\InvalidPresenterException;
use Nette\Application\IPresenterFactory;
use Nette\DI\Container;
use Nette\Security\User as SignedIn;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Admin\Menu\Menu;
use Trilobit\Core\Admin\Menu\MenuItem;
use Trilobit\Core\Doctrine\TableName;
use Trilobit\Core\Security\Identity;
use Trilobit\Tests\Database;
use Trilobit\Tests\Migrations;

/**
 * Every build the application can be shipped as, started once each.
 *
 * Core plus any subset of the switchable modules is eight builds, and all
 * eight are customers somebody could have. The claim is narrow on purpose: the
 * container compiles, a switched-off module is absent from it, the homepage
 * answers, and a path belonging to a switched-off module is not claimed by
 * anybody. Whether a module does its job is a question for its own suite.
 *
 * The second of those claims is the one that makes "switched off" mean
 * something. A module that only hid its menu entry would pass a screenshot and
 * fail here, because its services would still be in the container.
 */
#[CoversNothing]
final class AllModuleCombinationsTest extends TestCase
{
    private static float $startedAt = 0.0;

    public static function setUpBeforeClass(): void
    {
        self::$startedAt = microtime(true);
    }

    public static function tearDownAfterClass(): void
    {
        Clock::record(microtime(true) - self::$startedAt);
    }

    /**
     * @param list<string> $enabled
     */
    #[DataProviderExternal(Build::class, 'everyCombination')]
    public function testTheContainerCompiles(array $enabled): void
    {
        self::assertNotSame([], Build::serviceNames(Build::container($enabled)));
    }

    /**
     * A module names its services after itself, so the prefix is what a build
     * can be measured by. Counting services would be brittle; the presence of
     * a namespace is not.
     *
     * @param list<string> $enabled
     */
    #[DataProviderExternal(Build::class, 'everyCombination')]
    public function testOnlyTheEnabledModulesHaveServices(array $enabled): void
    {
        $names = Build::serviceNames(Build::container($enabled));

        foreach (Build::switchable() as $module) {
            $owned = array_values(array_filter(
                $names,
                static fn(string $name): bool => str_starts_with($name, $module . '.'),
            ));

            if (in_array($module, $enabled, true)) {
                self::assertNotSame([], $owned, sprintf('%s is enabled and has no service of its own', $module));
            } else {
                self::assertSame([], $owned, sprintf('%s is switched off and is still in the container', $module));
            }
        }
    }

    /**
     * @param list<string> $enabled
     */
    #[DataProviderExternal(Build::class, 'everyCombination')]
    public function testTheHomepageAnswersInsideTheLayout(array $enabled): void
    {
        $document = HTMLDocument::createFromString(
            Build::render(Build::container($enabled), 'Core:Front:Home'),
            LIBXML_NOERROR,
        );

        self::assertNotNull($document->querySelector('[data-testid="layout"]'));
        self::assertSame('Trilobit', $document->querySelector('[data-testid="homepage-headline"]')?->textContent);
    }

    /**
     * A finding from clicking through the running application: the homepage
     * had no way into the section of any enabled module. Every enabled
     * module has to leave a real link on the homepage, and a module that is
     * switched off has to leave neither an empty entry nor a link that
     * points nowhere - the routed path itself has to be gone, the same way
     * testOnlyTheEnabledModulesHaveRoutes above proves it is.
     *
     * @param list<string> $enabled
     */
    #[DataProviderExternal(Build::class, 'everyCombination')]
    public function testTheHomepageLinksToEachEnabledModule(array $enabled): void
    {
        $container = Build::container($enabled);
        $document = HTMLDocument::createFromString(
            Build::render($container, 'Core:Front:Home'),
            LIBXML_NOERROR,
        );

        foreach (Build::switchable() as $module) {
            $link = $document->querySelector(sprintf('[data-testid="signpost-%s"]', $module));

            if (!in_array($module, $enabled, true)) {
                self::assertNull($link, sprintf('%s is switched off and still has a homepage link', $module));

                continue;
            }

            self::assertNotNull($link, sprintf('%s is enabled and has no homepage link', $module));
            self::assertSame(ucfirst($module), $link->textContent);

            $href = $link->getAttribute('href');
            self::assertNotNull($href, sprintf('%s homepage link carries no href', $module));
            self::assertNotSame('', $href, sprintf('%s homepage link has an empty href', $module));

            self::assertSame(
                Build::match($container, $href)['presenter'] ?? null,
                ucfirst($module) . ':Front:Status',
                sprintf('%s homepage link does not resolve through the router to the module', $module),
            );
        }
    }

    /**
     * The router has no catch-all route, which is what lets this be an
     * assertion rather than a hope: a path nobody claimed comes back as null.
     *
     * @param list<string> $enabled
     */
    #[DataProviderExternal(Build::class, 'everyCombination')]
    public function testOnlyTheEnabledModulesHaveRoutes(array $enabled): void
    {
        $container = Build::container($enabled);

        foreach (Build::switchable() as $module) {
            $match = Build::match($container, '/' . $module);

            if (in_array($module, $enabled, true)) {
                self::assertNotNull($match, sprintf('%s is enabled and its path is not routed', $module));
                self::assertSame(ucfirst($module) . ':Front:Status', $match['presenter'] ?? null);
            } else {
                self::assertNull($match, sprintf('%s is switched off and its path is still routed', $module));
            }
        }
    }

    /**
     * The presenter mapping is the other half of "switched off", and the half
     * a person meets: a link into a module that is not in this build has to
     * fail loudly rather than render an empty page. A module contributes its
     * own mapping from its own configuration file, so a build without it has
     * no mapping and the framework says the presenter does not exist.
     *
     * @param list<string> $enabled
     */
    #[DataProviderExternal(Build::class, 'everyCombination')]
    public function testOnlyTheEnabledModulesHaveAPageToRender(array $enabled): void
    {
        $container = Build::container($enabled);

        foreach (Build::switchable() as $module) {
            $presenter = ucfirst($module) . ':Front:Status';

            if (!in_array($module, $enabled, true)) {
                self::assertNotNull(
                    $this->refusalOf($container, $presenter),
                    sprintf('%s is switched off and its presenter still resolves', $module),
                );

                continue;
            }

            $document = HTMLDocument::createFromString(
                Build::render($container, $presenter),
                LIBXML_NOERROR,
            );

            self::assertNotNull(
                $document->querySelector('[data-testid="layout"]'),
                sprintf('%s renders outside the shared layout', $module),
            );
            self::assertSame(
                ucfirst($module),
                $document->querySelector('[data-testid="module-status-name"]')?->textContent,
            );
        }
    }

    /**
     * The schema of a build, made the way a customer's is made: by running the
     * migrations, not by asking the mapping for a schema. A schema built from
     * metadata would be right every time and would never once have shown that
     * the migrations themselves are complete.
     *
     * Two claims in one act, because they are one act: the migrations of this
     * build run to the end and leave nothing outstanding, and what they leave
     * behind is the tables of the enabled modules and no others. The second is
     * what catches a migration put in the wrong module - a build without that
     * module would create its tables all the same, and nothing else would
     * notice until a customer switched it off.
     *
     * Tables are checked by the module their name carries rather than one by
     * one, because the claim is about which modules own tables here; which
     * tables a module owns is that module's own business and changes with it.
     *
     * @param list<string> $enabled
     */
    #[DataProviderExternal(Build::class, 'everyCombination')]
    public function testTheMigrationsRunAndLeaveTheTablesOfTheEnabledModules(array $enabled): void
    {
        $schema = Database::schemaFor(self::class, $enabled === [] ? 'core' : implode('_', $enabled));

        try {
            // Built after the schema exists, not taken from the cache: a
            // container remembers which database it was pointed at when it was
            // made. See Build::freshly().
            $container = Build::freshly($enabled);
            Migrations::run($container);

            self::assertCount(
                0,
                $container->getByType(DependencyFactory::class)->getMigrationStatusCalculator()->getNewMigrations(),
                'a migration was left unexecuted',
            );

            $owners = [];
            foreach (Database::tablesIn($schema) as $table) {
                $owner = TableName::moduleOf($table);
                self::assertNotNull($owner, $table . ' carries no module in its name');
                $owners[$owner] = true;
            }

            self::assertSame(
                ['core', ...$enabled],
                array_values(array_unique(['core', ...array_keys($owners)])),
                'the tables in the database do not belong to exactly the enabled modules',
            );

            foreach ($enabled as $module) {
                self::assertArrayHasKey($module, $owners, $module . ' is enabled and owns no table');
            }
        } finally {
            Database::drop($schema);
        }
    }

    /**
     * The administration menu is the second place the same mechanism is
     * visible, and the one a person would notice. It is asserted here so that
     * a module contributing to one collection point and not the other is a
     * failure now rather than a surprise when there is an administration to
     * render it in.
     *
     * What is counted is which modules contributed, not how many entries each
     * one did. A module with an administration worth the name has several
     * sections, and tying the claim to one entry apiece would make the rule
     * "a switched-off module contributes nothing" impossible to state without
     * rewriting it every time a module grows a page. The module an entry
     * belongs to is read off its destination, which is the only thing Core
     * knows about it.
     *
     * **Being switched on is not enough to be in here**, and that is the newer
     * half. A module contributes an entry when it has an administration page to
     * contribute one for; two of the three have none yet and contribute
     * nothing, where they used to contribute one entry apiece pointing at their
     * own public page - a way out of the administration, drawn in the bar of
     * the administration. So what is expected is the enabled modules that have
     * one, which is Trilobit\Tests\Combination\Build::withAnAdministration(),
     * and the rule that survives unchanged is the one this suite is for: a
     * module that is switched off is never in it.
     *
     * **Core is one of the contributors and is expected in every build**, and
     * that is a change of premise rather than of rule. It contributes the one
     * entry that leads into the section belonging to the installation itself
     * rather than to any business in it - see
     * Trilobit\Core\Admin\Menu\InstallationMenu - the way it contributes one
     * event listener whatever the build is made of. What is asked here is the
     * register, which holds everything the build has; who is shown what is a
     * question about a person and is asked of
     * Trilobit\Core\Admin\Menu\ReachableMenu, one layer further out.
     *
     * @param list<string> $enabled
     */
    #[DataProviderExternal(Build::class, 'everyCombination')]
    public function testTheAdminMenuHoldsEntriesFromExactlyTheEnabledModulesAndCore(array $enabled): void
    {
        $items = Build::container($enabled)->getByType(Menu::class)->items();

        $expected = [...array_intersect($enabled, Build::withAnAdministration()), 'core'];
        sort($expected);

        self::assertSame($expected, $this->modulesOf(array_map(
            static fn(MenuItem $item): string => $item->destination,
            $items,
        )));

        foreach ($items as $item) {
            self::assertNotSame('', $item->label, 'a menu entry with nothing to call it');
        }
    }

    /**
     * The same claim as above, made against the page a person actually looks
     * at rather than against the container behind it.
     *
     * This is the measured proof T07 is defined by, and it is made for every
     * build the application can be shipped as: the bar begins with the way back
     * to where this person's administration starts, and after it holds exactly
     * the entries the enabled modules contributed, each one resolving through
     * the router back into the module it belongs to.
     *
     * **The bar is drawn in every build now, including the one with no optional
     * module at all**, and that is the way back rather than an empty
     * navigation: a build with nothing switched on still has an administration
     * and still has a top to return to. It used to be absent there, which was
     * right while every entry came from a module.
     *
     * **Core is drawn here once, for the site's navigation, and not for the
     * installation.** Core contributes two entries: the arrangement of the
     * site's navigation, which is a business's own and therefore drawn for its
     * owner in every build (.ai/plans/10-menu-submenu-a-rozcestniky.md, M3),
     * and the way into the section belonging to the installation itself.
     * The second is not drawn, and its absence is the menu filter working
     * rather than Core contributing nothing: nobody in this suite administers
     * the installation - see
     * Trilobit\Tests\Double\Security\NobodySignedIn, which is what keeps that
     * question from being answered out of a table this suite has no schema
     * for. The way back is a different thing and is drawn: it is not a section,
     * it is asked of Trilobit\Core\Presentation\Admin\Landing, and for somebody
     * who administers no installation it leads to the overview. The identity is
     * invented rather than read from a database for the same reason: what is
     * under test is which entries the build has, and needing a database to ask
     * that would make this the slowest claim in the suite instead of one of the
     * cheapest.
     *
     * @param list<string> $enabled
     */
    #[DataProviderExternal(Build::class, 'everyCombination')]
    public function testTheRenderedAdministrationMenuIsTheWayBackAndTheAdministeredModules(array $enabled): void
    {
        $container = Build::container($enabled);
        $container->getByType(SignedIn::class)->login(new Identity(1, ['owner'], []));

        try {
            $document = HTMLDocument::createFromString(
                Build::render($container, 'Core:Admin:Dashboard'),
                LIBXML_NOERROR,
            );

            self::assertNotNull($document->querySelector('[data-testid="admin-layout"]'));

            $menu = $document->querySelector('[data-testid="admin-menu"]');
            self::assertNotNull($menu, 'no menu was drawn, so there is no way back either');

            $destinations = [];
            foreach ($menu->querySelectorAll('.c-nav__link') as $link) {
                self::assertNotSame('', $link->textContent ?? '', 'a menu entry with nothing to call it');

                $href = $link->getAttribute('href');
                self::assertNotNull($href);

                $presenter = Build::match($container, $href)['presenter'] ?? null;
                self::assertIsString(
                    $presenter,
                    'a menu entry was drawn as a link the router does not claim: ' . $href,
                );

                $destinations[] = $presenter;
            }

            self::assertSame(
                'Core:Admin:Dashboard',
                array_shift($destinations),
                'the bar does not begin with the way back to where the administration starts',
            );

            $expected = [...array_intersect($enabled, Build::withAnAdministration()), 'core'];
            sort($expected);

            self::assertSame(
                $expected,
                $this->modulesOf($destinations),
                'the drawn menu does not hold entries from exactly Core and the modules that have an administration',
            );
            self::assertContains(
                'Core:Admin:Navigation',
                $destinations,
                'the arrangement of the site\'s navigation is missing from the bar of the business\'s owner',
            );
        } finally {
            $container->getByType(SignedIn::class)->logout(clearIdentity: true);
        }
    }

    /**
     * The sentence the overview prints about the build counts the same thing
     * the bar above it holds.
     *
     * It is asserted because it has been wrong twice and looked right both
     * times. It counted the entries of the bar, so one module contributing two
     * sections made the page say four modules where three had contributed; and
     * once the bar begins with the way back, counting what is drawn would have
     * added one that nobody contributed. What it counts now is modules, once
     * each, Core's own left out - Core is in every build, and the sentence is
     * about what switching a module on adds.
     *
     * @param list<string> $enabled
     */
    #[DataProviderExternal(Build::class, 'everyCombination')]
    public function testTheOverviewCountsTheModulesThatPutASectionOnTheMenu(array $enabled): void
    {
        $container = Build::container($enabled);
        $container->getByType(SignedIn::class)->login(new Identity(1, ['owner'], []));

        try {
            $document = HTMLDocument::createFromString(
                Build::render($container, 'Core:Admin:Dashboard'),
                LIBXML_NOERROR,
            );

            $notes = $document->querySelector('[data-testid="admin-build-notes"]');
            self::assertNotNull($notes, 'the overview said nothing about the build it is drawing');

            $contributors = count(array_intersect($enabled, Build::withAnAdministration()));

            self::assertStringContainsString(
                match ($contributors) {
                    0 => 'No module in this build has an administration to put on the menu yet.',
                    1 => 'One module contributed a section to the menu.',
                    default => $contributors . ' modules contributed a section to the menu.',
                },
                $notes->textContent ?? '',
            );
        } finally {
            $container->getByType(SignedIn::class)->logout(clearIdentity: true);
        }
    }

    /**
     * The signpost at /admin/cms is the second place a section's entries are
     * drawn, and it has to hold exactly what the bar itself holds for that
     * module - built from Trilobit\Core\Admin\Menu\Menu::itemsOf(), not from a
     * list written for this one page by hand. See M2 in
     * .ai/plans/10-menu-submenu-a-rozcestniky.md: "the signpost of a section
     * is the same menu, drawn differently."
     *
     * Cms is the only module with an administration today - it is the whole of
     * Trilobit\Tests\Combination\Build::withAnAdministration() - which is why
     * this asks by name rather than looping every switchable module the way the
     * claims above do. A module with nothing in the bar has no route here
     * either: there is no catch-all under /admin any more than there is one
     * under the public address space, so a section nobody contributed to is
     * simply not there to ask about.
     *
     * @param list<string> $enabled
     */
    #[DataProviderExternal(Build::class, 'everyCombination')]
    public function testTheCmsSectionSignpostHoldsExactlyItsBarEntries(array $enabled): void
    {
        $container = Build::container($enabled);
        $match = Build::match($container, '/admin/cms');

        if (!in_array('cms', $enabled, true)) {
            self::assertNull($match, 'cms is switched off and /admin/cms is still routed');

            return;
        }

        self::assertNotNull($match, 'cms is enabled and /admin/cms is not routed');
        self::assertSame('Cms:Admin:Signpost', $match['presenter'] ?? null);

        $container->getByType(SignedIn::class)->login(new Identity(1, ['owner'], []));

        try {
            $document = HTMLDocument::createFromString(
                Build::render($container, 'Cms:Admin:Signpost'),
                LIBXML_NOERROR,
            );

            $signpost = $document->querySelector('[data-testid="cms-signpost"]');
            self::assertNotNull($signpost, 'the section has bar entries and drew no signpost');

            $labels = [];
            $presenters = [];
            foreach ($signpost->querySelectorAll('.c-card__link') as $link) {
                $labels[] = trim((string) $link->textContent);

                $href = $link->getAttribute('href');
                self::assertNotNull($href);
                $presenters[] = Build::match($container, $href)['presenter'] ?? null;
            }

            $expected = $container->getByType(Menu::class)->itemsOf('cms');

            self::assertSame(
                array_map(static fn(MenuItem $item): string => $item->label, $expected),
                $labels,
                'the signpost does not show exactly the labels the bar shows for this section',
            );
            self::assertSame(
                array_map($this->presenterOf(...), $expected),
                $presenters,
                'the signpost does not link to exactly the destinations the bar links to for this section',
            );
        } finally {
            $container->getByType(SignedIn::class)->logout(clearIdentity: true);
        }
    }

    /** A menu entry points at an action; the presenter is everything before it - the same split AdminPresenter makes. */
    private function presenterOf(MenuItem $item): string
    {
        $separator = strrpos($item->destination, ':');

        return $separator === false ? $item->destination : substr($item->destination, 0, $separator);
    }

    /**
     * Which modules a set of destinations belongs to, sorted and without
     * repeats, so that the answer can be compared with the list of enabled
     * ones however many entries each module contributed.
     *
     * A destination begins with the module's name - that is the whole of what
     * Core knows about where an entry leads - so lower-casing the first
     * segment is the same step Trilobit\Core\Doctrine\TableName takes on the
     * other side of the application.
     *
     * @param list<string> $destinations
     *
     * @return list<string>
     */
    private function modulesOf(array $destinations): array
    {
        $modules = [];
        foreach ($destinations as $destination) {
            $modules[] = strtolower(explode(':', $destination)[0]);
        }

        $modules = array_values(array_unique($modules));
        sort($modules);

        return $modules;
    }

    private function refusalOf(Container $container, string $presenter): ?InvalidPresenterException
    {
        try {
            $container->getByType(IPresenterFactory::class)->createPresenter($presenter);
        } catch (InvalidPresenterException $refusal) {
            return $refusal;
        }

        return null;
    }
}
