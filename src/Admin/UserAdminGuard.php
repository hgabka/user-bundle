<?php

namespace Hgabka\UserBundle\Admin;

use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Model\UserManagerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Who may do what with whom in the user admin: nobody gives a role they do not have, or touches a user who has
 * more than they do.
 */
readonly class UserAdminGuard
{
    private const string SUPER_ADMIN = 'ROLE_SUPER_ADMIN';

    /** roles that are there for Sonata and Symfony, not to be given by hand */
    private const array TECHNICAL = ['ROLE_USER', 'ROLE_SONATA', 'ROLE_ALLOWED_TO_SWITCH'];

    /**
     * @param array<string, list<string>> $hierarchy       security.role_hierarchy
     * @param list<string>                $assignableRoles empty: the roles of the hierarchy
     * @param array<string, list<string>> $roleAssignment  role of the current user => the roles they may give; wins over the two above
     * @param bool                        $hideSuperAdmins whether only super admins see the super admins in the list
     */
    public function __construct(
        private AuthorizationCheckerInterface $authorizationChecker,
        private TokenStorageInterface $tokenStorage,
        private RoleHierarchyInterface $roleHierarchy,
        private UserManagerInterface $userManager,
        private array $hierarchy,
        private array $assignableRoles = [],
        private array $roleAssignment = [],
        private bool $hideSuperAdmins = true,
    ) {
    }

    /**
     * @return list<string> the roles the current user may give or take away
     */
    public function assignableRoles(): array
    {
        if ([] !== $this->roleAssignment) {
            return $this->rolesByAssignment();
        }

        $roles = $this->assignableRoles;
        if ([] === $roles) {
            $roles = array_filter(
                array_keys($this->hierarchy),
                static fn (string $role): bool => str_starts_with($role, 'ROLE_') && !in_array($role, self::TECHNICAL, true),
            );
        }

        return array_values(array_filter(array_unique($roles), $this->holds(...)));
    }

    /**
     * The one role a new user gets without being asked: when the rules of the assignment leave no choice.
     */
    public function fixedRole(): ?string
    {
        $roles = [] === $this->roleAssignment ? [] : $this->assignableRoles();

        return 1 === count($roles) ? $roles[0] : null;
    }

    public function hasAssignmentRules(): bool
    {
        return [] !== $this->roleAssignment;
    }

    /**
     * Whether the current user has every role the other one has.
     */
    public function canManage(AbstractUser $target): bool
    {
        foreach ($target->getRoles() as $role) {
            if (AbstractUser::ROLE_DEFAULT !== $role && !$this->holds($role)) {
                return false;
            }
        }

        return true;
    }

    public function isSelf(AbstractUser $target): bool
    {
        $user = $this->tokenStorage->getToken()?->getUser();

        return $user instanceof AbstractUser && null !== $target->getId() && $user->getId() === $target->getId();
    }

    public function isSuperAdmin(AbstractUser $user): bool
    {
        return in_array(self::SUPER_ADMIN, $this->roleHierarchy->getReachableRoleNames($user->getRoles()), true);
    }

    /**
     * @return list<int> the users the current one is not to see in the list
     */
    public function hiddenUserIds(): array
    {
        if (!$this->hideSuperAdmins || $this->authorizationChecker->isGranted(self::SUPER_ADMIN)) {
            return [];
        }

        $ids = [];
        foreach ($this->userManager->findUsers() as $user) {
            if ($user instanceof AbstractUser && null !== $user->getId() && $this->isSuperAdmin($user)) {
                $ids[] = $user->getId();
            }
        }

        return $ids;
    }

    /**
     * Whether nobody else could log in as a super admin without this user.
     */
    public function isLastSuperAdmin(AbstractUser $target): bool
    {
        if (!$target->isEnabled() || !$this->isSuperAdmin($target)) {
            return false;
        }

        foreach ($this->userManager->findUsers() as $user) {
            if ($user instanceof AbstractUser && $user->getId() !== $target->getId() && $user->isEnabled() && $this->isSuperAdmin($user)) {
                return false;
            }
        }

        return true;
    }

    public function canDelete(AbstractUser $target): bool
    {
        return $this->canManage($target) && !$this->isSelf($target) && !$this->isLastSuperAdmin($target);
    }

    /**
     * Whether the current user may switch the other one off (or on again).
     */
    public function canToggle(AbstractUser $target): bool
    {
        return $this->canManage($target) && !$this->isSelf($target) && !$this->isLastSuperAdmin($target);
    }

    /**
     * The rule of the highest role of the current user: that of ROLE_ADMIN does not count for a super admin, who has
     * one of their own.
     *
     * @return list<string>
     */
    private function rolesByAssignment(): array
    {
        $own = array_filter(array_keys($this->roleAssignment), $this->authorizationChecker->isGranted(...));
        $highest = array_filter($own, fn (string $role): bool => array_all($own, fn (string $other): bool => $other === $role || !in_array($role, $this->roleHierarchy->getReachableRoleNames([$other]), true)));

        return array_values(array_unique(array_merge(...array_values(array_map(fn (string $role): array => $this->roleAssignment[$role], $highest)))));
    }

    /**
     * Whether the current user has what the role gives. A role that only collects others ("translator") counts when
     * all of those are there, even if the collecting role itself is not. A role above the super admin never does.
     */
    private function holds(string $role): bool
    {
        if ($this->authorizationChecker->isGranted($role)) {
            return true;
        }

        $collected = array_diff($this->roleHierarchy->getReachableRoleNames([$role]), [$role]);
        if ([] !== $collected) {
            return !in_array(self::SUPER_ADMIN, $collected, true) && array_all($collected, fn (string $child): bool => $this->authorizationChecker->isGranted($child));
        }

        // a role left in the database that the hierarchy does not know would otherwise lock its user for everybody
        return !$this->isKnown($role) && $this->authorizationChecker->isGranted(self::SUPER_ADMIN);
    }

    private function isKnown(string $role): bool
    {
        if (isset($this->hierarchy[$role]) || in_array($role, $this->assignableRoles, true)) {
            return true;
        }

        return array_any($this->hierarchy, static fn (array $children): bool => in_array($role, $children, true));
    }
}
