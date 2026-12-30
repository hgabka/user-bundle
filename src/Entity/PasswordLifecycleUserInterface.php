<?php

namespace Hgabka\UserBundle\Entity;

use DateTimeImmutable;

/**
 * A user who can be forced to change the password, e.g. after getting a temporary one.
 */
interface PasswordLifecycleUserInterface
{
    public function isPasswordChangeRequired(): bool;

    public function setPasswordChangeRequired(bool $required): static;

    public function getTemporaryPasswordExpiresAt(): ?DateTimeImmutable;

    public function setTemporaryPasswordExpiresAt(?DateTimeImmutable $expiresAt): static;
}
