<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Laravel\View\Components;

use FullStackStudio\Content\Laravel\FormLocale;
use FullStackStudio\Content\Laravel\ProductSearchResult;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * `<x-content::product-result :product="$product" />`: one product of `$content->products->search(...)['products']` as a line (photo, name with an
 * optional highlighted term, one line of description, price with "from", compare-at price, discount percentage, "Out of stock"), the same markup the
 * search field's list is built with, so a results page looks like the list. It is a link to the product (`path`) and a plain `<article>`: put it in your own
 * `<ul>`/grid. Without a usable name or link it renders nothing.
 *
 * Styles: `.fsc-product-result*` in `/_fsc/products/field.css` (loaded by `<x-content::product-search>`; otherwise add
 * `<link rel="stylesheet" href="{{ route('content.products.styles') }}">` once). Override with `--fsc-product-result-*` variables.
 * `highlight` is the search term to emphasise in the name (plain text, no HTML is ever printed from it).
 */
final class ProductResult extends Component
{
    /** @var array<string, mixed>|null */
    public ?array $item;

    /** @var array<string, string> */
    public array $labels;

    /** The name with the matching parts in `<mark>`; everything is escaped here, so the view may print it as is. */
    public string $nameHtml = '';

    /**
     * @param array<string, mixed> $product one entry of `products` from the Hub
     * @param array<string, string> $labels overrides for the texts `from`, `outOfStock` and `was`
     */
    public function __construct(
        array $product,
        ?string $locale = null,
        public readonly ?string $highlight = null,
        array $labels = [],
    ) {
        $locale ??= FormLocale::resolve();
        $this->item = ProductSearchResult::view($product, $locale);
        $this->labels = ProductSearch::labelsFor($locale, $labels);

        if ($this->item !== null) {
            foreach (self::split($this->item['name'], $highlight ?? '') as $part) {
                $this->nameHtml .= $part['mark'] ? '<mark>' . e($part['text']) . '</mark>' : e($part['text']);
            }
        }
    }

    public function render(): View
    {
        return view('content::components.product-result');
    }

    /**
     * The name in pieces, the parts that match a word of `$term` flagged. Case-insensitive, no accent folding; a one-letter term only marks the
     * start of a word.
     *
     * @return list<array{text: string, mark: bool}>
     */
    public static function split(string $name, string $term): array
    {
        $words = array_values(array_filter(array_unique(preg_split('/\s+/u', mb_strtolower(trim($term))) ?: []), static fn (string $word): bool => $word !== ''));
        $lower = mb_strtolower($name);

        if ($words === [] || mb_strlen($lower) !== mb_strlen($name)) {
            return [['text' => $name, 'mark' => false]];
        }

        $marked = array_fill(0, mb_strlen($name), false);

        foreach ($words as $word) {
            $length = mb_strlen($word);
            $offset = 0;

            while (($at = mb_strpos($lower, $word, $offset)) !== false) {
                $offset = $at + 1;

                if ($length === 1 && $at > 0 && preg_match('/[\p{L}\p{N}]/u', mb_substr($lower, $at - 1, 1)) === 1) {
                    continue;
                }

                for ($i = $at; $i < $at + $length; $i++) {
                    $marked[$i] = true;
                }
            }
        }

        $parts = [];

        foreach ($marked as $i => $flag) {
            $char = mb_substr($name, $i, 1);
            $last = array_key_last($parts);

            if ($last !== null && $parts[$last]['mark'] === $flag) {
                $parts[$last]['text'] .= $char;
            } else {
                $parts[] = ['text' => $char, 'mark' => $flag];
            }
        }

        return $parts;
    }
}
