<?php

namespace Hgabka\UserBundle\Tests\Reset;

use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Model\UserManagerInterface;
use Hgabka\UserBundle\Reset\PasswordResetter;
use Hgabka\UserBundle\Reset\ResetNotifierInterface;
use Hgabka\UserBundle\Security\PasswordManager;
use Hgabka\UserBundle\Security\PasswordPolicy;
use Hgabka\UserBundle\Security\Sha1PasswordHasher;
use Hgabka\UserBundle\Tests\Fixtures\LifecycleUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @coversNothing
 */
class PasswordResetterTest extends TestCase
{
    private LifecycleUser $user;

    private MockClock $clock;

    /** @var list<string> */
    private array $sent = [];

    private UserManagerInterface $users;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-01-01 12:00:00');
        $this->user = new LifecycleUser()->setEmail('anna@example.com')->setUsername('anna')->setEnabled(true)->setPassword(sha1('old-password-1'));
    }

    public function testTheLinkWorksOnceAndOnlyItsHashIsStored(): void
    {
        $resetter = $this->resetter();
        $resetter->request('anna', 'hu');

        $this->assertCount(1, $this->sent);
        $this->assertStringStartsWith('https://example.com/resetting/', $this->sent[0]);
        $token = substr($this->sent[0], strrpos($this->sent[0], '/') + 1);
        $this->assertSame(hash('sha256', $token), $this->user->getConfirmationToken());
        $this->assertSame($this->user, $resetter->findUser($token));

        $this->user->setPasswordChangeRequired(true);
        $this->manager()->change($this->user, 'a-brand-new-password');

        $this->assertNull($resetter->findUser($token));
        $this->assertFalse($this->user->isPasswordChangeRequired());
    }

    public function testTheLinkExpiresAndIsNotSentTooOften(): void
    {
        $resetter = $this->resetter();
        $resetter->request('anna', 'hu');
        $resetter->request('anna', 'hu');
        $this->assertCount(1, $this->sent);

        $token = substr($this->sent[0], strrpos($this->sent[0], '/') + 1);
        $this->clock->modify('+61 minutes');
        $this->assertNull($resetter->findUser($token));

        $resetter->request('anna', 'hu');
        $this->assertCount(2, $this->sent);
    }

    public function testNothingForDisabledOrUnknownUsers(): void
    {
        $this->user->setEnabled(false);
        $this->resetter()->request('anna', 'hu');
        $this->resetter()->request('nobody', 'hu');

        $this->assertSame([], $this->sent);
    }

    public function testWithoutConfiguredHostNothingIsSentOutsideDebug(): void
    {
        $this->resetter(null)->request('anna', 'hu');

        $this->assertSame([], $this->sent);
        $this->assertNull($this->user->getConfirmationToken());
    }

    public function testTemporaryPasswordsAndTheRules(): void
    {
        $manager = $this->manager();
        $password = $manager->generate();
        $this->assertSame(16, strlen($password));

        $manager->setTemporary($this->user, $password);
        $this->assertTrue($this->user->isPasswordChangeRequired());
        $this->assertSame('2026-01-08 12:00', $this->user->getTemporaryPasswordExpiresAt()?->format('Y-m-d H:i'));
        $this->assertSame(['hg_user.password.same_as_current'], $manager->validate($this->user, $password));
        $this->assertSame(['hg_user.password.violation.length'], $manager->validate($this->user, 'short'));
        $this->assertSame([], $manager->validate($this->user, 'long-enough-password'));
    }

    public function testGeneratedPasswordsMeetTheStrictestRules(): void
    {
        $users = $this->createStub(UserManagerInterface::class);

        foreach ([new PasswordPolicy(20, true, true, true, true), new PasswordPolicy(8, true, true, true, true, '§€')] as $policy) {
            $manager = new PasswordManager($users, new PasswordHasherFactory([]), $this->clock, new EventDispatcher(), $policy, 7);

            for ($i = 0; $i < 50; ++$i) {
                $this->assertSame([], $policy->getViolations($manager->generate()));
            }
        }
    }

    private function manager(): PasswordManager
    {
        $users = $this->createStub(UserManagerInterface::class);
        // what the real one does: hash the plain password
        $users->method('updateUser')->willReturnCallback(static function (AbstractUser $user): void {
            if (null !== $user->getPlainPassword()) {
                $user->setPassword(sha1($user->getPlainPassword()))->eraseCredentials();
            }
        });
        $users->method('getClass')->willReturn(LifecycleUser::class);
        $users->method('findUserByUsernameOrEmail')->willReturnCallback(fn (string $id): ?LifecycleUser => 'anna' === $id ? $this->user : null);
        $users->method('findUserByConfirmationToken')->willReturnCallback(fn (string $hash): ?LifecycleUser => $hash === $this->user->getConfirmationToken() ? $this->user : null);
        $this->users = $users;

        return new PasswordManager($users, new PasswordHasherFactory([AbstractUser::class => new Sha1PasswordHasher()]), $this->clock, new EventDispatcher(), new PasswordPolicy(12), 7);
    }

    private function resetter(?string $baseUrl = 'https://example.com/anything'): PasswordResetter
    {
        $this->manager();
        $notifier = $this->createStub(ResetNotifierInterface::class);
        $notifier->method('notify')->willReturnCallback(function (AbstractUser $user, string $url): void {
            $this->sent[] = $url;
        });
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $name, array $parameters): string => '/resetting/' . $parameters['token']);

        return new PasswordResetter($this->users, $notifier, $urls, $this->clock, new EventDispatcher(), new NullLogger(), $baseUrl, false, 60);
    }
}
