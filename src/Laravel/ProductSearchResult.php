<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Laravel;

use NumberFormatter;

/**
 * What the product search field and `<x-content::product-result>` show of one product of `GET /products/search`.
 *
 * - {@see self::trim()} is the allowlist the site's own route (`GET /_fsc/products/search`) hands to the browser: nothing the field does not
 *   draw (no variants, no stock, no ids of categories), and a link or photo URL only when it is a path on this site or an http(s) URL.
 * - {@see self::view()} is the display model of the Blade component: the same fields, plus the prices as text in the language of the page.
 */
final class ProductSearchResult
{
    /** A path on this site (`/producten/x`, not `//host`) or an http(s) URL; anything else (`javascript:`, `data:`) gives null. */
    public static function safeUrl(mixed $value): ?string
    {
        if (!is_string($value) || $value === '' || strlen($value) > 2000 || preg_match('/[\x00-\x20\x7f\\\\]/', $value) === 1) {
            return null;
        }

        if ($value[0] === '/') {
            return str_starts_with($value, '//') ? null : $value;
        }

        return preg_match('#^https?://[^/\s]+#i', $value) === 1 ? $value : null;
    }

    /**
     * @param array<string, mixed> $product one entry of `products` from the Hub
     * @return array<string, mixed>|null null when it has no name or no usable link
     */
    public static function trim(array $product): ?array
    {
        $name = is_string($product['name'] ?? null) ? trim($product['name']) : '';
        $path = self::safeUrl($product['path'] ?? null);

        if ($name === '' || $path === null) {
            return null;
        }

        $image = is_array($product['image'] ?? null) ? $product['image'] : null;
        $imageUrl = $image !== null ? self::safeUrl($image['url'] ?? null) : null;

        return [
            'id' => is_string($product['id'] ?? null) ? $product['id'] : '',
            'name' => mb_substr($name, 0, 200),
            'summary' => mb_substr(is_string($product['summary'] ?? null) ? trim($product['summary']) : '', 0, 300),
            'path' => $path,
            'image' => $imageUrl === null ? null : [
                'url' => $imageUrl,
                'width' => self::int($image['width'] ?? null),
                'height' => self::int($image['height'] ?? null),
            ],
            'currency' => is_string($product['currency'] ?? null) && preg_match('/^[A-Z]{3}$/D', $product['currency']) === 1 ? $product['currency'] : 'EUR',
            'priceFromCents' => self::int($product['priceFromCents'] ?? null),
            'priceToCents' => self::int($product['priceToCents'] ?? null),
            'compareAtPriceCents' => self::int($product['compareAtPriceCents'] ?? null),
            'discountPercent' => self::int($product['discountPercent'] ?? null),
            'inStock' => ($product['inStock'] ?? true) !== false,
        ];
    }

    /**
     * Display model of one (trimmed or full) product.
     *
     * @param array<string, mixed> $product
     * @return array{name: string, summary: string, href: string, image: string|null, price: string|null, from: bool, compare: string|null, discount: string|null, inStock: bool}|null
     */
    public static function view(array $product, string $locale = 'nl'): ?array
    {
        $item = self::trim($product);

        if ($item === null) {
            return null;
        }

        $from = $item['priceFromCents'];
        $to = $item['priceToCents'];
        $compare = $item['compareAtPriceCents'];
        $percent = $item['discountPercent'];

        return [
            'name' => $item['name'],
            'summary' => $item['summary'],
            'href' => $item['path'],
            'image' => $item['image']['url'] ?? null,
            'price' => $from === null ? null : self::money($from, $item['currency'], $locale),
            'from' => $from !== null && $to !== null && $to !== $from,
            'compare' => $compare !== null && $from !== null && $compare > $from ? self::money($compare, $item['currency'], $locale) : null,
            'discount' => $percent !== null && $percent >= 1 && $percent <= 100 ? '-' . $percent . '%' : null,
            'inStock' => $item['inStock'],
        ];
    }

    /** An amount in cents as text for the language, `€ 449,00` (nl) or `€449.00` (en). */
    public static function money(int $cents, string $currency, string $locale = 'nl'): string
    {
        $tag = strtolower(substr($locale, 0, 2)) === 'nl' ? 'nl-NL' : (str_contains($locale, '-') ? str_replace('_', '-', $locale) : 'en-GB');

        if (class_exists(NumberFormatter::class)) {
            $text = (new NumberFormatter($tag, NumberFormatter::CURRENCY))->formatCurrency($cents / 100, $currency);

            if (is_string($text) && $text !== '') {
                return str_replace("\u{a0}", ' ', $text);
            }
        }

        $symbol = ['EUR' => '€', 'USD' => '$', 'GBP' => '£'][$currency] ?? $currency . ' ';
        $nl = str_starts_with($tag, 'nl');

        return $symbol . ($nl ? ' ' : '') . number_format($cents / 100, 2, $nl ? ',' : '.', $nl ? '.' : ',');
    }

    private static function int(mixed $value): ?int
    {
        return is_int($value) || (is_float($value) && floor($value) === $value) ? (int) $value : null;
    }
}
