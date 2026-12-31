<?php

namespace Hgabka\UserBundle\EventListener;

use Hgabka\UserBundle\Entity\PasswordLifecycleUserInterface;
use InvalidArgumentException;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;

/**
 * A user who has to change the password gets nothing else of the admin until it is done.
 */
#[AsEventListener(event: 'kernel.request', priority: 0)]
readonly class PasswordChangeRequiredListener
{
    public const string ROUTE = 'hg_user_password_change';

    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urlGenerator,
        private string $firewall,
        private string $logoutRoute,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if ($this->security->getFirewallConfig($request)?->getName() !== $this->firewall) {
            return;
        }

        // the second factor comes first: until then nobody is logged in
        if ($this->security->getToken() instanceof TwoFactorTokenInterface) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof PasswordLifecycleUserInterface || !$user->isPasswordChangeRequired()) {
            return;
        }

        // an admin looking around as someone else must not choose their password
        if ($this->security->getToken() instanceof SwitchUserToken) {
            return;
        }

        if (in_array($request->attributes->get('_route'), [self::ROUTE, $this->logoutRoute], true)) {
            return;
        }

        $event->setResponse($request->isXmlHttpRequest()
            ? new Response('', Response::HTTP_FORBIDDEN)
            : new RedirectResponse($this->urlGenerator->generate(self::ROUTE)));
    }
}
