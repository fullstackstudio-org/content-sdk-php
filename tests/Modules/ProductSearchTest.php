<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Tests\Modules;

use FullStackStudio\Content\ContentException;
use FullStackStudio\Content\Tests\Support\FakeTransport;
use FullStackStudio\Content\Tests\Support\ModuleTestCase;

/** `$client->products->search()`: the query it builds, the visitor IP, no caching by default. */
final class ProductSearchTest extends ModuleTestCase
{
    public function testItSendsEveryParameterAndRepeatsTheLists(): void
    {
        $this->http->always(FakeTransport::json(['query' => 'ryzen', 'total' => 1, 'limit' => 20, 'offset' => 0, 'engine' => 'meilisearch', 'products' => [['id' => 'p1']], 'facets' => null, 'discounts' => []]));

        $result = $this->client()->products->search([
            'q' => 'ryzen 7',
            'locale' => 'nl',
            'category' => ['processors', 'moederborden'],
            'specs' => ['Merk|AMD', 'Socket|AM5'],
            'minPriceCents' => 10000,
            'maxPriceCents' => 50000,
            'inStock' => true,
            'onSale' => true,
            'sort' => 'price_asc',
            'limit' => 12,
            'offset' => 24,
            'facets' => true,
            'suggest' => true,
        ]);

        self::assertSame('/products/search', $this->http->lastPath());
        self::assertSame(
            'q=ryzen+7&locale=nl&category=processors&category=moederborden&specs=Merk%7CAMD&specs=Socket%7CAM5&minPriceCents=10000&maxPriceCents=50000&sort=price_asc&limit=12&offset=24&inStock=1&onSale=1&facets=1&suggest=1',
            (string) parse_url($this->http->last()->url, PHP_URL_QUERY),
        );
        self::assertSame('p1', $result['products'][0]['id']);
        self::assertSame('meilisearch', $result['engine']);
    }

    public function testASpecsMapBecomesLabelPipeValueAndFalseFlagsAreLeftOut(): void
    {
        $this->http->always(FakeTransport::json(['products' => []]));

        $this->client()->products->search(['specs' => ['Merk' => ['AMD', 'Intel'], 'Socket' => 'AM5', 'Tweede|Waarde'], 'inStock' => false, 'onSale' => false, 'category' => 'cpu']);

        self::assertSame(
            'category=cpu&specs=Merk%7CAMD&specs=Merk%7CIntel&specs=Socket%7CAM5&specs=Tweede%7CWaarde',
            (string) parse_url($this->http->last()->url, PHP_URL_QUERY),
        );
    }

    public function testNoParametersIsBrowsingAndTheShapeIsAlwaysComplete(): void
    {
        $this->http->always(FakeTransport::json([]));

        $result = $this->client()->products->search();

        self::assertSame('', (string) parse_url($this->http->last()->url, PHP_URL_QUERY));
        self::assertSame([], $result['products']);
        self::assertSame([], $result['discounts']);
        self::assertNull($result['facets']);
    }

    public function testTheVisitorIpTravelsInTheHeaderOnlyForAServerToken(): void
    {
        $this->http->always(FakeTransport::json(['products' => []]));

        $this->client()->products->search(['q' => 'a'], ['clientIp' => '203.0.113.9']);
        self::assertSame('203.0.113.9', $this->http->last()->headers['X-FSC-Client-Ip'] ?? null);
        self::assertStringNotContainsString('203.0.113.9', $this->http->last()->url);

        $this->client(self::PUB)->products->search(['q' => 'a'], ['clientIp' => '203.0.113.9']);
        self::assertArrayNotHasKey('X-FSC-Client-Ip', $this->http->last()->headers);

        $this->client()->products->search(['q' => 'a'], ['clientIp' => 'not an ip']);
        self::assertArrayNotHasKey('X-FSC-Client-Ip', $this->http->last()->headers);
    }

    public function testItIsNotCachedUnlessAskedAndThenForAShortTime(): void
    {
        $this->http->always(FakeTransport::json(['products' => []]));
        $client = $this->client();

        $client->products->search(['q' => 'ryzen']);
        $client->products->search(['q' => 'ryzen']);
        self::assertCount(2, $this->http->requests, 'no shared cache by default');

        $cached = $this->client(self::SERVER, ['cache' => new \FullStackStudio\Content\Cache\VersionedTagCache(new \FullStackStudio\Content\Cache\ArrayStore())]);
        $cached->products->search(['q' => 'ryzen'], ['cache' => true]);
        $cached->products->search(['q' => 'ryzen'], ['cache' => true]);
        self::assertCount(3, $this->http->requests, 'cache => true keeps the answer');

        $cached->products->search(['q' => 'ryzen']);
        self::assertCount(4, $this->http->requests, 'a call without the option still goes to the Hub');
    }

    public function testAnErrorOfTheHubIsAContentException(): void
    {
        $this->http->always(FakeTransport::json(['error' => ['code' => 'invalid_request', 'message' => 'q is too long']], 400));

        try {
            $this->client()->products->search(['q' => str_repeat('a', 101)]);
            self::fail('expected a ContentException');
        } catch (ContentException $error) {
            self::assertSame(400, $error->status());
        }

        $this->http->always(FakeTransport::json(['error' => ['code' => 'not_found', 'message' => 'x']], 404));
        $this->expectException(ContentException::class);
        $this->client()->products->search(['q' => 'ab']);
    }
}
