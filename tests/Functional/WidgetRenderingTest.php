<?php

namespace N445\IconsTypeBundle\Tests\Functional;

use N445\IconsTypeBundle\Form\IconSearchType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class WidgetRenderingTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        (new Filesystem())->remove(TestKernel::CACHE_ROOT);
    }

    public function testStimulusModeRendersAStimulusController(): void
    {
        $html = $this->renderWidget(new TestKernel(stimulus: true));

        self::assertStringContainsString('data-controller="n445--sf-icons-type--icon-search"', $html);
        self::assertStringContainsString('data-n445--sf-icons-type--icon-search-search-url-value="/_icons-type/search"', $html);
        self::assertStringContainsString('data-n445--sf-icons-type--icon-search-icon-sets-value="lucide,tabler"', $html);
        self::assertStringNotContainsString('data-iconstype-search-url', $html);
    }

    public function testClassicModeRendersPlainDataAttributes(): void
    {
        $html = $this->renderWidget(new TestKernel(stimulus: false));

        self::assertStringNotContainsString('data-controller', $html);
        self::assertMatchesRegularExpression('/<div class="iconstype" data-iconstype[ >]/', $html);
        self::assertStringContainsString('data-iconstype-sets-url="/_icons-type/sets"', $html);
        self::assertStringContainsString('data-iconstype-svg-url="/_icons-type/svg"', $html);
        self::assertStringContainsString('data-iconstype-default-icon-set="tabler"', $html);
    }

    public function testTheWidgetKeepsTheValueAndIsAccessible(): void
    {
        $html = $this->renderWidget(new TestKernel(stimulus: true));

        self::assertMatchesRegularExpression('/<input type="text" id="icon" name="icon"[^>]*value="lucide:house"/', $html);
        self::assertStringContainsString('aria-controls="icon_iconstype_card"', $html);
        self::assertStringContainsString('aria-expanded="false"', $html);
        self::assertStringContainsString('<option value="tabler" selected>tabler</option>', $html);
    }

    private function renderWidget(TestKernel $kernel): string
    {
        $kernel->boot();
        $container = $kernel->getContainer();
        $form = $container->get('test.form_factory')->createNamed('icon', IconSearchType::class, 'lucide:house', [
            'icon_sets' => ['lucide', 'tabler'],
            'default_icon_set' => 'tabler',
        ]);
        $html = $container->get('test.twig')->createTemplate('{{ form_widget(form) }}')->render(['form' => $form->createView()]);
        $kernel->shutdown();

        return $html;
    }
}
