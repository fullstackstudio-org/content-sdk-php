<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Laravel\View\Components;

use FullStackStudio\Content\ContentClient;
use FullStackStudio\Content\Laravel\FormLocale;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\View\Component;
use Throwable;

/**
 * `<x-content::product-search action="/zoeken" />`: the search field of a webshop. A real `<form method="get">` to your results page
 * (`action`, default `/zoeken`; the term travels as `?q=`, the field name is `name`), so it works without JavaScript and keeps working when the Hub does not
 * offer product search. With JavaScript a list drops down while the visitor types: the matching categories (a link to the results page filtered on
 * that category: `?q=...&category=slug`), the products with photo, name, one line of description and price, and "All results (n)" at the bottom.
 * Filters do not belong in this field; build them on the results page (see AGENTS.md, "Product search").
 *
 * The browser asks this site's own route (`content.product_search.*`, on by default, `GET /_fsc/products/search`), never the Hub. When the project has no
 * `products` and `search` modules, or the Hub does not know product search yet, the script stays quiet and the form is just a form.
 *
 * `:styles="false"` leaves out the stylesheet (`/_fsc/products/field.css`) when you style `.fsc-psearch*` and `.fsc-product-result*` yourself; the colours,
 * radius and sizes are CSS variables (`--fsc-psearch-*`). `value` is the term to show; default: the `name` query parameter of this request.
 */
final class ProductSearch extends Component
{
    /** @var array<string, string> */
    public array $labels;

    public string $searchUrl;

    public string $scriptUrl;

    public string $stylesUrl;

    public string $id;

    public string $term;

    public string $uiLocale;

    public ?string $scriptNonce;

    /**
     * @param string $action the results page
     * @param string $name the query parameter of the term (and the field name)
     * @param string|null $value the term to prefill (default: the request's `name` parameter)
     * @param string|null $locale language of the texts and prices (default: the content language, the page, then the app)
     * @param array<string, string> $labels overrides for individual texts
     * @param string $categoryParam the results page's parameter for a category filter (a category row links to `?q=...&category=slug`)
     * @param int $limit products in the list, 1 to 8
     */
    public function __construct(
        public readonly string $action = '/zoeken',
        public readonly string $name = 'q',
        ?string $value = null,
        public readonly bool $styles = true,
        ?string $locale = null,
        array $labels = [],
        public readonly string $categoryParam = 'category',
        public readonly int $limit = 6,
        public readonly ?string $placeholder = null,
        ?string $id = null,
        ?string $nonce = null,
    ) {
        $this->uiLocale = $locale ?? FormLocale::resolve();
        $this->labels = self::labelsFor($this->uiLocale, $labels);
        $this->id = $id !== null && preg_match('/^[A-Za-z][A-Za-z0-9_\-]{0,63}$/D', $id) === 1 ? $id : 'fsc-psearch-' . substr(md5($action . '|' . $name), 0, 8);

        $current = $value;

        if ($current === null) {
            try {
                $query = request()->query($name);
                $current = is_string($query) ? $query : '';
            } catch (Throwable) {
                $current = '';
            }
        }

        $this->term = mb_substr(trim($current), 0, 100);

        $base = '/' . trim((string) config('content.product_search.path', '_fsc/products'), '/');
        $this->searchUrl = Route::has('content.products.search') ? route('content.products.search', [], false) : $base . '/search';
        $this->scriptUrl = Route::has('content.products.script') ? route('content.products.script', [], false) : $base . '/field.js';
        $this->stylesUrl = Route::has('content.products.styles') ? route('content.products.styles', [], false) : $base . '/field.css';
        $this->scriptNonce = $nonce ?? self::viteNonce();
    }

    public function render(): View
    {
        return view('content::components.product-search');
    }

    /**
     * Without the product search routes (`content.product_search.enabled` off) the script is not loaded and the form is a plain form.
     */
    public function enhanced(): bool
    {
        return Route::has('content.products.search');
    }

    /**
     * The JSON the script reads.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return [
            'searchUrl' => $this->searchUrl,
            'name' => $this->name,
            'categoryParam' => $this->categoryParam,
            'limit' => max(1, min(8, $this->limit)),
            'locale' => $this->uiLocale,
            'hubLocale' => self::hubLocale(),
            'labels' => $this->labels,
        ];
    }

    /**
     * The texts of the field and the list in the language `$locale` (the SDK's language files), with `$overrides` on top.
     *
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    public static function labelsFor(string $locale, array $overrides = []): array
    {
        $keys = ['label', 'placeholder', 'submit', 'allResults', 'results', 'noResults', 'from', 'outOfStock', 'was'];
        $labels = [];

        foreach ($keys as $key) {
            $text = trans('content::content.product_search.' . $key, [], $locale);
            $labels[$key] = is_string($text) ? $text : $key;
        }

        foreach ($overrides as $key => $text) {
            if (isset($labels[$key]) && is_string($text)) {
                $labels[$key] = $text;
            }
        }

        return $labels;
    }

    /** The content language that narrows the search to products in that language, when the site is multilingual and set one. */
    private static function hubLocale(): ?string
    {
        try {
            return app(ContentClient::class)->locale();
        } catch (Throwable) {
            return null;
        }
    }

    private static function viteNonce(): ?string
    {
        try {
            $nonce = class_exists(Vite::class) ? Vite::cspNonce() : null;
        } catch (Throwable) {
            $nonce = null;
        }

        return is_string($nonce) && $nonce !== '' ? $nonce : null;
    }
}
