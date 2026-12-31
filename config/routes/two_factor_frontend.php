<?php

use Hgabka\UserBundle\Controller\TwoFactorController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    // all have to be behind the firewall of the frontend
    $routes->add('hg_user_frontend_two_factor', '/two-factor')
        ->controller(TwoFactorController::class . '::manage')
        ->defaults(['_hg_area' => 'frontend'])
        ->methods(['GET', 'POST']);
    $routes->add('hg_user_frontend_2fa_login', '/2fa')->controller('scheb_two_factor.form_controller::form');
    $routes->add('hg_user_frontend_2fa_check', '/2fa_check')->methods(['POST']);
};
