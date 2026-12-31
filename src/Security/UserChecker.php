<?php

namespace Hgabka\UserBundle\Security;

use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Entity\PasswordLifecycleUserInterface;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class UserChecker implements UserCheckerInterface
{
    public function __construct(private TranslatorInterface $translator, private ClockInterface $clock = new NativeClock())
    {
    }

    /**
     * @throws InvalidArgumentException
     * @throws CustomUserMessageAccountStatusException
     */
    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof AbstractUser) {
            return;
        }

        if (!$user->isEnabled()) {
            // the message passed to this exception is meant to be displayed to the user
            throw new CustomUserMessageAccountStatusException($this->translator->trans('hg_user.security.error_not_enabled'));
        }
    }

    /**
     * Runs after the password was accepted: only its owner learns that it has expired.
     *
     * @throws CustomUserMessageAccountStatusException
     * @throws InvalidArgumentException
     */
    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if (!$user instanceof PasswordLifecycleUserInterface || !$user->isPasswordChangeRequired()) {
            return;
        }

        $expiresAt = $user->getTemporaryPasswordExpiresAt();
        if (null !== $expiresAt && $expiresAt <= $this->clock->now()) {
            throw new CustomUserMessageAccountStatusException($this->translator->trans('hg_user.security.error_temporary_expired'));
        }
    }
}
