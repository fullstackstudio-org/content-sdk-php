# fullstackstudio/content (PHP)

PHP SDK for [FullStack Hub](https://hub.fullstackstudio.nl): a typed-by-convention client for `/api/v1`, a tag-based read cache,
webhook verification and a Laravel integration.

- PHP 8.2 or newer, `ext-curl` and `ext-json`. No other runtime dependency: Laravel, PSR-18 and PSR-16 are optional.
- Responses are plain associative arrays (the JSON as the API sends it, single objects unwrapped).
- Every failure is a `ContentException`. The token never appears in a message.

## Install

The package is public on GitHub ([`fullstackstudio-org/content-sdk-php`](https://github.com/fullstackstudio-org/content-sdk-php), MIT); no
token or SSH key is needed, so a Docker build can install it as-is. Until it is listed on Packagist, add the repository:

```json
{
    "repositories": [{ "type": "vcs", "url": "https://github.com/fullstackstudio-org/content-sdk-php" }],
    "require": { "fullstackstudio/content": "^0.32" }
}
```

Once it is on Packagist, `composer require fullstackstudio/content` is enough and the `repositories` entry can go.

**Laravel: run `php artisan content:install`** on a fresh app. It writes the layout (`<x-content::head />`, `@yield('content')`, `<x-content::scripts />`), the
marked `--fsc-*` theme block in `resources/css/app.css`, the env keys in `.env.example`, a sparse `config/content.php`, the `AGENTS.md` pointer (below) and, with `--docker`, the image
files; then it runs `fsc:doctor --skip-env`. Idempotent, never overwrites without `--force`. From there the package serves the site by itself: Hub pages, articles, legal texts, `sitemap.xml`,
`robots.txt`, `api/health`, redirects, https, error pages, the cookie banner and the webhook (see "Out of the box" below).

**After installing, run `php artisan fsc:agents`** (Laravel; `content:install` does it for you). It adds a short marked block to your project's `AGENTS.md` (created if missing; and `@AGENTS.md` to an
existing `CLAUDE.md`) that points AI coding agents at [`AGENTS.md`](AGENTS.md) of this package, the integration guide with recipes and rules. It is idempotent and only
touches the text between `<!-- fullstack-content:start -->` and `<!-- fullstack-content:end -->`.

**Then run `php artisan fsc:doctor`** until it shows no `FOUT` line. It checks the items every site needs (AGENTS.md, "Altijd verplicht"): env keys, https
forcing, sessions not in a cookie, the layout components, which features are automatic and which the site overrides, the webhook/form routes, a cookie banner, error pages,
no secrets in views. `--skip-env` skips the secret checks, `--online` also asks the Hub which modules are on, `--strict` fails on warnings too.

## Quick start (any PHP)

```php
use FullStackStudio\Content\ContentClient;

$content = ContentClient::create(['token' => getenv('FSC_SERVER_TOKEN')]);

$article = $content->getArticle('hello', ['locale' => 'en']);          // the article (404 throws)
$list = $content->listArticles(['status' => 'published', 'limit' => 10]); // ['articles' => [...], 'page', 'limit', 'total']
$page = $content->getPage('/services/web-design');                       // by id or path
$content->submitForm('contact', ['name' => 'Jan', 'email' => 'jan@example.nl'], ['clientIp' => $_SERVER['REMOTE_ADDR']]);
$content->admin->publishArticle($article['id']);                         // write routes (server token + scopes)
```

Options go in the last array argument of every method: `timeoutMs`, `clientIp`, `cache` (false skips the cache), `tags`, `ttl`.
`submitForm` also takes `meta` and `turnstileToken`, and accepts files (below). `listCategories` takes its params first (the JS SDK has options first).

**File uploads in forms.** A value for a `file` field of the form is an `SplFileInfo` (a Laravel/Symfony `UploadedFile` is one), an `Http\UploadFile`, or a list of them:

```php
$content->submitForm('job', ['name' => 'Jan', 'cv' => new SplFileInfo('/tmp/cv.pdf'), 'photos' => [$a, $b]], ['clientIp' => $ip]);
```

With files the request is `multipart/form-data` (booleans as `"true"`/`"false"`, `_meta` as a JSON text part; works through the cURL and the PSR-18
transport alike), without files it is the usual JSON request. Content validates count, size, type (400/413/415); at most 50 MB per submission. A server token
reads the files of a submission (`files` array on the submission) and downloads one with
`$content->downloadSubmissionFile($formKey, $submissionId, $fileId)`, which returns `['bytes', 'contentType', 'fileName']`.

Available on the client itself: `getProject`, `listArticles`, `getArticle`, `listCategories`, `getTranslations`, `listPages`, `getPage`,
`getForm`, `submitForm`, `downloadSubmissionFile`, `restartFormPayment`, `listMedia`, `getMedia`, `mediaUrl`, `assetUrl`, `listRedirects`, `resolveRedirect`,
`getSeo`, `getSitemap`, `search`, `getConsentConfig`, `recordConsent`. Everything else lives in a module (next section).

## Modules

Every module of the JavaScript SDK has a PHP counterpart with the same name and the same method names. Inputs are plain arrays shaped like the
API, results are the same arrays the JS SDK returns (single objects unwrapped, lists with `total`). The call options (`timeoutMs`, `clientIp`,
`cache`, `tags`, `ttl`, plus `memberSession`, `idempotencyKey`, `files`, `orderToken` where a method takes them) are the LAST argument.

| Module | What it does |
|---|---|
| `$content->products` | `list`, `get`, `categories` (also with a pub token); `recommended` / `recommendations` / `recommendedProducts` (ids ranked by FullStack Intelligence, server token); manage products, variants, atomic `setStock` |
| `$content->cart` / `$content->orders` | price a cart with a discount code and shipping, then `orders->place([...], ['memberSession' => ...])`; `get`, `list`, `transition`, `cancel`, `update`, `revisions` |
| `$content->payments` | `startForOrder` (send the buyer to `payment.checkoutUrl`; optional last argument `$method`, an id from `methods()`), `listForOrder`, `list`, `methods`, `start`, `get`, `refund` (always pass a `requestId`) |
| `$content->discounts`, `$content->shipping` | manage discount codes and shipping methods |
| `$content->members` | register, login (+ two-factor), `me`, password reset, sessions; admin `list`, `block`, `resetTotp`, ... (server token only) |
| `$content->appointments` | `services`, `availability`, `book` (pub token ok), `cancelWithToken`; agenda management |
| `$content->tickets` | `create` (with `UploadFile`s and an idempotency key), `getByToken`, `replyByToken`, member `list`/`get`/`reply`, attachments |
| `$content->customers` | your customers' file: CRUD, notes, linked members, orders, invoices |
| `$content->invoices` | drafts, `finalize`, credit notes, `pdf`, `send`, and the buyer's pay-token page: `byToken`, `payByToken` |
| `$content->newsletter` | `subscribe`/`confirm`/`unsubscribe` (pub token ok); `lists`, `subscribers`, `campaigns` |
| `$content->returns`, `reviews`, `downloads` | returns, product reviews, digital downloads |
| `$content->events`, `$content->faq` | events with registration and check-in (`ticketTypes`), the FAQ (`categories`, `items`) |
| `$content->legal` | legal documents: the version in force, PDFs, proof of acceptance; with a server token `documents` (versions and publishing) |
| `$content->chat` | the chatbot: `config`, `open`, `send`, `get`, `feedback`, `verifyRequest`/`verifyConfirm`, `close`; `list` with a server token |
| `$content->admin` | write routes of articles, categories, pages, redirects, SEO, media, webhooks |
| `$content->settings` | the dynamic site settings (key = value, filled in by the customer): `all`, `get`, `has`, `missing`, `define`; `Settings::hoursLines()` (no module, see below) |

Reads that the JS SDK tags for its cache (products, product categories, appointment services, FAQ, legal) are cached the same way here; writes,
orders, members, payments and everything with a personal token are never cached. Binary results (invoice PDF, ticket attachment, legal PDF,
subscriber export) come back as `['bytes' => ..., 'contentType' => ..., 'fileName' => ...]`.

### Webshop: price, order, pay

```php
$cart = $content->cart->applyCode([
    'lines' => [['variantId' => $variantId, 'quantity' => 2]],
    'code' => 'ZOMER',
    'country' => 'NL',
], ['clientIp' => $request->ip()]);                       // the server prices it; show $cart to the buyer

$placed = $content->orders->place([
    'lines' => [['variantId' => $variantId, 'quantity' => 2]],
    'email' => 'jan@example.nl',
    'discountCode' => 'ZOMER',
    'expectedTotalCents' => $cart['totals']['totalCents'],         // a 409 `price_changed` instead of a surprise
], ['memberSession' => $session, 'clientIp' => $request->ip()]);

$payment = $content->payments->startForOrder($placed['order']['id']);
header('Location: ' . $payment['payment']['checkoutUrl']); // keep $placed['accessToken'] for returns and downloads, never in a URL
```

### Members: login with two-factor authentication

Before the first sign-up, set `verifyUrl` and `resetUrl` of the Members module in the Hub to pages of your site
(`https://www.example.nl/verify-email?token={token}`, `https://www.example.nl/reset-password?token={token}`). Email confirmation is on by default:
without `verifyUrl` the Hub refuses every registration (`409 conflict`). `php artisan fsc:doctor --online` checks both links.

```php
$login = $content->members->login(['email' => $email, 'password' => $password], ['clientIp' => $ip]);

if (($login['status'] ?? null) === 'totp_required') {                     // no session yet: ask for the code
    $login = $content->members->loginTotp(['challengeToken' => $login['challengeToken'], 'code' => $code], ['clientIp' => $ip]);
}

$token = $login['session']['token'];                                       // keep it in an httpOnly cookie, never in a URL
$me = $content->members->me(['session' => $token]);                         // travels as X-FSC-Member-Session
$content->members->logout(['session' => $token]);
```

With FullStack Intelligence recognition on (Hub opt-in) a Laravel site needs no extra code (0.18.0): the member calls send the consented browser id and set or remove
the recognition cookie themselves (`content.intelligence.member_recognition`). Custom HTTP client: pass `['pid' => MemberRecognition::pid($request)]` and call
`MemberRecognition::queue($answer, $request)`.

`setupTotp` / `confirmTotp` take either `['session' => ..., 'password' => ...]` or the `['setupToken' => ...]` from `login`;
`disableTotp` and `regenerateRecoveryCodes` take a `code` or a `recoveryCode`. Recovery codes are only in the confirm response.

### Chat

```php
$opened = $content->chat->open(['locale' => 'nl'], ['clientIp' => $ip]);
$id = $opened['conversationId'];
$conversationToken = $opened['conversationToken'];        // the only key to this conversation: store it, pass it to every call

$answer = $content->chat->send($id, $conversationToken, 'Wanneer ben ik open?', ['clientIp' => $ip]);
$content->chat->feedback($id, $conversationToken, $answer['message']['id'], 1);
```

The token goes in `X-FSC-Conversation`, never in a URL. A conversation that belongs to a member needs `['memberSession' => ...]` on every call.
`open` also takes `pid` (consented `fsa_pid`) and `recognition` (the `fsi_rec` value) so the Hub links the conversation to the visitor's Intelligence
profile and verified identity; the browser widget does this through the site with `<fsc-chat open-url="/_fsc/i/chat">` (Laravel, 0.20.0).

### Files and uploads

Files are `UploadFile` objects. A ticket with attachments goes as multipart (`data` plus one `files` part per file):

```php
use FullStackStudio\Content\Http\UploadFile;

$content->tickets->create(
    ['subject' => 'Het werkt niet', 'message' => '...', 'requester' => ['email' => 'jan@example.nl']],
    ['files' => [new UploadFile(file_get_contents($path), 'scherm.png', 'image/png')], 'idempotencyKey' => $key, 'clientIp' => $ip],
);
```

## Tokens

- `fsc_srv_...` is a **server token**: full API within its scopes. This SDK always runs on your server; never ship it to a browser.
- `fsc_pub_...` only reads published content and submits forms.
- `X-FSC-Client-Ip` (the visitor's IP, for per-visitor limits) is sent **only with a server token**, from the `clientIp` call option or
  the client's `clientIp` option. Values that are not an IP are dropped.
- `baseUrl` must be `https` (plain `http` is only accepted for `localhost`/`127.0.0.1`), because the token travels with every request.

## Cache and webhooks

Pass a cache and every read is cached under tags (`content:articles`, `content:article:<slug>`, ...; see `Tags`). Writes and
`submitForm` are never cached. The default lifetime is one hour, a safety net: the webhook provides "immediate".

```php
use FullStackStudio\Content\Cache\{LaravelStore, Psr16Store, VersionedTagCache};

$cache = new VersionedTagCache(new Psr16Store($anyPsr16Cache)); // or new LaravelStore(Cache::store('redis'))
$content = ContentClient::create(['token' => $token, 'cache' => $cache, 'cacheTtl' => 3600]);
```

`VersionedTagCache` keeps a version per tag inside the key, so it works on file, database and Redis stores without cache-tag support.
Stale entries expire on their own.

Create the webhook in the admin (or `$content->admin->createWebhook([...])`; the secret is returned only once) and put it in
`FSC_WEBHOOK_SECRET`. In any framework:

```php
use FullStackStudio\Content\{Tags};
use FullStackStudio\Content\Webhooks\WebhookVerifier;

$result = WebhookVerifier::verify($rawBody, $_SERVER['HTTP_X_FSC_SIGNATURE'] ?? null, $secret); // RAW body, not decoded JSON
if (!$result->ok) { http_response_code(401); exit; }
$cache->invalidateTags(Tags::forEvent($result->event));
```

Verification is constant-time, accepts a timestamp within 5 minutes (`$tolerance`), and tries every `v1=` (secret rotation).
`WebhookVerifier::sign()` computes the header for tests. `Events::ALL` lists the event types.

## Site settings (no module)

Key = value settings that the builder defines in code and the customer fills in in the portal: API keys, texts, opening hours, links. Types: `text`, `textarea`,
`number`, `boolean`, `select`, `date`, `time`, `url`, `email`, `phone`, `color`, `hours`; a field can be `secret` (encrypted, never readable in the portal) or `public`
(readable with a publishable token). No module. A server token reads the non-secret values; secrets need the scope `settings:read`, and `define()` / `fsc:settings sync`
needs `settings:define` (new server tokens have both).

```php
$content->getSettings();                         // ['site_name' => 'Bakkerij', 'phone' => null, ...]
$content->settings->get('phone', '020 000 0000'); // the customer's value, else the definition's default, else this fallback
$content->settings->has('banner');               // a value that is not null
$content->settings->missing();                   // required keys without a value
$content->settings->define([['key' => 'phone', 'title' => 'Telefoon', 'type' => 'phone']], prune: false, dryRun: false); // server token
Settings::hoursLines($content->settings->get('opening_hours', []), 'nl'); // ['Maandag 09:00 - 17:00', ..., 'Zondag gesloten']
```

The answer is cached under `content:settings` and cleared by the webhook event `settings.updated`. It can hold decrypted secrets, so the cache item is sealed with AES-256-GCM
under a key derived from the token (a cache file without the token is unreadable); keep secrets on the server. Laravel: `Content::setting('key', $default)`, the definitions
file `content-settings.json` and `php artisan fsc:settings sync [--dry-run] [--prune] [--allow-clear] [--file=]` (run it in the entrypoint after `config:cache`, as `php artisan fsc:settings sync || true`);
A sync that would wipe a filled-in value (`wouldClear`) refuses with exit 1 unless `--allow-clear` (never in the entrypoint). `Content::setting()` never throws; during a Hub outage the
SDK answers from a sealed copy of the last successful read (30 days). `php artisan fsc:doctor` checks the file, and with `--online` warns about required settings that are still empty and about missing scopes. Details: `AGENTS.md` ("Site settings").

## Laravel (11, 12 and 13)

The service provider and the `Content` facade are auto-discovered.

```bash
composer require fullstackstudio/content
php artisan content:install                        # fresh app: layout, theme variables, env keys, config/content.php (--docker: the image files)
php artisan vendor:publish --tag=content-config    # optional: the full config
```

```dotenv
FSC_SERVER_TOKEN=fsc_srv_...
FSC_WEBHOOK_SECRET=fsc_whsec_...
# optional: FSC_API_URL, FSC_CACHE_STORE, FSC_CACHE_TTL, FSC_CACHE_ENABLED, FSC_WEBHOOK_ENABLED, FSC_WEBHOOK_PATH
```

### Out of the box

With the package installed the site needs no routes, controllers or views for Hub content. A route or view of the site itself always wins, one switch turns a feature off
(`FSC_AUTO=false` for all, `FSC_AUTO_<FEATURE>=false` for one), and `php artisan fsc:doctor` shows per feature whether it is automatic, overridden or off:

| Feature | Switch | What it does |
|---|---|---|
| Pages, articles, categories, legal texts, events | `FSC_AUTO_PAGES`, `_ARTICLES`, `_LEGAL` (events: `content.links.event`) | one fallback route resolves any path (home page, SEO article path, `/privacyverklaring`, ...) and renders the default views in your layout |
| `sitemap.xml`, `robots.txt`, `api/health` | `FSC_AUTO_SITEMAP`, `_ROBOTS`, `_HEALTH` | Hub entries plus the site's own parameterless GET pages (`->noSitemap()` to leave one out); robots from the SEO settings; liveness without a Hub call |
| Redirects, https, proxies | `FSC_AUTO_REDIRECTS`, `FSC_AUTO_PLATFORM` | `RedirectMiddleware` first in the `web` group, trusted proxies, `URL::forceScheme('https')` in production |
| Error pages | `FSC_AUTO_ERRORS` | a `ContentException` becomes 404 or 503; default `errors/404` (in your layout) and standalone `errors/503` |
| Cookie banner | `FSC_AUTO_CONSENT` | inside `<x-content::scripts />`, texts from the Hub, record route `POST /_fsc/c` |
| Webhook | `FSC_WEBHOOK_SECRET` set (`FSC_WEBHOOK_ENABLED=false` switches off) | `POST content/webhook` |
| Trailing slash | `FSC_AUTO_TRAILING_SLASH` (off by default) | slashed page URLs everywhere and a 301 from the form without |

Layout: `<x-content::head />` in `<head>` (meta, hreflang, JSON-LD, site standards, error reporter) and `<x-content::scripts />` before `</body>` (banner, owner code, analytics).
A designed page of the site is a route and a view, with its own meta through `Content::seo([...])` or `:meta` on the head. Override levels and the migration of an existing
site: `AGENTS.md`, "Overschrijven" and "Bestaande site omzetten".

```php
use FullStackStudio\Content\Laravel\Facades\Content;

$articles = Content::listArticles(['limit' => 5]);
```

The client is a singleton (`app(ContentClient::class)`) that caches reads in your Laravel cache and forwards the request's IP.

**Webhook route** (automatic once `FSC_WEBHOOK_SECRET` is set; `FSC_WEBHOOK_ENABLED=false` switches it off, `FSC_WEBHOOK_ENABLED=true` registers it without a secret, or call
`Content::routes()` in a routes file). It registers `POST content/webhook` (name `content.webhook`) which verifies the signature, invalidates the tags, dispatches
`FullStackStudio\Content\Laravel\Events\ContentWebhookReceived` and answers 200 (401 for a bad signature). The route uses the `api`
middleware group, which has no CSRF protection. If you register it in the `web` group, exempt it:
`$middleware->validateCsrfTokens(except: ['content/webhook']);`.

**Redirects**: `FullStackStudio\Content\Laravel\RedirectMiddleware` is put first in the `web` group by the package (`FSC_AUTO_REDIRECTS`); a site that builds its own group adds it early. It looks up GET/HEAD paths (skipping
`/api`, `/build`, `/storage`, `/_fsc` and files with an extension), caches the answers under the `content:redirects` tag and pauses for 15
seconds if Content is down.

**SEO**: `<x-content::head />` in `<head>` prints title, description, canonical, robots, Open Graph, Twitter, hreflang and JSON-LD for the page being rendered (the older
`<x-content::meta :page="$article" path="/blog/{{ $article['slug'] }}" type="article" />` keeps working). Without Blade: `Seo::meta($seo, $page, [...])` and `Seo::html($meta)`.

**Sitemap**: automatic (`/sitemap.xml`). A site with its own route: `Route::get('sitemap.xml', fn () => FullStackStudio\Content\Laravel\Sitemap::response(['localePrefix' => fn ($l) => $l === 'nl' ? '' : "/$l"]));`

## Blade components

The same building blocks as the React subpath of the JS SDK, as Blade components under the `content::` namespace (Laravel only). The markup uses the
`fsc-*` class names of the optional stylesheet:

```bash
php artisan vendor:publish --tag=content-assets   # public/vendor/content/content.css (optional: the page blocks print their own inline copy, see AGENTS.md A18)
php artisan vendor:publish --tag=content-views    # optional: copy every view to resources/views/vendor/content to edit them
```

```blade
<x-content::article-body :html="$article['bodyHtml']" class="prose" />

<x-content::page-blocks :blocks="$page['blocks']" :media="$page['media']" />

<x-content::image :media="$article['cover']" sizes="(min-width: 768px) 50vw, 100vw" />

<x-content::form form-key="contact" />
```

- **`article-body`** prints `bodyHtml` unescaped. That is safe only because Content sanitizes it on save (allowlisted tags, no scripts, no event handlers, no
  `javascript:` links); never pass it HTML from anywhere else. `tag="article"` changes the wrapping element.
  Content produced by the Hub rich editor (`div.fsc-rt-*` blocks, native `table`, `hr`) gets one small inline `<style>` per request. The rules
  live in the cascade layer `fsc-rich` and every selector has zero specificity. The nonce defaults to the Vite CSP nonce, or pass `nonce="..."`.
  `page-blocks` (`richText`, `columns`) does the same. Overriding: unlayered CSS of your own always wins (no setup). With Tailwind v4 or any other
  layered CSS the layer must rank below yours, and layer order is fixed by the first mention: `<x-content::head />` prints `<style>@layer fsc-rich;</style>`,
  so put it **before** your stylesheet / `@vite` in `<head>`. (If you cannot, start your CSS with `@layer fsc-rich;`.) Otherwise the late `<style>` in the body would
  rank above your `base`/`components`/`utilities` layers.
- **`page-blocks`** renders every block type that has a view (`richText`, `image`, `gallery`, `cta`, `hero`, `columns`, `articleList`, `form`, `embed`,
  `legalDocument`, and any later type once a view exists): there is no type list, a type without a view is skipped. Only the HTML of `richText` and
  `columns` is printed unescaped; everything else is escaped and links are checked against `javascript:`/`data:`. Pass `:media="$page['media']"` so
  blocks whose file was deleted are left out; without it the media URL is derived from the id. `articleList` shows published articles as cards (linked
  through the SEO `articlePathTemplate`) and `legalDocument` the current version of its `kind`; both render nothing when the Hub cannot be reached.
  **Override a block type** with a view of your own, per call (`:views="['articleList' => 'blocks.articles']"`) or globally in `config/content.php`
  (`'blocks' => ['articleList' => 'blocks.articles']`; `'unknown'` handles types without a view). Your view receives `$block`, `$index`,
  `$baseUrl` and `$resolve($mediaId)` (media info or null). To restyle a default view instead, publish the views.
  In a portal preview (see "Portal preview" below) each block is wrapped in `<div data-fsc-block data-fsc-block-type data-fsc-block-default data-fsc-layouts style="display:contents">`.
- **`image`** renders `<img>` with a `srcset` of Content's on-demand variants (png, jpeg, still webp; widths 320-1920, never upscaled) and `sizes`
  (default `100vw`). `formats="avif,webp"` renders a `<picture>`. `alt` defaults to the media record's alt; `alt=""` marks a decorative image;
  `:eager="true"` for the image above the fold. Gif, svg and other types render the original without `srcset`.
- **`form`** fetches the definition (cached) and renders the form on the server: it works without JavaScript. It posts to a route of the package, which
  validates required fields and lengths, submits to Content with the visitor's IP and redirects back to the form with a message, the old input and the
  error per field (error bag `content_form_{key}`, flash key `content_form.{key}`). The honeypot is rendered off-screen. A form with a payment field
  redirects to the checkout (a `choice` amount is entered in euros and sent as cents). With a Turnstile site key the widget is rendered (that needs
  JavaScript; without a token the submit is refused with a message). A `file` field renders as `<input type="file">` (`accept` from the field's allowed
  types, `name[]` + `multiple` when it takes several files) and the `<form>` gets `enctype="multipart/form-data"`; the route forwards the uploads.
  The route is registered by default and needs the `web` middleware group (session and CSRF); `FSC_FORMS_ENABLED=false` switches it off (then call `Content::formRoutes()`)
  (`POST content/forms/{key}`, name `content.form`). `locale` (`en`/`nl`, default `content.forms.locale`, then the page locale, then the app locale, then `nl`; Laravel's default `en` counts as not set) and `:labels="[...]"` change the
  texts. The visitor's IP is read from `content.forms.ip_header` (default `cf-connecting-ip`; set it to the header your proxy overwrites, or `null` to use
  the IP Laravel sees) and sent as `X-FSC-Client-Ip`, so Content's per-visitor limits work behind your server.

There is no cookie banner component: build the banner on `getConsentConfig()` / `recordConsent()` and follow the consent contract below (section
"Site standards").

## Address autocomplete (Netherlands)

Dutch address fields with autocomplete (PDOK, through Content; no module and no extra scope, any token). One tag in a form:

```blade
<form method="POST" action="/checkout">
    @csrf
    <x-content::address-field name="address" required />   {{-- inputs: address[street], address[houseNumber], address[addition], address[postcode], address[city], address[country] --}}
</form>
```

The visitor types a street and house number (or postcode and number) and picks a suggestion (arrow keys, Enter, Escape); the chosen address shows as one
line with "Change", and "Enter manually" shows the separate fields. Without JavaScript the separate fields are shown. The browser asks your own site
(`/_fsc/address/suggest`, `/_fsc/address/lookup`), which asks Content with the server token, so no token reaches the browser. Attributes: `name` (prefix),
`required`, `:names="['street' => 'straat', ...]"` (your own input names, e.g. a flat Content form), `:value="[...]"` (start values; `old()` wins), `:geo="true"`
(hidden `lat`/`lon`), `:countries="['NL' => 'Nederland']"`, `locale`, `:labels="[...]"`, `:styles="false"` (leave out `/_fsc/address/field.css`), `nonce`.

In PHP: `$content->suggestAddresses('roggekamp 68', 8)` (a list of `{label, street, houseNumber, houseLetter, addition, postcode, city, municipality, province, country, lat, lon}`)
and `$content->lookupAddress('2592VB', '68')` (one address or `null`; an exact match on postcode and number only). Both answer empty when nothing matches or the address source is down.

| Env | Default | |
|---|---|---|
| `FSC_ADDRESS_ENABLED` | `true` | `false` registers no address routes |
| `FSC_ADDRESS_PATH` | `_fsc/address` | prefix of the routes |
| `FSC_ADDRESS_RATE_LIMIT` | `120` | requests per visitor IP per minute |
| `FSC_IP_HEADER` | `cf-connecting-ip` | visitor IP header your proxy sets (shared with forms and analytics) |

### Conversion events (0.19.0)

Three components print one hidden marker; the analytics helper (`<x-content::analytics />`) fires it once per page, without consent and without personal data. The Hub's default goals and funnels count them:

```blade
<x-content::begin-checkout :items="2" :value="49.95" />                              {{-- checkout page: event begin_checkout --}}
<x-content::appointment-booked service="knippen" :reference="$id" page="/afspraak" /> {{-- after a successful booking: event appointment_booked --}}
<x-content::purchase :order="$order" />                                              {{-- thank-you page: revenue event purchase (order number, total incl. VAT) --}}
```

A reference (booking id, order number) also makes the event once per browser session, so a reload does not count twice. Details and the JS calls for custom sites: `AGENTS.md`, "Conversion events".

## Product search (webshop)

Needs the modules `products` and `search` and the Hub release with `GET /api/v1/products/search`. `$content->products->search(['q' => 'ryzen', 'category' => ['processors'],
'specs' => ['Merk' => ['AMD', 'Intel']], 'inStock' => true, 'sort' => 'price_asc', 'limit' => 20, 'facets' => true], ['clientIp' => $ip])` returns products with photo, price,
compare-at price, discount percentage, stock and specifications, plus facets for a filter column (not cached unless you pass `['cache' => true]`). In Laravel:

```blade
<x-content::product-search action="/zoeken" />   {{-- a plain GET form; with JavaScript a list drops down while typing --}}
<x-content::product-result :product="$product" highlight="ryzen" />   {{-- one result line, for your own results page --}}
```

The browser asks this site (`/_fsc/products/search`), never the Hub. When the Hub does not know product search (404) or the modules are off the field simply stays a
search form that submits to your results page. A ready results page with filters (categories, price, stock, offers, specifications) is in `AGENTS.md`, "Product search".

## Site standards (module `site`)

Two components that belong in every layout, also while the module is off (then they render nothing):

```blade
<head>
    <x-content::meta :page="$page ?? null" :path="request()->getPathInfo()" />
    <x-content::head />       {{-- verification metas, favicon, apple-touch-icon, theme-color, LocalBusiness JSON-LD, own head code --}}
    <x-content::errors />
</head>
<body>
    ...
    <x-content::body-end />   {{-- own body code, contact click events (tel:, mailto:, WhatsApp) to Umami --}}
    <x-content::analytics />
</body>
```

Everything comes from one `getSite()` (`GET /api/v1/site`, any token) per request, cached under `content:site` and cleared by the webhook event
`site.updated`. A failure renders the last good answer or nothing (one warning, then a 15 s pause); never an exception. `<x-content::meta>` uses the
site's share image (`social.ogImage`) when the page and the SEO settings have none.

- **Own code** (customer snippets for the head or the end of the body): consent `necessary` is printed as it is, with the page nonce on every
  `<script>`/`<style>`. `analytics`, `marketing` and `preferences` are inert `<template data-fsc-code data-consent="…">` elements; a small inline loader
  (with the nonce) activates them once the visitor accepted that category.
- **Consent contract** (shared with analytics): the banner stores the choice in `localStorage['fsc-consent']` and dispatches the `window` event
  `fsc:consent`, both with `{choice: 'all'|'none'|'custom', categories: [...]}` (also `'accepted'`/`'declined'`, `{analytics: true, ...}`). No cookie.
  Key and event: `FSC_CONSENT_KEY` / `FSC_CONSENT_EVENT`.
- **JSON-LD** is encoded with `JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT`, so no value can end the script block.
- **CSP**: the components use the nonce (`Vite::cspNonce()` or `nonce="…"`). `Content::siteCsp()` gives the hosts of the snippets' `src`/`href` (and of
  URLs in inline scripts) per directive; `Content::siteCspMerge($policy)` merges them into a policy string or array (a missing directive starts from
  `default-src`). Without Laravel: `FullStackStudio\Content\Site::head()/bodyEnd()/csp()/mergeCsp()`.
- `FSC_SITE_ENABLED=false` switches the lookup off; `FSC_SITE_TIMEOUT_MS` (default 2000) limits it.

The pages catch-all, `RedirectMiddleware`, `Sitemap::response()` and `Robots::response()` belong in every site as well; with their module off they give a
404, do nothing or list only your own entries, without errors. Exact code: `AGENTS.md`, section "Altijd in elke site".

## Own admin panel: one click from the portal

A site with its own admin panel can let the customer in from the FullStack Studio portal with one click. Set the panel URL in the Hub
(module `site`, "Beheerpaneel van de site"), then register one handler:

```php
use FullStackStudio\Content\AdminSsoLogin;
use FullStackStudio\Content\Laravel\Facades\Content;
use Illuminate\Http\Request;

// AppServiceProvider::boot()
Content::adminSso(function (AdminSsoLogin $login, Request $request) {
    if (! $login->isManager()) {
        return null; // 403 "no access"
    }

    // Link by the stored portal user id, or the email address the portal confirmed.
    $user = \App\Models\User::where('is_admin', true)
        ->where(fn ($query) => $query->where('fss_portal_user_id', $login->userId)->orWhere('email', $login->email))
        ->first();

    if ($user === null) {
        return null;
    }

    $request->session()->invalidate();
    \Illuminate\Support\Facades\Auth::login($user);
    $request->session()->regenerate();

    return redirect($login->redirectTo);
});
```

The portal sends the user to `GET /_fsc/admin-sso?t=<token>`; the SDK redeems the single-use token (60 seconds, once, only with this
project's server token: `$client->redeemAdminSso($token)`) and calls the handler. Without a handler the route answers 404; an expired or
used link gets a neutral 403 page, a handler that throws a neutral 500. The token is removed from the request before the handler runs (not in
`fullUrl()` or the session's previous URL); access logs in front of PHP still see it (60 seconds, once). `FSC_AUTO_ADMIN_SSO=false` switches
the route off. `php artisan fsc:doctor --online` checks both sides. See AGENTS.md for the login CSRF note.

## Analytics (Umami and the Hub's native engine)

With the module `analytics` on in Content, one tag in the layout sets up visitor statistics. The Hub decides per project which tracker runs (`engine`:
`umami`, `native` or `both`); the site does not change:

```blade
<x-content::analytics />
```

Pageviews and custom events are cookieless and run without consent. Heatmaps and session replay start only after the visitor accepted cookies: dispatch
`fsc:consent` from your banner (`window.dispatchEvent(new CustomEvent('fsc:consent', { detail: 'accepted' }))`) and store the choice in `localStorage['fsc-consent']`.
By default (first-party mode) the script and its collect calls go through `/_fsc/a/...` on your own domain and are proxied to the analytics host; set
`FSC_ANALYTICS_MODE=direct` to load from the analytics host instead. CSP sources: `Content::analyticsCsp()`. First-touch attribution (utm, ad click ids,
landing URL, referrer) is sent with every `<x-content::form>`. The native tracker (`/_fsc/a/fsa.js`, `window.fsa.track()` / `revenue()`) posts to
`/_fsc/a/e`, which signs the visitor IP with the per-site key from the Hub and forwards to the collector inside the cluster; it keeps a visitor id and sends
heatmap clicks only after consent. Full rules, the banner wiring and a checklist: `AGENTS.md`, section "Analytics".

| Env | Default | |
|---|---|---|
| `FSC_ANALYTICS_ENABLED` | `true` | `false` renders nothing and registers no routes |
| `FSC_ANALYTICS_MODE` | `first-party` | or `direct` |
| `FSC_ANALYTICS_PATH` | `_fsc/a` | prefix of the first-party routes |
| `FSC_ANALYTICS_HOST` | `https://analytics.fullstackstudio.nl` | upstream of the proxy |
| `FSC_IP_HEADER` | `cf-connecting-ip` | visitor IP header your proxy sets (also used by forms) |
| `FSC_ANALYTICS_RATE_LIMIT` | `240` | proxied requests per visitor IP per minute |
| `FSC_CONSENT_KEY` / `FSC_CONSENT_EVENT` | `fsc-consent` / `fsc:consent` | where your banner stores / announces the choice |
| `FSC_ANALYTICS_COLLECTOR_URL` | `http://collector.analytics.svc.cluster.local/e` | native engine: the in-cluster collector |
| `FSC_ANALYTICS_COLLECTOR_TIMEOUT_MS` | `1500` | native engine: timeout of the forward |

## Error monitoring

With the Content module `errors` switched on, the SDK reports backend exceptions (through Laravel's exception handler) and, with
`<x-content::head />` in the `<head>`, browser errors via the first-party tunnel `POST /_fsc/e/envelope` on your own domain. The DSNs come from
Content; events are rebuilt from an allowlist and messages are scrubbed. Never in `local`/`testing`. Options and what is (not) sent: `AGENTS.md`,
section "Error monitoring", and `config/content.php` (`errors`).

## Page builder

The portal's page builder shows the site itself as its canvas (the preview below, `preview.js` protocol 2, SDK 0.31). Blocks can carry a `layout` and a `tone`;
the default block views implement all of them, a view of your own opts in with `content.block_layouts.<type>`, `$look` on the block root and `{!! $edit('field') !!}`
on the fields that can be typed on the page. `examples/laravel` has an opted-in `cta` view and a `/layouts-test` page; `php artisan fsc:doctor` checks the canvas
(preview script, middleware, path) and the declarations. Details, the layouts table and the notes for older sites: `AGENTS.md`, A19.

## Portal preview

The page editor in the portal previews the page through the site itself: it posts a short-lived token to `POST /_fsc/p` in an iframe, the global
middleware asks the Hub for the unpublished page and renders it through the site's own route and layout (`getPage()` returns the preview for that
path). The response is `private, no-store`, `noindex`, without cookies, and frameable only by the portal. Nothing to configure: it is on with a
server token, `FSC_PREVIEW_ENABLED=false` switches it off. Hide the cookie banner under `html[data-fsc-preview]` and never set `X-Frame-Options`
outside PHP; `php artisan fsc:doctor` checks both. Details: `AGENTS.md`, A17.

## Visitor pages on the site's own domain

The Hub's pages for visitors (booking, cancel and calendar links, event signup and tickets, newsletter confirm, unsubscribe and manage links,
support tickets and returns, invoice, privacy export and order downloads) are answered by the SDK on the site's own domain and forwarded to
the Hub with the server token (`Laravel\Visitor\VisitorRoutes`, switch `FSC_AUTO_VISITOR_PAGES`, on by default). No site code, session or cookie
is involved, and the paths `a/`, `e/`, `n/`, `t/`, `r/` and the file links are reserved. The Hub only puts links on the site's domain after
it verified the site: it calls `GET /_fsc/x/verify?n=<nonce>` on `canonicalOrigin` and the SDK confirms with its server token. `php artisan
fsc:doctor` checks that no route or middleware of the site shadows these paths, and `--online` shows the verification state. Details: `AGENTS.md`
(A14).

## Example site

`examples/laravel` is a small but real Laravel 13 site on this package (composer path repository), and it is what the zero-wiring claim looks like: a layout with two components
(`<x-content::head />`, `<x-content::scripts />`), the `--fsc-*` theme block in its CSS, a sparse `config/content.php`, one designed page with its own meta (`/contact`, with a
`<x-content::form>`) and the member login example. Nothing else: no page, blog, legal or consent controller, no sitemap, robots, health or error routes, no middleware lines, no
`forceScheme`. Hub pages (the home page is the Hub page with path `/`), `/blog`, `/blog/{slug}`, the privacy statement from the legal module, `sitemap.xml`, `robots.txt`,
`GET /api/health`, redirects, the 404 and standalone 503 pages, the cookie banner and the webhook all come from the package. When Content is down the site answers 503 instead of a
stack trace, and `/api/health` stays up. It passes `php artisan fsc:doctor` with 0 `FOUT` and 0 `LET OP` (`tests/Laravel/ExampleSiteTest.php` boots it against a fake Hub).

```bash
cd examples/laravel
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate   # then set FSC_SERVER_TOKEN and FSC_WEBHOOK_SECRET
php artisan serve
```

## Deploying on the FSS platform

`examples/laravel/Dockerfile` is the template for customer sites (`php artisan content:install --docker` writes a copy plus `docker/*` and the build01 workflow): multi-stage (composer `--no-dev`, vite build), then `registry.int0.net/base/php:8.5.12-fpm-alpine` (PHP >= 8.5.12, which fixes CVE-2026-109618/109619) with nginx in
one container, listening on port 3000, running as `www-data`, `HEALTHCHECK` on `/api/health`. Tuned for a small idle footprint: OPcache without timestamp
validation, PHP-FPM `pm = ondemand` (`pm.max_children = 4`, `pm.process_idle_timeout = 30s`), one nginx worker, `memory_limit = 64M` (raised for uploads, see `FSC_UPLOAD_MAX_MB`), and a tiny shell
entrypoint instead of supervisord. Measured with `docker stats`: about 32-35 MiB for the whole container at idle.

```bash
docker build -f examples/laravel/Dockerfile -t my-site .      # from the repository root, the example uses a path repository
```

The image contains no secrets and no `.env`. At start the entrypoint runs `php artisan config:cache route:cache view:cache` (the environment only exists
then) and refuses to start without `APP_KEY`. Environment variables:

| Variable | Purpose |
| --- | --- |
| `APP_KEY` | required (`php artisan key:generate --show`) |
| `FSC_SERVER_TOKEN` | server token (`fsc_srv_...`) |
| `FSC_WEBHOOK_SECRET` | secret of the webhook you created in the admin; the webhook URL is `https://<site>/content/webhook`. Setting it registers the route |
| `FSC_API_URL` | defaults to `https://hub.fullstackstudio.nl` |
| `FSC_UPLOAD_MAX_MB` | largest request body in MB for form uploads, default `20` (1-55). Sets nginx `client_max_body_size`, PHP `upload_max_filesize` and `post_max_size`, and `memory_limit` to 64 + 3× this value (the SDK holds the files in memory). Content allows 25 MB per file and 50 MB per submission; above 20, also raise the pod's memory limit. |

Optional: `FSC_IP_HEADER`, `FSC_CACHE_TTL`, `CACHE_STORE=redis` (the default file cache is per container, so with several replicas the webhook only
clears the cache of the replica it reaches; the TTL is the safety net). A real customer site has no path repository: require the package from its VCS
repository (see Install) and build with the site as context. On the platform: `create_runtime` with `internalPort` 3000 and the variables above in `envText`.

## Errors

```php
use FullStackStudio\Content\ContentException;

try {
    $content->getArticle('nope');
} catch (ContentException $e) {
    $e->status();      // HTTP status, 0 when there was no response
    $e->errorCode();   // 'not_found', 'rate_limited', ... or SDK codes below
    $e->requestId();   // X-FSC-Request-Id, quote it to support
    $e->retryAfter();  // seconds, on a 429
    $e->isNotFound(); $e->isRateLimited();
}
```

Branch on `errorCode()`, never on the message. API codes are listed in `docs/api-v1.md`. The SDK adds, with status 0: `network_error`,
`timeout`, `invalid_response` (the body is never included in the message) and `invalid_config`.

## Transports

The default is cURL (no redirects, per-call timeout). `Psr18Transport` wraps any PSR-18 client; implement
`FullStackStudio\Content\Http\Transport` to bring your own (tests use a fake that records requests).

## Develop

```bash
composer install
vendor/bin/phpunit
bun test tests/js   # or: node --test tests/js (the browser helper of analytics)
```

Tests never touch the network.
