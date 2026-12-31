<?php

namespace Hgabka\UserBundle\Lock;

use DateMalformedStringException;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\Mapping\MappingException;
use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Entity\LoginLockUserInterface;
use InvalidArgumentException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Only the logins with a password count.
 */
readonly class LoginLockListener
{
    public function __construct(private LoginLock $lock, private TranslatorInterface $translator)
    {
    }

    /**
     * Before the password is checked: a locked account does not tell whether it was the right one.
     *
     * @throws CustomUserMessageAccountStatusException
     * @throws InvalidArgumentException
     * @throws DateMalformedStringException
     */
    #[AsEventListener(priority: 128)]
    public function onCheckPassport(CheckPassportEvent $event): void
    {
        $user = $this->passwordUser($event->getPassport());

        if (null !== $user && null !== $this->lock->lockedUntil($user)) {
            // '%locked%' tells a login page or an AJAX handler that the text is about the lock
            throw new CustomUserMessageAccountStatusException($this->translator->trans('hg_user.security.error_locked', ['%minutes%' => $this->lock->getLockMinutes($user)]), ['%locked%' => '1']);
        }
    }

    /**
     * @throws DateMalformedStringException
     * @throws Exception
     * @throws MappingException
     */
    #[AsEventListener]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        // a wrong password only: not a form token, and not an account that is locked already
        if (!$event->getException() instanceof BadCredentialsException) {
            return;
        }

        $user = $this->passwordUser($event->getPassport());
        // a disabled account is not counted: it cannot be got into anyway
        if (null !== $user && (!$user instanceof AbstractUser || $user->isEnabled())) {
            $this->lock->failed($user);
        }
    }

    /**
     * @throws Exception
     * @throws MappingException
     */
    #[AsEventListener]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $this->passwordUser($event->getPassport());
        if (null !== $user) {
            $this->lock->reset($user);
        }
    }

    private function passwordUser(?object $passport): ?LoginLockUserInterface
    {
        if (!$passport instanceof Passport || !$passport->hasBadge(PasswordCredentials::class) || !$passport->hasBadge(UserBadge::class)) {
            return null;
        }

        try {
            $user = $passport->getUser();
        } catch (AuthenticationException) {
            // no such user
            return null;
        }

        return $user instanceof LoginLockUserInterface ? $user : null;
    }
}
