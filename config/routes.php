<?php

use N445\IconsTypeBundle\Controller\IconsController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add('iconstype_sets', '/_icons-type/sets')
        ->controller([IconsController::class, 'sets'])
        ->methods(['GET']);

    $routes->add('iconstype_search', '/_icons-type/search')
        ->controller([IconsController::class, 'search'])
        ->methods(['GET']);

    $routes->add('iconstype_browse', '/_icons-type/browse')
        ->controller([IconsController::class, 'browse'])
        ->methods(['GET']);

    $routes->add('iconstype_svg', '/_icons-type/svg')
        ->controller([IconsController::class, 'svg'])
        ->methods(['GET']);
};
