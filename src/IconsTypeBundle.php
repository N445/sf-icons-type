<?php

namespace N445\IconsTypeBundle;

use N445\IconsTypeBundle\Controller\IconsController;
use N445\IconsTypeBundle\Form\IconSearchType;
use N445\IconsTypeBundle\Iconify\FontScopeSigner;
use N445\IconsTypeBundle\Iconify\IconifyClient;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

final class IconsTypeBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('stimulus')->defaultTrue()->end()
            ->end();
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();

        $services->set(IconifyClient::class)
            ->args([service('http_client'), service('cache.app')]);

        $services->set(FontScopeSigner::class)
            ->args([param('kernel.secret')]);

        $services->set(IconsController::class)
            ->args([service(IconifyClient::class), service(FontScopeSigner::class)])
            ->tag('controller.service_arguments');

        $services->set(IconSearchType::class)
            ->args([service(FontScopeSigner::class), $config['stimulus']])
            ->tag('form.type');
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('twig', [
            'form_themes' => ['@IconsType/form/icon_search_widget.html.twig'],
        ]);

        if (!$this->isAssetMapperAvailable($builder)) {
            return;
        }

        $builder->prependExtensionConfig('framework', [
            'asset_mapper' => ['paths' => [$this->getPath().'/assets/dist' => '@n445/sf-icons-type']],
        ]);
    }

    private function isAssetMapperAvailable(ContainerBuilder $builder): bool
    {
        if (!interface_exists(AssetMapperInterface::class)) {
            return false;
        }

        $bundles = $builder->getParameter('kernel.bundles_metadata');
        $frameworkPath = $bundles['FrameworkBundle']['path'] ?? null;

        // Since Symfony 8.2, AssetMapper has its own bundle; before, FrameworkBundle shipped its config.
        return isset($bundles['AssetMapperBundle']) || is_file($frameworkPath.'/Resources/config/asset_mapper.php');
    }
}
