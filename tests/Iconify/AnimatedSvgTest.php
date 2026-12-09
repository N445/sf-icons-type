<?php

namespace N445\IconsTypeBundle\Tests\Iconify;

use N445\IconsTypeBundle\Iconify\AnimatedSvg;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnimatedSvgTest extends TestCase
{
    #[DataProvider('animatedSvgs')]
    public function testItDetectsAnimatedSvgs(string $svg): void
    {
        self::assertTrue(AnimatedSvg::isAnimated($svg));
    }

    #[DataProvider('staticSvgs')]
    public function testItIgnoresStaticSvgs(string $svg): void
    {
        self::assertFalse(AnimatedSvg::isAnimated($svg));
    }

    public static function animatedSvgs(): iterable
    {
        yield 'animate' => ['<svg><path d="M1 1"><animate attributeName="d" dur="1s"/></path></svg>'];
        yield 'animateTransform' => ['<svg><g><animateTransform attributeName="transform" type="rotate"/></g></svg>'];
        yield 'animateMotion' => ['<svg><circle><animateMotion path="M0 0"/></circle></svg>'];
        yield 'set' => ['<svg><path><set attributeName="opacity" to="0"/></path></svg>'];
        yield 'keyframes' => ['<svg><style>@keyframes spin{to{transform:rotate(1turn)}}</style><path/></svg>'];
        yield 'animation property' => ['<svg><style>.a{animation: spin 1s}</style><path class="a"/></svg>'];
    }

    public static function staticSvgs(): iterable
    {
        yield 'paths only' => ['<svg><path d="M1 1"/></svg>'];
        yield 'a tag that starts like set' => ['<svg><setting/><path/></svg>'];
        yield 'style without animation' => ['<svg><style>.a{fill:red}</style><path class="a"/></svg>'];
        yield 'the word animation outside a style' => ['<svg><title>animation</title><path/></svg>'];
    }
}
