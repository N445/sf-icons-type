<?php

namespace N445\IconsTypeBundle\Validator;

use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraints\Compound;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Regex;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class ValidIcon extends Compound
{
    public const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*:[a-z0-9]+(?:-[a-z0-9]+)*$/';

    #[HasNamedArguments]
    public function __construct(
        public string $message = 'The icon "{{ value }}" is not valid. Use the format "prefix:name", for example "lucide:house".',
        ?array $groups = null,
    ) {
        parent::__construct(null, $groups);
    }

    protected function getConstraints(array $options): array
    {
        return [
            new Length(max: 200),
            new Regex(pattern: self::PATTERN, message: $this->message),
        ];
    }
}
