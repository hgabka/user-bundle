<?php

use Hgabka\UserBundle\Controller\PasswordChangeController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    // has to be behind the firewall of the admin
    $routes->add('hg_user_password_change', '/admin/password/change')
        ->controller(PasswordChangeController::class . '::change')
        ->methods(['GET', 'POST']);
};
