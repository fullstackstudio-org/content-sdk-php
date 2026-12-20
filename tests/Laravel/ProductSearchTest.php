<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Tests\Laravel;

use FullStackStudio\Content\ContentClient;
use FullStackStudio\Content\Http\TransportException;
use FullStackStudio\Content\Laravel\HubCooldown;
use FullStackStudio\Content\Laravel\ProductSearchResult;
use FullStackStudio\Content\Laravel\View\Components\ProductResult;
use FullStackStudio\Content\Tests\Support\FakeTransport;
use Illuminate\Support\Facades\Blade;

/** The product search route, `<x-content::product-search>` and `<x-content::product-result>`. Never talks to the Hub (fake transport). */
final class ProductSearchTest extends LaravelTestCase
{
    private FakeTransport $content;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('content.product_search.ip_header', 'cf-connecting-ip');
        $app['config']->set('content.product_search.rate_limit', 5);
    }

    protected function setUp(): void
    {
        parent::setUp();

        HubCooldown::clear();
        $this->content = new FakeTransport();
        $this->app->singleton(ContentClient::class, fn () => new ContentClient(['token' => 'fsc_srv_laraveltoken', 'baseUrl' => 'https://hub.test', 'transport' => $this->content]));
    }

    /** @return array<string, mixed> */
    private static function product(array $extra = []): array
    {
        return [...[
            'id' => '3f2a', 'slug' => 'amd-ryzen-7-9800x3d', 'locale' => 'nl', 'name' => 'AMD Ryzen 7 9800X3D', 'summary' => 'Processor met 8 cores voor gamers.',
            'path' => '/producten/amd-ryzen-7-9800x3d',
            'image' => ['id' => '9b1c', 'url' => 'https://hub.test/api/media/9b1c', 'alt' => 'Doos', 'width' => 1200, 'height' => 1200],
            'currency' => 'EUR', 'pricesIncludeVat' => true, 'vatRate' => 21, 'priceFromCents' => 44900, 'priceToCents' => 44900, 'compareAtPriceCents' => 49900,
            'discountPercent' => 10, 'inStock' => true, 'variantCount' => 1,
            'variants' => [['id' => 'v1', 'sku' => 'SECRET-SKU', 'priceCents' => 44900, 'inStock' => true]],
            'categories' => [['id' => 'c41e', 'slug' => 'processors', 'name' => 'Processors']],
            'specs' => [['label' => 'Merk', 'value' => 'AMD']], 'rating' => ['average' => 4.8, 'count' => 12],
        ], ...$extra];
    }

    /** @return array<string, mixed> */
    private static function answer(?array $products = null): array
    {
        return [
            'query' => 'ryzen', 'total' => 3, 'limit' => 6, 'offset' => 0, 'engine' => 'meilisearch', 'products' => $products ?? [self::product()],
            'facets' => ['categories' => [
                ['id' => 'p', 'slug' => 'componenten', 'name' => 'Componenten', 'parentId' => null, 'count' => 3],
                ['id' => 'a', 'slug' => 'moederborden', 'name' => 'Moederborden', 'parentId' => 'p', 'count' => 1],
                ['id' => 'c41e', 'slug' => 'processors', 'name' => 'Processors', 'parentId' => 'p', 'count' => 2],
                ['id' => 'z', 'slug' => 'leeg', 'name' => 'Leeg', 'parentId' => null, 'count' => 0],
            ], 'price' => ['min' => 1, 'max' => 2], 'inStock' => 1, 'onSale' => 1, 'specs' => []],
            'discounts' => [],
        ];
    }

    private function hub(array $project = ['modules' => ['products', 'search']]): void
    {
        $this->content->queue(FakeTransport::json($project), FakeTransport::json(self::answer()));
    }

    public function testItAsksTheHubForSuggestionsWithTheVisitorIpAndHandsBackOnlyWhatTheFieldDraws(): void
    {
        $this->hub();

        $response = $this->get('/_fsc/products/search?q=ryzen&limit=4&locale=nl&category=processors&specs=x&suggest=0&facets=0&token=abc', ['cf-connecting-ip' => '203.0.113.9'])
            ->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('total', 3)
            ->assertJsonPath('products.0.name', 'AMD Ryzen 7 9800X3D')
            ->assertJsonPath('products.0.image.url', 'https://hub.test/api/media/9b1c');

        $search = $this->content->last();
        self::assertSame('/api/v1/products/search', parse_url($search->url, PHP_URL_PATH));
        self::assertSame('q=ryzen&locale=nl&category=processors&limit=4&facets=1&suggest=1', (string) parse_url($search->url, PHP_URL_QUERY), 'only allowed parameters, suggest and facets forced');
        self::assertSame('203.0.113.9', $search->headers['X-FSC-Client-Ip'] ?? null);

        $body = (string) $response->getContent();
        foreach (['fsc_srv_', 'SECRET-SKU', 'variants', 'vatRate', 'sortOrder', 'rating', 'specs'] as $secret) {
            self::assertStringNotContainsString($secret, $body);
        }

        // At most three categories, the biggest first, none without matches.
        self::assertSame([['slug' => 'processors', 'name' => 'Processors', 'count' => 2], ['slug' => 'moederborden', 'name' => 'Moederborden', 'count' => 1]], $response->json('categories'));
        self::assertSame([], $response->headers->getCookies());
        self::assertSame('max-age=15, private', $response->headers->get('Cache-Control'));
    }

    public function testInvalidInputNeverReachesTheHub(): void
    {
        $urls = [
            '/_fsc/products/search', '/_fsc/products/search?q=a', '/_fsc/products/search?q[]=abc', '/_fsc/products/search?q=' . str_repeat('x', 101),
            '/_fsc/products/search?q=abc&limit=9', '/_fsc/products/search?q=abc&limit=0', '/_fsc/products/search?q=abc&limit=x',
            '/_fsc/products/search?q=abc&locale=nl_NL', '/_fsc/products/search?q=abc&category[]=a b', '/_fsc/products/search?q=abc&category[a]=1',
            '/_fsc/products/search?q=abc&category[]=a&category[]=b&category[]=c&category[]=d&category[]=e&category[]=f',
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertStatus(400)->assertExactJson(['error' => 'invalid_request']);
        }

        self::assertCount(0, $this->content->requests);
    }

    public function testAHubOutageGivesAnEmptyAnswerNeverAnErrorPage(): void
    {
        $this->content->queue(FakeTransport::json(['modules' => ['products', 'search']]), FakeTransport::json(['error' => ['code' => 'internal_error', 'message' => 'boom at /srv/app.php']], 500));
        $response = $this->get('/_fsc/products/search?q=ryzen')->assertOk()->assertExactJson(['enabled' => true, 'unavailable' => true, 'query' => 'ryzen', 'total' => 0, 'products' => [], 'categories' => []]);

        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertStringNotContainsString('boom', (string) $response->getContent());
    }

    public function testAnUnreachableHubTripsTheCooldownSoTheNextKeystrokeIsNotAHubCall(): void
    {
        $this->content->queue(FakeTransport::json(['modules' => ['products', 'search']]), new TransportException('down', true));
        $this->get('/_fsc/products/search?q=ryzen')->assertOk()->assertJsonPath('total', 0);
        $before = count($this->content->requests);

        $this->get('/_fsc/products/search?q=ryzen+7')->assertOk()->assertJsonPath('products', []);
        self::assertSame($before, count($this->content->requests), 'no Hub call during the cooldown');
        HubCooldown::clear();
    }

    public function testTheFieldTurnsItselfOffWhenTheModulesAreOffOrTheHubDoesNotKnowTheRoute(): void
    {
        $this->content->queue(FakeTransport::json(['modules' => ['products']]));
        $this->get('/_fsc/products/search?q=ryzen')->assertOk()->assertExactJson(['enabled' => false]);
        self::assertCount(1, $this->content->requests, 'only the project read, no search');

        // Project modules are cached for the next keystroke too; here a fresh client sees the module on but the route missing (older Hub).
        $this->app->singleton(ContentClient::class, fn () => new ContentClient(['token' => 'fsc_srv_laraveltoken', 'baseUrl' => 'https://hub.test', 'transport' => $this->content]));
        $this->content->queue(FakeTransport::json(['modules' => ['products', 'search']]), FakeTransport::json(['error' => ['code' => 'not_found', 'message' => 'x']], 404));
        $this->get('/_fsc/products/search?q=ryzen')->assertOk()->assertExactJson(['enabled' => false])->assertHeader('Cache-Control', 'max-age=60, private');
    }

    public function testItRateLimitsPerVisitorIp(): void
    {
        $this->content->always(FakeTransport::json(['modules' => ['products', 'search'], 'products' => []]));

        for ($i = 0; $i < 5; $i++) {
            $this->get('/_fsc/products/search?q=ryzen', ['cf-connecting-ip' => '203.0.113.9'])->assertOk();
        }

        $this->get('/_fsc/products/search?q=ryzen', ['cf-connecting-ip' => '203.0.113.9'])->assertStatus(429)->assertJsonPath('products', []);
        $this->get('/_fsc/products/search?q=ryzen', ['cf-connecting-ip' => '203.0.113.10'])->assertOk();
    }

    public function testTheAssetsAreServed(): void
    {
        $js = $this->get('/_fsc/products/field.js')->assertOk();
        self::assertStringStartsWith('text/javascript', (string) $js->headers->get('Content-Type'));
        self::assertStringContainsString('data-fsc-psearch', (string) $js->getContent());

        $css = $this->get('/_fsc/products/field.css')->assertOk();
        self::assertStringStartsWith('text/css', (string) $css->headers->get('Content-Type'));
        self::assertStringContainsString('.fsc-psearch__list', (string) $css->getContent());
    }

    public function testTheFieldIsAPlainGetFormThatWorksWithoutJavaScript(): void
    {
        $html = Blade::render('<x-content::product-search action="/winkel/zoeken" locale="nl" value="ryzen" />');

        self::assertMatchesRegularExpression('#<form class="fsc-psearch__form" method="get" action="/winkel/zoeken" role="search">#', $html);
        self::assertStringContainsString('<input id="', $html);
        self::assertStringContainsString('type="search" name="q" value="ryzen"', $html);
        self::assertStringContainsString('<button type="submit" class="fsc-psearch__submit">Zoeken</button>', $html);
        // The combobox roles are added by the script, so the field is an ordinary input without it.
        self::assertStringNotContainsString('role="combobox"', $html);
        self::assertSame(1, substr_count(Blade::render('<x-content::product-search /><x-content::product-search name="s" />'), '/_fsc/products/field.js'));
        self::assertStringNotContainsString('field.css', Blade::render('<x-content::product-search :styles="false" />'));
        self::assertStringContainsString('<form class="fsc-psearch__form" method="get" action="/zoeken"', Blade::render('<x-content::product-search />'));

        $settings = json_decode(html_entity_decode((string) preg_replace('/^.*data-fsc-config="([^"]*)".*$/s', '$1', $html)), true);
        self::assertSame('/_fsc/products/search', $settings['searchUrl']);
        self::assertSame('Alle resultaten ({count})', $settings['labels']['allResults']);
        self::assertStringNotContainsString('fsc_srv_', $html);
    }

    public function testTheFieldPrefillsFromTheRequestAndEscapes(): void
    {
        $this->app['request']->query->set('q', 'ryzen"><script>alert(1)</script>');
        $html = Blade::render('<x-content::product-search />');

        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringContainsString('value="ryzen&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $html);
        self::assertStringContainsString('Search products', Blade::render('<x-content::product-search locale="en" />'));
        self::assertStringContainsString('Eigen label', Blade::render('<x-content::product-search :labels="[\'label\' => \'Eigen label\']" />'));
    }

    public function testTheResultComponentShowsPriceDiscountAndHighlightWithoutHtmlInjection(): void
    {
        $html = Blade::render('<x-content::product-result :product="$p" locale="nl" highlight="ryzen 9" />', ['p' => self::product(['name' => 'AMD <b>Ryzen</b> 9800X3D'])]);

        self::assertStringContainsString('<mark>Ryzen</mark>', $html);
        self::assertStringContainsString('<mark>9</mark>', $html);
        self::assertStringContainsString('AMD &lt;b&gt;', $html);
        self::assertStringNotContainsString('<b>Ryzen', $html);
        self::assertStringContainsString('href="/producten/amd-ryzen-7-9800x3d"', $html);
        self::assertStringContainsString('€ 449,00', $html);
        self::assertStringContainsString('€ 499,00', $html);
        self::assertStringContainsString('-10%', $html);
        self::assertStringContainsString('width="48" height="48" alt=""', $html);
        self::assertStringNotContainsString('fsc-product-result__from', $html);
        self::assertStringNotContainsString('Niet leverbaar', $html);
    }

    public function testTheResultComponentHandlesFromPricesStockAndMissingParts(): void
    {
        $html = Blade::render('<x-content::product-result :product="$p" locale="en" />', ['p' => self::product(['priceToCents' => 59900, 'compareAtPriceCents' => null, 'discountPercent' => null, 'inStock' => false, 'image' => null, 'summary' => ''])]);

        self::assertStringContainsString('from</span>', $html);
        self::assertStringContainsString('€449.00', $html);
        self::assertStringContainsString('Out of stock', $html);
        self::assertStringContainsString('is-unavailable', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('fsc-product-result__summary', $html);
        self::assertStringNotContainsString('fsc-product-result__badge', $html);
    }

    public function testTheResultComponentRefusesUnsafeLinksAndNamelessProducts(): void
    {
        foreach (['javascript:alert(1)', '//evil.test/x', 'data:text/html,x', '/a b', ''] as $path) {
            self::assertSame('', trim(Blade::render('<x-content::product-result :product="$p" />', ['p' => self::product(['path' => $path])])), $path);
        }

        self::assertSame('', trim(Blade::render('<x-content::product-result :product="$p" />', ['p' => self::product(['name' => ' '])])));

        $html = Blade::render('<x-content::product-result :product="$p" />', ['p' => self::product(['image' => ['url' => 'javascript:alert(1)']])]);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testSplitMarksWordsCaseInsensitivelyAndASingleLetterOnlyAtAWordStart(): void
    {
        self::assertSame([['text' => 'AMD ', 'mark' => false], ['text' => 'Ryzen', 'mark' => true], ['text' => ' 7', 'mark' => false]], ProductResult::split('AMD Ryzen 7', 'ryzen'));
        self::assertSame([['text' => 'AMD Ryzen 7', 'mark' => false]], ProductResult::split('AMD Ryzen 7', ''));
        $parts = ProductResult::split('Stoel Pro', 'p');
        self::assertSame([['text' => 'Stoel ', 'mark' => false], ['text' => 'P', 'mark' => true], ['text' => 'ro', 'mark' => false]], $parts);
    }

    public function testMoneyAndUrlHelpers(): void
    {
        self::assertSame('€ 1.299,50', ProductSearchResult::money(129950, 'EUR', 'nl'));
        self::assertSame('€1,299.50', ProductSearchResult::money(129950, 'EUR', 'en'));
        self::assertNull(ProductSearchResult::safeUrl('javascript:alert(1)'));
        self::assertSame('https://x.test/a', ProductSearchResult::safeUrl('https://x.test/a'));
        self::assertSame('/p?x=1', ProductSearchResult::safeUrl('/p?x=1'));
    }
}
