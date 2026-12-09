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
        self::assertStringContainsString('data-n445--sf-icons-type--icon-search-search-url-value="/_icons-type/search?include=', $html);
        self::assertStringContainsString('data-n445--sf-icons-type--icon-search-icon-sets-value="lucide,tabler"', $html);
        self::assertStringNotContainsString('data-iconstype-search-url', $html);
    }

    public function testClassicModeRendersPlainDataAttributes(): void
    {
        $html = $this->renderWidget(new TestKernel(stimulus: false));

        self::assertStringNotContainsString('data-controller', $html);
        self::assertMatchesRegularExpression('/<div class="iconstype" data-iconstype[ >]/', $html);
        self::assertStringContainsString('data-iconstype-svg-url="/_icons-type/svg"', $html);
        self::assertStringContainsString('data-iconstype-default-icon-set="tabler"', $html);
        self::assertStringContainsString('data-iconstype-display-all-icons="1"', $html);
    }

    public function testTheUrlsCarryTheSignedScopeOfTheField(): void
    {
        $html = $this->renderWidget(new TestKernel(stimulus: false));
        $scope = 'include=lucide,tabler,mdi&amp;exclude=mdi&amp;signature=';

        self::assertStringContainsString('data-iconstype-browse-url="/_icons-type/browse?'.$scope, $html);
        self::assertStringContainsString('data-iconstype-search-url="/_icons-type/search?'.$scope, $html);
        self::assertStringContainsString('data-iconstype-sets-url="/_icons-type/sets?'.$scope, $html);
        self::assertStringContainsString('data-browse="%set%: %count% icons"', $html);
    }

    public function testTheWidgetKeepsTheValueAndIsAccessible(): void
    {
        $html = $this->renderWidget(new TestKernel(stimulus: true));

        self::assertMatchesRegularExpression('/<input type="text" id="icon" name="icon"[^>]*value="lucide:house"/', $html);
        self::assertStringContainsString('aria-controls="icon_iconstype_card"', $html);
        self::assertStringContainsString('aria-expanded="false"', $html);
        self::assertStringContainsString('<option value="tabler" selected>tabler</option>', $html);
    }

    public function testTheSetPickerKeepsAHiddenSelectAndAFilterableListbox(): void
    {
        $html = $this->renderWidget(new TestKernel(stimulus: true));

        self::assertStringContainsString('<select class="iconstype-set" aria-labelledby="icon_iconstype_set_label" hidden>', $html);
        self::assertMatchesRegularExpression('/<button type="button" class="iconstype-set-button"[^>]*aria-haspopup="listbox" aria-expanded="false" aria-controls="icon_iconstype_set_list"/', $html);
        self::assertStringContainsString('<span class="iconstype-set-name">tabler</span>', $html);
        self::assertStringContainsString('<div class="iconstype-set-panel" hidden>', $html);
        self::assertMatchesRegularExpression('/<input type="text" class="iconstype-set-filter" role="combobox"[^>]*aria-controls="icon_iconstype_set_list"/', $html);
        self::assertStringContainsString('<div class="iconstype-set-list" id="icon_iconstype_set_list" role="listbox"', $html);
        self::assertStringContainsString('data-count="%count% icons"', $html);
    }

    public function testTheInputIsAComboboxThatControlsTheListbox(): void
    {
        $html = $this->renderWidget(new TestKernel(stimulus: true));

        self::assertMatchesRegularExpression('/<input type="text" id="icon"[^>]*role="combobox"[^>]*aria-autocomplete="list"[^>]*aria-expanded="false"[^>]*aria-controls="icon_iconstype_listbox"/', $html);
        self::assertStringContainsString('<div class="iconstype-grid" id="icon_iconstype_listbox" role="listbox"', $html);
        self::assertStringNotContainsString('iconstype-search', $html);
    }

    public function testTheCardIsAManualPopover(): void
    {
        $html = $this->renderWidget(new TestKernel(stimulus: false));

        self::assertStringContainsString('<div class="iconstype-card" id="icon_iconstype_card" popover="manual"', $html);
        self::assertStringContainsString('class="iconstype-trigger" tabindex="-1"', $html);
        self::assertStringContainsString('data-results="Icons found: %count%"', $html);
        self::assertStringContainsString('<span class="iconstype-footer-text" aria-hidden="true"></span>', $html);
        self::assertStringContainsString('<button type="button" class="iconstype-replay" aria-label="Replay the animation"', $html);
        self::assertStringContainsString('data-animated-label="animated"', $html);
        self::assertStringContainsString('data-animated-badge="Animated"', $html);
    }

    private function renderWidget(TestKernel $kernel): string
    {
        $kernel->boot();
        $container = $kernel->getContainer();
        $form = $container->get('test.form_factory')->createNamed('icon', IconSearchType::class, 'lucide:house', [
            'include_fonts' => ['lucide', 'tabler', 'mdi'],
            'exclude_fonts' => ['mdi'],
            'default_icon_set' => 'tabler',
        ]);
        $html = $container->get('test.twig')->createTemplate('{{ form_widget(form) }}')->render(['form' => $form->createView()]);
        $kernel->shutdown();

        return $html;
    }
}
