<?php

namespace Hgabka\UserBundle\Tests\Lock;

use DateTimeImmutable;
use Hgabka\UserBundle\Entity\LoginLockUserInterface;
use Hgabka\UserBundle\Event\AccountLockedEvent;
use Hgabka\UserBundle\Lock\LoginLock;
use Hgabka\UserBundle\Lock\LoginLockListener;
use Hgabka\UserBundle\Lock\LoginLockStore;
use Hgabka\UserBundle\Tests\Fixtures\AdminUser;
use Hgabka\UserBundle\Tests\Fixtures\FrontendUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * @coversNothing
 */
class LoginLockTest extends TestCase
{
    private MockClock $clock;

    private EventDispatcher $dispatcher;

    private int $locked = 0;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-30 12:00:00');
        $this->locked = 0;
        $this->dispatcher = new EventDispatcher();
        $this->dispatcher->addListener(AccountLockedEvent::class, function (): void {
            ++$this->locked;
        });
    }

    public function testTheAccountIsLockedAfterTooManyWrongPasswordsAndOnlyForAWhile(): void
    {
        $lock = $this->lock(3);
        $user = $this->user();

        $lock->failed($user);
        $lock->failed($user);
        self::assertNull($lock->lockedUntil($user));

        $lock->failed($user);
        self::assertSame('12:15', $lock->lockedUntil($user)?->format('H:i'));
        self::assertSame(1, $this->locked);

        $this->clock->modify('+16 minutes');
        self::assertNull($lock->lockedUntil($user));
        // the counting starts again
        $lock->failed($user);
        self::assertSame(1, $user->getFailedLogins());
    }

    public function testASuccessfulLoginAndAnAdministratorClearIt(): void
    {
        $lock = $this->lock(1);
        $user = $this->user();
        $lock->failed($user);

        $lock->unlock($user);

        self::assertNull($lock->lockedUntil($user));
        self::assertSame(0, $user->getFailedLogins());
        self::assertNull($user->getLastFailedLogin());
    }

    public function testAnotherKindOfUserCanHaveOtherNumbers(): void
    {
        $lock = $this->lock(1, [FrontendUser::class => ['max_attempts' => 2, 'lock_minutes' => null]]);
        // not a child of AbstractUser
        $frontend = new FrontendUser();

        $lock->failed($frontend);
        self::assertNull($lock->lockedUntil($frontend));
        $lock->failed($frontend);

        self::assertSame('12:15', $lock->lockedUntil($frontend)?->format('H:i'));
        self::assertSame(1, $lock->getMaxAttempts($this->user()));
    }

    public function testZeroAttemptsMeansNoLock(): void
    {
        $lock = $this->lock(0);
        $user = $this->user();
        $lock->failed($user);

        self::assertSame(0, $user->getFailedLogins());
        self::assertNull($lock->lockedUntil($user));
    }

    public function testTheListenerCountsWrongPasswordsAndRefusesALockedAccount(): void
    {
        $lock = $this->lock(1);
        $listener = new LoginLockListener($lock, new IdentityTranslator());
        $user = $this->user();
        $passport = new Passport(new UserBadge('anna', static fn (): AdminUser => $user), new PasswordCredentials('wrong'));
        $authenticator = $this->createStub(AuthenticatorInterface::class);

        $listener->onCheckPassport(new CheckPassportEvent($authenticator, $passport));
        $listener->onLoginFailure(new LoginFailureEvent(new BadCredentialsException(), $authenticator, new Request(), null, 'admin', $passport));
        self::assertSame(1, $user->getFailedLogins());

        $this->expectException(CustomUserMessageAccountStatusException::class);
        $listener->onCheckPassport(new CheckPassportEvent($authenticator, $passport));
    }

    private function user(): AdminUser
    {
        $user = new AdminUser();
        $user->setUsername('anna')->setEnabled(true);

        return $user;
    }

    /**
     * @param array<class-string, array{max_attempts: null|int, lock_minutes: null|int}> $overrides
     */
    private function lock(int $attempts, array $overrides = []): LoginLock
    {
        $store = $this->createStub(LoginLockStore::class);
        $store->method('save')->willReturnCallback(static function (LoginLockUserInterface $user, int $failed, ?DateTimeImmutable $last): void {
            $user->setFailedLogins($failed)->setLastFailedLogin($last);
        });

        return new LoginLock($store, $this->clock, $this->dispatcher, $attempts, 15, $overrides);
    }
}
