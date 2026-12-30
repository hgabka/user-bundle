<?php

use Hgabka\UserBundle\Command\ActivateUserCommand;
use Hgabka\UserBundle\Command\ChangePasswordCommand;
use Hgabka\UserBundle\Command\CreateUserCommand;
use Hgabka\UserBundle\Command\DeactivateUserCommand;
use Hgabka\UserBundle\Command\DemoteUserCommand;
use Hgabka\UserBundle\Command\PromoteUserCommand;
use Hgabka\UserBundle\Form\AdminLoginForm;
use Hgabka\UserBundle\Model\UserManager;
use Hgabka\UserBundle\Model\UserManagerInterface;
use Hgabka\UserBundle\Security\Sha1PasswordHasher;
use Hgabka\UserBundle\Security\UserChecker;
use Hgabka\UserBundle\Util\PasswordUpdater;
use Hgabka\UserBundle\Util\PasswordUpdaterInterface;
use Hgabka\UserBundle\Util\UserManipulator;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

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

    $services->set(CreateUserCommand::class);
    $services->set(PromoteUserCommand::class);
    $services->set(DemoteUserCommand::class);
    $services->set(ChangePasswordCommand::class);
    $services->set(ActivateUserCommand::class);
    $services->set(DeactivateUserCommand::class);
};
