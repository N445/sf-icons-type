<?php

namespace N445\IconsTypeBundle\Controller;

use N445\IconsTypeBundle\Iconify\AnimatedSvg;
use N445\IconsTypeBundle\Iconify\FontScopeSigner;
use N445\IconsTypeBundle\Iconify\IconifyClient;
use N445\IconsTypeBundle\Validator\ValidIcon;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;

final readonly class IconsController
{
    public const MAX_RESULTS = 96;
    public const MAX_PAGE_SIZE = 96;
    private const MAX_QUERY_LENGTH = 100;

    public function __construct(
        private IconifyClient $iconify,
        private FontScopeSigner $signer,
    ) {
    }

    public function sets(Request $request): JsonResponse
    {
        $allowed = $this->allowedSets($request);
        if (null === $allowed) {
            return $this->badRequest('The icon sets of this field are not valid.');
        }

        return $this->cached($this->iconify->sets($allowed));
    }

    public function search(Request $request, #[MapQueryParameter] string $query = '', #[MapQueryParameter] string $prefixes = ''): JsonResponse
    {
        $allowed = $this->allowedSets($request);
        $requested = array_values(array_filter(explode(',', $prefixes)));
        if (null === $allowed || array_diff($requested, $allowed)) {
            return $this->badRequest('This field does not allow these icon sets.');
        }
        $query = mb_substr(trim($query), 0, self::MAX_QUERY_LENGTH);
        $searched = $requested ?: $allowed;
        if ('' === $query || [] === $searched) {
            return new JsonResponse([]);
        }

        $icons = $this->iconify->search($query, $searched, self::MAX_RESULTS);

        return $this->cached(array_values(array_filter($icons, static fn (array $icon) => \in_array(explode(':', $icon['name'])[0], $searched, true))));
    }

    public function browse(
        Request $request,
        #[MapQueryParameter] string $prefix = '',
        #[MapQueryParameter] int $offset = 0,
        #[MapQueryParameter] int $limit = self::MAX_PAGE_SIZE,
    ): JsonResponse {
        $allowed = $this->allowedSets($request) ?? [];
        $prefix = '' === $prefix ? ($allowed[0] ?? '') : $prefix;
        if (!\in_array($prefix, $allowed, true)) {
            return $this->badRequest('This field does not allow this icon set.');
        }

        $page = $this->iconify->browse($prefix, max(0, $offset), max(1, min($limit, self::MAX_PAGE_SIZE)));

        return $this->cached(['prefix' => $prefix, 'name' => $this->iconify->setName($prefix)] + $page);
    }

    public function svg(#[MapQueryParameter] string $icon = ''): JsonResponse
    {
        $svg = preg_match(ValidIcon::PATTERN, $icon) ? $this->iconify->svg($icon) : null;
        if (null === $svg) {
            return new JsonResponse(['svg' => null], 404);
        }

        return $this->cached(['svg' => $svg, 'animated' => AnimatedSvg::isAnimated($svg)]);
    }

    /**
     * The include and exclude lists come signed from the form type, so a crafted query cannot widen them.
     *
     * @return string[]|null null when the signature does not match
     */
    private function allowedSets(Request $request): ?array
    {
        $include = $request->query->getString('include');
        $exclude = $request->query->getString('exclude');
        if (!$this->signer->isValid($include, $exclude, $request->query->getString('signature'))) {
            return null;
        }
        $known = $this->iconify->prefixes();
        $included = '' === $include ? $known : array_intersect(explode(',', $include), $known);

        return array_values(array_diff($included, explode(',', $exclude)));
    }

    private function badRequest(string $message): JsonResponse
    {
        return new JsonResponse(['error' => $message], 400);
    }

    private function cached(array $data): JsonResponse
    {
        return (new JsonResponse($data))->setPublic()->setMaxAge(86400);
    }
}
