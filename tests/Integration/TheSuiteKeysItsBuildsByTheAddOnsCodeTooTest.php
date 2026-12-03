<?php

declare(strict_types=1);

namespace Trilobit\Tests\Integration;

use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Trilobit\Tests\AddOns;
use Trilobit\Tests\Boot;

/**
 * The suite keys the containers it compiles by the code they are compiled
 * from (see Boot::takeTheSourceAsItIsNow()), and the add-on it describes
 * outside src/ is code a container is compiled from as much as src/ is. A
 * change to the add-on alone has to be a change to the key, or a working copy
 * goes on being handed a container of the add-on as it was.
 *
 * Asked of a tree written for it, so that the checkout's own code is never
 * what changes.
 */
#[CoversNothing]
final class TheSuiteKeysItsBuildsByTheAddOnsCodeTooTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/trilobit-source-hash-' . bin2hex(random_bytes(6));
        FileSystem::write($this->root . '/src/Core/Thing.php', "<?php\n");
        FileSystem::write($this->root . '/' . AddOns::HELLO_DIRECTORY . '/src/Thing.php', "<?php\n");
    }

    protected function tearDown(): void
    {
        FileSystem::delete($this->root);
    }

    public function testAChangeToTheAddOnChangesTheKey(): void
    {
        $before = Boot::hashOfTheSourceIn($this->root);

        FileSystem::write($this->root . '/' . AddOns::HELLO_DIRECTORY . '/src/Thing.php', "<?php\n// changed\n");

        self::assertNotSame($before, Boot::hashOfTheSourceIn($this->root));
    }

    public function testAChangeToSrcChangesTheKey(): void
    {
        $before = Boot::hashOfTheSourceIn($this->root);

        FileSystem::write($this->root . '/src/Core/Thing.php', "<?php\n// changed\n");

        self::assertNotSame($before, Boot::hashOfTheSourceIn($this->root));
    }

    /**
     * A file moved from one to the other is a change too: the paths are part
     * of what is hashed, each from the root.
     */
    public function testTheSameFileInTheOtherTreeIsAnotherKey(): void
    {
        $before = Boot::hashOfTheSourceIn($this->root);

        FileSystem::delete($this->root . '/' . AddOns::HELLO_DIRECTORY . '/src/Thing.php');
        FileSystem::write($this->root . '/src/Thing.php', "<?php\n");

        self::assertNotSame($before, Boot::hashOfTheSourceIn($this->root));
    }

    /**
     * A copy of the checkout made of src/ alone - as a suite makes one - is
     * still a source to key by, and the add-ons arriving in it are a change
     * to its key.
     */
    public function testATreeWithoutAddOnsIsKeyedByItsSourceAlone(): void
    {
        FileSystem::delete($this->root . '/tests');
        $withoutAddOns = Boot::hashOfTheSourceIn($this->root);

        FileSystem::write($this->root . '/' . AddOns::HELLO_DIRECTORY . '/src/Thing.php', "<?php\n");

        self::assertNotSame($withoutAddOns, Boot::hashOfTheSourceIn($this->root));
    }

    /**
     * A tree without src/ is not a checkout, and a key made of nothing would
     * be the one every such tree shares. It is refused instead.
     */
    public function testATreeWithoutSrcIsRefused(): void
    {
        FileSystem::delete($this->root . '/src');

        $this->expectException(\UnexpectedValueException::class);

        Boot::hashOfTheSourceIn($this->root);
    }
}
