<?php

declare(strict_types=1);

namespace Trilobit\Core\DI;

use Doctrine\Migrations\Version\Comparator;
use Nette\Application\Application;
use Nette\Application\Routers\RouteList;
use Nette\Assets\Registry;
use Nette\DI\CompilerExtension;
use Nette\DI\Definitions\Reference;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\DI\Definitions\Statement;
use Nette\InvalidStateException;
use Nette\Mail\Mailer;
use Nette\Schema\Expect;
use Nette\Schema\Schema;
use Nette\Security\Passwords;
use Nette\Security\User as SignedIn;
use Trilobit\Core\Admin\Menu\FinanceMenu;
use Trilobit\Core\Admin\Menu\InstallationMenu;
use Trilobit\Core\Admin\Menu\Menu;
use Trilobit\Core\Admin\Menu\NavigationMenu;
use Trilobit\Core\Admin\Menu\PeopleMenu;
use Trilobit\Core\Admin\Menu\ReachableMenu;
use Trilobit\Core\Asset\VersionedViteMapper;
use Trilobit\Core\Build\BuildManifest;
use Trilobit\Core\Config\Environment;
use Trilobit\Core\Config\Mode;
use Trilobit\Core\Console\AccountCommand;
use Trilobit\Core\Console\MediaVariantsCommand;
use Trilobit\Core\Console\MigrationsDiffCommand;
use Trilobit\Core\Console\PasswordCommand;
use Trilobit\Core\Console\SeedCommand;
use Trilobit\Core\Console\TenantCommand;
use Trilobit\Core\Console\WarmupCommand;
use Trilobit\Core\Content\Categories;
use Trilobit\Core\Content\ContentTypes;
use Trilobit\Core\Content\PathRegistry;
use Trilobit\Core\Content\ReservedSegments;
use Trilobit\Core\Contract\Activity\ActivityRecorder;
use Trilobit\Core\Contract\Activity\NullActivityRecorder;
use Trilobit\Core\Contract\Content\ContentLinkResolver;
use Trilobit\Core\Contract\Content\NullContentLinkResolver;
use Trilobit\Core\Contract\Party\NullPartyDirectory;
use Trilobit\Core\Contract\Party\PartyDirectory;
use Trilobit\Core\Doctrine\ChronologicalComparator;
use Trilobit\Core\Doctrine\SchemaAssetsFilter;
use Trilobit\Core\Event\AuditListener;
use Trilobit\Core\Event\Dispatcher;
use Trilobit\Core\Event\ListenerCollection;
use Trilobit\Core\Event\ListenerProvider;
use Trilobit\Core\Finance\TaxRates;
use Trilobit\Core\Finance\TaxRateTemplates;
use Trilobit\Core\Mail\Invitations;
use Trilobit\Core\Mail\Mailers;
use Trilobit\Core\Media\MediaLibrary;
use Trilobit\Core\Media\MediaStorage;
use Trilobit\Core\Media\UploadLimit;
use Trilobit\Core\Module\ContributionOwners;
use Trilobit\Core\Module\ModuleList;
use Trilobit\Core\Navigation\HomeEntry;
use Trilobit\Core\Navigation\Menus;
use Trilobit\Core\Navigation\ModuleSections;
use Trilobit\Core\Navigation\Navigation;
use Trilobit\Core\Port\PortRegistry;
use Trilobit\Core\Preference\PreferenceCatalogue;
use Trilobit\Core\Preference\RememberedPreferences;
use Trilobit\Core\Presentation\Admin\Landing;
use Trilobit\Core\Presentation\Admin\PeopleListingFactory;
use Trilobit\Core\Presentation\Component\ComponentRegistry;
use Trilobit\Core\Presentation\Content\ContentGroupRegistry;
use Trilobit\Core\Presentation\Design\DesignSystem;
use Trilobit\Core\Presentation\Finance\TaxRateListingFactory;
use Trilobit\Core\Presentation\Form\FormElementRegistry;
use Trilobit\Core\Presentation\Form\FormFactory;
use Trilobit\Core\Presentation\Front\Signpost\SignpostList;
use Trilobit\Core\Presentation\Front\Signpost\StyleguideSignpost;
use Trilobit\Core\Presentation\Link\Destinations;
use Trilobit\Core\Presentation\Styleguide\StyleguidePages;
use Trilobit\Core\Routing\AdminRoutes;
use Trilobit\Core\Routing\ContentRouter;
use Trilobit\Core\Routing\PasswordRoutes;
use Trilobit\Core\Routing\PreferenceRoutes;
use Trilobit\Core\Routing\RouterFactory;
use Trilobit\Core\Routing\SessionRoutes;
use Trilobit\Core\Routing\SetupRoutes;
use Trilobit\Core\Routing\StyleguideRoutes;
use Trilobit\Core\Security\Accounts;
use Trilobit\Core\Security\Authenticator;
use Trilobit\Core\Security\Authorizator;
use Trilobit\Core\Security\Doorkeeper;
use Trilobit\Core\Security\Landlords;
use Trilobit\Core\Security\Memberships;
use Trilobit\Core\Security\PasswordLinks;
use Trilobit\Core\Security\People;
use Trilobit\Core\Security\Permissions;
use Trilobit\Core\Security\PermissionStructure;
use Trilobit\Core\Setup\Installer;
use Trilobit\Core\Setup\Progress;
use Trilobit\Core\Tenancy\Businesses;
use Trilobit\Core\Tenancy\HostTenants;
use Trilobit\Core\Tenancy\Tenancy;
use Trilobit\Core\Tenancy\TenantFromHost;

/**
 * The always-enabled part of the application, and the places a module hands
 * something to it.
 *
 * All of them work the same way and for the same reason: a module registers a
 * service and tags it, and Core reads the tag. Core therefore contains no list
 * of modules and no condition on one being enabled. A module that is switched
 * off registers no service at all, so every one of these collections simply
 * comes back shorter - which is what makes "switched off" measurable in the
 * container rather than only visible in the user interface.
 *
 * With no modules enabled every one of the collections is empty, and that is the
 * state this class is first delivered in.
 *
 * Every contribution has an owner, and it is Core that says which: the part of
 * the service's name before the first dot, which is the prefix an extension
 * registers its services under. A module therefore cannot forget to state it.
 * A tagged service whose prefix is neither Core's nor an enabled module's
 * stops the compilation; see ownedContributions().
 */
final class CoreExtension extends CompilerExtension
{
    /** Services tagged with this add routes; see Trilobit\Core\Routing\RouteProvider. */
    public const string TAG_ROUTE_PROVIDER = 'trilobit.route_provider';

    /** Services tagged with this add administration menu entries. */
    public const string TAG_ADMIN_MENU_PROVIDER = 'trilobit.admin_menu_provider';

    /** Services tagged with this add a homepage entry point; see Trilobit\Core\Presentation\Front\Signpost\SignpostProvider. */
    public const string TAG_SIGNPOST_PROVIDER = 'trilobit.signpost_provider';

    /** Services tagged with this listen to domain events. */
    public const string TAG_EVENT_LISTENER = 'trilobit.event_listener';

    /** Services tagged with this implement a Core port; the tag value is the interface. */
    public const string TAG_PORT = 'trilobit.port';

    /** Services tagged with this say which kinds of content they publish; see Trilobit\Core\Content\ContentTypeProvider. */
    public const string TAG_CONTENT_TYPE_PROVIDER = 'trilobit.content_type_provider';

    /** Services tagged with this add what their module shows to `app:seed`; see Trilobit\Core\Seed\SeedProvider. */
    public const string TAG_SEED_PROVIDER = 'trilobit.seed_provider';

    /** Services tagged with this put entries into the site's menus; see Trilobit\Core\Navigation\NavigationContributor. */
    public const string TAG_NAVIGATION_CONTRIBUTOR = 'trilobit.navigation_contributor';

    /** Services tagged with this bring resources of their module's own; see Trilobit\Core\Security\ResourceProvider. */
    public const string TAG_RESOURCE_PROVIDER = 'trilobit.resource_provider';

    /**
     * Every tag a module hands Core something through, and so every tag whose
     * services have to have an owner. The console's tag is not among them: a
     * command is the framework's to find, not a contribution Core collects.
     *
     * Public so that the suite walks this list rather than a copy of it, and
     * can hold it against every public tag constant above: a tag declared for
     * modules and left out of here would carry contributions whose owner
     * nobody checks.
     */
    public const array CONTRIBUTION_TAGS = [
        self::TAG_ROUTE_PROVIDER,
        self::TAG_ADMIN_MENU_PROVIDER,
        self::TAG_SIGNPOST_PROVIDER,
        self::TAG_EVENT_LISTENER,
        self::TAG_PORT,
        self::TAG_CONTENT_TYPE_PROVIDER,
        self::TAG_SEED_PROVIDER,
        self::TAG_NAVIGATION_CONTRIBUTOR,
        self::TAG_RESOURCE_PROVIDER,
    ];

    /** The console's own tag; the value is the name the command answers to. */
    private const string TAG_CONSOLE_COMMAND = 'console.command';

    /**
     * The scope the Vite mapper is registered under in config/common.neon, and
     * therefore the one the templates name in {asset 'vite:...'}.
     */
    private const string ASSET_SCOPE = 'vite';

    /**
     * Every port Core declares, and what stands in for it when no enabled
     * module implements it. See Trilobit\Core\DI\PortFallback and
     * .ai/plans/01a-komunikace-modulu.md §2.
     *
     * @var array<class-string, class-string>
     */
    private const array PORTS = [
        PartyDirectory::class => NullPartyDirectory::class,
        ActivityRecorder::class => NullActivityRecorder::class,
        ContentLinkResolver::class => NullContentLinkResolver::class,
    ];

    /**
     * The migration generator registered by the Nette-to-Doctrine bridge,
     * which Core replaces with its own. Named here so that a bridge release
     * that moves it fails loudly on the next compile rather than quietly
     * leaving the unguarded generator in place.
     */
    private const string BRIDGE_DIFF_COMMAND = 'nettrine.migrations.diffCommand';

    /**
     * The migration runner's own service container, registered by the same
     * bridge, and the one place the order pending migrations run in can be
     * decided. Named here for the same reason the command above is: a release
     * that moves it has to fail loudly on the next compile.
     */
    private const string BRIDGE_DEPENDENCY_FACTORY = 'nettrine.migrations.dependencyFactory';

    /**
     * What every contribution tag carries once ownedContributions() has
     * checked it, read once so that the collectors and the list of owners are
     * handed the same services in the same order.
     *
     * @var array<string, array<string, array{value: mixed, owner: string}>> tag => service name => what it carries
     */
    private array $contributions = [];

    public function getConfigSchema(): Schema
    {
        return Expect::structure([
            'siteName' => Expect::string('Trilobit'),
        ]);
    }

    public function loadConfiguration(): void
    {
        $builder = $this->getContainerBuilder();

        // Which modules the build is made of is settled before the container
        // exists, so it arrives as a parameter. Handing it back out as a
        // service is what lets the parts inside the container answer the same
        // question without reading the configuration file a second time.
        //
        // It is read out of the builder rather than written as %modules%,
        // because a parameter reference in a definition put together in code is
        // not expanded the way one written in a configuration file is. The
        // parameter carries every module's whole descriptor, so the list made
        // from it is the one the boot was given - a described module stays
        // described. It is read here once first, so that a malformed one is a
        // compile error with a sentence attached rather than an exception the
        // first time something asks for the list.
        $modules = $this->moduleList();
        $builder->addDefinition($this->prefix('modules'))
            ->setType(ModuleList::class)
            ->setFactory(ModuleList::class . '::fromParameter', [
                $modules->toParameter(),
                $this->parameterString('rootDir'),
            ]);

        // The environment file, as something the configuration can ask for one
        // setting and its fallback on the same line. It is read here rather
        // than handed down from the boot because a fallback belongs next to
        // the key it stands in for; see Environment::value().
        $builder->addDefinition($this->prefix('environment'))
            ->setFactory(Environment::class . '::load', [$this->parameterString('rootDir') . '/.env']);

        // Which of the three deployments this build was made for, handed out
        // so that a command about to seed or delete data asks
        // Mode::mayAlterData() of the build it runs in rather than reading the
        // environment a second time. It is the boot's own reading, taken from
        // the parameter the boot left, so the two cannot disagree.
        $builder->addDefinition($this->prefix('mode'))
            ->setType(Mode::class)
            ->setFactory(Mode::class . '::from', [$this->mode()->value]);

        // Which tables the schema tools of this build are allowed to see. It
        // is derived from the module list rather than written down, so that
        // switching a module off hides its tables without anybody maintaining
        // a second list of prefixes.
        $builder->addDefinition($this->prefix('schemaAssetsFilter'))
            ->setFactory(SchemaAssetsFilter::class . '::of', ['@' . $this->prefix('modules')]);

        $builder->addDefinition($this->prefix('buildManifest'))
            ->setFactory(BuildManifest::class);

        $builder->addDefinition($this->prefix('warmupCommand'))
            ->setFactory(WarmupCommand::class);

        // Identity. The authenticator is autowired on purpose: Nette\Security\
        // User takes one by type, so registering it here is the whole of the
        // wiring that makes signing in work. A build has exactly one, because
        // there is one place accounts are kept.
        $builder->addDefinition($this->prefix('accounts'))
            ->setFactory(Accounts::class);

        // The links a password is set with, sent to whoever is added to a
        // business without one; see Trilobit\Core\Security\PasswordLinks.
        $builder->addDefinition($this->prefix('passwordLinks'))
            ->setFactory(PasswordLinks::class);

        // Who belongs to a business, changed through the one service that
        // guards it - see Trilobit\Core\Security\People - and the message
        // whoever is added is sent (Trilobit\Core\Mail\Invitations).
        $builder->addDefinition($this->prefix('people'))
            ->setFactory(People::class);

        $builder->addDefinition($this->prefix('invitations'))
            ->setFactory(Invitations::class);

        // A business's rates of tax, changed through the one service that
        // guards them - see Trilobit\Core\Finance\TaxRates. It writes a change
        // of a rate to the audit trail, so it is handed Core's dispatcher by
        // name: the dispatcher is not autowired, for the reason given where it
        // is registered.
        $builder->addDefinition($this->prefix('taxRates'))
            ->setFactory(TaxRates::class, ['dispatcher' => '@' . $this->prefix('dispatcher')]);

        // The templates of rates of tax by country a business takes rates
        // from: files of the application's own, beside the class reading them,
        // like the structure of permissions below - what a country's law sets
        // is not a deployment's to configure.
        $builder->addDefinition($this->prefix('taxRateTemplates'))
            ->setFactory(TaxRateTemplates::class);

        $builder->addDefinition($this->prefix('authenticator'))
            ->setFactory(Authenticator::class);

        // Mail, in every build: whoever is added to a business is sent the
        // link they set their password with, and a build that could not send it
        // would leave them no way in. Which way it leaves - a server, or files
        // on a working copy - is the environment's to say and Mailers' to
        // refuse; see Trilobit\Core\Mail\Mailers. The suites replace the
        // mailer by name (Trilobit\Tests\Boot), which is why it has one.
        $builder->addDefinition($this->prefix('mailers'))
            ->setFactory(Mailers::class, ['mailDirectory' => $this->parameterString('rootDir') . '/var/mail']);

        $builder->addDefinition($this->prefix('mailer'))
            ->setType(Mailer::class)
            ->setFactory('@' . $this->prefix('mailers') . '::fromEnvironment');

        // What may be asked about, and the one way of asking it. The structure
        // is read from a file of Core's own rather than configured, because
        // which resources exist is a fact about the code that asks - a
        // deployment cannot add one, since nothing would ever ask about it.
        // Both are in every build: what somebody may do is not a module's
        // question, and the answer has to exist before the first page wants it.
        $builder->addDefinition($this->prefix('permissionStructure'))
            ->setFactory(PermissionStructure::class . '::of', [$this->parameterString('rootDir')]);

        $builder->addDefinition($this->prefix('permissions'))
            ->setFactory(Permissions::class);

        // Who holds which role in the tenant of this request, read in one
        // place so that the shared cache of decision D6 has one place to be
        // put in front of.
        $builder->addDefinition($this->prefix('memberships'))
            ->setFactory(Memberships::class);

        // The same wiring as the authenticator above and for the same reason:
        // Nette\Security\User takes an authorizator by type, so registering
        // ours is the whole of what makes $user->isAllowed() answer instead of
        // raising "Authorizator has not been set." nette/security registers one
        // of its own only when security: declares roles or rules, and this
        // build declares none - what may be asked about is a file of Core's,
        // and who may do it is rows.
        $builder->addDefinition($this->prefix('authorizator'))
            ->setFactory(Authorizator::class);

        // What a declaration written above a page is asked of. One service
        // rather than the gate reaching for what it needs itself: an attribute
        // is built by the engine and can hold no services, so this is the seam
        // a new kind of gate is added at. See Trilobit\Core\Security\Doorkeeper.
        $builder->addDefinition($this->prefix('doorkeeper'))
            ->setFactory(Doorkeeper::class);

        // The other scope, and a service of its own rather than a mode of the
        // one above. Administering the installation happens outside every
        // tenant, and the service above refuses to answer outside one on
        // purpose; giving it a way to would remove the refusal it exists for.
        // See Trilobit\Core\Security\Landlords.
        $builder->addDefinition($this->prefix('landlords'))
            ->setFactory(Landlords::class);

        // The first command a new installation runs: without a tenant and a
        // host of its own, every request is refused rather than served by a
        // default one.
        $builder->addDefinition($this->prefix('tenantCommand'))
            ->setFactory(TenantCommand::class)
            ->setAutowired(false)
            ->addTag(self::TAG_CONSOLE_COMMAND, 'app:tenant');

        $builder->addDefinition($this->prefix('accountCommand'))
            ->setFactory(AccountCommand::class)
            ->setAutowired(false)
            ->addTag(self::TAG_CONSOLE_COMMAND, 'app:account');

        // The other half of that pair: the command above generates a password
        // for a machine to pass on, this one is typed by the person the account
        // belongs to. See Trilobit\Core\Console\PasswordCommand.
        $builder->addDefinition($this->prefix('passwordCommand'))
            ->setFactory(PasswordCommand::class)
            ->setAutowired(false)
            ->addTag(self::TAG_CONSOLE_COMMAND, 'app:password');

        // What a working copy is filled with to be clicked through: made of
        // the two commands above plus what each module adds, which is
        // collected by tag in beforeCompile(). It refuses to run anywhere but
        // on a working copy; see Trilobit\Core\Console\SeedCommand.
        $builder->addDefinition($this->prefix('seedCommand'))
            ->setFactory(SeedCommand::class)
            ->setAutowired(false)
            ->addTag(self::TAG_CONSOLE_COMMAND, 'app:seed');

        // Doctrine's migration generator, with the two things a build made of
        // modules has to establish first; see the class. It replaces the one
        // the bridge registers rather than sitting beside it, because the
        // console picks a command by name and two services answering to the
        // same name would be decided by the order they happen to be defined
        // in - which is to say by nothing.
        $builder->addDefinition($this->prefix('migrationsDiffCommand'))
            ->setType(MigrationsDiffCommand::class)
            ->setFactory(MigrationsDiffCommand::class)
            ->setAutowired(false)
            ->addTag(self::TAG_CONSOLE_COMMAND, 'migrations:diff');

        // Whose request this is. It is in every build and has no default:
        // asking before a tenant has been entered is an error rather than an
        // answer, because the answer would be everybody's rows. See
        // Trilobit\Core\Tenancy\Tenancy.
        $builder->addDefinition($this->prefix('tenancy'))
            ->setFactory(Tenancy::class);

        $builder->addDefinition($this->prefix('hostTenants'))
            ->setFactory(HostTenants::class);

        // Which businesses this installation runs, for the section that is
        // over all of them. It reads through the mapper like anything else,
        // because the tenant is what tenancy is measured against rather than
        // something measured by it; see Trilobit\Core\Tenancy\Businesses.
        $builder->addDefinition($this->prefix('businesses'))
            ->setFactory(Businesses::class);

        // Hung on the application's startup in beforeCompile() below, which is
        // where it has to be: the framework runs those before it asks the
        // router anything, and the register the router reads is one address
        // space per tenant.
        $builder->addDefinition($this->prefix('tenantFromHost'))
            ->setFactory(TenantFromHost::class)
            ->setAutowired(false);

        // The public address space: which beginnings content may never take,
        // and the register of what answers where. Both are in every build -
        // the address space is Core's, and a module only ever writes into it.
        $builder->addDefinition($this->prefix('reservedSegments'))
            ->setFactory(ReservedSegments::class . '::of', ['@' . $this->prefix('modules'), []]);

        $builder->addDefinition($this->prefix('pathRegistry'))
            ->setFactory(PathRegistry::class);

        // Categories are rows of that register with other rows filed under
        // them, so they are Core's too and shared by every module that files
        // content into them (.ai/plans/11-cms-po-prvnim-proklikani.md, C4).
        $builder->addDefinition($this->prefix('categories'))
            ->setFactory(Categories::class);

        // Pictures are Core's for the same reason: one picture is shown by a
        // product and a page at once, and neither module may know the other.
        // The originals are kept under var/, which is never served, because a
        // phone writes where a photo was taken into them; what the site shows
        // are the variants under the public directory. See
        // Trilobit\Core\Media\MediaStorage.
        $builder->addDefinition($this->prefix('mediaStorage'))
            ->setFactory(MediaStorage::class, [
                'originals' => $this->parameterString('rootDir') . '/var/media',
                'public' => $this->parameterString('wwwDir') . '/media',
            ]);

        $builder->addDefinition($this->prefix('mediaLibrary'))
            ->setFactory(MediaLibrary::class);

        // How large a file a form on this server can take - the library's own
        // limit or PHP's, whichever is smaller - read from the PHP serving the
        // request. See Trilobit\Core\Media\UploadLimit.
        $builder->addDefinition($this->prefix('uploadLimit'))
            ->setFactory(UploadLimit::class . '::ofThisServer');

        $builder->addDefinition($this->prefix('mediaVariantsCommand'))
            ->setFactory(MediaVariantsCommand::class)
            ->setAutowired(false)
            ->addTag(self::TAG_CONSOLE_COMMAND, 'app:media-variants');

        // Which kinds of content this build can draw, and the catch-all that
        // reads the register in front of them. Both are always registered:
        // with no module enabled the collection is empty, the catch-all finds
        // nothing to draw, and every address falls through unrouted - which is
        // the same answer as having no catch-all at all, arrived at without a
        // condition on a module being present.
        $builder->addDefinition($this->prefix('contentTypes'))
            ->setFactory(ContentTypes::class, [[]]);

        $builder->addDefinition($this->prefix('contentRouter'))
            ->setFactory(ContentRouter::class)
            ->setAutowired(false);

        $builder->addDefinition($this->prefix('routerFactory'))
            ->setFactory(RouterFactory::class, [[], '@' . $this->prefix('contentRouter')]);

        $builder->addDefinition($this->prefix('router'))
            ->setType(RouteList::class)
            ->setFactory('@' . $this->prefix('routerFactory') . '::create');

        // The administration is Core's own and is in every build, so its routes
        // are registered unconditionally - unlike the style guide's, which are
        // registered only where that page exists.
        $builder->addDefinition($this->prefix('adminRoutes'))
            ->setFactory(AdminRoutes::class)
            ->setAutowired(false)
            ->addTag(self::TAG_ROUTE_PROVIDER);

        // Ending a session is one act for the whole application rather than
        // the administration's own, so its address is registered beside the
        // administration's and not inside it - see
        // Trilobit\Core\Routing\SessionRoutes.
        $builder->addDefinition($this->prefix('sessionRoutes'))
            ->setFactory(SessionRoutes::class)
            ->setAutowired(false)
            ->addTag(self::TAG_ROUTE_PROVIDER);

        // The setup wizard (.ai/plans/23-instalace-na-zelene-louce.md), in
        // every build: a fresh installation of any build has to be set up. Its
        // route is registered unconditionally and what answers there is the
        // data's question, asked on the request - see
        // Trilobit\Core\Routing\SetupRoutes for why not the router's.
        $builder->addDefinition($this->prefix('setupRoutes'))
            ->setFactory(SetupRoutes::class)
            ->setAutowired(false)
            ->addTag(self::TAG_ROUTE_PROVIDER);

        // Where a password is set with the link somebody was sent, in every
        // build - see Trilobit\Core\Routing\PasswordRoutes.
        $builder->addDefinition($this->prefix('passwordRoutes'))
            ->setFactory(PasswordRoutes::class)
            ->setAutowired(false)
            ->addTag(self::TAG_ROUTE_PROVIDER);

        // How far the setup has got, and whether a database that cannot be
        // reached may be described: in debug mode only, the mode in which the
        // framework's own error page already describes it. See
        // Trilobit\Core\Setup\Progress.
        $builder->addDefinition($this->prefix('setupProgress'))
            ->setFactory(Progress::class, ['explains' => $this->debugMode()]);

        $builder->addDefinition($this->prefix('installer'))
            ->setFactory(Installer::class);

        $builder->addDefinition($this->prefix('adminMenu'))
            ->setFactory(Menu::class, [[]]);

        // Core's own entry on the bar: the way into the section that belongs
        // to the installation rather than to any business in it. It is
        // contributed through the same tag a module uses, so that nothing has
        // to know whose entry it is - and it is taken out again for anybody it
        // would refuse, by the filter below.
        $builder->addDefinition($this->prefix('installationMenu'))
            ->setFactory(InstallationMenu::class)
            ->setAutowired(false)
            ->addTag(self::TAG_ADMIN_MENU_PROVIDER);

        // And the way into arranging the site's navigation, which is a
        // business's own section rather than the installation's - see
        // Trilobit\Core\Presentation\Installation\SignpostPresenter, which
        // draws the installation's entries and not every entry of Core's.
        $builder->addDefinition($this->prefix('navigationMenu'))
            ->setFactory(NavigationMenu::class)
            ->setAutowired(false)
            ->addTag(self::TAG_ADMIN_MENU_PROVIDER);

        // And the people of a business - who belongs to it and what each of
        // them holds there - which is a business's own section too; see
        // Trilobit\Core\Presentation\Admin\PeoplePresenter. The list is made
        // by a factory the container writes, as the list of pages is.
        $builder->addDefinition($this->prefix('peopleMenu'))
            ->setFactory(PeopleMenu::class)
            ->setAutowired(false)
            ->addTag(self::TAG_ADMIN_MENU_PROVIDER);

        $builder->addFactoryDefinition($this->prefix('peopleListing'))
            ->setImplement(PeopleListingFactory::class);

        // And a business's money matters - its rates of tax today - a
        // business's own section with a signpost of its own; see
        // Trilobit\Core\Presentation\Finance\SignpostPresenter.
        $builder->addDefinition($this->prefix('financeMenu'))
            ->setFactory(FinanceMenu::class)
            ->setAutowired(false)
            ->addTag(self::TAG_ADMIN_MENU_PROVIDER);

        $builder->addFactoryDefinition($this->prefix('taxRateListing'))
            ->setImplement(TaxRateListingFactory::class);

        // The menu as the person reading it may use it. Both the bar and a
        // section's signpost are drawn through this one service, because they
        // are one data structure drawn twice and a filter written into each
        // drawing would be two places to disagree. See
        // Trilobit\Core\Admin\Menu\ReachableMenu.
        $builder->addDefinition($this->prefix('reachableMenu'))
            ->setFactory(ReachableMenu::class);

        // Which of the two administrations somebody is sent to after signing
        // in, and what the mark in the banner leads back to. One service
        // because it is one decision; see
        // Trilobit\Core\Presentation\Admin\Landing.
        $builder->addDefinition($this->prefix('landing'))
            ->setFactory(Landing::class);

        $builder->addDefinition($this->prefix('signposts'))
            ->setFactory(SignpostList::class, [[]]);

        // The site's navigation: what contributes to its menus, and what each
        // business saved about how they stand (.ai/plans/10-menu-submenu-a-
        // rozcestniky.md, M3). Core's own two contributors - the way to the
        // front page and the sections of the modules - are tagged the way a
        // module's are, so that nothing has to know whose entry is whose, and
        // a business may move or hide them like anything else.
        $builder->addDefinition($this->prefix('menus'))
            ->setFactory(Menus::class);

        $builder->addDefinition($this->prefix('navigation'))
            ->setFactory(Navigation::class)
            ->setArguments(['contributors' => []]);

        $builder->addDefinition($this->prefix('homeEntry'))
            ->setFactory(HomeEntry::class)
            ->setAutowired(false)
            ->addTag(self::TAG_NAVIGATION_CONTRIBUTOR);

        $builder->addDefinition($this->prefix('moduleSections'))
            ->setFactory(ModuleSections::class)
            ->setAutowired(false)
            ->addTag(self::TAG_NAVIGATION_CONTRIBUTOR);

        // The design system. The register is a list somebody maintains; which
        // themes exist is read off the filesystem, because a theme is a file
        // and a configured list would be a second thing to keep in step with
        // it. Both are always in the container: they describe how the
        // application is drawn, which is true of every build.
        $builder->addDefinition($this->prefix('components'))
            ->setFactory(ComponentRegistry::class);

        // The other half of the same system: the elements a browser hands us
        // before any class is written. They have no files to be counted, so
        // this register is what both the style guide and the stylesheet are
        // checked against.
        $builder->addDefinition($this->prefix('contentGroups'))
            ->setFactory(ContentGroupRegistry::class);

        // And the controls of a form, which are native elements too and are
        // checked the same way, by a register and gates of their own.
        $builder->addDefinition($this->prefix('formElements'))
            ->setFactory(FormElementRegistry::class);

        // Where a form comes from, already laid out in an arrangement or not;
        // in every build, because every build has forms. See
        // Trilobit\Core\Presentation\Form\FormFactory.
        $builder->addDefinition($this->prefix('formFactory'))
            ->setFactory(FormFactory::class);

        // The pages the style guide is split into. In every build, like the
        // two registers it is made of: it is a description, and a description
        // routes nothing. What makes the guide disappear with the switch off is
        // the route provider below, which is the only thing that reads it into
        // addresses.
        $builder->addDefinition($this->prefix('styleguidePages'))
            ->setFactory(StyleguidePages::class);

        // Whether this build has the page a stored destination names. It is
        // Core's because the question is about the build rather than about any
        // one module, and it is in every build because a row naming a module
        // outlives that module being switched off; see the class.
        $builder->addDefinition($this->prefix('destinations'))
            ->setFactory(Destinations::class);

        $builder->addDefinition($this->prefix('design'))
            ->setFactory(DesignSystem::class . '::of', [
                $this->parameterString('rootDir'),
                $this->designParameterString('theme'),
            ]);

        // What somebody may decide for themselves about the way the
        // application is drawn, and where that decision is kept (decision D8).
        // Both are in every build: the switch is part of the chrome, not of a
        // module, and the address it writes to has to exist wherever the
        // chrome does.
        $builder->addDefinition($this->prefix('preferences'))
            ->setFactory(PreferenceCatalogue::class . '::of', ['@' . $this->prefix('design')]);

        $builder->addDefinition($this->prefix('rememberedPreferences'))
            ->setFactory(RememberedPreferences::class);

        $builder->addDefinition($this->prefix('preferenceRoutes'))
            ->setFactory(PreferenceRoutes::class)
            ->setAutowired(false)
            ->addTag(self::TAG_ROUTE_PROVIDER);

        // The style guide is a page, so it is switched on the way a module is:
        // by whether its services are registered at all. Nothing downstream
        // asks whether it is on - with these two absent there is no route to
        // it and no link to it, so a request ends as 404 (decision D4).
        if ($this->hasStyleguide()) {
            $builder->addDefinition($this->prefix('styleguideRoutes'))
                ->setFactory(StyleguideRoutes::class)
                ->setAutowired(false)
                ->addTag(self::TAG_ROUTE_PROVIDER);

            $builder->addDefinition($this->prefix('styleguideSignpost'))
                ->setFactory(StyleguideSignpost::class)
                ->setAutowired(false)
                ->addTag(self::TAG_SIGNPOST_PROVIDER);
        }

        $builder->addDefinition($this->prefix('listeners'))
            ->setFactory(ListenerCollection::class, [[]]);

        // Whose each of the contributions collected above is, filled in by
        // beforeCompile() from the same pass the collections are. See
        // Trilobit\Core\Module\ContributionOwners.
        $builder->addDefinition($this->prefix('contributionOwners'))
            ->setFactory(ContributionOwners::class, [[]]);

        $builder->addDefinition($this->prefix('ports'))
            ->setFactory(PortRegistry::class, [[]]);

        // Core's own event mechanism - see the class docblock of Dispatcher
        // for why it exists beside the ports above rather than instead of
        // them. The provider is autowired from '@core.listeners' above, the
        // way every other consumer of that collection is.
        $builder->addDefinition($this->prefix('listenerProvider'))
            ->setFactory(ListenerProvider::class);

        // Not autowired: deptrac already stops a module from naming
        // Dispatcher, but psr/event-dispatcher's EventDispatcherInterface is
        // Vendor, which every module may depend on - autowiring left on would
        // hand the dispatcher to any module asking for that interface by
        // type, unseen by deptrac because it never looks inside the
        // container. Something inside Core that needs it takes it by the
        // explicit reference '@core.dispatcher'.
        $builder->addDefinition($this->prefix('dispatcher'))
            ->setFactory(Dispatcher::class)
            ->setAutowired(false);

        // The one listener Core registers for itself, rather than collecting
        // through the tag: the audit trail is Core's own cross-cutting
        // concern, not something a module contributes.
        $builder->addDefinition($this->prefix('auditListener'))
            ->setFactory(AuditListener::class)
            ->setAutowired(false)
            ->addTag(self::TAG_EVENT_LISTENER);
    }

    /**
     * Tags can only be read once every extension has registered its services,
     * which is why the collections are filled in here and not above.
     */
    public function beforeCompile(): void
    {
        $builder = $this->getContainerBuilder();
        if (!$builder->hasDefinition(self::BRIDGE_DIFF_COMMAND)) {
            throw new InvalidStateException(sprintf(
                "'%s' is not in the container, so the unguarded migration generator could not be taken out of it. "
                . 'It is registered by the Nette-to-Doctrine bridge; a release that renames it needs this name changed with it.',
                self::BRIDGE_DIFF_COMMAND,
            ));
        }

        $builder->removeDefinition(self::BRIDGE_DIFF_COMMAND);

        $this->decorateViteMapper();
        $this->settleTheTenantBeforeRouting();
        $this->letTheProfileWinWhenSomebodySignsIn();
        $this->runTheMigrationsInTheOrderTheyWereWritten();
        $this->hashPasswordsWithoutThrowingAnyOfThemAway();

        // Has to run before taggedPorts() below: a port with no module
        // behind it gets its fallback registered and tagged here, so that
        // from taggedPorts()'s point of view a fallback is indistinguishable
        // from a module that implemented the port itself.
        PortFallback::register($builder, self::PORTS, $this->prefix('port'), self::TAG_PORT);

        // After the fallbacks above, which are contributions of Core's own,
        // and before anything below is handed a collection.
        $this->contributions = $this->ownedContributions();

        $this->service('reservedSegments')->setArguments([
            '@' . $this->prefix('modules'),
            $this->taggedServices(self::TAG_ROUTE_PROVIDER),
        ]);
        $this->service('contentTypes')->setArguments([$this->taggedServices(self::TAG_CONTENT_TYPE_PROVIDER)]);
        $this->service('routerFactory')->setArguments([
            $this->taggedServices(self::TAG_ROUTE_PROVIDER),
            new Reference($this->prefix('contentRouter')),
        ]);
        $this->service('adminMenu')->setArguments([$this->taggedServices(self::TAG_ADMIN_MENU_PROVIDER)]);
        $this->service('signposts')->setArguments([$this->taggedServices(self::TAG_SIGNPOST_PROVIDER)]);
        $this->service('navigation')->setArgument('contributors', $this->taggedServices(self::TAG_NAVIGATION_CONTRIBUTOR));
        $this->service('listeners')->setArguments([$this->taggedServices(self::TAG_EVENT_LISTENER)]);
        $this->service('seedCommand')->setArgument('providers', $this->taggedServices(self::TAG_SEED_PROVIDER));
        $this->service('permissionStructure')->setArgument('providers', $this->taggedServices(self::TAG_RESOURCE_PROVIDER));
        $this->service('ports')->setArguments([$this->taggedPorts()]);

        $this->service('contributionOwners')->setArguments([array_map(
            static fn(array $services): array => array_map(
                static fn(array $contribution): string => $contribution['owner'],
                $services,
            ),
            $this->contributions,
        )]);
    }

    /**
     * Every service carrying one of the contribution tags, checked to have an
     * owner, in the order the container lists them.
     *
     * A service whose owner is not Core or an enabled module stops the
     * compilation. That covers a service from a configuration file with no
     * name of its own, which the container numbers; a name with no prefix at
     * all; a prefix that is nobody's; and the prefix of a module this build has
     * switched off. It fails closed on purpose: a contribution nobody owns is
     * one that switching its module off would not take away, and one a filter
     * by owner would have nothing to decide about - and a build serving it
     * would look exactly like a healthy one.
     *
     * What it does not stop is a module registering a service under somebody
     * else's prefix. The prefix is a convention an extension may ignore, and
     * against that stands review of the module's code, not this. Nor does it
     * ask where a named service was declared: one with a valid prefix passes
     * wherever it comes from, an installation's config/local.neon included, so
     * a `core.` service written there counts as Core's own contribution.
     * Against that stands review of the installation's configuration, the way
     * review of a module's code stands against a module using another's
     * prefix.
     *
     * The owner is worked out once, here, and handed on beside the tag value,
     * so that the collections and the list of owners are made of one reading.
     *
     * @return array<string, array<string, array{value: mixed, owner: string}>> tag => service name => what it carries
     */
    private function ownedContributions(): array
    {
        $owners = [$this->name, ...$this->moduleList()->enabledNames()];
        $contributions = [];
        foreach (self::CONTRIBUTION_TAGS as $tag) {
            $contributions[$tag] = [];
            foreach ($this->getContainerBuilder()->findByTag($tag) as $key => $value) {
                // A service the container numbered may come back as an
                // integer key, which is exactly the case refused below.
                $name = strval($key);
                $owner = $this->ownerOf($name);
                if ($owner === null || !in_array($owner, $owners, true)) {
                    throw new InvalidStateException(sprintf(
                        "Service '%s' is tagged %s, but %s, so it has no owner. "
                        . 'A contribution belongs to the extension whose prefix its name begins with, '
                        . 'and the owners this build has are (%s). '
                        . 'This fails closed on purpose: a contribution nobody owns could not be switched off with its module.',
                        $name,
                        $tag,
                        $owner === null
                            ? 'it was registered without a module prefix, as a service with no name of its own is'
                            : sprintf("'%s' is neither Core nor a module this build has switched on", $owner),
                        implode(', ', $owners),
                    ));
                }

                $contributions[$tag][$name] = ['value' => $value, 'owner' => $owner];
            }
        }

        return $contributions;
    }

    /** The part of a service's name before the first dot, or null when it has none. */
    private function ownerOf(string $name): ?string
    {
        $dot = strpos($name, '.');

        return $dot === false || $dot === 0 ? null : substr($name, 0, $dot);
    }

    /**
     * Hangs decision D8's ordering on the moment somebody signs in: what the
     * person carries takes over from what the device remembered, except where
     * the person carries nothing.
     *
     * It is hung on the framework's own event rather than written into the
     * sign-in page, because a second way of signing in - a link in an e-mail, a
     * single sign-on - would otherwise be a second place to remember this, and
     * forgetting it there would look like nothing at all: the theme would
     * simply be the device's.
     *
     * The absence of the service is refused rather than absorbed, for the same
     * reason as everywhere else in this class: a build that quietly stopped
     * synchronising would look perfectly healthy.
     */
    private function letTheProfileWinWhenSomebodySignsIn(): void
    {
        $builder = $this->getContainerBuilder();
        $name = $builder->getByType(SignedIn::class);
        if ($name === null) {
            throw new InvalidStateException(sprintf(
                'No %s is in the container, so a profile could not be made to win over the device it signs in from. '
                . 'It is registered by nette/security.',
                SignedIn::class,
            ));
        }

        $definition = $builder->getDefinition($name);
        if (!$definition instanceof ServiceDefinition) {
            throw new InvalidStateException(sprintf(
                "Service '%s' was replaced by a %s, so nothing can be hung on it signing somebody in.",
                $name,
                $definition::class,
            ));
        }

        $definition->addSetup('$onLoggedIn[]', [
            [new Reference($this->prefix('rememberedPreferences')), 'whenSomebodySignsIn'],
        ]);
    }

    /**
     * Replaces the order Doctrine would run pending migrations in.
     *
     * Doctrine compares migration names, and a name here is a whole class name
     * with the module's namespace in it, so the alphabet decides which module
     * goes first - see Trilobit\Core\Doctrine\ChronologicalComparator for what
     * that costs a fresh installation. It is done by handing the dependency
     * factory a service rather than by configuration, because the factory is
     * where that choice lives and the bridge exposes no key for it.
     *
     * The absence of the factory is refused rather than absorbed: a build that
     * quietly kept the alphabetical order would look perfectly healthy until
     * somebody installed it from empty.
     */
    private function runTheMigrationsInTheOrderTheyWereWritten(): void
    {
        $builder = $this->getContainerBuilder();
        if (!$builder->hasDefinition(self::BRIDGE_DEPENDENCY_FACTORY)) {
            throw new InvalidStateException(sprintf(
                "'%s' is not in the container, so the migrations could not be put in the order they were written. "
                . 'It is registered by the Nette-to-Doctrine bridge; a release that renames it needs this name changed with it.',
                self::BRIDGE_DEPENDENCY_FACTORY,
            ));
        }

        $definition = $builder->getDefinition(self::BRIDGE_DEPENDENCY_FACTORY);
        if (!$definition instanceof ServiceDefinition) {
            throw new InvalidStateException(sprintf(
                "Service '%s' was replaced by a %s, so nothing can be set on it.",
                self::BRIDGE_DEPENDENCY_FACTORY,
                $definition::class,
            ));
        }

        $definition->addSetup('setService', [Comparator::class, new Statement(ChronologicalComparator::class)]);
    }

    /**
     * Replaces the hashing algorithm the password service would otherwise pick
     * for itself.
     *
     * nette/security registers Nette\Security\Passwords on PASSWORD_DEFAULT,
     * which on this build is bcrypt, and bcrypt reads the first 72 bytes of
     * what it is handed and drops the rest without saying so. That is not a
     * weak hash; it is two visibly different passphrases signing in to one
     * account, and the successful one and the wrong one produce the same
     * output. A password twenty characters long can never reach it, so nothing
     * in the application is wrong today - and app:password invites a passphrase
     * and sets no maximum, so nothing in the application stops it either.
     *
     * **The fix is chosen to remove the decision rather than to make it
     * correctly.** A maximum length would be right in every place a password is
     * set today and would have to be right in every place one is set later,
     * including the ones nobody has written; argon2id truncates nothing, so
     * there is no length to be right about. Its cost is measured rather than
     * assumed: at PHP's defaults - 64 MiB of memory, four passes - a hash on
     * this build takes about 100 ms against bcrypt's about 190. The memory is
     * taken by libargon2 and not by PHP's allocator, so it never counts against
     * memory_limit, and it is given back the moment the hash is computed rather
     * than held.
     *
     * **Nothing rewrites the hashes already stored.** password_verify reads the
     * algorithm out of the hash it is given, so a bcrypt row goes on being
     * accepted; what makes it stop being a bcrypt row is needsRehash(), which
     * Trilobit\Core\Security\Authenticator asks at the one moment a password is
     * in hand. Trilobit\Tests\Integration\Security\PasswordHashingTest asserts
     * that carry-over on a row it wrote with bcrypt rather than inferring it.
     *
     * The absence of the service is refused rather than absorbed, for the same
     * reason as everywhere else in this class: a build that quietly went back
     * to the default would look exactly like this one until somebody chose a
     * long passphrase.
     */
    private function hashPasswordsWithoutThrowingAnyOfThemAway(): void
    {
        $builder = $this->getContainerBuilder();
        $name = $builder->getByType(Passwords::class);
        if ($name === null) {
            throw new InvalidStateException(sprintf(
                'No %s is in the container, so passwords could not be made to hash with argon2id. '
                . 'It is registered by nette/security.',
                Passwords::class,
            ));
        }

        $definition = $builder->getDefinition($name);
        if (!$definition instanceof ServiceDefinition) {
            throw new InvalidStateException(sprintf(
                "Service '%s' was replaced by a %s, so the hashing algorithm could not be set on it.",
                $name,
                $definition::class,
            ));
        }

        // The named constructor rather than PASSWORD_ARGON2ID written out,
        // because it raises where a PHP build has no argon2 instead of leaving
        // password_hash() to fail on the first account somebody makes.
        $definition->setFactory([Passwords::class, 'argon2id'])->setType(Passwords::class);
    }

    /**
     * Puts the tenant lookup in front of everything the application does with
     * a request.
     *
     * Nette\Application\Application runs onStartup before it asks the router
     * what the path means, so this is what makes "the tenant is known first" a
     * fact of the framework's own order rather than a habit of whoever writes
     * the next presenter.
     *
     * The absence of an application is refused rather than absorbed: a build
     * that served requests without settling the tenant would look perfectly
     * healthy and would be answering out of whichever tenant had a row.
     */
    private function settleTheTenantBeforeRouting(): void
    {
        $builder = $this->getContainerBuilder();
        $name = $builder->getByType(Application::class);
        if ($name === null) {
            throw new InvalidStateException(sprintf(
                'No %s is in the container, so the tenant could not be settled in front of routing. '
                . 'It is registered by nette/application.',
                Application::class,
            ));
        }

        $definition = $builder->getDefinition($name);
        if (!$definition instanceof ServiceDefinition) {
            throw new InvalidStateException(sprintf(
                "Service '%s' was replaced by a %s, so nothing can be hung on its startup.",
                $name,
                $definition::class,
            ));
        }

        $definition->addSetup('$onStartup[]', [new Reference($this->prefix('tenantFromHost'))]);
    }

    /**
     * Wraps the asset mapper Nette registered for the "vite" scope in the one
     * that puts a version on the URL; see Trilobit\Core\Asset\
     * VersionedViteMapper for why the built files are named without a hash and
     * what has to make up for it.
     *
     * It is done by rewriting the addMapper() call rather than by registering
     * a mapper of our own in config/common.neon, because that call is where
     * the base URL of the application is resolved - a dynamic parameter, only
     * known once there is a request - along with the manifest path and the
     * address of a running dev server. A mapper written out by hand would have
     * to restate all three, and would go quietly wrong on an installation
     * served from a subdirectory.
     *
     * Both surprises are refused rather than absorbed: no such call, or more
     * than one, means the bridge no longer looks the way this assumes, and an
     * application that then serves unversioned assets would look perfectly
     * healthy.
     */
    private function decorateViteMapper(): void
    {
        $builder = $this->getContainerBuilder();
        $name = $builder->getByType(Registry::class);
        if ($name === null) {
            throw new InvalidStateException(sprintf(
                'No %s is in the container, so the asset mapper could not be given its versioning. '
                . 'It is registered by nette/assets from the "assets" section of config/common.neon.',
                Registry::class,
            ));
        }

        $definition = $builder->getDefinition($name);
        if (!$definition instanceof ServiceDefinition) {
            throw new InvalidStateException(sprintf(
                "Service '%s' was replaced by a %s, so the mapper it is given can no longer be decorated.",
                $name,
                $definition::class,
            ));
        }

        $decorated = 0;
        foreach ($definition->getSetup() as $setup) {
            // A setup call is stored as [the service it is called on, the
            // method], which is why the entity is an array and not the method
            // name on its own.
            $entity = $setup->getEntity();
            if (!is_array($entity) || $entity[1] !== 'addMapper' || ($setup->arguments[0] ?? null) !== self::ASSET_SCOPE) {
                continue;
            }

            $setup->arguments[1] = new Statement(VersionedViteMapper::class, [$setup->arguments[1]]);
            $decorated++;
        }

        if ($decorated !== 1) {
            throw new InvalidStateException(sprintf(
                "Expected exactly one addMapper('%s', ...) call on %s and found %d. "
                . 'Asset versioning is wired by rewriting that call, so a release that changes its shape needs this changed with it.',
                self::ASSET_SCOPE,
                $name,
                $decorated,
            ));
        }
    }

    /**
     * The modules this build is made of, read from the static parameter the
     * boot left; see ModuleList::fromParameter() for what it checks.
     */
    private function moduleList(): ModuleList
    {
        try {
            return ModuleList::fromParameter(
                $this->getContainerBuilder()->parameters['modules'] ?? null,
                $this->parameterString('rootDir'),
            );
        } catch (\InvalidArgumentException $exception) {
            throw new InvalidStateException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * One setting out of the trilobit.* group in config/common.neon.
     *
     * The design system's two settings live under a parameter rather than in
     * this extension's own configuration section, because that is where the
     * one setting of the same kind that came before them lives - which module
     * this build is made of - and because a deployment turns the style guide
     * off from config/local.neon without knowing what an extension is called.
     */
    private function designParameter(string $name): mixed
    {
        $group = $this->getContainerBuilder()->parameters['trilobit'] ?? null;
        if (!is_array($group) || !array_key_exists($name, $group)) {
            throw new InvalidStateException(sprintf(
                "Parameter 'trilobit.%s' is missing; config/common.neon is where it is declared.",
                $name,
            ));
        }

        return $group[$name];
    }

    private function designParameterString(string $name): string
    {
        $value = $this->designParameter($name);
        if (!is_string($value)) {
            throw new InvalidStateException(sprintf(
                "Parameter 'trilobit.%s' has to be a string; got %s.",
                $name,
                get_debug_type($value),
            ));
        }

        return $value;
    }

    private function designParameterBool(string $name): bool
    {
        $value = $this->designParameter($name);
        if (!is_bool($value)) {
            throw new InvalidStateException(sprintf(
                "Parameter 'trilobit.%s' has to be true or false; got %s. NEON reads an unquoted 'no' as a string.",
                $name,
                get_debug_type($value),
            ));
        }

        return $value;
    }

    /**
     * Whether this build has the style guide: what trilobit.styleguide says,
     * or, where it is left null, what the mode says.
     *
     * The rule itself is Mode::hasStyleguide()'s; all that is decided here is
     * that a deployment which stated an answer keeps it.
     */
    private function hasStyleguide(): bool
    {
        if ($this->designParameter('styleguide') === null) {
            return $this->mode()->hasStyleguide();
        }

        return $this->designParameterBool('styleguide');
    }

    /** The mode the boot read, out of the parameter it left for this. */
    private function mode(): Mode
    {
        $value = $this->parameterString('mode');

        return Mode::tryFrom($value) ?? throw new InvalidStateException(sprintf(
            "Parameter 'mode' has to be one of dev, staging or prod; got '%s'. It is set by the boot.",
            $value,
        ));
    }

    /**
     * Whether this container is compiled in debug mode - the parameter the
     * boot set from the mode, and on staging from the debug gate, so a staging
     * deployment answers it once per each of its two compiled containers.
     */
    private function debugMode(): bool
    {
        $value = $this->getContainerBuilder()->parameters['debugMode'] ?? null;
        if (!is_bool($value)) {
            throw new InvalidStateException(sprintf(
                "Parameter 'debugMode' has to be true or false; got %s. It is set by the boot.",
                get_debug_type($value),
            ));
        }

        return $value;
    }

    private function parameterString(string $name): string
    {
        $value = $this->getContainerBuilder()->parameters[$name] ?? null;
        if (!is_string($value)) {
            throw new InvalidStateException(sprintf(
                "Parameter '%s' has to be a string; got %s. It is set by the boot.",
                $name,
                get_debug_type($value),
            ));
        }

        return $value;
    }

    private function service(string $name): ServiceDefinition
    {
        $definition = $this->getContainerBuilder()->getDefinition($this->prefix($name));
        if (!$definition instanceof ServiceDefinition) {
            throw new InvalidStateException(sprintf(
                "Service '%s' was replaced by a %s, so its collection point can no longer be filled in.",
                $this->prefix($name),
                $definition::class,
            ));
        }

        return $definition;
    }

    /**
     * What ownedContributions() kept under one tag.
     *
     * A tag it did not check is refused rather than answered with nothing: an
     * empty collection reads exactly like a build whose modules contribute
     * nothing, so a tag missing from CONTRIBUTION_TAGS would otherwise switch
     * its whole collection off without a word.
     *
     * @return array<string, array{value: mixed, owner: string}>
     */
    private function contributionsTo(string $tag): array
    {
        return $this->contributions[$tag] ?? throw new InvalidStateException(sprintf(
            "Tag '%s' is not among the contribution tags whose owners have been checked, so nothing is collected through it. "
            . 'A tag modules hand things to Core through belongs in %s::CONTRIBUTION_TAGS.',
            $tag,
            self::class,
        ));
    }

    /**
     * @return list<Reference>
     */
    private function taggedServices(string $tag): array
    {
        $references = [];
        foreach (array_keys($this->contributionsTo($tag)) as $name) {
            $references[] = new Reference($name);
        }

        return $references;
    }

    /**
     * @return array<string, Reference> port interface => the service behind it
     */
    private function taggedPorts(): array
    {
        $ports = [];
        foreach ($this->contributionsTo(self::TAG_PORT) as $name => ['value' => $port]) {
            if (!is_string($port) || !interface_exists($port)) {
                throw new InvalidStateException(sprintf(
                    "Service '%s' is tagged %s, so the tag value has to be the port interface it implements; got %s.",
                    $name,
                    self::TAG_PORT,
                    get_debug_type($port),
                ));
            }

            if (isset($ports[$port])) {
                throw new InvalidStateException(sprintf(
                    "Port %s is implemented by more than one enabled module; '%s' is the second.",
                    $port,
                    $name,
                ));
            }

            $ports[$port] = new Reference($name);
        }

        return $ports;
    }
}
