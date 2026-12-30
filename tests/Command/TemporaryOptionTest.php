<?php

namespace Hgabka\UserBundle\Tests\Command;

use Hgabka\UserBundle\Command\ChangePasswordCommand;
use Hgabka\UserBundle\Command\CreateUserCommand;
use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Security\PasswordManager;
use Hgabka\UserBundle\Security\PasswordPolicy;
use Hgabka\UserBundle\Tests\Fixtures\InMemoryUserManager;
use Hgabka\UserBundle\Util\PasswordUpdater;
use Hgabka\UserBundle\Util\UserManipulator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;

/**
 * @coversNothing
 */
class TemporaryOptionTest extends TestCase
{
    public function testCreateAndChangeWithTheOption(): void
    {
        InMemoryUserManager::$users = [];
        $hashers = new PasswordHasherFactory([AbstractUser::class => ['algorithm' => 'plaintext']]);
        $users = new InMemoryUserManager(new PasswordUpdater($hashers));
        $manipulator = new UserManipulator($users, new PasswordManager($users, $hashers, new MockClock(), new EventDispatcher(), new PasswordPolicy(), 7));

        new CommandTester(new CreateUserCommand($manipulator))->execute(['username' => 'anna', 'email' => 'anna@example.com', 'password' => 'first', '--temporary' => true]);
        $user = InMemoryUserManager::$users['anna'];
        $this->assertTrue($user->isPasswordChangeRequired());
        $this->assertNotNull($user->getTemporaryPasswordExpiresAt());

        $change = new CommandTester(new ChangePasswordCommand($manipulator));
        $change->execute(['username' => 'anna', 'password' => 'second']);
        $this->assertFalse($user->isPasswordChangeRequired());
        $this->assertNull($user->getTemporaryPasswordExpiresAt());

        $change->execute(['username' => 'anna', 'password' => 'third', '--temporary' => true]);
        $this->assertTrue($user->isPasswordChangeRequired());
        $this->assertSame('third', $user->getPassword());
    }
}
