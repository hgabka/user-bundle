<?php

namespace Hgabka\UserBundle\Twig;

use Hgabka\UserBundle\TwoFactor\TwoFactorArea;
use Hgabka\UserBundle\TwoFactor\TwoFactorAreas;
use Hgabka\UserBundle\TwoFactor\TwoFactorUserInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Attribute\AsTwigFunction;

readonly class TwoFactorExtension
{
    public function __construct(
        private TwoFactorAreas $areas,
        private TokenStorageInterface $tokenStorage,
        private RouterInterface $router,
    ) {
    }

    /**
     * @return null|string the route of one's own second factor, if the user of the area can have one
     */
    #[AsTwigFunction('hg_user_two_factor_route')]
    public function setupRoute(string $areaName = TwoFactorArea::ADMIN): ?string
    {
        $area = $this->areas->get($areaName);
        if (null === $area || !$area->enabled || !$this->tokenStorage->getToken()?->getUser() instanceof TwoFactorUserInterface) {
            return null;
        }

        return null === $this->router->getRouteCollection()->get($area->setupRoute) ? null : $area->setupRoute;
    }

    /**
     * The layout of the page asking for the code.
     */
    #[AsTwigFunction('hg_user_two_factor_layout')]
    public function layout(string $firewall): string
    {
        return TwoFactorArea::ADMIN === $this->areas->byFirewall($firewall)?->name ? '@HgabkaUser/layout.html.twig' : '@HgabkaUser/Frontend/layout.html.twig';
    }
}
