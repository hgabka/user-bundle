<?php

namespace Hgabka\UserBundle\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

trait PasswordResetTrait
{
    #[ORM\Column(name: 'password_requested_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?DateTimeImmutable $passwordRequestedAt = null;

    public function getPasswordRequestedAt(): ?DateTimeImmutable
    {
        return $this->passwordRequestedAt;
    }

    public function setPasswordRequestedAt(?DateTimeImmutable $requestedAt): static
    {
        $this->passwordRequestedAt = $requestedAt;

        return $this;
    }
}
