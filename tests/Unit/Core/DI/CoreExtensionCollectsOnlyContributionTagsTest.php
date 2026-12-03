<?php

declare(strict_types=1);

namespace Trilobit\Tests\Unit\Core\DI;

use Nette\InvalidStateException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Trilobit\Core\DI\CoreExtension;

/**
 * A collection point is filled only from a tag whose services have had their
 * owner checked.
 *
 * The collections are read out of what the owner check kept rather than
 * asked of the container a second time, so that the two cannot list
 * different services. The price is that a tag the check was never told about
 * would come back empty - and an empty collection looks exactly like a build
 * whose modules contribute nothing. So asking for one is refused instead.
 *
 * The two methods are private and are reached here by reflection, before any
 * compilation has run: what is asserted is the refusal itself, and an
 * extension that has checked nothing yet knows no contribution tag at all.
 */
#[CoversClass(CoreExtension::class)]
final class CoreExtensionCollectsOnlyContributionTagsTest extends TestCase
{
    public function testCollectingThroughATagTheOwnerCheckDoesNotKnowIsRefused(): void
    {
        $this->expectException(InvalidStateException::class);
        $this->expectExceptionMessage("'trilobit.unknown'");

        new ReflectionMethod(CoreExtension::class, 'taggedServices')->invoke(new CoreExtension(), 'trilobit.unknown');
    }

    public function testCollectingThePortsBeforeTheOwnerCheckIsRefused(): void
    {
        $this->expectException(InvalidStateException::class);
        $this->expectExceptionMessage(CoreExtension::TAG_PORT);

        new ReflectionMethod(CoreExtension::class, 'taggedPorts')->invoke(new CoreExtension());
    }
}
