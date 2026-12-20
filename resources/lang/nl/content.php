<?php

// SDK-owned texts of the default views (Dutch). Every key here must exist in every other language file.
// Texts the Hub resolves per language (banner title, buttons, policy label) are NOT here: these are only the fallbacks and the
// strings the Hub has no setting for.

return [
    'consent' => [
        'title' => 'Cookies',
        'policy' => 'Privacyverklaring',
        'customize' => 'Instellen',
        'legend' => 'Kies welke cookies je toestaat',
        'necessary' => 'Noodzakelijk',
        'always_on' => 'altijd aan',
        'reject_all' => 'Alleen noodzakelijk',
        'accept_all' => 'Alles accepteren',
        'save' => 'Keuze opslaan',
        'categories' => [
            'analytics' => 'Statistieken',
            'marketing' => 'Marketing',
            'preferences' => 'Voorkeuren',
            'functional' => 'Functioneel',
        ],
    ],
    'product_search' => [
        'label' => 'Zoek producten',
        'placeholder' => 'Zoek producten',
        'submit' => 'Zoeken',
        'allResults' => 'Alle resultaten ({count})',
        'results' => '{count} resultaten',
        'noResults' => 'Geen producten gevonden',
        'from' => 'vanaf',
        'outOfStock' => 'Niet leverbaar',
        'was' => 'Was',
    ],
];
