<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Laravel;

use FullStackStudio\Content\ContentClient;
use FullStackStudio\Content\ContentException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * The product search routes under `content.product_search.path` (default `/_fsc/products`), registered without the `web` group: no session, cookies or CSRF.
 *
 * - `GET search?q=&limit=&locale=&category=`: what `<x-content::product-search>` asks while the visitor types. This site asks the Hub
 *   (`GET /products/search` with `suggest=1` and `facets=1`) with the server token, so no token reaches the browser, and hands back only what the
 *   field draws ({@see ProductSearchResult::trim()}) plus at most three matching categories. Other query parameters are ignored, invalid input is
 *   a 400 without a Hub call, and the visitor's IP (`content.product_search.ip_header`) is passed on as `X-FSC-Client-Ip`.
 * - A Hub failure or an unreachable Hub (the shared {@see HubCooldown} applies) answers an empty result (never an error page, never a stack
 *   trace) with `no-store`. A project without the modules `products` and `search`, or a Hub that does not know the route yet (404), answers
 *   `{"enabled": false}`: the field then stays a plain form for the rest of the page view.
 * - `GET field.js` and `GET field.css`: the script and the styles behind the field and `<x-content::product-result>`.
 *
 * Nothing about a query is logged.
 */
final class ProductSearchController
{
    public const MAX_LIMIT = 8;

    public const DEFAULT_LIMIT = 6;

    public function search(Request $request, ContentClient $content): Response
    {
        $q = $request->query('q');
        $limit = $request->query('limit');
        $locale = $request->query('locale');
        $category = $request->query('category');
        $query = is_string($q) ? trim(preg_replace('/\s+/u', ' ', $q) ?? '') : null;
        $categories = $category === null ? [] : (is_array($category) ? $category : [$category]);

        if (
            $query === null || mb_strlen($query) < 2 || mb_strlen($query) > 100
            || ($limit !== null && (!is_string($limit) || preg_match('/^[1-' . self::MAX_LIMIT . ']$/D', $limit) !== 1))
            || ($locale !== null && (!is_string($locale) || preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})?$/D', $locale) !== 1))
            || count($categories) > 5 || !array_is_list($categories)
            || array_filter($categories, static fn (mixed $one): bool => !is_string($one) || preg_match('/^[A-Za-z0-9._-]{1,100}$/D', $one) !== 1) !== []
        ) {
            return $this->json(['error' => 'invalid_request'], 400);
        }

        if ($this->tooMany($request)) {
            return $this->json(['products' => [], 'total' => 0, 'categories' => []], 429);
        }

        try {
            if (!$this->modulesOn($content)) {
                return $this->json(['enabled' => false], 200, 'private, max-age=60');
            }

            $answer = HubCooldown::read(fn (): array => $content->products->search([
                'q' => $query,
                'locale' => $locale,
                'category' => $categories === [] ? null : array_values($categories),
                'limit' => $limit === null ? self::DEFAULT_LIMIT : (int) $limit,
                'facets' => true,
                'suggest' => true,
            ], HubCooldown::options(['clientIp' => $this->visitorIp($request)])));
        } catch (ContentException $error) {
            // A Hub that does not know the route (older release) or the modules being off: the field stays a plain form.
            if (in_array($error->status(), [404, 403], true)) {
                return $this->json(['enabled' => false], 200, 'private, max-age=60');
            }

            return $this->empty($query);
        } catch (Throwable) {
            return $this->empty($query);
        }

        $products = [];

        foreach ($answer['products'] as $product) {
            $item = is_array($product) ? ProductSearchResult::trim($product) : null;

            if ($item !== null) {
                $products[] = $item;
            }
        }

        return $this->json([
            'enabled' => true,
            'query' => $query,
            'total' => is_int($answer['total'] ?? null) ? $answer['total'] : count($products),
            'products' => array_slice($products, 0, self::MAX_LIMIT),
            'categories' => $this->categories($answer['facets'] ?? null),
        ], 200, 'private, max-age=15');
    }

    public function script(): Response
    {
        return $this->asset('fsc-product-search.js', 'text/javascript');
    }

    public function styles(): Response
    {
        return $this->asset('fsc-product-search.css', 'text/css');
    }

    /** At most three categories of the matching products, the deepest ones, the biggest first; only a name and a slug leave the site. */
    private function categories(mixed $facets): array
    {
        $rows = is_array($facets) && is_array($facets['categories'] ?? null) ? $facets['categories'] : [];
        $out = [];
        // The counts include every parent, so a parent would always win from the category that says more.
        $parents = array_filter(array_column(array_filter($rows, static fn (mixed $row): bool => is_array($row) && is_int($row['count'] ?? null) && $row['count'] > 0), 'parentId'), 'is_string');

        foreach ($rows as $row) {
            if (is_array($row) && in_array($row['id'] ?? null, $parents, true)) {
                continue;
            }

            if (!is_array($row) || !is_string($row['name'] ?? null) || !is_string($row['slug'] ?? null) || !is_int($row['count'] ?? null) || $row['count'] < 1
                || preg_match('/^[A-Za-z0-9._-]{1,100}$/D', $row['slug']) !== 1) {
                continue;
            }

            $out[] = ['slug' => $row['slug'], 'name' => mb_substr($row['name'], 0, 100), 'count' => $row['count']];
        }

        usort($out, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return array_slice($out, 0, 3);
    }

    /** False only when the project's module list is present and lacks `products` or `search`; an answer without a list says nothing. */
    private function modulesOn(ContentClient $content): bool
    {
        try {
            $modules = HubCooldown::read(fn (): array => $content->getProject(['cache' => true]))['modules'] ?? null;
        } catch (Throwable) {
            return true;
        }

        return !is_array($modules) || (in_array('products', $modules, true) && in_array('search', $modules, true));
    }

    /** The Hub did not answer: `unavailable`, so the field closes instead of claiming that nothing was found. */
    private function empty(string $query): Response
    {
        return $this->json(['enabled' => true, 'unavailable' => true, 'query' => $query, 'total' => 0, 'products' => [], 'categories' => []]);
    }

    private function tooMany(Request $request): bool
    {
        try {
            $limiter = app(RateLimiter::class);
            $key = 'fsc-psearch:' . hash('sha256', (string) $this->visitorIp($request));

            if ($limiter->tooManyAttempts($key, max(1, (int) config('content.product_search.rate_limit', 240)))) {
                return true;
            }

            $limiter->hit($key, 60);
        } catch (Throwable) {
            // No cache for the limiter: let it through rather than break the field.
        }

        return false;
    }

    private function visitorIp(Request $request): ?string
    {
        // The proxy header only from a trusted proxy (see ContentServiceProvider::visitorIp()).
        return ContentServiceProvider::visitorIp($request, config('content.product_search.ip_header'));
    }

    private function asset(string $file, string $type): Response
    {
        return new Response((string) file_get_contents(__DIR__ . '/../../resources/assets/' . $file), 200, [
            'Content-Type' => $type . '; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param array<string, mixed> $body */
    private function json(array $body, int $status = 200, string $cacheControl = 'no-store'): Response
    {
        return new Response((string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status, [
            'Content-Type' => 'application/json',
            'Cache-Control' => $cacheControl,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
