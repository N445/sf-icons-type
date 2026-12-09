<?php

namespace N445\IconsTypeBundle\Tests\Controller;

use N445\IconsTypeBundle\Controller\IconsController;
use N445\IconsTypeBundle\Iconify\IconifyClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class IconsControllerTest extends TestCase
{
    private array $requestedUrls = [];

    public function testSearchReturnsNamesWithSvgMarkup(): void
    {
        $response = $this->controller()->search('house', 'lucide,tabler');
        $icons = json_decode($response->getContent(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['lucide:house', 'tabler:home', 'tabler:house'], array_column($icons, 'name'));
        self::assertSame('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="1em" height="1em" aria-hidden="true"><path d="M1 1"/></svg>', $icons[0]['svg']);
        self::assertStringContainsString('viewBox="0 0 32 32"', $icons[1]['svg']);
        self::assertStringContainsString('<path d="M2 2"/>', $icons[2]['svg'], 'An alias renders the icon of its parent.');
        self::assertStringContainsString('prefixes=lucide%2Ctabler', $this->requestedUrls[0]);
    }

    public function testSearchIsCached(): void
    {
        $controller = $this->controller();

        $controller->search('house', 'lucide,tabler');
        $controller->search('house', 'lucide,tabler');

        self::assertCount(3, $this->requestedUrls);
    }

    public function testSearchIgnoresInvalidPrefixesAndEmptyQueries(): void
    {
        $controller = $this->controller();

        self::assertSame('[]', $controller->search('  ', 'lucide')->getContent());
        self::assertSame('[]', $controller->search('house', '../etc,UPPER')->getContent());
        self::assertSame([], $this->requestedUrls);
    }

    public function testSetsReturnsTheNamesOfTheRequestedPrefixes(): void
    {
        $sets = json_decode($this->controller()->sets('lucide,unknown,Bad!')->getContent(), true);

        self::assertSame([
            ['prefix' => 'lucide', 'name' => 'Lucide'],
            ['prefix' => 'unknown', 'name' => 'unknown'],
        ], $sets);
    }

    public function testSvgReturnsTheMarkupOfOneIcon(): void
    {
        $data = json_decode($this->controller()->svg('lucide:house')->getContent(), true);

        self::assertStringContainsString('<path d="M1 1"/>', $data['svg']);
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

            return $this->iconifyResponse(parse_url($url, \PHP_URL_PATH));
        });

        return new IconsController(new IconifyClient($httpClient, new ArrayAdapter()));
    }

    private function iconifyResponse(string $path): MockResponse
    {
        return match ($path) {
            '/search' => new JsonMockResponse(['icons' => ['lucide:house', 'tabler:home', 'tabler:house', 'tabler:missing']]),
            '/collections' => new JsonMockResponse(['lucide' => ['name' => 'Lucide'], 'tabler' => ['name' => 'Tabler Icons']]),
            '/lucide.json' => new JsonMockResponse(['prefix' => 'lucide', 'width' => 24, 'height' => 24, 'icons' => ['house' => ['body' => '<path d="M1 1"/>']]]),
            '/tabler.json' => new JsonMockResponse([
                'prefix' => 'tabler',
                'icons' => ['home' => ['body' => '<path d="M2 2"/>', 'width' => 32, 'height' => 32]],
                'aliases' => ['house' => ['parent' => 'home']],
                'not_found' => ['missing'],
            ]),
            default => new MockResponse('404', ['http_code' => 404]),
        };
    }
}
