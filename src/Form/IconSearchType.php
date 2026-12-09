<?php

namespace N445\IconsTypeBundle\Form;

use N445\IconsTypeBundle\Validator\ValidIcon;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class IconSearchType extends AbstractType
{
    public const DEFAULT_ICON_SETS = ['lucide', 'tabler', 'heroicons', 'material-symbols', 'ph', 'mdi', 'bi', 'fa6-solid'];

    public function __construct(
        private readonly bool $stimulus = true,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'icon_sets' => null,
            'default_icon_set' => null,
            'placeholder' => 'prefix:name',
            'constraints' => [new ValidIcon()],
        ]);
        $resolver->setAllowedTypes('icon_sets', ['null', 'string[]']);
        $resolver->setAllowedTypes('default_icon_set', ['null', 'string']);
        $resolver->setAllowedTypes('placeholder', 'string');
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['icon_sets'] = $options['icon_sets'] ?? self::DEFAULT_ICON_SETS;
        $view->vars['default_icon_set'] = $options['default_icon_set'];
        $view->vars['iconstype_stimulus'] = $this->stimulus;
        $view->vars['attr']['placeholder'] ??= $options['placeholder'];
    }

    public function getParent(): string
    {
        return TextType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'icon_search';
    }
}
