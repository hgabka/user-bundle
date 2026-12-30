<?php

use Hgabka\UserBundle\Controller\ResettingController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    // both have to be public
    $routes->add('hg_user_resetting_request', '/resetting')
        ->controller(ResettingController::class . '::request')
        ->methods(['GET', 'POST']);
    $routes->add('hg_user_resetting_reset', '/resetting/{token}')
        ->controller(ResettingController::class . '::reset')
        ->requirements(['token' => '[A-Za-z0-9_\-]{43}'])
        ->methods(['GET', 'POST']);
};
