<?php

namespace N445\IconsTypeBundle\Iconify;

final readonly class FontScopeSigner
{
    public function __construct(
        private string $secret,
    ) {
    }

    /**
     * @param string[] $include
     * @param string[] $exclude
     *
     * @return array{include: string, exclude: string, signature: string}
     */
    public function scope(array $include, array $exclude): array
    {
        $scope = ['include' => implode(',', $include), 'exclude' => implode(',', $exclude)];

        return $scope + ['signature' => $this->sign($scope['include'], $scope['exclude'])];
    }

    public function isValid(string $include, string $exclude, string $signature): bool
    {
        return hash_equals($this->sign($include, $exclude), $signature);
    }

    private function sign(string $include, string $exclude): string
    {
        return hash_hmac('sha256', 'iconstype|'.$include.'|'.$exclude, $this->secret);
    }
}
