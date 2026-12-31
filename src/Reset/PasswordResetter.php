<?php

namespace Hgabka\UserBundle\Reset;

use DateMalformedStringException;
use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Entity\PasswordResetUserInterface;
use Hgabka\UserBundle\Event\PasswordResetRequestedEvent;
use Hgabka\UserBundle\Model\UserManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Random\RandomException;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The forgotten password: a random, one-time, expiring token of which only the hash is stored.
 */
readonly class PasswordResetter
{
    public const string ROUTE = 'hg_user_resetting_reset';

    /** one user gets at most one e-mail in this time */
    private const int RESEND_AFTER_MINUTES = 5;

    public function __construct(
        private readonly UserManagerInterface $userManager,
        private readonly ResetNotifierInterface $notifier,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ClockInterface $clock,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly LoggerInterface $logger,
        private readonly ?string $baseUrl,
        private readonly bool $debug,
        private readonly int $lifetimeMinutes,
    ) {
    }

    public function getLifetimeMinutes(): int
    {
        return $this->lifetimeMinutes;
    }

    public function isSupported(): bool
    {
        return is_a($this->userManager->getClass(), PasswordResetUserInterface::class, true);
    }

    /**
     * @throws RandomException
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    public function request(string $usernameOrEmail, string $locale): void
    {
        $user = $this->userManager->findUserByUsernameOrEmail($usernameOrEmail);
        if (!$user instanceof AbstractUser || !$user instanceof PasswordResetUserInterface || !$user->isEnabled() || null === $user->getEmail()) {
            return;
        }

        $now = $this->clock->now();
        $last = $user->getPasswordRequestedAt();
        if (null !== $user->getConfirmationToken() && null !== $last && $last > $now->modify('-' . self::RESEND_AFTER_MINUTES . ' minutes')) {
            return;
        }

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $url = $this->url($token);
        if (null === $url) {
            $this->logger->error('No password reset e-mail: set hgabka_user.reset.base_url (or the DEFAULT_URI environment variable).');

            return;
        }

        $user->setConfirmationToken($this->hash($token));
        $user->setPasswordRequestedAt($now);
        $this->userManager->updateUser($user);

        $this->notifier->notify($user, $url, $locale);
        $this->eventDispatcher->dispatch(new PasswordResetRequestedEvent($user));
    }

    /**
     * @throws DateMalformedStringException
     */
    public function findUser(string $token): ?AbstractUser
    {
        $user = $this->userManager->findUserByConfirmationToken($this->hash($token));
        if (!$user instanceof AbstractUser || !$user instanceof PasswordResetUserInterface || !$user->isEnabled()) {
            return null;
        }

        $requestedAt = $user->getPasswordRequestedAt();

        return null !== $requestedAt && $requestedAt > $this->clock->now()->modify('-' . $this->lifetimeMinutes . ' minutes') ? $user : null;
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The host comes from the configuration: the Host header of the request is written by the visitor,
     * who could make the e-mail of someone else point to their own server.
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    private function url(string $token): ?string
    {
        $parameters = ['token' => $token];
        $base = parse_url((string) $this->baseUrl);

        if (!isset($base['scheme'], $base['host'])) {
            return $this->debug ? $this->urlGenerator->generate(self::ROUTE, $parameters, UrlGeneratorInterface::ABSOLUTE_URL) : null;
        }

        return $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '')
            . $this->urlGenerator->generate(self::ROUTE, $parameters);
    }
}
