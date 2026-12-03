<?php

declare(strict_types=1);

namespace Trilobit\Core\Module;

use Nette\InvalidStateException;

/**
 * Whose each contribution is: for every tag Core collects through, the
 * services carrying it and the owner of each - Core itself, or a module that
 * is switched on.
 *
 * The owner is not something a module says. It is the prefix the service was
 * registered under, read by Trilobit\Core\DI\CoreExtension while the container
 * is compiled, so a module cannot forget to state it; a tagged service with no
 * owner stops the compilation there instead of reaching this list.
 *
 * The services are listed in the order the collectors are handed them, from
 * the same pass over the tag, so the n-th owner here is the owner of the n-th
 * thing a collector holds. Nothing filters by it yet; it is here so that a
 * collector which later has to leave out what one business has not taken can
 * ask whose a contribution is without reading service names itself.
 */
final readonly class ContributionOwners
{
    /**
     * @param array<string, array<string, string>> $owners tag => service name
     *     => its owner, in the order the collectors receive the services
     */
    public function __construct(
        private array $owners,
    ) {}

    /** @return list<string> the owner of every contribution under the tag, in collector order */
    public function ownersOf(string $tag): array
    {
        return array_values($this->under($tag));
    }

    /** @return list<string> the services contributing under the tag, in collector order */
    public function servicesOf(string $tag): array
    {
        return array_keys($this->under($tag));
    }

    /**
     * A tag nothing is collected through is refused rather than answered with
     * an empty list, which would read as "nothing contributes here" - the
     * answer a misspelt tag in a filter would otherwise get without a word.
     *
     * @return array<string, string>
     */
    private function under(string $tag): array
    {
        return $this->owners[$tag] ?? throw new InvalidStateException(sprintf(
            "'%s' is not a tag contributions are collected through.",
            $tag,
        ));
    }
}
