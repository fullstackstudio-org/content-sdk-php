<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Modules;

use FullStackStudio\Content\ContentException;
use FullStackStudio\Content\Internal\Arr;
use FullStackStudio\Content\Internal\ModuleContext;
use FullStackStudio\Content\Tags;

/**
 * Products (`$client->products`): read with any token (a pub token only sees active products), manage with a server token and `products:write`.
 */
final class Products
{
    public function __construct(private readonly ModuleContext $ctx)
    {
    }

    /**
     * Without description, variants and photos (cover, "from" price and `inStock` only).
     *
     * @param array{category?: string, q?: string, status?: string, page?: int, limit?: int} $params
     * @param array<string, mixed> $options
     * @return array<string, mixed> `products`, `page`, `limit`, `total`
     */
    public function list(array $params = [], array $options = []): array
    {
        return $this->ctx->withTotal($this->ctx->get('/products', [Tags::PRODUCTS], Arr::pick($params, ['category', 'q', 'status', 'page', 'limit']), $options));
    }

    /**
     * By slug or id, with variants, photos and `descriptionHtml`. 404 for a draft or archived product with a pub token.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function get(string $ref, array $options = []): array
    {
        return $this->ctx->get('/products/' . ModuleContext::seg($ref), [Tags::PRODUCTS, Tags::product($ref)], null, $options)->data['product'] ?? [];
    }

    /**
     * Search and filter the ACTIVE products, fast enough for type-ahead (`GET /api/v1/products/search`; modules `products` and `search`, scope
     * `products:read`, so any token works). Every result carries what a list needs (photo, name, price, compare-at price, discount percentage,
     * stock, specifications), so a second request per product is not needed. The Hub searches in Meilisearch and falls back to the database on its own.
     *
     * Parameters (all optional; wrong values give a 400 `ContentException`):
     * - `q` search term, 100 characters at most; empty = browse with filters only
     * - `locale` only products in this language (`nl`, `en-gb`)
     * - `category` slug or id, a string or a list (max 20, more than one = OR, sub categories count)
     * - `specs` a list of `label|value` strings, or a map `label => value|list of values` (`['Merk' => ['AMD', 'Intel'], 'Socket' => 'AM5']`, the same label = OR, different labels = AND)
     * - `minPriceCents`, `maxPriceCents` bounds (inclusive) on `priceFromCents`
     * - `inStock`, `onSale` `true` = only those (`false` = no filter)
     * - `sort` `relevance` (default), `price_asc`, `price_desc`, `newest`, `name`
     * - `limit` 1 to 50 (default 20), `offset` 0 to 1000
     * - `facets` `true` = also compute `facets` (otherwise `facets` is null)
     * - `suggest` `true` = searching while typing: the same answer, but not counted in the search statistics
     *
     * The visitor's IP goes to the Hub as `X-FSC-Client-Ip` (option `clientIp`, else the configured IP; server token only) so the Hub rate limits
     * per visitor. The answer is NOT cached by default (price, stock and every typed prefix would fill the cache for nothing): pass
     * `['cache' => true]` to keep it for `ttl` seconds (default 30) under the `products` tag.
     *
     * @param array{q?: string, locale?: string, category?: string|list<string>, specs?: list<string>|array<string, string|list<string>>, minPriceCents?: int, maxPriceCents?: int, inStock?: bool, onSale?: bool, sort?: string, limit?: int, offset?: int, facets?: bool, suggest?: bool} $params
     * @param array{clientIp?: string, timeoutMs?: int, cache?: bool, ttl?: int} $options
     * @return array{query: string, total: int, limit: int, offset: int, engine: string, products: list<array<string, mixed>>, facets: array<string, mixed>|null, discounts: list<array<string, mixed>>}
     *         `products[]`: id, slug, locale, name, summary (plain text, 300 characters at most), path, image (`{id, url, alt, width, height}` or null), currency,
     *         pricesIncludeVat, vatRate, priceFromCents, priceToCents, compareAtPriceCents, discountPercent, inStock, variantCount, variants, categories, specs,
     *         rating (`{average, count}` or null), sortOrder, createdAt, updatedAt
     */
    public function search(array $params = [], array $options = []): array
    {
        $ip = $this->ctx->visitorIp($options['clientIp'] ?? null);
        $cache = ($options['cache'] ?? false) === true;
        $callOptions = Arr::pick($options, ['timeoutMs']) + ['cache' => $cache];

        if ($cache) {
            $callOptions['ttl'] = (int) ($options['ttl'] ?? 30);
        }

        $data = $this->ctx->execute([
            'path' => '/products/search',
            'tags' => [Tags::PRODUCTS],
            'query' => self::searchQuery($params),
            'headers' => $ip !== null ? ['X-FSC-Client-Ip' => $ip] : null,
            'options' => $callOptions,
        ])->data;

        $data = is_array($data) ? $data : [];
        $data['products'] = is_array($data['products'] ?? null) ? array_values($data['products']) : [];
        $data['discounts'] = is_array($data['discounts'] ?? null) ? array_values($data['discounts']) : [];
        $data['facets'] = is_array($data['facets'] ?? null) ? $data['facets'] : null;

        return $data;
    }

    /**
     * The query of {@see self::search()}: lists become repeated parameters, a specs map becomes `label|value` strings, `false` flags are left out.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function searchQuery(array $params): array
    {
        $category = $params['category'] ?? null;
        $specs = [];

        foreach ((array) ($params['specs'] ?? []) as $label => $value) {
            if (is_int($label)) {
                $specs[] = $value;

                continue;
            }

            foreach ((array) $value as $one) {
                $specs[] = $label . '|' . $one;
            }
        }

        $query = [
            'q' => $params['q'] ?? null,
            'locale' => $params['locale'] ?? null,
            'category' => is_array($category) ? array_values($category) : $category,
            'specs' => $specs,
            'minPriceCents' => $params['minPriceCents'] ?? null,
            'maxPriceCents' => $params['maxPriceCents'] ?? null,
            'sort' => $params['sort'] ?? null,
            'limit' => $params['limit'] ?? null,
            'offset' => $params['offset'] ?? null,
        ];

        foreach (['inStock', 'onSale', 'facets', 'suggest'] as $flag) {
            if (($params[$flag] ?? false) === true) {
                $query[$flag] = '1';
            }
        }

        return $query;
    }

    /**
     * Product ids for "you might also like", ranked in the Hub (FullStack Intelligence): the hot topics of the consenting visitor first, then the
     * best sellers of the last 30 days, then the newest products. Only active products that can be bought. Needs a SERVER token; a pub token gets
     * a 403. Nothing is written and the answer holds no personal data.
     *
     * `$pid` is the visitor's consented browser id, sent in the header `X-FSI-Pid` (never in the URL) (`IntelligenceProxy::pid($request)` in Laravel: the `fsa_pid` cookie, null without consent or
     * under Global Privacy Control). Without one, or when the Hub cannot recognise it, you get the fallback. Pass `['gpc' => true]` in the options
     * when the visitor's request carried `Sec-GPC: 1`: the Hub then ignores the id even if one is given. `['locale' => 'en']` picks the language
     * (default: the project's default language). When personalisation is off for the project the Hub still answers with the fallback ids, so there
     * is always something to show.
     *
     * Not cached by the SDK (the answer depends on the visitor); the Hub caches per topic set for 60 seconds. For the full answer use
     * {@see self::recommendations()}, to get products instead of ids use {@see self::recommendedProducts()}.
     *
     * @param array{gpc?: bool, locale?: string, timeoutMs?: int} $options
     * @return list<string> product ids, best first (at most `$limit`, 1 to 24)
     */
    public function recommended(?string $pid = null, int $limit = 8, array $options = []): array
    {
        return $this->recommendations($pid, $limit, $options)['ids'];
    }

    /**
     * Like {@see self::recommended()}, with the Hub's flags: `active` (personalisation is on for the project) and `source` (`interest` when at
     * least one id came from the visitor's interests, otherwise `fallback`).
     *
     * @param array{gpc?: bool, locale?: string, timeoutMs?: int} $options
     * @return array{active: bool, source: string, ids: list<string>}
     */
    public function recommendations(?string $pid = null, int $limit = 8, array $options = []): array
    {
        $query = ['limit' => max(1, min(24, $limit)), 'locale' => $options['locale'] ?? null];

        $headers = ($options['gpc'] ?? false) === true ? ['Sec-GPC' => '1'] : [];

        // Only a well-formed browser id travels, and in a header: a URL ends up in access logs and error reports.
        if ($pid !== null && preg_match('/^[A-Za-z0-9-]{16,64}$/D', $pid) === 1) {
            $headers['X-FSI-Pid'] = $pid;
        }

        $data = $this->ctx->execute([
            'path' => '/products/recommended',
            'query' => $query,
            'headers' => $headers,
            'options' => Arr::pick($options, ['timeoutMs']),
        ])->data;
        $ids = array_values(array_filter(is_array($data['ids'] ?? null) ? $data['ids'] : [], 'is_string'));

        return ['active' => ($data['active'] ?? false) === true, 'source' => is_string($data['source'] ?? null) ? $data['source'] : 'fallback', 'ids' => $ids];
    }

    /**
     * The recommended products themselves: {@see self::recommended()} followed by one product read per id (`get()`, so the SDK cache and its
     * `product:{id}` tags apply). A product that disappeared in between, or that is out of stock by now, is skipped, so the list can be shorter than `$limit`. The reads run one after the other: keep `$limit` small (4 to 8).
     *
     * @param array{gpc?: bool, locale?: string, timeoutMs?: int} $options
     * @return list<array<string, mixed>> as {@see self::get()}, in the Hub's order
     */
    public function recommendedProducts(?string $pid = null, int $limit = 8, array $options = []): array
    {
        $products = [];

        foreach ($this->recommended($pid, $limit, $options) as $id) {
            try {
                $product = $this->get($id, Arr::pick($options, ['timeoutMs']));
            } catch (ContentException $error) {
                if ($error->status() === 404) {
                    continue;
                }

                throw $error;
            }

            if ($product !== [] && ($product['inStock'] ?? true) !== false) {
                $products[] = $product;
            }
        }

        return $products;
    }

    /**
     * The product categories as a tree. `name` and `description` come in the visitor's language (the call's `$options['locale']`, else the client's
     * content language on a multilingual project); every category has `locale` and `availableLocales`.
     *
     * @param array<string, mixed> $options
     * @return list<array<string, mixed>>
     */
    public function categories(array $options = []): array
    {
        return $this->ctx->get('/product-categories', [Tags::PRODUCT_CATEGORIES], ['locale' => $this->ctx->localeQuery($options)], $options)->data['categories'] ?? [];
    }

    /** Server token, `products:write`. @param array<string, mixed> $input @param array<string, mixed> $options @return array<string, mixed> the product */
    public function create(array $input, array $options = []): array
    {
        return $this->ctx->write('POST', '/products', $input, $options)['product'] ?? [];
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $options @return array<string, mixed> `product`, `changed` */
    public function update(string $id, array $input, array $options = []): array
    {
        return $this->ctx->write('PATCH', '/products/' . ModuleContext::seg($id), $input, $options);
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    public function delete(string $id, array $options = []): array
    {
        return $this->ctx->write('DELETE', '/products/' . ModuleContext::seg($id), null, $options);
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $options @return array<string, mixed> the variant */
    public function createVariant(string $productId, array $input, array $options = []): array
    {
        return $this->ctx->write('POST', '/products/' . ModuleContext::seg($productId) . '/variants', $input, $options)['variant'] ?? [];
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $options @return array<string, mixed> `variant`, `changed` */
    public function updateVariant(string $productId, string $variantId, array $input, array $options = []): array
    {
        return $this->ctx->write('PATCH', '/products/' . ModuleContext::seg($productId) . '/variants/' . ModuleContext::seg($variantId), $input, $options);
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    public function deleteVariant(string $productId, string $variantId, array $options = []): array
    {
        return $this->ctx->write('DELETE', '/products/' . ModuleContext::seg($productId) . '/variants/' . ModuleContext::seg($variantId), null, $options);
    }

    /**
     * Atomic: `['delta' => -1]` or `['set' => 8]`. Stock never goes below zero or below what is reserved (409 `out_of_stock`).
     *
     * @param array{delta?: int, set?: int} $change
     * @param array<string, mixed> $options
     * @return array<string, mixed> the stock
     */
    public function setStock(string $productId, string $variantId, array $change, array $options = []): array
    {
        return $this->ctx->write('PATCH', '/products/' . ModuleContext::seg($productId) . '/variants/' . ModuleContext::seg($variantId) . '/stock', $change, $options)['stock'] ?? [];
    }

    /**
     * @param array{limit?: int} $params
     * @param array<string, mixed> $options
     * @return list<array<string, mixed>>
     */
    public function revisions(string $productId, array $params = [], array $options = []): array
    {
        return $this->ctx->execute(['path' => '/products/' . ModuleContext::seg($productId) . '/revisions', 'query' => Arr::pick($params, ['limit']), 'options' => $options])->data['revisions'] ?? [];
    }

    /** @param array<string, mixed> $input `name` is required @param array<string, mixed> $options @return array<string, mixed> the category */
    public function createCategory(array $input, array $options = []): array
    {
        return $this->ctx->write('POST', '/product-categories', $input, $options)['category'] ?? [];
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $options @return array<string, mixed> `category`, `changed` */
    public function updateCategory(string $id, array $input, array $options = []): array
    {
        return $this->ctx->write('PATCH', '/product-categories/' . ModuleContext::seg($id), $input, $options);
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    public function deleteCategory(string $id, array $options = []): array
    {
        return $this->ctx->write('DELETE', '/product-categories/' . ModuleContext::seg($id), null, $options);
    }
}
