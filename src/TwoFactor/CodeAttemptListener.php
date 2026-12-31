<?php

namespace Hgabka\UserBundle\TwoFactor;

use InvalidArgumentException;
use Scheb\TwoFactorBundle\Security\Http\Authenticator\Passport\Credentials\TwoFactorCodeCredentials;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A code has six digits only: who knows the password must not be able to try them all.
 */
readonly class CodeAttemptListener
{
    public function __construct(private RateLimiterFactory $limiter, private TranslatorInterface $translator)
    {
    }

    /**
     * Before the code is checked.
     *
     * @throws CustomUserMessageAuthenticationException
     * @throws InvalidArgumentException
     */
    #[AsEventListener(priority: 128)]
    public function onCheckPassport(CheckPassportEvent $event): void
    {
        $key = $this->key($event->getPassport(), $event->getAuthenticator());

        if (null !== $key && !$this->limiter->create($key)->consume()->isAccepted()) {
            throw new CustomUserMessageAuthenticationException($this->translator->trans('hg_user.two_factor.too_many_attempts'));
        }
    }

    #[AsEventListener]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $key = $this->key($event->getPassport(), $event->getAuthenticator());

        if (null !== $key) {
            $this->limiter->create($key)->reset();
        }
    }

    private function key(object $passport, object $authenticator): ?string
    {
        if (!$passport instanceof Passport || !$passport->hasBadge(TwoFactorCodeCredentials::class)) {
            return null;
        }

        $credentials = $passport->getBadge(TwoFactorCodeCredentials::class);
        $badge = $passport->getBadge(UserBadge::class);

        return $credentials instanceof TwoFactorCodeCredentials && $badge instanceof UserBadge
            ? $credentials->getTwoFactorToken()->getFirewallName() . ':' . $badge->getUserIdentifier()
            : null;
    }
}
