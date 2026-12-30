<?php

namespace Hgabka\UserBundle\Tests\Fixtures;

use Hgabka\UserBundle\Entity\LoginLockTrait;
use Hgabka\UserBundle\Entity\LoginLockUserInterface;

/** a user that has nothing to do with AbstractUser */
class FrontendUser implements LoginLockUserInterface
{
    use LoginLockTrait;

    public function getId(): int
    {
        return 1;
    }

    public function getRoles(): array
    {
        return ['ROLE_CANDIDATE'];
    }

    public function getUserIdentifier(): string
    {
        return 'candidate';
    }

    public function eraseCredentials(): void
    {
    }
}
