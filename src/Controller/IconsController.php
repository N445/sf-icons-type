<?php

namespace N445\IconsTypeBundle\Controller;

use N445\IconsTypeBundle\Iconify\IconifyClient;
use N445\IconsTypeBundle\Validator\ValidIcon;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;

final readonly class IconsController
{
    private const MAX_RESULTS = 96;
    private const MAX_PREFIXES = 30;
    private const MAX_QUERY_LENGTH = 100;

    public function __construct(
        private IconifyClient $iconify,
    ) {
    }

    public function sets(#[MapQueryParameter] string $prefixes = ''): JsonResponse
    {
        return $this->cached($this->iconify->sets($this->parsePrefixes($prefixes)));
    }

    public function search(#[MapQueryParameter] string $query = '', #[MapQueryParameter] string $prefixes = ''): JsonResponse
    {
        $query = mb_substr(trim($query), 0, self::MAX_QUERY_LENGTH);
        $allowedPrefixes = $this->parsePrefixes($prefixes);
        if ('' === $query || [] === $allowedPrefixes) {
            return new JsonResponse([]);
        }

        return $this->cached($this->iconify->search($query, $allowedPrefixes, self::MAX_RESULTS));
    }

    public function svg(#[MapQueryParameter] string $icon = ''): JsonResponse
    {
        $svg = preg_match(ValidIcon::PATTERN, $icon) ? $this->iconify->svg($icon) : null;
        if (null === $svg) {
            return new JsonResponse(['svg' => null], 404);
        }

        return $this->cached(['svg' => $svg]);
    }

    /**
     * @return string[]
     */
    private function parsePrefixes(string $prefixes): array
    {
        $valid = array_filter(explode(',', $prefixes), static fn (string $prefix) => preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $prefix));

        return \array_slice(array_values(array_unique($valid)), 0, self::MAX_PREFIXES);
    }

    private function cached(array $data): JsonResponse
    {
        return (new JsonResponse($data))->setPublic()->setMaxAge(86400);
    }
}
