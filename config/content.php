<?php

declare(strict_types=1);

return [
    /*
     * A server token (`fsc_srv_...`). The PHP SDK runs server-side, so this is fine; never expose it to a browser.
     */
    'token' => env('FSC_SERVER_TOKEN'),

    'base_url' => env('FSC_API_URL', 'https://hub.fullstackstudio.nl'),

    'timeout_ms' => (int) env('FSC_TIMEOUT_MS', 10_000),

    /*
     * Hub-down resilience of the reads the SDK does while it renders a page (the fallback route and its path resolver, the head and meta,
     * robots.txt, the site standards, the redirect lookup and the visitor page proxy).
     * - `timeout_ms` (env FSC_HUB_TIMEOUT_MS): timeout of one such read (the client's own `timeout_ms` stays for the site's own calls).
     * - `cooldown_seconds` (env FSC_HUB_COOLDOWN): after a timeout or connection error these reads stop asking the Hub for this long, shared
     *   by all of them and across requests (in the `content.cache.store`); they answer from cache, without the Hub part, or with a 503.
     *   A 4xx/5xx answer of the Hub does not start the cooldown (the Hub is up). 0 = off.
     * - `not_found_ttl` (env FSC_HUB_NOT_FOUND_TTL): seconds a path that is nothing in the Hub (a 404 of the fallback route) is remembered,
     *   so a crawler hitting unknown paths does not reach the Hub each time. A webhook for pages, articles, events or legal documents clears
     *   it at once. 0 = off.
     */
    'hub' => [
        'timeout_ms' => (int) env('FSC_HUB_TIMEOUT_MS', 2500),
        'cooldown_seconds' => (int) env('FSC_HUB_COOLDOWN', 15),
        'not_found_ttl' => (int) env('FSC_HUB_NOT_FOUND_TTL', 30),
    ],

    /*
     * Read calls are cached under tags and cleared by the webhook. `store` = a Laravel cache store name (null = the default store).
     * `ttl` is the safety net in seconds: even without a webhook the data is at most this old.
     */
    'cache' => [
        'enabled' => (bool) env('FSC_CACHE_ENABLED', true),
        'store' => env('FSC_CACHE_STORE'),
        'ttl' => (int) env('FSC_CACHE_TTL', 3600),
    ],

    /*
     * Headers the SDK adds to every successful HTML page (never JSON, redirects, the webhook, `/_fsc/*` or streamed responses).
     * - `preconnect`: `Link: <Hub origin>; rel=preconnect`, because images and files load directly from the Hub.
     * - `version`: `X-FSC-SDK: <SDK version>`, the version only.
     */
    'response_headers' => [
        'preconnect' => (bool) env('FSC_PRECONNECT', true),
        'version' => (bool) env('FSC_VERSION_HEADER', true),
    ],

    /*
     * The webhook receiver. The route is registered by itself as soon as `FSC_WEBHOOK_SECRET` is set (the secret of the webhook that was
     * created in the Hub); `FSC_WEBHOOK_ENABLED=false` switches it off even then, `FSC_WEBHOOK_ENABLED=true` registers it without a secret
     * (every call then answers 500 until the secret is set). Or call `Content::routes()` yourself.
     * Content calls it server to server, so it must not use CSRF protection: the default `api` middleware group has none.
     * If you put it in the `web` group, add the path to the CSRF exceptions (`$middleware->validateCsrfTokens(except: ['content/webhook'])`).
     */
    'webhook' => [
        'enabled' => in_array(env('FSC_WEBHOOK_ENABLED'), [null, ''], true)
            ? (string) env('FSC_WEBHOOK_SECRET', '') !== ''
            : filter_var(env('FSC_WEBHOOK_ENABLED'), FILTER_VALIDATE_BOOLEAN),
        'path' => env('FSC_WEBHOOK_PATH', 'content/webhook'),
        'secret' => env('FSC_WEBHOOK_SECRET'),
        'tolerance' => (int) env('FSC_WEBHOOK_TOLERANCE', 300),
        'middleware' => ['api'],
    ],

    /*
     * The redirect middleware (`FullStackStudio\Content\Laravel\RedirectMiddleware`): timeout per lookup and the pause after a failure.
     */
    'redirects' => [
        'timeout_ms' => 1500,
        'failure_cooldown_seconds' => 15,
    ],

    /*
     * Replace the default view of a block type of `<x-content::page-blocks>`, e.g. 'articleList' => 'blocks.articles' (a view of your own that
     * receives `$block`, `$index`, `$baseUrl`, `$resolve`, `$layout`, `$tone` and `$look`). `unknown` renders block types this version does not know (default: skipped).
     * `inline_styles` (env FSC_BLOCKS_INLINE_STYLES, default true): `<x-content::page-blocks>` prints the zero-specificity base CSS of the default
     * views once per page. Set it to false only when the site loads the published `content.css` (`vendor:publish --tag=content-assets`).
     */
    'blocks' => [
        'inline_styles' => env('FSC_BLOCKS_INLINE_STYLES', true),
        // 'articleList' => 'blocks.articles',
    ],

    /*
     * The layouts a site's own block view implements (page builder v2), per block type: `'cta' => ['standard', 'split']`. The editor only offers
     * what is listed here for a block rendered by a site view, and the view gets `$layout` (the resolved key, else the type's default),
     * `$tone` and `$look` (class string for the block root). Default SDK views support every layout and need nothing here. Default: none.
     */
    'block_layouts' => [
        // 'cta' => ['standard', 'split'],
    ],

    /*
     * Site routes the page builder's module blocks link to (same-site paths only; a full URL is ignored).
     * - `event`: the site's own event page, `{slug}` (and optionally `{id}`) replaced, e.g. '/evenementen/{slug}'. null = the blocks link to
     *   the Hub's registration page of the event (`registrationUrl`).
     * - `booking`: the site's own booking page, e.g. '/afspraak' or '/afspraak/{service}' (`{service}` = the service id of the block; without
     *   it `?service=<id>` is added). null = the Hub's booking page (`bookingPageUrl`), when it is on.
     * - `product`: the product page, `{slug}` replaced, e.g. '/winkel/{slug}'. null = the path the Hub publishes for the product (its
     *   products `pathTemplate`, default '/producten/{slug}').
     */
    'links' => [
        'event' => env('FSC_LINK_EVENT'),
        'booking' => env('FSC_LINK_BOOKING'),
        'product' => env('FSC_LINK_PRODUCT'),
    ],

    /*
     * The route that serves an isolated page builder `html` block as its own sandboxed document (`GET {path}/{pageId}/{blockKey}`), the
     * `src` of its iframe. Always on; the page's CSP then only needs `frame-src 'self'` for these blocks.
     */
    'html_blocks' => [
        'path' => env('FSC_HTML_BLOCKS_PATH', '_fsc/h'),
    ],

    // The timezone the module blocks show dates and times in (event start, ...).
    'timezone' => env('FSC_TIMEZONE', 'Europe/Amsterdam'),

    /*
     * The route behind the `newsletterSignup` block: `POST {path}` (route name `content.newsletter`). On by default, so the block works without
     * site code; the `web` group is needed for session (the message after the redirect) and CSRF. `rate_limit` = attempts per visitor IP per
     * minute. `ip_header`: see `forms.ip_header`. The Hub sends the confirmation mail (double opt-in).
     */
    'newsletter' => [
        'enabled' => (bool) env('FSC_NEWSLETTER_ENABLED', true),
        'path' => env('FSC_NEWSLETTER_PATH', 'content/newsletter'),
        'middleware' => ['web'],
        'rate_limit' => (int) env('FSC_NEWSLETTER_RATE_LIMIT', 10),
        'ip_header' => env('FSC_IP_HEADER', 'cf-connecting-ip'),
    ],

    /*
     * The live preview from the portal's page editor. The portal posts a short-lived token to `POST {path}` (default `/_fsc/p`); the site
     * asks the Hub for the unpublished page and renders it through its own route and layout, framed by the portal only. Nothing to configure:
     * it needs a server token and is on by default. `FSC_PREVIEW_ENABLED=false` switches it off. `rate_limit`: preview requests per minute
     * per preview token. `page_path`: only for a site whose routes differ from the Hub path (`/<slug>`) and do not redirect to the right one:
     * a template (`/{locale}/{slug}`, `{path}` = the Hub path) or the class name of an invokable `fn (array $page, string $hubPath): ?string`
     * (no closure here: config:cache). Same-host redirects of the site are followed by themselves (home on `/`, trailing slash, locale prefix).
     */
    'preview' => [
        'enabled' => (bool) env('FSC_PREVIEW_ENABLED', true),
        'path' => env('FSC_PREVIEW_PATH', '_fsc/p'),
        'rate_limit' => (int) env('FSC_PREVIEW_RATE_LIMIT', 240),
        'page_path' => null,
    ],

    /*
     * The form route behind `<x-content::form>` and the `form` page block. On by default; set `enabled` to false (`FSC_FORMS_ENABLED=false`) to register it yourself with `Content::formRoutes()`. The `web` group is
     * needed for session and CSRF. `ip_header` (read only when the request comes from a trusted proxy, `TrustProxies`; the `platform` feature
     * trusts `*`): the header with the visitor's IP behind your proxy (Cloudflare sets `cf-connecting-ip`); only set
     * a header your proxy overwrites, otherwise a visitor can spoof it. null = use the IP Laravel sees. `locale` null = the page locale, then the app locale, then `nl` (Laravel's default `en` counts as not set: English sites set `FSC_FORMS_LOCALE=en`).
     */
    'forms' => [
        'enabled' => (bool) env('FSC_FORMS_ENABLED', true),
        'path' => env('FSC_FORMS_PATH', 'content/forms'),
        'middleware' => ['web', 'throttle:20,1'],
        'ip_header' => env('FSC_IP_HEADER', 'cf-connecting-ip'),
        'locale' => env('FSC_FORMS_LOCALE'),
        'labels' => [],
    ],

    /*
     * Analytics (Content module `analytics`: Umami, the Hub's native engine, or both; the Hub decides per project with `engine`).
     * Place `<x-content::analytics />` in the layout (end of <body> or <head>); with the
     * module on in Content nothing else is needed. Pageviews and events are cookieless and run without consent; heatmaps and session
     * replay start only after cookie consent (see AGENTS.md for wiring a banner).
     *
     * `mode`: `first-party` (default) serves the Umami script and its collect calls from this site under `path` (/_fsc/a/...) and proxies
     * them to `host`, so ad blockers that block the analytics host still count pageviews and a CSP only needs 'self'. `direct` loads
     * everything from `host` (then the CSP needs that host, see `Content::analyticsCsp()`).
     * `ip_header`: the header with the visitor IP that this site receives (Cloudflare: `cf-connecting-ip`); it is forwarded to Umami so
     * countries and unique visitors stay right. Only a header your proxy overwrites; null = the IP Laravel sees.
     */
    'analytics' => [
        'enabled' => (bool) env('FSC_ANALYTICS_ENABLED', true),
        'mode' => env('FSC_ANALYTICS_MODE', 'first-party'),
        'path' => env('FSC_ANALYTICS_PATH', '_fsc/a'),
        'host' => env('FSC_ANALYTICS_HOST', 'https://analytics.fullstackstudio.nl'),
        'ip_header' => env('FSC_IP_HEADER', 'cf-connecting-ip'),
        'timeout_ms' => (int) env('FSC_ANALYTICS_TIMEOUT_MS', 3000),
        // Seconds the site config from Content is cached (also when the module is off, so a site without analytics makes no calls).
        'config_ttl' => (int) env('FSC_ANALYTICS_CONFIG_TTL', 300),
        // Seconds the proxied script.js / recorder.js are cached by the site (and by the browser).
        'script_ttl' => (int) env('FSC_ANALYTICS_SCRIPT_TTL', 3600),
        // Proxy requests per visitor IP per minute (collect calls; scripts are cached and not counted).
        'rate_limit' => (int) env('FSC_ANALYTICS_RATE_LIMIT', 240),
        // The localStorage key and window event your cookie banner uses (see AGENTS.md).
        'consent_key' => env('FSC_CONSENT_KEY', 'fsc-consent'),
        'consent_event' => env('FSC_CONSENT_EVENT', 'fsc:consent'),
        // Cookie domain of the consented browser-id cookie `fsa_pid` (native engine). Empty = host-only (default). A parent domain such as
        // `.example.nl` lets a sibling host of the same organisation (FullStack Studio's customer portal) read it at registration or login,
        // so the earlier FullStack Intelligence profile of that browser is linked to the account at once. Mention it in the privacy text.
        'pid_cookie_domain' => env('FSC_PID_COOKIE_DOMAIN', ''),
        // Native engine (Hub `engine: native|both`): the collector inside the cluster that `POST {path}/e` forwards to, signed with the
        // per-site key the Hub hands to the server token. No public collector route exists.
        'collector_url' => env('FSC_ANALYTICS_COLLECTOR_URL', 'http://collector.analytics.svc.cluster.local/e'),
        'collector_timeout_ms' => (int) env('FSC_ANALYTICS_COLLECTOR_TIMEOUT_MS', 1500),
    ],

    /*
     * FullStack Intelligence (Content module `intelligence`, a paid add-on). OFF by default: nothing here changes what a site sends until
     * `enabled` is true AND the Hub has the module on for the project. With it on, the native proxy (`POST {analytics.path}/e`) also:
     * - marks every event of a visitor from `exclude_ips` (office networks, comma-separated IPs or CIDRs) or with the staff marker cookie
     *   (`staff_cookie`) with the property `fsi_ex`, so the Hub never builds a profile from that traffic (still counted in Analytics);
     * - for a CONSENTING browser only (the tracker sends its id `pid` only with consent) tells the Hub which profile it is
     *   (`POST /api/v1/intelligence/identify`, server token, at most once per `identify_ttl` seconds per browser), plus the value of the
     *   portal recognition cookie when `recognition_cookie` names one (FullStack Studio's own site; the Hub verifies its signature and
     *   uses it only when the project opted in). Without consent nothing is identified and no cookie is read.
     */
    'intelligence' => [
        'enabled' => (bool) env('FSC_INTELLIGENCE_ENABLED', false),
        // The member recognition cookie (default `fsi_rec`): set by `Laravel\MemberRecognition` from the member login answers, sent to the Hub
        // by the proxy's identify call and the server-side slots. Empty = recognition cookie off (nothing set, nothing read).
        'recognition_cookie' => env('FSC_INTELLIGENCE_RECOGNITION_COOKIE', 'fsi_rec'),
        // true (default): inside a Laravel request `$content->members->login/loginTotp/verifyEmail/refreshSession` send the consented browser id
        // (`fsa_pid`) themselves and every answer with a `recognition` key queues the cookie on the response. Set false to do it by hand.
        'member_recognition' => (bool) env('FSC_INTELLIGENCE_MEMBER_RECOGNITION', true),
        // Cookie domain of that cookie: empty = the site's own host only; `.example.nl` shares it across subdomains.
        'recognition_cookie_domain' => env('FSC_INTELLIGENCE_RECOGNITION_COOKIE_DOMAIN', ''),
        // Account-session handle cookie (default `fsi_sess`) of a site with its own customer portal: the portal sets it HttpOnly, and `POST /_fsc/i/chat`
        // forwards it to the Hub as `session` under the same conditions as the recognition cookie (see AGENTS.md "Accountgegevens via de chat").
        // The package never sets it. Empty = never read or forwarded.
        'session_cookie' => env('FSC_INTELLIGENCE_SESSION_COOKIE', 'fsi_sess'),
        'exclude_ips' => env('FSC_INTELLIGENCE_EXCLUDE_IPS', ''),
        'identify_ttl' => (int) env('FSC_INTELLIGENCE_IDENTIFY_TTL', 43200),
        // The staff marker cookie the admin sets at staff login on .fullstackstudio.nl: such a browser is marked `fsi_ex` and never identified.
        'staff_cookie' => env('FSC_INTELLIGENCE_STAFF_COOKIE', 'fsi_staff'),

        /*
         * Personalisation (phase 7): `<x-content::slot>` with `<x-content::variant>`. OFF by default: with it off a slot renders exactly its
         * default content and nothing else (no attributes, no templates, no script, no route). With it on (and `enabled` above on), the HTML
         * still holds the default content (SEO, edge cache, no layout shift); after the page loaded `/{path}/slots.js` asks this site's own
         * `POST /{path}/decide`, which asks the Hub within `decide_timeout_ms` (any error or timeout = the default stays) and caches the
         * answer `decide_ttl` seconds. The control group is applied here with a stable bucket: with consent from the tracker's browser id,
         * without consent from a daily hash of IP and user agent keyed with the app key (nothing stored, nothing on the device).
         * `swap_deadline_ms`: a decision that arrives later in the browser is not applied (the default stays, measured as `fallback`).
         */
        'personalization' => (bool) env('FSC_INTELLIGENCE_PERSONALIZATION', false),
        'path' => env('FSC_INTELLIGENCE_PATH', '_fsc/i'),
        'decide_timeout_ms' => (int) env('FSC_INTELLIGENCE_DECIDE_TIMEOUT_MS', 400),
        'decide_ttl' => (int) env('FSC_INTELLIGENCE_DECIDE_TTL', 60),
        'swap_deadline_ms' => (int) env('FSC_INTELLIGENCE_SWAP_DEADLINE_MS', 1500),
        // Server-side rendering of the decision (default): when a request carries a signal (same-site Referer on another path, the portal
        // recognition cookie, or the consented browser-id cookie `fsa_pid` that fsa.js mirrors) the slot component asks the Hub ONCE per
        // request (within `ssr_timeout_ms`) and renders the variant straight into the HTML, so nothing swaps after paint. Without a
        // signal there is no Hub call and the default renders. A response that used a signal is sent `Cache-Control: private, no-cache`.
        'ssr' => (bool) env('FSC_INTELLIGENCE_SSR', true),
        'ssr_timeout_ms' => (int) env('FSC_INTELLIGENCE_SSR_TIMEOUT_MS', 250),
        // The old browser path (slots.js asks POST /decide after load and swaps when the page cannot move). Off by default; switch it on
        // only for a site whose HTML is cached at the edge (a server-rendered decision would then never reach the visitor).
        'client_decide' => (bool) env('FSC_INTELLIGENCE_CLIENT_DECIDE', false),
        // Crawlers, bots, headless browsers, prefetches and requests without a User-Agent never get a variant (SEO, no cloaking). The built-in
        // list is `Crawler::PATTERN`; this regex fragment is appended to it (for example `acmemonitor|uptime-check`).
        'crawler_pattern' => env('FSC_INTELLIGENCE_CRAWLER_PATTERN', ''),
    ],

    /*
     * Site standards (Content module `site`): `<x-content::head />` and `<x-content::body-end />` render the customer's own code (gated by
     * cookie consent), verification metas, favicon, theme colour and the LocalBusiness JSON-LD. Read from `GET /api/v1/site`, cached under
     * `content:site` (webhook `site.updated`). A failed lookup renders the last good answer or nothing and pauses lookups for
     * `failure_cooldown_seconds`; a project without the module pauses for `module_off_cooldown_seconds`. The consent key and event are the
     * same as for analytics (`content.analytics.consent_key` / `consent_event`).
     */
    'site' => [
        'enabled' => (bool) env('FSC_SITE_ENABLED', true),
        'timeout_ms' => (int) env('FSC_SITE_TIMEOUT_MS', 2000),
        'failure_cooldown_seconds' => 15,
        'module_off_cooldown_seconds' => 60,
    ],

    /*
     * The site settings definitions (`content-settings.json`, read by `php artisan fsc:settings sync` and `fsc:doctor`). Default: `content-settings.json`
     * in the root of the app; a relative path is relative to the app root.
     */
    'settings_file' => env('FSC_SETTINGS_FILE'),

    /*
     * Dutch address autocomplete (`<x-content::address-field>`). The browser asks this site (`path`), the site asks Content with the server token, so
     * no token is exposed. `ip_header`: the header with the visitor IP behind your proxy (Cloudflare: `cf-connecting-ip`), only a header your proxy
     * overwrites; null = the IP Laravel sees. `rate_limit`: requests per visitor IP per minute.
     */
    'address' => [
        'enabled' => (bool) env('FSC_ADDRESS_ENABLED', true),
        'path' => env('FSC_ADDRESS_PATH', '_fsc/address'),
        'ip_header' => env('FSC_IP_HEADER', 'cf-connecting-ip'),
        'rate_limit' => (int) env('FSC_ADDRESS_RATE_LIMIT', 120),
    ],

    /*
     * Product search while typing (`<x-content::product-search>`, needs the Hub modules `products` and `search`). The browser asks this site (`path`), the
     * site asks the Hub with the server token, so no token is exposed. `ip_header`: the header with the visitor IP behind your proxy (Cloudflare:
     * `cf-connecting-ip`), only a header your proxy overwrites; null = the IP Laravel sees. `rate_limit`: requests per visitor IP per minute.
     * Off = no routes: the component stays a plain search form that submits to its results page.
     */
    'product_search' => [
        'enabled' => (bool) env('FSC_PRODUCT_SEARCH_ENABLED', true),
        'path' => env('FSC_PRODUCT_SEARCH_PATH', '_fsc/products'),
        'ip_header' => env('FSC_IP_HEADER', 'cf-connecting-ip'),
        'rate_limit' => (int) env('FSC_PRODUCT_SEARCH_RATE_LIMIT', 240),
    ],

    /**
     * Error monitoring (GlitchTip) through the Content module `errors`. Nothing to set when the module is on: the SDK fetches the DSNs from
     * Content (`GET /api/v1/project/errors`, cached `config_ttl` seconds) and reports backend exceptions through Laravel's exception handler.
     * For the browser, place `<x-content::errors />` in the `<head>`; it reports via the first-party `tunnel` route on your own domain.
     *
     * Only an allowlist is sent (exception class, scrubbed message, source locations, route template, release, environment): no request
     * data, user, IP, cookies, headers or bodies. Never in `local`/`testing`. `dsn`/`browser_dsn` override Content (e.g. without the module).
     * `release`: the full Git SHA of the image build. `tunnel.target`: `backend` (private ingest, needs egress to errors.int0.net) with a
     * fallback to the public ingest, or `public`.
     */
    'errors' => [
        'enabled' => (bool) env('FSC_ERRORS_ENABLED', true),
        'backend' => (bool) env('FSC_ERRORS_BACKEND', true),
        'browser' => (bool) env('FSC_ERRORS_BROWSER', true),
        'dsn' => env('FSC_ERRORS_DSN'),
        'browser_dsn' => env('FSC_ERRORS_BROWSER_DSN'),
        'environment' => env('FSC_ERRORS_ENVIRONMENT'),
        'release' => env('FSS_RELEASE') ?: env('APP_BUILD_SHA') ?: env('SENTRY_RELEASE'),
        'config_ttl' => (int) env('FSC_ERRORS_CONFIG_TTL', 600),
        'max_per_minute' => 60,
        'tunnel' => [
            'enabled' => (bool) env('FSC_ERRORS_TUNNEL', true),
            'path' => '_fsc/e',
            'target' => env('FSC_ERRORS_TUNNEL_TARGET', 'backend'),
            'max_bytes' => 65536,
            'per_minute_ip' => 10,
            'per_minute' => 120,
        ],
    ],

    /*
     * The dev panel (Bezoeker, Weergave, Deze pagina; reduced motion, Save-Data, no WebGL, weak device). OFF for every visitor: the server only
     * writes its script tags into the `<head>` (`<x-content::head />` or `<x-content::devmode />`) for a request with the cookie `cookie`=1.
     * Visit any page with `?fsc_devmode=1` to set it (a year, path /) and `?fsc_devmode=0` to clear it; the panel has a button for that too.
     * A page with the tags is `Cache-Control: private, no-cache`; for a CDN in front, skip the cache when the cookie header contains `fsc_devmode=1`.
     * `portal_url`: link to a visitor profile in the portal, with `{ref}` for the profile reference (no link when empty). `scripts`: same-origin
     * paths of your own scripts that add flags or sections to the panel (see the header of fsc-devmode.js). `aliases`: extra console names for
     * `devmode()`, which only exists while the panel is loaded. `path`: where the two assets are served.
     */
    'devmode' => [
        'enabled' => (bool) env('FSC_DEVMODE_ENABLED', true),
        'cookie' => env('FSC_DEVMODE_COOKIE', 'fsc_devmode'),
        'path' => env('FSC_DEVMODE_PATH', '_fsc/d'),
        'portal_url' => env('FSC_DEVMODE_PORTAL_URL', ''),
        'scripts' => [],
        'aliases' => [],
    ],

    /*
     * Out of the box site: the SDK serves Hub pages, articles, legal documents, sitemap, robots and health by itself. Everything below is a
     * default; a site only sets what differs (a sparse `auto` array in the app config is deep-merged over these defaults).
     * A feature value is a bool, or an array with its own options where it has some (`articles`, `sitemap`); `false` switches it off.
     * - `enabled` (env FSC_AUTO): master switch. Off = none of the features below is active.
     * - `pages`, `articles`, `legal`, `sitemap`, `robots`, `health`, `redirects`, `errors`, `platform`, `consent` (env FSC_AUTO_<FEATURE>):
     *   one switch per feature. Events follow `content.links.event`, not a switch of their own.
     * - `trailing_slash` (env FSC_AUTO_TRAILING_SLASH, default false): build and canonicalise content URLs with a trailing slash, and 301
     *   GET/HEAD page paths without one to the slashed form (global middleware, query kept). Skips `/`, files, `api`, `_fsc`, `content`,
     *   `build`, `storage` and the visitor proxy paths (`a`, `e`, `n`, `t`, `r`). `trailing_slash_skip`: extra first path segments to skip.
     * - `articles.category_segment`: path segment of a category list under the article parent (`/blog/categorie/<slug>`).
     *   `articles.per_page`: page size of the article list.
     * - `middleware`: middleware of the content route and the legal paths. Default (null) = `['web']`, like a route in `routes/web.php`.
     *   `'stateless'` = the cookie free preset: no session, cookies or CSRF check on a plain Hub page (cacheable, no `Set-Cookie`); `$errors`
     *   is an empty bag, and a page that renders a Hub form, a newsletter signup or `@csrf` starts the session itself (as does a visitor with
     *   a session cookie). `csrf_token()` or `session()` in the layout read an unstarted session there: `fsc:doctor` warns (LET OP).
     * - `hosts`: host patterns (`*` wildcard) the SDK's routes and the redirect middleware answer on; default `[]` = every host. For a site
     *   that also serves an admin subdomain of its own: `['www.example.nl', 'example.nl']`.
     * - `proxy_headers`: forwarded headers the `platform` feature trusts from the proxies (default `['for', 'proto', 'port']`; add `host` only for
     *   a site that really needs `X-Forwarded-Host`, since a client can send it too). Ignored when the app set its own trusted proxies or headers.
     * - `legal_paths`: path => legal document kind. Replaces the default list as a whole when the app sets it.
     * - `sitemap.exclude`: path patterns (`*` wildcard) left out of the sitemap, for the site's own routes and for the Hub's entries alike.
     *   `sitemap.groups`: middleware or group names whose GET routes count as the site's own pages (default `['web']`, `'*'` = every route);
     *   `sitemap.category_paths`: category slug => path prefix (`['nieuws' => '/nieuws', 'projecten' => '/projecten']`) for two sections on one Hub
     *   article template: an article of such a category is announced under that prefix instead of the template's (reads the article list).
     *   `sitemap.extra`: invokable class (works with config:cache) that returns extra URLs (`['/product/a', ['path' => '/product/b', 'lastmod' => '...']]`);
     *   `Sitemap::extra(fn () => [...])` does the same from a provider.
     *   `sitemap.routes`: route names that are included whatever their middleware (for pages outside the `web` group).
     *   Never listed: routes behind login, `guest`, `signed`, `verified` or `can:` (also custom auth classes and groups that contain them),
     *   routes with `Route::domain()`, and thank-you pages: a last path segment in `sitemap.thank_you` (default `['bedankt', 'thank-you']`).
     * - `layout` (env FSC_AUTO_LAYOUT): Blade layout the default views extend, `section`: its content section, `wrap` (env FSC_AUTO_WRAP):
     *   classes of the content container. Without `layout` the package layout is used.
     * - `views`: type => view name, replaces the default view of `page`, `article`, `articles`, `category`, `event`, `legal`.
     * - `handlers`: type => invokable controller class (receives `Request` and `Resolved`). Class names only, never closures
     *   (config:cache must work).
     * - `visitor_pages` (env FSC_AUTO_VISITOR_PAGES): the Hub's visitor pages on this site's domain (booking, cancel and feed links `/a/...`,
     *   event signup and tickets `/e/...`, newsletter and member links `/n/...`, tickets and returns `/t/...`, `/r/...`, invoice, privacy export
     *   and order download links). The SDK forwards these paths to the Hub with the server token; the Hub only links here after it verified
     *   the site. `timeout` and `connect_timeout` in seconds; `per_minute` = requests per visitor IP per minute (0 = no limit).
     * - `admin_sso` (env FSC_AUTO_ADMIN_SSO, default true): the route `GET /_fsc/admin-sso` of the one-click login from the portal into the
     *   site's own admin panel. It does nothing until the site registers a handler with `Content::adminSso()` (404 without one).
     */
    'auto' => [
        'enabled' => (bool) env('FSC_AUTO', true),
        'pages' => (bool) env('FSC_AUTO_PAGES', true),
        'articles' => [
            'enabled' => (bool) env('FSC_AUTO_ARTICLES', true),
            'category_segment' => 'categorie',
            'per_page' => 12,
        ],
        'middleware' => null,
        'hosts' => [],
        'proxy_headers' => ['for', 'proto', 'port'],
        'legal' => (bool) env('FSC_AUTO_LEGAL', true),
        'sitemap' => [
            'enabled' => (bool) env('FSC_AUTO_SITEMAP', true),
            'exclude' => [],
            'groups' => ['web'],
            'routes' => [],
            'extra' => null,
            'category_paths' => [],
            'thank_you' => ['bedankt', 'thank-you'],
        ],
        'robots' => [
            'enabled' => (bool) env('FSC_AUTO_ROBOTS', true),
            // Extra lines below `User-agent: *`, for example `Disallow: /account`.
            'extra' => [],
        ],
        'health' => (bool) env('FSC_AUTO_HEALTH', true),
        'redirects' => (bool) env('FSC_AUTO_REDIRECTS', true),
        'errors' => (bool) env('FSC_AUTO_ERRORS', true),
        'platform' => (bool) env('FSC_AUTO_PLATFORM', true),
        'consent' => (bool) env('FSC_AUTO_CONSENT', true),
        'visitor_pages' => [
            'enabled' => (bool) env('FSC_AUTO_VISITOR_PAGES', true),
            'timeout' => 8,
            'connect_timeout' => 3,
            'per_minute' => 120,
        ],
        'admin_sso' => (bool) env('FSC_AUTO_ADMIN_SSO', true),
        'trailing_slash' => (bool) env('FSC_AUTO_TRAILING_SLASH', false),
        'trailing_slash_skip' => [],
        'layout' => env('FSC_AUTO_LAYOUT'),
        'section' => 'content',
        'wrap' => env('FSC_AUTO_WRAP'),
        'legal_paths' => [
            'privacyverklaring' => 'privacy_statement',
            'algemene-voorwaarden' => 'terms',
            'cookieverklaring' => 'cookie_statement',
        ],
        'views' => [],
        'handlers' => [],
    ],
];
