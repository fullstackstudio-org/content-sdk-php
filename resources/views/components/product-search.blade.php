{{-- The webshop search field (`<x-content::product-search>`): a plain GET form to the results page; the script adds the list while typing. --}}
<div {{ $attributes->class(['fsc-psearch']) }} id="{{ $id }}" data-fsc-psearch data-fsc-config="{{ json_encode($settings(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS | JSON_HEX_TAG) }}">
    <form class="fsc-psearch__form" method="get" action="{{ $action }}" role="search">
        <label class="fsc-sr-only" for="{{ $id }}-q">{{ $labels['label'] }}</label>
        <div class="fsc-psearch__combo">
            <input id="{{ $id }}-q" class="fsc-psearch__input" type="search" name="{{ $name }}" value="{{ $term }}" placeholder="{{ $placeholder ?? $labels['placeholder'] }}" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="100" enterkeyhint="search" data-fsc-q>
            <ul id="{{ $id }}-list" class="fsc-psearch__list" role="listbox" aria-label="{{ $labels['label'] }}" hidden data-fsc-list></ul>
        </div>
        <button type="submit" class="fsc-psearch__submit">{{ $labels['submit'] }}</button>
    </form>
    <p class="fsc-sr-only" role="status" aria-live="polite" data-fsc-status></p>
</div>
@once
@if ($styles)
<link rel="stylesheet" href="{{ $stylesUrl }}">
@endif
@if ($enhanced())
<script defer src="{{ $scriptUrl }}"@if ($scriptNonce) nonce="{{ $scriptNonce }}"@endif></script>
@endif
@endonce
