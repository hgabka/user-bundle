<?php

namespace Hgabka\UserBundle\Twig;

use Symfony\Component\Routing\RouterInterface;
use Twig\Attribute\AsTwigFunction;

readonly class ProfileMenuExtension
{
    public function __construct(private RouterInterface $router)
    {
    }

    #[AsTwigFunction('hg_user_has_profile')]
    public function hasProfile(): bool
    {
        return null !== $this->router->getRouteCollection()->get('hg_user_profile');
    }
}
