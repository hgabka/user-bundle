<?php

use Hgabka\UserBundle\Controller\TwoFactorController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    // all have to be behind the firewall of the admin
    $routes->add('hg_user_two_factor', '/admin/two-factor')
        ->controller(TwoFactorController::class . '::manage')
        ->defaults(['_hg_area' => 'admin'])
        ->methods(['GET', 'POST']);
    // the code asked for at login: auth_form_path and check_path of the firewall
    $routes->add('hg_user_2fa_login', '/admin/2fa')->controller('scheb_two_factor.form_controller::form');
    $routes->add('hg_user_2fa_check', '/admin/2fa_check')->methods(['POST']);
};
