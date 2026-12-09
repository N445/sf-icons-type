<?php

namespace N445\IconsTypeBundle\Tests\Validator;

use N445\IconsTypeBundle\Validator\ValidIcon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class ValidIconTest extends TestCase
{
    #[DataProvider('validIcons')]
    public function testItAcceptsValidIcons(?string $icon): void
    {
        self::assertCount(0, Validation::createValidator()->validate($icon, new ValidIcon()));
    }

    #[DataProvider('invalidIcons')]
    public function testItRejectsInvalidIcons(string $icon): void
    {
        $violations = Validation::createValidator()->validate($icon, new ValidIcon());

        self::assertCount(1, $violations);
        self::assertStringContainsString('prefix:name', $violations[0]->getMessage());
    }

    public function testTheMessageCanBeChanged(): void
    {
        $violations = Validation::createValidator()->validate('house', new ValidIcon(message: 'Bad icon'));

        self::assertSame('Bad icon', $violations[0]->getMessage());
    }

    public static function validIcons(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'simple' => ['lucide:house'];
        yield 'dashes and digits' => ['material-symbols:home-outline-2'];
        yield 'prefix with digits' => ['fa6-solid:star'];
    }

    public static function invalidIcons(): iterable
    {
        yield 'no prefix' => ['house'];
        yield 'uppercase' => ['Lucide:House'];
        yield 'two colons' => ['lucide:house:big'];
        yield 'space' => ['lucide:big house'];
        yield 'trailing dash' => ['lucide:house-'];
        yield 'markup' => ['lucide:<script>'];
    }
}
