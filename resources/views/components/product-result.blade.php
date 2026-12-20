{{-- One product line (`<x-content::product-result>`); the search field's list is built with the same markup and classes. --}}
@if ($item !== null)
<article {{ $attributes->class(['fsc-product-result', 'is-unavailable' => ! $item['inStock']]) }}>
    <a class="fsc-product-result__link" href="{{ $item['href'] }}">
        <span class="fsc-product-result__media">@if ($item['image'] !== null)<img class="fsc-product-result__image" src="{{ $item['image'] }}" width="48" height="48" alt="" loading="lazy" decoding="async">@endif</span>
        <span class="fsc-product-result__text">
            <span class="fsc-product-result__name">{!! $nameHtml !!}</span>
            @if ($item['summary'] !== '')<span class="fsc-product-result__summary">{{ $item['summary'] }}</span>@endif
        </span>
        <span class="fsc-product-result__price">
            @if ($item['price'] !== null)<span class="fsc-product-result__main">@if ($item['from'])<span class="fsc-product-result__from">{{ $labels['from'] }}</span> @endif<span class="fsc-product-result__amount">{{ $item['price'] }}</span></span>@endif
            @if ($item['compare'] !== null || $item['discount'] !== null)<span class="fsc-product-result__deal">@if ($item['compare'] !== null)<s class="fsc-product-result__was"><span class="fsc-sr-only">{{ $labels['was'] }} </span>{{ $item['compare'] }}</s>@endif @if ($item['discount'] !== null)<span class="fsc-product-result__badge">{{ $item['discount'] }}</span>@endif</span>@endif
            @if (! $item['inStock'])<span class="fsc-product-result__stock">{{ $labels['outOfStock'] }}</span>@endif
        </span>
    </a>
</article>
@endif
