<?php

namespace Hgabka\UserBundle\EventListener;

use Hgabka\UserBundle\Entity\PasswordLifecycleUserInterface;
use Hgabka\UserBundle\TwoFactor\TwoFactorAreas;
use Hgabka\UserBundle\TwoFactor\TwoFactorUserInterface;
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
 * Where the second factor is required, a user without it gets nothing else until it is set up.
 */
#[AsEventListener(event: 'kernel.request', priority: 0)]
readonly class TwoFactorRequiredListener
{
    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urlGenerator,
        private TwoFactorAreas $areas,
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
        $area = $this->areas->byFirewall($this->security->getFirewallConfig($request)?->getName());
        if (null === $area || !$area->enabled || !$area->required) {
            return;
        }

        $token = $this->security->getToken();
        // in the middle of logging in, or an admin looking around as someone else
        if ($token instanceof TwoFactorTokenInterface || $token instanceof SwitchUserToken) {
            return;
        }

        $user = $token?->getUser();
        if (!$user instanceof TwoFactorUserInterface || $user->isTwoFactorEnabled()) {
            return;
        }

        // the temporary password is changed first
        if ($user instanceof PasswordLifecycleUserInterface && $user->isPasswordChangeRequired()) {
            return;
        }

        if (in_array($request->attributes->get('_route'), [$area->setupRoute, PasswordChangeRequiredListener::ROUTE], true)) {
            return;
        }

        $event->setResponse($request->isXmlHttpRequest()
            ? new Response('', Response::HTTP_FORBIDDEN)
            : new RedirectResponse($this->urlGenerator->generate($area->setupRoute)));
    }
}
