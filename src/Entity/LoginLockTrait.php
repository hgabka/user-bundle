<?php

namespace Hgabka\UserBundle\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

trait LoginLockTrait
{
    #[ORM\Column(name: 'failed_logins', type: Types::INTEGER, options: ['default' => 0])]
    protected int $failedLogins = 0;

    #[ORM\Column(name: 'last_failed_login', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?DateTimeImmutable $lastFailedLogin = null;

    public function getFailedLogins(): int
    {
        return $this->failedLogins;
    }

    public function setFailedLogins(int $failedLogins): static
    {
        $this->failedLogins = $failedLogins;

        return $this;
    }

    public function getLastFailedLogin(): ?DateTimeImmutable
    {
        return $this->lastFailedLogin;
    }

    public function setLastFailedLogin(?DateTimeImmutable $lastFailedLogin): static
    {
        $this->lastFailedLogin = $lastFailedLogin;

        return $this;
    }
}
