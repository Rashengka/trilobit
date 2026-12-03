<?php

declare(strict_types=1);

namespace Trilobit\Tests\Template;

use Dom\Element;
use Dom\HTMLDocument;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\Bridges\ApplicationLatte\SnippetRuntime;
use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Preference\RememberedPreferences;
use Trilobit\Tests\Boot;

/**
 * A template extends Core's front layout by its name, `{layout core('front')}`,
 * and fills the blocks the layout offers a module: `content` and `scripts`.
 *
 * The template is a file in a directory of its own, outside src/, because that
 * is the case the name is for: a module that does not live beside Core cannot
 * reach the layout by a path relative to itself, and with a name it does not
 * have to. It is drawn by the engine the application draws with, so the
 * function is the one the configuration registers and not one this test
 * brought along.
 *
 * Both blocks are overridden on purpose. A block the layout never draws is
 * drawn nowhere, whatever a template puts into it - so what a module may fill
 * is exactly what comes out here, and a layout that dropped either of them
 * would leave a module's page or its scripts silently missing.
 */
#[CoversNothing]
final class FrontLayoutByNameTest extends TestCase
{
    private const string PAGE = <<<'LATTE'
        {layout core('front')}

        {block content}
            <p data-testid="probe-content">Drawn by a template outside src/.</p>
        {/block}

        {block scripts}
            {include parent}
            <script data-testid="probe-scripts" src="/probe.js"></script>
        {/block}

        LATTE;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/trilobit-front-layout-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        FileSystem::delete($this->directory);
    }

    public function testATemplateOutsideSrcIsDrawnInTheFrontLayout(): void
    {
        $page = $this->render();

        self::assertNotNull($page->querySelector('body[data-testid="layout"]'), 'the page is not drawn in the front layout');
        self::assertNotNull($page->querySelector('[data-testid="layout-header"]'));
        self::assertNotNull($page->querySelector('[data-testid="layout-footer"]'));
    }

    public function testTheContentBlockIsDrawnInsideTheLayoutsContent(): void
    {
        $content = $this->render()->querySelector('[data-testid="layout-content"]');

        self::assertInstanceOf(Element::class, $content);
        self::assertNotNull(
            $content->querySelector('[data-testid="probe-content"]'),
            'the front layout does not draw the block content where its content goes',
        );
    }

    /**
     * The shared bundle stays when a module adds its own after {include parent},
     * and comes first. How many other scripts the layout draws is not the
     * question.
     */
    public function testTheScriptsBlockIsDrawnAndKeepsTheSharedBundle(): void
    {
        $page = $this->render();

        self::assertNotNull(
            $page->querySelector('script[data-testid="probe-scripts"]'),
            'the front layout does not draw the block scripts',
        );

        $sources = [];
        foreach ($page->querySelectorAll('script[src]') as $script) {
            $sources[] = (string) $script->getAttribute('src');
        }

        $shared = $this->firstIndexOf($sources, static fn(string $source): bool => basename((string) strtok($source, '?')) === 'app-test-fixture.js');
        $own = $this->firstIndexOf($sources, static fn(string $source): bool => $source === '/probe.js');

        self::assertNotNull($shared, 'the shared bundle is not drawn: ' . implode(', ', $sources));
        self::assertNotNull($own, 'the module\'s own script is not drawn: ' . implode(', ', $sources));
        self::assertLessThan($own, $shared, 'the shared bundle is drawn after the module\'s own: ' . implode(', ', $sources));
    }

    /**
     * @param list<string> $sources
     * @param callable(string): bool $matches
     */
    private function firstIndexOf(array $sources, callable $matches): ?int
    {
        foreach ($sources as $index => $source) {
            if ($matches($source)) {
                return $index;
            }
        }

        return null;
    }

    private function render(): HTMLDocument
    {
        $file = $this->directory . '/addons/hello/templates/@layout.latte';
        FileSystem::write($file, self::PAGE);

        $container = Boot::container();
        $engine = $container->getByType(LatteFactory::class)->create();
        // The layout keeps its flash messages in a snippet, whose id comes
        // from the control the page is drawn for. Outside a request that is a
        // bare presenter: the one control that needs no parent to have an id.
        $engine->addProvider('snippetDriver', new SnippetRuntime(new class extends Presenter {}));

        $html = $engine->renderToString($file, [
            'flashes' => [],
            'siteName' => 'Trilobit',
            'siteTagline' => 'A tagline.',
            'pageTitle' => '',
            'metaDescription' => '',
            'canonicalUrl' => '',
            'preferences' => $container->getByType(RememberedPreferences::class)->forThisRequest(),
            'preferenceUrl' => '/preference',
            'homeUrl' => '/',
            'navigation' => [],
        ]);

        return HTMLDocument::createFromString($html, LIBXML_NOERROR);
    }
}
