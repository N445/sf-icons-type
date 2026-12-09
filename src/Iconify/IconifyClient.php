<?php

namespace N445\IconsTypeBundle\Iconify;

use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final readonly class IconifyClient
{
    private const ENDPOINT = 'https://api.iconify.design';

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
    ) {
    }

    /**
     * @param string[] $prefixes
     *
     * @return list<array{prefix: string, name: string}>
     */
    public function sets(array $prefixes): array
    {
        $collections = $this->cache->get('iconstype.collections', fn () => $this->request('/collections')->toArray());

        return array_map(
            static fn (string $prefix) => ['prefix' => $prefix, 'name' => $collections[$prefix]['name'] ?? $prefix],
            $prefixes,
        );
    }

    /**
     * @param string[] $prefixes
     *
     * @return list<array{name: string, svg: string}>
     */
    public function search(string $query, array $prefixes, int $limit): array
    {
        $key = 'iconstype.search.'.hash('xxh128', $query.'|'.implode(',', $prefixes).'|'.$limit);

        return $this->cache->get($key, function () use ($query, $prefixes, $limit) {
            $names = $this->request('/search', ['query' => $query, 'prefixes' => implode(',', $prefixes), 'limit' => $limit])->toArray()['icons'] ?? [];
            $svgs = $this->fetchSvgs($names);

            return array_values(array_map(
                static fn (string $name) => ['name' => $name, 'svg' => $svgs[$name]],
                array_filter($names, static fn (string $name) => isset($svgs[$name])),
            ));
        });
    }

    public function svg(string $icon): ?string
    {
        return $this->cache->get('iconstype.svg.'.hash('xxh128', $icon), fn () => $this->fetchSvgs([$icon])[$icon] ?? null);
    }

    /**
     * @param string[] $icons names as "prefix:name"
     *
     * @return array<string, string>
     */
    private function fetchSvgs(array $icons): array
    {
        $responses = [];
        foreach ($this->groupByPrefix($icons) as $prefix => $names) {
            $responses[$prefix] = $this->request('/'.$prefix.'.json', ['icons' => implode(',', $names)]);
        }

        $svgs = [];
        foreach ($responses as $prefix => $response) {
            $svgs += 200 === $response->getStatusCode() ? $this->renderSet($prefix, $response->toArray()) : [];
        }

        return $svgs;
    }

    /**
     * @return array<string, string[]>
     */
    private function groupByPrefix(array $icons): array
    {
        $groups = [];
        foreach ($icons as $icon) {
            [$prefix, $name] = explode(':', $icon, 2) + [1 => ''];
            $groups[$prefix][] = $name;
        }

        return $groups;
    }

    /**
     * @return array<string, string>
     */
    private function renderSet(string $prefix, array $set): array
    {
        $icons = $set['icons'] ?? [];
        foreach ($set['aliases'] ?? [] as $alias => $definition) {
            $icons[$alias] ??= $icons[$definition['parent'] ?? ''] ?? null;
        }

        $svgs = [];
        foreach (array_filter($icons) as $name => $icon) {
            $svgs[$prefix.':'.$name] = $this->renderSvg($icon, $set);
        }

        return $svgs;
    }

    private function renderSvg(array $icon, array $set): string
    {
        $width = $icon['width'] ?? $set['width'] ?? 16;
        $height = $icon['height'] ?? $set['height'] ?? 16;

        return \sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %s %s" width="1em" height="1em" aria-hidden="true">%s</svg>', $width, $height, $icon['body']);
    }

    private function request(string $path, array $query = []): ResponseInterface
    {
        return $this->httpClient->request('GET', self::ENDPOINT.$path, ['query' => $query]);
    }
}
