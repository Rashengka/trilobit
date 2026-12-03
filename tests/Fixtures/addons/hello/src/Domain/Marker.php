<?php

declare(strict_types=1);

namespace Hello\Domain;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Trilobit\Core\Tenancy\Shared;

/**
 * The one table the hello module owns, so that its migrations, its mapping
 * and its table prefix can be asked about like any module's.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hello_marker')]
#[Shared(because: 'a row says this module\'s schema was installed, which is a fact about the installation and about no tenant')]
class Marker
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column]
        private DateTimeImmutable $installedAt,
    ) {}

    public function id(): ?int
    {
        return $this->id;
    }

    public function installedAt(): DateTimeImmutable
    {
        return $this->installedAt;
    }
}
