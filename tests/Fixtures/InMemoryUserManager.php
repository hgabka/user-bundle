<?php

namespace Hgabka\UserBundle\Tests\Fixtures;

use Hgabka\UserBundle\Model\UserInterface;
use Hgabka\UserBundle\Model\UserManager;
use Hgabka\UserBundle\Util\PasswordUpdater;

/**
 * The user manager without a database: the users are kept in a cache pool, so they survive
 * the reboots of the kernel between the requests of a test.
 */
class InMemoryUserManager extends UserManager
{
    /** @var array<string, LifecycleUser> */
    public static array $users = [];

    public function __construct(private readonly PasswordUpdater $updater)
    {
    }

    public function createUser(): UserInterface
    {
        return new LifecycleUser();
    }

    public function getClass(): string
    {
        return LifecycleUser::class;
    }

    public function findUserBy(array $criteria): ?UserInterface
    {
        foreach (self::$users as $user) {
            foreach ($criteria as $field => $value) {
                if ($user->{'get' . ucfirst($field)}() !== $value) {
                    continue 2;
                }
            }

            return $user;
        }

        return null;
    }

    public function updateUser(UserInterface $user, bool $andFlush = true): void
    {
        $this->updater->hashPassword($user);
        if ($user instanceof LifecycleUser) {
            self::$users[(string) $user->getUsername()] = $user;
        }
    }
}
