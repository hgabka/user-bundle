<?php

namespace Hgabka\UserBundle\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

trait PasswordLifecycleTrait
{
    #[ORM\Column(name: 'password_change_required', type: Types::BOOLEAN, options: ['default' => false])]
    protected bool $passwordChangeRequired = false;

    #[ORM\Column(name: 'temporary_password_expires_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?DateTimeImmutable $temporaryPasswordExpiresAt = null;

    public function isPasswordChangeRequired(): bool
    {
        return $this->passwordChangeRequired;
    }

    public function setPasswordChangeRequired(bool $required): static
    {
        $this->passwordChangeRequired = $required;

        return $this;
    }

    public function getTemporaryPasswordExpiresAt(): ?DateTimeImmutable
    {
        return $this->temporaryPasswordExpiresAt;
    }

    public function setTemporaryPasswordExpiresAt(?DateTimeImmutable $expiresAt): static
    {
        $this->temporaryPasswordExpiresAt = $expiresAt;

        return $this;
    }
}
