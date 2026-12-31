<?php

namespace Hgabka\UserBundle\Util;

use DateMalformedStringException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Model\UserInterface;
use Hgabka\UserBundle\Model\UserManager;
use Hgabka\UserBundle\Security\PasswordManager;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

/**
 * Executes some manipulations on the users.
 *
 * @author Christophe Coevoet <stof@notk.org>
 * @author Luis Cordova <cordoval@gmail.com>
 *
 * @internal
 *
 * @final
 */
readonly class UserManipulator
{
    /**
     * UserManipulator constructor.
     */
    public function __construct(private UserManager $userManager, private PasswordManager $passwordManager)
    {
    }

    /**
     * Creates a user and returns it.
     *
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws RuntimeException
     * @throws DateMalformedStringException
     */
    public function create(string $username, string $password, string $email, bool $active, bool $superadmin, bool $temporary = false): UserInterface
    {
        $user = $this->userManager->createUser();
        $user->setUsername($username);
        $user->setEmail($email);
        $user->setPlainPassword($password);
        $user->setEnabled((bool) $active);
        $user->setSuperAdmin((bool) $superadmin);

        if ($temporary && $user instanceof AbstractUser) {
            $this->passwordManager->setTemporary($user, $password);
        } else {
            $this->userManager->updateUser($user);
        }

        return $user;
    }

    /**
     * Activates the given user.
     *
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws RuntimeException
     */
    public function activate(string $username): void
    {
        $user = $this->findUserByUsernameOrThrowException($username);
        $user->setEnabled(true);
        $this->userManager->updateUser($user);
    }

    /**
     * Deactivates the given user.
     *
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws RuntimeException
     */
    public function deactivate(string $username): void
    {
        $user = $this->findUserByUsernameOrThrowException($username);
        $user->setEnabled(false);
        $this->userManager->updateUser($user);
    }

    /**
     * Changes the password for the given user.
     *
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws RuntimeException
     * @throws LogicException
     * @throws DateMalformedStringException
     */
    public function changePassword(string $username, string $password, bool $temporary = false): void
    {
        $user = $this->findUserByUsernameOrThrowException($username);

        if (!$user instanceof AbstractUser) {
            $user->setPlainPassword($password);
            $this->userManager->updateUser($user);
        } elseif ($temporary) {
            $this->passwordManager->setTemporary($user, $password);
        } else {
            $this->passwordManager->change($user, $password);
        }
    }

    /**
     * Promotes the given user.
     *
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws RuntimeException
     */
    public function promote(string $username): void
    {
        $user = $this->findUserByUsernameOrThrowException($username);
        $user->setSuperAdmin(true);
        $this->userManager->updateUser($user);
    }

    /**
     * Demotes the given user.
     *
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws RuntimeException
     */
    public function demote(string $username): void
    {
        $user = $this->findUserByUsernameOrThrowException($username);
        $user->setSuperAdmin(false);
        $this->userManager->updateUser($user);
    }

    /**
     * Adds role to the given user.
     *
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws RuntimeException
     *
     * @return bool true if role was added, false if user already had the role
     */
    public function addRole(string $username, string $role): bool
    {
        $user = $this->findUserByUsernameOrThrowException($username);
        if ($user->hasRole($role)) {
            return false;
        }
        $user->addRole($role);
        $this->userManager->updateUser($user);

        return true;
    }

    /**
     * Removes role from the given user.
     *
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws RuntimeException
     *
     * @return bool true if role was removed, false if user didn't have the role
     */
    public function removeRole(string $username, string $role): bool
    {
        $user = $this->findUserByUsernameOrThrowException($username);
        if (!$user->hasRole($role)) {
            return false;
        }
        $user->removeRole($role);
        $this->userManager->updateUser($user);

        return true;
    }

    /**
     * Finds a user by his username and throws an exception if we can't find it.
     *
     * @throws InvalidArgumentException When user does not exist
     */
    private function findUserByUsernameOrThrowException(string $username): UserInterface
    {
        $user = $this->userManager->findUserByUsername($username);

        if (!$user) {
            throw new InvalidArgumentException(sprintf('User identified by "%s" username does not exist.', $username));
        }

        return $user;
    }
}
