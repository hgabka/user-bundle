<?php

namespace Hgabka\UserBundle\Tests\Admin;

use Hgabka\UserBundle\Admin\UserAdminGuard;
use Hgabka\UserBundle\Admin\UserAdminSecurityHandler;
use Hgabka\UserBundle\Model\UserManagerInterface;
use Hgabka\UserBundle\Tests\Fixtures\User;
use PHPUnit\Framework\TestCase;
use Sonata\AdminBundle\Admin\AdminInterface;
use Sonata\AdminBundle\Security\Handler\SecurityHandlerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchy;

/**
 * @coversNothing
 */
class UserAdminGuardTest extends TestCase
{
    private const array HIERARCHY = [
        'ROLE_TRANSLATOR' => ['ROLE_TRANSLATE_ALL'],
        'ROLE_SETTING' => ['ROLE_SETTING_EDIT'],
        'ROLE_ADMIN' => ['ROLE_USER', 'ROLE_EDITOR'],
        'ROLE_SUPER_ADMIN' => ['ROLE_ADMIN', 'ROLE_TRANSLATE_ALL'],
        'ROLE_KING' => ['ROLE_SUPER_ADMIN', 'ROLE_SETTING'],
    ];

    public function testAnAdminGivesOnlyWhatTheyHave(): void
    {
        $guard = $this->guard($this->user(1, ['ROLE_ADMIN']));

        self::assertSame(['ROLE_ADMIN'], $guard->assignableRoles());
        self::assertTrue($guard->canManage($this->user(2, ['ROLE_ADMIN'])));
        self::assertTrue($guard->canManage($this->user(2, [])));
        self::assertFalse($guard->canManage($this->user(2, ['ROLE_SUPER_ADMIN'])));
    }

    public function testACollectingRoleCountsWhenWhatItCollectsIsThere(): void
    {
        $guard = $this->guard($this->user(1, ['ROLE_SUPER_ADMIN']));

        self::assertContains('ROLE_TRANSLATOR', $guard->assignableRoles());
        // the super admin does not have the settings, so neither those nor what is above
        self::assertNotContains('ROLE_SETTING', $guard->assignableRoles());
        self::assertNotContains('ROLE_KING', $guard->assignableRoles());
        self::assertFalse($guard->canManage($this->user(2, ['ROLE_KING'])));
        self::assertContains('ROLE_KING', $this->guard($this->user(1, ['ROLE_KING']))->assignableRoles());
    }

    public function testARoleAboveTheSuperAdminIsNeverGivenByBeingASuperAdmin(): void
    {
        $guard = $this->guard($this->user(1, ['ROLE_SUPER_ADMIN']), hierarchy: ['ROLE_ADMIN' => ['ROLE_USER'], 'ROLE_SUPER_ADMIN' => ['ROLE_ADMIN'], 'ROLE_GOD' => ['ROLE_SUPER_ADMIN']]);

        self::assertNotContains('ROLE_GOD', $guard->assignableRoles());
    }

    public function testTheRulesOfTheAssignmentSayWhoGivesWhat(): void
    {
        $rules = ['ROLE_ADMIN' => ['ROLE_ADMIN'], 'ROLE_SUPER_ADMIN' => ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN'], 'ROLE_KING' => ['ROLE_SUPER_ADMIN', 'ROLE_KING']];

        $admin = $this->guard($this->user(1, ['ROLE_ADMIN']), rules: $rules);
        self::assertSame(['ROLE_ADMIN'], $admin->assignableRoles());
        self::assertSame('ROLE_ADMIN', $admin->fixedRole());

        $super = $this->guard($this->user(1, ['ROLE_SUPER_ADMIN']), rules: $rules);
        self::assertSame(['ROLE_ADMIN', 'ROLE_SUPER_ADMIN'], $super->assignableRoles());
        self::assertNull($super->fixedRole());

        self::assertSame(['ROLE_SUPER_ADMIN', 'ROLE_KING'], $this->guard($this->user(1, ['ROLE_KING']), rules: $rules)->assignableRoles());
        self::assertSame([], $this->guard($this->user(1, []), rules: $rules)->assignableRoles());
    }

    public function testAnUnknownRoleOfTheDatabaseDoesNotLockItsUserForTheSuperAdmin(): void
    {
        $target = $this->user(2, ['ROLE_LEFT_OVER']);

        self::assertTrue($this->guard($this->user(1, ['ROLE_SUPER_ADMIN']))->canManage($target));
        self::assertFalse($this->guard($this->user(1, ['ROLE_ADMIN']))->canManage($target));
    }

    public function testOnlySuperAdminsSeeTheSuperAdminsInTheList(): void
    {
        $users = [$this->user(1, ['ROLE_ADMIN']), $this->user(2, ['ROLE_SUPER_ADMIN']), $this->user(3, ['ROLE_KING'])];

        self::assertSame([2, 3], $this->guard($users[0], $users)->hiddenUserIds());
        self::assertSame([], $this->guard($users[1], $users)->hiddenUserIds());
        self::assertSame([], $this->guard($users[2], $users)->hiddenUserIds());
    }

    public function testNobodySwitchesOffThemselvesTheLastSuperAdminOrWhoHasMore(): void
    {
        $admin = $this->user(1, ['ROLE_ADMIN']);
        $super = $this->user(2, ['ROLE_SUPER_ADMIN']);
        $other = $this->user(3, ['ROLE_ADMIN']);

        $guard = $this->guard($admin, [$admin, $super, $other]);
        self::assertTrue($guard->canToggle($other));
        self::assertFalse($guard->canToggle($admin));
        self::assertFalse($guard->canToggle($super));
        self::assertFalse($this->guard($super, [$super])->canToggle($super));
    }

    public function testTheLastSuperAdminAndOneselfCannotBeDeleted(): void
    {
        $self = $this->user(1, ['ROLE_SUPER_ADMIN']);
        $other = $this->user(2, ['ROLE_SUPER_ADMIN']);

        $alone = $this->guard($self, [$self]);
        self::assertTrue($alone->isSelf($self));
        self::assertTrue($alone->isLastSuperAdmin($self));
        self::assertFalse($alone->canDelete($self));

        $two = $this->guard($self, [$self, $other]);
        self::assertFalse($two->isLastSuperAdmin($other));
        self::assertTrue($two->canDelete($other));
        self::assertFalse($two->canDelete($self));

        // a disabled one does not count
        $other->setEnabled(false);
        self::assertTrue($two->isLastSuperAdmin($self));
    }

    public function testTheHandlerNarrowsTheRolesOfTheApplication(): void
    {
        $inner = $this->createStub(SecurityHandlerInterface::class);
        $inner->method('isGranted')->willReturn(true);
        $handler = new UserAdminSecurityHandler($inner, $this->guard($this->user(1, ['ROLE_ADMIN'])));
        $admin = $this->createStub(AdminInterface::class);

        self::assertFalse($handler->isGranted($admin, 'EDIT', $this->user(2, ['ROLE_SUPER_ADMIN'])));
        self::assertFalse($handler->isGranted($admin, 'DELETE', $this->user(1, ['ROLE_ADMIN'])));
        self::assertTrue($handler->isGranted($admin, 'DELETE', $this->user(2, ['ROLE_ADMIN'])));
        self::assertTrue($handler->isGranted($admin, 'LIST', $admin));
    }

    /**
     * @param list<string> $roles
     */
    private function user(int $id, array $roles): User
    {
        $user = new User();
        $user->setId($id)->setUsername('user' . $id)->setRoles($roles)->setEnabled(true);

        return $user;
    }

    /**
     * @param list<User>                       $users
     * @param null|array<string, list<string>> $hierarchy
     * @param array<string, list<string>>      $rules
     */
    private function guard(User $current, array $users = [], ?array $hierarchy = null, array $rules = []): UserAdminGuard
    {
        $hierarchy ??= self::HIERARCHY;
        $roleHierarchy = new RoleHierarchy($hierarchy);

        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn (mixed $role): bool => in_array($role, $roleHierarchy->getReachableRoleNames($current->getRoles()), true));

        $storage = new TokenStorage();
        $storage->setToken(new UsernamePasswordToken($current, 'admin', $current->getRoles()));

        $manager = $this->createStub(UserManagerInterface::class);
        $manager->method('findUsers')->willReturn($users);

        return new UserAdminGuard($checker, $storage, $roleHierarchy, $manager, $hierarchy, [], $rules);
    }
}
