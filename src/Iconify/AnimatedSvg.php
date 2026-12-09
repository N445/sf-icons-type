<?php

namespace N445\IconsTypeBundle\Iconify;

final class AnimatedSvg
{
    private const SMIL_PATTERN = '/<(?:animate|animateTransform|animateMotion|set)[\s\/>]/i';
    private const CSS_PATTERN = '/<style\b[^>]*>[^<]*(?:@keyframes|\banimation(?:-name)?\s*:)/i';

    public static function isAnimated(string $svg): bool
    {
        return 1 === preg_match(self::SMIL_PATTERN, $svg) || 1 === preg_match(self::CSS_PATTERN, $svg);
    }
}
