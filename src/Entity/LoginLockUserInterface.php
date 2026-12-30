<?php

namespace Hgabka\UserBundle\Entity;

use DateTimeImmutable;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A user whose account is locked for a while after too many wrong passwords. Any user of the security system can be
 * one, not only the children of AbstractUser.
 */
interface LoginLockUserInterface extends UserInterface
{
    public function getId(): int|string|null;

    public function getFailedLogins(): int;

    public function setFailedLogins(int $failedLogins): static;

    public function getLastFailedLogin(): ?DateTimeImmutable;

    public function setLastFailedLogin(?DateTimeImmutable $lastFailedLogin): static;
}
