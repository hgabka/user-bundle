<?php

use Hgabka\UserBundle\Command\DisableTwoFactorCommand;
use Hgabka\UserBundle\Controller\TwoFactorController;
use Hgabka\UserBundle\EventListener\TwoFactorRequiredListener;
use Hgabka\UserBundle\Form\CurrentPasswordType;
use Hgabka\UserBundle\Form\TwoFactorEnableType;
use Hgabka\UserBundle\TwoFactor\CodeAttemptListener;
use Hgabka\UserBundle\TwoFactor\TwoFactorCondition;
use Hgabka\UserBundle\TwoFactor\TwoFactorManager;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

// only with scheb/2fa-bundle registered
return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->autowire()->autoconfigure();

    $services->set(TwoFactorCondition::class);
    $services->set(TwoFactorManager::class)->arg('$persister', service('scheb_two_factor.persister'));

    $services->set('hgabka_user.two_factor_limiter', RateLimiterFactory::class)
        ->autowire(false)
        ->autoconfigure(false)
        ->args([
            ['id' => 'hg_user_two_factor', 'policy' => 'sliding_window', 'limit' => 5, 'interval' => '5 minutes'],
            inline_service(CacheStorage::class)->args([service('cache.app')]),
        ]);
    $services->set(CodeAttemptListener::class)->arg('$limiter', service('hgabka_user.two_factor_limiter'));

    $services->set(TwoFactorRequiredListener::class);
    $services->set(TwoFactorEnableType::class);
    $services->set(CurrentPasswordType::class);
    $services->set(TwoFactorController::class)->tag('controller.service_arguments');
    $services->set(DisableTwoFactorCommand::class);
};
