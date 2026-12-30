<?php

namespace Hgabka\UserBundle\Entity;

use DateTimeImmutable;

/**
 * A user whose last login is recorded.
 */
interface LastLoginUserInterface
{
    public function getLastLogin(): ?DateTimeImmutable;

    public function setLastLogin(?DateTimeImmutable $lastLogin): static;
}
