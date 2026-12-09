<?php

declare(strict_types=1);

use ArchIM\RuntimeSymfonyBundle\Http\HealthController;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The kernel's health and readiness, imported by the application:
 *
 *     archim_runtime:
 *         resource: '@ArchIMRuntimeBundle/config/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add('archim_runtime_health', '/health')
        ->controller([HealthController::class, 'health'])
        ->methods(['GET'])
        ->defaults(HttpApi::DEFAULTS);
    $routes->add('archim_runtime_readiness', '/ready')
        ->controller([HealthController::class, 'readiness'])
        ->methods(['GET'])
        ->defaults(HttpApi::DEFAULTS);
};
