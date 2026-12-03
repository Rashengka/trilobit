<?php

declare(strict_types=1);

namespace Trilobit\Tests\Unit\Core\Presentation\Layout;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Trilobit\Core\Presentation\Front\FrontPresenter;
use Trilobit\Core\Presentation\Layout\CoreLayouts;

/**
 * A layout of Core is asked for by name, and the name leads to one file
 * wherever the template asking for it lives.
 */
#[CoversClass(CoreLayouts::class)]
final class CoreLayoutsTest extends TestCase
{
    /**
     * Absolute, because Latte reads a relative name against the template that
     * wrote it - so a relative path would lead somewhere else from every
     * module, and nowhere at all from one that does not live under src/.
     */
    public function testTheFrontLayoutIsAnAbsolutePathToAFileThatExists(): void
    {
        $path = CoreLayouts::path('front');

        self::assertStringStartsWith('/', $path);
        self::assertStringNotContainsString('/../', $path);
        self::assertStringNotContainsString('/./', $path);
        self::assertFileExists($path);
        self::assertSame(realpath($path), $path);
    }

    /**
     * The layout a module extends by name is the one a public page falls
     * back on when its module has no layout of its own: the two lead to the
     * same file. What this proves is that they agree, not where either is
     * written down - a second spelling of the same path would pass it too.
     */
    public function testTheFrontLayoutIsTheOneEveryPublicPageFallsBackOn(): void
    {
        $presenter = new class extends FrontPresenter {};

        $files = $presenter->formatLayoutTemplateFiles();

        self::assertSame(CoreLayouts::path('front'), $files[array_key_last($files)]);
    }

    public function testAnUnknownNameIsRefusedWithTheNamesThatAreKnown(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/'sidebar'.*'front'/");

        CoreLayouts::path('sidebar');
    }
}
