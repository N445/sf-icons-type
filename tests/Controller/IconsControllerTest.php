<?php

namespace N445\IconsTypeBundle\Tests\Controller;

use N445\IconsTypeBundle\Controller\IconsController;
use N445\IconsTypeBundle\Iconify\FontScopeSigner;
use N445\IconsTypeBundle\Iconify\IconifyClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class IconsControllerTest extends TestCase
{
    private array $requestedUrls = [];

    public function testSearchReturnsNamesWithSvgMarkup(): void
    {
        $response = $this->controller()->search($this->scoped(['lucide', 'tabler']), 'house');
        $icons = $this->json($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['lucide:house', 'tabler:home', 'tabler:house'], array_column($icons, 'name'));
        self::assertSame('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="1em" height="1em" aria-hidden="true"><path d="M1 1"/></svg>', $icons[0]['svg']);
        self::assertStringContainsString('viewBox="0 0 32 32"', $icons[1]['svg']);
        self::assertStringContainsString('<path d="M2 2"/>', $icons[2]['svg'], 'An alias renders the icon of its parent.');
        self::assertStringContainsString('prefixes=lucide%2Ctabler', $this->searchUrl());
        self::assertSame([false, true, true], array_column($icons, 'animated'));
    }

    public function testSearchIsCached(): void
    {
        $controller = $this->controller();

        $controller->search($this->scoped(['lucide', 'tabler']), 'house');
        $controller->search($this->scoped(['lucide', 'tabler']), 'house');

        self::assertCount(5, $this->requestedUrls);
    }

    public function testSearchInAllSetsSendsEveryAllowedPrefixAndDropsExcludedIcons(): void
    {
        $icons = $this->json($this->controller()->search($this->scoped([], ['mdi']), 'house'));

        self::assertSame(['lucide:house', 'tabler:home', 'tabler:house'], array_column($icons, 'name'));
        self::assertStringContainsString('prefixes=lucide%2Ctabler&', $this->searchUrl());
    }

    public function testSearchRejectsAnExcludedOrUnknownPrefix(): void
    {
        $controller = $this->controller();

        self::assertSame(400, $controller->search($this->scoped([], ['mdi']), 'house', 'mdi')->getStatusCode());
        self::assertSame(400, $controller->search($this->scoped(['lucide']), 'house', 'tabler')->getStatusCode());
        self::assertSame(400, $controller->search($this->scoped(['lucide']), 'house', '../etc')->getStatusCode());
        self::assertNull($this->searchUrl());
    }

    public function testATamperedScopeGets400(): void
    {
        $request = $this->scoped([], ['mdi']);
        $request->query->set('exclude', '');
        $controller = $this->controller();

        self::assertSame(400, $controller->search($request, 'house')->getStatusCode());
        self::assertSame(400, $controller->browse($request, 'mdi')->getStatusCode());
        self::assertSame(400, $controller->sets($request)->getStatusCode());
    }

    public function testSearchReturnsNothingForAnEmptyQuery(): void
    {
        self::assertSame('[]', $this->controller()->search($this->scoped(['lucide']), '  ')->getContent());
        self::assertNull($this->searchUrl());
    }

    public function testSetsReturnsTheAllowedSetsWithTheirNamesCountsAndSamples(): void
    {
        $sets = $this->json($this->controller()->sets($this->scoped([], ['mdi'])));

        self::assertSame(['lucide', 'tabler'], array_column($sets, 'prefix'));
        self::assertSame(['Lucide', 'Tabler Icons'], array_column($sets, 'name'));
        self::assertSame([2181, null], array_column($sets, 'total'));
        self::assertSame([null, 'Material'], array_column($sets, 'category'));
        self::assertSame([false, true], array_column($sets, 'animated'));
        self::assertCount(2, $sets[0]['samples']);
        self::assertStringContainsString('<path d="M1 1"/>', $sets[0]['samples'][0]);
        self::assertSame([], $sets[1]['samples']);
        self::assertSame(['tabler'], array_column($this->json($this->controller()->sets($this->scoped(['tabler', 'unknown']))), 'prefix'));
    }

    public function testSetsAreCached(): void
    {
        $controller = $this->controller();

        $controller->sets($this->scoped(['lucide']));
        $count = \count($this->requestedUrls);
        $controller->sets($this->scoped(['lucide']));

        self::assertCount($count, $this->requestedUrls);
    }

    public function testBrowseReturnsOnePageOfTheSetWithTheNextOffset(): void
    {
        $page = $this->json($this->controller()->browse($this->scoped(['lucide']), 'lucide', 1, 2));

        self::assertSame('lucide', $page['prefix']);
        self::assertSame('Lucide', $page['name']);
        self::assertSame(4, $page['total']);
        self::assertSame(3, $page['next']);
        self::assertSame(['lucide:star', 'lucide:sun'], array_column($page['icons'], 'name'));
        self::assertSame([false, false], array_column($page['icons'], 'animated'));
        self::assertStringContainsString('icons=star%2Csun', end($this->requestedUrls));
    }

    public function testBrowseEndsOnTheLastPage(): void
    {
        $page = $this->json($this->controller()->browse($this->scoped(['lucide']), 'lucide', 3, 2));

        self::assertNull($page['next']);
        self::assertSame(['lucide:moon'], array_column($page['icons'], 'name'));
    }

    public function testBrowseWithoutPrefixUsesTheFirstAllowedSet(): void
    {
        self::assertSame('tabler', $this->json($this->controller()->browse($this->scoped(['tabler', 'lucide'])))['prefix']);
    }

    public function testBrowseCapsTheLimit(): void
    {
        $page = $this->json($this->controller()->browse($this->scoped(['tabler']), 'tabler', 0, 5000));

        self::assertSame(200, $page['total']);
        self::assertSame(IconsController::MAX_PAGE_SIZE, $page['next']);
    }

    public function testBrowseRejectsAnExcludedOrUnknownSet(): void
    {
        $controller = $this->controller();

        self::assertSame(400, $controller->browse($this->scoped([], ['mdi']), 'mdi')->getStatusCode());
        self::assertSame(400, $controller->browse($this->scoped(['lucide']), 'tabler')->getStatusCode());
        self::assertSame(400, $controller->browse($this->scoped([]), 'nope')->getStatusCode());
    }

    public function testSvgReturnsTheMarkupOfOneIcon(): void
    {
        $data = $this->json($this->controller()->svg('lucide:house'));

        self::assertStringContainsString('<path d="M1 1"/>', $data['svg']);
        self::assertFalse($data['animated']);
        self::assertTrue($this->json($this->controller()->svg('tabler:home'))['animated']);
    }

    public function testSvgReturns404ForAnInvalidOrUnknownIcon(): void
    {
        $controller = $this->controller();

        self::assertSame(404, $controller->svg('not an icon')->getStatusCode());
        self::assertSame(404, $controller->svg('nope:house')->getStatusCode());
    }

    private function controller(): IconsController
    {
        $httpClient = new MockHttpClient(function (string $method, string $url) {
            $this->requestedUrls[] = $url;

            return $this->iconifyResponse($url);
        });

        return new IconsController(new IconifyClient($httpClient, new ArrayAdapter()), new FontScopeSigner('secret'));
    }

    private function scoped(array $include, array $exclude = []): Request
    {
        return new Request((new FontScopeSigner('secret'))->scope($include, $exclude));
    }

    private function json(JsonResponse $response): array
    {
        return json_decode($response->getContent(), true);
    }

    private function searchUrl(): ?string
    {
        $urls = array_filter($this->requestedUrls, static fn (string $url) => str_contains($url, '/search?'));

        return reset($urls) ?: null;
    }

    private function iconifyResponse(string $url): MockResponse
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        return match (parse_url($url, \PHP_URL_PATH)) {
            '/search' => new JsonMockResponse(['icons' => ['lucide:house', 'mdi:house', 'tabler:home', 'tabler:house', 'tabler:missing']]),
            '/collections' => new JsonMockResponse([
                'lucide' => ['name' => 'Lucide', 'total' => 2181, 'samples' => ['house', 'star']],
                'tabler' => ['name' => 'Tabler Icons', 'category' => 'Material', 'tags' => ['Uses Stroke', 'Contains Animations']],
                'mdi' => ['name' => 'Material Design Icons'],
            ]),
            '/collection' => new JsonMockResponse('tabler' === $query['prefix']
                ? ['prefix' => 'tabler', 'uncategorized' => array_map(static fn (int $number) => 'icon-'.$number, range(1, 200))]
                : ['prefix' => $query['prefix'], 'uncategorized' => ['house', 'star'], 'categories' => ['Weather' => ['sun', 'moon', 'star']]]),
            '/lucide.json' => new JsonMockResponse(['prefix' => 'lucide', 'width' => 24, 'height' => 24, 'icons' => array_fill_keys(explode(',', $query['icons']), ['body' => '<path d="M1 1"/>'])]),
            '/mdi.json' => new JsonMockResponse(['prefix' => 'mdi', 'icons' => ['house' => ['body' => '<path d="M3 3"/>']]]),
            '/tabler.json' => new JsonMockResponse([
                'prefix' => 'tabler',
                'icons' => ['home' => ['body' => '<path d="M2 2"/><animate attributeName="opacity"/>', 'width' => 32, 'height' => 32]],
                'aliases' => ['house' => ['parent' => 'home']],
                'not_found' => ['missing'],
            ]),
            default => new MockResponse('404', ['http_code' => 404]),
        };
    }
}
