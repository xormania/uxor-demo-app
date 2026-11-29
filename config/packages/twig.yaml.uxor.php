<?php

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $config, ContainerBuilder $container): void {
    if (array_intersect(['Symfony\\Bundle\\TwigBundle\\TwigBundle'], $container->getParameter('kernel.bundles'))) {
        $config->import('twig.yaml.dist', 'yaml');
    }
};
