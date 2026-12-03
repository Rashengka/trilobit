<?php

declare(strict_types=1);

namespace Trilobit\Core\Module;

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
        return array_values($this->owners[$tag] ?? []);
    }

    /** @return list<string> the services contributing under the tag, in collector order */
    public function servicesOf(string $tag): array
    {
        return array_keys($this->owners[$tag] ?? []);
    }

    /** Whose the service is, or null when it contributes under none of Core's tags. */
    public function ownerOfService(string $service): ?string
    {
        foreach ($this->owners as $contributions) {
            if (isset($contributions[$service])) {
                return $contributions[$service];
            }
        }

        return null;
    }
}
