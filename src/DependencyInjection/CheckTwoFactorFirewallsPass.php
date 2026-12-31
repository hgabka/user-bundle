<?php

namespace Hgabka\UserBundle\DependencyInjection;

use LogicException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * An enabled second factor that nothing asks for would go unnoticed: the build fails instead.
 */
readonly class CheckTwoFactorFirewallsPass implements CompilerPassInterface
{
    public const string PARAMETER = 'hgabka_user.two_factor.firewalls';

    /**
     * @throws LogicException
     */
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter(self::PARAMETER)) {
            return;
        }

        foreach ((array) $container->getParameter(self::PARAMETER) as $firewall) {
            if (!$container->hasDefinition('security.authenticator.two_factor.' . $firewall)) {
                throw new LogicException(sprintf('hgabka_user.two_factor is enabled for the "%1$s" firewall, but it has no "two_factor" key: add security.firewalls.%1$s.two_factor to security.yaml.', $firewall));
            }
        }
    }
}
