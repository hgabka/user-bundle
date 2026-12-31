<?php

namespace Hgabka\UserBundle\Security;

use DateMalformedStringException;
use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Entity\LoginLockUserInterface;
use Hgabka\UserBundle\Entity\PasswordLifecycleUserInterface;
use Hgabka\UserBundle\Event\PasswordChangedEvent;
use Hgabka\UserBundle\Model\UserManagerInterface;
use LogicException;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Random\RandomException;
use RuntimeException;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\LegacyPasswordHasherInterface;

/**
 * Changing passwords, temporary passwords and the rules of the new ones.
 */
readonly class PasswordManager
{
    /** one of each kind gets into every generated password, without look-alike characters */
    private const array ALPHABETS = ['abcdefghijkmnpqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '!?-_+='];

    private const int SPECIAL = 3;

    private const int GENERATED_LENGTH = 16;

    public function __construct(
        private UserManagerInterface $userManager,
        private PasswordHasherFactoryInterface $hasherFactory,
        private ClockInterface $clock,
        private EventDispatcherInterface $eventDispatcher,
        private PasswordPolicy $policy,
        private int $temporaryLifetimeDays,
    ) {
    }

    public function getPolicy(): PasswordPolicy
    {
        return $this->policy;
    }

    /**
     * @throws RandomException
     */
    public function generate(): string
    {
        $alphabets = array_map(mb_str_split(...), self::ALPHABETS);
        $alphabets[self::SPECIAL] = $this->policy->getSpecialCharacters() ?: $alphabets[self::SPECIAL];
        $all = array_merge(...$alphabets);
        $length = max(self::GENERATED_LENGTH, $this->policy->getMinLength());

        $characters = array_map(static fn (array $alphabet): string => $alphabet[random_int(0, count($alphabet) - 1)], $alphabets);
        while (count($characters) < $length) {
            $characters[] = $all[random_int(0, count($all) - 1)];
        }

        // the guaranteed ones must not be always at the front
        for ($i = count($characters) - 1; $i > 0; --$i) {
            $j = random_int(0, $i);
            [$characters[$i], $characters[$j]] = [$characters[$j], $characters[$i]];
        }

        return implode('', $characters);
    }

    /**
     * @throws RuntimeException
     */
    public function isCurrentPassword(AbstractUser $user, string $plainPassword): bool
    {
        $hash = (string) $user->getPassword();
        if ('' === $hash) {
            return false;
        }

        $hasher = $this->hasherFactory->getPasswordHasher($user);

        return $hasher instanceof LegacyPasswordHasherInterface
            ? $hasher->verify($hash, $plainPassword, $user->getSalt())
            : $hasher->verify($hash, $plainPassword);
    }

    /**
     * @throws RuntimeException
     *
     * @return list<string> the translation keys of the problems with a password the user has chosen
     */
    public function validate(AbstractUser $user, string $plainPassword): array
    {
        $errors = array_map(fn (string $rule): string => 'hg_user.password.violation.' . $this->policy->getTranslationName($rule), $this->policy->getViolations($plainPassword));

        if ($this->isCurrentPassword($user, $plainPassword)) {
            $errors[] = 'hg_user.password.same_as_current';
        }

        return $errors;
    }

    /**
     * The password chosen by the user: nothing is left to be changed, an earlier reset link stops working.
     */
    public function change(AbstractUser $user, string $plainPassword): void
    {
        if ($user instanceof PasswordLifecycleUserInterface) {
            $user->setPasswordChangeRequired(false);
            $user->setTemporaryPasswordExpiresAt(null);
        }

        $this->save($user, $plainPassword);
        $this->eventDispatcher->dispatch(new PasswordChangedEvent($user));
    }

    /**
     * A password given by someone else: it has to be changed at the first login, and it expires.
     *
     * @throws LogicException
     * @throws DateMalformedStringException
     */
    public function setTemporary(AbstractUser $user, string $plainPassword): void
    {
        if (!$user instanceof PasswordLifecycleUserInterface) {
            throw new LogicException(sprintf('"%s" has to implement "%s" to get temporary passwords.', $user::class, PasswordLifecycleUserInterface::class));
        }

        $user->setPasswordChangeRequired(true);
        $user->setTemporaryPasswordExpiresAt($this->temporaryLifetimeDays > 0 ? $this->clock->now()->modify('+' . $this->temporaryLifetimeDays . ' days') : null);

        $this->save($user, $plainPassword);
        $this->eventDispatcher->dispatch(new PasswordChangedEvent($user, true));
    }

    private function save(AbstractUser $user, string $plainPassword): void
    {
        $user->setConfirmationToken(null);
        // a new password ends a lock of the wrong ones
        if ($user instanceof LoginLockUserInterface) {
            $user->setFailedLogins(0)->setLastFailedLogin(null);
        }
        $user->setPlainPassword($plainPassword);
        $this->userManager->updateUser($user);
    }
}
