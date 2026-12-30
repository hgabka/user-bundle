<?php

namespace Hgabka\UserBundle\Entity;

use DateTimeImmutable;

/**
 * A user who can ask for a new password. The token is kept (hashed) in the confirmationToken of AbstractUser.
 */
interface PasswordResetUserInterface
{
    public function getPasswordRequestedAt(): ?DateTimeImmutable;

    public function setPasswordRequestedAt(?DateTimeImmutable $requestedAt): static;
}
