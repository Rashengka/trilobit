# Trilobit

A modular e-shop, CRM and CMS built on Nette and Latte. Open source, MIT.

A trilobite has three lobes along one axis, and so does this: three modules -
shop, CRM, content - on one shared spine, each of them switchable on its own.

## What is here today

The spine, the mechanism that switches modules on and off, the data layer that
mechanism reaches into, and the gate around all of it. There is a homepage,
three modules that are empty apart from a page saying they are here, and one
table per module so that switching a module off is something a test can watch
happen to a real database.

There is an administration at `/admin`: accounts that can sign in to it, a
declaration above every page of it saying who may open it, and a menu that
leaves out whatever the person reading it would be refused. See "The
administration" and "Who may do what" below.

Public addresses are here too, and finished before there is any content to put
at them: one register in Core that a page and a product both claim addresses in,
so that neither carries the name of its module in a URL. See "Public addresses"
below.

There is also a design system: a set of components every page is drawn out of,
two themes that change the palette and the layout without a rebuild, and a style
guide at `/_styleguide` that shows the components by rendering them the way the
application does. See "The design system" below.

| path | what it is |
|---|---|
| `www/index.php` | the front controller; the document root is `www/`, nothing above it is reachable |
| `bin/trilobit` | the console; `app:warmup` writes what this build is made of to `var/build`, `app:tenant` makes a business and the hosts it answers at, `app:account` makes somebody who can sign in - the administrator of the installation, or of one business - `app:password` lets that somebody type a password of their own, and on a working copy `app:seed` fills an empty database with two businesses, their people and content to click through |
| `src/Core/Bootstrap.php` | turns a checkout into a compiled container |
| `src/Core/Module/` | what a module's name implies, and which modules this build has |
| `src/Core/DI/CoreExtension.php` | the five places a module hands something to Core |
| `src/Core/Security/` | who may sign in, what they may do here, and what the session deliberately does not carry |
| `src/Core/Presentation/Front/` | the homepage, the shared layout and the base every public page is built on |
| `src/Core/Content/` | the register of public addresses: what may be saved, what answers where |
| `src/Core/Routing/` | the four layers of the address space, most specific first |
| `src/Core/Presentation/Admin/` | the administration at `/admin`: signing in, the overview, and the base every administration page is built on |
| `src/Core/Presentation/components/` | the components every page is built out of, one Latte block per file |
| `src/Core/Presentation/Styleguide/` | the page that shows those components, at `/_styleguide` |
| `assets/base.css`, `assets/themes/` | the design system: structure in one file, values in one file per theme |
| `src/Cms/`, `src/Crm/`, `src/Shop/` | the three switchable modules, each with its own extension, route, page, entity and migration |
| `src/*/Domain/` | the entities of a module; the mapping is registered by the module, never centrally |
| `src/*/Migrations/` | the migrations of a module, one namespace each |
| `src/Core/Doctrine/` | the naming rule tables follow, and the filter that keeps a switched-off module's tables out of reach |
| `config/modules.neon` | which modules this installation is made of |
| `config/` | `common.neon` for every environment, `services.neon` for this checkout |
| `vite.config.ts`, `assets/` | the front-end build; see "Front-end assets" below |
| `compose.yaml` | the database to develop and test against, and the catcher a working copy's mail goes to |
| `src/Core/Mail/` | which way mail leaves a deployment, read from its environment |
| `bin/check-leaks` | the guard that keeps private content out of a public repository |
| `tests/` | one directory per level of test, listed in `phpunit.xml` |

Pages are here; a catalogue and contacts are not. `Cms` owns the pages a site
says things on and the menus they are listed in, and its administration is at
`/admin/cms`. `Crm` and `Shop` still have one entity each, and it is a marker
carrying nothing but the date it was installed: a module that maps no entity
owns no table, and a module that owns no table cannot be used to show that
switching it off leaves its data alone. Each marker goes away with its
migration once its module has entities of its own, the way `cms_marker` did.

Core's own entities are real. It owns accounts, roles, settings, a media
library and each business's rates of tax - the things every build has whichever
modules are switched on, and the only tables a module is allowed to point a
foreign key at.

## Modules

`config/modules.neon` is the only place that says which modules an installation
has:

```neon
parameters:
    trilobit:
        modules:
            cms: true
            crm: true
            shop: false
```

Core is not in that list and cannot be. Core works with a module through its
descriptor (`Trilobit\Core\Module\Module`): its name, its directory relative
to the root, its namespace, its compiler extension, its configuration file and
whether it is built in. For the modules in that list - the built-in ones, which
live under `src/` - the descriptor follows from the name alone: `shop` means
`src/Shop`, the namespace `Trilobit\Shop`, the configuration file
`src/Shop/config/services.neon` and the compiler extension
`Trilobit\Shop\DI\ShopExtension`. `Module::described()` makes a descriptor
from given values instead, each checked when it is made, with the directory
required to be inside the root and the extension inside the module's
namespace; today only the test suites make one. Either way Core holds no list of
modules and no condition on one being enabled. The name is also the prefix of
the module's services and of its tables, so two modules of one name are
refused - as are two whose directories or namespaces are the same or one
inside the other, Core's included, compared without regard to case. `core`,
`app` and `styleguide` are not module names, because Core, the application
and the style guide already answer to them. No module may share, sit inside
or sit around `config/`, `var/` or `www/`. `vendor/` is refused as itself and
one level down, which is a vendor's whole namespace of packages, so a module
may live in a package's own directory, `vendor/<vendor>/<package>`.

The boot hands the compiled container every module with its switch and its
whole descriptor, as the static parameter `modules`, and the container's own
list of modules is read back from it with every check made again. A module
described rather than built in is therefore described inside the container
too, and where it lives is part of the container's cache key. The boot's
values win key by key over what a configuration file says under
`parameters: modules:`, but such a file can still add a complete entry of its
own; that module is then in the container's list without the boot having
loaded its configuration or its extension.

In a module's configuration file `%module.dir%` stands for that module's own
directory, which is how the three modules name their presenters, entities and
migrations. It is not a parameter: the boot reads the file itself and replaces
the placeholder in every string, key or value, before handing it on. It is not
replaced inside a NEON entity (`Foo(%module.dir%)`), and it means nothing in a
file that is not a module's own; in both cases the build stops on an unknown
parameter `module`.

A module that is switched off is absent rather than hidden. It registers no
service, so nothing of it is in the compiled container; its configuration file
is never loaded, so its presenters are never scanned and a link into it fails
loudly instead of rendering an empty page; and it contributes no route, so its
path is claimed by nobody and the router says so. There is no catch-all route
for it to be caught by.

A module hands things to Core by tagging a service, never by Core naming the
module. Today that is routes, homepage signposts, administration menu entries
and the entries of the site's navigation; event listeners and ports use the
same mechanism and are waiting for something to carry.

Every such contribution has an owner, and Core reads it rather than being
told: it is the part of the service's name before the first dot - the prefix
the module's extension registers its services under, `<name>.` - or `core.`
for Core's own. The owners are listed, tag by tag and in the order the
collections receive them, by `Trilobit\Core\Module\ContributionOwners`. A
tagged service whose prefix is neither `core` nor a module that is switched
on - a nameless service from a configuration file, a name without a prefix,
the prefix of a switched-off module - stops the container from compiling,
because a contribution nobody owns is one that switching its module off
would not take away. The prefix is all that is read: a named service with a
valid prefix passes wherever it is declared, an installation's
`config/local.neon` included, so a `core.` service written there counts as
Core's own contribution. Against that stands review of the installation's
configuration, as review of a module's code stands against a module
registering a service under another module's prefix.

A module's templates reach Core's layout by name, not by a path:
`{layout core('front')}` means the same file from wherever the module lives,
because `core()` (`Trilobit\Core\Presentation\Layout\CoreLayouts`) hands back
an absolute path. What a module may fill in it is the blocks `content` and
`scripts`; a module's own `scripts` keeps the shared bundle with
`{include parent}`. The architecture suite fails if a declared module extends
a layout by a path that leads out of the module.

After changing the file, run `bin/trilobit app:warmup`. It rewrites
`var/build/modules.json` - each enabled module's descriptor: `name`,
`namespace`, `directory`, `extension`, `config` (relative to the root) and
`builtIn` - and `var/build/sources.css`, which is how the parts
that never start PHP - the asset bundler, the stylesheet build - find out the
same thing. Running it twice changes nothing.

### Writing another module

Create `src/<Name>/DI/<Name>Extension.php` and
`src/<Name>/config/services.neon`, add the lower-case name to
`config/modules.neon`, and write the module into `deptrac.yaml`: a layer for
`src/<Name>/`, a layer `<Name>Tests` for its suites under `tests/`, a ruleset
line for each, and its name in the exclusion of the shared `Tests` layer.
`config/modules.neon` is the only list of modules. The test suites take it
from there (`Trilobit\Tests\Modules`): the combination suite builds every
subset of its built-in modules, and every build that means "every module on" switches on what
it declares. A suite that builds one particular combination names the modules
it is about, and a module it does not name is simply off, so it needs no line
either. `tsconfig.json` reaches the modules' `assets/` by a pattern, not by a
list. All of it is checked: the architecture suite fails if the configuration
and the source tree disagree about which modules exist, if a declared module
is missing any of its lines in `deptrac.yaml`, or if no include of
`tsconfig.json` reaches its `assets/`, and
`deptrac analyse --fail-on-uncovered` fails if a directory under `src/` has no
rule. The type check itself (`tsc`) is not part of `composer check`.

Every built-in module doubles the number of combinations, and the suite
holds a budget of 16 of them (`tests/Combination/BudgetTest.php`): the module
that would take it past that is not added to the matrix as it is.

Because every built-in module takes part in every combination, the
combination suite also asks each module for what every module has today: a
public `<Name>:Front:Status` page at `/<name>` with a signpost on the home
page, services whose names begin with `<name>.`, and - when it has
`assets/` - an `assets/entry.ts` with a line for it in
`tests/Fixtures/vite-manifest.json`. A module missing any of these fails that
suite loudly rather than being left out of it.

The one rule that matters is the one expressed by absence - a module may
depend on Core and on libraries, and never on another module.

### Services are built when they are first used

The container's services are lazy (`di: lazy: true` in `config/common.neon`).
Every service that takes arguments or has a setup call is a native PHP 8.4
lazy object: the container hands it out at once, and its constructor and
setup - with the whole tree of services they take - run only when something
first calls a method on it or reads a property. A presenter is handed the
user, the menu, the preferences and more; a request that asks it nothing about
one of them no longer pays for building it. `bin/measure-services` counts, per
kind of request, how many services the container created and how many of those
it actually had to build.

What this asks of a service you write:

- **A constructor may not have an effect somebody relies on without calling
  the service.** Registering the service with something else, starting a
  session, setting a global: all of it now happens at the first call, or never
  if there is none. A service that needs it says `lazy: false` in its own
  definition, with the reason beside it. None does today.
- **A constructor that validates fails at the first call, not at injection.**
  The error is the same one; it arrives a step later, and a request that never
  calls the service never meets it.
- **Setup calls run with the constructor**, in the same initialiser, before the
  first call returns - which is why the entity manager's tenant filter, switched
  on by a setup call, is on before any query can be written.
- A lazy object is an instance of its own class, so `instanceof`, `::class`
  and `===` behave as before, without building it; `final` and `readonly`
  classes are fine.

`Trilobit\Tests\Integration\LazyServicesTest` fails when lazy services are
switched off, and holds the tenant filter to the claim above.

## Tenants and domains

One installation runs several businesses, and which one a request belongs to is
settled from the host it arrived at, before its path is routed. Two businesses
therefore both have a page at `/kontakt`, both have media called `logo.png`,
and neither can read a row of the other's.

One business answers at as many hosts as it likes and they are aliases of each
other - another entrance to the same site, not a second site. A host is unique
across the whole installation, because two businesses claiming one host is not
a collision to resolve at read time; it is the question "whose request is this"
having two answers.

**A host nobody claims is refused.** There is no default business and no
fallback, on purpose: serving an unknown host out of some business hands one of
them the site of another, and looks exactly like a working page while it does
so. Development is not an exception and gets no switch - `localhost` is written
into `core_domain` like any other host, so a developer's machine takes the path
a visitor takes.

```sh
bin/trilobit app:tenant 'Your Business' localhost www.example.com
```

### What belongs to a business and what does not

| table | whose |
|---|---|
| `core_content_path`, `core_media_file`, `core_tenant_membership`, `core_domain` | the business's |
| `core_setting` | the installation's - a setting is true of the installation, not of one business |
| `core_user` | the installation's - see below |
| `core_role` | both - the application's roles belong to no business, a role a business composes is its own; see "Who may do what" |
| `core_audit_entry` | the installation's, for now |

An account is global and belonging to a business is a relationship:
`core_user.email` is unique across the installation, and `core_tenant_membership`
says which person holds which role in which business. What follows from that is
the point of it - a permission cannot be written down without saying where it
applies, so rights cannot seep from one business into another by being recorded
somewhere that has no business in it.

### The guard

The column is only worth having if no query can leave it out. A query that
forgets the business does not fail: it answers with rows, and they are somebody
else's. So `Trilobit\Core\Tenancy\TenantFilter`, a Doctrine filter, puts the
condition into every query over a table that belongs to one, and refuses to
build a constraint at all before it is settled which business this is - a
filter that stood down when it had nothing to compare against would be absent
exactly where it was needed.

The default is deny. An entity belongs to a business unless it carries
`#[Shared(because: '...')]`, which has to be written on purpose and states the
reason, so an entity nobody thought about is one the filter cannot scope.
`tests/Architecture/EveryTenantedEntityIsScopedTest` asks that of every mapped
entity at build time rather than at the first query: adding an entity to `src/`
with neither the association nor the attribute fails it by name.

A table may hold the installation's rows beside each business's own, and say so
with `#[PartlyShared(because: '...')]`. Its business column is empty on the rows
of none. In a business the filter reads that business's rows and the rows of
none; before a business is settled, the rows of none alone - they belong to
nobody in particular, so there is nothing in them to leak, and refusing them
would stop the application reading what it defines itself. Such an entity still
needs the association, and one declaring the attribute without it is reported by
the same test as an entity nobody thought about.

Switching business also empties the object manager, because an object already
loaded is handed back without a query - past a filter that only ever sees SQL.

### Language

Every address carries the language it is in, and every business says which of
three ways its addresses tell you: a translated slug, a prefix in the path, or
the domain. It is one column with three values rather than a set of flags, so a
combination has nowhere to be written down.

Nothing reads either of them yet - the register answers in one language, as it
did before. They exist now because the unique index over an address is
`(tenant, language, path)`, and an index is migrated once or twice depending
only on whether the columns were there the first time.

## Public addresses

Pages, categories and products share one address space and none of them carries
the name of the module it belongs to: `/about` and `/bikes/mountain/mountain-bike-x`
sit beside each other at the root of the site. That is what makes the address a
person reads independent of how the application happens to be divided up.

The router is built from the most specific thing to the least, and the order is
the whole design:

| layer | what answers | where it is written |
|---|---|---|
| 0 | the root, `/` | `Trilobit\Core\Routing\RouterFactory` |
| 1 | static routes - `/admin/...`, `/_styleguide`, a module's own pages | one `RouteProvider` per module |
| 2 | short addresses of a record - `/r/12` - which answer 301 and draw nothing | `Trilobit\Core\Routing\ShortLinks` |
| 3 | everything else, looked up in the register of public addresses | `Trilobit\Core\Routing\ContentRouter`, always last |

### The register

`core_content_path` holds one row per address: the business it belongs to, the
language it is in, the whole path, the kind of content and the owning module's
own identifier for it, a label, and the address above it in the tree. An
address is unique within a business and a language, which is what lets two
businesses both have a page at `/kontakt`. The whole path rather than one segment of it, because
reading is the hot path and has to cost one lookup over a unique index whatever
the depth. The parent beside it, so that the tree stays a tree for breadcrumbs
and for renaming a branch. There is no limit on how deeply content may nest;
the limit is on how long an address may be, which is what the index can carry.

A module writes into it through `Trilobit\Core\Content\PathRegistry` and says
which kinds of content it draws through
`Trilobit\Core\Content\ContentTypeProvider`. Core holds no list of modules:
an address whose kind nothing in this build publishes is not routed at all, and
its row waits in the register for the module to come back.

### What is refused, and when

Everything is settled while somebody is saving, never while somebody is
reading. An address settled at read time would be settled by the order the
modules happen to be registered in, and that order changes when one of them is
switched off.

- **An address under a beginning something else answers at.** A page called
  `admin` is refused rather than saved and then never reachable.
  `Trilobit\Core\Content\ReservedSegments` holds Core's own beginnings, every
  declared module's name whether it is switched on or not, and whatever a route
  provider declares. `tests/Architecture/ReservedSegmentsCoverEveryRouteTest`
  walks the router that was actually built and fails on a static route whose
  beginning nobody reserved, so a new route without a reservation fails the
  build.
- **An address somebody else holds**, and one longer than the unique index can
  carry.
- **Any spelling but the stored one.** Addresses are lower case, without
  diacritics, with single slashes between the segments and none at either end.
  Every other spelling of an address that answers is redirected to it, 301.

### More than one address for one thing

A product is reachable at one address per category it belongs to, and every one
of them answers with the page rather than a redirect - a redirect would take
away the context the link was given in. One of them is the permalink; the rest
name it in `<link rel="canonical">`, and only the permalink belongs in a
sitemap. Which one it is, is a decision somebody makes through
`PathRegistry::makeCanonical()`; filing a product into another category never
moves it.

The trail of breadcrumbs is drawn from the address the visitor arrived at, so
the same product shows a different trail depending on how it was reached. That
is the same decision seen from the other side, and the reason more than one
address is worth having at all.

### Moving an address

`PathRegistry::rename()` moves an address and everything filed under it, and
leaves every address it vacates behind as a permanent redirect. Without that,
every rename quietly breaks every link from outside while the application looks
perfectly healthy.

### Linking into another module

A page pointing at a product stores a type and an identifier - never a class,
never a foreign key - and asks
`Trilobit\Core\Contract\Content\ContentLinkResolver` to turn it into a link
when it renders. In a build without the module that owns the product the port
answers null and no anchor is drawn: not an empty one, and not an error. That
is the half nobody meets while everything happens to be switched on, so it is
the half with a test.

## Pages and menus

`Cms` is the first module with content of its own. A page is what somebody
wrote, kept in `cms_page`, and where it answers, kept in Core's register - so
there is no slug column beside it, because the register is the one table an
address is unique in across every module. A page is written at `/admin/cms/pages`
and answers wherever the register leads to it.

A page that is not published answers 404. Its address stays claimed while it is
a draft, so nothing else can take it while it is being written, and from
outside the installation there is nothing there - which is the only answer that
does not tell a stranger something is being written.

A menu is arranged at `/admin/cms/menus`, and an entry leads to one of three
things: a page of this site, held as a relation; an address written out; or a
page of some module, held as a presenter's name. The third can name a module
that is switched off, which is exactly why it is text and not a foreign key -
the row waits for the module to come back, the way a row in the register does.

Such an entry is left out of the site. Asking the framework for a link into a
module that is not in the build does not stop the page: it draws a broken href
and carries on, so the page looks finished and the menu does not work. The
entry is therefore dropped while the page is being prepared, by
`Trilobit\Core\Presentation\Link\Destinations`, which asks whether this build
has the page at all. The administration does the opposite and shows the entry
with a word about why the site leaves it out, because whoever arranged it is
the only person who can decide what should happen to it.

### The site's navigation

The navigation drawn on every public page belongs to the application, not to
`Cms`. Core puts it together out of contributors - services tagged
`Trilobit\Core\DI\CoreExtension::TAG_NAVIGATION_CONTRIBUTOR`, each handing over
its own entries, in its own order, with whatever is under each of them. Core
contributes two, the way to the front page and the way into each enabled
module's section; `Cms` contributes the entries arranged at `/admin/cms/menus`;
a module's categories will be one more. Core names none of them.

Where they stand is decided in two layers. With nothing saved, the
contributors follow the weight each one declares, and that changes with a
deployment. A business may overrule it at `/admin/navigation`: move an entry
past a neighbour of another contributor, hide a contributor altogether, and go
back to the default. What it saves is a row of `core_menu`: the order as a
sequence of places, each naming a contributor, and the contributors that are
hidden. A place is filled by the next entry of the contributor it names, so
the order inside one contributor is never saved there and cannot come to
disagree with it - the entries arranged in `Cms` keep the position they were
given, which is also why an entry does not move past one of its own
contributor. A contributor with more entries than places goes on after its
last place, and one the order does not name comes last, so nothing a module
adds later disappears for not having been arranged. A place naming a
contributor this build does not have is kept, and filled again when the
module comes back.

Seeing that page takes `app.administration.content:view`; changing anything on
it takes `app.administration.content:change_priority`, the privilege kept for
ordering. The buttons are drawn only for somebody who may press them, and a
press sent anyway is refused.

Which entries this build can draw is decided once, for every contributor,
while the page is being prepared: an entry naming a page of a module that is
not in the build is left out with everything under it. Which entry is current
is decided there too, and every entry the current page is under is marked
`aria-current="true"` - ledger unfolds those, atrium only marks them, see the
design system below. A page of `Cms` does not draw a copy of the menu in its
own content; a menu placed inside what an editor wrote is a control that has
not been built yet.

An entry of `Cms` points at its menu with a foreign key, `core_menu` being one
of the Core tables a module may point at. The migration that moved it there
from a name in a column of text is three steps, and the middle one - making a
menu for every name and pointing each entry at it - is data rather than
structure, so it is the one step written by hand.

A menu is not published or drafted yet: what a business saves is live the
moment it is saved. It gets that when categories do, which need it for the
same reason - a large structure has to be prepared before it is shown.

## Front-end assets

`npm run build` bundles the shared code every page loads (`assets/app.ts` -
Naja, and `assets/app.css`'s Tailwind import) plus one bundle per switched-on
module (`src/<Name>/assets/entry.ts`), through Vite. `npm run dev` starts
Vite's dev server instead; which one a page actually gets is decided by
`{asset 'vite:...'}` in the Latte templates and needs no `if ($devMode)`
anywhere in the application.

A module that is off contributes no bundle. `vite.config.ts` reads
`var/build/modules.json` - the same file `bin/trilobit app:warmup` writes for
the stylesheet build - and only lists an entry point for a module that file
names; a checkout with no `var/build/modules.json` fails the build with a
message naming the command to run, rather than bundling every module's code
regardless of `config/modules.neon`.

The licences of the third-party packages whose code the build bundled are in
`www/build/licenses.txt`, collected from the bundled modules and from the
packages their stylesheets `@import` by `vite-plugins/bundled-licenses.ts`,
which fails the build when such a package
ships no licence file or declares no `license`. A package that declares a
licence and publishes no file of it has the text supplied by this repository,
in `vite-plugins/licenses/<name>/<version>.txt` - one version at a time, so an
update has to be looked at again - and a supplied text the build does not use
fails the build too.

### The build is in the repository

`www/build` is committed, so a clone runs without Node at all: point a document
root at `www/` and the pages arrive styled. Trilobit is meant to be runnable on
ordinary hosting, and a JavaScript toolchain is a steep price to ask before
somebody can look at it. Two smaller things follow from the same decision: a
deployment never builds, which is the riskiest moment to depend on a package
registry, and a rollback is a `git checkout`.

It is paid for in two ways.

The files are named without a content hash - `app.js`, not `app-0btNOuvg.js`.
A hashed name is not a modification to git but the deletion of one file and the
arrival of another, so the file's history and the delta the packer would have
stored are both lost, and the manifest changes on every build. What the hash
was also doing - telling a browser the file had changed - is done by
`bin/build-versions.mjs`, which records what each built file's contents hash
to, and by `Trilobit\Core\Asset\VersionedViteMapper`, which turns that into
`app.js?v=1a2b3c4d`. Git never sees a query string.

And a committed build can go stale: edit a `.ts`, forget to rebuild, commit,
and the repository shows new source while the application runs old code, with
nothing red anywhere, because every check reads the same stale file. So it is a
gate and not discipline. `npm run check:build` rebuilds into a throwaway
directory and compares; the `Build drift` workflow runs the same command on
every push, separately from `composer check`, which has to keep running with no
Node at all. It compares the *output*, so a change to the source that the
bundler drops - an exported function nobody calls - produces the same bytes,
needs no rebuild, and passes in silence.

When it fails, the fix is `npm run build` and committing what it writes. So it
is for a merge conflict inside `www/build`: `.gitattributes` deliberately
refuses to resolve one, because a merged bundle is a file neither side wrote.

`npm run e2e` runs Playwright. On a machine with Google Chrome installed it
uses that one, so nothing has to be downloaded; set `PLAYWRIGHT_CHANNEL` to
choose another, or leave it unset on a build server to use Playwright's own.
Unlike `composer check`, it writes to the database this checkout is configured
for: `tests/e2e/administration.spec.ts` brings the migrations up to date and
makes itself an account under a reserved documentation address, because a
password in a public repository is a disclosure git keeps forever.

The server Playwright starts is PHP's own, on a port that belongs to the
checkout: `TRILOBIT_E2E_PORT` from the environment, else from the checkout's
`.env`, else 18100. The environment wins so that one run can move elsewhere
without editing a file; `.env` is what the checkout stands on otherwise, so a
second checkout of the repository on the same machine - a worktree - puts its
own port there once and never has to remember to export it. An empty value
counts as unset at either level, and a value that is not a port stops the run
rather than falling back to 18100.

When something already answers on that port, a developer's machine takes it
over instead of failing - a server an interrupted run left behind, or one
started by hand to watch its log:

```sh
# From the checkout's directory. The path is absolute on purpose: PHP's server
# resolves a relative one against www/ on every request.
TRILOBIT_ENV=dev php -d auto_prepend_file="$PWD/tests/e2e/checkout-identity.php" \
    -d upload_max_filesize=20M -d post_max_size=24M -d display_errors=0 -d log_errors=1 \
    -S 127.0.0.1:18100 -t www
```

It is taken over only when it proves to be this checkout's.
`tests/e2e/global-setup.ts` asks it, before any spec runs, on a path only
`tests/e2e/checkout-identity.php` answers, and compares the answer - a hash of
the checkout's directory, so that the server does not tell anybody where it is
on the disk - with its own. A server of any other checkout, one from before this
check, or one started without that file or outside `dev`, stops the run with a
message naming the port. Without that question the specs would run against the
other checkout's code and database, while what they prepare through
`bin/trilobit` went into this checkout's, and the run would mostly be green. The
file is loaded by nothing but that command line, answers nothing but that one
path, and only under PHP's own server in `dev`. A build server never takes a
server over: CI starts its own, and a taken port fails there.

`npm run e2e:docker` runs the same suite on Linux, in Playwright's own image of
the version `package-lock.json` installs, with PHP added (`docker/e2e/Dockerfile`).
It needs only Docker and this checkout's database (`docker compose up -d
database`): the container joins that database's network, and the server
Playwright starts listens on the container's own loopback, so it cannot collide
with a server another checkout left running. Run it before merging a change to
the frontend, and once more when a plan that touched the frontend is finished -
and with Firefox as well at those two moments, not on every run:

```sh
npm run e2e:docker                                   # Chromium
npm run e2e:docker -- --browser=firefox              # Firefox
npm run e2e:docker -- --browser=all --workers=2      # both; anything else goes to playwright test
```

It shows what a Mac cannot. Linux draws a classic scrollbar fifteen pixels wide
where macOS draws one that takes no room, so a layout that forgot about the
scrollbar is off by fifteen pixels here and right on the Mac; the fonts are
Linux's; and Chromium is Playwright's headless build, the one CI runs. Firefox
draws a design differently again, and supports some of what the components use
later than Chromium or not at all - which is where a fallback turns out to work
or not. Firefox run headless by Playwright draws no scrollbar at all, so the one
file that needs a scrollbar taking room (`tests/e2e/layers.spec.ts`) runs it
with a window, in a virtual display the container starts for it. Outside the
image, `PLAYWRIGHT_BROWSERS=firefox` (or `all`) selects the same project, but
needs Playwright's Firefox installed - and, for that file, a display - and CI
runs Chromium only.

It leaves two things behind on purpose: the image `trilobit-e2e:<version>`, and
a volume `<compose project>-e2e-node-modules` holding `node_modules` installed
for Linux. The checkout's own `node_modules` was installed for the machine it is
on and holds native code for it, so it is neither read nor written from the
container; the volume is reinstalled only when the lock file changes. Traces of
failed tests land in `test-results/` as they do on the host.

`npm run snapshots` takes pictures of named pages for somebody to look at, in
the same image and against the same server: every page in both themes
(`atrium`, `ledger`), both modes (`light`, `dark`), at 390 and 1440 pixels
wide, in Chromium and Firefox - sixteen whole-page pictures per path.

```
npm run snapshots -- /_styleguide/foundations/colours
npm run snapshots -- --sign-in /admin/shop/products /_styleguide/components/listing
npm run snapshots -- --sign-in --browser=chromium --click='[data-testid="admin-account-menu"]' /admin
```

The theme and the mode are set the way a device keeps them, as the cookies
`trilobit-theme` and `trilobit-theme-mode`, and read back off `<html>` before
the picture is taken. Both browsers lay the page out beside Linux's classic
scrollbar, so a page that scrolls is pictured fifteen pixels narrower than the
window, as CI draws it - all of the page as laid out beside that scrollbar,
every edge of it, in both browsers alike. `--sign-in` makes an account of its own,
`snapshots@example.com`, in this checkout's database and signs in once; the
account is left there, as the browser suite leaves its own, and its password
never leaves the process. `--click` clicks the first match of a selector before
each picture, and a click that leads to another page is a failure. Tracy's bar
is left out of the pictures.

The pictures go to `var/snapshots/<run>/`, named
`<path>__<theme>-<mode>-<width>-<browser>.png`, with an `index.html` that lays
them out as a grid; `<run>` is the time of the run unless `--run=<name>` names
it. A page that answers anything but 200, redirects - to the sign-in page
above all - or is drawn in another theme or mode than asked for is a failure: it is named in the summary and as a red cell of the
index, never pictured, and the command exits non-zero. The specs are in
`tests/snapshots/`, run by `playwright.snapshots.config.ts`, which
`npm run e2e` does not read. `npm run snapshots:test` runs the tool itself:
signed out on the administration, on a page of the style guide in both
browsers, on a page of its own whose every edge is a colour (to see the picture
is the layout, no more and no less), and signed in; it needs Docker, as the tool does. It
uses the container name `npm run e2e:docker` uses, so the two are not run at
the same time in one checkout.

`npm run test:frontend` runs what is claimed about the build itself under
Node's own runner, because `composer test` has no Node to run it with.

## The design system

Two files decide how the application looks, and they are split by what is in
them rather than by what they style.

| file | what is in it |
|---|---|
| `assets/base.css` | the reset, the layout primitives, every component's shape and behaviour, a few utilities |
| `assets/themes/<name>.css` | values: palette, type scale, spacing, radii, shadows, and the layout tokens the page shell is built out of |

`base.css` carries no value of its own - no colour, no length, no type scale.
Everything it uses is read out of a custom property a theme declares.
`tests/Architecture/BaseCssHoldsNoLiteralsTest` fails on a hexadecimal colour, a
colour notation, a named colour or a number with an absolute unit, so the split
is a mechanism rather than an intention: one colour written in "just for now"
looks harmless every time, and a theme cannot overrule it.

The default theme declares its tokens in Tailwind's `@theme static` block, so
Tailwind emits them as custom properties on `:root` and generates its own
utilities from the ones whose names fall in a namespace it knows. A second theme
re-declares the same names under `[data-theme="..."]`. There is no parallel set
of variables beside Tailwind's, and no build step involved in choosing between
them: the whole of a theme is one attribute on `<html>`.

### Two themes, and why the second one moves things

`atrium` is the theme the application starts in. `ledger` changes the palette and
the type - and also moves the navigation from under the banner to a column down
the left, narrows the content column and squares the corners. That is deliberate:
a second theme that only repainted would pass while the markup still had its
appearance written into it, which is exactly the failure the split exists to
prevent.

It moves the navigation without a template changing and without the order of the
elements in the page changing. The shell is one grid whose areas, columns and
rows are tokens; the layout writes banner, navigation, content and footer in that
order in every theme, and a theme decides where those areas are.
`tests/e2e/theme.spec.ts` switches `data-theme` on a live page and reads the
computed style and the resolved geometry back: the palette changes, the
navigation ends up beside the content instead of above it, and a marker left on
`window` beforehand is still there, which is what says no reload happened.

Light and dark are a variant inside a theme rather than two themes. Every colour
is a `light-dark()` pair, `base.css` maps `data-theme-mode` onto `color-scheme`,
and the browser resolves the rest. Adding a mode therefore costs one argument per
colour instead of a second copy of the theme.

### How wide the content runs

The content column has three widths, named rather than numbered: `content` is the
reading column the application has always had, `wide` is roomier, and `full` is
the whole region the content sits in. Names rather than a scale, because a number
would be chosen by eye on every page and the layout would stop being a layout.

Each theme says what each of the three measures, in `--layout-width-content`,
`--layout-width-wide` and `--layout-width-full`. `base.css` says which of them
`--layout-content-width` takes, out of `data-content-width` on `<html>`, and
everything meant to line up with the content column reads that one token -
`.l-container`, and the link list `atrium` aligns against it - so a page has one
content width rather than one per element that remembered to be told.

Those three rules are the one thing in `base.css` that sits outside the cascade
layers. A theme declares its tokens unlayered, and unlayered beats every layer
whatever is in it, so the same rules inside `@layer components` would be
overruled by the theme they are reading from - in that one theme and in no other,
which is the kind of difference nobody goes looking for.

A width offered but not drawn is a silent failure: the control appears, the click
works, the attribute lands on `<html>`, and the page is drawn at whatever the one
before it was. `tests/Template/ContentWidthModesTest` fails when a width this
build offers has no rule taking it to a token of its own, and the two checks
above - every token `base.css` reads is declared by every theme, and the themes
declare the same set as each other - close the rest of the triangle.
`tests/e2e/content-width.spec.ts` measures the three in both themes, in a window
made wide enough that they cannot come out the same.

#### Who chooses, and when a page overrules

Which of the three a page is drawn at is the reader's setting, kept the way the
theme is kept (below). A page may overrule it, and that is the exception rather
than the rule: a report with a column for every day of a month overflows at any
width and is unusable at a narrow one, and a page like that cannot wait for
somebody to remember to switch.

A page says so by calling `overruleContentWidth()` from its render method, which
is what makes the width belong to the page rather than to the class behind it -
one presenter answers at several addresses and they need not be drawn alike.
Every page of the style guide is the same action of one presenter, and
`/_styleguide/foundations/full-width` is the one that insists on a width - the
list of the guide's pages says so, and the class behind it does not know which
page it is drawing until the route tells it.

Nothing is written down when a page overrules. The reader's setting is untouched,
the switch goes on showing it, and the next page is drawn at it again -
`Trilobit\Core\Preference\Preferences` keeps "what this page is drawn at", "what
the person prefers" and "what is worth remembering" apart on purpose, because the
alternative is a report quietly turning into a setting.

### Components

A component is a Latte block in a file of its own under
`src/Core/Presentation/components/`, and a record in
`Trilobit\Core\Presentation\Component\ComponentRegistry`. Its classes name what
it is (`c-card`, `c-card__media`), never what it looks like, and no Tailwind
utility is used inside one - a utility in the markup is a decision about
appearance that a theme cannot overrule. Page templates use utilities freely for
spacing and layout; only the components abstain.

Two tests hold the register and the directory together.
`tests/Template/ComponentRegistryTest` fails when a file has no record or a
record has no file, and `tests/Template/StyleguideShowsEveryComponentTest`
renders every page of the style guide and fails when a registered variant has
no specimen on any of them. So a component nobody has shown does not pass
`composer check`.

The set follows the components section of Bootstrap 5.3's documentation, from
Accordion to Tooltips - the list and the shape of the documentation, not its
CSS, classes or wording. Where the application already had the idea under a
name of its own, the name stays: Bootstrap's alert is `c-notice`, its navbar is
`c-site-header` with `c-nav`. A component also refuses what it does not know:
an unknown variant fails through `Argument` rather than drawing the default,
which would look like a choice somebody made.

#### Interactive ones start from what the browser already does

Every interactive component is built on the element or attribute that already
behaves that way, and script is added only where the platform has no such
behaviour:

| component | built on | script for |
|---|---|---|
| Accordion, Collapse | `<details>` / `<summary>`; an accordion's items share a `name` | nothing |
| Modal, Offcanvas | `<dialog>` opened by invoker commands (`commandfor`) | browsers without invoker commands (`assets/dialog.ts`) |
| Dropdown, Popover, Tooltip | the `popover` attribute, hung from their element by CSS anchor positioning | keyboard of the menu; placing where the browser cannot anchor (`assets/anchor.ts`) |
| Tabs | headed sections, each one visible | turning them into a tab list |
| Scrollspy | a list of links | marking the section in view, with an `IntersectionObserver` |
| Carousel | a `scroll-snap` track that scrolls by hand and by keyboard | the previous and next buttons |
| Toast | a live region | dismissing |
| Navigation | a list of links; an entry with entries under it is its link and a button beside it | opening what is under an entry, folding the navigation behind its Menu button, unfolding the way to the current page (`assets/nav.ts`) |

The browser does the hard part that way - focus, `Escape`, light dismiss, the
top layer - and does it the same on every page, including the parts nobody
tests. Dialogs and popovers live in the top layer, so none of them needs a
`z-index`; the few layers the page itself stacks are the `--layout-z-*` tokens
of a theme.

Some choices behind the table, each with the reason it was made:

- `c-dropdown` is the menu button of the WAI-ARIA Authoring Practices: the
  arrow keys, `Home`, `End` and a first letter move between its items. The
  signed-in person's menu (`c-user-menu`) is not one: a name, an address and a
  switch for preferences are not menu items, and `role="menu"` would tell a
  screen reader they were.
- `c-tooltip` describes its element through `aria-describedby`, and never
  carries the element's name. It opens on hover and on focus, stays while the
  pointer moves onto it and goes on `Escape` (WCAG 1.4.13). It uses
  `popover="manual"`, because `popover="hint"` exists only in Chrome 133 and
  newer.
- Tabs switch as the arrow keys move, rather than on `Enter`, and the chosen
  tab is not written into the address.
- In `c-nav`, an entry with entries under it keeps its own link, and a button
  beside it opens what is under it. One control doing both would lose one of
  them on a touch screen, where nothing hovers. Ledger unfolds the entries in
  place, as deep as they go. Atrium opens them as a block over the page, two
  levels deep. On a narrow window ledger folds the whole navigation behind a
  Menu button and opens it as a column. Without the script it is never folded,
  because nothing could open it again. The entries the current page is under
  carry `aria-current="true"`. Ledger unfolds them as the page arrives, and
  atrium only marks them, because unfolding there would cover the page.
- A carousel never turns by itself. A carousel that moved on its own would need
  a way to stop it (WCAG 2.2.2), and nothing here needs one that moves.
- A toast stays until it is dismissed. A notice that goes after a fixed time is
  gone before some people have read it (WCAG 2.2.1). Nette's flash messages are
  drawn as toasts, in the `flashes` snippet of both layouts, after a redirect
  and after a Naja redraw alike; `info` and `danger` are the types there are.
- An open dialog locks the page's scrolling with `overflow: hidden` on the root
  and nothing more. `scrollbar-gutter: stable` beside it would keep the width of
  a classic scroll bar that is no longer drawn, and take it from every fixed
  panel - a modal 7.5 pixels off centre, measured on Linux, and invisible on a
  Mac, whose scroll bars take no room.

Every behaviour survives Naja redrawing part of a page. Most of them listen on
the document and prepare nothing, so there is nothing a snippet could bring in
unprepared. Those that do prepare an element - the combobox, the tabs, the
scrollspy - register a Naja extension before `naja.initialize()` and draw the
page's own elements only after it. The other order gets past every test that
does not go back: Naja keeps the markup of each snippet as it initialises, and
markup that was already enhanced comes back from `history.back()` as a control
with nothing behind it. The guard against enhancing an element twice is the
library's handle on the element in memory, not a mark in the DOM, because a
mark comes back from the history cache while the handle does not.

#### The combobox

A `<select>` with a long list becomes `c-combobox`, which is
[Tom Select](https://tom-select.js.org/) (Apache-2.0) drawn by the
application's own CSS. The library's stylesheet is not used: the classes the
library lets be named are named `c-combobox__*`, the state classes it hard-codes
are allowed by name for its version
(`tests/Architecture/StylesheetClassesAreNamedByKindTest`), and the whole look
comes from tokens like every other component's. Three libraries were tried
against the real stylesheet and a real Naja. Tom Select was the one that could
be coloured from tokens without `!important`, that kept the focus on the
element with the `combobox` role, and that left a dependent select's value
empty rather than stale.

It still did not do the whole of the accessibility, so what was missing is
written on top of it: `Home`, `End`, `PageUp` and `PageDown`, a live count of
the matches, the `aria-describedby` of `c-field` carried over to the element
that has the focus (without it the hint and the error are lost), and a name that
says the chosen value, as a native select does. It does not open when it is
tabbed onto, because a native select does not either, and it shows every option
(`maxOptions: null`) rather than silently the first fifty. Searching switches on
from ten options.

It is in the shared `app.js`, about 16 kB gzipped on every page. Loading it only
where it is used would be a lazy `import()`, and a chunk loaded that way gets no
`?v=` from `VersionedViteMapper` - after a deployment a browser could run an old
chunk against a new `app.js`. Versioning those chunks comes first, splitting the
bundle after it. A `multiple` select stays native.

#### A list filtered and paged

A long list in the administration is
`Trilobit\Core\Presentation\Listing\Listing`, a Nette control a module
extends once for each list it has. The descendant says which filters there
are, what is listed - a Doctrine `QueryBuilder` - how one row is drawn, and
what the table is called. The list of pages,
`Trilobit\Cms\Presentation\Admin\PageListing`, is the first:

```php
protected function configure(Filters $filters): void
{
    $filters
        ->text('title', 'Title', Comparison::Contains)
        ->choice('status', 'State', ['draft' => 'Draft', 'published' => 'Published'], Comparison::Equals);
}
```

Filtering and paging are two concerns that meet in one query. The filters add
`WHERE` to the builder and the page adds `LIMIT` and `OFFSET`. The count the
pages are numbered by is taken by Doctrine's paginator over the same builder,
so it counts the rows the filters let through and nothing else. The order is
made total by the entity's identifier, added after whatever the list sorts by:
rows that tie could otherwise come back in a different order for each page,
and one would be shown twice while another was never shown.

How a filter compares is written on the filter, never worked out from the
control it is entered with. A line of text may mean equal to, containing or
starting with, and which one is a decision about the column. `LIKE` is escaped
by `!` and says so, so a `%` typed into the field is looked for as it is, in any
SQL mode.

The filters are an allow-list. A name the address carries that is not one of
them never becomes a column. The field each filter narrows is written in the
source and checked against the entity's mapping when the list is drawn, whether
anybody filters by it or not. What was typed is bound as a parameter and never
written into the query. The alias is read from the builder the list is handed,
rather than agreed on by every list.

The state is the address: `?pages-title=ride&pages-page=2` for a list called
`pages`. A filtered list can be sent, bookmarked and gone back to. The filter
is a form in the inline arrangement (`FormFactory::createInline()`), sent by
GET to the list's address without the list's own state. A new filter therefore
starts at the first page, because nothing it sends names another. Kept on the
fifth page, a filter that found five rows would look as if it had found none.
Without a script the form is answered with a redirect to the new address.

What an address asks for that the list cannot use is set aside, and the list
says so above its rows, one sentence each: a filter the list does not have, a
choice it does not offer, several values where one goes, more than a field
takes, a page that is not a number. A page past the last shows the last. None
of these is an error page, which would take the list from somebody who only
followed a link. None of them is dropped without a word either, which would
leave a list that looks filtered and is not.

A list is in one of three states, and `c-listing` draws each differently.
It has rows. It has nothing and nothing filters it ("Nothing has been written
yet."). Or it has something and nothing matches the filters: that one has a
sentence of its own and a link to clear the filters. Drawn alike, a filter that
found nothing would look like a site with no pages. The style guide shows all
three, and the empty result of a filter first among them.

A filter narrows what the list could already read and nothing more. The
business is Doctrine's tenant filter, which scopes the count as it scopes the
rows, and the rights are the presenter's gate. Both stand in front of the list
whatever the address says, and the form is a signal of the same presenter, so
the gate covers it too.

With the script, Naja sends the form and the links and redraws three snippets.
The first is the filter. The second is the sentence saying how much was found,
whose element is the live region: Naja keeps a snippet's element and replaces
what is in it, so the region is in the page before its text changes, which is
when a screen reader announces it. The third is the rows. The filter and the
rows are marked `data-keep-focus` (`assets/listing.ts`): after a redraw the
focus is back on the button that was pressed or the page that was chosen,
rather than at the top of the document. The address Naja puts into the history
after a filter is the list's own (`postGet`), so going back returns to the list
as it was. The presenter makes the list before its template is drawn, because
Naja's answer holds the snippets of controls that already exist.

Something goes into `Listing` only once two lists need it; what one list
needs is an override in that list. Filtering by POST, and a filter saved in the
database that an address only names, are not there. An address has a length
limit, and a filter with many values would reach it.

### The style guide

`/_styleguide` is part of the application, not a separate tool: same base
presenter, same Latte engine, same layout, and it includes the same component
files the homepage does. A catalogue rendering its own HTML would drift away
from the application and nobody would see it happen.

It is split into groups of pages, the way Bootstrap's documentation is, each
at `/_styleguide/<group>/<page>`:

| group | pages |
|---|---|
| Foundations | the colour tokens, the content width, and a page that insists on a width of its own |
| Content | one for every group of native elements - reboot, typography, code, images, tables, figures |
| Forms | one for every group of form controls - controls, checks, fieldsets, states - and one for the arrangements a whole form is laid out in |
| Components | one for every component |

The pages are written down once, in
`Trilobit\Core\Presentation\Styleguide\StyleguidePages`, and everything else is
read from that list: a route per page, the menu down the side of every page,
and `/_styleguide` itself, which is the way into all of them. Content, Forms and
Components are derived from their registers, so a component has a page, a place
in the menu and a tile on the front page the moment it is registered; what is
left to write is the file under
`src/Core/Presentation/Styleguide/pages/` that shows it, and the gates will not
pass without it.

The controls of a form - every kind of input, `select`, `textarea`, checkboxes
and radio buttons, `label`, `fieldset` and `legend`, and their focused, refused
and disabled states - are styled by their own names in `assets/base.css` and
never through whatever is drawn around them, so a control looks the same in
every arrangement of a form (`tests/Architecture/FormControlsLookTheSameWhereverTheyAreTest`).
A required field carries a mark after its label, aria-hidden because a screen
reader already hears required off the control's own attribute, which a
generated field carries on its own and a hand-written one only where the
caller says it is required, with the sentence explaining the mark drawn once
above a form's fields rather than on each of them.
They are catalogued in `Trilobit\Core\Presentation\Form\FormElementRegistry`
the way the elements of running text are in `ContentGroupRegistry`. The two
sentences a browser has no element for - why an answer was refused and what a
field is for - are drawn under the control by `c-field`.

#### A form drawn in an arrangement

A form does not have to be written out control by control.
`Trilobit\Core\Presentation\Form\FormFactory`, a service injected like any
other, makes one already laid out in one of three arrangements, named the way
Bootstrap names them:

| method | arrangement |
|---|---|
| `createInline()` | the fields side by side in a row, wrapping where it runs out; the labels over the controls may be out of sight (`labelsShown: false`) |
| `createVertical()` | every label over its control, the fields one under another |
| `createHorizontal()` | every label beside its control, the labels in one column and the controls in the next |

In every one of them the buttons start under the fields. `create()` is the
framework's own form with the framework's own renderer, for a form drawn by hand
with `n:name`, the way the sign-in page is. Which arrangement a form is in is
decided where it is made, so moving it to another is one word in the presenter
and nothing in the template, which draws it with `{control}`.

Each arrangement is a Latte template of its own
(`src/Core/Presentation/Form/templates/`), and every field in it is `c-field`,
the component a form written out by hand draws its fields with. That is why the
arrangements are templates: the markup of one label and one control is written
once, in one file, for both kinds of form. The framework's `DefaultFormRenderer`
would draw the same field as a table of labels and inputs, unthemed, and a
renderer writing its markup in PHP would be a second copy of `c-field` that
drifts away from the first with nothing failing.

What is not laying out is written once as well, in the renderer the three
arrangements have in common (`ArrangedFormRenderer`). It hands the template
every control joined to the sentences about it through `aria-describedby`,
and marked `aria-invalid` where it was refused. It draws the hidden inputs
after the arrangement and outside it, the way the framework's renderer does, so
that a row or a grid never lays one out. And it refuses to draw a form whose
arrangement left a control out, because a control that is not drawn is not
sent, and nothing on the page would look wrong. A label out of sight is
`u-visually-hidden` on the label of `c-field`: gone from the page for the eye,
and still there to name the control for everybody else.

`tests/Template/FormArrangementsDifferOnlyInTheirWrappingTest` draws one form
with a control of every kind in every arrangement, and reads back what a person
or the server can tell from it - which controls there are under which names,
what each is called, the reasons and the hint and which control each is joined
to, which are required, and where the hidden inputs went - against what the
form holds, so that three arrangements losing the same thing cannot pass by
agreeing with each other. They are laid out by `l-form` in `assets/base.css`, a
layout primitive over `c-field` that never reaches a control, and shown over one
and the same form on the Layout page of the Forms group, where
`tests/e2e/form-layout.spec.ts` measures in both themes that every label is
where its arrangement says and every control is still named.

Every control is a field of its own, in the order of the form, with one
exception, the way Bootstrap has it too: controls laid out beside each other as
one field, under the label of the first - a row. It is written with the
framework's own `nextTo` option, which `DefaultFormRenderer` draws the same
way, so a row is written alike whichever renderer draws the form:

```php
$form->addInteger('bodyLength', 'Length in millimetres')
    ->setOption('nextTo', 'bodyWidth');
$form->addInteger('bodyWidth', 'Width in millimetres');
```

A chain of `nextTo` makes a row of more than two, drawn where its first control
is. A row is not `addGroup()`, which is a `fieldset` with a legend of its own;
the groups `addGroup()` makes are not drawn as groups, and every control of one
is a field in the order of the form.

The renderer hands a row to the template as one
`Trilobit\Core\Presentation\Form\FormRow`, and every arrangement draws it as one
`c-field` with the controls side by side where the control of a field goes
(`l-form__row`): under the label, beside it, or - in `inline`, where every field
is already in a line - as one field among the others, its controls kept
together. Each control in the row is still a field of its own. The label of
every one but the first is `u-visually-hidden`, so it still names its control;
why an answer was refused and what a field is for are drawn under their own
control and joined to it through `aria-describedby`, never gathered under the
whole row, where they would not say which control they are about; and each
control keeps its own `required`. The one label that is seen carries the mark
where any control in the row is required, being the only label the eye has for
it. Where there is no room for one more control at `--layout-field-min`, the
next goes under the one before it rather than past the edge of the form, which
`tests/e2e/form-layout.spec.ts` measures on a wide window and a narrow one.

A row that cannot be drawn as one is refused with a `LogicException` naming the
control: `nextTo` naming something that is not a control of the form, a hidden
input or a button in a row, a control two others are to be next to, and
controls next to one another in a circle - where the framework's renderer would
draw a control twice, or never finish.

It exists only where `trilobit.styleguide` is on - by default in the `dev` and
`staging` modes and not in `prod` (see `TRILOBIT_ENV` below), and
`config/local.neon` overrides either. Off means none of its
routes is registered, so every one of its paths is claimed by nobody and the
answer is 404 rather than 403: a tool that is not there has nothing to admit
to.

Every page carries a switcher for the theme, for the light/dark mode and for
how wide the content runs, so a specimen can be looked at in any of them where
it lives. The one page without it is the page drawn at a width of its own:
beside a page not drawn at the setting, a control showing the setting is a
question nobody needs to be asked.

#### A specimen and its source

A specimen is written once, with the `{specimen}` tag
(`Trilobit\Core\Presentation\Styleguide\SpecimenExtension`). Below the rendered
specimen, two tabs show its source. The first is the HTML the specimen
rendered, taken from the same render. The second is the Latte it was written
in, cut out of the same template by the positions of Latte's own parser. Nobody
writes a second copy of the markup, so what the source tab shows cannot drift
from what the page draws. The HTML is laid out again by `HtmlSource::format`
over PHP's `Dom\HTMLDocument`: blocks on lines of their own, inline elements
kept in their line, and the content of `pre`, `textarea`, `script` and `style`
left untouched. A test compares the DOM of every specimen with the DOM of its
formatted source, so a lost space between two inline elements fails it.

The source is coloured by [Prism](https://prismjs.com/) (MIT), because it is
the one that knows Latte: its `latte` grammar covers tags, `n:` attributes and
the PHP inside them. highlight.js has no Latte grammar. Prism loads only the
grammars the guide uses, and only in the guide's own entry point
(`assets/styleguide.ts`), so no other page pays for it. Its theme is not used;
the colours of its `.token.*` classes are tokens, in both themes and both
modes.

Latte does not recompile a template when only the code of an extension
changes. It watches the template file, not the compiler of a tag. After a change
to `SpecimenNode`, delete `var/tmp/cache/latte`, or the guide goes on rendering
with the old compiler.

### What somebody prefers, and where it is kept

The switches are preferences, and a preference is one entry in
`Trilobit\Core\Preference\PreferenceCatalogue`. Its name decides everything
else: `theme` is drawn as `data-theme` on `<html>` and kept in a cookie called
`trilobit-theme`, `theme-mode` as `data-theme-mode` in `trilobit-theme-mode`,
`content-width` as `data-content-width` in `trilobit-content-width`. Adding a
fourth is that one entry and a rule per answer in `base.css` and in each theme -
not a column and not a migration: the switch (`c-preference-switcher`) reads its
choices out of the catalogue, so it offers the new one without being touched.
`tests/Template/PreferenceSwitcherOffersEveryPreferenceTest` fails when the
catalogue and the switch part company either way round: an answer nobody can pick is a mode
that does not exist, and a control for an answer the catalogue has not got posts
a choice the server refuses while the page goes on looking right.

A choice is kept in two places, and they answer different questions:

| who | where |
|---|---|
| a device | one cookie per preference, `HttpOnly`, written by the server |
| a person | `core_user.preferences`, one JSON column |

The page is always drawn out of the cookies, so the first paint is already
right. A change writes the cookie, and the account too when somebody is signed
in. Signing in lets the profile win over the device - a device may be borrowed -
except for a preference the profile has no opinion about, which it takes over
from the device instead, so a theme picked before registering is not lost by
registering. Signing out changes nothing: a device keeps the look it had.

Only a deliberate choice is ever stored. Somebody who has not touched the
switches has no cookie and no row, and follows `trilobit.theme` in
`config/common.neon` - which is what keeps a remembered choice from silently
disagreeing with what a deployment configured. A stored value naming a theme the
build no longer has is dropped rather than honoured, so removing or renaming a
theme returns the people who chose it to configuration instead of leaving them
on a page whose tokens nothing declares.

One cookie per preference rather than one holding them all, because a single one
would have to be read, changed and written back: two choices made in the same
round trip would both read the old one and the second would drop the first,
invisibly, because the switch has already changed the page in front of the
person. `assets/app.ts` sends the changes one at a time for the same reason,
which is what keeps the account from losing one of a pair the same way.

`tests/e2e/preference.spec.ts` tells the whole of that as one story in a real
browser, and `Trilobit\Tests\Integration\Preference\RememberedPreferencesTest`
holds each rule on its own.

## The administration

`/admin` is Core's own and is in every build. It holds the sign-in page, the
overview, the section belonging to the installation rather than to any business
in it, and a menu made of the way back to where this person's administration
begins and whatever the enabled modules put a section on it.

Make somebody who can sign in. There are two kinds of administrator, one
account may be both, and the command says which it means:

```sh
# administers the installation: no business, no role, no membership
bin/trilobit app:account you@example.com --name 'Your Name'

# administers one business: the account, the role, and the membership joining
# them in the business that answers at that host
bin/trilobit app:account someone@example.com --tenant localhost --name 'Their Name'

# both: administers the installation and owns the business at that host - the
# one person of a simple installation running one shop
bin/trilobit app:account you@example.com --tenant localhost --also-installation --name 'Your Name'
```

They are **different scopes rather than different levels**. An account
administering the installation creates and looks after the businesses, and
that gives it nothing inside any of them; an account administering a business
is its owner and holds the whole of the application - `app:*`, every permission
this build offers and every one a later build adds - in that business and
nowhere else. The owner is the one role the application defines rather than a
business, and the command writes it again on every run, so a row under its code
saying anything else says the whole of the application once more.

**One account may be both, and only when that is said.** Without
`--also-installation` the command refuses to give the installation's
administrator a role in a business and names the switch, and
`Trilobit\Core\Domain\Tenancy\Membership` refuses the same thing through its
constructor and names the one way that takes it -
`Membership::forTheInstallationsAdministrator()`, which takes nobody else. So
no screen and no command makes an account both by accident, and every place
that does it says so by name. Being both changes neither scope: in a business
the account is asked about as a member of it and nowhere else, and whether it
administers the installation is still the flag on the account, never worked out
from belonging to no business. What the switch does not do is make an existing
member of a business the installation's administrator - that is settled when
an account is made.

The business is named by a host rather than by an identifier, because a host is
what a person knows and what `app:tenant` was given. A host nobody has claimed
is an error: a business made by a typo is one somebody would go on
administering.

Whether an account administers the installation is a column on the account, read
from the database on every request by `Trilobit\Core\Security\Landlords` and
deliberately not carried in the session - taking it away has to take effect at
once rather than at the next sign-in. It is not a question for
`Trilobit\Core\Security\Permissions`, which requires a business and raises
without one; that refusal is what it is for, and softening it would remove the
guarantee rather than extend it.

The password is generated and printed once. It is never an argument - an
argument is in the shell history of the machine it was typed on and in that
machine's process list while the command runs - and what is stored is a hash of
it, made by `Nette\Security\Passwords`. Run the command again for an address
that already exists and it replaces the password rather than refusing, which is
what somebody who has lost theirs needs and what a deployment script calling it
every time needs.

Once an account is somebody's own, they choose their own password instead:

```sh
bin/trilobit app:password you@example.com
```

The two commands are a pair, and they differ in exactly one thing: where the
password comes from. `app:account` generates one and prints it once, which is
the shape a script wants. `app:password` only ever takes one that was typed,
which is the shape a person wants: the address is the argument, the password is
hidden while it is entered, and it is asked twice, because hidden input is the
one kind where a typo cannot be seen. There is no `--password` and no second
argument, for the same reason as above. A run with nobody at the keyboard -
`--no-interaction`, cron, standard input redirected from nowhere - is refused
and pointed back at `app:account` rather than made to work; an address nobody
has is an error and never a new account, because making one is `app:account`'s
job. A password has to be at least twelve characters and must not be the address
itself, and there is deliberately no rule about digits or capitals: length is
what costs an attacker, while a composition rule pushes people towards the few
shapes such rules produce. There is no way to name a business, because an
address is unique across the installation, so naming one would narrow nothing.

Two decisions are worth stating; who may open what is the third and has a
section of its own below.

**A visitor who is not signed in is redirected, never refused.** They have done
nothing wrong, and 403 on a page that exists tells somebody who is guessing that
it does. `tests/Integration/Admin/AdministrationTest` asserts the status code as
well as the destination, because a 500 carrying a `Location` header would
satisfy "goes to the sign-in page" and nothing else about it.

**`/admin` resolves to the administration this person has; every other address
refuses as usual.** It is the one address of the administration anybody knows,
so somebody who administers the installation typing it used to be told the page
was not theirs to open - on an installation that was working perfectly, by the
account it had been set up with. What answers it is the same
`Trilobit\Core\Presentation\Admin\Landing` the sign-in page and the mark in the
banner ask, so there is one decision about where the administration begins
rather than three. A page says it is that address by overriding
`isWhereTheAdministrationBegins()`, and the default is no: a page added
tomorrow refuses whoever may not open it without its author having to know the
method exists. That is the whole of the line, and it is deliberately narrow -
if trying a page you may not open quietly moved you somewhere else, nobody
would ever learn they lacked a right, and a gate that never says no is
indistinguishable from no gate.

**The menu is the way back, and then what the modules contributed.** Its first
entry leads where that person's administration begins - the same address the
mark in the banner uses and the same answer behind both, because a way back
nobody finds is not a way back, and it was the mark alone that nobody found.
It is filtered like every other entry rather than trusted: where somebody
belongs is not the same claim as what they may open. Today the two agree for
anybody who reaches a page of the administration, because any right in a
section opens the administration it is a section of -
`app.administration.content:view` and nothing else opens that section and the
overview, and nothing more - but where they ever come apart, the person is
drawn no way back and their bar begins with the section they may open. Nothing
the bar offers answers 403.
The entries after it are the sections: a module contributes one when it has an
administration page to contribute one for, and Core contributes the way into
the section belonging to the installation by tagging a service,
`Trilobit\Core\Admin\Menu\InstallationMenu`, exactly the way a module
contributes one. `Cms` contributes two entries and both lead into its own
administration; `Crm` and `Shop` contribute none, because they have nothing to
administer yet - they used to contribute one apiece pointing at their own
public page, which was a way out of the administration drawn inside it.
`tests/Combination/AllModuleCombinationsTest` holds that for all eight builds
the application can be shipped as, and it holds it twice because there are two
questions: what the register holds, which is Core and every enabled module that
has an administration, and what a page actually draws for somebody who does not
administer the installation, which is the way back and those modules - Core's
section entry leads where such a person is refused, so the filter takes it out
before they see it.

The sign-in form carries no CSRF token of its own. nette/forms 3.3 deprecates
its token control as redundant beside the check the framework now makes on every
signal - the request has to come from this site, read off the browser's
`Sec-Fetch-Site` header - and a second mechanism beside the first is one more to
keep in step. `tests/e2e/administration.spec.ts` signs in through a real browser,
which is the only place that check can be seen working.

### The people of a business

`/admin/people` lists everybody who belongs to the business the request is in -
every account holding a role there - filtered by name and address and paged by
the same `Listing` control as the list of pages. The page about one person shows
what they hold here; from it a role is taken away, another is given, and an
invitation is sent again.

**Adding somebody** asks for an address, a name and a role. An address nobody
has gets an account with no password, and the person is sent a link to set one;
an address that has an account already - in another business - is given the
role and nothing else, and the page says the account existed. That tells
whoever added them the address belongs to somebody, which is accepted. The
installation's administrator is not added this way: giving that account a role
in a business is `app:account --also-installation`.

**The link** is `/_password/<token>`. It opens once, for seven days, and only
while it is the newest one sent to that account; what is kept is a SHA-256 of
the token and never the token (`Trilobit\Core\Security\PasswordLinks`), and
spending it is one statement only one request can win. Every link that does not
open - never given, used, replaced, past its week - is the same page, with
status 404 and one sentence, so trying links teaches nothing about them. The
password follows `app:password`'s rule, and the page sends
`Referrer-Policy: no-referrer`, because its address carries the token. Until
the password is set the account cannot be signed in to, and is refused in the
words a wrong password is.

**Mail that did not go is said.** The person is added either way; the page they
are then shown says, as a refusal, that the invitation did not go, and offers
to send it again - a new link, which stops the old one opening. Why it failed
goes to the log. How mail leaves is the environment's to say; see
`TRILOBIT_MAIL_*` under Installation.

**Every rule is in one service**, `Trilobit\Core\Security\People`, which every
page, form and signal goes through and which trusts none of them to have asked
first:

- each act asks for its own privilege on `app.administration.account`: `view`
  to see the people, `add` to add somebody or send the invitation again, `edit`
  to give a role, `delete` to take one away;
- nobody gives a role that lets its holder do anything they may not do
  themselves, worked out the way the access list is - doors and wholes
  included - and nobody takes away a role they could not have given, so a role
  that may manage people can neither give the owner's nor remove it;
- nobody changes their own membership;
- a business keeps an owner. No single request can remove the last one - only
  an owner can take an owner's role away, and not their own - but two owners
  removing each other at the same moment could, so the owners are read with a
  locking read inside the transaction that removes: the second waits for the
  first, and then sees the one owner it was about to remove.

Taking a role away deletes the membership; the account stays, and nothing
records yet who removed whom. A page offers only what the service would allow,
and says why where it offers nothing - but a form posted without a button, with
a role it never offered, for a role it drew no button for, or to another page,
ends where the service says, as a sentence on the screen.

### Finance

`/admin/finance` is a business's money matters: a signpost drawn from the
section's entries on the bar, which today are one - the rates of tax at
`/admin/finance/tax-rates`.

**Each business keeps its own rates of tax** (`Trilobit\Core\Domain\Finance\TaxRate`,
table `core_tax_rate`), listed by the same `Listing` control as the people and
filtered by name, country and kind. A rate has a name, the rate itself in basis
points (`VatRate`: 2100 is 21 %, any rate with up to two decimal places), and
optionally the country it is a rate of - two capital letters, `CZ`, meant as
ISO 3166-1 alpha-2 and not checked against its list - and its kind: standard,
reduced, super-reduced, parking or zero. A rate is added on its own page and
changed there; nothing points at a rate yet - the shop's products do not choose
one of these, and still carry a rate of their own.

**One rate is the default** - the one a new price will start with. The first
rate a business adds becomes it, another is made it from that rate's page, and
the default cannot be archived, so a business that has rates has exactly one.
That there is never a second, and that the default is never archived, is the
database's to hold, not only the service's: `default_key` is a virtual column
holding the business on the default row and nothing on any other, with a
unique index over it (see "A unique index over a column that may be empty"),
and `is_default` carries a `CHECK` that the default has no `archived_at`. Both
are generated from the mapping. So two people who read the same rates and
write against each other - one making a rate the default while the other
archives it - cannot both win: the database refuses the second write, nothing
of it is kept, and the page answers with a redirect and a sentence saying
somebody else changed the rates meanwhile.

**A rate is archived rather than deleted.** It is offered for nothing new and
kept as it was, so it cannot be changed or made the default until it is
restored. **Changing the rate itself is written to the audit trail**
(`core_audit_entry`) as `rate_changed`, in the same transaction as the change,
so the two are kept together or not at all - it is the change that will alter
what everything priced at the rate costs with tax once something is. The trail
records which rate and when, not the old and new number or who changed it. A
new name is not written there.

**Every rule is in one service**, `Trilobit\Core\Finance\TaxRates`, which every
page and form goes through and which asks for its own right at each act, on
`app.administration.finance.tax_rate`: `view` to see the rates, `add` to add
one, `edit` to change one or make it the default, `delete` to archive or
restore one. A rate's own page opens for `view`, and draws each act for the
right it asks, so `view` and `delete` alone archive and restore from there and
are shown no form that changes the rate. The rates are no bundle - `tax_rate:*` is not honoured - because
changing one changes prices; the section above them, `app.administration.finance`,
is one, so the whole of the section reaches them, as the whole administration
does. Any right on the rates opens the section's signpost, and somebody holding
none is refused both pages and shown no way into them on the bar.

#### Templates of rates of tax

A business does not have to type its country's rates: `/admin/finance/tax-rates/templates`
offers the rates of a country as a template, and `/admin/finance/tax-rates/templates/cz`
the Czech ones, with the day they were last checked and where. The chosen rates
become rates of the business (`TaxRates::adopt()`), named by the template's
label and carrying its country, kind and percent; from then on each is a rate
like any other, changed or archived on its own page, and a template changed
later does not change it. Taking rates is adding them and asks `add`.

A template is data of the application, not of a business: one NEON file per
country in `src/Core/Finance/templates/`, beside
`Trilobit\Core\Finance\TaxRateTemplates`, which reads them - templates are
shipped for AT, CZ, DE, HU, PL and SK.

```neon
country: CZ               # the two capital letters the file is named after: cz.neon
verifiedAt: 2026-11-27    # the day the rates were last checked against the sources
sources:                  # where they can be checked, each an https address
	- https://www.zakonyprolidi.cz/cs/2004-235
rates:                    # each by a key of its own: small letters and digits, a hyphen between words
	standard: {kind: standard, percent: 21, label: Standard rate}
	reduced: {kind: reduced, percent: 12, label: Reduced rate}
```

`kind` is one of the kinds above, `percent` any rate `VatRate` takes - `4.9`
is 490 basis points - and `label` what the rate is called once taken; a label
holding parentheses is written in quotes, or NEON reads it as something else.
A file that says anything wrongly is refused whole when it is read, and the
tests read every shipped file the same way.

**A rate of a template is taken once per business.** It is kept under its
template key - the country in small letters and the rate's key,
`cz.standard` - which says which rate of the country it is and never its
percent, so it stays when the law changes the number. The page offers only the
rates the business has not taken, archived ones counted as taken - an archived
one is listed with the advice to restore it from its page. What the form sends
is what the service is asked, as sent: a batch holding a rate taken already or
a rate of another country is refused whole, with a sentence saying which. A key is
unique within a business in the database (`uniq_tax_rate_template`), so two
people taking the same rate at once cannot both: the second is refused with a
sentence, and nothing of it is kept. Taken rates follow the rule of every
other: the first rate of a business becomes its default, and a business that
has one keeps it. On a working copy, `app:seed` takes the Czech standard and
reduced rates from the Czech template, so the zero rate is what it still
offers.

## Who may do what

Every page of the administration is behind a declaration saying who may open
it, and the base class every one of them extends enforces that before the page
runs. The parts below are each a decision, and most of them are a decision
about where a mistake would be able to hide.

### A question cannot be asked without a business

`Trilobit\Core\Security\Permissions` is handed `Trilobit\Core\Tenancy\Tenancy`
and asks it whose request this is. There is no argument for a business and no
optional one, and `Tenancy` has no default and no "no business" mode, so a
question asked before one is settled raises
`Trilobit\Core\Tenancy\TenancyRefused` rather than answering.

An access list is a triple - role, resource, privilege - and a business is not
in it, which makes it exactly the sort of thing that gets passed in from
outside and then forgotten in one place; and the place it is forgotten answers
"yes" with somebody else's rights, while looking like every other answer. A
decision that cannot be taken cannot be taken wrongly, and that is worth more
than taking it correctly everywhere, because "everywhere" includes the places
that do not exist yet. `Trilobit\Core\Security\Authorizator` says the same
sentence on the framework's side of the question and must not be softened
either. Administering the installation is the deliberate exception rather than
a loophole in this: it is a question with no business in it at all, so it is
asked of `Trilobit\Core\Security\Landlords` and never of these two - see "The
administration" above.

### A role is the application's or one business's

A role of the application belongs to no business and may be held in any of
them; the owner's is one. A role a business composes for itself
(`Role::ofBusiness()`) belongs to that business, may be held there alone, and
is read nowhere else - so two businesses may each have an `editor` and each mean
something else by it. Its code is unique within the business, and the
application's codes are unique among themselves.

Three things keep one business's role out of another:

- a membership naming a role of another business cannot be made; both ways of
  making one refuse it,
- a membership row written past that refusal grants nothing, because reading a
  role in a business reads the application's and its own, and the join from the
  membership finds nothing else,
- a role is looked up by its code only among the application's roles
  (`Accounts::applicationRole()`), so the command that makes an owner can never
  be handed a business's role under the same code.

A business cannot compose a role under a code the application defines, in any
case. The whole of the application is honoured on the owner's code alone, so a
business's `owner` would be an owner nobody made; and inside one business a code
names one role, so the application's role and the business's under the same
code would quietly become one of the two. The refusal is in the object, so it
holds for the rows the application itself defines; a code somebody wrote into
the application's rows by hand is not known to it.
`tests/Integration/Security/PermissionsInATenantTest` asks the same question
from both businesses' side.

### The framework's own question is the only one

`$this->getUser()->isAllowed(Resource::Content, Privilege::Edit)` works, and it
is stock `Nette\Security\User`: the loop over the roles on the identity is the
framework's, and what answers about each of them is
`Trilobit\Core\Security\Authorizator`, registered as Nette's own authorizator.
There is no second way of asking beside it, because an application with two of
them has one that somebody has to be told about - and being told is exactly
what a gate cannot depend on.

Both halves of the question are enums, `Trilobit\Core\Security\Resource` and
`Trilobit\Core\Security\Privilege`, and that is the only reason a misspelt
privilege is ever noticed. `Nette\Security\Permission` checks a role and checks
a resource, and both raise on a name it was not given; it does not check a
privilege at all - there is no `checkPrivilege()` in the class. So a typo in a
privilege writes a rule nobody ever asks about, or asks a question no rule ever
answers, and either way the answer is a quiet "no" that reads exactly like
somebody having decided it. Which pairs mean anything is said in
`src/Core/Security/permissions.neon`: which privileges make sense on each
resource, and whether the whole of it may be granted.

The resources form a tree, and the tree is in their names: a resource is the
path to it, and it falls under its name up to the last dot. Core has seven -
`app`, the application inside one business and what everything falls under;
`app.administration` and its three sections, `app.administration.account`,
`app.administration.content` and `app.administration.finance`, with
`app.administration.finance.tax_rate` under the last; and `app.redirection`, which is a decision on a
public page rather than a section, so it is under the application and not under
the administration. Nothing but the name says what a resource falls under, and
every resource a name passes through has to exist, or the build does not
start. Moving a resource is therefore renaming it, and renaming it is a
migration of the pieces stored on every role - on purpose, so that it cannot
happen without anybody looking at the roles.

A module brings resources of its own, because Core may not name a module and so
cannot hold them. They are an enum in the module implementing
`Trilobit\Core\Security\ResourceName`, described in a `permissions.neon` of the
module's own, and handed over by a service implementing
`Trilobit\Core\Security\ResourceProvider` tagged
`CoreExtension::TAG_RESOURCE_PROVIDER`. `Shop` brings three:
`app.administration.shop`, its section, with `app.administration.shop.catalogue`
and `app.administration.shop.price` under it - the price a sibling of the
catalogue rather than a part of it, so that somebody may write about a product
without changing what it costs. They fall under Core's administration by their
names, and are asked about the way Core's are:
`#[Needs(ShopResource::Catalogue, Privilege::Edit)]`. What a build has is
`PermissionStructure::resources()`, Core's and those of the modules it is made
of, and that list is what registration walks. A module's file describes its
own resources, all of them, and nobody else's; two resources under one name
are refused. A build without the module has none of its resources: a role
naming one keeps the piece in its row, the rest of the role still holds, and
the piece holds again the day the module is switched back on - while a question
about it in that build raises rather than answering no.
`tests/Architecture/EveryResourceEnumIsContributedTest` fails on an enum of
resources in `src/` that no build brings, because the rule below reads the
questions by their enums and would otherwise pass over that enum's questions
without a word.

The tree means two things. Upwards it is a door: any right on a resource lets
its holder view everything above it, so somebody who may edit content may open
the administration, and the application it is part of. Downwards nothing is
inherited - a pair means that pair, so opening the administration is not
reading its content. The whole of a resource is written
`app.administration.content:*` and is every privilege of it and of everything
under it, including privileges added later; granted, it is honoured only on a
resource marked `bundle: true` and dropped elsewhere, because a right that
grows by itself has to be one somebody decided should.
The whole of the application, `app:*`, is honoured on one role only: the owner
of the business, whose code is `Trilobit\Core\Domain\User\Role::OWNER`. On any
other role it is dropped as the list is composed, the way an outdated piece is,
so no screen, import or hand-edited row can make a second owner.
Taking a right away wins over everything, the doors included, and the whole of
any resource may be taken away. All of it is worked out in
`Trilobit\Core\Security\AccessComposition` as sets, so the order pieces are
written in cannot change an answer, and Nette is handed plain allows and
nothing else.

Anything that is not one of the two enums is a
`LogicException` and never a quiet `false`, and a role name the access list does
not know is `false` and never an exception - Nette hands over `guest` and
`authenticated` for a visitor, and passing those through would turn every page
into an error.

### Rights are read fresh, and the session carries none of them

`Trilobit\Core\Security\Authenticator` implements
`Nette\Security\IdentityHandler`, which is the framework's own hook for this and
says so in its own docblock. `sleepIdentity()` takes the roles off before the
identity is written into the session, and `wakeupIdentity()` reads the whole set
again at the start of every request, for the business that request belongs to.
So a right taken away is gone on the next click rather than at the next sign-in.

The whole set and never a difference: a right that was withdrawn and a right
that was never granted are the same absence, so anything merging changes into a
set already in hand would have to tell them apart, and cannot - which is how a
withdrawn right survives. And if the reload ever stopped running, what is found
in the session is nothing at all, so the way this breaks is by refusing rather
than by allowing. `tests/Integration/Security/AskingThroughNetteTest` takes a
right away in one request and asks about it in the next, with nobody signing in
in between, because that is the only way the claim can be made: a set copied in
at sign-in works perfectly and goes on working after the right behind it is
gone, with nothing to look at that says so.

The account is read with it, and an account that has been switched off - or no
longer exists - is signed out on its next request, in a business or outside
every one. Refusing the password alone would leave the browser the person is
already in exactly as it was, still holding every role they had, because a
membership says nothing about whether the account behind it may still sign in.
Switching an account off is how one is taken away, rather than deleting it, so
that what the person did stays attributable; switching it back on lets them in
again with the password they had. The same suite switches an account off in one
request and finds it signed out in the next, and keeps a control beside it: an
account nobody switched off stays signed in across requests.

### A page declares what it needs

`#[Needs(Resource::Content, Privilege::Edit)]` above a presenter is the floor
for everything that presenter does, and the same attribute above one action
narrows that action alone. They are read together rather than one instead of the
other, so an action open to more people than the presenter around it is not
expressible.

The declaration above the class is not a convenience. Nette calls
`checkRequirements()` for the class before anything else, and again for each
`action*()`, `render*()` and `handle*()` it goes on to call - and a submitted
form is a signal received by the form, which arrives through `processSignal()`
and calls none of those. A presenter whose declarations all sit on `render*()`
methods therefore has its forms guarded by nothing, because `render*()` runs
after the form has already been handled.

### A form asks through the actions it belongs to

A form cannot carry a gate of its own, for the reason above: nothing is asked
of it, of its factory or of its handler when it is submitted. What stands in
front of it is the gate on the class and the gate on the action the request
names, and the request names whichever action its sender chose. A form drawn on
the `edit` page but able to exist on the list is therefore answered behind the
list's gate. That was measured: an account that could only read the pages
wrote a published one by posting the page form to the list.

So every component factory and every signal of an administration page says
which actions it belongs to, with the framework's own attribute:

```php
#[Needs(Resource::Content, Privilege::View)]
final class PagePresenter extends AdminPresenter
{
    #[Needs(Resource::Content, Privilege::Add)]
    public function actionAdd(): void { /* ... */ }

    #[Needs(Resource::Content, Privilege::Edit)]
    public function actionEdit(int $id): void { /* ... */ }

    #[Requires(actions: ['add', 'edit'])]
    protected function createComponentPage(): Form { /* ... */ }
}
```

Nette refuses to make the component on any other action (404), so posted
anywhere else the form is not there to be submitted. On `add` and `edit` it
exists only after the gate above that action has admitted the person, which
makes that gate the form's gate. The same attribute above a signal of the
presenter itself (`handle*()`) does the same for the signal.

It is not a rule to remember. `AdminPresenter` raises a `LogicException` when a
factory or a `handle*()` of the presenter names no action, and it raises when a
signal is addressed to a component that did not come from a factory at all - a
form added in `startup()`, say - because nothing says where such a component
belongs. A form inside another component, such as the forms of a `Multiplier`,
belongs where the component the factory made belongs.
`tests/Architecture/EveryAdministrationComponentSaysWhereItBelongsTest` asks
the same of the whole build and lists every component and signal the
administration has. `tests/Integration/Admin/ComponentsBelongToTheirActionsTest`
posts to pages built to be posted to, including those shapes.

**What it does not decide is what the form does once it is there.** A form
that does more than its page admits somebody to - the delete button on the form
of an editor, or a press that rearranges the navigation on a page a reader may
open - still asks in the handler that does it (`isAllowed()`, refused with
403). Where a form belongs is a question about the request. Whether this person
may press this button is a question about the act, and only the handler knows
which button was pressed.

Being open is a declaration too, and it carries its reason:
`#[OpenToEverybody(because: '...')]` is how the sign-in page - the one page
that has to answer a stranger - says so about itself. It is the same shape
`#[Shared(because: '...')]` has for an entity that belongs to no business, and
for the same reason. The alternative was a list of exceptions kept somewhere
else, which is a second place to keep in step with the first and is not
greppable from the page it is about.

A view with nothing said about it raises where it would have been drawn, and
the sentence it raises with says what to write. It is loud rather than a
refusal because it is a mistake in the source and not a visitor doing something
they may not. What must never happen is the third possibility: a page nobody
declared anything about quietly opening.

### Two scopes, two sections

The two kinds of administrator are different scopes rather than different
levels, so they get two addresses and two pages: `/admin` for somebody who
administers a business, and `/admin/installation` - written in
`src/Core/Presentation/Installation/` - for somebody who administers the
installation. An account that is both - see "The administration" above - is
admitted to both and offered both in the bar, and begins in the business:
`/admin`, signing in and the mark in the banner take it to the overview,
because that is where the everyday work is, and the installation is one entry
away. Which of them a person lands on is decided once, in
`Trilobit\Core\Presentation\Admin\Landing`, and it is a redirect they can see in
the address bar.

The rejected shape was one section that showed different things according to
who was looking. Both of these pages exist for everybody and say the same thing
to whoever opens them; a single page drawing one thing for one reader and
another for another is a difference nobody can point at, and there would be
nowhere to stand to ask whether it was right. Being both does not make a third,
mixed section either: it is the same two, each saying to that account what it
says to everybody else - `tests/Integration/Admin/AdministrationTest` compares
what each draws for somebody in both with what it draws for somebody in one.

The installation's section asks no permission question of any kind and may not.
The access list has no meaning outside a business, so such a question would not
raise there - it would quietly answer no.
`tests/Architecture/NoPermissionQuestionInTheInstallationSectionTest` reads that
directory for the two enums and holds it down.

### A refusal is a page

Somebody who is signed in and may not open a page is handed to
`Trilobit\Core\Presentation\Error\RefusalPresenter` rather than meeting a thrown
exception. Raising was the older answer, and what was wrong with it is what a
visitor met: `catchExceptions: false` in `config/common.neon` leaves the
framework with no error presenter while debug mode is on, so it rethrows and
the refusal arrives as a stack trace. Forwarding makes the answer the same
however that setting stands, because nothing is thrown for it to decide about;
the status is 403 and the address in the bar is still the one that was asked
for. There is deliberately no route to it - it is somewhere the application
sends somebody, never somewhere they ask for.

It is drawn in the public chrome and not the administration's. A page telling
somebody they may not be in the administration, which was itself a page of the
administration, would be behind the gate that produced the refusal - refused in
turn, forwarded again, and around. It offers the two ways out that exist and
neither leads back into what has just refused them: ending the session, at the
application's own address for that rather than one under `/admin`, and the
public site. That is not decoration. An account refused everywhere used to have
no way out at all, because the only way of signing out was drawn in the
administration's own banner, on pages it could not reach.

### The menu does not draw what the person cannot open

`Trilobit\Core\Admin\Menu\ReachableMenu` reads what each entry's page says about
who may open it and drops the ones that would refuse the person reading. It is
the framework's own habit - `Nette\Application\LinkGenerator` asks
`AccessPolicy::isLinkable()` before it will make a link - and this
application's, in `Trilobit\Core\Presentation\Link\Destinations`. Without it the
administrator of a business is offered the way into the installation and the
administrator of the installation the way into every business, and both find
out by being refused. It is one class rather than a filter in each drawing,
because the bar and a section's signpost are one set of rows drawn twice: a
signpost holding one entry the bar does not would look exactly like a signpost.

An entry is dropped by a gate that refuses it and never by there being no gate.
Two very different things carry none - an entry pointing at a page of the
public site, which anybody may open, and an administration page whose author
declared nothing, which is a mistake. Hiding the first would be this class
answering a question nobody asked it; hiding the second would bury a mistake
that is otherwise loud in two places. So the safe direction is to leave it: a
wrong entry that is visible gets fixed, and a wrong entry that is hidden does
not.

### What holds it true

Two rules run over the sources, at build time, for code that has not been
written yet.

`tests/Architecture/EveryPermissionQuestionIsPredefinedTest` asks that every
pair the code asks about is a pair the structure offers. It finds the questions
by the two enums and not by a method name or a receiver, which is why a
declaration written above a page falls under it without the rule being changed,
and why renaming the method that asks does not answer it - a rule anchored on a
name is a rule somebody gets past by renaming. The other direction is
deliberately left open: a pair may be offered before anything asks about it,
because the pieces are a vocabulary and a vocabulary may hold a word before the
first sentence uses it.

`tests/Architecture/EveryAdministrationViewIsGatedTest` asks that of every view,
not of every class. A presenter draws a list, a form and whatever else, and a
rule about classes would pass a presenter whose class says something and whose
second action says nothing - which is the mistake that actually happens. It
separately requires the declaration on the class, for the reason above about
forms. Both rules are run over fixtures as well as over `src/`, because a rule
that reports nothing over an empty subject reports nothing over a wrong one just
as happily.

### What is not there yet

Nobody composes a role in the administration yet: a business's own role exists
in the model and nothing makes one but the tests and the seed of a working copy
(`bin/trilobit app:seed`, see "Seeding a working copy"). `bin/trilobit app:account
--tenant` makes the owner's role - the application's - which holds the whole of
the application rather than a list of pairs - a list would go on saying what the application
used to offer, and the account holding it would quietly stop being able to
reach whatever was added afterwards. The two rules that belong beside it -
nobody hands out more than they hold, and the last owner of a business cannot
be removed - hold where memberships are changed, in
`Trilobit\Core\Security\People` (see "The people of a business"); a screen
composing roles will have to hold whoever edits one to the first the same way.

There is no way to write down a permission being taken away. A role carries the
pieces it was assembled from and nothing else, so somebody holding two roles is
allowed whatever either of them allows, and there is no precedence between two
roles to decide.

## Pictures

A picture a business uploads is Core's, because one picture can be shown by a
product and a page at once and neither module may know the other. A module
holds a `Trilobit\Core\Domain\Media\MediaFile` and asks
`Trilobit\Core\Media\MediaLibrary` for the addresses to draw it with -
`url($file, Variant::Card)`, or `srcset($file, $basePath)` for all of them.

Only JPEG, PNG and WebP are taken, and which of them a file is, is read from
its content, never from its name or from the type the browser sent. SVG is
refused, because it can carry script. The file is stored under a random name
with the extension of the type it really is.

Two copies are kept:

| where | what | served |
|---|---|---|
| `var/media/ab/<name>.jpg` | the original, byte for byte | never - a phone writes where a photo was taken into it |
| `www/media/ab/<name>-thumb.jpg`, `-card`, `-large` | 240, 800 and 1600 px on the longest side | yes |

The variants are made when the file is uploaded, by decoding the original and
encoding it again, which leaves its EXIF behind - position included. A photo
taken on its side is turned the right way up first. Nothing is enlarged: a
picture smaller than a variant has that variant at its own size.

What is refused is refused before anything is written, and before the picture
is decoded: more than 20 MiB, or more than 4096 × 4096 pixels by what its
header says - the second one is what stops a small file that decodes into
gigabytes. An upload is the files and the row together or neither: a variant
that cannot be written, or a row the database refuses, takes back everything
written before it, and the error says which.

`bin/trilobit app:media-variants` makes every variant again from the
originals - after the sizes change, or when `www/media` was lost. A picture it
cannot make is named, the others are made anyway, and the run fails.

`www/media/.htaccess` stops Apache from running or serving a script in that
directory. The library never writes one there; the rule is for the day
something else does. Another server needs the same rule in its own
configuration, and PHP's built-in server - the one the local stack runs - does
not read `.htaccess` at all.

### What a form can send

A picture reaches the library through PHP, which has two limits of its own and
sets both below the library's 20 MiB as it comes: `upload_max_filesize` (2M) for
one file, and `post_max_size` (8M) for the whole request. A server of this
application sets them to take what the library takes, with room in the request
for the fields beside the file:

```ini
upload_max_filesize = 20M
post_max_size = 24M
```

The browser suite's server is started with those two, and the lines under
"Installation" start a local one with them. The form states the largest file
it takes - the smallest of the three limits, read from the server serving it
(`Trilobit\Core\Media\UploadLimit`) - and says which limit turned a file away:

| the file | what PHP does | what the page says |
|---|---|---|
| over `upload_max_filesize` | hands it over with an error in it | beside the field: larger than the server takes, and how large a file may be |
| over `post_max_size` | throws the whole request away before the application runs - no fields, no file, no sign that a form was sent | at the top of the page, with status 413: nothing arrived and nothing was saved |
| over 20 MiB, where PHP takes more | hands it over | beside the field, the library's own refusal |

The second row is the one that fails silently when nothing looks for it: the
page is simply drawn again, as if nobody had pressed anything. PHP also reports
it as a warning before the application starts, and with `display_errors` on
that warning is printed into the page ahead of it - after which no header can
be sent, so the page cannot say anything about it either. A development server
therefore keeps PHP's own errors out of the page and in its output with
`display_errors=0` and `log_errors=1`. Measured on PHP's built-in server:
`display_errors=stderr` still prints the warning into the page. The
application's own errors are Tracy's either way.

## The database

Every table carries the name of the module that owns it: `core_user`,
`shop_product`, `cms_page`. That reads like a convention and it is the mechanism
the whole idea of a switchable module rests on.

A build without a module never loads that module's mapping, so nothing in it
knows those tables should exist - while the customer's database still has them,
full of records. Left alone, a schema comparator reads that as "tables with
nothing in the model to justify them" and writes a migration that drops them.
The only thing that can tell it otherwise is the name, so a build is given a
filter over the tables it may see, assembled from the modules it is made of.
`tests/Integration/Doctrine/DisabledModuleSchemaTest` states the claim and then
takes the filter off the same connection to show the drop appearing without it.

Each module registers its own mapping and its own migrations directory from its
own configuration file, so a build without the module has neither. Migrations
are recorded by full class name in a shared table, which is what lets a module
be switched back on and be brought up to date on its own.

Pending migrations run in the order they were written, not in the order their
class names sort in. A name here carries the module's namespace, so the
alphabet would otherwise decide which module goes first - and an installation
starting from an empty schema would try to create a module's table with a
foreign key into one of Core's that does not exist yet. See
`Trilobit\Core\Doctrine\ChronologicalComparator`.

### A unique index over a column that may be empty

MariaDB does not hold one NULL to be equal to another, so an index unique over
a nullable column lets every row with NULL in it in twice, without a word. It
bites wherever "none" is one of the values being kept apart: a role's code is
unique within its business, and the application's roles have no business, so
an index over the business and the code would let the application's `owner` in
twice. The code is unique together with `tenant_key` instead - a virtual column
the database works out as the business, or 0 where there is none - so the
database holds every writer to it, including one that goes past the entity.
It is mapped with a `columnDefinition`, which the schema comparison generates
and then does not report as a difference. See `Trilobit\Core\Domain\User\Role`
and `tests/Integration/Doctrine/RoleCodesTest`.

An `ALTER TABLE` over an InnoDB table says how it is to run -
`ALGORITHM=INPLACE, LOCK=NONE` - so that the server cannot quietly choose a way
that locks the table under a running application. Where the server refuses
that, the refusal is the information: `Version20260913063908` says which two
statements it refused and why they run as `ALGORITHM=COPY, LOCK=NONE`, the
online copy, instead.

### Generating a migration

Schema is generated, never written:

```sh
bin/trilobit migrations:diff --namespace='Trilobit\Shop\Migrations'
bin/trilobit migrations:migrate
```

The generator refuses to run in two situations, both of them things Doctrine
cannot know about on its own.

It refuses when any module is switched off, because the mapping of that module
is not loaded and a change to its entities would simply be absent from the
comparison - the migration would look finished, and what was missing would have
left no trace. Switch everything on, generate, switch back.

And it requires `--namespace`, and takes it as more than a destination:
Doctrine's own `--namespace` decides which directory the file is written to and
nothing else, so a migration asked for in one module's namespace would be
written with every table in the mapping in it - including tables belonging to
modules that could later be switched off. The namespace picks the comparison
too, through the table prefix the module owns: it has to be the namespace of a
module in the build followed by `Migrations`, or `Trilobit\Core\Migrations`
for Core, written exactly as the module writes it - Doctrine finds the
directory by the namespace as given.

What comes out is committed as it came out. A description and a docblock are
added by hand; the statements, their order and the class name are not touched.
A migration is worth trusting because it is provably what Doctrine derived from
the mapping, and a hand-written one loses that even when the SQL is identical.

One thing to expect: `bin/trilobit orm:validate-schema` reports the migrations
bookkeeping table (`core_migration`) as a difference, because the object mapper
knows nothing about it. `migrations:diff` excludes it and is the tool of record.

## Requirements

- PHP 8.4 or newer. Both 8.4 and 8.5 run in CI.
- The PHP extensions `pdo_mysql`, `gd` and `exif`. `gd` has to be built with
  JPEG and WebP support (PNG it always has): it makes the variants of an
  uploaded picture. `exif` reads which way up a phone photo was taken.
- Composer.
- MariaDB 11 LTS. It is the only tested target: the generated DDL differs
  between dialects, so "MySQL or MariaDB" would mean neither of them verified.
  `compose.yaml` starts the right one.
- Node, to change the front end - not to run it. `www/build` is committed, so a
  clone serves styled pages with no Node anywhere. `composer check` never needs
  it either: the suites render pages against a fixture manifest rather than
  against a real `www/build`, and `tests/Combination/NoRealBuildRequiredTest`
  moves a real one out of the way to prove it.

## Installation

```sh
git clone https://github.com/Rashengka/trilobit.git
cd trilobit
composer install
cp .env.example .env
docker compose up -d
bin/trilobit migrations:migrate
bin/trilobit app:warmup
bin/trilobit app:tenant 'Your Business' localhost
bin/trilobit app:account you@example.com
bin/trilobit app:account admin@example.com --tenant localhost
```

`app:warmup` writes down which modules this build is made of, for the parts
that never start PHP. `app:tenant` makes the business requests belong to and
the hosts it answers at - without it every request is refused, because a host
that names no business is never served by a default one; see "Tenants and
domains" above. `app:account` makes somebody who can sign in to `/admin` and
prints their password once - the first call makes the account that administers
the installation and the second one an administrator inside the business
answering at `localhost`, which are two scopes rather than two levels; see "The
administration" above. The scripts and
the stylesheet are already in the clone,
under `www/build`; run `npm ci && npm run build` only once you change something
under `assets/` or `src/*/assets/`, or once you switch a module on or off -
`www/build` is built for the modules `config/modules.neon` names.

On a working copy, `bin/trilobit app:seed` can take the place of the last three
lines: it makes two businesses, the people of each and content to click
through, and prints every password once; see "Seeding a working copy" below.

Then serve `www/`:

```sh
php -d upload_max_filesize=20M -d post_max_size=24M -d display_errors=0 -d log_errors=1 -S localhost:8000 -t www
```

The three settings are for pictures: without them PHP takes no file over 2M
and no form over 8M, below what the media library takes; see "Pictures".

`http://localhost:8000/` answers with the homepage and
`http://localhost:8000/admin` with the sign-in page; the last line above printed
the password to use there, once. For a real deployment point
the document root at `www/` and leave the rest of the checkout outside it;
`www/.htaccess` covers Apache.

### Setting it up in the browser

What `migrations:migrate`, `app:tenant` and the two `app:account` lines of the
first block do can be done in a browser instead: with `.env` filled in,
`app:warmup` run and `www/` served, open `/_setup` -
`http://localhost:8000/_setup` above. The wizard there is one page, and what it offers is read off the
database every time, so it picks up wherever the installation stands - after
`migrations:migrate` run by hand, or a visit that stopped half-way:

1. **The database.** When nothing answers where `.env` says it is, the page
   says so, with status 503. In debug mode - `TRILOBIT_ENV=dev`, or staging
   for a request carrying the debug secret - it also says where it looked:
   `TRILOBIT_DB_HOST`, `TRILOBIT_DB_PORT`, `TRILOBIT_DB_NAME`,
   `TRILOBIT_DB_USER`, and what the database driver said; never the password.
   Anywhere else it says only that nothing answered and that this README is
   where to look. The page is public on a fresh installation, and a host and
   a user name are a map for whoever is probing it; debug mode is the line
   because it is where the framework's own error page already shows the same.
2. **The tables.** *Install* runs every migration that has not run yet - the
   same run `bin/trilobit migrations:migrate` makes.
3. **You, and the first business.** The account that administers the
   installation, and one business answering at the host the page is open at
   (more are `app:tenant`'s). Whether you run that business yourself as well
   is asked and has no answer chosen in advance, because being both is a
   decision: yes is the simple installation - one person, both scopes, the
   owner's role in that business, the same as `app:account --tenant
   --also-installation`; no is the separated one, where `app:account --tenant`
   later makes whoever runs it. The password follows `app:password`'s rule -
   twelve characters or more, not the address, typed twice - and only its
   argon2id hash is kept.
4. **Signing in.** The wizard ends on the sign-in page and signs nobody in:
   an identity is only ever made by `Trilobit\Core\Security\Authenticator`,
   and the first sign-in is when the chosen password is shown to work.

**It is there only for an empty installation.** That is read from the
database on every request rather than from a switch somebody could forget to
turn off: once the installation holds one account of any kind or one business
- made here, or by `app:account` or `app:tenant` - every request to `/_setup`,
a posted form included, is answered 404, exactly as an address nothing claims
is. So an installation that already has something is finished from the
command line: `bin/trilobit app:account you@example.com` makes its
administrator, as in the first block. And what the wizard picks up is an
empty installation only: a database that is migrated and holds nothing goes
on from the account.

**Of two visitors finishing at the same moment, one becomes the administrator
and the other is answered 404 with nothing of theirs written, and a visitor
finishing while a command makes the first account is refused the same way.**
The database decides that, not a question asked first: the wizard writes one
row under the one key `core_setup_completion` has, inside the transaction that
makes the account and the business, so a second visitor waits for the first
and is refused; and with that row held it reads the accounts and the
businesses again with a locking read, which waits for a row a command has
written and not committed yet, and sees it. `/_setup` is also the one path answered at a host no business claims,
because on a fresh installation there is no business yet; see "Tenants and
domains" above. Its migrations run in every mode - they make tables, and
`Mode::mayAlterData()` is about seeding and deleting, which it never does.

A few settings are worth knowing about:

- `.env` holds what differs between deployments. Every value in `.env.example`
  is empty on purpose - a committed file carrying a host, a user name or a
  password is a disclosure git keeps forever. A variable set in the process
  environment wins over the file, so a container needs no `.env` at all.
- `TRILOBIT_ENV` says which kind of deployment this is: `dev`, `staging` or
  `prod`. `dev` turns on the debug bar, the detailed error page and the style
  guide. `staging` has the style guide too, and the debugger only for a request
  carrying the secret cookie - see `TRILOBIT_DEBUG_SECRET` below. `staging`
  runs over real data, so `dev` is the only mode
  in which a tool may seed or delete data -
  `Trilobit\Core\Config\Mode::mayAlterData()` is the question such a tool asks.
  Empty, absent or misspelled is `prod`, so forgetting it closes the
  application rather than opening its debugger. It is a variable rather than a
  check on the visitor's address, because an address check is unreliable in
  production and would mean an address written into a public repository. Set
  `TRILOBIT_ENV=dev` while working on the checkout: outside debug mode the
  framework never rechecks the compiled container, so a change to a compiler
  extension has no effect until `var/tmp` is cleared. A change to a `.neon`
  file is picked up either way - the boot puts what those files say into the
  cache key.
- `TRILOBIT_DEBUG`, which `TRILOBIT_ENV` replaced, is no longer read. Left set
  without `TRILOBIT_ENV` it stops the application with a message saying what
  to write instead, because falling back to `prod` there would quietly take
  the debugger and the style guide away from a machine that had them.
- `TRILOBIT_DEBUG_SECRET` opens the debugger on `staging`, for a request
  carrying it in the cookie `trilobit-debug-secret`. Staging runs over real
  data, and not only the debugger shows it, so the whole of a staging
  deployment belongs behind HTTP authentication on its web server or proxy -
  that is the deployment's business, not this repository's. The cookie is the
  second lock, on the part that shows the most.

  The secret has to be at least 32 characters (`openssl rand -hex 32` gives
  64) and is compared in constant time. Empty, shorter, or not what the cookie
  says, and staging runs without its debugger - the safe way round, as with an
  unnamed mode. `dev` is always debugged and `prod` never is; neither reads
  the secret, so a cookie that opens staging opens nothing in production.

  To be given the debugger, open the staging site in the browser and run, in
  its developer console, with the deployment's secret in place of the
  placeholder:

  ```js
  document.cookie = 'trilobit-debug-secret=<the secret>; Secure; SameSite=Strict; path=/';
  ```

  It lasts until the browser is closed. A page script can read it - a cookie
  set from a script cannot be `HttpOnly` - which is why it is only ever sent
  to the staging site and never over plain HTTP.

  It is a check of the application's own rather than the framework's cookie
  detection, which does not work behind a proxy: that one matches the secret
  together with the visitor's address, which behind a proxy is the proxy's for
  everybody, and it lets any request from the local machine in with no secret
  at all when no forwarding header is there. Both names carry the word
  `secret`, so Tracy hides the variable, the cookie and the `Cookie` header
  carrying it by the rule described in the last item of this list.

  A secret that is set and shorter than 32 characters is a mistake rather
  than a choice, and it would otherwise look exactly like one: staging runs
  without its debugger either way. So it is written to `var/log/warning.log`,
  with its length and without its value, once each time a container is
  compiled with it rather than on every request. Whether the secret is too
  short is part of what the compiled container is cached by, so shortening a
  good one on a running deployment compiles a new container and logs the
  warning too.

  Because debug mode is compiled into the container, a staging deployment
  keeps two compiled containers side by side, and the first request of each
  kind compiles its own. `bin/trilobit app:warmup` does not compile either:
  a console is built into a third container of its own, and it has no cookies
  to present, so a command run on staging runs without the debugger - as the
  same command will in production.
- `TRILOBIT_EDITOR` and `TRILOBIT_EDITOR_ROOT` decide what happens when a line
  of a stack trace is clicked. The first is the URL pattern, and it defaults to
  the scheme a JetBrains editor registers. The second is where this checkout
  lives on the machine the editor runs on, and it has no default and must not
  get one: the application may be running in a container, where the paths in a
  trace are the container's, and nothing inside can find out what the directory
  is called outside. Left empty nothing is rewritten, which is already right
  wherever the editor sees the same paths the application does.
- The database settings say where MariaDB is. Left empty they fall back to what
  `config/common.neon` names beside them, which is what `compose.yaml` starts;
  fill them in for anything else. Tests that need a database say so and skip
  when none answers, so a run without one looks different from a run with one.
- The mail settings, `TRILOBIT_MAIL_*`, say how mail leaves - today, the
  invitation somebody added to a business is sent. Left empty they name the
  catcher `compose.yaml` starts, Mailpit, whose inbox is at
  `http://localhost:18200`: a working copy's mail stays on the machine and
  never reaches the address that was typed. `TRILOBIT_MAIL_TRANSPORT=file`
  writes every message to `var/mail/` instead, and only on `dev`; anywhere else
  the application refuses to send rather than write, because a message written
  to a file reaches nobody while whoever sent it is told it went. A transport,
  a port or an encryption that cannot be right is refused the same way, loudly,
  rather than read as the nearest thing it might have meant - see
  `Trilobit\Core\Mail\Mailers`. The suites never send: every build a test makes
  keeps its mail in memory (`Trilobit\Tests\Boot`), and the browser suite reads
  what a working copy wrote to `var/mail/`.
- Tracy shows no secret anywhere - not on the error page, not in the copy of
  it written to `var/log` in every mode, and not in the debug bar. A value is
  hidden when the name it is kept under has a word such as `password`,
  `secret`, `token`, `auth` or `cookie` in it, or `key` as part of a longer
  name - so `TRILOBIT_MAILER_PASSWORD` or `apiToken` is hidden the day it is
  added, without being listed anywhere - and when the value is a URL with a
  password in it or the current session's identifier; see
  `Trilobit\Core\Config\Secrets`. What a rule over names cannot reach is kept
  away from Tracy instead: the environment is not a container parameter
  (configuration reads a setting with `@core.environment::value()`), and the
  object holding it never shows a value in any dump. So a secret is safe in
  `.env` under any name, and anywhere else only under a name that says what it
  is.

`config/local.neon` is optional and applies to one machine; see
`config/local.neon.example`.

## Working on it

Enable the pre-commit hook and give the leak guard its list of private
patterns. Both are one-off, and the second one is not optional - without it the
guard exits with code 2 rather than reporting a success it cannot vouch for.

```sh
git config core.hooksPath .githooks

mkdir -p ~/.config/trilobit
cp .check-leaks.local.example ~/.config/trilobit/check-leaks.local
$EDITOR ~/.config/trilobit/check-leaks.local
```

That second file holds the words and path fragments that must never appear in a
commit: source trees that are not yours to publish, customer and project names,
class and table names taken from them. It is not in the repository and not in
any ignore list either - a committed list of forbidden words would be exactly
the disclosure it is meant to prevent.

A bare `bin/check-leaks` (equivalently `bin/check-leaks --staged`) scans only
what is staged in the ordinary index. Since this project commits with an
explicit pathspec (`git commit -- <paths>`), which never touches that index,
running it by hand between such commits usually finds nothing staged - and it
says so, with exit code 3, rather than reporting the same "clean" result
(exit 0) a real scan would. Run `bin/check-leaks --all` to scan everything
that could end up in a commit instead. The pre-commit hook is unaffected by
this: it skips the tool entirely when nothing is staged, because there is
nothing there for a leak to hide in, and because that is also the shape of a
deliberate `git commit --allow-empty`, which the hook must not block.

### Seeding a working copy

A database fresh from `migrations:migrate` holds nobody and nothing. On a
working copy one command fills it with the cases clicking through the
application stands on:

```sh
bin/trilobit app:seed
```

| what | why it is there |
|---|---|
| Ammonite Bikes, at `localhost` and `ammonite.localhost` | a business at two hosts - the second is an alias, which is what a second domain is |
| Belemnite Books, at `belemnite.localhost` | a second business, so that what one holds can be seen not to reach the other |
| `landlord@example.com` | administers the installation, and holds nothing in either business |
| `ammonite-owner@example.com`, `belemnite-owner@example.com` | each owns their business - the owner's role, the whole of the application - and holds nothing in the other |
| `ammonite-editor@example.com` | holds Ammonite Bikes' own `editor` role - the role in between: viewing, adding, editing, deleting and reordering the content, and nothing beside it - not purging or exporting it, not the accounts |
| `ammonite-onlooker@example.com` | holds a role of Ammonite Bikes that grants nothing: signed in, and refused every page of the administration |
| `ammonite-people@example.com` | holds Ammonite Bikes' own `people` role - seeing, adding, changing and removing its people, and nothing else - so the people page shows what it may give and what it may not: roles holding no more than that, never the owner's |
| `ammonite-finance@example.com` | holds Ammonite Bikes' own `finance` role - seeing, adding, changing and archiving its rates of tax, each by name, and nothing else - so the bar shows the money matters and neither the content nor the people |
| `ammonite-invited@example.com` | added to Ammonite Bikes as an onlooker and not signed in yet: no password, and the link that sets one printed under Invitations - nothing is sent |
| `belemnite-editor@example.com` | holds Belemnite Books' own `editor` role, which under the same code means something narrower: reading and correcting the content |
| rates of tax | in each business: the Czech standard rate, 21 % and the default, and the reduced rate, 12 %, both taken from the Czech template - so its zero rate is still offered there |
| content, with `Cms` switched on | in each business: a page at `/about` carrying the business's name, a Help category with two pages filed under it, a draft that answers 404, a main menu with an entry holding two others, and enough further pages that the list of pages runs past its first page |
| `ammonite-cataloguer@example.com`, `belemnite-cataloguer@example.com`, with `Shop` switched on | each holds the business's own `catalogue` role - the catalogue's role in between: viewing, adding, editing and deleting products, and not changing what any of them costs, which the form shows them without letting them change it |
| catalogue, with `Shop` switched on | in each business: the categories Bikes - with Mountain, Road and Gravel bikes under it - Parts and accessories, and Sale; 24 products carrying the business's name, enough that the list of products runs past its first page; one filed in two categories with its permalink in the first, one with its permalink in the second; a draft; prices at 21 %, 12 % and no tax, and one product without an SKU; pictures drawn by the seed on five bikes, two on Ridge 29, taken in through the media library |

Every password is generated and printed once, beside its address. What is
stored is a hash, and none is written in the code. The invitation is printed as
the path of its link, which opens at a host of Ammonite Bikes, once, for seven
days.

**It refuses anywhere but `TRILOBIT_ENV=dev`**, by name: staging holds real
data, and invented businesses beside it are something somebody has to clean out
of it. **It refuses a database that is not empty** - one holding a business or
an account. Everything else hangs from one of those two, so a database with
neither holds nothing anybody made. **It never deletes.** To seed again, start
from an empty database: a worktree with a database of its own, or one you drop
and migrate yourself.

Every host is the machine itself. Chrome, Firefox and Edge resolve any
`*.localhost` name to it without an entry anywhere, so with
`php -S localhost:8000 -t www` the first business is at `http://localhost:8000/`
and the second at `http://belemnite.localhost:8000/` - the same holds for
whatever port a checkout is served on. A tool that does not resolve such names
by itself needs `127.0.0.1 ammonite.localhost belemnite.localhost` in
`/etc/hosts`. `127.0.0.1` is left alone on purpose: the browser suite makes a
business of its own there, in the same database, so it runs over a seeded
working copy as well.

The integration suites do not use the seed: each test class makes the data it
asserts about in a schema of its own, because a test standing on shared data
breaks when that data grows for somebody else's reason. The browser suite may
use it; today every spec still makes the account it signs in with.

**The seed grows with what can be clicked through.** A change that adds
something a person has to click through to see - a new role, a new kind of
content - adds it to the seed in the same pull request. The businesses, their
hosts, the installation's administrator and the owners are made by running
`app:tenant` and `app:account`, so the seed cannot make what those commands
would not. A module adds its part through `Trilobit\Core\Seed\SeedProvider`,
tagged `CoreExtension::TAG_SEED_PROVIDER`, and writes it through its own
services rather than past them, so that the seed shows only states the
application can reach. A role made of a module's own resources is the
module's to seed, because Core may not name them: the same service implements
`Trilobit\Core\Seed\SeedsMembers` and says who to make and what the role is
made of, and the seed makes the account and prints its password with the rest.

### The gate

```sh
composer check
```

It runs, in this order:

| step | command | what it decides |
|---|---|---|
| `leaks` | `bin/check-leaks --all` | nothing private has reached a file that could be committed: tracked, plus untracked and not ignored |
| `cs` | `php-cs-fixer check --diff` | the code is written the agreed way |
| `cs:sniff` | `phpcs` | the rules a formatter cannot express |
| `stan` | `phpstan analyse` | static analysis at level `max` |
| `deptrac` | `deptrac analyse --fail-on-uncovered` | no layer depends on something it may not |
| `rector` | `rector process --dry-run` | nothing is written in a way the project has moved past |
| `test` | `phpunit` | every suite in `phpunit.xml` |

The cheapest and most expensive-to-miss check runs first: whoever starts the
gate and walks away learns about a disclosure at once, not a minute later.

`cs` and `cs:sniff` are two tools over the same files, so the boundary between
them is drawn on purpose rather than left to chance. php-cs-fixer owns
everything about the shape of the code: whitespace, braces, import order, the
form of a `declare`. phpcs owns what is left, and it is the part a formatter
has no way to reach - what a thing is called, whether an import is still used,
whether a catch block can be reached, whether a class lives in the file its
namespace points at. Where a rule exists in both, `phpcs.xml` configures the
sniff to agree with the fixer or turns it off, with the reason and the name of
the rule on the other side written next to it. That is not tidiness: two
formatters that disagree make `composer check` pass or fail depending on which
one ran last, and `cs:fix` runs both.

Nothing in that list has a baseline, and none of it may acquire one.
`tests/Architecture/NoBaselineTest` fails if a baseline file appears anywhere in
the repository. Raising a threshold back up is something nobody ever gets round
to, so lowering it is made impossible rather than discouraged. The same goes for
the analysis level: `max` from the first commit, because it is never raised
afterwards either.

`phpstan.neon` also pins `phpVersion` to `80400` - PHP 8.4, the floor
`composer.json`'s `require.php` (`>=8.4`) still allows - instead of leaving
PHPStan to infer it from whatever PHP the analyser itself runs on. CI runs the
gate on both 8.4 and 8.5, and a developer's or CI's own container drifts ahead
of the floor over time; without the pin, `stan` silently checks against the
newer runtime and API that only exists there passes locally and in the 8.5 CI
job, then fails the 8.4 job the first time somebody uses it.
`tests/Architecture/PhpVersionMatchesComposerTest` keeps the pin and the floor
from drifting apart.

### The gate on the lowest supported PHP

```sh
docker compose up -d        # once: the database the suites run against
bin/check-floor
```

The pin catches what analysis can see, and that is not everything a newer PHP
has. A constant that only exists on the newer runtime passes `stan` there - it
is defined, after all - and fails on the floor the moment a test reaches it.
`bin/check-floor` runs the whole gate on the floor itself, before a push rather
than in CI's floor job afterwards.

It reads the floor out of `composer.json`'s `require.php`, builds the image
`trilobit-php-floor:<floor>` from `docker/php-floor`, and runs `composer check`
in a container that is removed afterwards. The container runs over this
checkout, uncommitted changes included, and against the database of this
checkout's own compose stack; when that database is not up, the script says so
and what to type instead of starting anything. `bin/check-floor --print-floor`
prints the version it would use.

Nothing it does is written back to the checkout. The checkout is mounted
read-only and the gate runs on a copy of it - every file git would commit, plus
`vendor/` as installed. That is not caution for its own sake: the gate writes
(a suite rebuilds `var/build`; the analysers and PHPUnit keep caches), and
through a shared mount those writes would land, from a different PHP, in files
the development container is using.

`vendor/` is used as installed because `composer.lock` is the same file CI
installs from on the floor, and nothing in it asks for more than the floor. If
it ever does, Composer's platform check stops the first tool with the reason,
rather than letting the run pass on something else.

Two things to know:

- A function a polyfill supplies runs on the floor too, so the floor passes it.
  That is the right answer and not a gap: `symfony/polyfill-php85`, which the
  console component requires, defines `array_first()` on the floor, in CI and in
  production alike.
- Do not run it while `composer check` is running in the same checkout. Both
  runs make their test schemas in the same database under the same names, and
  would drop each other's.

It needs Docker with the compose plugin, git, and a PHP to start the script
with; the floor itself comes from the image. The exit code is the gate's own,
or 125 with a line saying why when the gate could not be run at all.

### The test suites

`phpunit.xml` declares one suite per level, including the ones that are still
empty. A suite that only appears once it has a test in it is a suite nobody
notices is missing.

| suite | what belongs in it | what may not |
|---|---|---|
| `unit` | plain objects and functions | container, database, filesystem, network |
| `architecture` | reading the sources and the configuration | running the application |
| `template` | compiling and rendering Latte | container, database |
| `integration` | a real container and a real database | a browser |
| `combination` | booting each combination of modules and running its migrations | anything past booting and migrating |
| `install` | a fresh clone, installed from scratch | writing into your working copy |
| `tooling` | the leak guard, and how `bin/check-floor` reads the floor | Docker |

`tests/Tooling/CheckLeaksTest.php` is a standalone script rather than a test
case, because the guard has to work before Composer does. `LeakGuardTest` runs
it as a child process so that `composer check` covers it too. `CheckFloorTest`
runs `bin/check-floor` up to the point where it would need Docker - which
floor it reads out of each shape of `require.php`, and that it refuses the
shapes it cannot read rather than guessing.

Run one suite with `vendor/bin/phpunit --testsuite unit`.

The suites that need a database make a schema of their own per test class and
drop it afterwards, so two of them can never read each other's tables. Locally
that needs the grant `docker/mariadb/init` makes on a fresh volume; a checkout
whose database volume predates that file needs `docker compose down -v` once.
The schema in a test is built by running the migrations rather than from the
mapping - a schema built from metadata would be right every time and would
never once have shown that the migrations themselves are complete.

## Licence

MIT. See `LICENSE`.
