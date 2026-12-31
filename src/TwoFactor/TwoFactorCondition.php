<?php

namespace Hgabka\UserBundle\TwoFactor;

use Scheb\TwoFactorBundle\Security\TwoFactor\AuthenticationContextInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Condition\TwoFactorConditionInterface;

/**
 * The switch of the configuration: with the area disabled no code is asked, even from those who have set it up.
 */
readonly class TwoFactorCondition implements TwoFactorConditionInterface
{
    public function __construct(private TwoFactorAreas $areas)
    {
    }

    public function shouldPerformTwoFactorAuthentication(AuthenticationContextInterface $context): bool
    {
        // a firewall that is none of ours is the business of the application
        $area = $this->areas->byFirewall($context->getFirewallName());

        return null === $area || $area->enabled;
    }
}
