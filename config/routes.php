<?php

declare(strict_types=1);

use Stijnhau\SignInHistoryBundle\Controller\DeviceCheckController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Where assets/device_check.js sends the device's fingerprint, e.g.
 *
 * stijnhau_sign_in_history:
 *     resource: '@StijnhauSignInHistoryBundle/config/routes.php'
 *     prefix: /security
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(DeviceCheckController::ROUTE, '/device-check')
        ->controller(DeviceCheckController::class)
        ->methods(['POST'])
        ->format('json');
};
