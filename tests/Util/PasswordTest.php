<?php

namespace Hgabka\UserBundle\Tests\Util;

use Hgabka\UserBundle\Security\Sha1PasswordHasher;
use Hgabka\UserBundle\Tests\Fixtures\User;
use Hgabka\UserBundle\Util\PasswordUpdater;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;

/**
 * @coversNothing
 */
class PasswordTest extends TestCase
{
    public function testPasswordIsHashedAndCredentialsErased(): void
    {
        $user = new User()->setPlainPassword('secret');
        $factory = new PasswordHasherFactory([User::class => new Sha1PasswordHasher()]);

        new PasswordUpdater($factory)->hashPassword($user);

        $this->assertSame(sha1('secret'), $user->getPassword());
        $this->assertNull($user->getPlainPassword());
    }

    #[DataProvider('emptyPasswords')]
    public function testEmptyPlainPasswordKeepsTheHash(?string $plain): void
    {
        $user = new User()->setPassword('old')->setPlainPassword($plain);

        new PasswordUpdater(new PasswordHasherFactory([]))->hashPassword($user);

        $this->assertSame('old', $user->getPassword());
    }

    public static function emptyPasswords(): array
    {
        return [[null], ['']];
    }

    public function testLegacySha1(): void
    {
        $hasher = new Sha1PasswordHasher();

        $this->assertTrue($hasher->verify(sha1('saltsecret'), 'secret', 'salt'));
        $this->assertFalse($hasher->verify(sha1('saltsecret'), 'other', 'salt'));
        $this->assertTrue($hasher->needsRehash('anything'));
    }
}
