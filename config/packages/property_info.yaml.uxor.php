<?php

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $config, ContainerBuilder $container): void {
    if (\Composer\InstalledVersions::isInstalled('symfony/property-info', in_array($config->env(), ['dev', 'test'], true))) {
        $config->import('property_info.yaml.dist', 'yaml');
    }
};
