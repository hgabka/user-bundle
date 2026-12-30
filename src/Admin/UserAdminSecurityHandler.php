<?php

namespace Hgabka\UserBundle\Admin;

use Hgabka\UserBundle\Entity\AbstractUser;
use Sonata\AdminBundle\Admin\AdminInterface;
use Sonata\AdminBundle\Security\Handler\SecurityHandlerInterface;

/**
 * The security handler of the application, narrowed for the users of the user admin: the roles say what somebody may
 * do at all, this says with whom.
 */
readonly class UserAdminSecurityHandler implements SecurityHandlerInterface
{
    public function __construct(private SecurityHandlerInterface $handler, private UserAdminGuard $guard)
    {
    }

    public function isGranted(AdminInterface $admin, $attributes, ?object $object = null): bool
    {
        if (!$this->handler->isGranted($admin, $attributes, $object)) {
            return false;
        }

        if (!$object instanceof AbstractUser || null === $object->getId()) {
            return true;
        }

        foreach ((array) $attributes as $attribute) {
            if ('DELETE' === $attribute && !$this->guard->canDelete($object)) {
                return false;
            }
            if ('EDIT' === $attribute && !$this->guard->canManage($object)) {
                return false;
            }
        }

        return true;
    }

    public function getBaseRole(AdminInterface $admin): string
    {
        return $this->handler->getBaseRole($admin);
    }

    public function buildSecurityInformation(AdminInterface $admin): array
    {
        return $this->handler->buildSecurityInformation($admin);
    }

    public function createObjectSecurity(AdminInterface $admin, object $object): void
    {
        $this->handler->createObjectSecurity($admin, $object);
    }

    public function deleteObjectSecurity(AdminInterface $admin, object $object): void
    {
        $this->handler->deleteObjectSecurity($admin, $object);
    }
}
