<?php

namespace N445\IconsTypeBundle\Iconify;

use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final readonly class IconifyClient
{
    private const ENDPOINT = 'https://api.iconify.design';
    private const SAMPLES_PER_SET = 2;
    private const ANIMATED_TAG = 'Contains Animations';
    private const MAX_SAMPLE_BYTES = 800;

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
    ) {
    }

    /**
     * @param string[] $prefixes
     *
     * @return list<array{prefix: string, name: string, total: int|null, samples: list<string>, category: string|null, animated: bool}>
     */
    public function sets(array $prefixes): array
    {
        $sets = $this->cache->get('iconstype.sets.'.hash('xxh128', implode(',', $prefixes)), function () use ($prefixes) {
            $svgs = $this->fetchSvgs(array_merge(...array_map($this->sampleNames(...), $prefixes)));

            return array_map(fn (string $prefix) => $this->describeSet($prefix, $svgs), $prefixes);
        });

        return array_map(fn (array $set) => $set + $this->classify($set['prefix']), $sets);
    }

    /**
     * @return string[] the prefixes of every Iconify collection
     */
    public function prefixes(): array
    {
        return array_map('strval', array_keys($this->collections()));
    }

    public function setName(string $prefix): string
    {
        return $this->collections()[$prefix]['name'] ?? $prefix;
    }

    /**
     * @return array{total: int, next: int|null, icons: list<array{name: string, svg: string, animated: bool}>}
     */
    public function browse(string $prefix, int $offset, int $limit): array
    {
        $names = $this->iconNames($prefix);
        $page = \array_slice($names, $offset, $limit);
        $key = 'iconstype.browse.'.hash('xxh128', $prefix.'|'.$offset.'|'.$limit);
        $next = $offset + $limit;

        return [
            'total' => \count($names),
            'next' => $next < \count($names) ? $next : null,
            'icons' => $this->flagAnimated($this->cache->get($key, fn () => $this->withSvgs($page))),
        ];
    }

    /**
     * @param string[] $prefixes
     *
     * @return list<array{name: string, svg: string, animated: bool}>
     */
    public function search(string $query, array $prefixes, int $limit): array
    {
        $key = 'iconstype.search.'.hash('xxh128', $query.'|'.implode(',', $prefixes).'|'.$limit);

        return $this->flagAnimated($this->cache->get($key, function () use ($query, $prefixes, $limit) {
            $names = $this->request('/search', ['query' => $query, 'prefixes' => implode(',', $prefixes), 'limit' => $limit])->toArray()['icons'] ?? [];

            return $this->withSvgs($names);
        }));
    }

    public function svg(string $icon): ?string
    {
        return $this->cache->get('iconstype.svg.'.hash('xxh128', $icon), fn () => $this->fetchSvgs([$icon])[$icon] ?? null);
    }

    /**
     * @return string[] names as "prefix:name"
     */
    private function sampleNames(string $prefix): array
    {
        $samples = \array_slice($this->collections()[$prefix]['samples'] ?? [], 0, self::SAMPLES_PER_SET + 1);

        return array_map(static fn (string $name) => $prefix.':'.$name, $samples);
    }

    /**
     * @param array<string, string> $svgs
     *
     * @return array{prefix: string, name: string, total: int|null, samples: list<string>}
     */
    private function describeSet(string $prefix, array $svgs): array
    {
        return [
            'prefix' => $prefix,
            'name' => $this->setName($prefix),
            'total' => $this->collections()[$prefix]['total'] ?? null,
            'samples' => $this->lightSamples(array_intersect_key($svgs, array_flip($this->sampleNames($prefix)))),
        ];
    }

    /**
     * Detailed illustrations are heavy and unreadable at the size of a sample.
     *
     * @param array<string, string> $svgs
     *
     * @return list<string>
     */
    private function lightSamples(array $svgs): array
    {
        $light = array_filter($svgs, static fn (string $svg) => \strlen($svg) <= self::MAX_SAMPLE_BYTES);

        return \array_slice(array_values($light), 0, self::SAMPLES_PER_SET);
    }

    /**
     * @return array{category: string|null, animated: bool}
     */
    private function classify(string $prefix): array
    {
        $collection = $this->collections()[$prefix] ?? [];

        return [
            'category' => $collection['category'] ?? null,
            'animated' => \in_array(self::ANIMATED_TAG, $collection['tags'] ?? [], true),
        ];
    }

    /**
     * @param list<array{name: string, svg: string}> $icons
     *
     * @return list<array{name: string, svg: string, animated: bool}>
     */
    private function flagAnimated(array $icons): array
    {
        return array_map(static fn (array $icon) => $icon + ['animated' => AnimatedSvg::isAnimated($icon['svg'])], $icons);
    }

    private function collections(): array
    {
        return $this->cache->get('iconstype.collections', fn () => $this->request('/collections')->toArray());
    }

    /**
     * @return string[] names as "prefix:name"
     */
    private function iconNames(string $prefix): array
    {
        return $this->cache->get('iconstype.collection.'.$prefix, function () use ($prefix) {
            $collection = $this->request('/collection', ['prefix' => $prefix])->toArray();
            $names = array_merge($collection['uncategorized'] ?? [], ...array_values($collection['categories'] ?? []));

            return array_values(array_unique(array_map(static fn (string $name) => $prefix.':'.$name, $names)));
        });
    }

    /**
     * @param string[] $names names as "prefix:name"
     *
     * @return list<array{name: string, svg: string}>
     */
    private function withSvgs(array $names): array
    {
        $svgs = $this->fetchSvgs($names);

        return array_values(array_map(
            static fn (string $name) => ['name' => $name, 'svg' => $svgs[$name]],
            array_filter($names, static fn (string $name) => isset($svgs[$name])),
        ));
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
