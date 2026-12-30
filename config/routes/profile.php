<?php

use Hgabka\UserBundle\Controller\ProfileController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    // has to be behind the firewall of the admin
    $routes->add('hg_user_profile', '/admin/profile')
        ->controller(ProfileController::class . '::edit')
        ->methods(['GET', 'POST']);
};
