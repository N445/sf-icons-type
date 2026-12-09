<?php

namespace N445\IconsTypeBundle\Tests\Functional;

use N445\IconsTypeBundle\IconsTypeBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const CACHE_ROOT = __DIR__.'/../../var/cache';

    public function __construct(
        private readonly bool $stimulus,
    ) {
        parent::__construct('test_'.($stimulus ? 'stimulus' : 'classic'), false);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new IconsTypeBundle();
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__, 2);
    }

    public function getCacheDir(): string
    {
        return self::CACHE_ROOT.'/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return self::CACHE_ROOT.'/'.$this->environment.'/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['test' => true, 'secret' => 'test', 'form' => true]);
        $container->extension('icons_type', ['stimulus' => $this->stimulus]);
        $container->services()->alias('test.form_factory', 'form.factory')->public();
        $container->services()->alias('test.twig', 'twig')->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@IconsTypeBundle/config/routes.php');
    }
}
