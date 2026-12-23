# AGENTS.md: fullstackstudio/content (PHP SDK)

Guide for AI coding agents that build or change a Laravel site on **FullStack Hub** (the CMS at `https://hub.fullstackstudio.nl`, API `/api/v1`;
older names: Fullstack Content, "Content"). Assume this file and the installed package are all you have: everything a site needs is in here, from an
empty Laravel app to a site that is ready to go live. Everything below matches the code of this version; if the code and this file disagree, the code
wins. Full API reference of the package: `README.md` next to this file.

Contents:

1. **Bouwvolgorde voor een nieuwe site**: the order in which to build a fresh site.
2. **Altijd verplicht**: what every site still does itself (install, env, layout, design, legal texts, no test mail, CSP, hosting).
3. **Ingebouwd: niets doen, niet breken**: what the package does by itself (pages, sitemap, robots, health, redirects, https, errors, banner, webhook) and how to override each.
4. **Overschrijven**: the four levels, cheapest first.
5. **Bestaande site omzetten**: bump first, then opt in per feature.
6. **Handmatig (oude opzet)**: the hand-built snippets of sites from before 0.30. A new site never needs this section.
7. **Als de module X aanstaat**: what to add per Hub module.
8. **Controleer je site**: `php artisan fsc:doctor`, curl checks and the mistakes that already broke live sites.
9. Reference: install, environment, client basics and the detailed recipes per feature (from "What it is" on).

## Bouwvolgorde voor een nieuwe site

Since 0.30 a fresh site is: install, env, layout and design, the few pages that are the site's own design, modules, doctor. Routes, controllers, views, SEO
head, sitemap, robots, redirects, health, error pages, cookie banner and the webhook come from the package, so there is nothing to forget. Build in this
order; each step points at an item in "Altijd verplicht" (A1 to A16) or a module section.

1. A fresh Laravel 13 app (PHP >= 8.2; FullStack Studio images use 8.5), Blade + Vite. No database unless the site really needs one.
2. `composer require fullstackstudio/content`, then `php artisan content:install` (A1; `--docker` adds the image files for the FSS platform). It writes the
   layout, the theme variables block, the env keys, a sparse `config/content.php` and the pointer in this file's host `AGENTS.md`, and ends with `fsc:doctor`.
3. The environment (A2) in `.env` locally and in the runtime env of the host: token, webhook secret, `APP_KEY`, `APP_URL` (https).
4. The layout and the design: make the header and footer of `resources/views/layouts/app.blade.php` (keep `<x-content::head />`, `@yield('content')` and
   `<x-content::scripts />`, A5), set the theme variables and the container class `content.auto.wrap` (Ontwerp).
5. The pages that are the site's own design (home, landing pages, contact): a route, a view and `Content::seo([...])` for its meta, forms through
   `<x-content::form>` (A9). Every other page, article, category, event and legal text is a Hub resource and needs **no code**: do not build a controller,
   route or view for it.
6. The legal texts in the Hub's legal module and the privacy sentences (A11), a footer link to the privacy statement and "Cookie-instellingen".
7. Ask which modules are on (`php artisan fsc:doctor --online` lists them, or `$content->getProject()['modules']`) and build the section
   "Als de module X aanstaat" for each.
8. If the site has a Content-Security-Policy: merge the SDK sources (A13).
9. Run `php artisan fsc:doctor` until it shows no `FOUT` and no `LET OP`, build the test page of A18, then the checks in "Controleer je site".

Every snippet you need is in this file. FullStack Studio staff also have the working reference `examples/laravel` in the (private) Hub repository
`fullstackstudio-org/fullstack-content`, branch `laravel`: a layout, a theme block, one designed page with its own meta and the member example, nothing
else, and it passes `fsc:doctor` with 0 `FOUT`.

## Altijd verplicht

Every site on this package has all of these. Format per item: **what**, then where (file and snippet), then how to verify. What the package does by
itself is not in this list: see "Ingebouwd".

Automatic, nothing to do: the SDK adds `Link: <Hub origin>; rel=preconnect` and `X-FSC-SDK: <version>` to successful HTML pages (see A14).

### A1. Package and agent pointer

```json
// composer.json
"repositories": [{ "type": "vcs", "url": "https://github.com/fullstackstudio-org/content-sdk-php" }],
"require": { "fullstackstudio/content": "^0.32" }
```

```bash
composer require fullstackstudio/content
php artisan content:install            # layout, theme variables, env keys, config/content.php, the AGENTS.md pointer; ends with fsc:doctor --skip-env
php artisan content:install --docker   # also Dockerfile, docker/*, .dockerignore and .github/workflows/build01-image.yml (FSS platform)
```

The repository is public (no token or SSH key). The service provider and the `Content` facade are auto-discovered. `content:install` is idempotent and never
overwrites a file without `--force`; it prints one line per file (`gemaakt`, `bestaat al`, `aangevuld`, `vervangen`, `verwijderd`):

| It writes | Rule |
|---|---|
| `resources/views/layouts/app.blade.php` | only when missing: `<x-content::head />`, `@yield('content')`, `<x-content::scripts />`, a header and footer in `.fsc-wrap` |
| `resources/css/app.css` | appends a marked block with the `--fsc-*` theme variables (all commented, the defaults apply) when the marker is absent |
| `.env.example` | appends the missing `FSC_*`, `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync` and `LOG_CHANNEL=stderr` keys in a marked block |
| `config/content.php` | only when missing: a sparse file with the `auto` block (layout, section, wrap, legal paths, handlers) |
| `AGENTS.md` | the pointer block (`php artisan fsc:agents`, and `@AGENTS.md` into an existing `CLAUDE.md`) |
| skeleton leftovers | removes `public/robots.txt`, the `welcome` route and view **only when byte-identical to the skeleton**; otherwise a warning |

It never touches `.env`, `bootstrap/app.php` or `routes/web.php` beyond that welcome route. Publishing the config is **not** needed: every switch has an env var.
Publish `config/content.php` (`php artisan vendor:publish --tag=content-config`) only for settings without one (`blocks`, `devmode.scripts`, `devmode.aliases`,
`forms.labels`, middleware lists). Verify: `php artisan list fsc` shows `fsc:agents` and `fsc:doctor`; `php artisan list content` shows `content:install`.

### A2. Environment (runtime only, never in the repository)

| Variable | Value | Note |
|---|---|---|
| `FSC_SERVER_TOKEN` | `fsc_srv_...` | Required. Server token of the Hub project. |
| `FSC_API_URL` | `https://hub.fullstackstudio.nl` | The default; keep it, also on the FSS cluster (media URLs are built from it). `https://content.fullstackstudio.nl` is the old address of the same Hub and keeps working. |
| `FSC_WEBHOOK_SECRET` | `fsc_whsec_...` | Shown once when the webhook is created in the Hub. Setting it registers `POST /content/webhook` by itself (A8); `FSC_WEBHOOK_ENABLED=false` switches the route off again. |
| `APP_KEY` | `base64:...` | One per site: `php artisan key:generate --show`. |
| `APP_ENV` / `APP_DEBUG` / `APP_URL` | `production` / `false` / `https://<live host>` | `APP_URL` must be https (A4). |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `file` / `file` / `sync` | Never `SESSION_DRIVER=cookie` (A4). |
| `LOG_CHANNEL` | `stderr` | Container logs. |
| `FSC_IP_HEADER` | `cf-connecting-ip` | The default. Only a header your proxy overwrites; empty = Laravel's `$request->ip()`. Read only when the request comes from a trusted proxy (`TrustProxies`; the `platform` feature trusts `*`); otherwise the real client IP is used. |

Optional: `FSC_UPLOAD_MAX_MB` (forms with file fields, only read by the FSS Docker image), the `FSC_AUTO_*` switches (see "Ingebouwd"), the
`FSC_INTELLIGENCE_*` switches (module `intelligence`), `FSC_CACHE_STORE=redis` with several replicas. The full list is under "Environment" below.

- Secrets (`FSC_SERVER_TOKEN`, `FSC_WEBHOOK_SECRET`, `APP_KEY`) live only in the runtime env: never in the repo, a committed `.env`, the Docker
  image, a build arg, a view, JavaScript or a response. `.env` is in `.gitignore`. At FullStack Studio they go into the secrets vault first.
- The FSS image runs `php artisan config:cache` when the container STARTS (the env only exists at runtime). So: call `env()` only inside `config/*.php`,
  read `config(...)` everywhere else, and put no closures in config files.
- Missing a scope? Change the rights of the existing token in the Hub (see "Environment"), do not mint a new one.

Verify: `php artisan fsc:doctor` (lines `FSC_SERVER_TOKEN`, `FSC_WEBHOOK_SECRET`, `APP_KEY`, `FSC_API_URL`); `git ls-files | grep -x .env` prints nothing.

### A5. Layout: two components

`resources/views/layouts/app.blade.php` (written by `content:install`); every public page extends it, and the default views of the package extend it too
(`content.auto.layout`, the section `content.auto.section`, default `content`). Two components, both read what is being rendered from the request, so the
layout passes nothing:

```blade
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-content::head />
    @vite(['resources/css/app.css'])
</head>
<body>
    <header class="site-header">...</header>
    <main>@yield('content')</main>
    <footer class="site-footer">... <a href="/privacyverklaring">Privacyverklaring</a> <a href="#" data-fsc-consent-open>Cookie-instellingen</a></footer>
    <x-content::scripts />
</body>
</html>
```

| Component | Prints, in this order (each part once per request) | With its module off |
|---|---|---|
| `<x-content::head />` in `<head>` | meta (title with the project template, description, canonical, robots `noindex` while the project's `robotsIndex` is off, Open Graph, Twitter); hreflang from the resource's published `translations` (events: from `availableLocales`; multilingual sites only); JSON-LD (`Article` for articles, `Event` for events); the site standards (`@layer fsc-rich;`, verification, favicon, apple-touch-icon, theme-color, LocalBusiness JSON-LD, the owner's consent-gated head code, dev panel tags with the devmode cookie); the browser error reporter | the resource's own fields; only the layer line |
| `<x-content::scripts />` before `</body>` | the cookie banner (texts from the Hub, hidden in the portal preview); the owner's consent-gated body code and click events (`tel:`, `mailto:`, WhatsApp); analytics (Umami and/or the native tracker, with the HTTP status of the request, so a 404 is counted) | nothing |

Per page, the head has switches for the parts a site prints itself: `:json-ld="false"` (or `Content::seo(['jsonLd' => false])`) prints no `Article`/`Event` JSON-LD; `Content::seo(['noindex' => 'noindex, follow'])` sets the robots value (`true` = `noindex, nofollow`); `Content::seo(['ogType' => 'product'])` sets `og:type`. Tags the layout printed before `<x-content::head />` (a handwritten `<title>`, `robots`, `og:*`, canonical) are not printed a second time. Every 4xx/5xx status is an error page: no canonical, noindex. Article JSON-LD carries `description`, `inLanguage` and a `publisher` (the project's site name and origin).


- **What head prints for a page.** For a page, article or event of the package the head knows the resource. A designed page of the site asks for meta
  itself, highest first: props on the component (`<x-content::head :meta="['title' => ..., 'description' => ..., 'image' => ..., 'noindex' => true]" path="/contact" />`,
  or `:page` / `:article`), then `Content::seo([...])` in a controller or view (`FullStackStudio\Content\Laravel\Facades\Content`), then the resource's own
  fields, then the project's SEO defaults. Without any of these the head prints only the site standards.
- The canonical comes from `path`, else the resolved path, else `request()->getPathInfo()`; never from the request URL. Never use `request()->fullUrl()` or
  `url()->full()` for canonical, `og:url` or share links: the query can hold `?fscn=` (newsletter click token) and utm values.
- Both components take `nonce` (default `Vite::cspNonce()`) and put it on every `<script>`/`<style>` they print.
- Both survive a Hub outage: the last good answer or nothing, one warning in the log and a short pause (15 s) before the next try. Neither throws.
- Head holds what must be known before render (meta, links, structured data, the error reporter), scripts holds what must not block render.
- A layout from before 0.30 with the five components (`meta`, `head`, `errors`, `body-end`, `analytics`) keeps working unchanged, and a half-migrated layout never
  prints a title or a tracker twice. The five are described under "Handmatig (oude opzet)".

Verify: `fsc:doctor` line `Layout ... heeft head en scripts`; `curl -s https://<site>/ | grep -c 'rel="canonical"'` is 1.

### Ontwerp: thema-variabelen en `wrap`

The site's design is its layout (header, footer, fonts, colours) plus about ten theme variables. The default block views and the default site views of the
package are styled out of the box (one inline `<style>` with the CSP nonce, no CSS file to load, all rules in `:where()` so your own CSS always wins), and
follow the variables. `content:install` writes the variable block into `resources/css/app.css`; uncomment and set what differs.

- Set `content.auto.wrap` (env `FSC_AUTO_WRAP`) once to the class list of the site's content container (`'wrap'`, `'mx-auto max-w-5xl px-4'`, whatever the header
  and footer use). Every default view and every block rendered by a default view sits in `<div class="{wrap}">`; without it they sit in `.fsc-wrap`
  (`max-width: var(--fsc-content-width)`, 72rem, `padding-inline: var(--fsc-content-pad)`), which only fits by accident. `fsc:doctor` warns (`LET OP`) when
  `wrap` is empty and the layout does not use `fsc-wrap`. In a template of your own: `<x-content::page-blocks :blocks="$page['blocks'] ?? []" :media="$page['media'] ?? null" wrap="wrap" />`.
- Every list where an owner or visitor orders things (a gallery, a list of items, steps) is ordered by drag and drop, never by up/down buttons or number
  fields. That is a design rule for every ordering UI the site builds.

```css
:root {
    --fsc-font: inherit;                /* body font of the blocks */
    --fsc-heading-font: "Fraunces", serif;
    --fsc-text: #1f2937;
    --fsc-muted: #6b7280;               /* captions, dates, meta lines */
    --fsc-accent: #c2410c;              /* links in cards, event dates, focus rings */
    --fsc-accent-contrast: #fff;
    --fsc-surface: #fafaf9;             /* background of cards and boxes */
    --fsc-border: #e7e5e4;
    --fsc-radius: 0.75rem;
    --fsc-gap: 1.25rem;
    --fsc-content-width: 72rem;         /* only for the fallback container, not with wrap */
    --fsc-content-pad: 1rem;
    --fsc-button-bg: var(--fsc-accent);
    --fsc-button-text: var(--fsc-accent-contrast);
    --fsc-button-radius: 999px;
    --fsc-embed-ratio: 16 / 9;          /* the video block */
    --fsc-h2-size: 1.75rem;             /* block headings; --fsc-h3-size (1.3rem) for headings inside rich text */
    --fsc-line-height: 1.6;             /* rich text inside columns, events and legal documents */
    --fsc-form-width: 40rem;            /* the form block does not run across the whole content width */
}
```

Layouts and tones (page builder v2): a block can carry `layout` and `tone`; the default views print `fsc-block--layout-<key>` and `fsc-block--tone-<key>`
on the block root and style them. Four more variables: `--fsc-tone-soft-bg` (tinted panel, default 8% of the accent), `--fsc-tone-pad` (padding of a toned box),
`--fsc-narrow-width` (42rem, richText `narrow`), `--fsc-small-width` (32rem, image `small`). A site view for a block type gets `$layout`, `$tone` and `$look`
(class string for the root) but only a layout it declares in `content.block_layouts.<type>`; without the declaration the editor does not offer layouts for it.
`examples/laravel` has a `/layouts-test` page (local only) with every type in every layout: check it at 390 and 1280 px. How a site view opts in: A19.

Layering: the inline block CSS is unlayered. It beats rules a Tailwind site writes inside `@layer` (preflight, `@layer components`, utility classes on the
site's own views) and loses to unlayered ones. So a site rule that must override a block rule goes in plain CSS (not in an `@layer`), or sets the variable.
The site's `@theme` tokens are usable in the variables (`--fsc-accent: var(--color-plum-600)`). Set `--fsc-text` and `--fsc-muted` to colours that read
on the background the blocks sit on (a light panel on a dark page is the usual trap: the inherited text colour can be light).

Order of work: (1) variables, (2) your own rules on the `fsc-*` classes (`.fsc-block--cta`, `.fsc-eventcard`, ...; any plain rule beats the zero
specificity base), (3) your own Blade view for a block type or a page type, only when the markup itself must differ (see "Overschrijven"). The full list
of classes is in `resources/assets/content.css` of the package.


### A9. Forms through the Hub

The form route is on by default (`FSC_FORMS_ENABLED=false` switches it off); put `<x-content::form form-key="contact" />` where the form goes. The package route validates, submits server-side with
the visitor IP, keeps the honeypot and Turnstile, sends the attribution (utm, click ids) and the consented browser id along, and redirects back with
errors or the success message. **The site sends no mail and has no SMTP**: the Hub mails the owner and confirms to the visitor. Custom form UI:
"Forms" in the recipes below.

- 🚨 Never send a test submission that reaches the customer. Point the form's notify recipients in the Hub to an address of your own (FullStack
  Studio: `info@fullstackstudio.nl`) and check that before a single test; a confirmation to the visitor goes to the address you type.
- File fields need nothing extra (the component makes the form multipart); raise the upload limit of the image (`FSC_UPLOAD_MAX_MB`) when needed.

Verify: `fsc:doctor` line `Formulierroute`; the form page shows the fields; submitting it empty shows Dutch field errors and no 502.


### A11. Legal texts and the privacy statement

Every site has a privacy statement (and, when it sells or books, terms, and a cookie statement when the project has one), linked from the footer and set as `policyUrl`
of the banner. **These texts exist only as documents of the Hub's legal module** (`privacy_statement`, `terms`, `cookie_statement`, ...: created, versioned and put in
force in the Hub). Never hard-code them: not in a view, not as a copy of the text in the repo, not in a config or markdown file, not as an invented page.

The package serves them: `/privacyverklaring`, `/algemene-voorwaarden` and `/cookieverklaring` (`content.auto.legal_paths`, path => kind; rename or add a path there)
show the version in force in the site layout, with `<x-content::article-body>`. A path without a document in force falls through to an ordinary Hub page with the same
path (the way out for a site whose text still is a page). Link to the paths from the footer. A design of its own: publish `content-site-legal` ("Overschrijven"); a controller of your own: "Handmatig (oude opzet)". At checkout or
registration record acceptance with `$content->legal->accept([...])` (module section `legal`).

The statement must name what this package does on the site. Give the owner these sentences (Dutch sites; translate for others) for every
feature that is on:

| When | Sentence |
|---|---|
| Always (forms) | "Wat je via een formulier stuurt, slaan we op in ons websitebeheer (FullStack Hub) en sturen we per e-mail naar ons door. We bewaren daarbij ook via welke campagne of link je op de site kwam, zonder cookies." |
| Module `analytics`, engine Umami | "We meten bezoeken met Umami, een privacyvriendelijke statistiekdienst zonder cookies; IP-adressen worden niet opgeslagen. Alleen als je cookies accepteert, analyseren we ook anoniem klikken en navigatie (heatmaps en sessie-opnames, waarbij alles wat je typt verborgen blijft)." |
| Module `analytics`, engine native | "[Bedrijfsnaam] meet het gebruik van deze website met FullStack Hub Analytics, een dienst van FullStack Studio die zonder cookies werkt en niets op uw apparaat opslaat of uitleest. Zonder uw toestemming wordt per dag een tijdelijk kenmerk berekend uit uw IP-adres, uw browserkenmerken en een geheime dagwaarde die daarna wordt vernietigd; uw IP-adres wordt niet bewaard en alleen gebruikt om land, regio en plaats te bepalen. Een bezoek eindigt na 30 minuten zonder activiteit. Herkenning over meerdere dagen gebeurt alleen als u analytische cookies accepteert (cookie fsa_pid, 13 maanden); die toestemming kunt u altijd intrekken. Met die toestemming analyseren wij ook klikken (heatmaps) en bij formulieren welk veld u als laatste aanraakte, nooit wat u typt. Signaleert uw browser Global Privacy Control, dan bewaren wij nooit een kenmerk. Gegevens worden in de EU bewaard, als ruwe gegevens maximaal [13/25/37] maanden. FullStack Studio verwerkt deze gegevens als verwerker voor [Bedrijfsnaam]." (engine `both`: both sentences; replace `[13/25/37]` by the project's `retentionMonths`, see "Template notes" below) |
| Module `analytics`, engine native, with forms | "Bij formulieren meten we of je het formulier start en verstuurt en hoe lang dat duurt, zonder wat je invult. Heb je toestemming gegeven voor statistieken, dan zien we ook bij welk veld je afhaakt (alleen de naam van het veld, nooit wat je typt)." |
| Module `errors` | "Technische fouten op deze site melden we aan onze foutmonitoring, zonder persoonsgegevens." |
| Intelligence recognition (members or chat) | "Log je in, dan herkennen we je bij latere bezoeken (cookie fsi_rec, 6 maanden) om relevante inhoud te tonen. Dat doen we alleen als je toestemming hebt gegeven voor statistieken." |
| Personalisation or recommendations | "Heb je toestemming gegeven voor statistieken, dan kunnen de inhoud en producten die je ziet afhangen van de pagina's die je eerder bekeek." |
| Newsletter click links | "Klik je op een link in onze nieuwsbrief, dan registreren we welke link in welke verzending is aangeklikt, om te zien welke onderwerpen aanslaan. Heb je op deze site toestemming gegeven voor statistieken, dan koppelen we je bezoek ook aan je inschrijving voor de nieuwsbrief, zodat we je relevantere inhoud kunnen tonen." |
| Account data via the chat (own portal) | "Ben je ingelogd, dan kan de chat op jouw vraag gegevens uit je eigen account opzoeken (zoals facturen of tickets) om je vraag te beantwoorden. De chat bewaart die gegevens niet." |
| `FSC_PID_COOKIE_DOMAIN` set | name the shared cookie `fsa_pid` and the sibling host that reads it |

Template notes for the native engine (plan `analytics-complete.md` F2). What the sentence says is what the collector does, so do not soften or extend it:

- **Without consent** (no cookie, nothing read from or stored on the device): visits are counted with a hash of IP + user agent + project + a salt that
  changes every day (Europe/Amsterdam day) and is never stored after that day; a session ends after 30 minutes without activity; there is no recognition
  across days. The IP address is never stored; it is only used for the hash, for the rough location (country, region, city) and for rate limiting, and then
  discarded. A city only shows in totals from 2 visits. Bots are excluded. Global Privacy Control (`Sec-GPC`) is respected: such a visitor is always counted as
  without consent, and the SDK never sets `fsa_pid`.
- **With consent** (category `analytics`): the cookie `fsa_pid` (13 months) for returning visitors and paths across days, heatmaps and form field analysis
  (only which field was touched last, never what was typed). With the module Intelligence, add the Intelligence sentences below.
- **Retention**: replace `[13/25/37]` by `GET /api/v1/analytics` -> `analytics.retentionMonths` (13 when absent).
- The portal page "Wat meten we" (Analytics, `/analytics/privacy`) shows the same text with a copy button for the customer.

Verify: `curl -s https://<site>/privacyverklaring` answers 200 with the sentences above; the footer and the banner link to it.


### A13. Content-Security-Policy (only when the site sends one)

A site without a CSP needs nothing here. With one, use a nonce-based `script-src`/`style-src` and merge the SDK sources:

```php
// app/Http/Middleware/ContentSecurityPolicy.php, appended to the web group
Vite::useCspNonce();                                      // before rendering: the components take this nonce
$response = $next($request);
$nonce = Vite::cspNonce();
$csp = "default-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self' 'nonce-{$nonce}'; "
    . "img-src 'self' data: https://hub.fullstackstudio.nl https://content.fullstackstudio.nl; connect-src 'self'; worker-src 'self' blob: data:; "
    . "form-action 'self'; frame-ancestors 'self'";
$response->headers->set('Content-Security-Policy', Content::analyticsCspMerge(Content::siteCspMerge($csp)));
```

- `form-action` also applies to the redirect after a POST: `'self'` only works with A4 (https). A payment form redirects to the checkout of
  the payment provider: add that host (look at one `payment.checkoutUrl`).
- The chat widget (module `chatbot`) needs `https://hub.fullstackstudio.nl` and `https://content.fullstackstudio.nl` in `script-src` and `connect-src`.
- First-party analytics, error reporting, the address field and the dev panel need nothing beyond `'self'`.
- The portal preview (A17) needs nothing either: its script is same-origin (and carries the Vite nonce when one is set), and on the preview
  response only the SDK replaces `frame-ancestors` with the portal origin. Keep `frame-ancestors 'self'` (or none) for every other page. Never
  set `X-Frame-Options` or `frame-ancestors` in nginx or Apache: PHP cannot change those, and the preview can then not be framed.
- Page builder blocks (0.28): the module blocks need nothing (their only inline script, the FAQ JSON-LD, carries the nonce). An isolated
  `html` block ("HTML-code", the default) is an iframe on the site's own route `/_fsc/h/{pageId}/{block}`: the page needs only
  `frame-src 'self'` (`siteCspMerge()` adds it when such a block is on the page, also over `frame-src 'none'`), never the hosts of the
  customer's code. That frame document carries its OWN policy (permissive sources for that block only, `sandbox allow-scripts allow-popups
  allow-forms allow-popups-to-escape-sandbox`, `frame-ancestors 'self'`), so keep your CSP middleware in the `web` group: a global one (or
  nginx/Apache) would replace it on `/_fsc/h`. An inline block (`isolate: false`, staff only) runs in the page: its hosts are added by
  `siteCspMerge()` for that page, and its scripts get the page nonce. In the portal preview isolated blocks are `srcdoc` frames that inherit
  the preview response's policy (with its nonce); nothing to configure. `fsc:doctor` warns for a CSP outside PHP, without `siteCspMerge()`,
  or in the global middleware.

`siteCspMerge()` takes an array (returns an array) or a CSP string (returns a string). A missing directive starts from `default-src`; without
`default-src` it stays out (adding it would forbid the rest). An existing `script-src-elem`/`style-src-elem` gets the sources too. Hosts that a script
loads later by itself are not in the snippet: add those by hand. For Google Analytics 4 / Google Tag Manager that is `connect-src` (and `img-src`):
`https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com`.

Verify: the browser console shows no CSP errors on a page, after accepting cookies and after submitting a form.


### A16. Hosting checklist (FSS platform)

One container with nginx + PHP-FPM on port 3000, `HEALTHCHECK` on `/api/health`, `config:cache route:cache view:cache` at start, no secrets or `.env`
in the image: `php artisan content:install --docker` writes `Dockerfile`, `docker/*`, `.dockerignore` and `.github/workflows/build01-image.yml` (copies of `examples/laravel`).
Details: "Deploying on the FSS platform" in `README.md`.

## Ingebouwd: niets doen, niet breken

From 0.30 the package does the items below itself, as soon as it is installed (`FSC_AUTO=true`, the default). Do not build them, do not copy them from an
older site and do not wrap them. A route or view of the site itself always wins over the package's (see "Overschrijven"), and that is the one way to replace
a piece. The labels A3 to A18 of the old checklist are kept, so references in older notes and in `fsc:doctor` hints stay valid.

`php artisan fsc:doctor` has a section "Automatisch" with one line per feature: `OK ... automatisch (SDK)`, `INFO ... eigen route wint: <uri> → <action>` or
`INFO ... uit (FSC_AUTO_...)`. A feature that is neither automatic nor built by hand is a `FOUT`.

| Feature | What the package does | Switch (env) | Replace it with |
|---|---|---|---|
| Pages, articles, categories, legal texts, events | one fallback route `GET {path}` in the `web` group resolves any path at request time (table in A6) | `FSC_AUTO_PAGES`, `FSC_AUTO_ARTICLES`, `FSC_AUTO_LEGAL`; events only with `content.links.event` | an own route; a published view; a handler class |
| `sitemap.xml` | the Hub entries plus the site's own parameterless GET pages | `FSC_AUTO_SITEMAP` | `Route::get('/sitemap.xml', ...)`; `->noSitemap()`; `content.auto.sitemap.exclude` |
| `robots.txt` | from the project's SEO settings | `FSC_AUTO_ROBOTS` | `Route::get('/robots.txt', ...)`; `content.auto.robots.extra` |
| `api/health` | `{"ok":true}`, no session, no cache, no Hub call | `FSC_AUTO_HEALTH` | `Route::get('/api/health', ...)` |
| Redirects from the Hub | `RedirectMiddleware` first in the `web` group | `FSC_AUTO_REDIRECTS` | the middleware in your own `web` group order |
| Proxy and https | `trustProxies('*')` and `URL::forceScheme('https')` in production | `FSC_AUTO_PLATFORM` | your own `trustProxies` / `forceScheme` (the app's setting wins) |
| Error handling and pages | `ContentException` to 404 or 503; default `errors/404` and `errors/503` | `FSC_AUTO_ERRORS` | `resources/views/errors/404.blade.php` or `503.blade.php` |
| Cookie banner | the banner inside `<x-content::scripts />` and its record route `POST /_fsc/c` | `FSC_AUTO_CONSENT` | a published banner view; your own banner on the contract |
| Webhook | `POST /content/webhook` as soon as `FSC_WEBHOOK_SECRET` is set | `FSC_WEBHOOK_ENABLED=false`, `FSC_WEBHOOK_PATH` | `Content::routes()` in a routes file |
| Form route | `POST /content/forms/{key}` for `<x-content::form>` | `FSC_FORMS_ENABLED=false` | `Content::formRoutes()` |
| Visitor pages | the Hub's booking, event, newsletter, ticket and download pages on the site's own domain (`/a/...`, `/e/...`, `/n/...`, `/t/...`, `/r/...`) | `FSC_AUTO_VISITOR_PAGES` | nothing: reserved paths (see A14) |
| Trailing slash (off by default) | 301 to the slashed path, and every generated URL ends in `/` | `FSC_AUTO_TRAILING_SLASH` | `content.auto.trailing_slash_skip` |
| Everything above | | `FSC_AUTO=false` | |

### A3. Error handling for every Hub call

A 404 from the Hub is a 404 on the site; anything else is reported once and answers 503 (`Retry-After: 300`, `Cache-Control: no-store`), never a stack trace
and never a silently empty page. A server token reads drafts, so the package serves `status: published` only.

- The package controllers call the Hub through one helper that does exactly this. A `ContentException` that escapes site code (a view, a controller of your
  own) is rendered the same way instead of a 500; a Hub 404 is not reported. With `APP_DEBUG=true` a Hub failure keeps Laravel's debug page.
- JSON and `api/*` requests keep Laravel's own rendering, except an escaped Hub failure: a JSON 503 `{"error":"unavailable"}` (or 404 `{"error":"not_found"}`).
  Render callbacks the site registered in `withExceptions` run first.
- In a controller of your own, call the Hub as in "Error handling" under Recipes (the same `try`/`catch`), or just let the exception escape.

Verify: with a wrong `FSC_API_URL` locally a Hub page answers 503 (not 500); an unknown path answers 404.

### A4. https, proxy and sessions

Behind Cloudflare and the ingress every request arrives as plain http. Without these, `redirect('/bedankt')` became `http://...`, the CSP `form-action 'self'`
blocked it and forms hung on "versturen"; and a cookie session gave 502 "upstream sent too big header" on every form error.

- **Automatic** (`FSC_AUTO_PLATFORM`): trusted proxies `*` (only when the app configured none: in `bootstrap/app.php`, a provider or `config/trustedproxy.php`)
  and `URL::forceScheme('https')` in production (only when the app did not force a scheme itself).
- **Yours** (not code): `SESSION_DRIVER=file` and an https `APP_URL` in the env (A2), and the nginx buffers in front of PHP-FPM (`fastcgi_buffer_size 32k;
  fastcgi_buffers 16 16k;` in the PHP `location`, `large_client_header_buffers 4 16k;` in the `server` block): `content:install --docker` writes them.

Verify: `fsc:doctor` lines `Platform automatisch (SDK)`, `SESSION_DRIVER`, `APP_URL`; `curl -sI -X POST https://<site>/content/forms/x` never shows `Location: http://`.

### A6. Routes: sitemap, robots, health, pages

The package registers `sitemap.xml`, `robots.txt` and the content route after the site's routes have loaded, so a route of the site with the same method and URI is never replaced, and a catch-all of
the site wins by order. **`api/health` and the legal paths are the exception**: they are registered earlier (in the provider's `boot()`, before any route file), so a root catch-all
(`Route::get('/{path}', ...)` in `routes/web.php`) does not swallow them. A route of the site with the same method and URI, registered later, still replaces them (an explicit choice
of the site). Locale prefixed legal paths (`/en/privacyverklaring`) are served by the fallback route, so a site catch-all still shadows those. The content route is a fallback route: it matches after every normal route, also routes other packages add later. Nothing is
registered at runtime when routes are cached (`route:cache` at start holds them), and every action is a controller class.

**One fallback route serves all Hub content.** `GET {path}` (name `content.auto.page`, `web` group) asks the resolver which resource the path is, at request time,
from Hub settings that are already cached:

| Step | Rule | Hub call |
|---|---|---|
| 0 | Rejected without a Hub call: longer than 200 characters, the last segment contains a dot, or not `^[A-Za-z0-9][A-Za-z0-9/_-]*$` (the root `/` is allowed) | none |
| 1 | First segment is an enabled non-default project language: strip it and set the locale | `getProject()` (cached) |
| 2 | Path is in `content.auto.legal_paths` (default `privacyverklaring`, `algemene-voorwaarden`, `cookieverklaring`): the legal document of that kind; on a 404 continue with step 5 | `legal->get()` |
| 3 | Path matches `content.links.event` (only when set, for example `/evenementen/{slug}`): the event | `events->get()` (cached) |
| 4 | Path matches the SEO `articlePathTemplate`: the article. Path equals the template's parent (`/blog`): a Hub page first (step 5), then the article list. `{parent}/categorie/{slug}`: the category list | `getArticle()` / `listArticles()` |
| 5 | A page by path (`/` is the home page) | `getPage()` |
| 6 | Only when a template is root level (`/{slug}`): after a page 404, try the article, then the event | at most 2 more |

A template match is decisive: `/blog/x` asks only for the article, never for a page. Only published resources are served; anything unresolved is a 404, a Hub
failure a 503. A feature that is switched off answers 404 for its types. With `pages` off the route stays registered and answers 404 after the `web` group
ran, so Hub redirects keep working.

The views `content::site.{page, article, articles, category, event, legal}` extend the layout of A5, fill the section, and use the variable names sites use
(`$page`, `$article`, `$articles`, `$category`, `$event`, `$document`, `$path`). Page blocks render through `<x-content::page-blocks>` with `wrap`.

- **URLs**: there are no route names per type. `Content::urls()` builds every content URL (`->page($page)`, `->article($article)`, `->event($event)`, `->legal($kind)`,
  `->path($path, $locale)`) with the Hub's template, the language prefix and the trailing-slash setting; sitemap, canonical, hreflang and the default views use it too.
- **Sitemap** (`GET /sitemap.xml`, `public, max-age=900`): the Hub's sitemap entries (pages and articles) and the site's **own static pages**: every GET route without
  parameters in the `web` group, minus the package's own routes, redirects, routes behind `auth`/`can`/`verified`/`guest`/`signed` (also custom auth classes), routes with `Route::domain()`, thank-you pages (`sitemap.thank_you`, default `bedankt`, `thank-you`), `api/*`, file extensions, `content.auto.sitemap.exclude`
  patterns and routes marked `->noSitemap()`. Mark thank-you and account pages `Route::get(...)->noSitemap()`. It is empty (with an XML comment) while the project's
  `robotsIndex` is off (a test site); during a Hub failure it answers 503 with `Retry-After`. The origin is `canonicalOrigin` of the SEO settings: it must be the live https origin.
- **robots.txt** (`public, max-age=900`): `Disallow: /` while `robotsIndex` is off, else Allow plus the `Sitemap:` line; extra lines through `content.auto.robots.extra`
  (for example `Disallow: /account`). Delete a static `public/robots.txt`: the web server serves a file before Laravel sees the route (`content:install` removes the skeleton one).
- **`GET /api/health`**: `{"ok":true}`, `no-store`, no session, no cache, no Hub call (the container `HEALTHCHECK`). A site that is up must stay up when the Hub is down.
  It answers on every host, also with `content.auto.hosts` set (a Kubernetes probe sends the pod IP as Host).
- **Hub down** (`content.hub`): every read the SDK does while rendering (content route and resolver, head and meta, robots.txt, site standards, redirect lookup,
  visitor pages) shares one cooldown: after a timeout or connection error none of them asks the Hub for `cooldown_seconds` (15), so a hanging Hub costs one timeout per
  window, not one per request. The resolver and meta reads use `timeout_ms` (2500). A 4xx/5xx answer does not start it. A path that is nothing in the Hub is remembered
  `not_found_ttl` (30) seconds; a page, article, event or legal webhook clears that at once. The site's own client calls keep `content.timeout_ms`.
- **Middleware of the content route** (`content.auto.middleware`): `['web']` by default. `'stateless'` = cookie free Hub pages (no session, cookies or CSRF; `$errors` is
  an empty bag; `@csrf` and Hub forms start the session on demand and the post passes the CSRF check). `csrf_token()` or `session()` in the layout read an unstarted
  session there: `fsc:doctor` warns. Component layouts (`{{ $slot }}`) work with every default view, as do classic ones (`@yield`).
- The home page is the Hub page with path `/`. A site with a designed home page of its own registers `Route::get('/', ...)` and it wins.
- **Trailing slash** (`FSC_AUTO_TRAILING_SLASH=true`, for rebuilt WordPress sites): canonical, sitemap, hreflang and `Content::urls()` end in `/`, and a GET page path without one gets
  a 301 that keeps the query string. `/`, files, `api`, `_fsc`, `content`, `build`, `storage` and `content.auto.trailing_slash_skip` are left alone.
- Keep every URL 1:1 with the Hub (and with the old site when rebuilding one); redirects for what disappears go in the Hub (A7), not in code.

Verify: `curl -s https://<site>/sitemap.xml | head -3` (XML), `curl -s https://<site>/robots.txt` (has `Sitemap:`), `curl -s https://<site>/api/health` gives `{"ok":true}`,
`curl -s -o /dev/null -w '%{http_code}' https://<site>/bestaat-niet` gives 404; `fsc:doctor` lines `Sitemap`, `Robots`, `Healthcheck`, `Pagina's uit de Hub automatisch (SDK)`.

### A7. Redirects from the Hub

`RedirectMiddleware` is put first in the `web` group (only when the group does not hold it yet; `FSC_AUTO_REDIRECTS`). It looks up GET/HEAD paths (skips `/api`,
`/build`, `/storage` and files with an extension), caches every answer (also "no redirect"), keeps the query string (utm, click ids) and pauses 15 s when the Hub is down.
Your own redirects (route redirects, `www` to apex) must keep the query string too (`$request->getQueryString()`; nginx `return 301 https://example.nl$request_uri;`).
Verify: `fsc:doctor` line `Redirects uit de Hub automatisch (SDK)`; a redirect made in the Hub answers `curl -sI https://<site>/oud?utm_source=x` with
`Location: .../nieuw?utm_source=x`.

### A8. Webhook (cache invalidation)

Reads are cached under tags (default TTL 3600 s); the webhook clears them at once. The route `POST /content/webhook` (name `content.webhook`, `api` group, no CSRF) registers
itself as soon as `FSC_WEBHOOK_SECRET` is set; `FSC_WEBHOOK_ENABLED=false` switches it off even then, `FSC_WEBHOOK_PATH` moves it. What is left to do is in the Hub: create a webhook to
`https://<site>/content/webhook` with `events: ["*"]` (or at least include `site.updated`) and put its secret in the runtime env. Do not build your own cache layer or webhook handler;
listen to `FullStackStudio\Content\Laravel\Events\ContentWebhookReceived` for extra work. With several replicas use a shared cache store (`FSC_CACHE_STORE=redis`).
Verify: `fsc:doctor` lines `Webhookroute` and `FSC_WEBHOOK_SECRET` (before the secret exists the route line is an `INFO`, and without `--skip-env` the missing secret is the `FOUT`);
the signature test under "Controleer je site" answers 200; an unsigned POST 401.

### A10. Cookie banner

`<x-content::scripts />` prints a default banner (partial `content::partials.banner`; switch `FSC_AUTO_CONSENT`). Without a stored choice nothing that needs consent runs (the owner's own
`analytics`/`marketing`/`preferences` code, heatmaps, session replay, the consented browser id), so the banner is part of every site.

- Texts, labels, `policyUrl` and the offered categories come from the Hub (module `privacy`, `$content->getConsentConfig()`); set `policyUrl` there to the privacy statement path. Without banner text
  (module off, Hub down) nothing renders and nothing consent-gated runs. Bump `version` in the Hub when texts or categories change: visitors are asked again.
- Behaviour: script `GET /_fsc/c/consent.js` (cacheable, nonce on the tag), no cookie (the choice lives in `localStorage['fsc-consent']`, the event `fsc:consent` activates the page at once), proof
  through `POST /_fsc/c` (no session, no CSRF, 20 requests a minute per visitor IP, always 204 for valid input). Never shown in the portal preview. Any link with `data-fsc-consent-open` (the
  footer's "Cookie-instellingen") opens it again. Do not name heatmaps or replay in the banner: the privacy statement does (A11).
- Own look: the styles are inline in `:where()` with `--fsc-*` variables (`--fsc-consent-bg`, `--fsc-consent-text`), so theme variables and plain CSS rules are enough. Own markup:
  `php artisan vendor:publish --tag=content-consent`, edit `resources/views/vendor/content/partials/banner.blade.php`.
- Own banner entirely: `FSC_AUTO_CONSENT=false` and build it on the contract in "Handmatig (oude opzet)" and "Cookiebanner: the consent contract". `fsc:doctor` warns (`LET OP`) about two banners.

Verify: `fsc:doctor` line `Cookiebanner automatisch (SDK, via <x-content::scripts />)`; in a private window the banner shows; after "Alleen noodzakelijk" no `recorder.js` request and no
consent-gated `<script>` runs; after "Alles accepteren" they do; `localStorage['fsc-consent']` holds the choice.

### A12. Error pages

- Every HTML 404 and 503 renders `resources/views/errors/{status}.blade.php` when the site has it (or `errors/4xx`, `errors/5xx`), else the package's `content::errors.{status}`. The 404 view extends
  your layout (A5) and is counted by the tracker (`not_found` event with the scrubbed `path` and the `referrer_host`, no consent needed, so the Hub can list broken links); it is `noindex`. The 503 view
  is **standalone** (plain HTML, `noindex`, no layout, no components): a 503 usually means the Hub is unreachable, and a layout would call it again and wait for its timeouts.
- Own design: `php artisan vendor:publish --tag=content-errors-404` (or `content-errors-503`) and edit `resources/views/errors/404.blade.php`. An own 404 extends the layout and keeps the
  status for the tracker: `@extends('layouts.app', ['fscStatus' => 404])`, or `data-fsa-404` on `<html>`/`<body>`. Keep the real HTTP status (`abort(404)`), never render the error view with a 200. An own 503 stays standalone.
- `APP_DEBUG=false` in production: no stack traces.

Verify: `fsc:doctor` line `Foutpagina's (404 en 503) automatisch (SDK)` (an own `errors/404` without the tracker marker is a `LET OP`); `curl -s -o /dev/null -w '%{http_code}' https://<site>/bestaat-niet` is 404 and shows your layout.


### A14. Built in: nothing to do, do not break it

The provider registers these itself; do not copy, wrap or block them:

| What | Where | Note |
|---|---|---|
| Analytics proxy and native collector | `/_fsc/a/*` | no session, no CSRF; do not put auth or a CDN cache on `/_fsc/a/api/*` and `/_fsc/a/e` |
| Error reporter and tunnel | `/_fsc/e/reporter.js`, `POST /_fsc/e/envelope` | also reports backend exceptions through Laravel's handler; do not add `sentry/sentry-laravel` |
| Address autocomplete | `/_fsc/address/*` | for `<x-content::address-field>` |
| Product search | `/_fsc/products/*` | for `<x-content::product-search>` (needs the modules `products` and `search`) |
| Dev panel | `?fsc_devmode=1`, `/_fsc/d/*` | off for everybody; a CDN that caches HTML must bypass it for the cookie `fsc_devmode=1` |
| Response headers | global middleware `ContentResponseHeaders` | `Link: <Hub origin>; rel=preconnect` and `X-FSC-SDK` on successful HTML pages; nothing to do, an existing `Link` header is kept |
| Newsletter click links | global middleware `NewsletterClickLink` | never read, strip or store `?fscn=` yourself |
| Cookie encryption exceptions | `fsi_rec`, `fsi_sess` | the provider calls `EncryptCookies::except()`; a cookie of your own that JavaScript writes and PHP reads needs `$middleware->encryptCookies(except: [...])` too |
| Intelligence routes | `/_fsc/i/*` | only while `FSC_INTELLIGENCE_ENABLED=true` |
| Portal preview | global middleware `PreviewRequest`, `POST /_fsc/p`, `/_fsc/p/preview.js` | no session, no CSRF, never cache or block `/_fsc/p` (A17) |


#### Visitor pages on the site's own domain (0.30, `content.auto.visitor_pages`)

The Hub has pages for visitors that open from a link in a mail or SMS: booking and cancel links, the calendar feed, event signup and tickets,
newsletter confirm, unsubscribe and manage links, support tickets and returns, and the download links for invoices, privacy exports and
orders. With this SDK those links are on **the site's own domain** (`https://<site>/a/l/<token>`), not on the Hub's. The SDK answers them
itself and forwards each request to the Hub with the server token; **no site code is needed**, and none should be written.

| Group | Paths on the site (same as on the Hub) |
|---|---|
| Appointments | `/a/b/{slug}`, `/a/b/{slug}/{serviceId}`, `/a/l/{token}`, `/a/c/{token}` (also `/afspraak`, `/afspraak.ics`, `/verzetten`), `/a/f/{token}`, `/a/ontvangen` |
| Events | `/e/i/{projectSlug}`, `/e/i/{projectSlug}/{eventSlug}`, `/e/t/{token?}` |
| Newsletter and members | `/n/c/{token}`, `/n/u/{token}`, `/n/l/{token}`, `/n/m/{token}` |
| Tickets and returns | `/t/{token?}`, `/t/{token}/reply`, `/t/{token}/attachments/{id}`, `/r/{token?}` |
| File links | `/api/invoices/download/{signed}`, `/api/privacy/exports/{token}`, `/api/v1/downloads/{token}` |

- **Reserved paths.** `a/`, `e/`, `n/`, `t/`, `r/` (the paths above) and `/_fsc/x/verify` belong to the SDK. The routes are registered in
  `boot()`, before the site's own routes, so a catch-all of the site does not shadow them; but a site route or a Hub page on one of these
  paths is never reached (or, with an identical URI, replaces the proxy route and breaks the link). `fsc:doctor` reports both as `FOUT`,
  and sends one sample path per group through the app to see that no middleware of the site redirects or blocks it (the Hub connection is
  replaced by a stand-in for that check; nothing leaves the process).
- **Not styled by the site.** The visitor sees the Hub's page (its own inline styling), without the site's layout, header, cookie banner or
  analytics: the URL holds a capability token and the page loads nothing from third parties except the Turnstile script. The address bar, the
  links and the mail are the site's. Do not try to wrap these pages in the site's layout.
- **No session, cookie or CSRF of the site** on these routes (no middleware group), and a `Set-Cookie` of the Hub never reaches the browser.
  The visitor's IP (`FSC_IP_HEADER`, default `cf-connecting-ip`), the `Origin` and the browser string travel along, so keep the IP header
  right behind Cloudflare. A body over 1 MB (not a file upload) is refused with 413, an answer over 2 MB with 502; files (invoice PDF, ticket
  attachment, download) are not streamed through the pod: the Hub answers with a short-lived redirect to its own file URL. Each proxied
  request holds one of the pod's PHP workers for at most 8 s (`content.auto.visitor_pages.timeout`) and a visitor IP is limited to 120 per
  minute (`per_minute`). After a Hub timeout or connection error the proxy answers the 503 page at once for `content.hub.cooldown_seconds` (shared cooldown, below).
- **CSP.** The page comes with its own `Content-Security-Policy` (and `Referrer-Policy`, `X-Robots-Tag`), which the SDK applies after the
  whole middleware stack, so a global header middleware cannot replace it and a site `Content-Security-Policy-Report-Only` is removed. Keep
  the site's CSP middleware in the `web` group (A13) and never set a CSP in nginx or Apache for these paths: a second header would be applied
  on top of the Hub's and block the page.
- **When the Hub links to the site.** Only after it verified the site. The Hub calls `GET https://<canonicalOrigin>/_fsc/x/verify?n=<nonce>`
  and the SDK answers by calling the Hub with its server token and that nonce (always 204, whatever the Hub said; 10 per minute per IP). That
  proves the public address reaches a proxying SDK of this project, Cloudflare and route shadowing included. The Hub checks after a change
  of `canonicalOrigin`, every day, and on "Controleer site" in the portal; three failed daily checks in a row put the links back on the Hub.
  Until then (a test address, a canonical origin that is not live yet, an old SDK) mails and feeds keep Hub links, so nothing breaks.
  `fsc:doctor --online` prints `geverifieerd sinds ...` or `INFO nog niet geverifieerd door de Hub` with the reason, and a `LET OP` when
  `FSC_UPLOAD_MAX_MB` is below the 10 MB per file that a ticket reply allows (module `tickets`).
- **Switching off.** `FSC_AUTO_VISITOR_PAGES=false` removes the visitor routes; `/_fsc/x/verify` then answers 404, which makes the Hub
  unverify the site at the next "Controleer site" (else after three daily checks). Links that were already mailed with the site's domain
  need these routes: keep them on while such mails are in circulation, and when the domain changes, redirect the old domain to the new one
  with the path kept.

### A15. Staff and office traffic

Office IPs and staff browsers must not build Intelligence profiles. With module `intelligence` on: `FSC_INTELLIGENCE_EXCLUDE_IPS=<IPs/CIDRs, comma-separated>`;
the staff marker cookie `fsi_staff` (set by the FSS admin at staff login on `.fullstackstudio.nl`) is honoured automatically. Their visits still count in
analytics, marked `fsi_ex`. Nothing to do while Intelligence is off.

Your own visits: open any page of the site once with `?fsa_exclude=1` (the Hub portal has the link, "Eigen bezoeken uitsluiten"). The native tracker then
stores `localStorage['fsa-exclude'] = '1'` (never a cookie) and that browser sends nothing at all: no pageview, no event, no browser id; the first-party
Umami tracker and `fsc.js` stand down too. The parameter leaves the address bar at once. `?fsa_exclude=0` clears it. The flag is per browser and per site
(origin); it needs no consent and no setup on the site, only the tracker.


### A17. Voorbeeld vanuit het portaal (nothing to configure)

The page editor in the portal shows a live preview of the page being edited, rendered by this site: its own route, controller, layout, CSS and
view overrides, so the preview is exactly what the live URL will show. It is on by default with a server token; there is nothing to install or
register. How it works:

1. The portal posts a short-lived token (`fscpv_...`) to `POST /_fsc/p` in an iframe (never in a URL).
2. The global middleware `PreviewRequest` checks the token's shape, limits it to 60 requests a minute per token (and refused tokens per IP), and asks the Hub for the
   unpublished page (`ContentClient::getPagePreview()`, never cached). Any refusal is a bare 404; a `GET /_fsc/p` is always 404.
3. The request is rewritten to an anonymous `GET <path>` of that page (no cookies, an in-memory session, every cache store pointed at a fresh
   in-memory store, known full-page cache switches off), and passed on to your routes. When your route answers with a redirect to a path on the
   same host (home page on `/`, a trailing slash, a locale prefix), that path is rendered inside the preview too (at most two hops). `getPage()` returns the preview page for that path; every other Hub call is the usual one.
4. The response gets `/_fsc/p/preview.js` right after `<head>`, `data-fsc-preview` on `<html>`, `Cache-Control: private, no-store`,
   `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer`, no `Set-Cookie`/`ETag`/`Last-Modified`/`X-Frame-Options`, and a CSP whose
   `frame-ancestors` is exactly the portal origin. On a refresh the script swaps the blocks without a reload.

In a preview `<x-content::page-blocks>` marks each block (`data-fsc-block`, `display: contents`), `<x-content::analytics>` prints nothing and
`<x-content::form>` is disabled. What the site must do:

- The default banner hides itself in the preview. A banner of your own must hide under `html[data-fsc-preview]` (A10).
- Never set `X-Frame-Options` or `frame-ancestors` outside PHP (A13); `fsc:doctor` warns about `docker/`, `nginx.conf` and `public/.htaccess`.
- Pages served by the package already go through `getPage()` (A6); a route of your own that shows a Hub page must call it too. If your routes put a page somewhere else than the Hub path (`/<slug>`)
  and do not redirect there, set `content.preview.page_path`: a template (`/{locale}/{slug}`, `{path}`) or the class name of an invokable
  `fn (array $page, string $hubPath): ?string` (not a closure: `config:cache`).
- A full-page cache that writes outside Laravel's cache (files in `public/`, a CDN rule) can still store a preview under the live URL: skip
  `/_fsc/p` there. `fsc:doctor` warns about known page-cache packages (`spatie/laravel-responsecache`, `silber/page-cache`, ...).
- Third-party scripts written straight into a layout (a chat widget, a tag manager, a pixel) still run in the preview: they count the
  editor as a visitor and can read the HTML source, which holds the preview token until `preview.js` removes it. Wrap them:
  `@unless (\FullStackStudio\Content\Laravel\Facades\Content::isPreview()) ... @endunless` (or check `html[data-fsc-preview]` in JS).
  The owner's own code from the Hub (`<x-content::head>`/`<x-content::body-end>`) is consent-gated and the analytics component is off already.
- Do not put a CDN cache, auth or CSRF on `/_fsc/p`.

Kill switch: `FSC_PREVIEW_ENABLED=false` (the portal then offers "Open in nieuw venster" or says the site must be updated). Path:
`FSC_PREVIEW_PATH` (default `_fsc/p`; the portal assumes the default).


### A18. Page blocks: content width, default styling, test page

`<x-content::page-blocks>` renders every block type of the Hub page builder; the default page view of the package uses it with `content.auto.wrap`. The default
views of the SDK are styled out of the box: the component prints one inline `<style>` (with the CSP nonce) the first time a page renders a block with a default view.
No publish step, no CSS file to load. Its rules are all in `:where()` (zero specificity), so your own CSS always wins. The theme variables are under "Ontwerp".

- The container class is `content.auto.wrap` (Ontwerp). A template of your own that renders blocks passes it as `wrap="<the site's content container classes>"`:
  `<x-content::page-blocks :blocks="$page['blocks'] ?? []" :media="$page['media'] ?? null" wrap="wrap" />`. Every block rendered by a default view is wrapped in
  `<div class="{wrap}">`; blocks rendered by a site view are not (that view handles its own width). Without `wrap` the default blocks sit in `.fsc-wrap`
  (`max-width: var(--fsc-content-width)`, 72rem, and `padding-inline: var(--fsc-content-pad)`), which only fits by accident.
  A default block that renders nothing (an empty module block) adds no wrapper.
- Site views for block types (`:views`, `config('content.blocks.<type>')`) are optional overrides, not a requirement. Write one only when the
  markup itself must differ; do not write one to get width or spacing.
- Already load the published `content.css` (`vendor:publish --tag=content-assets`)? Set `FSC_BLOCKS_INLINE_STYLES=false` to not print the inline copy.
- `fsc:doctor` warns (`LET OP`) when a page template has `<x-content::page-blocks>` without `wrap` and the site does not have a view for every default block type.
- After building, create a published test page in the Hub with every block type (richText, image, gallery, columns, cta, hero, embed/video,
  html, form, articleList, legalDocument and the module blocks that are on: eventList, event, appointmentBooking, faq, productList,
  newsletterSignup), open it at phone width (375px) and at desktop width and check: nothing runs past the content width, columns and gallery
  are a grid on desktop and one column on the phone, images keep their ratio, the video is 16:9 at full content width, text is readable.
  Also check: headings have a size (a reset strips them), rich text has paragraph spacing and list markers, a form is not stretched across the full
  width, and the module blocks of modules that are off render nothing (`newsletterSignup` is the exception: it only checks that its route exists).
  A module block that stays empty on a project whose module is on usually lacks site config: `appointmentBooking` needs `content.links.booking`
  (or the Hub booking page switched on), `event`/`eventList` link to `content.links.event`; set them in a `config/content.php` that holds only `links`.
  The Hub accepts a block of a module that is off when you save the page, so do not trust the editor list when you build the test page through the API.
  Then delete the test page (and unpublish it first if it was live).


### A19. Page builder in the portal: canvas, layouts, tones and your own block views (0.31)

The portal's page builder shows the real site as its canvas: the preview of A17 with `preview.js` in protocol 2. The owner clicks a block to select it,
types headings and text on the page, drags blocks, and chooses an "Indeling" (layout) and an "Achtergrond" (tone) per block. Nothing to configure for a site
that only uses the default block views: install 0.31, keep the preview on (A17) and run `php artisan fsc:doctor`.

**What the builder does with an older site (the canvas ladder).** The Hub decides per page load from the preview answer:

| Site SDK | Canvas | Select, hover, reorder | Typing on the page | Layouts |
|---|---|---|---|---|
| 0.31 and up | the real site | yes | yes | yes |
| 0.27 to 0.30 | the real site, protocol 1 | click and highlight | no (settings pane) | not offered |
| below 0.27, no preview, or no `ready` within 5 s | the Hub's fallback renderer (same SDK views, neutral style, `--fsc-accent` only) | yes | yes | not offered |

Layouts are offered only for what the **site** can render, so the editor never offers a choice the live page ignores. Placeholders for incomplete blocks
(a labelled box where a required choice is still missing, view `content::blocks.fscPlaceholder`) exist from 0.31: a site below 0.31 never gets them, also
after the portal switched to the fallback, so an incomplete block is absent from the preview until it is complete. Upgrade the site to 0.31.

**Layouts and tones.** The keys are stored on the block as `layout` and `tone`; absent means the default. The default views print the classes below on the
block root (`<section class="fsc-block fsc-block--hero fsc-block--layout-image-right fsc-block--tone-soft">`); the default layout and the tone `none` print nothing,
so a block without the keys renders as before 0.31. The SDK's copy of the table is `Laravel\BlockLook::LAYOUTS` (first key is the default).

| Type | Layouts (default first) | Tones |
|---|---|---|
| `hero` | `overlay`, `image-right`, `image-left` | yes |
| `richText` | `standard`, `narrow` | yes |
| `image` | `standard`, `wide` (edge to edge, outside `wrap`), `small` | no |
| `gallery` | `grid`, `strip` | no |
| `cta` | `standard`, `split` | yes |
| `columns` | `plain`, `cards` | yes |
| `articleList`, `productList` | `grid`, `list` | no |
| `form` | `standard`, `card` | yes |
| `embed` | `standard`, `wide` | no |
| `eventList` | `cards`, `list` | no |
| `event` | `standard`, `image-side` | no |
| `appointmentBooking` | `standard`, `split` | yes |
| `faq` | `accordion`, `open` | yes |
| `newsletterSignup` | `standard`, `inline` | yes |
| `legalDocument`, `html` | none | no |

Tones: `none`, `soft` (`fsc-block--tone-soft`: tinted panel, `--fsc-tone-soft-bg`, padded with `--fsc-tone-pad`) and `accent` (`fsc-block--tone-accent`:
`--fsc-accent` background, `--fsc-accent-contrast` text, round buttons). Every layout is one column below 40rem; side-by-side layouts start at 48rem.

**Theme variables the builder reads.** After `init`, `preview.js` resolves these variables on the blocks root and posts them as the colour swatches of the
settings pane: `--fsc-accent`, `--fsc-accent-contrast`, `--fsc-tone-soft-bg`, `--fsc-surface`, `--fsc-text`, `--fsc-muted`, `--fsc-border`. The owner never
types a colour; the choices are "geen, licht, accent" drawn from these. Set them in the site's CSS (see "Ontwerp") and the swatches follow. The other layout
variables are `--fsc-tone-pad`, `--fsc-narrow-width` (richText `narrow`, 42rem) and `--fsc-small-width` (image `small`, 32rem).

**Your own block view in the builder.** A view you registered in `content.blocks.<type>` (or the `views` prop of `<x-content::page-blocks>`) is a site view.
It is always selectable and editable in the settings pane; it gets layouts, tones and typing on the page only when it opts in. Three things, all optional:

1. **Declare the layouts the view implements** in `config/content.php` under `block_layouts.<type>`, a subset of the table above. A layout that is not declared is
   never offered, and a block that carries it renders as the default. Without an entry the builder offers no layouts for that type (`fsc:doctor` says
   `LET OP`; an explicit `'<type>' => []` confirms that the view has none).
2. **Print `$look` on the root of the block.** It is the class string for the resolved layout and tone (`fsc-block--layout-split fsc-block--tone-soft`, empty for the
   defaults), and the SDK's own CSS styles those classes. A view that does its own styling reads `$layout` (resolved key, else the type's default) and `$tone`
   (`none`, `soft`, `accent`) instead. The tone applies to the types in the table only.
3. **Mark the fields that can be typed on the page** with `{!! $edit('field') !!}` (`$edit('html', 'rich')` for rich text). It prints
   ` data-fsc-edit="field" data-fsc-edit-kind="plain"` in a portal preview and nothing on the live site. The field name is the key in the block
   data (`heading`, `text`, `label`; `columns.0.html` for a column). In a preview an empty optional field must still print its element, or it cannot be clicked:
   `@if (($block['text'] ?? '') !== '' || $preview)`. `$preview` is true in a portal preview only.

A site view is not wrapped by the package: it brings its own container. Example 1, a `cta` that implements both layouts and the tones
(`resources/views/blocks/cta.blade.php` in `examples/laravel`, shown here without the button variant):

```php
// config/content.php
'blocks' => ['cta' => 'blocks.cta'],
'block_layouts' => ['cta' => ['standard', 'split']],
```

```blade
<div class="wrap">
    <section class="fsc-block fsc-block--cta{{ ($look ?? '') === '' ? '' : ' ' . $look }}">
        @if (($block['heading'] ?? '') !== '' || $preview)<h2 class="fsc-cta__heading"{!! $edit('heading') !!}>{{ $block['heading'] ?? '' }}</h2>@endif
        @if (($block['text'] ?? '') !== '' || $preview)<p class="fsc-cta__text"{!! $edit('text') !!}>{{ $block['text'] ?? '' }}</p>@endif
        <a class="fsc-button" href="{{ \FullStackStudio\Content\Html::href($block['href'] ?? '') }}"{!! $edit('label') !!}>{{ $block['label'] ?? '' }}</a>
    </section>
</div>
```

Example 2, a `hero` of the site's own design that has no layouts but can be typed on: declare `'hero' => []` (confirms "no layouts", the doctor stays quiet) and
add only `$edit`. `$look` is not printed, so a tone picked for this block has no effect on this view; add `$look` to the root when it should.

```php
'blocks' => ['hero' => 'blocks.hero'],
'block_layouts' => ['hero' => []],
```

```blade
<header class="site-hero">
    <h1{!! $edit('heading') !!}>{{ $block['heading'] ?? '' }}</h1>
    @if (($block['subheading'] ?? '') !== '' || $preview)<p{!! $edit('subheading') !!}>{{ $block['subheading'] ?? '' }}</p>@endif
</header>
```

`examples/laravel` shows the first example and a `/layouts-test` page (local only) with every type in every layout and tone: check it at 390 and 1280 px after
changing the variables.

**What a preview adds to the markup** (never on a live page). Each block is wrapped in `<div data-fsc-block="<id>" data-fsc-block-type="<type>"
data-fsc-block-default="1|0" data-fsc-layouts="<layouts>" style="display: contents">`; `data-fsc-layouts` is the SDK table for a default view and
`content.block_layouts.<type>` for a site view. A default view that printed nothing and every `fscPlaceholder` block print `<div class="fsc-preview-empty">label</div>`
(the label is the registry name, escaped). The response carries `Server-Timing: fsc-hub, fsc-render`. The limit is `content.preview.rate_limit`, 240 requests per
minute per token (`FSC_PREVIEW_RATE_LIMIT`); a builder session refreshes after every change. A site below 0.31 that needs the Hub fallback does not have to do anything.

**`fsc:doctor`.** On a correct setup: `OK Paginabouwer kan op de pagina bewerken` and, with site views, `OK Eigen blokviews (...): layouts zijn gedeclareerd`. What fails:
`FOUT Canvas van de paginabouwer ontbreekt` (`preview.js` empty or from before protocol 2), `FOUT Voorbeeldscript wordt niet geserveerd` (the route
`content.preview.script` is missing; run `php artisan route:clear`, then `route:cache` again on deploy), `FOUT Voorbeeldmiddleware ontbreekt`; `LET OP`: `FSC_PREVIEW_PATH`
other than `_fsc/p` (the portal assumes the default), a site view for a type with layouts without a `block_layouts` entry, an entry that names an unknown type or layout;
`INFO`: a site view without `$edit` markers. Nothing is reported while the preview is switched off on purpose (`FSC_PREVIEW_ENABLED=false`).


## Overschrijven

The site's code always wins, by construction: the package registers its routes after the site's, skips a route whose method and URI the site already has, and
uses a view the site publishes before the package's. Replace exactly one piece at the cheapest level that works:

1. **Publish one view** and edit it: `php artisan vendor:publish --tag=content-site-article` (`content-site-page`, `-articles`, `-category`, `-event`, `-legal`) writes
   `resources/views/vendor/content/site/article.blade.php`. The views get the same variables as an old site view (`$page`, `$article`, `$articles`, `$category`,
   `$event`, `$document`, `$path`), so a view of an older site can move there unchanged. Another view name for a type: `content.auto.views.<type>`. Block views:
   `resources/views/vendor/content/blocks/<type>.blade.php` or `config('content.blocks.<type>')`.
2. **Add data** to a default view with an ordinary `View::composer('content::site.page', ...)`.
3. **An own handler** for a type, the package keeps resolving and error handling: `content.auto.handlers.article => App\Http\Controllers\ArticleHandler::class` (an invokable
   class that receives the `Illuminate\Http\Request` and the `FullStackStudio\Content\Laravel\Site\Resolved`). Types: `page`, `article`, `articles`, `category`, `event`, `legal`.
4. **An own route** in `routes/web.php`: it wins. A designed page (home, landing page, contact) is exactly this: a route, a view, and `Content::seo([...])` for its meta (A5).

Everything else is a switch: `FSC_AUTO=false` turns the whole layer off, `FSC_AUTO_<FEATURE>=false` one feature (table in "Ingebouwd"). On k8s an env change rolls out by itself.
`config/content.php` stays sparse (only the keys you change); the package deep-merges the `auto` block, so a newer version's defaults still apply.

## Bestaande site omzetten

A site that was hand-built before 0.30 keeps its pages, views and routes on a newer package, but the update is **not a drop-in**: the out of the box
site adds routes and middleware without any config (list below). Three stages, each reversible. Stage 1 first.

**What changes without config (0.28 → 0.32)**, check each against the site in the Stage 1 inventory:

- **Routes.** The content route (fallback `GET {fscPath}`: Hub pages, articles, events, legal documents for any path the site does not answer;
  the site's own `Route::fallback()` wins). Early, before the site's route files (a root catch-all no longer swallows them): `api/health`,
  `sitemap.xml`, `robots.txt` and the legal paths `privacyverklaring`, `algemene-voorwaarden`, `cookieverklaring`; a legal path without a published
  Hub document behaves as before (the site's own route for it, else the Hub page at that path, else 404). The visitor pages `/a`, `/e`, `/n`, `/t`,
  `/r` (plus `api/invoices/download`, `api/privacy/exports`, `api/v1/downloads` and `_fsc/x/verify`), registered before the site's routes.
  `POST content/forms/{key}`, `POST content/webhook`, consent under `_fsc/c`. A site route with the same method and URI replaces the package's
  (not for the visitor pages).
- **Middleware** (only where the app has none of its own): `TrustProxies` at `*` (headers `for`, `proto`, `port`), `ForceHttps` in production,
  `RedirectMiddleware` first in `web`. The content route runs in the `web` group, like a route in `routes/web.php`.
- **Behaviour.** A double slash on the content route is a 308 to the local single-slash path. Form texts follow `FormLocale` (config, page
  language, app locale, `nl`). `sitemap.xml` includes the site's own `web` GET routes (not behind login/guest/signed/verified, not with
  `Route::domain()`, not thank-you pages; `->noSitemap()` and `sitemap.exclude` for the rest). Hub 404s and outages escaping site code render
  `errors/404` / `errors/503` instead of a 500. `cf-connecting-ip` only counts from a trusted proxy.
- **Opt-outs.** `FSC_AUTO=false` (all of the out of the box site), `FSC_AUTO_<FEATURE>=false` per feature, `content.auto.middleware` (e.g.
  `'stateless'` for cookie free Hub pages: no session or CSRF until a form or `@csrf` needs it; doctor warns when the layout uses `csrf_token()`,
  `session()`, `@error` or `$errors`), `content.auto.legal_paths = []`, `content.auto.hosts`.
- **After the update.** `php artisan route:clear` once (sites with `route:cache`), then `php artisan fsc:doctor` with 0 `FOUT`.

Proven on the pilot `hanami4you.nl` (root catch-all, events and articles at `/{slug}/`, trailing slashes, own block views); the notes under the tables
are what the pilot needed beyond the bare steps.

**Stage 1: bump only**, per site, one PR, no code removed:

1. Inventory first: SDK version, root catch-all or fallback present, own sitemap/robots, CSP, trailing slashes, locales, root-level article template, any site route or Hub page path under `a/`, `e/`, `n/`, `t/`, `r/`, and **every global middleware of the site that redirects or blocks a path** (an own `TrailingSlash`, a maintenance or auth gate).
2. `composer require fullstackstudio/content:<release>` with the constraint of the release that ships the batch (`^0.32` when 0.31 and 0.32 go out together: a caret on 0.x never crosses a minor, so `^0.31` does not install 0.32). Sites below 0.25 also follow the CHANGELOG steps in between. Before the tag, test with a composer path repository written on one line (`{ "type": "path", "url": "../<sdk checkout>/packages/content-sdk-php", "options": { "symlink": true, "versions": { "fullstackstudio/content": "0.32.0" } } }`) and the final constraint; after the tag delete that line and run `composer update fullstackstudio/content`. Never deploy with the path repository in place (the image build cannot see it).
3. A site without a root catch-all gets `FSC_AUTO_PAGES=false` in its runtime env **before** the deploy.
4. `php artisan fsc:doctor`: the "Automatisch" section must show `eigen route wint` or `uit` for every route feature, and **0 `FOUT`**. A `FOUT Bezoekerspagina's: een middleware van de site stuurt /a/l/fsc-doctor om naar ...` means a global middleware of the site (usually an own `TrailingSlash`) touches the visitor paths: add `a`, `e`, `n`, `t`, `r` to its skip list in this PR, or mailed booking and unsubscribe links break as soon as the Hub verifies the site. Deploy.

**Stage 2: opt in per feature** (recipe for an agent; one site, one PR, one commit per step; order matters):

| Step | Delete in the site | Then check |
|---|---|---|
| 1 | `trustProxies`, `RedirectMiddleware` prepend (`bootstrap/app.php`), `URL::forceScheme` | doctor: platform lines `automatisch`; a POST never answers `Location: http://` |
| 2 | Health route | `curl /api/health` → `{"ok":true}` |
| 3 | Robots route | `curl /robots.txt` identical to before |
| 4 | Sitemap route. Mark thank-you and account pages `->noSitemap()` | diff of the sorted URL list before/after is empty or explained (compare with `robotsIndex` on, or on the Hub's preview of it) |
| 5 | Layout: the five components → `head` + `scripts`; pass `:meta`/`path` only for the site's own designed pages | `<title>`, description, canonical, og tags, JSON-LD per page type identical; exactly one of each |
| 6 | Consent partial, `ConsentController`, `/api/consent` route (or keep them and set `FSC_AUTO_CONSENT=false`) | one banner; choice stored; proof recorded in the Hub; hidden in the portal preview |
| 7 | `errors/503` when it is the plain one (keep `errors/404` when it is designed, and a designed standalone `errors/503`) | unknown path → 404 with the tracker hook; wrong `FSC_API_URL` locally → 503 |
| 8 | `LegalController` + route; move `legal.blade.php` to `vendor/content/site/legal.blade.php` if it is designed | each legal URL 200 with the current version |
| 9 | Catch-all route + `PageController::show`; move `page`/`article`/`event` views to `resources/views/vendor/content/site/`; set `content.links.event` when events are served on-site; delete `TrailingSlash` for WordPress rebuilds | every URL of the old sitemap: same status, same canonical, same h1; portal preview renders |
| 10 | Nothing: run `fsc:doctor --online` (0 `FOUT`, 0 `LET OP`) and the curl checks of "Controleer je site" on the test address, then live | |

**Order for a site with a root catch-all** (`Route::get('/{path}', ...)` in `routes/web.php`): 1, 3, 4, 5, 6, 7, then **2, 8 and 9 in one commit**, then 10.
From 0.32 the package registers `api/health` and the legal paths before the site's route files, so the catch-all does not shadow them (it still wins over the content route, the
sitemap and the robots route, which are registered after both `routes/api.php` and `routes/web.php`). A site that still has its own health route or legal routes keeps them: a route
with the same method and URI replaces the package's. Deleting them is safe in any order; with the old SDK (below 0.32) deleting the health route first gave a 404 on `/api/health`
(doctor: `FOUT GET /api/health ontbreekt`, `Healthcheck: eigen route wint: {path}`) and deleting the legal route first made the catch-all serve a Hub page with the same path instead of the legal document.

Notes per step:

- **Step 4, trailing slashes.** On a site with trailing slashes set `'auto' => ['trailing_slash' => true]` in `config/content.php` at this step, not at step 9: without it the
  automatic sitemap drops the slash from every URL (also from an article template `/{slug}/`). It is a property of the site's URLs, so it belongs in the repo, not in the
  runtime env. The site's own `TrailingSlash` may stay until step 9; both answer the same 301. Check the old `extra` list too: `url('/blog/')` drops the slash, so the old
  sitemap often listed the designed pages without it (the automatic one gets it right).
- **Step 4, how to diff.** While `robotsIndex` is off the sitemap is empty before and after. Render it with the Hub's answer patched to `robotsIndex: true` (a script that boots
  the app, binds a `ContentClient` whose `Transport` wraps `CurlTransport` and rewrites `"robotsIndex":false`, and handles `GET /sitemap.xml`; bind it after `$kernel->bootstrap()`,
  or the provider replaces it), once before and once after deleting the route.
- **Step 5, designed pages.** The old `$meta` was a resource (`title`, `seoTitle`, `seoDescription`); the new `meta` and `Content::seo()` take overrides: the final `title` (no
  site name is appended) and `description`. So `['seoTitle' => X, 'seoDescription' => Y]` becomes `Content::seo(['title' => X, 'description' => Y])` in the controller, and the
  view gets no `meta`/`path` at all. An error view sets its title with `@php(\FullStackStudio\Content\Laravel\Facades\Content::seo(['title' => '...']))` above `@extends`.
- **Step 5 before step 9.** As long as the site's own catch-all renders Hub pages and articles, the head cannot know them: write `<x-content::head :page="$page ?? null" :article="$article ?? null" />`
  and drop the props again in the step 9 commit. Write `<x-content::scripts :consent="false" />` until step 6, or the site shows two banners in between.
- **Step 5, JSON-LD.** Not identical by design: articles gain `Article` JSON-LD and events `Event` JSON-LD, and a 404 loses its canonical.
- **Step 6.** The default banner sits bottom left on wide screens; a site whose banner sat elsewhere moves it with plain CSS (`.fsc-consent:not([hidden]) { inset-inline: auto 1.25rem; }`
  in a `min-width` query) and themes it with `--fsc-consent-bg` and `--fsc-consent-text`. Delete the old banner CSS. Never send a consent POST to a customer's project to "check the
  proof": check that `POST /_fsc/c` answers 422 to an invalid body.
- **Step 7.** A designed standalone `errors/503` (contact details, house colours, no layout and no components) stays: the package only adds `Retry-After` and `no-store`.
- **Step 9, event pages.** The package hands its event view only the public event fields (`capacity`, the total seats, is one of them from 0.32; the sold and registration
  counters, `seo`, `seoTitle` and `seoDescription` are not). The head of an event prints the event title through the project's title template (`"<title> | <site>"`, like a page), and
  as description the summary, else the first words of the description, else the project's default description. Anything more (a custom title or description) is a
  `View::composer('content::site.event', ...)` that reads `$content->events->get($slug, ['cache' => true])` (the answer the resolver already cached, no extra Hub call) and calls
  `Content::seo([...])`.
- **Step 9, view data.** The package's views get `$page`/`$article`/`$event`/`$document`, `$path` and `$resolved`, nothing else: data the old controller passed (reviews, a site
  config) comes from `config()` or a composer. `$path` is the resolved path **without** a trailing slash; use `request()->getPathInfo()` where the old view relied on the slashed path.
- **Step 9, block views.** Move site block views from the `:views` prop of `<x-content::page-blocks>` to `content.blocks` in `config/content.php`: the page builder only
  sees views registered there. The doctor reads a `:views` array in the tag or a `$views = [...]` array in the same view; a variable it cannot read (set in a controller or
  composer) gives a `LET OP` that asks for `content.blocks`. Declare `content.block_layouts.<type>` (`[]` for a view without layouts) and add `$edit(...)` markers so headings and texts can be typed on the canvas.
- **Step 10.** `LET OP APP_URL is geen https` is expected locally (http dev server); it must be the https address in the runtime env.

Designed pages (home, contact, landing pages) and their controllers stay: they are the site's own routes and win. A site may stop after any step.


## Handmatig (oude opzet)

Only for a site built before 0.30 that has not moved to the automatic layer yet, or that switched a feature off (`FSC_AUTO_<FEATURE>=false`) and builds it itself. A
new site never needs anything in this section: every snippet here is what the package now does by itself ("Ingebouwd"). The code below still works, because the
package keeps every old component and helper, and the site's own route or view always wins. Move off it one step at a time ("Bestaande site omzetten").

### A5 handmatig: the layout with five components

`resources/views/layouts/app.blade.php` from before `<x-content::head />` and `<x-content::scripts />` did all of this (A5). Order matters: meta first in `<head>`, analytics last in `<body>`. Still valid; it is de-duplicated against the two new components.

```blade
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @isset($page)
        <x-content::meta :page="$page" :path="$path ?? null" />
    @elseif (isset($article))
        <x-content::meta :page="$article" :path="'/blog/' . $article['slug']" type="article" />
    @else
        <x-content::meta :path="request()->getPathInfo()" />
    @endisset
    <x-content::head />      {{-- site standards: verification metas, favicon, theme colour, LocalBusiness JSON-LD, the owner's head code (consent-gated), dev panel --}}
    <x-content::errors />    {{-- browser errors to GlitchTip through /_fsc/e (module errors) --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    ...
    @include('partials.consent-banner')                          {{-- own banner, see "Eigen cookiebanner" below --}}
    <x-content::body-end />                                      {{-- the owner's body code (consent-gated) and tel:/mailto:/WhatsApp click events --}}
    <x-content::analytics :status="$fscStatus ?? null" />        {{-- analytics (module analytics); load before any other tag script --}}
</body>
</html>
```

| Component | Renders | With its module off |
|---|---|---|
| `<x-content::meta>` | title (with the project template), description, canonical, robots (`noindex` on a test site), Open Graph, Twitter | the page's own fields |
| `<x-content::head />` | `@layer fsc-rich;`, verification, favicon, apple-touch-icon, theme-color, LocalBusiness JSON-LD, own head code, dev panel tags (only with the devmode cookie) | only the layer line |
| `<x-content::errors />` | config block + `/_fsc/e/reporter.js` | nothing |
| `<x-content::body-end />` | own body code, click events | nothing |
| `<x-content::analytics />` | Umami and/or the native tracker, attribution, conversion helper | nothing |

- The canonical comes from the `path` you pass, never from the request URL. Never use `request()->fullUrl()` or `url()->full()` for canonical,
  `og:url` or share links: the query can hold `?fscn=` (newsletter click token) and utm values.
- `<x-content::meta>` renders no hreflang (`<x-content::head :page="$page" />` does, A5). A multilingual site with this layout adds `<link rel="alternate" hreflang="...">` itself (see "Meertalige site" under the
  module sections).
- The components put the CSP nonce (`Vite::cspNonce()`) on every `<script>`/`<style>` they print, or pass `nonce="..."`.
- All five survive a Hub outage: the last good answer or nothing, one warning in the log and a short pause (15 s) before the next try.

Verify: `fsc:doctor` line `Layout ... heeft meta, head, errors, body-end en analytics`; `curl -s https://<site>/ | grep -c 'rel="canonical"'` is 1.

### A3 handmatig: error handling in a controller of your own

The package controllers do this themselves (A3). In a controller of your own: a 404 from the Hub is a 404 on the site; anything else is `report($e)` and a 503. A server
token reads drafts, so public pages show `status: published` only.

```php
try {
    $page = $this->content->getPage($path);
} catch (ContentException $e) {
    if ($e->isNotFound()) { abort(404); }   // also 404 `module_disabled`
    report($e);
    abort(503);
}
```

Verify: with a wrong `FSC_API_URL` locally a Hub page answers 503 (not 500); an unknown path answers 404.


### A4 handmatig: proxy, https and the redirect middleware in your own code

The package does the first two itself (A4); this is the code a site had before, and what an app sets itself to take precedence. A cookie session gave 502 "upstream sent too big header" on every form error.

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustProxies(at: '*');
    $middleware->web(prepend: [\FullStackStudio\Content\Laravel\RedirectMiddleware::class]);   // A7
})
```

```php
// app/Providers/AppServiceProvider.php
use Illuminate\Support\Facades\URL;

public function boot(): void
{
    if ($this->app->environment('production')) {
        URL::forceScheme('https');
    }
}
```

`.env`: `SESSION_DRIVER=file`, `APP_URL=https://...`. nginx in front of PHP-FPM: `fastcgi_buffer_size 32k; fastcgi_buffers 16 16k;` in the PHP
`location` and `large_client_header_buffers 4 16k;` in the `server` block (the `examples/laravel/docker/nginx.conf` has them).
Verify: `fsc:doctor` lines `SESSION_DRIVER`, `APP_URL`, `forceScheme`, `trustProxies`; `curl -sI -X POST https://<site>/content/forms/x` never shows
`Location: http://`.


### A6 handmatig: sitemap, robots, health and the catch-all

```php
// routes/web.php
use App\Http\Controllers\PageController;
use FullStackStudio\Content\Laravel\Robots;
use FullStackStudio\Content\Laravel\Sitemap;

Route::get('/sitemap.xml', fn () => Sitemap::response([
    'extra' => [['url' => url('/')], ['url' => url('/blog')], ['url' => url('/contact')]],   // your own routes; Hub pages and articles come by themselves
]));
Route::get('/robots.txt', fn () => Robots::response());   // `Disallow: /` while the project's robotsIndex is off (test site), else Allow + Sitemap

// ... your own routes, legal pages (A11) ...

Route::get('/{path}', [PageController::class, 'show'])->where('path', '.*');   // ALWAYS LAST: pages from the Hub
```

```php
// routes/api.php (the api group: no session, no CSRF, prefix /api)
Route::get('/health', fn () => response()->json(['ok' => true]));   // container HEALTHCHECK: no session, no cache, no Hub call
```

```php
// app/Http/Controllers/PageController.php
public function show(string $path): View
{
    $path = trim($path, '/');
    if ($path === '' || strlen($path) > 200) { abort(404); }
    try {
        $page = $this->content->getPage($path);          // by path; 404 when missing or unpublished
    } catch (ContentException $e) {
        if ($e->isNotFound()) { abort(404); }
        report($e);
        abort(503);
    }
    if (($page['status'] ?? 'published') !== 'published') { abort(404); }
    return view('page', ['page' => $page, 'path' => '/' . $path]);
}
```

- Delete `public/robots.txt` (and never add `public/sitemap.xml`): the web server serves a static file before Laravel sees the route.
- The home page: a Hub page with path `/` (`getPage('/')`), with your own fallback when it is missing (`examples/laravel` `PageController::home`).
- `Sitemap::response()` uses `canonicalOrigin` from the Hub's SEO settings (else the app origin); article paths follow the path template of the
  project's SEO settings, so your article route must match it (default `/blog/{slug}`).
- Keep every URL 1:1 with the Hub (and with the old site when rebuilding one, trailing slashes included); redirects for what disappears go in the
  Hub (A7), not in code.

Verify: `curl -s https://<site>/sitemap.xml | head -3` (XML), `curl -s https://<site>/robots.txt` (has `Sitemap:`), `curl -s https://<site>/api/health`
gives `{"ok":true}`, `curl -s -o /dev/null -w '%{http_code}' https://<site>/bestaat-niet` gives 404; `fsc:doctor` lines for each route.


### A7 handmatig: the redirect middleware

`RedirectMiddleware` first in the web group (snippet in A4 handmatig). It looks up GET/HEAD paths (skips `/api`, `/build`, `/storage`, `/_fsc` and files with an
extension), caches every answer (also "no redirect"), keeps the query string (utm, click ids) and pauses 15 s when the Hub is down.
Your own redirects (route redirects, `www` to apex) must keep the query string too (`$request->getQueryString()`; nginx `return 301
https://example.nl$request_uri;`). Verify: `fsc:doctor` line `RedirectMiddleware staat vooraan`; a redirect made in the Hub answers
`curl -sI https://<site>/oud?utm_source=x` with `Location: .../nieuw?utm_source=x`.


### A8 handmatig: the webhook route

The route registers itself when `FSC_WEBHOOK_SECRET` is set (A8). To register it yourself, for instance with another middleware group: set `FSC_WEBHOOK_ENABLED=false` and call
`Content::routes()` in a routes file (the route name is `content.webhook`). In the `web` group exempt it from CSRF: `$middleware->validateCsrfTokens(except: ['content/webhook']);`.

### A10 handmatig: your own cookie banner (consent contract)

The package has a default banner (A10). A site that sets `FSC_AUTO_CONSENT=false` builds its own on this contract: without a stored choice nothing that needs
consent runs (the owner's own `analytics`/`marketing`/`preferences` code, heatmaps, session replay, the consented browser id), so a site without a
banner silently loses all of that. The contract:

```js
const choice = { choice: 'custom', categories: ['analytics'], version: '1' };   // or { choice: 'all' } / { choice: 'none' }
localStorage.setItem('fsc-consent', JSON.stringify(choice));                    // later pages read this
window.dispatchEvent(new CustomEvent('fsc:consent', { detail: choice }));        // this page activates at once
```

**Hide the banner in the portal preview.** (The default banner does it by itself.) The page editor shows the page through the site itself (A17); the editor must see the page, not a
consent prompt, and a preview never records consent. The preview response has `data-fsc-preview` on `<html>` (and `window.fscPreviewMode`), so:

```css
html[data-fsc-preview] .consent { display: none !important; }   /* the class or id of your banner */
```

and start the banner script with `if (window.fscPreviewMode || document.documentElement.hasAttribute('data-fsc-preview')) return;`.
`fsc:doctor` warns when a banner exists but no view, CSS or JS mentions `data-fsc-preview` or `fscPreviewMode`.

Texts, labels, `policyUrl` and the offered categories come from the Hub (`$content->getConsentConfig()`, module `privacy`); record each choice as proof
through your own route (`$content->recordConsent($choice, ['clientIp' => ..., 'userAgent' => ...])`). A working pair to copy (style the classes
yourself):

`resources/views/partials/consent-banner.blade.php`: renders nothing when the config is unavailable; shows the banner when there is no stored choice
or the stored `version` differs from the Hub's; all / none / custom; writes `fsc-consent`, dispatches `fsc:consent`, posts to `/api/consent`; any link
with `data-fsc-consent-open` (footer "Cookie-instellingen") reopens it.

```blade
{{--
    Cookie banner on the consent contract of the package (AGENTS.md, "Cookiebanner"): texts and categories come from the Hub (module `privacy`),
    the choice goes to localStorage `fsc-consent` and the window event `fsc:consent` (consent-gated own code, heatmaps and replay start at once),
    and is recorded as proof through this site's POST /api/consent. Without the module (or with the Hub down) nothing renders and nothing that
    needs consent ever runs. A link with `data-fsc-consent-open` (footer "Cookie-instellingen") opens the banner again.
--}}
@php
    try {
        $consent = app(\FullStackStudio\Content\ContentClient::class)->getConsentConfig();
    } catch (\Throwable) {
        $consent = [];
    }
    $categoryLabels = ['analytics' => 'Statistieken', 'marketing' => 'Marketing', 'preferences' => 'Voorkeuren'];
    $nonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp
@if (($consent['bannerText'] ?? '') !== '')
    <div id="fsc-consent" class="consent" role="dialog" aria-labelledby="fsc-consent-title" data-version="{{ $consent['version'] ?? '1' }}" hidden>
        <p id="fsc-consent-title" class="consent__title">{{ $consent['bannerTitle'] ?? 'Cookies' }}</p>
        <p>
            {{ $consent['bannerText'] }}
            @if (! empty($consent['policyUrl']))
                <a href="{{ $consent['policyUrl'] }}">{{ $consent['policyLabel'] ?? 'Privacyverklaring' }}</a>
            @endif
        </p>
        <fieldset class="consent__choices" data-fsc-choices hidden>
            <label><input type="checkbox" checked disabled> Noodzakelijk</label>
            @foreach ($consent['categories'] ?? [] as $category)
                <label><input type="checkbox" value="{{ $category }}" data-fsc-category> {{ $categoryLabels[$category] ?? ucfirst($category) }}</label>
            @endforeach
        </fieldset>
        <div class="consent__buttons">
            <button type="button" data-fsc-choice="none">{{ $consent['rejectAllLabel'] ?? 'Alleen noodzakelijk' }}</button>
            <button type="button" data-fsc-customize>{{ $consent['customizeLabel'] ?? 'Instellen' }}</button>
            <button type="button" data-fsc-choice="custom" hidden>{{ $consent['saveLabel'] ?? 'Opslaan' }}</button>
            <button type="button" data-fsc-choice="all">{{ $consent['acceptAllLabel'] ?? 'Alles accepteren' }}</button>
        </div>
    </div>
    <script @if ($nonce) nonce="{{ $nonce }}" @endif>
        (() => {
            const box = document.getElementById('fsc-consent');
            const version = box.dataset.version;
            let stored = null;
            try { stored = JSON.parse(localStorage.getItem('fsc-consent') || 'null'); } catch (e) { stored = null; }
            if (!stored || stored.version !== version) box.hidden = false;

            const save = (choice) => {
                const categories = choice === 'custom'
                    ? [...box.querySelectorAll('[data-fsc-category]:checked')].map((input) => input.value)
                    : [];
                const detail = choice === 'custom' ? { choice, categories, version } : { choice, version };
                localStorage.setItem('fsc-consent', JSON.stringify(detail));
                window.dispatchEvent(new CustomEvent('fsc:consent', { detail }));
                box.hidden = true;
                fetch('/api/consent', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify(detail),
                    keepalive: true,
                }).catch(() => {});
            };

            box.querySelectorAll('[data-fsc-choice]').forEach((button) => button.addEventListener('click', () => save(button.dataset.fscChoice)));
            box.querySelector('[data-fsc-customize]').addEventListener('click', (event) => {
                box.querySelector('[data-fsc-choices]').hidden = false;
                box.querySelector('[data-fsc-choice="custom"]').hidden = false;
                event.currentTarget.hidden = true;
            });
            document.querySelectorAll('[data-fsc-consent-open]').forEach((link) => link.addEventListener('click', (event) => {
                event.preventDefault();
                box.hidden = false;
            }));
        })();
    </script>
@endif
```

`app/Http/Controllers/ConsentController.php`, routed in `routes/api.php` as `Route::post('/consent', ConsentController::class)->middleware('throttle:20,1');`:

```php
<?php

namespace App\Http\Controllers;

use FullStackStudio\Content\ContentClient;
use FullStackStudio\Content\ContentException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** `POST /api/consent`: records the visitor's cookie choice in the Hub as proof (no IP is stored there; it only counts for the rate limit). */
class ConsentController extends Controller
{
    public function __construct(private readonly ContentClient $content)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $input = $request->validate([
            'choice' => ['required', 'in:all,none,custom'],
            'categories' => ['array', 'max:10'],
            'categories.*' => ['string', 'max:40'],
            'version' => ['nullable', 'string', 'max:40'],
        ]);

        $body = ['choice' => $input['choice']];
        if ($input['choice'] === 'custom') {
            $body['categories'] = array_values($input['categories'] ?? []);
        }
        if (! empty($input['version'])) {
            $body['version'] = $input['version'];
        }

        try {
            $this->content->recordConsent($body, [
                'clientIp' => $request->header('cf-connecting-ip') ?: $request->ip(),
                'userAgent' => (string) $request->userAgent(),
            ]);
        } catch (ContentException $e) {
            // The choice already works in the browser; a failed proof is not the visitor's problem.
            if (! $e->isRateLimited() && $e->status() !== 400 && $e->status() !== 404) {
                report($e);
            }
        }

        return response()->json(['ok' => true], 202);
    }
}
```

Rules: no cookie for the choice (localStorage only, the server always renders the same HTML); do not name heatmaps or replay in the banner (the
privacy statement does); bump `version` in the Hub when texts or categories change. More detail: "Cookiebanner: the consent contract" below.
Verify: `fsc:doctor` line `Cookiebanner gevonden`; in a private window the banner shows; after "Alleen noodzakelijk" no `recorder.js` request and
no consent-gated `<script>` runs; after "Alles accepteren" they do; `localStorage['fsc-consent']` holds the choice.


### A11 handmatig: a legal controller of your own

The package serves the legal texts (A11). This is the controller a site had before: `Route::get('/privacyverklaring', [LegalController::class, 'privacy'])->name('privacy');`, routed before the
catch-all, which tries the legal document first and falls back to a Hub page with the same path:

```php
<?php

namespace App\Http\Controllers;

use FullStackStudio\Content\ContentClient;
use FullStackStudio\Content\ContentException;
use Illuminate\Contracts\View\View;

/**
 * Legal texts from the Hub (module `legal`): the current version of a document kind. Without the module (or before a version is in force)
 * the same path falls back to an ordinary page from the Hub, so the owner can also keep the text as a page.
 */
class LegalController extends Controller
{
    public function __construct(private readonly ContentClient $content)
    {
    }

    public function privacy(): View
    {
        return $this->show('privacy_statement', 'privacyverklaring');
    }

    private function show(string $kind, string $path): View
    {
        try {
            $document = $this->content->legal->get($kind);

            return view('legal', ['document' => $document, 'path' => '/' . $path]);
        } catch (ContentException $e) {
            if (! $e->isNotFound()) {
                report($e);
                abort(503);
            }
        }

        try {
            $page = $this->content->getPage($path);
        } catch (ContentException $e) {
            if ($e->isNotFound()) {
                abort(404);
            }
            report($e);
            abort(503);
        }

        return view('page', ['page' => $page, 'path' => '/' . $path]);
    }
}
```

`resources/views/legal.blade.php` extends the layout and prints `<h1>{{ $document['title'] }}</h1>` and
`<x-content::article-body :html="$document['bodyHtml'] ?? null" />`; give the layout's meta a title for it
(`@elseif (isset($document)) <x-content::meta :page="['title' => $document['title'] ?? null]" :path="$path ?? null" />`).


### A12 handmatig: error pages of your own

- `resources/views/errors/404.blade.php` in the site's style (the package's default 404 does this for you, A12): `@extends('layouts.app', ['fscStatus' => 404])` (the layout passes it to
  `<x-content::analytics :status>`, so the native tracker counts a 404). That is the **404 hook**: the tracker then sends one `not_found` event per
  page load with the scrubbed `path` and the `referrer_host` (never a query or a full referrer URL), no consent needed, so the Hub can list broken
  links. An equivalent marker works too: `data-fsa-404` on `<html>` or `<body>` of the 404 view (when the layout cannot take a variable). Keep the
  real HTTP status 404 (`abort(404)`), never render the error view with a 200.
- `resources/views/errors/503.blade.php` **standalone**: plain HTML with `<meta name="robots" content="noindex">`, no layout and no `content::`
  components. A 503 usually means the Hub is unreachable; a layout would call it again and wait for its timeouts.
- `APP_DEBUG=false` in production: no stack traces.

Verify: `fsc:doctor` lines `errors/404`, `errors/404 meldt zich bij de tracker` (`LET OP` when the view has neither `fscStatus`, `status="404"` nor
`data-fsa-404`) and `errors/503`; `curl -s -o /dev/null -w '%{http_code}' https://<site>/bestaat-niet` is 404 and shows your page, and
`curl -s https://<site>/bestaat-niet | grep -c 'data-status="404"\|data-fsa-404'` is at least 1.


## Als de module X aanstaat

Which modules are on: `php artisan fsc:doctor --online` (line `Modules aan:`) or `$content->getProject()['modules']`. A module that is off answers
404 `module_disabled` (`isNotFound()` is true). Each section: what to build, where, how to verify. Modules without a section (`email`, `webhooks`,
`customers`, `invoicing` for staff use) need nothing on a public site.

### `site` (site standards) and `seo`

Nothing to build: `<x-content::head />` (A5) reads them, and the sitemap, robots.txt and article URLs follow them (A6). Make sure `canonicalOrigin` in the SEO settings is the live https origin
and the article path template is the URL scheme you want (the package serves articles on it). Verify: `fsc:doctor --online` line `canonicalOrigin`; `curl -s https://<site>/ | grep -E
'og:title|rel="canonical"|application/ld\+json'`.

### Site settings (no module, any site that needs values the customer fills in)

Use this when the site needs a value that is not content and changes without a deploy: an API key (Google Maps, a form service), a phone number, opening
hours, a banner text, a link. The builder **defines** the settings in code; the customer **fills them in** in the FullStack Studio portal. There is no module
and no scope: any server token of the project works, and a project without definitions shows nothing.

1. **Define** them in `content-settings.json` in the root of the site (in git, next to the code that uses the keys):

   ```json
   {
     "settings": [
       { "key": "opening_hours", "title": "Openingstijden", "type": "hours", "group": "Contact", "sortOrder": 10, "public": true },
       { "key": "contact_phone", "title": "Telefoonnummer", "description": "Wordt in de footer getoond.", "type": "phone", "required": true },
       { "key": "banner_text", "title": "Actiebanner", "type": "text", "config": { "maxLength": 120 }, "default": "" },
       { "key": "layout", "title": "Opmaak", "type": "select", "config": { "options": [{ "value": "light", "label": "Licht" }, { "value": "dark", "label": "Donker" }] }, "default": "light" },
       { "key": "maps_api_key", "title": "Google Maps-sleutel", "type": "text", "secret": true, "required": true }
     ]
   }
   ```

   Fields: `key` (`^[a-z][a-z0-9_]{0,63}$`, unique), `title` (1 to 120), `type` (`text`, `textarea`, `number`, `boolean`, `select`, `date`, `time`, `url`, `email`,
   `phone`, `color`, `hours`), and optional `description` (500), `config`, `required`, `default`, `group` (60), `sortOrder` (-10000 to 10000), `secret`, `public`.
   Type config: `text`/`textarea` `maxLength`; `number` `min`, `max`, `integer`; `select` `options` (`[{ "value", "label" }]`, 1 to 100, values unique). No regex.
   A **secret** is stored encrypted and can never be read back in the portal; only `text`, `textarea` and `url` can be secret, it has no default and can never be
   `public`. `public: true` lets a publishable token read it; a server token reads everything. At most 200 definitions per project.

2. **Synchronise** them: `php artisan fsc:settings sync` (`--dry-run` shows what would change, `--prune` also removes definitions, and their values, that are no
   longer in the file, and asks for confirmation unless `--force` or `--no-interaction`; `--file=` or `FSC_SETTINGS_FILE` / `content.settings_file` use another
   path). Syncing is additive by default and idempotent. Changing `secret` clears the stored value; changing `type` or the options clears it only when it is no longer valid
   (listed as `Waarde gewist`). A real sync first does a dry run: when the customer would lose a filled-in value (`wouldClear`: type, secret, options, `maxLength` or `min`/`max` changed,
   or `--prune` of a setting that has a value) it writes **nothing**, names the keys and exits 1. Only a conscious run with `php artisan fsc:settings sync --allow-clear` goes through;
   **never put `--allow-clear` in the entrypoint**. The keys `constructor`, `prototype` and `__proto__` are refused, and a number (`min`, `max`, `default`) may not exceed 2^53.
   Run it yourself while developing, and in the entrypoint of the image **after** `config:cache`, soft-failing so a Hub outage never blocks the start:

   ```sh
   php artisan config:cache
   php artisan fsc:settings sync || true
   ```

   The command exits 1 when the file is invalid or the Hub is unreachable (a warning, nothing changes); no file is a message and exit 0.

3. **Read** them on the server:

   ```php
   use FullStackStudio\Content\Laravel\Facades\Content;
   use FullStackStudio\Content\Modules\Settings;

   $phone = Content::setting('contact_phone', '');              // effective value: the customer's value, else the default, else $default
   $all = $content->settings->all();                            // key => value, null where there is none
   $content->settings->has('banner_text');                      // a value that is not null
   $content->settings->missing();                               // required keys without a value yet
   $lines = Settings::hoursLines(Content::setting('opening_hours') ?? [], app()->getLocale());  // ['Maandag 09:00 - 17:00, 18:00 - 21:00', ..., 'Zondag gesloten']
   ```

   `hours` values are `{ "mo": [{ "from": "09:00", "to": "17:00" }], ..., "su": [] }` (`mo tu we th fr sa su`, at most 3 blocks per day); `hoursLines()` turns them into one
   display line per day (`nl`, or `en`) and gives `[]` for anything that is not that shape. `Content::setting()` never throws (it gives the last known value or `$default`);
   `$content->settings->all()/get()` throw a `ContentException` only for 401, 403 and 429 (token, scope, rate limit), not for an outage.

Rules:

- **Secrets stay on the server.** A secret comes back in plain text to a server token. Never put one in a view, a JSON response, a log line, an exception message or the
  browser; use it in a server-side call. Ask for a public setting (`public: true`, not secret) when the browser needs the value.
- Reads are cached under the tag `content:settings` and cleared by the webhook event `settings.updated` (A8), so a change in the portal shows within seconds. The cache item is
  sealed with AES-256-GCM under a key derived from the token, so a cache file without the token reveals nothing. Do not copy the answer into your own cache.
- The keys are part of your code: keep `content-settings.json` and the code that reads the keys in one commit. A required key the customer has not filled in yet is normal after
  a launch: the site must work with the default or `null` (`php artisan fsc:doctor --online` lists them as `LET OP`).
- Use `Content::setting()` / `$content->settings`, not a self-made `file_get_contents` of the JSON file: the file holds definitions, never values.
- **Scopes.** The server token needs `settings:read` to read secrets and `settings:define` to run `fsc:settings sync`. New server tokens have both by default; without
  `settings:read` the site only reads the non-secret values (secret keys are absent from the answer, also from `missing`), and without `settings:define` the sync fails with
  `insufficient_scope` (give the token the scope in the portal). A publishable token only reads the `public` fields.
- **Outage.** Every successful read also stores a second sealed copy (own cache key, 30 days, not cleared by `settings.updated`). When the Hub does not answer (network error,
  timeout, 5xx) or has no settings route yet (404), the SDK returns that last known copy, and empty settings without one: a Hub outage never breaks a page. It logs one line per five
  minutes (error code only, never a value). 401, 403 and 429 still throw a `ContentException`. `cache => false` skips the copy (a deliberate live read).

Verify: `php artisan fsc:settings sync --dry-run` lists nothing unexpected; `php artisan fsc:doctor` is `OK content-settings.json is geldig`; `--online` shows no `LET OP` about
keys the Hub does not know ("draai `php artisan fsc:settings sync`").

### `pages`

Nothing to build: every Hub page opens at its path through the package's content route, in the layout of A5, the blocks inside `content.auto.wrap` (A6, A18).
Only a page that is the site's own design (home, landing page, contact) gets a route of its own. Another look for Hub pages: publish `content-site-page`
(`resources/views/vendor/content/site/page.blade.php`, "Overschrijven"); a template of your own renders the blocks with

```blade
<x-content::page-blocks :blocks="$page['blocks'] ?? []" :media="$page['media'] ?? null" wrap="wrap" />
```

`wrap` is the class list of the site's content container (A18); the default block views are styled out of the box, no publish step.

Every block type with a view renders: the SDK has no type list, a block renders when `views[type]`, `config('content.blocks.<type>')` or the
package view `content::blocks.<type>` exists, and is skipped otherwise (so a new Hub block type appears once the site or a newer SDK has a view).
`articleList` (published articles as cards, linked through the SEO `articlePathTemplate`) and `legalDocument` (the current version of `kind`,
module `legal`) have default views that fetch through the cached client and render nothing on an error; your own view for either keeps winning.
The portal previews pages through this site (A17). Verify: a published Hub page opens at its path; a draft is 404.

**Module blocks (0.28).** The page builder offers a block only while its module is on; the site renders it with a default view of the SDK,
no site code needed. Each view reads through the tag cached client (the webhook clears it), renders NOTHING on a Hub error, with the module
off, when the referenced item is gone or the list is empty, and logs that once (`[fullstackstudio/content] The X block renders nothing`).
Markup uses `fsc-*` classes; the default views are styled out of the box (inline, mobile first, inherit the site's fonts and colours, themable with `--fsc-*` variables, see A18).

| Block | Shows | Links to |
|---|---|---|
| `eventList` (Agenda) | upcoming published events: cover (when the event has one), date, title, time, location, price or "Gratis"; `emptyText` when nothing is planned | `content.links.event`, else the Hub registration page (`registrationUrl`) |
| `event` (Evenement) | one event (`eventRef`): cover (when it has one), optional description, button `ctaLabel` while registering is open | same as `eventList` |
| `appointmentBooking` (Afspraak maken) | heading, text, button `ctaLabel` (all services, or `serviceId`) | `content.links.booking`, else the Hub booking page (`bookingPageUrl`, when it is on), else nothing |
| `faq` (Veelgestelde vragen) | published questions as `<details>` (optional `categoryId` = slug, `limit`), FAQPage JSON-LD with the nonce when `structuredData` | |
| `productList` (Producten) | active products as cards: photo, name, summary, price (optional `category` = slug) | `content.links.product`, else the product path from the Hub sitemap (products `pathTemplate`), else `/producten/{slug}` |
| `newsletterSignup` (Nieuwsbrief aanmelden) | heading, text, e-mail field and button `buttonLabel` (optional `listId`) | posts to `POST /content/newsletter` (route `content.newsletter`) |

Site config (`config/content.php` or env; same-site paths only, a full URL is ignored):

```php
'links' => [
    'event' => '/evenementen/{slug}',     // FSC_LINK_EVENT; null = the Hub page /e/i/<project>/<event>
    'booking' => '/afspraak/{service}',   // FSC_LINK_BOOKING; '{service}' = the block's service id, else ?service=<id> is added
    'product' => '/winkel/{slug}',        // FSC_LINK_PRODUCT; null = the path the Hub publishes for the product
],
'timezone' => 'Europe/Amsterdam',         // FSC_TIMEZONE: dates and times of events; the language is the app locale
```

The newsletter route is on by default (`content.newsletter.enabled`, `FSC_NEWSLETTER_ENABLED`; `web` middleware for session and CSRF): it checks
the address and a honeypot, allows 10 tries per visitor IP per minute (`content.newsletter.rate_limit`), subscribes with the visitor IP
(`content.newsletter.ip_header`, default `cf-connecting-ip`; trust that header only behind Cloudflare, where it is overwritten on every
request: a site reached directly could be sent any value, which only shifts the per-IP rate limit, so set the header to null when the site
is not behind Cloudflare) and redirects back to the block with a Dutch message; the Hub mails the confirmation
(double opt-in) and answers the same for a known address. The block's list id travels encrypted with `APP_KEY`, so a visitor cannot change it.
Turnstile is not used: the Hub's subscribe call has no Turnstile check. Without the route the block renders nothing. In the portal preview the
form is disabled. Test it ONLY in a test project with the notification recipients on `info@fullstackstudio.nl`.

Override a block as any other: `config(['content.blocks.faq' => 'blocks.faq'])`, the `views` prop, or
`resources/views/vendor/content/blocks/<type>.blade.php`. The data helpers are `@internal` (`Laravel\ModuleBlockData`); a site view usually reads
`$content->events`, `->faq`, ... itself.

**HTML-code block (`html`, 0.28).** Code for a widget or embed (a booking widget, a map, a review badge): `{name, html (max 20,000
characters), consent (default marketing), isolate (default true)}`. The SDK never sanitizes or rewrites the code (only the page nonce goes on its
`<script>` and `<style>` tags); it isolates and gates it instead:

- `isolate` anything but `false` (the default; customer admins may add only these): an `<iframe sandbox="allow-scripts allow-popups allow-forms
  allow-popups-to-escape-sandbox">` WITHOUT `allow-same-origin`, whose `src` is the site route `GET /_fsc/h/{pageId}/{block}`
  (`content.html_blocks.path`, always on, no session or cookies). That route reads the published page through the cached client and serves the
  block's code as its own document with its own CSP (see A13), `X-Robots-Tag: noindex` and the cache header of published pages; an unknown,
  unpublished, inline or non-html block is a 404. The code runs in an opaque origin and cannot read the site's cookies, storage or DOM (member
  and shop sessions stay out of reach); it never gets the page nonce. The frame is `loading="lazy"`, full width, and takes its height from the
  content: a reporter inside posts it, and the page's sizer (printed once, with the nonce) resizes only the frame whose `contentWindow` sent the
  message, only from origin `null`, with damping (the same growth step five times in a row stops growth until it shrinks; at most 4000 px per
  second). The page must have been fetched with `$content->getPage()` in the request (as every page controller does): that is how the block
  knows its page; otherwise it renders nothing (logged once). Code that needs top navigation or the site's cookies does not work isolated, by
  design.
- `isolate: false` (FullStack Studio staff only, enforced by the Hub): printed in place like a `site` snippet, with full access to the page.
- `consent` other than `necessary`: the block is an inert `<template data-fsc-code data-consent>` with a neutral placeholder ("Deze inhoud
  verschijnt zodra je cookies voor marketing accepteert.") until the visitor accepts that category through the cookie banner (A10: the
  banner must send `fsc:consent` or store `fsc-consent`). The SDK prints the same idempotent consent loader as the snippets once per page; it
  activates the template and removes the placeholder. A site without a banner never shows consent-gated blocks.
- CSP: see A13 (`siteCspMerge()` after rendering covers it per page).
- Portal preview: always isolated (also `isolate: false`) as a `srcdoc` frame (unsaved blocks have no route), consent still applies; the portal
  can grant categories inside the preview frame with the message `{ns: 'fsc-preview', v: 1, type: 'consent', categories: [...]}` (nothing is
  stored; withdrawing a category needs a reload of the preview, since code that ran cannot be unloaded).

Verify: a page with a YouTube iframe in an `html` block with consent `marketing` shows the placeholder, and the video after accepting
marketing cookies; `curl -sI https://<site>/_fsc/h/<pageId>/<blockId>` shows the `sandbox` CSP and `X-Robots-Tag: noindex`; with a CSP, the
console shows no CSP errors; in the browser console of the frame `document.cookie` is empty and `parent.document` throws.

### `articles`

Nothing to build: the list (`/blog`), the detail (`/blog/{slug}`, the SEO `articlePathTemplate`) and the category lists (`/blog/categorie/{slug}`) come with the package and are in the
sitemap. Another look: publish `content-site-article`, `content-site-articles` or `content-site-category` ("Overschrijven"). Recipe for your own markup: "Articles and categories"
below. Verify: the article URL in `/sitemap.xml` opens; `<link rel="canonical">` on it is that URL.

### `media`

`<x-content::image :media="$media" sizes="..." />` for every Hub image (responsive variants, never upscaled); `:eager="true"` only for the LCP image.
Recipe: "Media and images". Verify: `<img srcset=` in the HTML.

### `forms`

A9. Use the form keys from the Hub (`<x-content::form form-key="...">`). Verify as in A9.

### `redirects`

A7. Nothing else.

### `analytics`

A5 (`<x-content::scripts />` prints the trackers), A10 (banner), A11 (privacy sentence). Webshop and appointments also fire conversion events (sections below).
Full checklist: "Analytics" in the recipes. Verify: `curl -s https://<site>/ | grep -E '_fsc/a/(fsc|fsa|script)\.js'` and in the browser
network tab `POST /_fsc/a/api/send` (Umami) or `POST /_fsc/a/e` (native) answers 200/202 on a page view.

### `errors`

A5 (`<x-content::head />` prints the reporter); the server token needs scope `errors:read`; the image passes the Git SHA as `FSS_RELEASE`. Verify: `curl -s
https://<site>/_fsc/e/reporter.js | head -c 80` returns JavaScript. Recipe: "Error monitoring".

### `privacy`

Supplies the banner texts and categories (A10) and stores the proof (`GET`/`POST /api/v1/consent`, scope `privacy:consent`). Set `policyUrl` in the
Hub to the privacy statement path. While the module is off the banner partial renders nothing and nothing consent-gated ever runs (privacy-safe, but
heatmaps, replay and the owner's marketing code stay off): ask for it to be switched on for every site with such code. Verify: the banner shows the
Hub's texts.

### `legal`

A11: the package serves each document kind in force on its path (`content.auto.legal_paths`; `$content->legal->list()` lists the kinds). Never hard-code a legal text. At checkout or registration record acceptance with
`$content->legal->accept([...])`. Verify: each legal URL answers 200 and shows the current version.

### `search`

A search page (for example `GET /zoeken?q=`) that calls `$content->search(['q' => $q], ['clientIp' => $ip])` and links each hit to its URL. Mark it
`noindex`. Verify: a known word returns hits.

### `faq`

`$content->faq->list()` (categories and items) on a FAQ page or in a section, or the page builder block `faq` (section `pages`, no code). Verify:
the FAQ texts of the Hub appear.

### `newsletter`

A subscribe form posting to your own route that calls `$content->newsletter->subscribe(['email' => ..., ...], ['clientIp' => $ip])` (double opt-in:
the Hub mails the confirmation; it answers the same for a known address, so show one neutral success message). Optional own pages for
`confirmUrl`/`unsubscribeUrl` (then `confirm($token)` / `unsubscribe($token)`, both via POST); without them the Hub's hosted pages are used.
Click links in campaign mails need no code (A14) but do need the privacy sentence (A11). The page builder block `newsletterSignup` (section
`pages`) is such a form with the SDK's own route. Verify: subscribing (test project only) shows the message and the Hub lists a pending subscriber.

### `members`

Login, logout, register, password reset and an account page (README "Members"; `examples/laravel` `MemberController`). Keep the member session token in
an httpOnly, Secure, SameSite=Lax cookie, never in a URL or the page. Recognition (`fsi_rec`) is automatic when Intelligence recognition is on
(section "Member recognition"); add its privacy sentence. Verify: login sets your session cookie (HttpOnly), logout removes it, a wrong password shows an error, no 502.

**Set both mail links in the Hub before anyone signs up.** The Hub mails the confirmation and reset links; it needs to know where they go on
the site (Hub, project, module Leden, or `set_project_modules`): `verifyUrl` = `https://<site>/<confirm page>?token={token}` and `resetUrl` =
`https://<site>/<reset page>?token={token}` (https, `{token}` is replaced by the token). Email confirmation (`requireEmailVerification`) is ON by
default: without `verifyUrl` the Hub refuses EVERY sign-up with `409 conflict` ("no verifyUrl is configured"), for every address; without
`resetUrl` "forgot password" fails and a second sign-up of an existing member gets no reset link. Build both pages first (they read `token`
from the query and post it with the password to `verifyEmail` / `resetPassword`), then set the links. `fsc:doctor --online` says `FOUT` when
one is missing and `LET OP` when one does not land on an own GET route of this site (gammity.com, December 2026: module on with an empty
config, no member could ever register).

### Webshop (`products`, `orders`, `payments`, `discounts`, `shipping`, `returns`, `reviews`, `downloads`)

Product list and detail, cart, checkout and a thank-you page (README "Webshop": `cart->applyCode`, `orders->place` with `expectedTotalCents`,
`payments->startForOrder`, redirect to `payment.checkoutUrl`; keep `accessToken` out of URLs). With `analytics` on, place the conversion markers:
`<x-content::begin-checkout>` on the checkout page and `<x-content::purchase :order="$order" />` on the thank-you page ("Conversion events").
Product search with filters (search field with a list while typing, results page with categories, price, stock, offers and specifications): "Product search". Optional "Misschien ook interessant": `$content->products->recommendedProducts($pid, 4)` ("Recommended products"). The page builder block
`productList` links to `content.links.product` or the Hub's product path: keep that route working. Verify: a test order in a test
project reaches the payment provider's test checkout; the thank-you page fires `purchase` once.

**Choosing a payment method (optional).** `$content->payments->methods()` returns `[{id, label}]`: exactly what a start would accept now (the provider is
not named; not cached). Pass the source as second argument when you know it (`methods([], 'order')`, also `invoice`, `appointment`, `form_submission`,
`event_registration`): a project can route each source to another provider. Show them only when the owner wants the buyer to choose on the site, then pass the chosen
`id` as the last argument: `payments->startForOrder($order, [], $method)` or `payments->start($input, [], $method)`. Without it the provider shows its
own method page, so do nothing unless asked. An id that is not offered throws a `ContentException` with `errorCode()` `payment_method_unavailable` (HTTP 409, nothing created): reload
`methods()` and let the buyer choose again; never hard-code ids. `payments->list([...])` lists all payments of the project over every source (filters
`status`, `subject`, `view`, `from`, `to`, `q`, `page`, `limit`; never names the payer), for server-side overviews only. Needs a Hub that serves these routes.

### `appointments`

A booking page (`appointments->services`, `availability`, `book`) and a confirmation; with `analytics` on `<x-content::appointment-booked
:service :reference page="/afspraak-maken" />` on the confirmation. Without an own booking page, the page builder block `appointmentBooking` links
to the Hub's booking page (`$content->appointments->bookingPageUrl()`, switched on in the Hub); with one, set `content.links.booking`. Verify:
free times load; a booking in a test project shows the confirmation.

### `events`

An event has an optional cover image (`cover`: `{id, url, contentType, alt, width, height}` with an absolute `url`, or `null`; set with `coverMediaId`
on `create()`/`update()`): show it with `<x-content::image :media="$event['cover']" />`.
Event list and detail with registration (`$content->events`; print `descriptionHtml` through `<x-content::article-body>`, the block view
also runs it through the strict `StrictHtml::sanitize()`), or only the page builder blocks `eventList` and `event`, which then link to the
Hub's registration page (`registrationUrl`). With an own event page, set `content.links.event` (for example `/evenementen/{slug}`).
`events->list()`/`get()` are not cached unless you pass `['cache' => true]` (tag `content:events`, cleared by every `event.*` webhook).
Verify: a published event shows; registration in a test project succeeds.

### `tickets`

A support form or a member area that creates tickets (`$content->tickets->create(..., ['files' => [...], 'idempotencyKey' => ..., 'clientIp' => ...])`).
Verify: a test ticket appears in the Hub (test project only).

### `chatbot`

The widget on every page where the bot should be, with a publishable token (`fsc_pub_...`, scope `chat:converse`, the site's origin in its
`allowedOrigins`). A publishable token may be in the page; read it via `config()` (for example `config('services.fsc.publishable_token')` filled
from `FSC_PUBLISHABLE_TOKEN` in `config/services.php`), never `env()` in a view.

```blade
<script src="https://hub.fullstackstudio.nl/widget/chat.v1.js" defer></script>
<fsc-chat token="{{ config('services.fsc.publishable_token') }}" lang="nl" @if (config('content.intelligence.enabled')) open-url="/_fsc/i/chat" @endif></fsc-chat>
```

Set `siteOrigins` in the bot settings to the site's origin (else links in answers stay text). Logged-in members: `window.FscChat?.init({ memberSession })`
from a server route of yours. Verify: the bubble opens and answers; with Intelligence on the network tab shows `POST /_fsc/i/chat`.

### `intelligence` (paid add-on, off by default)

Only when FullStack Studio switched it on for the project. `.env`: `FSC_INTELLIGENCE_ENABLED=true`, `FSC_INTELLIGENCE_EXCLUDE_IPS` (A15); for slots
also `FSC_INTELLIGENCE_PERSONALIZATION=true`. Then, as the project needs: personalisation slots (`<x-content::slot>`), chat `open-url` (above),
member recognition (automatic), newsletter click links (automatic), recommended products, and `content.devmode.portal_url` for the dev panel. Add the
privacy sentences (A11). Recipes: "FullStack Intelligence" and its subsections. Verify: `POST /_fsc/i/me` answers JSON; with consent the
`fsa_pid` cookie exists; a page with a slot sends `Cache-Control: private, no-cache` when a variant was decided.

### Account data via the chat (only for a site with its own customer portal)

Only when the site runs its own customer login with invoices, tickets or services. Build the signed provider route of "Accountgegevens via de chat"
below and the session handle cookie `fsi_sess`; add the privacy sentence. A brochure site skips this.

### Own admin panel of the site (only for a site with its own `/admin`)

Only when the site has its OWN admin panel for advanced work (a custom dashboard, an import tool) that the customer should reach from the
FullStack Studio portal with one click. A brochure site skips this. How it works: the Hub admin (module `site`, "Website-standaarden") gets the
panel URL in "Beheerpaneel van de site" (or MCP `set_project_modules` with the whole `site` config plus `adminPanel: {url, label?}`; https,
max 500 characters, label max 40, default "Beheerpaneel"). The portal then shows the link; a click sends the user to
`https://<site>/_fsc/admin-sso?t=<single-use token>` (60 s, once, only this project's server token can redeem it). The SDK route redeems
it and calls YOUR handler; the SDK never creates a user or a session itself.

Register exactly one handler in a service provider (`AppServiceProvider::boot()`). Link the panel's users to the portal user by `userId`
(store it once, e.g. in a `fss_portal_user_id` column) or by the `email`, which the portal confirmed; never by name:

```php
use FullStackStudio\Content\AdminSsoLogin;
use FullStackStudio\Content\Laravel\Facades\Content;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

Content::adminSso(function (AdminSsoLogin $login, Request $request) {
    // Only the owner and admins of the customer's team. A plain member (or anyone you do not know) gets the "no access" page.
    if (! $login->isManager()) {
        return null;
    }

    // Your own users: first the portal user id you stored, else the confirmed email address. Create nothing you did not plan for.
    $user = \App\Models\User::where('is_admin', true)
        ->where(fn ($query) => $query->where('fss_portal_user_id', $login->userId)->orWhere('email', $login->email))
        ->first();

    if ($user === null) {
        return null;
    }

    // A new session for this login: drop whatever session the browser had (another user, or an attacker's, see below).
    $request->session()->invalidate();
    Auth::login($user);
    $request->session()->regenerate();

    return redirect($login->redirectTo);
});
```

`AdminSsoLogin` (readonly): `userId`, `email` (lower case, confirmed by the portal), `name`, `role` (`owner`|`admin`|`member` in the
customer's team), `customerId`, `customerName`, `impersonatedBy` (the FullStack Studio staff member's name during "log in as customer",
else null; show a banner or log it), `redirectTo` (the panel URL, same origin as the site), `issuedAt`; helpers `isManager()`,
`isImpersonated()`. Return a response (normally `redirect($login->redirectTo)`); `null` or `false` shows the neutral 403 "Je hebt geen
toegang tot het beheerpaneel van deze site."

What the route does without you: 404 without a handler (no Hub call); the neutral 403 "Deze inloglink is verlopen of al gebruikt. Open het
beheerpaneel opnieuw vanuit het portaal." for an unknown, used, expired or malformed token; 503 when the Hub cannot be reached; a neutral 500
when your handler throws (the error is reported, without the token); 429 above 20 attempts per visitor IP per minute. Every answer has
`Cache-Control: no-store`, `Referrer-Policy: no-referrer` and `X-Robots-Tag: noindex`. The token is taken out of the request before anything
runs (query, `QUERY_STRING`, `REQUEST_URI`), so it is not in `$request->fullUrl()`, the session's `_previous.url` or the SDK's error reports.
Access logs in front of PHP (nginx, Cloudflare) do see it: that is accepted, because it works 60 seconds and only once. If the site sends
errors to its own Sentry, scrub the `t` query parameter of `/_fsc/admin-sso` there too. The route runs in the `web` group (session
available), is registered before your routes (a catch-all does not shadow it) and is skipped by the Hub redirects; do not add your own route on
`/_fsc/admin-sso`. Switch it off with `FSC_AUTO_ADMIN_SSO=false`.

Login CSRF, and why it is accepted: someone who gets hold of an unused link (it is in their own browser for a moment) can send it to someone
else; whoever opens it first is logged in as the person the link was made for. Because a link is only made for a logged-in portal user of the
same customer, the worst case is that a colleague of that customer ends up logged in as the sender, in the sender's own panel account (the
sender gains nothing they did not have). That is why the handler must start a fresh session (`invalidate()` + `regenerate()` above) and link
the account by `userId` or the confirmed email, never by something the browser sends. Show who is logged in on every panel page, so a
wrong account is noticed.

Verify: `fsc:doctor --online` says `OK` "Beheerpaneel: <url> met handler Content::adminSso()" (`FOUT` when the Hub has a panel and the site no
handler: the portal link would end in a 404); open the link from the portal as owner (logged in, on the panel) and as member (403 page);
open the same link twice (second time the 403 "verlopen of al gebruikt").

### Meertalige site (project `locales` has more than one language)

The languages of a site are the ones FullStack Studio enabled for the project in the Hub (`GET /api/v1/project` → `locales`, default
first). Content can only exist in those languages (the Hub answers `422` otherwise). The SDK follows that list everywhere:

- `Content::urls()->locales()` is the list, `->multilingual()` is true with two or more. Only an enabled, non-default language gets a path
  prefix (`/en/...`); the default language and every language that is not enabled get none. A single-language site never has prefixes.
- `PathResolver` (out of the box site) strips only an enabled, non-default prefix; on a single-language site `/en/x` is just a path.
- `<x-content::head :page="$page" />` prints hreflang (self, the published translations in enabled languages, `x-default`) only on a
  multilingual site and only when there are two or more versions. The automatic `sitemap.xml` leaves out entries in a language that is not enabled.
- Form texts follow the language of the Hub page being rendered (also `en`), see `FSC_FORMS_LOCALE`.
- **Content language of the request.** `Content::setLocale('en')` / `Content::locale()` (`ContentClient::setLocale()`, `locale()`, `withLocale()` for a copy);
  `PathResolver` sets it on every page request. Once the project has two or more enabled languages, the reads of the cookie banner (`getConsentConfig()`), the SEO
  settings (`getSeo()`) and forms (`getForm()`) ask the Hub for that language by themselves (`?locale=`); `['locale' => 'nl']` in the call options overrides it. On a single-language
  project nothing is sent, so requests and cache keys are the ones of a site without this feature. A Hub older than this feature ignores the parameter. On your own routes (no
  `PathResolver`) call `Content::setLocale($locale)` once per request. PHP-FPM keeps it per request; under Octane set it on every request.
- `<x-content::form>` shows `optionLabels` (the Hub's labels of a select's options, same order) as the visible text and keeps `options` as the submitted value; without `optionLabels` the
  options are shown. On a multilingual project the form carries the language of its page in a hidden field, so the submit (a separate request) answers in it too.
- The banner prints the Hub's resolved texts; its own strings (`resources/lang/{nl,en}/content.php`, `__('content::content.consent.<key>')`) fill in only what the Hub does not send (category
  names, "altijd aan", fallbacks). Override them with `php artisan vendor:publish --tag=content-lang` (`lang/vendor/content`).
- **The visitor's language in the modules** (batch 2). With the same rule as above (two or more enabled languages, the language is enabled, `['locale' => 'en']` in the call options wins),
  the reads `events->list()` / `events->get()`, `appointments->services()` / `service()` / `bookingPageUrl()` and `newsletter->lists->list()` / `get()` send `?locale=` themselves: texts come
  in that language (with a per-field fallback in the Hub) and every event, service and list has `locale` and `availableLocales`. The writes `events->register()`, `appointments->book()`,
  `newsletter->subscribe()`, `members->register()` and `tickets->create()` put `locale` in the body (an own `locale` in the input wins, then `['locale' => ...]` in the options, then the
  client's language); the Hub stores it and writes every later mail to that visitor in it (confirmation, reminder, reset, ticket reply). Nothing is added on a single-language project, so
  those requests are byte-identical to before. `Content::urls()->visitorLink($hubUrl, $locale)` adds `lang=<locale>` to a link to a Hub hosted visitor page (booking page, event registration,
  ticket page, newsletter and member pages) for a non-default enabled language; the page blocks do it for you (`registrationUrl`, `bookingPageUrl`), and `->localize($path, $locale)` gives a
  site path its locale prefix. On your own routes call `Content::setLocale($locale)` first, and for a form that posts to your own route carry the language in a hidden field and call
  `Content::withLocale($posted)` after checking it against `Content::enabledLocales()` (the `newsletterSignup` block and its route do this with `_fsc_locale`).
- **Events in the site's own pages.** `content.links.event` may hold `{locale}` (`/{locale}/agenda/{slug}`, the same shape as the Hub's event `pathTemplate`, so the sitemap and your links
  agree): the resolver then takes the language from the path, reads the event in it and answers `Resolved::$locale`. Without `{locale}` an event under a locale prefix (`/en/agenda/x`) is
  read in that language too, and `Content::urls()->event($event, 'en')` builds `/en/agenda/x`. `<x-content::head />` prints hreflang on an event page from the event's `availableLocales`
  (default language plus every enabled language in which all its texts are translated; two or more, multilingual sites with `content.links.event` only).

With your own routes: a route prefix per enabled language, `['locale' => ...]` on reads, `localePrefix` in `Sitemap::response()`, and hreflang via
`<x-content::head :page="$page" />` or yourself from the page's `translations` (`[{ id, locale, slug, status }]`), building every URL with
`Content::urls()->page($t)` so prefixes agree with the sitemap.

Verify: each language version links to the others and to itself.

### Meertalige teksten (short texts the Hub translates)

On a multilingual project (two or more enabled languages) the Hub keeps the short texts of things that exist once, such as a form, an event, a shipping
method or the cookie banner, in the default language plus a translation per other language (the `i18n` overlay; the customer edits it in the portal).
You never read `i18n` yourself: ask for a language and the Hub answers the text in it. Build the pages in "Meertalige site" above first; this section
is what is left for the texts.

- **What the Hub translates**: the cookie banner texts; the SEO defaults (site name, title template, default description); forms (success message, field
  labels, the labels of select options, the payment description); events and ticket types; appointment services and the booking page title and intro; newsletter
  lists; shipping methods (and the old shipping rates of the `orders` config); discounts (label and description); product categories; the payment
  description; FAQ categories; the alt text of media; the chatbot's name and greeting; the footer of the mail layout. Not translated, one value for every
  language: names of people and resources, prices, countries, codes, slugs (one slug per event and product category, the language is in the URL prefix), internal
  names. Articles, pages and products are separate records per language (translations), see "Meertalige site"; FAQ items, legal documents, chatbot knowledge, mail
  templates and personalisation variants are a record per language too. Out of scope and always one language: invoice PDFs, ticket conversations, newsletter
  campaigns (one language per campaign), business data in the SEO settings.
- **The rule for reads.** Every read of such a thing takes `?locale=`, and the answer has `locale` (the language that was applied) and `availableLocales` (the
  languages in which every text of it is translated). A text without a translation falls back per field (own text, shipped default text, default language), so
  a label is never empty. The SDK sends `locale` by itself with the rule of "Meertalige site": the call's own `['locale' => 'en']` wins, else the client's content
  language (`Content::setLocale()`), only on a project with two or more enabled languages and only an enabled language. On a single-language project, or without a
  content language, nothing is added: the request and its cache key are exactly what they were.
- **`Content::setLocale($locale)` once per request.** The SDK's own pages do it (`PathResolver`). On your own routes you do it: at the top of the route or in a
  middleware, with the language of the route prefix (`app()->setLocale()` is Laravel's own locale and does not tell the SDK). Without it every text comes in the default
  language, whatever page the visitor is on; `php artisan fsc:doctor` (online) warns with `LET OP` when the project is multilingual and the site never sets a content
  language. PHP-FPM keeps it per request; under Octane set it on every request. For a form that posts to your own route carry the language in a hidden field and call
  `Content::withLocale($posted)` after checking it against `Content::enabledLocales()`.
- **What reads and writes carry it automatically** (all without any option): the cookie banner, SEO settings and forms (`getConsentConfig()`, `getSeo()`, `getForm()`);
  events, appointment services, newsletter lists and the booking page; `cart->shippingOptions()` (`label` and `description` of every option);
  `cart->applyCode()` (the discount validation: `locale` in the body, the `label` of the discount and of the shipping method come back in it); `products->categories()`
  (`name` and `description` of every category, subcategories too); `chat->config()` and `chat->open()` (the bot's `name` and `greeting` and the language of the conversation).
  The writes `events->register()`, `appointments->book()`, `newsletter->subscribe()`, `members->register()`, `tickets->create()` and the form submit store the language on
  the record, and the Hub writes every later mail to that visitor in it. An own `locale` in the input wins, then `['locale' => ...]` in the options, then the client's language.
  `orders->place()` does the same: an order keeps the labels of its shipping method and discount in the language of the order and its mails speak it.
- **Option labels of a select.** A form with translated options answers `options` (the values that are submitted, never translated) and `optionLabels` (the visible
  texts, same order). `<x-content::form>` shows `optionLabels` and submits `options`; in your own markup do the same: `value="{{ $option }}"` and the label as text. Never
  submit a label: the Hub refuses it (`400`), and the notification mail to the owner keeps the default-language value so the owner reads one language.
- **`?lang=` on the Hub's own visitor pages.** The pages the Hub hosts (booking page, event registration, ticket page, newsletter and member pages) speak the visitor's
  language: `?lang=` first, then the language stored on the record of a token page, then `Accept-Language` (matched against the enabled languages), then the project
  default. `Content::urls()->visitorLink($hubUrl, $locale)` adds `lang=` for a non-default enabled language; the page blocks do it for you. A link you build yourself to
  such a page goes through it as well.
- **Events and the sitemap (`pathTemplate`).** The Hub's `events` module config has a `pathTemplate` (set by FullStack Studio, not by the site) with an optional
  `{locale}`: `/{locale}/agenda/{slug}`. With `{locale}` the Hub sitemap has one entry per language in which the event is fully translated (`availableLocales`: title, summary,
  description and location), each with the other languages as `alternates`; without it one entry in the default language. Set `content.links.event` to the same shape,
  so the links on your site and the sitemap agree (`PathResolver` takes the language from the path and `<x-content::head />` prints hreflang from `availableLocales`).
  Without `{locale}` an event under a locale prefix is read in that language too.
- **Verify.** `?locale=en` on a read gives `locale: "en"` and English texts; the page of an English visitor shows the banner, the form (labels and options) and the
  confirmation in English; `fsc:doctor --online` shows no `LET OP` about the content language.

## Controleer je site

### `php artisan fsc:doctor`

Checks the "Altijd verplicht" items it can see from the app and prints one Dutch line per check (`OK`, `LET OP`, `FOUT`, `INFO`), exit code 1 on any
`FOUT`. Read-only; the only request it makes is `GET /api/health` through the app's own kernel.

| Option | Use |
|---|---|
| (none) | full check, needs the real env (`FSC_SERVER_TOKEN`, `FSC_WEBHOOK_SECRET`, `APP_KEY`) |
| `--skip-env` | skip the secret checks (CI, a checkout without `.env`) |
| `--online` | also call the Hub once: token valid, project name, `Modules aan: ...`, `canonicalOrigin`, and with `members` on: `verifyUrl`/`resetUrl` set and landing on an own route; the admin panel of the site (`adminPanel` in the Hub vs `Content::adminSso()`) |
| `--strict` | exit 1 on `LET OP` too |

Site settings: when `content-settings.json` exists it must be valid (`FOUT` otherwise); with `--online`, a `LET OP` per required setting that has no value yet, one for keys in the file that the Hub does not know (run `php artisan fsc:settings sync`), one for secret
keys that are missing from the answer or a sync that gets `insufficient_scope` (the server token lacks `settings:read` / `settings:define`), and one for a sync that would wipe filled-in values (`wouldClear`).

It checks: env keys and token type, `FSC_API_URL` https, `SESSION_DRIVER` not cookie, `APP_URL` https, the section "Automatisch" (per feature `OK ... automatisch (SDK)`,
`INFO ... eigen route wint` or `INFO ... uit`; `FOUT` when a feature is neither automatic nor built by hand, or when `/` still renders the Laravel `welcome` view; `LET OP` for two cookie
banners), the sitemap (with `--online` its URL count through the app's kernel: no URL while `robotsIndex` is on is a `FOUT`, while it is off an `INFO`), `/api/health` (200 `{"ok":true}`), the webhook route (an `INFO` while there is no secret, a `FOUT`
when `FSC_WEBHOOK_ENABLED=false` turns it off with a secret set) and the form route, `RedirectMiddleware` first in the web group, `trustProxies`, `URL::forceScheme('https')` (FOUT in
production, unless the SDK applies it), every layout with `</head>` (outside `errors/` and mail views) has `head` and `scripts` (or the old five components) in the right place, the layout
named in `content.auto.layout` exists and has the configured `@yield`, `LET OP` when `content.auto.wrap` is empty and the layout does not use `fsc-wrap`, a cookie banner, `errors/404` and `errors/503`, no `fullUrl()` in views, no `public/robots.txt`/`public/sitemap.xml`, `.env` in
`.gitignore`, no `fsc_srv_`/`fsc_whsec_` in `resources/`, `public/` or the views, and that `config:cache` will work. For the page builder blocks
(0.28): the newsletter route (`OK`, `INFO` when switched off), `LET OP` for a `Content-Security-Policy` in the site's PHP code (`app/`,
`bootstrap/app.php`, `routes/`, `config/`) without `siteCspMerge()`/`siteCsp()`, `LET OP` for a CSP middleware appended to the global stack
in `bootstrap/app.php` (it would replace the policy of `/_fsc/h`), and `LET OP` for one set in `docker/`, `nginx.conf` or `public/.htaccess`.

### Checks against the running site

Run these against the test address (`*.fullstackonline.nl`) and again on the live domain. `S=https://<site>`.

```bash
curl -s $S/ | grep -E 'rel="canonical"|<title>|og:title|_fsc/a/|_fsc/e/reporter'      # meta, analytics, errors
curl -s $S/ | grep -c 'fsc_srv_\|fsc_whsec_'                                          # 0: no secrets in HTML
curl -s $S/sitemap.xml | head -5                                                      # XML with live https URLs
curl -s $S/robots.txt                                                                 # Allow + Sitemap (Disallow: / on a test site)
curl -s $S/api/health                                                                 # {"ok":true}
curl -s -o /dev/null -w '%{http_code}\n' $S/bestaat-niet                              # 404
curl -sI "$S/?utm_source=test" | grep -i '^location' || true                           # no redirect, or one that keeps ?utm_source
curl -sI http://<host>/ | grep -i location                                            # http goes to https (Cloudflare)
curl -s "$S/?fscn=x" | grep -c 'fscn'                                                 # 0: the token never reaches canonical/og:url
```

Webhook signature (locally against `php artisan serve`, or on the site):

```bash
BODY='{"id":"evt_check","type":"site.updated","createdAt":"2026-01-01T00:00:00Z","projectId":"check","data":{}}'
SIG=$(php -r 'require "vendor/autoload.php"; echo FullStackStudio\Content\Webhooks\WebhookVerifier::sign(getenv("FSC_WEBHOOK_SECRET"), $argv[1]);' "$BODY")
curl -s -o /dev/null -w '%{http_code}\n' -X POST $S/content/webhook -H 'Content-Type: application/json' -H "X-FSC-Signature: $SIG" -d "$BODY"   # 200 {"received":true,...,"revalidated":["content:site"]}
curl -s -o /dev/null -w '%{http_code}\n' -X POST $S/content/webhook -H 'Content-Type: application/json' -d "$BODY"                             # 401
```

Consent, in a private browser window: the banner shows; "Alleen noodzakelijk" stores `{"choice":"none",...}` in `localStorage['fsc-consent']` and no
`recorder.js`/`fsa_pid` appears; "Alles accepteren" starts them without a reload; the footer link reopens the banner. Forms: submit empty (Dutch
errors, no 502), then once to a Hub form whose recipients you checked (A9).

### Common mistakes (each broke a live site)

| Mistake | Symptom | Fix |
|---|---|---|
| `SESSION_DRIVER=cookie` | 502 "upstream sent too big header" on a form error | `file` (A4) |
| `FSC_AUTO_PLATFORM=false` (or an app that never forces https) behind the proxy | form hangs on "versturen"; `Location: http://` | A4 |
| `public/robots.txt` left in place | robots.txt ignores the Hub (a test site gets indexed) | delete it (A6); `content:install` removes the skeleton one |
| A catch-all of your own (`Route::get('/{path}')`) that is not last, or built for what the package serves | own routes 404 or show a Hub page | delete it (A6), or move it to the end |
| Module `members` on without `verifyUrl`/`resetUrl` in the Hub | every sign-up refused (409), "forgot password" fails | set both links ("members") |
| `adminPanel` set in the Hub without `Content::adminSso()` on the site | the portal's panel link ends in a 404 | register the handler ("Own admin panel of the site") |
| `request()->fullUrl()` in canonical/og:url | `?fscn=` and utm values in canonical and shares | build from the path (A5) |
| Layout without `<x-content::head />` or `<x-content::scripts />` | no meta, favicon, verification, owner code, banner or analytics | A5 |
| No cookie banner (`FSC_AUTO_CONSENT=false` without an own one, or no `<x-content::scripts />`) | heatmaps, replay and owner's marketing code never run | A10 |
| Secrets in `.env` committed or baked into the image | leaked token | runtime env only, rotate in the Hub (A2) |
| `env()` outside config files | empty values after `config:cache` | `config()` (A2) |
| 503 page extends the layout | 503 takes the Hub's timeouts again | standalone page (A12) |
| SMTP or mail code in the site | double mails, spam, leaked credentials | the Hub mails (A9) |
| Own redirect drops the query string | campaigns lost | keep `$request->getQueryString()` (A7) |
| A legal text typed into the repo | an outdated privacy statement or terms | only the Hub's legal module (A11) |
| Test submission to the customer's address | the customer gets test mail | recipients to your own address first (A9) |
| `Http::fake()` in tests | real network calls | fake `Transport` ("Testing") |
| `X-Frame-Options` in `docker/nginx.conf` | the portal preview stays empty | set it in PHP only (A13, A17) |
| Own cookie banner not hidden under `html[data-fsc-preview]` | the preview shows a consent prompt over the page | A10 handmatig |

## Cookiebanner: the consent contract

The owner's own code with consent `necessary` always runs. Code for `analytics`, `marketing` or `preferences` sits in the page as an inert
`<template data-fsc-code data-consent="...">` and runs only after consent for that category; heatmaps and session replay follow the same contract.
The site's banner does two things on every choice:

```js
const choice = { choice: 'custom', categories: ['analytics'] };          // or { choice: 'all' } / { choice: 'none' }
localStorage.setItem('fsc-consent', JSON.stringify(choice));             // later pages read this
window.dispatchEvent(new CustomEvent('fsc:consent', { detail: choice })); // this page activates at once
```

- Key and event: `fsc-consent` and `fsc:consent` (change with `FSC_CONSENT_KEY` / `FSC_CONSENT_EVENT`; applies to site code and analytics).
- Understood values: `{categories: [...]}`, `{choice: 'all'|'none'|'custom', categories}` (extra keys such as `version` are ignored),
  `{analytics: true, marketing: false, preferences: true}`, `'accepted'`/`'all'`/`true` (everything), `'declined'`/`'necessary'`/`'none'`/`false`
  (nothing), also as JSON text. Unknown categories do not count.
- No cookie: the choice lives only in `localStorage` (the server always renders the same HTML; the browser decides). No choice = only `necessary`.
- Revoking: the loader removes the first-party cookies of the revoked category at once (since 0.35.1: `_ga`, `_ga_*`, `_gid`, `_gat*` for analytics;
  `_gcl_*`, `_fbp`, `_fbc` for marketing) and stops Google Analytics through `ga-disable-<id>`. Other code that already ran cannot be unloaded and stops
  on the next page. A site that loads GA4 in its own layout instead of a Hub snippet must remove these cookies itself.
- Record the choice as proof: `recordConsent(['choice' => ..., 'categories' => [...]], ['clientIp' => ..., 'userAgent' => ...])` from your own route
  (`POST /api/v1/consent`). The categories the banner must offer come from `getConsentConfig()['categories']`.
- Own code with `document.write` does not work after consent (the page has loaded by then); use the vendor's async snippet.
- Scripts run in source order: an external script without `async` is awaited (loaded or failed, at most 15 s) before the next one goes in, also
  across fragments. An inline `Lib.init()` after `<script src=".../lib.js">` therefore just works.

## What it is

`fullstackstudio/content` is the PHP client for **FullStack Hub**, a headless CMS (`https://hub.fullstackstudio.nl`, API `/api/v1`).
The site renders; Content stores pages (blocks), articles, categories, forms and their submissions, media, SEO settings and redirects.
It also has webshop, members, appointments, tickets, invoices, newsletter, chat, FAQ, events and legal modules (see the end).

- PHP >= 8.2 (`ext-curl`, `ext-json`). Laravel 11, 12 or 13 for the integration (service provider, facade, Blade components, routes); the client itself works in any PHP.
- Responses are plain associative arrays (JSON as the API sends it, single objects unwrapped: `$article['title']`, not `->title`).
- Every failure is a `FullStackStudio\Content\ContentException`. The token never appears in a message.

## Install

```json
{
    "repositories": [{ "type": "vcs", "url": "https://github.com/fullstackstudio-org/content-sdk-php" }],
    "require": { "fullstackstudio/content": "^0.32" }
}
```

The repository is public (no token or SSH key needed). Once the package is on Packagist, plain `composer require fullstackstudio/content` is
enough and the `repositories` entry can go. The service provider and the `Content` facade are auto-discovered.

```bash
php artisan content:install                       # a fresh app: layout, theme variables, env keys, config/content.php, AGENTS.md pointer (A1); --docker for the image files
php artisan vendor:publish --tag=content-config   # optional: the full config/content.php
php artisan vendor:publish --tag=content-assets   # optional: public/vendor/content/content.css (the fsc-* classes; the blocks print their own inline copy, see A18)
php artisan vendor:publish --tag=content-views    # optional: copy the Blade views to resources/views/vendor/content
php artisan fsc:agents                            # writes the short pointer block to AGENTS.md (and @AGENTS.md to an existing CLAUDE.md)
php artisan fsc:doctor                            # checks the "Altijd verplicht" items (see "Controleer je site")
```

### Environment

| Variable | Default | Purpose |
|---|---|---|
| `FSC_SERVER_TOKEN` | none | Server token `fsc_srv_...`. Required. |
| `FSC_API_URL` | `https://hub.fullstackstudio.nl` | Must be https (http only for localhost). |
| `FSC_WEBHOOK_SECRET` | none | Secret `fsc_whsec_...` of the webhook created in Content (shown once). |
| `FSC_WEBHOOK_ENABLED` | on when `FSC_WEBHOOK_SECRET` is set | Registers `POST content/webhook` (route name `content.webhook`); `false` switches it off even with a secret, `true` registers it without one. |
| `FSC_WEBHOOK_PATH` / `FSC_WEBHOOK_TOLERANCE` | `content/webhook` / `300` | Path / allowed clock skew in seconds. |
| `FSC_AUTO` / `FSC_AUTO_PAGES` / `_ARTICLES` / `_LEGAL` / `_SITEMAP` / `_ROBOTS` / `_HEALTH` / `_REDIRECTS` / `_ERRORS` / `_PLATFORM` / `_CONSENT` / `_VISITOR_PAGES` | `true` | The automatic layer ("Ingebouwd"): master switch and one per feature. |
| `FSC_AUTO_TRAILING_SLASH` | `false` | Page URLs end in `/` (301 from the form without), for rebuilt sites with slashed URLs. |
| `FSC_AUTO_LAYOUT` / `FSC_AUTO_WRAP` | none | Layout view of the default site views (else the package's own) / classes of the content container (A5, Ontwerp). |
| `FSC_FORMS_ENABLED` | `true` | Registers `POST content/forms/{key}` (route name `content.form`), needed by `<x-content::form>`. |
| `FSC_FORMS_PATH` / `FSC_FORMS_LOCALE` | `content/forms` / app locale | Form route path / `nl` or `en` labels. |
| `FSC_IP_HEADER` | `cf-connecting-ip` | Header holding the visitor's IP behind your proxy (`content.forms.ip_header`). Only a header your proxy overwrites; only read from a trusted proxy (`TrustProxies`). |
| `FSC_PRECONNECT` | `true` | Adds `Link: <Hub origin>; rel=preconnect` to successful HTML pages (images and files load directly from the Hub). |
| `FSC_VERSION_HEADER` | `true` | Adds `X-FSC-SDK: <version>` to successful HTML pages (the SDK version only). |
| `FSC_CACHE_ENABLED` / `FSC_CACHE_STORE` / `FSC_CACHE_TTL` | `true` / default store / `3600` | Read cache on/off, Laravel cache store, safety-net TTL in seconds. |
| `FSC_TIMEOUT_MS` | `10000` | Timeout per API call. |
| `FSC_UPLOAD_MAX_MB` | `20` | Only in the example Docker image: largest request body for form uploads (nginx + PHP limits, PHP memory follows). |

Tokens: `fsc_srv_...` is a **server token** (full API within its scopes, can read drafts). `fsc_pub_...` only reads published content and submits
forms. `X-FSC-Client-Ip` (visitor IP, for Content's per-visitor limits) is only sent with a server token. This SDK runs server-side, so the
server token is right, but it must exist **only** as an environment variable at runtime: never in the repository, a committed `.env`, a build
image, a view, JavaScript or a response.

**Missing a scope? Do not mint a new token.** The rights of an existing token (scopes, and for `fsc_pub_` its allowed origins) can be changed in
place: Content admin (project, tab Tokens, "Rechten wijzigen"), FSS admin (project, tab Content), Content MCP `update_api_token` or FSS MCP
`update_content_api_token`. The secret stays the same, so `FSC_SERVER_TOKEN` does not change; the next request gets the new rights. A `403
insufficient_scope` on one route (for example `errors:read`) is fixed this way.

## Basics

```php
use FullStackStudio\Content\ContentClient;
use FullStackStudio\Content\ContentException;

public function __construct(private readonly ContentClient $content) {}   // singleton; caches reads in Laravel's cache, forwards request()->ip()
```

`Content::getArticle('x')` (facade `FullStackStudio\Content\Laravel\Facades\Content`) forwards methods only. Modules are properties
(`$content->admin`, `$content->products`, ...), which the facade cannot reach: inject `ContentClient` for those.

Client methods: `getProject`, `listArticles`, `getArticle`, `listCategories`, `getTranslations`, `listPages`, `getPage`, `getForm`, `submitForm`,
`restartFormPayment`, `listMedia`, `getMedia`, `mediaUrl`, `assetUrl`, `listRedirects`, `resolveRedirect`, `getSeo`, `getSitemap`, `search`,
`getConsentConfig`, `recordConsent`, `getSite`, `getAnalyticsConfig`, `suggestAddresses`, `lookupAddress`. Params go first, call options last: `timeoutMs`, `clientIp`, `cache` (false skips the cache), `tags`, `ttl`.

A server token reads **drafts**. A public page must never show unpublished content: list with `'status' => 'published'` and check
`($item['status'] ?? null) === 'published'` on detail pages (`getPage` already 404s for unpublished pages).

## Recipes

### Error handling (in a controller of your own)

```php
try {
    $article = $this->content->getArticle($slug);
} catch (ContentException $e) {
    if ($e->isNotFound()) { abort(404); }
    report($e);
    abort(503);          // Content down or erroring: 503, never a stack trace
}
```

`ContentException`: `status()` (0 = no response), `errorCode()` (`not_found`, `rate_limited`, ... plus SDK codes `network_error`, `timeout`,
`invalid_response`, `invalid_config`), `requestId()` (quote it to support), `retryAfter()` (seconds, on 429), `isNotFound()`, `isRateLimited()`.
Branch on `errorCode()`/`status()`, never on the message.

### Pages by path: your own markup, 404, SEO

The package serves Hub pages by itself (A6, A3). This is for a view of your own that shows a page (a designed page or a published `content-site-page` view). In the views:

```blade
{{-- layout <head> --}}
<x-content::meta :page="$page" :path="$path" />                                  {{-- title (with the project's template), description, canonical, robots, Open Graph, Twitter --}}
{{-- article: <x-content::meta :page="$article" :path="'/blog/' . $article['slug']" type="article" /> --}}
{{-- no page (home, listings): <x-content::meta :path="request()->getPathInfo()" /> --}}

{{-- body --}}
<x-content::page-blocks :blocks="$page['blocks'] ?? []" :media="$page['media'] ?? null" />
```

`<x-content::meta>` survives a Content outage (falls back to the page's own fields). Without Blade: `Seo::meta($seo, $page, [...])` then `Seo::html($meta)`
(`FullStackStudio\Content\Seo`).

### Articles and categories

```php
$list = $this->content->listArticles(['status' => 'published', 'limit' => 12, 'page' => max(1, $request->integer('page', 1))]);
// ['articles' => [...], 'page', 'limit', 'total']   (no bodyHtml in lists)
$article = $this->content->getArticle($slug);              // with bodyHtml; also ['locale' => 'en', 'fallback' => true]
$tree = $this->content->listCategories();                  // tree with children and articleCount; listArticles(['category' => ...]) filters
```

```blade
<h1>{{ $article['title'] }}</h1>
@if (! empty($article['cover'])) <x-content::image :media="$article['cover']" :eager="true" /> @endif
<x-content::article-body :html="$article['bodyHtml'] ?? null" />
```

### SEO, sitemap.xml, robots (handmatig: the package serves both)

The package serves `/sitemap.xml` and `/robots.txt` itself (A6). This is the helper for a site that builds them itself (`FSC_AUTO_SITEMAP=false`, or an own route that wins):

```php
use FullStackStudio\Content\Laravel\Sitemap;

Route::get('/sitemap.xml', fn () => Sitemap::response([
    'extra' => [['url' => url('/')], ['url' => url('/blog')]],                 // your own routes
    // 'localePrefix' => fn ($l) => $l === 'nl' ? '' : "/$l",                  // Content returns paths without a locale prefix
    // 'entryPath' => fn ($entry) => $entry['path'] ?? null,                   // own path per entry (null skips it)
]));
```

Empty when the project's `robotsIndex` is off (a test site). The origin comes from `canonicalOrigin` in Content's SEO settings or the `baseUrl` option.
Article paths come from the path template in the project's SEO settings (it must match your real URLs). robots.txt: always `Robots::response()` (A6), never a
static `public/robots.txt`; `$content->getSeo()['robotsIndex']` tells whether the project allows indexing. With the SEO module off the sitemap has only your
`extra` lines; during a Hub outage it answers 503 with `Retry-After`. `Robots::response()` allows everything with the module off and also when the Hub is
unreachable (200, `no-store`): a short outage must not stop crawling, and a test site stays shielded by the `noindex` of `<x-content::meta>`.

### Redirects

Wiring and query-string rules: A7. Answers are cached under the `content:redirects` tag; a lookup times out after `content.redirects.timeout_ms` (1500)
and pauses `failure_cooldown_seconds` (15) after a failure, 60 s while the module is off. Redirects are managed in the Hub, never in the repo.

### Forms (server-side, works without JavaScript)

```env
FSC_FORMS_ENABLED=true # default, only needed to document it
```

```blade
<x-content::form form-key="contact" />     {{-- optional: locale="nl", :labels="['submit' => '...']" --}}
```

The component fetches the definition (cached) and posts to the package route (`web` group: session + CSRF + `throttle:20,1`), which validates required
fields and lengths, submits to Content with the visitor IP (read from `content.forms.ip_header`, default `cf-connecting-ip`, falling back to Laravel's
`request()->ip()`) and redirects back to `#fsc-form-{key}` with the old input, a flash message (`content_form.{key}`) and field errors (error bag
`content_form_{key}`). The honeypot field is rendered off-screen, Turnstile is rendered when the form has a site key, a payment form redirects to the
checkout. Rules: **the site sends no mail and has no SMTP** (Content notifies the owner and confirms to the visitor); do not post forms from the browser
with your server token; do not re-implement validation. Custom UI: use `Forms::values/validate` and `$content->submitForm($key, $values, ['clientIp' => $ip,
'meta' => [...], 'turnstileToken' => $t])`, include the honeypot field (`definition.honeypotField`) unchanged, and handle 400 (field errors), 429
(`isRateLimited()`). Never retry a submit blindly.

**File uploads.** A field of type `file` (definition: `file: { maxFiles, maxSizeMb, accept }`, `accept` tokens such as `pdf`, `jpg`, `docx`) renders as
`<input type="file">` with `accept=".pdf,.jpg,.jpeg"` (`Forms::acceptAttribute($field)`), `name="x[]"` + `multiple` when `maxFiles > 1`, and the `<form>` gets
`enctype="multipart/form-data"` (`Forms::hasFileField($definition)`). The route forwards the uploads of the form's own file fields only (unknown file inputs are
dropped). Custom UI: `Forms::values($definition, $request->all(), $request->allFiles())`, then `submitForm($key, $values, ...)`: a value may be an `SplFileInfo`
(Laravel `UploadedFile` included), an `Http\UploadFile` or a list of them; with files the request is `multipart/form-data`, otherwise the usual JSON. A required
file field can only be satisfied through multipart. Content checks size (413), type (415, it looks at the first bytes) and count (400); 50 MB per submission
in total, and files are read into memory. Read an uploaded file back with a server token: submissions carry `files: [{ id, field, name, sizeBytes, contentType,
createdAt }]` and `$content->downloadSubmissionFile($formKey, $submissionId, $fileId)` returns `['bytes' => ..., 'contentType' => ..., 'fileName' => ...]`
(treat as untrusted, serve as a download). The webhook `form.submission.created` lists `files` without names or bytes.

### Address autocomplete (Dutch addresses, no module)

```blade
<x-content::address-field name="address" required />   {{-- inside your own <form>; inputs address[street], address[houseNumber], address[addition], address[postcode], address[city], address[country] --}}
```

One search field with suggestions (PDOK through Content), then a one-line summary with "Change"; "Enter manually" shows the separate fields (also the only UI
without JavaScript). The fields are ordinary inputs, so they travel with a normal Laravel POST. For a flat Content form pass your field names:
`:names="['street' => 'straat', 'houseNumber' => 'huisnummer', 'addition' => 'toevoeging', 'postcode' => 'postcode', 'city' => 'plaats', 'country' => 'land']"`
(`lat`/`lon` with `:geo="true"`). Start values: `:value="[...]"`, `old()` wins after a validation error. `addition` holds the house letter and addition (`A`, `2`, `A-2`).
Validate server-side like any other input (the browser values are user input); `Address::normalizePostcode()` helps. Do not call Content from the browser
and do not put the server token in a view: the browser only talks to this site's routes `GET /_fsc/address/suggest|lookup|field.js|field.css`
(`content.address.*`, on by default, no session or cookies, rate limit `content.address.rate_limit` per visitor IP per minute; `FSC_ADDRESS_ENABLED=false` switches them off).
Server side: `$content->suggestAddresses($q, 8, ['clientIp' => $ip])` and `$content->lookupAddress($postcode, $number)` (exact match or `null`). Both give an empty
result when PDOK is down (fail-soft); only invalid input (query under 3 or over 100 characters, bad postcode) throws `ContentException` 400. Addresses are
personal data: do not log queries or results. Put `FSC_IP_HEADER` right behind your proxy so the per-visitor limits work. The script and styles are separate
requests from your own domain (CSP `'self'`); add your nonce with `nonce="..."` if you use one.

### Product search (modules `products` and `search`, 0.35.0)

Needs the Hub release with `GET /api/v1/products/search` (Meilisearch with a database fallback; `docs/api-v1.md`). Any token works (scope `products:read`). Two parts: a search
field with a list while typing, and a results page you own. Without the new Hub route (404) the field stays a plain form and the list never shows.

```blade
{{-- in the header: a real <form method="get"> to your results page; works without JavaScript --}}
<x-content::product-search action="/zoeken" />
```

With JavaScript a list drops down below the field while the visitor types (120 ms debounce, the previous request is aborted, answers in the wrong order are ignored): up to
three matching categories (a link to `/zoeken?q=...&category=slug`), the products (photo, name with the typed part marked, one line of description, price in the language of the
page with "from" for several prices, compare-at price struck through, discount percentage, "Out of stock") and "All results (n)". It is an accessible combobox (arrow keys,
Enter, Escape, `aria-live` count, touch targets of 44 px, fine on 390 px wide, no layout jump). Filters do not belong in this field: they live on the results page.
Attributes: `action` (the results page, default `/zoeken`), `name` (query parameter and field name, default `q`), `value` (default: the request's `name`), `locale` (texts and
prices; default the content language, the page, the app), `:labels="[...]"` (`label`, `placeholder`, `submit`, `allResults`, `results`, `noResults`, `from`, `outOfStock`,
`was`), `placeholder`, `categoryParam` (the results page's category parameter, default `category`), `:limit="6"` (1 to 8), `:styles="false"`, `id`, `nonce`. The browser asks your own
`GET /_fsc/products/search?q=&limit=&locale=&category=` (`content.product_search.*`, no session or cookies, rate limit `content.product_search.rate_limit` per visitor IP per minute,
`FSC_PRODUCT_SEARCH_ENABLED=false` removes the routes); that route asks the Hub with the server token and `suggest=1`, forwards the visitor IP, and hands back only what the field
draws (never variants, stock, ids of categories, tokens). A Hub failure or the Hub-unreachable cooldown (`HubCooldown`) answers an empty list; a project without the two modules
answers `{"enabled": false}` and the script switches itself off for that page. Server text is only ever put in the page with `textContent`, links only when they are a path on
your site or an http(s) URL. Nothing about a query is logged.

Style: calm and overridable. `.fsc-psearch*` and `.fsc-product-result*` in `/_fsc/products/field.css`; variables `--fsc-psearch-accent`, `-border`, `-radius`, `-bg`, `-fg`, `-muted`,
`-max-height`, `-min-width` and `--fsc-product-result-image` (3rem), `-lines` (lines of description), `-accent`. The colours are the system colours `Canvas`/`CanvasText`, so the
list is dark only when your page sets `color-scheme: dark`; no dark mode is forced. CSP: the script and styles are separate requests from your own domain (add your nonce with `nonce="..."`).

**Results page** (not an automatic route: it is your page, with your layout). One product line is `<x-content::product-result :product="$product" highlight="{{ $q }}" />` (an `<article>`
with the same markup as the list; put it in your own `<ul>` or grid; `:locale`, `:labels`; it renders nothing for a product without a name or usable link; add
`--fsc-product-result-lines: 2` for a longer description). Load the stylesheet once on pages without the field: `<link rel="stylesheet" href="{{ route('content.products.styles') }}">`.

```php
// routes/web.php: /zoeken?q=ryzen&category[]=processors&specs[Merk][]=AMD&specs[Socket][]=AM5&min=100&max=500&inStock=1&onSale=1&sort=price_asc&page=2
Route::get('/zoeken', function (Request $request, ContentClient $content) {
    $text = static fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 100) : null;
    $texts = static fn (mixed $value): array => array_slice(array_values(array_filter(array_map($text, (array) $value))), 0, 20);
    $specs = [];

    foreach (array_slice((array) $request->query('specs', []), 0, 10, true) as $label => $values) {
        if (is_string($label) && $texts($values) !== []) {
            $specs[$label] = array_slice($texts($values), 0, 5);                      // same label = OR, different labels = AND
        }
    }

    $limit = 24;
    $page = max(1, (int) $request->query('page', 1));
    $result = ['products' => [], 'total' => 0, 'facets' => null];

    try {
        $result = $content->products->search([
            'q' => $text($request->query('q')),
            'category' => $texts($request->query('category')),
            'specs' => $specs,
            'minPriceCents' => is_numeric($request->query('min')) ? (int) round((float) $request->query('min') * 100) : null,
            'maxPriceCents' => is_numeric($request->query('max')) ? (int) round((float) $request->query('max') * 100) : null,
            'inStock' => $request->boolean('inStock'),
            'onSale' => $request->boolean('onSale'),
            'sort' => in_array($request->query('sort'), ['relevance', 'price_asc', 'price_desc', 'newest', 'name'], true) ? $request->query('sort') : null,
            'limit' => $limit,
            'offset' => min(1000, ($page - 1) * $limit),
            'facets' => true,
        ], ['clientIp' => $request->ip()]);                                            // the Hub rate limits per visitor
    } catch (\FullStackStudio\Content\ContentException $e) {
        // 400 = an invalid filter, 404 = the Hub has no product search yet: show the page without results rather than an error.
    }

    return view('search', ['q' => (string) $request->query('q', ''), 'result' => $result, 'page' => $page, 'pages' => (int) ceil(min($result['total'], 1000 + $limit) / $limit)]);
});
```

```blade
{{-- resources/views/search.blade.php --}}
<x-content::product-search action="/zoeken" />
<form method="get" action="/zoeken" class="filters">
    <input type="hidden" name="q" value="{{ $q }}">
    @foreach ($result['facets']['categories'] ?? [] as $category)
        <label><input type="checkbox" name="category[]" value="{{ $category['slug'] }}" @checked(in_array($category['slug'], (array) request('category'), true))> {{ $category['name'] }} ({{ $category['count'] }})</label>
    @endforeach
    <label>Vanaf € <input type="number" name="min" min="0" step="1" value="{{ request('min') }}"></label>
    <label>Tot € <input type="number" name="max" min="0" step="1" value="{{ request('max') }}"></label>
    <label><input type="checkbox" name="inStock" value="1" @checked(request()->boolean('inStock'))> Op voorraad ({{ $result['facets']['inStock'] ?? 0 }})</label>
    <label><input type="checkbox" name="onSale" value="1" @checked(request()->boolean('onSale'))> Aanbiedingen ({{ $result['facets']['onSale'] ?? 0 }})</label>
    @foreach ($result['facets']['specs'] ?? [] as $spec)
        <fieldset><legend>{{ $spec['label'] }}</legend>
        @foreach ($spec['values'] as $value)
            <label><input type="checkbox" name="specs[{{ $spec['label'] }}][]" value="{{ $value['value'] }}" @checked(in_array($value['value'], (array) data_get(request('specs'), $spec['label']), true))> {{ $value['value'] }} ({{ $value['count'] }})</label>
        @endforeach
        </fieldset>
    @endforeach
    <select name="sort">@foreach (['relevance' => 'Relevantie', 'price_asc' => 'Prijs oplopend', 'price_desc' => 'Prijs aflopend', 'newest' => 'Nieuwste', 'name' => 'Naam'] as $key => $label)<option value="{{ $key }}" @selected(request('sort', 'relevance') === $key)>{{ $label }}</option>@endforeach</select>
    <button>Filter</button>
</form>

<p role="status">{{ $result['total'] }} resultaten</p>
<ul class="results">
    @foreach ($result['products'] as $product)
        <li><x-content::product-result :product="$product" :highlight="$q" /></li>
    @endforeach
</ul>
{{-- paging: link to request()->fullUrlWithQuery(['page' => $page + 1]) while $page < $pages --}}
```

Rules: validate the browser values on the server like any input; `search()` is not cached by default (`['cache' => true]` keeps an answer 30 seconds under the `products` tag); a term over 100
characters, more than 20 categories, 50 specification values or an invalid sort is a `ContentException` 400 (status 400, not an outage). The `specs` filter uses the label and value exactly as in
`facets.specs` (upper and lower case do not matter). Put the results page in the sitemap or `noindex` it as you prefer; the pages of results are separate URLs. Server side only:
`$content->products->search([...], ['clientIp' => $ip])` (JS SDK: `client.products.search()`); do not call the Hub from the browser.

### Media and images

`<x-content::image :media="$media" sizes="(min-width: 768px) 50vw, 100vw" formats="avif,webp" :eager="true" alt="" />` renders `<img srcset>` or `<picture>`
from Content's on-demand variants (never upscaled). `alt` defaults to the media record's alt, `alt=""` marks a decorative image, `eager` only for the image
above the fold. Plain URLs: `$content->mediaUrl($id)`, `$content->assetUrl($path)`; `listMedia`/`getMedia` for the library.

### Blade components (namespace `content::`)

`head` and `scripts` (the layout, A5), `meta`, `body-end`, `analytics` (see Analytics), `errors` (see Error monitoring), `article-body` (prints `bodyHtml` unescaped: safe only for HTML from Content, which sanitizes on save; never pass other HTML), `page-blocks`,
`image`, `form`, `address-field` (see Address autocomplete), `product-search` and `product-result` (see Product search), `begin-checkout`, `appointment-booked`, `purchase` (see "Conversion events"). Override a block type with your own view: `:views="['articleList' => 'blocks.articles']"` or `config('content.blocks')`; your view receives
`$block`, `$index`, `$baseUrl`, `$resolve($mediaId)`. The `articleList` block only says what to show: fetch the articles in your view. The cookie banner is part of `scripts` (A10); an own
banner is built on `getConsentConfig()` / `recordConsent()` ("Cookiebanner: the consent contract").

### Analytics (module `analytics`, Umami and/or the Hub's native engine): pageviews, events, heatmaps, session replay, campaign attribution

Turn the module on for the project in Content (staff do this; Content then creates the Umami website itself) and put one tag in the layout, at the end of
`<body>` (or in `<head>`). Nothing else is needed: no keys, no ids, no env vars.

```blade
<x-content::analytics />
```

What it renders (from `getAnalyticsConfig()`, cached 5 minutes; nothing at all while the module is off or not ready, so it is safe in every layout):

- The Umami tracker, deferred, `data-do-not-track="true"`, `data-domains` (only the site's own hosts count), WITHOUT `data-exclude-search` so `utm_*` reach Umami.
- The helper script `/_fsc/a/fsc.js`: starts heatmaps and session replay (Umami `recorder.js`) only after cookie consent, and keeps first-touch attribution.

Binding consent rules (do not change them):

| What | Consent needed |
|---|---|
| Pageviews and custom events (Umami is cookieless) | No, they always run |
| Heatmaps (clicks, scroll) and session replay | Yes. Loaded only after the visitor accepted cookies; revoking stops every upload at once |

Replay always masks form input (password fields and every other input); Content can also mask all text (mask level `strict`). Add `data-rr-block`/class
`rr-block` to an element that must never be recorded, `rr-mask` to mask its text.

**Wiring your cookie banner** (the recorder never starts without one of these). When the visitor accepts or declines:

```js
window.dispatchEvent(new CustomEvent('fsc:consent', { detail: 'accepted' })); // or 'declined'; also true/false, { analytics: true },
                                                                              // { categories: ['analytics', ...] }
localStorage.setItem('fsc-consent', 'accepted');                              // so later pages know it (or 'declined')
```

This is the same contract as for the site's own code (A10); prefer `{ choice, categories }` there, the helper understands
both. `window.fscAnalytics.setConsent(true|false)` does the same as the event. If your banner already stores its choice under another key, set
`FSC_CONSENT_KEY=<that key>` (values like `accepted`/`declined`, `true`/`false` or JSON `{"analytics":true}` are understood). Do not name heatmaps or replay
in the banner itself; the privacy text covers them (below). Custom events: `data-umami-event="signup"` on an element, or `window.fscAnalytics.track('signup', {...})`.

**First-party mode (default).** Script and collect calls go through this site: `/_fsc/a/script.js`, `/_fsc/a/recorder.js`, `/_fsc/a/api/send`,
`/_fsc/a/api/record`, `/_fsc/a/api/websites/<id>/recorder`, proxied to `analytics.fullstackstudio.nl`. Ad blockers that block the analytics host still count
pageviews, and no third-party host appears in the page. The proxy only accepts this site's own website id, forwards the visitor IP (`FSC_IP_HEADER`, default
`cf-connecting-ip`; it must be a header your proxy overwrites) and the user agent, never cookies, uses no session middleware, answers `{}` when Umami is slow or down
(3 s timeout), and limits each visitor IP (`FSC_ANALYTICS_RATE_LIMIT`, 240 per minute). Do not put these routes behind auth, CSRF or a `web` group, and do not
cache `/_fsc/a/api/*` in a CDN. **Direct mode** (`FSC_ANALYTICS_MODE=direct`) loads everything from `analytics.fullstackstudio.nl` and adds a preconnect;
only use it when the site cannot run the routes.

**Content-Security-Policy.** First-party needs nothing beyond `'self'` for `script-src` and `connect-src`, plus `worker-src 'self' blob: data:` for the replay
worker. Direct mode needs `https://analytics.fullstackstudio.nl` in `script-src` and `connect-src`. Get the sources for the configured mode with
`Content::analyticsCsp()` or merge them into your policy: `Content::analyticsCspMerge($policy)`. With a nonce-based CSP pass it: `<x-content::analytics :nonce="$nonce" />`
(Laravel's `Vite::cspNonce()` is used automatically when set).

**Native engine (Hub `engine: native` or `both`).** The Hub decides per project which tracker runs; the site changes nothing. `umami` (default):
the Umami tags above. `native`: the Hub's own tracker `/_fsc/a/fsa.js` instead. `both` (the double-measure period): both, each counting on its own.
`fsa.js` sends pageviews (also SPA navigation), engaged time, scroll depth 25/50/75/100, outbound links, downloads (mailto/tel/WhatsApp only as the kind,
never the address), form started/submitted (never a field value), 404 (`<x-content::analytics status="404" />` on the error page), Web Vitals
(LCP, INP, CLS, FCP, TTFB, once per page load), the deepest scroll point per page view (`scroll_max`, 10% steps), frustration signals (`frustration`: rage, dead
and error clicks, quick back; the name only, and after consent also an element selector and for errors the error class and a hash; never text, values, messages or stacks) and your own events:

```js
window.fsa.track('signup', { plan: 'pro' });          // keys [a-z0-9_.], max 30; strings max 200; numbers; booleans
window.fsa.revenue(49.95, 'EUR', { order: 'A-1' });  // webshops
// or declarative: <button data-fsa-event="cta_click" data-fsa-prop-location="hero">  (data-fsc / data-fsc-prop-* work the same)
// window.fscAnalytics.track(name, props) reaches Umami AND the native tracker, whichever runs.
```

**Form tracking (`form_start`, `form_submit`, `form_field`).** The tracker names a form by `data-fsa-form="offerte-aanvraag"` (best: a stable, readable
name; then `data-fsc-form`, `data-form-key`, the form's `id`, `name`, or the path of its `action`). Give every form that matters a `data-fsa-form`; a form
whose name looks like an address, a token or a long number shows as `…` in the Hub, and `data-fsa-ignore` on a form opts it out completely.
Without consent the Hub learns only that a form was started or sent and how many seconds it took (`form_submit` carries `seconds` since the first
interaction): no field, no value. **With consent** (category `analytics`, no Global Privacy Control) the tracker also reports which field a visitor
entered (`event` `form_field`: the form name, the field's `name` or `id` attribute cut down to `[a-z0-9_.-]`, seconds since the start), so the Hub can
show after which field visitors leave a form unsent. Never a value, never the label, never password or hidden inputs; at most 40 fields per form and
page view. Give fields real `name` attributes (`telefoon`, `bericht`); generated ids (`input_8f3a9c1d2e4b`) are not reported. Do not put personal data in
a `name`/`id` or in `data-fsa-form` (the tracker drops names that hold an address or phone number, but you are the first line).
**Video (`video_start`, `video_progress`, `video_complete`).** Put `data-fsa-video` on a `<video>` and the tracker reports playback as three `event` names
(no consent needed, nothing stored on the device): `video_start` (first playback), `video_progress` with the number prop `percent` 25, 50 and 75, and
`video_complete` (ended), each once per video and page load, with the props `label` and `player` (`html5`). Use a short readable label
(`data-fsa-video="Introfilm"`); empty or absent, the label is the path of the source without query. Seeking past a mark does not count it. A video without
the attribute is never tracked. Example: `<video src="/media/intro.mp4" data-fsa-video="Introfilm" controls></video>`.
A YouTube embed is tracked only when the iframe has **both** `data-fsa-video` and `enablejsapi=1` in its `src`:
`<iframe src="https://www.youtube-nocookie.com/embed/ID?enablejsapi=1" data-fsa-video="Promo" ...>` (`player` = `youtube`). The tracker talks to the player
over its own `postMessage` channel and loads no YouTube script; an iframe without the attribute or `enablejsapi=1` is left alone. Iframes added to the page
after load are not picked up. Mention in the privacy statement only what you already say about embedded YouTube.
**Outbound links and downloads (`outbound`, `download`)** need no markup: a click on a link to another host sends `outbound` (`kind` `link`, `host`, scrubbed
`path`; `mailto`, `tel` and WhatsApp links send only `kind`), a link to a file with a known extension (pdf, zip, docx, xlsx, csv, mp3, mp4, ...) or with the
`download` attribute sends `download` (`file`, `ext`, `host`). Never a query string.
**Site search (`site_search`).** When the URL carries a search parameter the tracker sends one `event` named `site_search` with the prop `term` after the
pageview (no consent needed). The parameter names come from the Hub (`GET /api/v1/analytics` -> `analytics.searchParams`, default `q`, `s`, `search`,
`zoeken`; set per project in the module config `analytics.searchParams`, up to 10 names of `[A-Za-z0-9_.-]`, max 32 characters) and reach the page as
`data-search-params` on the tracker tag (`Analytics::searchParams()`); nothing to build when your search form is a GET form with one of those names. A
different name: ask for it to be added in the module config (a name that is not in the list is simply not measured). The term is trimmed, lower-cased and
cut to 80 characters; e-mail addresses, phone numbers, IBANs and long numbers in it are replaced before it leaves the page, and the collector scrubs it
again. The search parameter is never part of the page URL that is stored (only the path and the utm/click id parameters are), so `/zoeken?q=boot` is
the page `/zoeken`. A new term on the same page (SPA navigation) is a new search; the same term twice in a row is one. Do not put personal data in a
search form on purpose; tell visitors in the privacy statement that search terms are measured (cookieless, without link to a person).
**Keeping query parameters away from Umami (`stripParams`).** Umami stores the whole query of every page URL (and the recorder captures the full address
bar). When your URLs carry data you do not want in analytics (configurator state, hardware specs, filters with personal meaning), ask for the names to be
set in the module config `analytics.stripParams` (up to 30 names of `[A-Za-z0-9_.-]`, max 32 characters; `utm_*` and the ad click ids are refused, they
carry the attribution). The SDK then renders `data-before-send="fscUmamiBeforeSend"` and `data-fsc-strip-params` on the Umami tag
(`Analytics::stripParams()`): the helper script takes the parameters out of the url and a same-site referrer of every Umami send, and out of every URL in
the recorder's heatmap and replay uploads; the first-party proxy strips them again server-side. The address bar, links, reloads and sharing are not
touched. Nothing to build; do not add your own `data-before-send`. The native tracker (`fsa.js`) needs no setting: it never sends a query besides the
utm/click id parameters. Text on the page itself (a heading that shows the GPU) is still in a session replay: give that element the class `rr-mask`
(text masked) or `rr-block` (left out) if it matters; the recorder honours both.
**Privacy statement (the site owner must add this when forms and the native engine are on):** "Bij formulieren meten we of je het formulier start en
verstuurt en hoe lang dat duurt, zonder wat je invult. Heb je toestemming gegeven voor statistieken, dan zien we ook bij welk veld je afhaakt (alleen de
naam van het veld, nooit wat je typt)."

No cookies. Without consent nothing is stored on the device (the collector counts with a daily rotating hash); after consent (same banner contract as
above) a random id in `localStorage` (`fsa-id`, never with Global Privacy Control) and heatmap clicks (element selector and position, never text or field values); without consent any stored id is deleted. Paths,
referrers, titles and props lose e-mail addresses, phone numbers and secret-looking segments (`/reset-password/<token>` becomes `/reset-password/[token]`;
UUIDs, long hex, long random strings); URLs keep only the path (max 500 characters) and the utm/click id parameters. Events go to `POST /_fsc/a/e` on this site; the
SDK checks the sitekey (no open relay), strips the id and heatmap clicks again when there is no consent, signs the visitor IP with the per-site key the Hub
gives the server token (`X-Fsc-Client-Ip`/`X-Fsc-Ts`/`X-Fsc-Sig`) and forwards to the collector inside the cluster (`FSC_ANALYTICS_COLLECTOR_URL`, default
`http://collector.analytics.svc.cluster.local/e`, 1.5 s timeout `FSC_ANALYTICS_COLLECTOR_TIMEOUT_MS`). It always answers `202 {}`; a collector outage never
reaches the page. Without a signing key (publishable token, or a Hub that is not set up) the native tracker is not rendered; the collector refuses
every unsigned batch.

- 🚨 **The signing key is a secret.** `getAnalyticsConfig()` never returns it; only the SDK's proxy reads it (`getAnalyticsProxyConfig()`, `@internal`).
  Never call that from site code, print it, log it or put it in a view.
- 🚨 **The visitor IP header must be trustworthy.** The proxy signs the IP from `FSC_IP_HEADER` (default `cf-connecting-ip`). That is only correct when
  every request reaches the pod through Cloudflare and nothing else can set the header (FSS cluster: the nodes' ports 80/443 are closed, only the
  Cloudflare tunnel and the tailnet reach Traefik). A site that can be reached directly must set `FSC_IP_HEADER` to a header its own proxy overwrites,
  or to an empty value (then Laravel's `$request->ip()` counts).
- **Heatmap overlay** (0.11.0): the portal opens a page in a window of the right width with `#fsa_overlay=<token>` (a 10-minute token from the Hub
  for one page of this project, single use). `fsa.js` then takes the token out of the address bar at once, does not measure that view, sets
  `window.fsaOverlayMode` (so `fsc.js` and the first-party Umami tracker and recorder stand down too: no count, no replay) and loads
  `/_fsc/a/overlay.js`, which posts the token to `POST /_fsc/a/overlay` (body, never a URL) and draws the heat over the current box of each element. The SDK forwards the token with the
  server token to the Hub (`getAnalyticsOverlay()`, `@internal`); the Hub only answers for a token of this project. Nothing to configure: same-origin
  script and fetch, styles through the CSSOM only, so `script-src 'self'`, `connect-src 'self'` and `frame-ancestors 'self'` stay as they are (the
  overlay runs in its own window, never in an iframe). Needs a server token (`fsc_srv_`).
- `fsa.js` is served minified (`resources/assets/fsa.min.js`); after changing `resources/assets/fsa.js` run `scripts/build-fsa.sh` (bun) and commit both.
  The JS tests run against both and fail on a stale build. Always first-party, also in
direct mode (then `Content::analyticsCsp()` adds `'self'`). The pod needs network egress to the collector (FSS cluster: NetworkPolicy, done by the platform).

**Attribution.** On the first page of a visit the helper keeps `utm_source/medium/campaign/term/content`, the ad click ids (`gclid`, `gbraid`, `wbraid`, `dclid`,
`gclsrc`, `fbclid`, `msclkid`, `ttclid`, `li_fat_id`, `twclid`, `rdt_cid`, `epik`, `sccid`), the landing URL and an external referrer in `sessionStorage`. Every
`<x-content::form>` sends them along (hidden field `_fsc_attribution`, read by the form route) and Content stores them with the submission (`meta.utm`,
`meta.clickIds`, `meta.landingUrl`, `meta.referrer`). For your own form add `data-fsc-attribution` to the `<form>`, then in the controller:
`$content->submitForm($key, $values, ['meta' => Forms::attributionMeta($request->input('_fsc_attribution'))])`; a fetch-based form can send
`window.fscAnalytics.attribution()` as `_meta`.

**Redirects must keep the query string**, or campaigns are lost: `RedirectMiddleware` keeps it (and keeps at least the utm and click id parameters when the
target has its own query or is absolute). Your own redirects (`redirect()->to(...)`, route redirects, `www` to apex in nginx/Traefik) must pass the query along too
(`$request->getQueryString()`; nginx `return 301 https://example.nl$request_uri;`).

**Privacy text** (privacy page, not the banner): the Umami and native sentences in the table of A11.

Checklist "analytics correct ingericht":

1. Module `analytics` on in Content and ready (`$content->getAnalyticsConfig()['ready'] === true`; `websiteId` set, `domains` = the live hosts).
2. `<x-content::analytics />` in the layout used by every public page (not in admin/account pages if you do not want them counted).
3. `GET /_fsc/a/script.js` returns JavaScript on the live site; in the browser network tab `/_fsc/a/api/send` answers 200 on a page view.
4. Without consent there is no `recorder.js` request; after accepting there is, and `/_fsc/a/api/record` posts appear while clicking. After declining they stop.
5. The cookie banner dispatches `fsc:consent` and stores its choice (`fsc-consent` or `FSC_CONSENT_KEY`).
6. CSP (if any) allows the sources above; no CSP errors in the console.
7. `FSC_IP_HEADER` matches the proxy in front of the site (Cloudflare: `cf-connecting-ip`).
8. Open `/?utm_source=test&gclid=abc`, submit a form: the submission in Content shows the utm and click id. Redirects keep `?utm_...`.
9. The privacy page mentions Umami and the after-consent heatmaps/recordings.
10. Native engine (`engine` native/both): `GET /_fsc/a/fsa.js` and `GET /_fsc/a/overlay.js` return JavaScript, `POST /_fsc/a/e` answers 202 on a page view, `getAnalyticsConfig()['native']`
    has `ready: true` and a `signingKey` (server token), and the pod reaches the collector.

#### Conversion events (0.19.0): `begin_checkout`, `appointment_booked`, `purchase`

The Hub's default goals and funnels ("Afspraak geboekt", "Aankoop", the shop funnel product, checkout, purchase, the appointment funnel) count three events
that the site has to fire. Place one component on the right page; it prints one hidden element and the analytics helper (`fsc.js`, part of
`<x-content::analytics />`) fires it once per page through every active tracker (native `fsa.js` and/or Umami). Cookieless and without consent
(session-level events); nothing is printed or sent when the analytics module is off.

```blade
{{-- checkout page (the page where the visitor fills in the order) --}}
<x-content::begin-checkout :items="count($cart['lines'])" :value="$cart['totalCents'] / 100" />

{{-- confirmation shown after Appointments::book succeeded (render it only on success) --}}
<x-content::appointment-booked :service="$serviceSlug" :reference="$appointment['id']" page="/afspraak-maken" />

{{-- order thank-you page: the order from Orders::get; pass number, total-cents and currency yourself if you have no order array --}}
<x-content::purchase :order="$order" />
```

- `begin_checkout`: optional `items` and `value`. `appointment_booked`: optional `service`, `reference` (booking id: a reload of the confirmation does not count
  twice in the same browser session) and `page`, the path of the booking page, sent as `booking_path` (default: the current path). **Always pass `page`
  when the confirmation is shown on another URL than the booking form**; the Hub reads `booking_path` to learn where the booking page is.
- `purchase` is a revenue event named `purchase`: `fsa.revenue(total, currency, {name: 'purchase', order: <number>})`. Total = `totals.totalCents / 100`
  (VAT included), currency from the order (default `EUR`); the order number is the reference, so a reload of the thank-you page does not count the order
  again. A zero or unknown total prints nothing. On the Umami engine the same call is `umami.track('purchase', {revenue, currency, order})`.
- 🚨 No personal data in props: the components accept only short scalar values, refuse keys such as name, mail, phone, address, note and drop any value with an `@`.
  Never put a name, an e-mail address or an address in a custom event either.
- Custom or non-Blade sites fire the same three by hand (names and shapes are the contract with the Hub, keep them exact):

```js
window.fsa.track('begin_checkout', { items: 2, value: 49.95 });                          // once, when the checkout page is shown
window.fsa.track('appointment_booked', { service: 'knippen', booking_path: '/afspraak' }); // once, after a successful booking
window.fsa.revenue(104.85, 'EUR', { name: 'purchase', order: '0042' });                   // once per order, on the thank-you page
// or for every engine: window.fscAnalytics.track(...) / window.fscAnalytics.revenue(amount, currency, props)
```

### FullStack Intelligence (module `intelligence`, paid add-on, 0.12.0, slots 0.13.0): OFF by default

Do nothing unless FullStack Studio switched Intelligence on for the site. Then, in `.env`: `FSC_INTELLIGENCE_ENABLED=true`, optionally
`FSC_INTELLIGENCE_EXCLUDE_IPS=<office IPs/CIDRs>` (their visits are marked `fsi_ex` and never build a profile) and, on fullstackstudio.nl only,
`FSC_INTELLIGENCE_RECOGNITION_COOKIE=fsi_rec` (the portal recognition cookie). The native proxy then links a CONSENTING browser to its profile
(`ContentClient::identifyVisitor`, after the response, once per browser per 12 h). Without consent: no identify, no cookie read, nothing on the device.
A site form that should link the submission to the visitor may send `window.fsa.pid()` along (null without consent). Never show the visitor
what is known about them ("you viewed SMS 3 times").

#### Member recognition and form linking (0.18.0)

The cookie name `content.intelligence.recognition_cookie` now defaults to `fsi_rec` (empty = off; `FSC_INTELLIGENCE_RECOGNITION_COOKIE_DOMAIN` for a shared
domain). When the Hub project has Intelligence on with the `recognition` opt-in (the site owner switches it on in the Hub), a logged-in member is recognised on
every later visit with a consenting browser. Most sites need ZERO code: inside a Laravel request `$content->members->login/loginTotp/verifyEmail/refreshSession`
send the consented browser id themselves, and the answers of login, loginTotp, refreshSession, logout and logoutAll set or remove the cookie on the response
(switch `content.intelligence.member_recognition`, default on; per call `['pid' => false]` or `['queue' => false]`). Only a site with a fully custom HTTP client
(or the switch off) does it by hand:

```php
use FullStackStudio\Content\Laravel\MemberRecognition;

$answer = $content->members->login($credentials, ['clientIp' => $request->ip(), 'pid' => MemberRecognition::pid($request)]);
MemberRecognition::queue($answer, $request);   // idempotent, also fine next to the automatic path
```

`MemberRecognition::pid($request)` reads the consented `fsa_pid` cookie (null without consent, under `Sec-GPC: 1`, for crawlers); `queue()` sets the cookie from
`recognition: {cookie, value, maxAge}` (HttpOnly, Secure on https, SameSite=Lax, site domain) or removes it when the answer holds `recognition: null` (logout), and does
nothing when the answer has no `recognition` (module or opt-in off) or for a crawler. Never throws. The package exempts the cookie from Laravel's cookie encryption itself.
Forms built with `<x-content::form>` send `_meta.pid` the same way (consenting browsers only), so a submission links the visitor to the e-mail address with no code.
The site's privacy statement must name this: "if you log in, we recognise you on later visits (cookie `fsi_rec`, 6 months) to show relevant content", and it only runs
with analytics consent for the pid part. Never show the visitor what is known about them.

#### Chat widget with recognition (0.20.0)

With `content.intelligence.enabled` on, the package serves `POST /_fsc/i/chat`. Add `open-url` to the widget and the chat is linked to the visitor's
Intelligence profile and, for a logged-in or recognised visitor, to who they are (Direct shows it beside the conversation; the Hub needs Intelligence with
`recognition`). The site adds the consented browser id and the HttpOnly `fsi_rec` cookie server-side, so never print either value into the page:

```blade
<script src="https://hub.fullstackstudio.nl/widget/chat.v1.js" defer></script>
<fsc-chat token="fsc_pub_…" lang="nl" open-url="/_fsc/i/chat"></fsc-chat>
```

Without `open-url` (or on a site without the route) the widget opens at the Hub as before. The cookie only tells the Hub WHO the visitor is; it never
unlocks a member's own data in the chat (orders, appointments, requests, invoices): that still takes the member session (`FscChat.init({ memberSession })`).
The privacy statement text above covers it.

#### Accountgegevens via de chat (Unreleased)

For a site that runs its OWN customer portal (login, invoices, tickets, services) the chat bot can answer a logged-in visitor's questions about their own
account data. The Hub never sees the portal's login: the portal hands out an opaque HttpOnly session handle and answers a signed server-to-server call.

1. **Handle cookie.** Your portal sets an HttpOnly, Secure, SameSite=Lax cookie named `content.intelligence.session_cookie` (default `fsi_sess`, env
   `FSC_INTELLIGENCE_SESSION_COOKIE`) holding a random handle of at most 128 characters `[A-Za-z0-9._-]`; store only its hash next to the portal session, and
   end it with the session. The package never sets it. With `content.intelligence.enabled` on, `POST /_fsc/i/chat` forwards it to the Hub as `session` under the
   same conditions as `recognition` (not an excluded IP, not staff, not a crawler, same site only; a malformed value is dropped). Never print it into the page.
2. **Hub configuration.** In the project's chatbot module settings give `accountData.url` (https) and `accountData.topics` (subset of `invoices`, `tickets`,
   `services`, `appointments`) and the module secret `accountDataSecret` (32-64 characters, generate it in the vault). The data is only used at identity level
   (a recognised portal login) with Intelligence `recognition` on.
3. **Signed call.** The Hub sends `POST <url>` with `Content-Type: application/json`, `X-FSC-Signature` (the webhook scheme, `WebhookSignature`, timestamp = now),
   `X-FSC-Request-Id` (uuid v4) and `User-Agent: FullStackHub-AccountData/1`. Verify the signature over the raw bytes with a 300 s window, dedupe the request id
   and the signature itself for 10 minutes, and check `projectId` against your own Hub project. Register the route outside the `web` group (no session, no CSRF) with a throttle.
   A bad signature is 401 and a malformed body 400 (no detail in the body).
4. **Request body.** `{"version":1,"projectId":"<hub project uuid>","conversation":"<first 16 hex of sha256(conversationId)>","identity":{"source":"fss",
   "kind":"contact","ref":"portal_user:<uuid>"},"session":"<handle>","topic":"invoices","ref":null,"limit":5,"locale":"nl","sentAt":"<iso, milliseconds>","requestId":"<same uuid as X-FSC-Request-Id>"}`. Look the handle up,
   refuse when it is expired, impersonated, or when `identity.ref` is not the session's user (`identity_mismatch`), and answer for THAT user's customer only.
5. **Answer (HTTP 200).** `{"ok":true,"topic":"invoices","items":[{"ref":"F2026-0123","title":"Factuur F2026-0123","status":"open","date":"2026-10-01",
   "amount":"EUR 121,00","open":"EUR 121,00","due":"2026-10-15","note":"..."}],"total":7,"more":true,"link":"https://portal.example.nl/facturen","hint":"..."}` or
   `{"ok":false,"code":"session_invalid|identity_mismatch|unsupported_topic|forbidden|rate_limited|unavailable"}`. The Hub cuts at 10 items, 160 characters per
   title or note, a `ref` of 40 characters `[A-Za-z0-9._-]`, 3072 bytes in total and keeps `link` only when it is https on the same host as `url`; it never stores
   the items. Return only what the portal itself shows (no payment tokens, public links, internal ids, message bodies, other people's data). After
   `session_invalid` or `identity_mismatch` the Hub stops asking for that conversation. The privacy statement must say the chat can look up the account data of a logged-in visitor.

#### Newsletter click links (Unreleased)

The Hub's newsletter rewrites links in every campaign mail to a short redirect (`/n/l/<token>`, on by default per project; the Hub switch is
`clickTracking`). A click counts in the campaign stats (per send and link; the stats show totals only). For a link to THIS site the redirect adds `?fscn=<token>`; with
`content.intelligence.enabled` on, the package then links a consenting browser (the `fsa_pid` cookie; never under `Sec-GPC: 1`, never for crawlers,
staff or `exclude_ips`) to the subscriber's address: one server-side `POST /intelligence/link {pid, newsletterToken}` after the response, once per
browser and token (global middleware `NewsletterClickLink`, `ContentClient::linkNewsletterClick()`). fsa.js and fsc.js remove `fscn` from the address bar
before the first pageview. ZERO code: never read, store, forward or print `fscn` yourself, and do not strip it in your own redirects before the page
renders. The Hub only links with Intelligence `recognition` on, as a claim (a forwarded mail can be clicked by someone else), and never creates a profile.

Rules: load `<x-content::analytics />` (fsa.js) before any other analytics or tag script, so `fscn` is gone before they read the URL; and never
use the full request URL (with its query) for `canonical`, `og:url`, share links or anything stored: build those from the route or the path.

The site's privacy statement must name this, e.g.: "Klik je op een link in onze nieuwsbrief, dan registreren we welke link in welke verzending is aangeklikt, om te zien
welke onderwerpen aanslaan. Heb je op deze site toestemming gegeven voor statistieken, dan koppelen we je bezoek ook aan je inschrijving voor de
nieuwsbrief, zodat we je relevantere inhoud kunnen tonen." (Dutch sites; translate for others.)

#### Personalisation slots (0.13.0, server-side decision 0.14.0): OFF by default

Wrap a part of a page that FullStack Intelligence may personalise. Write the DEFAULT content as always; it stays in the HTML for everyone
(search engines, the edge cache, visitors without JavaScript), so a slot never changes SEO or caching:

```blade
<x-content::slot name="home-hero" as="div" class="hero__copy">
    <h1 data-fsi-field="title">Websites die werken</h1>
    <a href="/contact" data-fsi-href="cta_url" data-fsi-field="cta_label">Plan een kennismaking</a>
    <x-content::variant key="voip">{{-- optional own markup for the variant "voip" --}}</x-content::variant>
</x-content::slot>
<x-content::slot name="chat-opening" :data="true" />   {{-- no visible content: read window.fsiSlots.get('chat-opening') --}}
```

- `name` = the slot key in the Hub (portal: Intelligence, Personalisatie); `as` + other attributes go on the element itself, so the slot can BE the
  existing element (no extra wrapper). Keep the element; do not put the slot around layout grid items that must stay direct children.
- A variant replaces the text of `data-fsi-field="<field>"` elements and the `href` of `data-fsi-href="<field>"` elements (plain text and safe links
  only), or uses its `<x-content::variant key="…">` markup when the site has one. `hide` hides the slot (logged-in customers: no "word klant").
- Off (default): the slot is exactly its element with the default content, no attributes, templates, script or route. On: `FSC_INTELLIGENCE_ENABLED=true`
  and `FSC_INTELLIGENCE_PERSONALIZATION=true` in `.env`, plus the switches in the Hub (global, module setting `personalization`, each slot).
- Since 0.14.0 the decision is rendered on the SERVER: with a signal (same-site Referer on another path, the recognition cookie, or the consented
  `fsa_pid` cookie that fsa.js sets) the slot asks the Hub once per request (`FSC_INTELLIGENCE_SSR_TIMEOUT_MS`, 250) and the variant is in the HTML,
  marked `data-fsi-variant` / `data-fsi-group`; no signal = no Hub call. Such a response is sent `private, no-cache`, so do NOT cache the HTML of
  personalised pages at the edge. A site that edge-caches HTML sets `FSC_INTELLIGENCE_CLIENT_DECIDE=true` (browser path for slots the server did not
  decide). Slot names are learned per page: the first signal view of a new page decides what it already knows.
- Since 0.15.0 `POST /_fsc/i/me` (while `FSC_INTELLIGENCE_ENABLED` is on) answers `{consent, profile, recognized}` for the visitor's own consented browser id (`fsa_pid`) and
  recognition cookie, for a dev panel (`devmode()`); `ContentClient::intelligenceMe()`. Never cached.
- Since 0.16.0 `FSC_PID_COOKIE_DOMAIN` (e.g. `.fullstackstudio.nl`, default empty = host-only) puts the `fsa_pid` cookie on a parent domain so a
  sibling host of the same organisation can read it (FullStack Studio's portal links the earlier profile to the account at registration/login).
  Only set it when such a host exists, and mention it in the site's privacy statement.
- Crawlers, bots, headless browsers, prefetches and requests without a User-Agent never get a variant (default HTML, no Hub call, headers untouched); extend with `FSC_INTELLIGENCE_CRAWLER_PATTERN`.
- Privacy and limits: the `fsa_pid` cookie is ignored under `Sec-GPC: 1`; a referrer only counts when it maps to a real route of the site (answers
  with a referrer are never cached); the decision shares the 120/min per visitor IP limit of `/decide` (over it = default, no Hub call); Hub answers
  slower than 150 ms count toward the 10 s breaker (three within 30 s). Learned slot lists are stored per ROUTE after a 2xx response only.
- Two gaps of the `private, no-cache` header: it is set by an event after the middleware stack, so (1) a view rendered INSIDE a streamed
  response (`response()->stream`, `streamView`) is sent before it can be set, and (2) a server-side response cache middleware (e.g. spatie
  responsecache) stores the page before the header exists. For both, put `FullStackStudio\Content\Laravel\PrivatiseSlotResponses` as the
  OUTERMOST middleware of those routes (same effect, applied while the response travels back), or do not cache/stream pages with slots.
- The browser step (`/_fsc/i/slots.js`, loaded once) only measures server-decided slots. Its own path (client_decide) swaps only when the page cannot move (no CLS) and within `FSC_INTELLIGENCE_SWAP_DEADLINE_MS`
  (1500); a 10% control group keeps the default. It measures `fsi_slot_view` / `fsi_slot_click` through the tracker; the Hub reports uplift per variant.
- Variant content in the Hub must never tell the visitor what we saw (the Hub refuses obvious phrases). Give images in a variant fixed dimensions.
- JS: `fsiSlots.ready(fn)`, `fsiSlots.get(name)` -> `{variant, group, fields}` or null, `fsiSlots.view(name)` (data slots: report when shown).

#### Recommended products (unreleased): ids ranked in the Hub, the site renders

"You might also like" without any tracking code on the site. The Hub ranks product ids (the hot topics of the consenting visitor, mapped to your product
categories first, then the best sellers of the last 30 days, then the newest products; only active products that can be bought) and the site renders them:

```php
$ids = $content->products->recommended($pid, 8);              // list<string>, best first
$products = $content->products->recommendedProducts($pid, 8); // the same, hydrated with products->get() (a gone or sold-out product is skipped; one `get()` per id, one after the other, so keep the limit small)
$answer = $content->products->recommendations($pid, 8);       // {active, source, ids}
```

- Server token only (a pub token gets 403). `$pid` is the consented browser id, sent in the header `X-FSI-Pid` (never in the URL): in Laravel `IntelligenceProxy::pid($request)` (the `fsa_pid` cookie, null without
  consent, for crawlers and under `Sec-GPC: 1`). No `pid`, an unknown one or a suppressed browser all give the same fallback list. Pass `['gpc' => true]` in the
  options when the request carried `Sec-GPC: 1`; `['locale' => 'en']` for another language than the project default. `$limit` is 1 to 24 (default 8).
- Works with Intelligence OFF too: `active` is then `false` and the ids are the fallback (best sellers, newest), so the block never has to hide. Interest ranking
  needs the module `intelligence` with `personalization: true` and the global switches of the Hub; it only uses categories derived from the shop's own product
  categories (`drv:product:<slug>`), so there is nothing to configure.
- Not cached by the SDK (the answer depends on the visitor). The Hub caches the id list for 60 seconds per topic set, never per browser id, so a product that sells out
  can show for up to a minute. Limit: 600 calls per minute per token (429 `rate_limited`: show your own list).
- Name it in the privacy statement when you personalise ("products shown to you may depend on the pages you viewed, only with your consent"). Never show why.

```blade
@php
    $pid = \FullStackStudio\Content\Laravel\IntelligenceProxy::pid(request());
    try {
        $recommended = app(\FullStackStudio\Content\ContentClient::class)->products->recommendedProducts($pid, 4, ['gpc' => request()->header('Sec-GPC') === '1']);
    } catch (\FullStackStudio\Content\ContentException) {
        $recommended = []; // the Hub is away or the module is off: render nothing
    }
@endphp
@if ($recommended !== [])
    <section class="recommended">
        <h2>Misschien ook interessant</h2>
        @foreach ($recommended as $product)
            <a href="{{ route('product', $product['slug']) }}">
                @if ($product['cover'] ?? null)<x-content::image :media="$product['cover']" :alt="$product['name']" />@endif
                <span>{{ $product['name'] }}</span>
            </a>
        @endforeach
    </section>
@endif
```

### Dev panel (0.17.0): `?fsc_devmode=1`

Every site gets a dev panel for free; it is off for everybody. Visit any page with `?fsc_devmode=1` (sets the cookie `fsc_devmode`, redirects) and `?fsc_devmode=0` to
leave. Only a request with the cookie gets two script tags in the `<head>` (from `<x-content::head />`, or `<x-content::devmode />` when a layout has no head component),
and that response is `private, no-cache`; no devmode bit exists in the HTML otherwise. **A CDN that caches HTML must bypass its cache when the Cookie header contains
`fsc_devmode=1`** (Cloudflare: add `not http.cookie contains "fsc_devmode=1"` to the cache rule), or the panel is cached into the page / the page is served without it.
The panel shows the visitor's ids and Intelligence profile, display switches (reduced motion, Save-Data, no WebGL, weak device; this browser only, via `html[data-fsc-*]`
attributes and `window.fscDev.has()`) and the page's slot decisions.

Wiring per site (all in `config/content.php` -> `devmode`): `portal_url` (e.g. `https://portal.example.nl/websites/<id>/intelligence/bezoeker/{ref}`, no link when empty),
`scripts` (same-origin scripts that add your own switches or sections: `(window.fscDevExtensions = window.fscDevExtensions || []).push({ id, title, flags: [{ id, label, hint }], mount(ctx), render(host, ctx) })`),
`aliases` (extra console names for `devmode()`), and three CSS variables to keep your floating buttons free: `--fsc-dev-top` (desktop offset from the top, below a sticky header),
`--fsc-dev-bottom` (space kept free at the bottom: the desktop panel stops above it, the phone sheet is raised by it) and `--fsc-dev-pill-bottom` (pill on a phone).

### Cache and webhook invalidation

Reads are cached under tags (`content:articles`, `content:article:<slug>`, `content:page:<path>`, `content:seo`, ... see `FullStackStudio\Content\Tags`) in your Laravel
cache store (default TTL 3600 s as safety net). Writes and `submitForm` are never cached. For "immediate" updates:

1. In Content create a webhook to `https://<your-site>/content/webhook`; put its secret in `FSC_WEBHOOK_SECRET`.
2. That is all: the route registers itself once the secret is set (`FSC_WEBHOOK_ENABLED=false` switches it off; `Content::routes()` registers it in a routes file of your own). The route verifies the signature against the raw body, invalidates the tags,
   dispatches `FullStackStudio\Content\Laravel\Events\ContentWebhookReceived` (`->event`, `->tags`) and answers 200 (401 bad signature, 500 secret missing).
   It uses the `api` middleware group (no CSRF). If you register it in `web`, exempt it: `$middleware->validateCsrfTokens(except: ['content/webhook'])`.

Do not write your own cache layer on top and do not cache Content responses in views for long. With a file cache and several replicas the webhook only clears the replica it
reaches: use a shared store (`FSC_CACHE_STORE=redis`) or accept the TTL.

### Other modules (brief; what to build per module: "Als de module X aanstaat")

Properties on the client, inputs/outputs plain arrays, call options last: `products`, `cart`, `orders`, `payments`, `discounts`, `shipping`
(webshop: price with `cart->applyCode`, then `orders->place`, then `payments->startForOrder` and redirect to `payment.checkoutUrl`; pass `expectedTotalCents`; keep `accessToken` out of URLs; optional method choice via `payments->methods()` and the `$method` argument),
`members` (login incl. two-factor; keep the session token in an httpOnly cookie), `appointments`, `tickets` (uploads via `Http\UploadFile`), `customers`, `invoices`, `newsletter`
(`subscribe`/`confirm`/`unsubscribe`), `returns`, `reviews`, `downloads`, `events`, `faq`, `legal`, `chat` (store the conversation token), `admin` (write routes; server token + scopes).
Details and examples: README sections "Modules", "Webshop", "Members", "Chat", "Files and uploads".

### Error monitoring (GlitchTip, module `errors`)

One switch: FullStack Studio turns the module `errors` on for the project in Content. Content then creates (or takes over the existing) GlitchTip
project and hands the DSNs to the site via `GET /api/v1/project/errors` (server token, scope `errors:read`). The SDK does the rest:

- **Backend**: on by default. Every exception Laravel reports (your `dontReport`/`report()` rules apply) goes to GlitchTip after the response. Nothing to
  register. If the site still has its own `sentry/sentry-laravel` with a DSN (`sentry.dsn`), the SDK stays quiet: remove that package/DSN when switching.
- **Browser**: `<x-content::head />` in the `<head>` of the layout prints it (the old `<x-content::errors />` does the same; both take `nonce`). It renders a JSON config block and
  `<script src="/_fsc/e/reporter.js" defer>` from your own domain, and the reporter posts to the first-party tunnel `POST /_fsc/e/envelope` on your own
  domain, which forwards server-side. **CSP needs nothing extra** (`script-src 'self'`, `connect-src 'self'` are enough) and ad blockers do not block it.
- Never in `local`/`testing`. The release is the full Git SHA from the image build (`FSS_RELEASE`, else `APP_BUILD_SHA`, else `SENTRY_RELEASE`).

What is sent: exception class, the message after the scrubber (emails, phone numbers, tokens/keys, uuids, IBAN, postcode, IP, long numbers, SQL and
bindings, URL query strings and anything in quotes are removed; an empty result becomes `[message removed]`), source locations (relative path, line,
function; vendor marked), the route **template** (`/blog/{slug}`, never the path), environment, release. In the browser only uncaught errors and unhandled
rejections whose stack has a frame of one of your own scripts. What is never sent: request URL/query/body, headers, cookies, session, user, IP, form
values, breadcrumbs, context, stack variables, source code.

- Never put personal data (names, emails, addresses, order contents) in exception messages: write `throw new RuntimeException('Order not paid')`, log the id
  yourself if needed. Names cannot be recognised by the scrubber.
- Do not add `sentry/sentry-laravel` or `@sentry/browser` next to this; do not report from the browser to another host; do not change the tunnel path.
- Env (optional): `FSC_ERRORS_ENABLED=false` switches everything off, `FSC_ERRORS_BACKEND` / `FSC_ERRORS_BROWSER` one side, `FSC_ERRORS_ENVIRONMENT` (e.g.
  `staging`), `FSC_ERRORS_DSN` / `FSC_ERRORS_BROWSER_DSN` override Content, `FSC_ERRORS_TUNNEL_TARGET=public` when the pod has no egress to the private ingest.
- Network: the backend and the tunnel send to the private ingest `errors.int0.net` (needs an egress NetworkPolicy to `100.64.0.1/32` TCP 443 on the FSS
  cluster) and fall back to the public ingest `errors.fullstackstudio.nl` when that does not answer.

Checklist for a site:
1. `composer update fullstackstudio/content` (>= 0.6.0); `FSC_SERVER_TOKEN` has the scope `errors:read` (a new server token has it; an older token gets it via "Rechten wijzigen", no new token needed).
2. Ask FullStack Studio to switch the module `errors` on (or check `GET /api/v1/project/errors` answers `status: ready`).
3. `<x-content::errors />` in the `<head>` of every layout; remove any old Sentry/GlitchTip code and `SENTRY_*` env.
4. The image build passes the commit as `FSS_RELEASE`; the egress policy to `errors.int0.net` exists (else set `FSC_ERRORS_TUNNEL_TARGET=public`).
5. Verify once with a synthetic exception from the console (`report(new RuntimeException('canary'))`) and a thrown error in a test browser; never via a
   public debug route or a real form.

## Rules (do not)

- Keep URLs 1:1 with what Content knows. Do not invent routes for content that Content serves, and do not change slugs/paths in code.
- Never commit or bake in secrets (`FSC_SERVER_TOKEN`, `FSC_WEBHOOK_SECRET`, `APP_KEY`); they are runtime environment variables. Do not echo them in logs or views.
- No SMTP/mail sending for forms in the site, no copy of managed content in the repo.
- Always handle `ContentException`; 404 -> 404, anything else -> `report($e)` + 503. Do not catch and silently render empty content for a failing detail page.
- Do not show drafts (see above). Do not pass user input as `baseUrl`; do not use `http://` base URLs except localhost.
- Do not render HTML from other sources through `article-body`/`page-blocks` (they print Content's sanitized HTML unescaped).
- Do not expose the server token or call write routes (`admin`) from user-reachable code paths without your own authorization.
- Do not use `Http::fake()` for the SDK: it uses its own cURL transport.
- Do not call the address endpoints from the browser with a token, and do not log addresses or address queries.
- Do not load Umami's `recorder.js` yourself or start it before consent, do not add cookies or an id of your own to analytics, and do not drop the query string on redirects.

## Laravel-site pitfalls

Moved to A4 (https, proxy, sessions, nginx buffers) and "Common mistakes" under "Controleer je site".

## Testing

No network in tests. Give the client a fake `FullStackStudio\Content\Http\Transport` (`send(Request): Response`; `new Response($status, $headersLowercase, $jsonBody)`) and bind it:

```php
$this->app->singleton(ContentClient::class, fn () => new ContentClient(['token' => 'fsc_srv_test', 'transport' => $fake]));
```

`ClientOptions` keys: `token`, `baseUrl`, `timeoutMs`, `clientIp`, `transport`, `cache`, `cacheTtl`. `WebhookVerifier::sign($secret, $rawBody)` computes a valid
`X-FSC-Signature` for webhook tests. The package's own test fake lives in the package repository (`tests/Support/FakeTransport.php`) and is not installed with it.

## Version and docs

This guide describes the installed version of the package (see `CHANGELOG.md`, newest first). Full docs: `README.md` (Quick start, Modules, Tokens, Cache and webhooks, Laravel, Blade components,
Errors, Transports). API reference: `docs/api-v1.md` in the Content repository. `php artisan fsc:agents` (re)writes the pointer block in the site's `AGENTS.md`;
`php artisan fsc:doctor` checks a site against "Altijd verplicht".
