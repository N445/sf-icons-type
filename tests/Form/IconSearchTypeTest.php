<?php

namespace N445\IconsTypeBundle\Tests\Form;

use N445\IconsTypeBundle\Form\IconSearchType;
use N445\IconsTypeBundle\Iconify\FontScopeSigner;
use N445\IconsTypeBundle\Validator\ValidIcon;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\FormView;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;

#[AllowMockObjectsWithoutExpectations]
final class IconSearchTypeTest extends TypeTestCase
{
    public function testItPassesTheValueThroughAsAString(): void
    {
        $form = $this->factory->create(IconSearchType::class, 'lucide:house');

        $form->submit('tabler:star');

        self::assertTrue($form->isSynchronized());
        self::assertSame('tabler:star', $form->getData());
    }

    public function testItExposesTheDefaultOptionsToTheView(): void
    {
        $view = $this->view();

        self::assertSame([], $view->vars['icon_sets']);
        self::assertNull($view->vars['default_icon_set']);
        self::assertTrue($view->vars['display_all_icons']);
        self::assertSame('', $view->vars['iconstype_scope']['include']);
        self::assertSame('', $view->vars['iconstype_scope']['exclude']);
        self::assertSame('prefix:name', $view->vars['attr']['placeholder']);
        self::assertTrue($view->vars['iconstype_stimulus']);
        self::assertContains('icon_search', $view->vars['block_prefixes']);
    }

    public function testItNormalizesTheFonts(): void
    {
        $view = $this->view([
            'include_fonts' => [' Lucide', 'tabler', 'lucide', 'MDI'],
            'exclude_fonts' => ['mdi ', 'mdi'],
            'default_icon_set' => ' Tabler ',
        ]);

        self::assertSame(['lucide', 'tabler'], $view->vars['icon_sets']);
        self::assertSame('tabler', $view->vars['default_icon_set']);
        self::assertSame('lucide,tabler,mdi', $view->vars['iconstype_scope']['include']);
        self::assertSame('mdi', $view->vars['iconstype_scope']['exclude']);
    }

    public function testTheScopeIsSigned(): void
    {
        $scope = $this->view(['include_fonts' => ['lucide'], 'exclude_fonts' => ['mdi']])->vars['iconstype_scope'];

        self::assertTrue((new FontScopeSigner('secret'))->isValid('lucide', 'mdi', $scope['signature']));
        self::assertFalse((new FontScopeSigner('secret'))->isValid('lucide', '', $scope['signature']));
    }

    public function testWithAllSetsTheSelectStartsWithTheDefaultSet(): void
    {
        self::assertSame(['tabler'], $this->view(['default_icon_set' => 'tabler'])->vars['icon_sets']);
    }

    public function testItExposesCustomOptionsToTheView(): void
    {
        $view = $this->view(['display_all_icons' => false, 'placeholder' => 'Pick one']);

        self::assertFalse($view->vars['display_all_icons']);
        self::assertSame('Pick one', $view->vars['attr']['placeholder']);
    }

    public function testAnExplicitPlaceholderAttributeWins(): void
    {
        self::assertSame('From attr', $this->view(['attr' => ['placeholder' => 'From attr']])->vars['attr']['placeholder']);
    }

    public function testItAddsTheValidIconConstraintByDefault(): void
    {
        $constraints = $this->factory->create(IconSearchType::class)->getConfig()->getOption('constraints');

        self::assertCount(1, $constraints);
        self::assertInstanceOf(ValidIcon::class, $constraints[0]);
    }

    #[DataProvider('invalidOptions')]
    public function testItRejectsInvalidOptions(array $options, string $message): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessage($message);

        $this->factory->create(IconSearchType::class, null, $options);
    }

    public static function invalidOptions(): iterable
    {
        yield 'a font that is not a string' => [['include_fonts' => [42]], 'include_fonts'];
        yield 'a font that is not a prefix' => [['exclude_fonts' => ['Bad!']], 'The option "exclude_fonts" contains "bad!", which is not an Iconify prefix.'];
        yield 'every included font excluded' => [['include_fonts' => ['mdi'], 'exclude_fonts' => ['MDI']], 'The option "exclude_fonts" removes every set of "include_fonts" (mdi).'];
        yield 'an excluded default set' => [['exclude_fonts' => ['mdi'], 'default_icon_set' => 'mdi'], 'The option "default_icon_set" is "mdi", but "exclude_fonts" excludes this set.'];
        yield 'a default set outside the included fonts' => [['include_fonts' => ['lucide', 'tabler'], 'default_icon_set' => 'mdi'], 'The option "default_icon_set" is "mdi", which is not in "include_fonts" (lucide, tabler).'];
        yield 'display_all_icons that is not a bool' => [['display_all_icons' => 'yes'], 'display_all_icons'];
    }

    public function testTheOldIconSetsOptionIsGone(): void
    {
        $this->expectException(UndefinedOptionsException::class);

        $this->factory->create(IconSearchType::class, null, ['icon_sets' => ['lucide']]);
    }

    protected function getExtensions(): array
    {
        return [new PreloadedExtension([new IconSearchType(new FontScopeSigner('secret'))], [])];
    }

    private function view(array $options = []): FormView
    {
        return $this->factory->create(IconSearchType::class, null, $options)->createView();
    }
}
