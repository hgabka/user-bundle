<?php

use Hgabka\UserBundle\Command\ActivateUserCommand;
use Hgabka\UserBundle\Command\ChangePasswordCommand;
use Hgabka\UserBundle\Command\CreateUserCommand;
use Hgabka\UserBundle\Command\DeactivateUserCommand;
use Hgabka\UserBundle\Command\DemoteUserCommand;
use Hgabka\UserBundle\Command\PromoteUserCommand;
use Hgabka\UserBundle\Controller\PasswordChangeController;
use Hgabka\UserBundle\Controller\ProfileController;
use Hgabka\UserBundle\Controller\ResettingController;
use Hgabka\UserBundle\EventListener\PasswordChangeRequiredListener;
use Hgabka\UserBundle\Form\AdminLoginForm;
use Hgabka\UserBundle\Form\NewPasswordType;
use Hgabka\UserBundle\Form\ProfileType;
use Hgabka\UserBundle\Form\ResetRequestType;
use Hgabka\UserBundle\Lock\LoginLock;
use Hgabka\UserBundle\Lock\LoginLockStore;
use Hgabka\UserBundle\Model\UserManager;
use Hgabka\UserBundle\Model\UserManagerInterface;
use Hgabka\UserBundle\Reset\DeferredResetRequests;
use Hgabka\UserBundle\Reset\PasswordResetter;
use Hgabka\UserBundle\Security\PasswordManager;
use Hgabka\UserBundle\Security\PasswordPolicy;
use Hgabka\UserBundle\Security\Sha1PasswordHasher;
use Hgabka\UserBundle\Security\UserChecker;
use Hgabka\UserBundle\Util\PasswordUpdater;
use Hgabka\UserBundle\Util\PasswordUpdaterInterface;
use Hgabka\UserBundle\Util\UserManipulator;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->autowire()->autoconfigure();

    $services->set(PasswordUpdater::class);
    $services->alias(PasswordUpdaterInterface::class, PasswordUpdater::class);

    $services->set(UserManager::class)->arg('$userClass', '%hgabka_user.user_class%');
    $services->alias(UserManagerInterface::class, UserManager::class);
    $services->set(UserManipulator::class);

    // referred to by their class name in security.yaml
    $services->set(UserChecker::class);
    $services->set(Sha1PasswordHasher::class);

    $services->set(AdminLoginForm::class);
    $services->set(NewPasswordType::class);
    $services->set(ResetRequestType::class);

    $services->set(LoginLockStore::class);
    $services->set(LoginLock::class);
    $services->set(PasswordPolicy::class);
    $services->set(PasswordManager::class);
    $services->set(PasswordChangeRequiredListener::class);
    $services->set(PasswordChangeController::class)->tag('controller.service_arguments');
    $services->set(ProfileType::class);
    $services->set(ProfileController::class)->tag('controller.service_arguments');

    $services->set('hgabka_user.reset_limiter', RateLimiterFactory::class)
        ->args([[], inline_service(CacheStorage::class)->args([service('cache.app')])]);
    $services->set(PasswordResetter::class)->arg('$debug', '%kernel.debug%');
    $services->set(DeferredResetRequests::class);
    $services->set(ResettingController::class)
        ->arg('$limiter', service('hgabka_user.reset_limiter'))
        ->tag('controller.service_arguments');

    $services->set(CreateUserCommand::class);
    $services->set(PromoteUserCommand::class);
    $services->set(DemoteUserCommand::class);
    $services->set(ChangePasswordCommand::class);
    $services->set(ActivateUserCommand::class);
    $services->set(DeactivateUserCommand::class);
};
