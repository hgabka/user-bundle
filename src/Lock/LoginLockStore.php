<?php

namespace Hgabka\UserBundle\Lock;

use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\MappingException;
use Hgabka\UserBundle\Entity\LoginLockUserInterface;

/**
 * The counter is written with a plain UPDATE on purpose: a flush would run the listeners of the entity (timestamps,
 * audit log) on every wrong password, and would write whatever else is changed.
 */
readonly class LoginLockStore
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @throws Exception
     * @throws MappingException
     */
    public function save(LoginLockUserInterface $user, int $failedLogins, ?DateTimeImmutable $lastFailedLogin): void
    {
        $user->setFailedLogins($failedLogins)->setLastFailedLogin($lastFailedLogin);

        $metadata = $this->entityManager->getClassMetadata($user::class);
        $this->entityManager->getConnection()->update(
            $metadata->getTableName(),
            [
                $metadata->getColumnName('failedLogins') => $failedLogins,
                $metadata->getColumnName('lastFailedLogin') => $lastFailedLogin,
            ],
            [$metadata->getSingleIdentifierColumnName() => $user->getId()],
            [$metadata->getColumnName('lastFailedLogin') => $metadata->getTypeOfField('lastFailedLogin')],
        );
    }
}
