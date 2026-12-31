<?php

namespace Hgabka\UserBundle\Lock;

use DateMalformedStringException;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\Mapping\MappingException;
use Hgabka\UserBundle\Entity\LoginLockUserInterface;
use Hgabka\UserBundle\Event\AccountLockedEvent;
use Hgabka\UserBundle\Event\AccountUnlockedEvent;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * After so many wrong passwords the account (not the address they came from) is locked for a while. The numbers can be
 * other for a class or an interface of users (e.g. those of the frontend).
 */
readonly class LoginLock
{
    /**
     * @param array<class-string, array{max_attempts: null|int, lock_minutes: null|int}> $overrides the first that the
     *                                                                                              user is an instance of
     */
    public function __construct(
        private LoginLockStore $store,
        private ClockInterface $clock,
        private EventDispatcherInterface $eventDispatcher,
        private int $maxAttempts,
        private int $lockMinutes,
        private array $overrides = [],
    ) {
    }

    /**
     * null: not locked
     *
     * @throws DateMalformedStringException
     */
    public function lockedUntil(object $user): ?DateTimeImmutable
    {
        $maxAttempts = $this->getMaxAttempts($user);
        if (0 === $maxAttempts || !$user instanceof LoginLockUserInterface || $user->getFailedLogins() < $maxAttempts) {
            return null;
        }

        $until = $user->getLastFailedLogin()?->modify('+' . $this->getLockMinutes($user) . ' minutes');

        return null !== $until && $until > $this->clock->now() ? $until : null;
    }

    public function getMaxAttempts(object $user): int
    {
        return $this->override($user, 'max_attempts') ?? $this->maxAttempts;
    }

    public function getLockMinutes(object $user): int
    {
        return $this->override($user, 'lock_minutes') ?? $this->lockMinutes;
    }

    /**
     * @throws DateMalformedStringException
     * @throws Exception
     * @throws MappingException
     */
    public function failed(LoginLockUserInterface $user): void
    {
        $maxAttempts = $this->getMaxAttempts($user);
        if (0 === $maxAttempts) {
            return;
        }

        // an expired lock starts the counting again
        $expired = $user->getFailedLogins() >= $maxAttempts && null === $this->lockedUntil($user);
        $failed = ($expired ? 0 : $user->getFailedLogins()) + 1;
        $this->store->save($user, $failed, $this->clock->now());

        if ($failed === $maxAttempts) {
            $this->eventDispatcher->dispatch(new AccountLockedEvent($user));
        }
    }

    /**
     * after a successful login
     *
     * @throws Exception
     * @throws MappingException
     */
    public function reset(object $user): void
    {
        if ($user instanceof LoginLockUserInterface && ($user->getFailedLogins() > 0 || null !== $user->getLastFailedLogin())) {
            $this->store->save($user, 0, null);
        }
    }

    /**
     * by an administrator
     *
     * @throws Exception
     * @throws MappingException
     */
    public function unlock(object $user): void
    {
        $this->reset($user);
        $this->eventDispatcher->dispatch(new AccountUnlockedEvent($user));
    }

    private function override(object $user, string $key): ?int
    {
        foreach ($this->overrides as $class => $values) {
            if ($user instanceof $class) {
                return $values[$key];
            }
        }

        return null;
    }
}
