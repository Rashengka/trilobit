<?php

declare(strict_types=1);

namespace Trilobit\Core\Presentation\Layout;

use InvalidArgumentException;
use Latte\Extension;
use Nette\Utils\FileSystem;

/**
 * Core's layouts, by name: `{layout core('front')}`.
 *
 * A template written against a path relative to itself reaches Core's layout
 * only from where Core happens to be beside it - `../../../../Core/...` from
 * src/<Name>/ - and from nowhere else, so a module living anywhere but src/
 * could not have the site's chrome at all. A name means the same thing from
 * every directory.
 *
 * The path handed back is absolute on purpose. Latte's file loader reads a
 * relative one against the template that wrote it, which is the very thing
 * the name is here to take away.
 *
 * What a module may count on is the name and the blocks the layout draws for
 * it: `content` and `scripts`. Anything else the layout defines is how it is
 * built today.
 */
final class CoreLayouts extends Extension
{
    /** Name => the layout's file, relative to src/Core/Presentation. */
    private const array LAYOUTS = [
        'front' => 'Front/templates/@layout.latte',
    ];

    /** The absolute path of the layout called $name. */
    public static function path(string $name): string
    {
        $file = self::LAYOUTS[$name] ?? throw new InvalidArgumentException(sprintf(
            "Core has no layout called '%s'; it has %s.",
            $name,
            implode(', ', array_map(static fn(string $known): string => "'" . $known . "'", array_keys(self::LAYOUTS))),
        ));

        return FileSystem::joinPaths(__DIR__, '..', $file);
    }

    public function getFunctions(): array
    {
        return ['core' => self::path(...)];
    }
}
