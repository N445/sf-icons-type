<?php

namespace N445\IconsTypeBundle\Tests\Form;

use N445\IconsTypeBundle\Form\IconSearchType;
use N445\IconsTypeBundle\Validator\ValidIcon;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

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
        $view = $this->factory->create(IconSearchType::class)->createView();

        self::assertSame(IconSearchType::DEFAULT_ICON_SETS, $view->vars['icon_sets']);
        self::assertNull($view->vars['default_icon_set']);
        self::assertSame('prefix:name', $view->vars['attr']['placeholder']);
        self::assertTrue($view->vars['iconstype_stimulus']);
        self::assertContains('icon_search', $view->vars['block_prefixes']);
    }

    public function testItExposesCustomOptionsToTheView(): void
    {
        $view = $this->factory->create(IconSearchType::class, null, [
            'icon_sets' => ['lucide', 'tabler'],
            'default_icon_set' => 'tabler',
            'placeholder' => 'Pick one',
        ])->createView();

        self::assertSame(['lucide', 'tabler'], $view->vars['icon_sets']);
        self::assertSame('tabler', $view->vars['default_icon_set']);
        self::assertSame('Pick one', $view->vars['attr']['placeholder']);
    }

    public function testAnExplicitPlaceholderAttributeWins(): void
    {
        $view = $this->factory->create(IconSearchType::class, null, ['attr' => ['placeholder' => 'From attr']])->createView();

        self::assertSame('From attr', $view->vars['attr']['placeholder']);
    }

    public function testItAddsTheValidIconConstraintByDefault(): void
    {
        $constraints = $this->factory->create(IconSearchType::class)->getConfig()->getOption('constraints');

        self::assertCount(1, $constraints);
        self::assertInstanceOf(ValidIcon::class, $constraints[0]);
    }

    public function testItRejectsIconSetsThatAreNotStrings(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->factory->create(IconSearchType::class, null, ['icon_sets' => [42]]);
    }
}
