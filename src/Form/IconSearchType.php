<?php

namespace N445\IconsTypeBundle\Form;

use N445\IconsTypeBundle\Iconify\FontScopeSigner;
use N445\IconsTypeBundle\Validator\ValidIcon;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class IconSearchType extends AbstractType
{
    public const PREFIX_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public function __construct(
        private readonly FontScopeSigner $signer,
        private readonly bool $stimulus = true,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'include_fonts' => [],
            'exclude_fonts' => [],
            'display_all_icons' => true,
            'default_icon_set' => null,
            'placeholder' => 'prefix:name',
            'constraints' => [new ValidIcon()],
        ]);
        $resolver->setAllowedTypes('include_fonts', 'string[]');
        $resolver->setAllowedTypes('exclude_fonts', 'string[]');
        $resolver->setAllowedTypes('display_all_icons', 'bool');
        $resolver->setAllowedTypes('default_icon_set', ['null', 'string']);
        $resolver->setAllowedTypes('placeholder', 'string');
        $resolver->setNormalizer('include_fonts', static fn (Options $options, array $prefixes) => self::normalizePrefixes('include_fonts', $prefixes));
        $resolver->setNormalizer('exclude_fonts', self::normalizeExcludedFonts(...));
        $resolver->setNormalizer('default_icon_set', self::normalizeDefaultIconSet(...));
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['icon_sets'] = $this->initialSets($options);
        $view->vars['default_icon_set'] = $options['default_icon_set'];
        $view->vars['display_all_icons'] = $options['display_all_icons'];
        $view->vars['iconstype_scope'] = $this->signer->scope($options['include_fonts'], $options['exclude_fonts']);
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

    /**
     * @return string[] the sets rendered in the select before the script loads the full list
     */
    private function initialSets(array $options): array
    {
        if ([] === $options['include_fonts']) {
            return array_values(array_filter([$options['default_icon_set']]));
        }

        return array_values(array_diff($options['include_fonts'], $options['exclude_fonts']));
    }

    /**
     * @return string[]
     */
    private static function normalizePrefixes(string $option, array $prefixes): array
    {
        $normalized = array_values(array_unique(array_map(static fn (string $prefix) => strtolower(trim($prefix)), $prefixes)));
        $invalid = preg_grep(self::PREFIX_PATTERN, $normalized, \PREG_GREP_INVERT);
        if ($invalid) {
            throw new InvalidOptionsException(\sprintf('The option "%s" contains "%s", which is not an Iconify prefix. Use prefixes such as "lucide" or "mdi", listed on https://icon-sets.iconify.design/.', $option, reset($invalid)));
        }

        return $normalized;
    }

    /**
     * @return string[]
     */
    private static function normalizeExcludedFonts(Options $options, array $prefixes): array
    {
        $excluded = self::normalizePrefixes('exclude_fonts', $prefixes);
        $included = $options['include_fonts'];
        if ([] !== $included && [] === array_diff($included, $excluded)) {
            throw new InvalidOptionsException(\sprintf('The option "exclude_fonts" removes every set of "include_fonts" (%s). Keep at least one set.', implode(', ', $included)));
        }

        return $excluded;
    }

    private static function normalizeDefaultIconSet(Options $options, ?string $prefix): ?string
    {
        if (null === $prefix) {
            return null;
        }
        $prefix = strtolower(trim($prefix));
        if (\in_array($prefix, $options['exclude_fonts'], true)) {
            throw new InvalidOptionsException(\sprintf('The option "default_icon_set" is "%s", but "exclude_fonts" excludes this set.', $prefix));
        }
        $included = $options['include_fonts'];
        if ([] !== $included && !\in_array($prefix, $included, true)) {
            throw new InvalidOptionsException(\sprintf('The option "default_icon_set" is "%s", which is not in "include_fonts" (%s).', $prefix, implode(', ', $included)));
        }

        return $prefix;
    }
}
