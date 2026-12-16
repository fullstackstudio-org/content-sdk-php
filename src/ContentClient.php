<?php

declare(strict_types=1);

namespace FullStackStudio\Content;

use FullStackStudio\Content\Http\UploadFile;
use FullStackStudio\Content\Internal\Arr;
use FullStackStudio\Content\Internal\ModuleContext;
use FullStackStudio\Content\Modules\Admin;
use FullStackStudio\Content\Modules\Appointments;
use FullStackStudio\Content\Modules\Cart;
use FullStackStudio\Content\Modules\Chat;
use FullStackStudio\Content\Modules\Customers;
use FullStackStudio\Content\Modules\Discounts;
use FullStackStudio\Content\Modules\Downloads;
use FullStackStudio\Content\Modules\Events;
use FullStackStudio\Content\Modules\Faq;
use FullStackStudio\Content\Modules\Invoices;
use FullStackStudio\Content\Modules\Legal;
use FullStackStudio\Content\Modules\Members;
use FullStackStudio\Content\Modules\Newsletter;
use FullStackStudio\Content\Modules\Orders;
use FullStackStudio\Content\Modules\Payments;
use FullStackStudio\Content\Modules\Products;
use FullStackStudio\Content\Modules\Returns;
use FullStackStudio\Content\Modules\Reviews;
use FullStackStudio\Content\Modules\Settings;
use FullStackStudio\Content\Modules\Shipping;
use FullStackStudio\Content\Modules\Tickets;

/**
 * The client for `/api/v1` of FullStack Hub (mirror of the JS SDK `client.ts`).
 *
 * - Read routes live directly on the client (`getArticle`, `listPages`, ...); write routes live under `$client->admin`.
 * - Responses are plain associative arrays. Where the API wraps a single object (`{ "article": {...} }`) the object is returned;
 *   lists keep their shape (`articles`, `page`, `limit`, `total`), with `total` also taken from `X-Total-Count`.
 * - Errors are always a {@see ContentException}, also for a network failure or timeout.
 * - Every method takes its call options (`timeoutMs`, `clientIp`, `cache`, `tags`, `ttl`) as the LAST array argument.
 * - With a {@see ClientOptions::$cache} the read calls are cached under tags (see {@see Tags}); writes and `submitForm` never are.
 *
 * ```php
 * $content = ContentClient::create(['token' => getenv('FSC_SERVER_TOKEN')]);
 * $article = $content->getArticle('hello', ['locale' => 'en']);
 * ```
 */
final class ContentClient
{
    public const VERSION = '0.34.0';

    /** Total size of the files of one submission (the API's limit). */
    private const MAX_FORM_FILES_BYTES = 50 * 1024 * 1024;

    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

    /** Write routes and server-only read routes. Needs a server token with the right scopes. */
    public readonly Admin $admin;

    /** Subscribe, confirm and unsubscribe for the newsletter (`newsletter:subscribe`; a pub token has it by default). */
    public readonly Newsletter $newsletter;

    /** Pricing a cart: discount codes and shipping options (`cart->applyCode`, `cart->shippingOptions`). */
    public readonly Cart $cart;

    /** Products: read with any token, manage with a server token. */
    public readonly Products $products;

    /** Placing, reading and handling orders (server token). */
    public readonly Orders $orders;

    /** Payments of orders, appointments, submissions: start, read, refund (server token). */
    public readonly Payments $payments;

    /** Discount codes and promotions (server token). */
    public readonly Discounts $discounts;

    /** Shipping methods (server token). */
    public readonly Shipping $shipping;

    /** Member accounts: login with two-factor authentication, account flows and member admin (server token only). */
    public readonly Members $members;

    /** The customer file of your customers (server token). */
    public readonly Customers $customers;

    /** Appointments: book as a visitor, manage the agenda with a server token. */
    public readonly Appointments $appointments;

    /** Support requests from visitors and members. */
    public readonly Tickets $tickets;

    /** Invoices (server token), plus the buyer side by pay token. */
    public readonly Invoices $invoices;

    /** Legal documents: read and accept; manage under `legal->documents`. */
    public readonly Legal $legal;

    /** The chatbot: conversations with a per-conversation token. */
    public readonly Chat $chat;

    /** Returns: the buyer requests and follows one; handle them with a server token. */
    public readonly Returns $returns;

    /** Product reviews. */
    public readonly Reviews $reviews;

    /** The FAQ; categories and items under `faq->categories` / `faq->items` (server token). */
    public readonly Faq $faq;

    /** Events: list, register, pay; attendance and check-in with a server token. */
    public readonly Events $events;

    /** Digital products: files and download links. */
    public readonly Downloads $downloads;

    /** The dynamic settings of the site (key = value, filled in by the customer in the portal): `get`, `all`, `has`, `missing`, `define`. */
    public readonly Settings $settings;

    private readonly ModuleContext $context;

    private readonly ClientOptions $options;

    /** @var (\Closure(string): (array<string, mixed>|null))|null set only while a portal preview renders, see overridePages() */
    private ?\Closure $pageOverride = null;

    /** @var array<string, list<array<string, mixed>>> the html blocks of the last pages `getPage()` returned, by page id (at most 20) */
    private array $htmlBlocksByPage = [];

    /** The visitor's content language, see setLocale(); null = none (the Hub answers in the project's default language). */
    private ?string $locale = null;

    /** @var list<string>|null the languages enabled for the project, read once per locale change (see enabledLocales()) */
    private ?array $enabledLocales = null;

    /** @param array<string, mixed>|ClientOptions $options see {@see ClientOptions}; throws {@see ContentException} (`invalid_config`) on misuse */
    public function __construct(array|ClientOptions $options)
    {
        $this->options = ClientOptions::from($options);
        $this->context = new ModuleContext($this->options);
        // The modules (events, appointments, newsletter, members, tickets) ask the client for the visitor's language.
        $this->context->useLocale(fn (array $callOptions): ?string => $this->localeQuery($callOptions));
        $this->admin = new Admin($this->context);
        $this->newsletter = new Newsletter($this->context);
        $this->cart = new Cart($this->context);
        $this->products = new Products($this->context);
        $this->orders = new Orders($this->context);
        $this->payments = new Payments($this->context);
        $this->discounts = new Discounts($this->context);
        $this->shipping = new Shipping($this->context);
        $this->members = new Members($this->context);
        $this->customers = new Customers($this->context);
        $this->appointments = new Appointments($this->context);
        $this->tickets = new Tickets($this->context);
        $this->invoices = new Invoices($this->context);
        $this->legal = new Legal($this->context);
        $this->chat = new Chat($this->context);
        $this->returns = new Returns($this->context);
        $this->reviews = new Reviews($this->context);
        $this->faq = new Faq($this->context);
        $this->events = new Events($this->context);
        $this->downloads = new Downloads($this->context);
        $this->settings = new Settings($this->context);
    }

    /** @param array<string, mixed>|ClientOptions $options */
    public static function create(array|ClientOptions $options): self
    {
        return new self($options);
    }

    /** The shared request machinery; module classes (and only they) are built on it. @internal */
    public function context(): ModuleContext
    {
        return $this->context;
    }

    /** The base URL without a trailing slash. */
    public function baseUrl(): string
    {
        return $this->context->baseUrl();
    }

    // --- Content language -------------------------------------------------------------------------------------------------

    /**
     * Sets the visitor's content language for this client (the request, in a PHP-FPM site). Reads that take a language and were given none
     * ({@see getConsentConfig()}, {@see getSeo()}, {@see getForm()}) then ask the Hub for it, but only when the project has two or more
     * enabled languages and `$locale` is one of them: on a single-language project no `locale` is ever sent, so requests and cache keys
     * stay what they were. `null` or an empty string clears it. A locale change also forgets the remembered project languages.
     */
    public function setLocale(?string $locale): void
    {
        $locale = $locale === null ? '' : trim($locale);
        $this->locale = $locale === '' ? null : $locale;
        $this->enabledLocales = null;
    }

    /** The content language set with {@see setLocale()}, or null. */
    public function locale(): ?string
    {
        return $this->locale;
    }

    /** A copy of this client (same token, transport and cache) whose content language is `$locale`; the original is untouched. */
    public function withLocale(?string $locale): static
    {
        // Not a clone: the modules' context points back at its own client, so a copy needs its own context. Transport and cache are shared.
        $copy = new static($this->options);
        $copy->pageOverride = $this->pageOverride;
        $copy->htmlBlocksByPage = $this->htmlBlocksByPage;
        $copy->setLocale($locale);

        return $copy;
    }

    /**
     * The `locale` query value of a read that takes a language: the caller's own (`$options['locale']`) wins; otherwise the client's content
     * language, when the project is multilingual and the language is enabled; otherwise null (nothing is sent).
     *
     * @param array<string, mixed> $options
     */
    private function localeQuery(array $options): ?string
    {
        $explicit = $options['locale'] ?? null;

        if (is_string($explicit) && trim($explicit) !== '') {
            return trim($explicit);
        }

        if ($this->locale === null) {
            return null;
        }

        $enabled = $this->enabledLocales();

        return count($enabled) >= 2 && in_array($this->locale, $enabled, true) ? $this->locale : null;
    }

    /**
     * The languages enabled in the Hub (`GET /project`: `defaultLocale` first, then `locales`). Empty when the project cannot be read: the
     * read then goes without a language, as on a single-language site. Remembered until the next setLocale().
     *
     * @return list<string>
     */
    public function enabledLocales(): array
    {
        if ($this->enabledLocales !== null) {
            return $this->enabledLocales;
        }

        try {
            $project = $this->getProject();
        } catch (ContentException) {
            return [];
        }

        $default = $project['defaultLocale'] ?? null;
        $locales = is_string($default) && $default !== '' ? [$default] : [];

        foreach ((array) ($project['locales'] ?? []) as $locale) {
            if (is_string($locale) && $locale !== '' && ! in_array($locale, $locales, true)) {
                $locales[] = $locale;
            }
        }

        return $this->enabledLocales = $locales;
    }

    // --- Project, articles, categories ------------------------------------------------------------------------------------

    /**
     * Any token. Name, slug, modules and locales of the project.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getProject(array $options = []): array
    {
        return $this->context->get('/project', [Tags::PROJECT], null, $options)->data;
    }

    /**
     * A pub token only sees published articles. Without `bodyHtml`.
     *
     * @param array{status?: string, category?: string, locale?: string, fallback?: bool, q?: string, page?: int, limit?: int} $params
     * @param array<string, mixed> $options
     * @return array{articles: list<array<string, mixed>>, page: int, limit: int, total: int}
     */
    public function listArticles(array $params = [], array $options = []): array
    {
        return $this->context->withTotal($this->context->get('/articles', [Tags::ARTICLES], [
            'status' => $params['status'] ?? null,
            'category' => $params['category'] ?? null,
            'locale' => $params['locale'] ?? null,
            'fallback' => ($params['fallback'] ?? false) ? 'true' : null,
            'q' => $params['q'] ?? null,
            'page' => $params['page'] ?? null,
            'limit' => $params['limit'] ?? null,
        ], $options));
    }

    /**
     * By slug or id; with `bodyHtml`. Without `locale`, `nl` wins. Throws a {@see ContentException} with status 404 if it does not exist.
     *
     * @param array{locale?: string, fallback?: bool} $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getArticle(string $ref, array $params = [], array $options = []): array
    {
        return $this->context->get('/articles/' . ModuleContext::seg($ref), [Tags::article($ref), Tags::CATEGORIES], [
            'locale' => $params['locale'] ?? null,
            'fallback' => ($params['fallback'] ?? false) ? 'true' : null,
        ], $options)->data['article'] ?? [];
    }

    /**
     * The categories as a tree (`children`, `articleCount`). `$params['locale']` (+ `fallback`) for one language.
     * (Argument order differs from the JS SDK: params first, options last, like every other method.)
     *
     * @param array{locale?: string, fallback?: bool} $params
     * @param array<string, mixed> $options
     * @return list<array<string, mixed>>
     */
    public function listCategories(array $params = [], array $options = []): array
    {
        return $this->context->get('/categories', [Tags::CATEGORIES], [
            'locale' => $params['locale'] ?? null,
            'fallback' => ($params['fallback'] ?? false) ? 'true' : null,
        ], $options)->data['categories'] ?? [];
    }

    /**
     * All languages of one piece of content (`translationGroupId`); a pub token only sees published ones.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getTranslations(string $groupId, array $options = []): array
    {
        return $this->context->get('/translations/' . ModuleContext::seg($groupId), [Tags::ARTICLES, Tags::PAGES], null, $options)->data;
    }

    // --- Pages -----------------------------------------------------------------------------------------------------------

    /**
     * Without blocks, sorted by path.
     *
     * @param array{status?: string, locale?: string, fallback?: bool, q?: string, page?: int, limit?: int} $params
     * @param array<string, mixed> $options
     * @return array{pages: list<array<string, mixed>>, page: int, limit: int, total: int}
     */
    public function listPages(array $params = [], array $options = []): array
    {
        return $this->context->withTotal($this->context->get('/pages', [Tags::PAGES], [
            'status' => $params['status'] ?? null,
            'locale' => $params['locale'] ?? null,
            'fallback' => ($params['fallback'] ?? false) ? 'true' : null,
            'q' => $params['q'] ?? null,
            'page' => $params['page'] ?? null,
            'limit' => $params['limit'] ?? null,
        ], $options));
    }

    /**
     * By id or path (`about-us`, `/services/web-design`); with `blocks` and `media`. Throws 404 if it does not exist or is not published yet.
     *
     * @param array{locale?: string, fallback?: bool} $params
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getPage(string $ref, array $params = [], array $options = []): array
    {
        // A portal preview of this page: the unpublished version, never read from or written to the cache.
        if ($this->pageOverride !== null && ($preview = ($this->pageOverride)($ref)) !== null) {
            return $preview;
        }

        $tags = [Tags::page($ref), Tags::MEDIA];
        $query = ['locale' => $params['locale'] ?? null, 'fallback' => ($params['fallback'] ?? false) ? 'true' : null];

        // An id goes in the path; a path (with slashes) goes via `?path=`, the route that also handles deep paths.
        $reply = preg_match(self::UUID, $ref) === 1
            ? $this->context->get('/pages/' . ModuleContext::seg($ref), $tags, $query, $options)
            : $this->context->get('/pages', $tags, ['path' => '/' . Tags::normalizePagePath($ref), ...$query], $options);

        $page = $reply->data['page'] ?? [];
        $this->rememberHtmlBlocks($page);

        return $page;
    }

    /**
     * Where an `html` block of a page this client returned lives: `{pageId, key}` for the site route `/_fsc/h/{pageId}/{key}` that serves an
     * isolated block as its own document. `key` is the block id, or `~<index>` for a block without one. Null when no page returned by
     * {@see getPage()} in this process holds that block (or the page is not published).
     *
     * @internal used by the page builder's `html` block
     * @param array<string, mixed> $block
     * @return array{pageId: string, key: string}|null
     */
    public function htmlBlockLocation(array $block): ?array
    {
        $id = is_string($block['id'] ?? null) ? $block['id'] : null;
        $html = $block['html'] ?? null;

        foreach (array_reverse($this->htmlBlocksByPage, true) as $pageId => $blocks) {
            foreach ($blocks as $candidate) {
                if ($id !== null ? $candidate['id'] === $id : ($candidate['id'] === null && $candidate['html'] === $html)) {
                    return ['pageId' => (string) $pageId, 'key' => $candidate['id'] ?? '~' . $candidate['index']];
                }
            }
        }

        return null;
    }

    /** @param mixed $page */
    private function rememberHtmlBlocks(mixed $page): void
    {
        if (!is_array($page) || !is_string($page['id'] ?? null) || preg_match(self::UUID, $page['id']) !== 1 || ($page['status'] ?? 'published') !== 'published') {
            return;
        }

        $blocks = [];

        foreach (array_values(is_array($page['blocks'] ?? null) ? $page['blocks'] : []) as $index => $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'html') {
                $blocks[] = ['id' => is_string($block['id'] ?? null) ? $block['id'] : null, 'index' => $index, 'html' => $block['html'] ?? null];
            }
        }

        $key = strtolower($page['id']);
        unset($this->htmlBlocksByPage[$key]);

        if ($blocks !== []) {
            $this->htmlBlocksByPage[$key] = $blocks;
            $this->htmlBlocksByPage = array_slice($this->htmlBlocksByPage, -20, null, true);
        }
    }

    /**
     * A portal preview by its token (`fscpv_...`, header `X-FSC-Preview`; server token with `pages:read`): `{version, path, embedOrigin, page}`.
     * Never cached. Throws a {@see ContentException} (404) for an unknown, expired or foreign token. Used by the preview middleware.
     *
     * @internal
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getPagePreview(string $token, array $options = []): array
    {
        $preview = $this->context->execute([
            'path' => '/pages/_preview',
            'headers' => ['X-FSC-Preview' => $token],
            'options' => ['timeoutMs' => 8000, ...$options, 'cache' => false],
        ])->data['preview'] ?? null;

        return is_array($preview) ? $preview : [];
    }

    /**
     * While a resolver is set, `getPage($ref)` first asks it and returns its answer when that is not null (the preview middleware sets it for
     * one request and clears it afterwards). Pass null to clear.
     *
     * @internal
     * @param (\Closure(string): (array<string, mixed>|null))|null $resolver
     */
    public function overridePages(?\Closure $resolver): void
    {
        $this->pageOverride = $resolver;
    }

    // --- Forms -----------------------------------------------------------------------------------------------------------

    /**
     * The definition of an active form.
     *
     * With a content language ({@see setLocale()}, or `$options['locale']`) the Hub resolves labels and the success message in it and adds
     * `optionLabels` (same order as `options`, which stay the submitted values) to select fields; `locale` and `availableLocales` are in
     * the answer.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getForm(string $key, array $options = []): array
    {
        return $this->context->get('/forms/' . ModuleContext::seg($key), [Tags::form($key)], ['locale' => $this->localeQuery($options)], $options)->data['form'] ?? [];
    }

    /**
     * Submits an entry. `$values` is a flat array (field name => value); include the honeypot field (`definition.honeypotField`)
     * unchanged when you build the form yourself: a human leaves it empty. Never cached. Call options besides the common ones:
     * `meta` (array, sent as `_meta`) and `turnstileToken` (sent as `_turnstile`).
     *
     * A value for a `file` field is an `\SplFileInfo` (Laravel/Symfony `UploadedFile` included), an {@see UploadFile}, or a list of them
     * (up to the field's `maxFiles`). With files the request goes as `multipart/form-data` (booleans as "true"/"false", numbers as text,
     * `_meta` as JSON text); without files it is the usual JSON request. Content checks size, type and count (400/413/415) and the whole
     * submission may not exceed 50 MB; files are read into memory, so this SDK refuses more than 50 MB up front.
     *
     * @param array<string, mixed> $values
     * @param array{meta?: array<string, mixed>, turnstileToken?: string, clientIp?: string, timeoutMs?: int} $options
     * @return array<string, mixed>
     */
    public function submitForm(string $key, array $values, array $options = []): array
    {
        // Like the JS SDK: no value, no part (null and an empty list, e.g. an optional file field without files).
        $body = array_filter($values, static fn (mixed $value): bool => $value !== null && $value !== []);

        if (!empty($options['meta'])) {
            $body['_meta'] = $options['meta'];
        }

        if (!empty($options['turnstileToken'])) {
            $body['_turnstile'] = $options['turnstileToken'];
        }

        // Only with a server token: Content knows a browser's IP itself.
        $ip = $this->context->visitorIp($options['clientIp'] ?? null);

        return $this->context->execute([
            'method' => 'POST',
            'path' => '/forms/' . ModuleContext::seg($key) . '/submissions',
            ...self::formPayload($body),
            'headers' => $ip !== null ? ['X-FSC-Client-Ip' => $ip] : null,
            'options' => $options,
        ])->data;
    }

    /**
     * Downloads a file that a visitor attached to a submission (server token with `forms:read`; the `files[].id` of a submission).
     * Content serves it as an attachment; treat the bytes as untrusted (never echo them inline).
     *
     * @param array<string, mixed> $options
     * @return array{bytes: string, contentType: string, fileName: string|null}
     */
    public function downloadSubmissionFile(string $formKey, string $submissionId, string $fileId, array $options = []): array
    {
        return $this->context->download([
            'path' => '/forms/' . ModuleContext::seg($formKey) . '/submissions/' . ModuleContext::seg($submissionId) . '/files/' . ModuleContext::seg($fileId),
            'options' => $options,
        ]);
    }

    /**
     * The `body` (JSON) or `form` (multipart) part of a submission request.
     *
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private static function formPayload(array $body): array
    {
        $parts = [];
        $total = 0;
        $hasFiles = false;

        foreach ($body as $name => $value) {
            $files = null;

            if ($value instanceof \SplFileInfo || $value instanceof UploadFile) {
                $files = [$value];
            } elseif (is_array($value) && $value !== [] && array_is_list($value) && array_filter($value, static fn (mixed $v): bool => $v instanceof \SplFileInfo || $v instanceof UploadFile) !== []) {
                $files = $value;
            }

            if ($files === null) {
                continue;
            }

            $hasFiles = true;
            $list = [];

            foreach ($files as $file) {
                $upload = self::toUpload($file);
                $total += strlen($upload->contents);

                if ($total > self::MAX_FORM_FILES_BYTES) {
                    throw new ContentException(0, 'invalid_input', 'The files of a submission may not exceed 50 MB together.');
                }

                $list[] = $upload;
            }

            $parts[$name] = count($list) === 1 ? $list[0] : $list;
        }

        if (!$hasFiles) {
            return ['body' => $body];
        }

        foreach ($body as $name => $value) {
            if (isset($parts[$name])) {
                continue;
            }

            if ($name === '_meta') {
                $parts[$name] = Arr::json((array) $value);
            } elseif (is_bool($value)) {
                $parts[$name] = $value ? 'true' : 'false';
            } elseif (is_scalar($value)) {
                $parts[$name] = (string) $value;
            } else {
                throw new ContentException(0, 'invalid_input', "The value of `{$name}` cannot be sent as a multipart text part.");
            }
        }

        return ['form' => $parts];
    }

    private static function toUpload(mixed $file): UploadFile
    {
        if ($file instanceof UploadFile) {
            return $file;
        }

        if (!$file instanceof \SplFileInfo || !$file->isFile() || !$file->isReadable()) {
            throw new ContentException(0, 'invalid_input', 'A file for the form is missing or unreadable.');
        }

        if ($file->getSize() > self::MAX_FORM_FILES_BYTES) {
            throw new ContentException(0, 'invalid_input', 'The files of a submission may not exceed 50 MB together.');
        }

        $contents = file_get_contents($file->getPathname());

        if ($contents === false) {
            throw new ContentException(0, 'invalid_input', 'A file for the form could not be read.');
        }

        // Symfony/Laravel UploadedFile: the name and type the visitor's browser sent; a plain file: its basename and what the bytes look like.
        $name = method_exists($file, 'getClientOriginalName') ? (string) $file->getClientOriginalName() : '';
        $type = method_exists($file, 'getClientMimeType') ? (string) $file->getClientMimeType() : '';

        if ($type === '') {
            $detected = function_exists('mime_content_type') ? @mime_content_type($file->getPathname()) : false;
            $type = is_string($detected) && $detected !== '' ? $detected : 'application/octet-stream';
        }

        return new UploadFile($contents, $name !== '' ? $name : $file->getBasename(), $type);
    }

    /**
     * Restarts the payment of a submission with a `payment` field (after a failed or expired payment). 409 when it is paid already.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function restartFormPayment(string $key, string $submissionId, array $options = []): array
    {
        return $this->context->execute([
            'method' => 'POST',
            'path' => '/forms/' . ModuleContext::seg($key) . '/submissions/' . ModuleContext::seg($submissionId) . '/payment',
            'options' => $options,
        ])->data['payment'] ?? [];
    }

    // --- Site verification (visitor pages on the site's own domain) -----------------------------------------------------------

    /**
     * The callback of the site verification (plan sdk-out-of-the-box, section 8, V6): the Hub probed `GET /_fsc/x/verify?n={nonce}` on this
     * site, and the site proves it runs a proxying SDK of THIS project by calling back with its server token and that nonce. The Hub marks the
     * site verified when the nonce matches an unexpired probe of the token's project. Server token only. Never cached; 5 s timeout unless
     * `timeoutMs` says otherwise.
     *
     * Returns true when the Hub confirmed. Throws a {@see ContentException} for everything else: 404 for any unknown, expired, used or foreign
     * nonce (the Hub gives no other answer), 401/403 for a token that is not a server token, `timeout` and `network_error` when the Hub is not
     * reachable. Used by `Laravel\Visitor\VerifyController`; nothing else calls it.
     *
     * @param int $proxyVersion the visitor proxy table version of this SDK (`VisitorRoutes::VERSION`)
     * @param string $sdkVersion this SDK's version (`ContentClient::VERSION`)
     * @param array<string, mixed> $options
     * @throws ContentException
     */
    public function confirmSiteProxy(string $nonce, int $proxyVersion, string $sdkVersion, array $options = []): bool
    {
        $reply = $this->context->execute([
            'method' => 'POST',
            'path' => '/site-proxy/confirm',
            'body' => ['nonce' => $nonce, 'proxy' => $proxyVersion, 'sdk' => $sdkVersion],
            'options' => ['timeoutMs' => 5000, ...$options],
        ]);

        return ($reply->data['confirmed'] ?? false) === true;
    }

    // --- Admin panel login (one click from the FullStack Studio portal) ---------------------------------------------------

    /**
     * Redeems the single-use token of an admin panel login (`GET /_fsc/admin-sso?t=` on this site; the SDK's route calls this for you). The
     * portal user clicked the panel link; the Hub issued a token that works once, for 60 seconds, and only with this project's server token.
     * Never cached; 5 s timeout unless `timeoutMs` says otherwise.
     *
     * Throws a {@see ContentException} for everything else: 404 `token_invalid` for an unknown, used, expired or foreign token (one answer for
     * all), 403 for a publishable token, 429 `rate_limited`, `timeout` and `network_error` when the Hub is not reachable.
     *
     * @param array<string, mixed> $options
     * @throws ContentException
     */
    public function redeemAdminSso(#[\SensitiveParameter] string $token, array $options = []): AdminSsoLogin
    {
        $reply = $this->context->execute([
            'method' => 'POST',
            'path' => '/admin-sso/redeem',
            'body' => ['token' => $token],
            'options' => ['timeoutMs' => 5000, ...$options],
        ]);

        return AdminSsoLogin::fromArray(is_array($reply->data) ? $reply->data : []);
    }

    // --- Media -----------------------------------------------------------------------------------------------------------

    /**
     * @param array{q?: string, page?: int, limit?: int} $params
     * @param array<string, mixed> $options
     * @return array{media: list<array<string, mixed>>, page: int, limit: int, total: int}
     */
    public function listMedia(array $params = [], array $options = []): array
    {
        return $this->context->withTotal($this->context->get('/media', [Tags::MEDIA], [
            'q' => $params['q'] ?? null,
            'page' => $params['page'] ?? null,
            'limit' => $params['limit'] ?? null,
        ], $options));
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getMedia(string $id, array $options = []): array
    {
        return $this->context->get('/media/' . ModuleContext::seg($id), [Tags::MEDIA], null, $options)->data['media'] ?? [];
    }

    /** The full URL of the file (`/api/media/{id}`; no token needed, stable and cached as immutable). */
    public function mediaUrl(string $id): string
    {
        return $this->context->baseUrl() . '/api/media/' . ModuleContext::seg($id);
    }

    /** Turns a relative URL from the API (`/api/media/{id}`) into a full URL. */
    public function assetUrl(string $path): string
    {
        return preg_match('#^https?://#i', $path) === 1 ? $path : $this->context->baseUrl() . (str_starts_with($path, '/') ? '' : '/') . $path;
    }

    // --- Redirects, SEO, sitemap, search ---------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $options
     * @return array{redirects: list<array<string, mixed>>}
     */
    public function listRedirects(array $options = []): array
    {
        return $this->context->get('/redirects', [Tags::REDIRECTS], null, $options)->data;
    }

    /**
     * Which redirect applies to this path, or null. `location` is the target with any `*` filled in.
     *
     * @param array<string, mixed> $options
     * @return array{location: string, statusCode: int}|null
     */
    public function resolveRedirect(string $path, array $options = []): ?array
    {
        return $this->context->get('/redirects/resolve', [Tags::REDIRECTS], ['path' => $path], $options)->data['redirect'] ?? null;
    }

    /**
     * With a content language ({@see setLocale()}, or `$options['locale']`) the Hub resolves the three SEO texts in it; `locale` and
     * `availableLocales` are in the answer.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getSeo(array $options = []): array
    {
        return $this->context->get('/seo', [Tags::SEO], ['locale' => $this->localeQuery($options)], $options)->data['seo'] ?? [];
    }

    /**
     * URLs of the published content, without origin.
     *
     * @param array{locale?: string} $params
     * @param array<string, mixed> $options
     * @return array{robotsIndex: bool, canonicalOrigin?: string|null, entries: list<array<string, mixed>>}
     */
    public function getSitemap(array $params = [], array $options = []): array
    {
        return $this->context->get('/sitemap', [Tags::SITEMAP], ['locale' => $params['locale'] ?? null], $options)->data;
    }

    /**
     * Search the published articles, pages and active products (module `search`, scope `search:read`; a pub token has it by default).
     * Matches the start of a word, uses the language of each document and the project's synonyms. A term shorter than 2 characters
     * gives an empty result. `kind` may be a list or a comma separated string.
     *
     * @param array{q: string, kind?: string|list<string>, locale?: string, limit?: int, offset?: int} $params
     * @param array{clientIp?: string, timeoutMs?: int, cache?: bool, tags?: list<string>, ttl?: int} $options
     * @return array<string, mixed>
     */
    public function search(array $params, array $options = []): array
    {
        $ip = $this->context->visitorIp($options['clientIp'] ?? null);
        $kind = $params['kind'] ?? null;

        return $this->context->execute([
            'path' => '/search',
            'tags' => [Tags::ARTICLES, Tags::PAGES, Tags::SITEMAP],
            'query' => [
                'q' => $params['q'],
                'kind' => is_array($kind) ? implode(',', $kind) : $kind,
                'locale' => $params['locale'] ?? null,
                'limit' => $params['limit'] ?? null,
                'offset' => $params['offset'] ?? null,
            ],
            'headers' => $ip !== null ? ['X-FSC-Client-Ip' => $ip] : null,
            'options' => $options,
        ])->data;
    }

    // --- Analytics (module `analytics`) ---------------------------------------------------------------------------------------

    /**
     * Any token. The Umami site config: `ready`, `websiteId`, `scriptUrl`, `recorderUrl`, `hostUrl`, `domains`, the binding `consent`
     * rules (pageviews/events without consent, replay/heatmap only after consent) and the `attribution` parameters to keep. Cached for
     * five minutes by default (no webhook event changes it). Throws `ContentException` 404 `module_disabled` when the module is off.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getAnalyticsConfig(array $options = []): array
    {
        $config = $this->getAnalyticsProxyConfig($options);

        // The proxy signing key never leaves the SDK's own proxy path: not in logs, dumps, views or your code.
        if (isset($config['native']) && is_array($config['native'])) {
            unset($config['native']['signingKey']);
        }

        return $config;
    }

    /**
     * @internal The analytics config INCLUDING `native.signingKey` (server token only), for the SDK's first-party proxy
     *           (`AnalyticsSettings`, `POST /_fsc/a/e`). Do not call it from site code and never print or log what it returns.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getAnalyticsProxyConfig(array $options = []): array
    {
        return $this->context->get('/analytics', [Tags::ANALYTICS], null, ['ttl' => 300, ...$options])->data['analytics'] ?? [];
    }

    /**
     * @internal Server token. The aggregated heatmap of one page for the SDK overlay (`POST /_fsc/a/overlay`): the Hub answers only for
     *           a short-lived overlay token minted in the portal for THIS project (403 `forbidden` otherwise). Never cached. The token
     *           goes as the header `X-Fsa-Overlay`, never in a URL.
     *
     * @param array{timeoutMs?: int} $options
     * @return array<string, mixed>
     */
    public function getAnalyticsOverlay(string $token, array $options = []): array
    {
        $result = $this->context->execute([
            'path' => '/analytics/overlay',
            'headers' => ['X-Fsa-Overlay' => $token],
            'options' => [...$options, 'cache' => false],
        ])->data['result'] ?? [];

        return is_array($result) ? $result : [];
    }

    // --- Site standards (module `site`) ------------------------------------------------------------------------------------------

    /**
     * Any token (also a publishable one). The site standards of the project: `version`, `verification` (google, bing, facebook,
     * pinterest), `business` (LocalBusiness data or null), `social` (`ogImage`, `favicon`, `appleTouchIcon`, `themeColor`),
     * `clickEvents` and the enabled `code` snippets (`id`, `name`, `placement` head|body, `consent` necessary|analytics|marketing|preferences,
     * `html`). With the module off Content answers the empty shape (version "", nulls, no code). Cached under `content:site`; the webhook
     * event `site.updated` clears it.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getSite(array $options = []): array
    {
        $data = $this->context->get('/site', [Tags::SITE], null, $options)->data;

        if (!is_array($data)) {
            return [];
        }

        return is_array($data['site'] ?? null) ? $data['site'] : $data;
    }

    // --- Site settings (dynamic key = value settings) ----------------------------------------------------------------------------

    /**
     * The effective values of the site settings, key => value (null where there is none). A server token gets every key, secrets in plain
     * text (keep them on the server); a publishable token only the `public` ones. Cached sealed under `content:settings` (see
     * {@see Settings}); the webhook event `settings.updated` clears it. Options: `cache => false`, `ttl`, `timeoutMs`.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getSettings(array $options = []): array
    {
        return $this->settings->all($options);
    }

    // --- Address lookup (Netherlands, PDOK) ----------------------------------------------------------------------------------------

    /**
     * Type-ahead suggestions for a Dutch address (street, number, place), any token, no module. `$q` is 3 to 100 characters, `$limit`
     * 1 to 10. Returns a list of `{label, street, houseNumber, houseLetter, addition, postcode, city, municipality, province, country, lat, lon}`;
     * an empty list when nothing matches or the address source is down (Content answers fail-soft). Not cached by the SDK: Content caches.
     * Pass the visitor's IP via `clientIp` (Content rate-limits per visitor).
     *
     * @param array{clientIp?: string, timeoutMs?: int} $options
     * @return list<array<string, mixed>>
     */
    public function suggestAddresses(string $q, int $limit = 8, array $options = []): array
    {
        $ip = $this->context->visitorIp($options['clientIp'] ?? null);

        return array_values($this->context->execute([
            'path' => '/address/suggest',
            'query' => ['q' => $q, 'limit' => $limit],
            'headers' => $ip !== null ? ['X-FSC-Client-Ip' => $ip] : null,
            'options' => $options,
        ])->data['addresses'] ?? []);
    }

    /**
     * The address for an exact postcode and house number (`68`, `68a`, `68-2`), or null when there is no exact match (or the address source is down).
     *
     * @param array{clientIp?: string, timeoutMs?: int} $options
     * @return array<string, mixed>|null
     */
    public function lookupAddress(string $postcode, string|int $number, array $options = []): ?array
    {
        $ip = $this->context->visitorIp($options['clientIp'] ?? null);
        $address = $this->context->execute([
            'path' => '/address/lookup',
            'query' => ['postcode' => $postcode, 'number' => (string) $number],
            'headers' => $ip !== null ? ['X-FSC-Client-Ip' => $ip] : null,
            'options' => $options,
        ])->data['address'] ?? null;

        return is_array($address) ? $address : null;
    }

    // --- Cookie consent --------------------------------------------------------------------------------------------------

    /**
     * The cookie banner settings (module `privacy`, scope `privacy:consent`): version, texts, policy link and the offered categories. With a
     * content language ({@see setLocale()}, or `$options['locale']`) the texts come in that language; `locale` and `availableLocales` are
     * in the answer.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function getConsentConfig(array $options = []): array
    {
        return $this->context->get('/consent', [Tags::PROJECT], ['locale' => $this->localeQuery($options)], $options)->data['consent'] ?? [];
    }

    /**
     * Records a visitor's cookie choice as proof of consent (no IP is stored). With a server token pass the visitor's IP via
     * `clientIp` (rate limiting only) and the browser's via `userAgent`.
     *
     * @param array<string, mixed> $input
     * @param array{clientIp?: string, userAgent?: string, timeoutMs?: int} $options
     * @return array<string, mixed>
     */
    public function recordConsent(array $input, array $options = []): array
    {
        $headers = [];
        $ip = $this->context->visitorIp($options['clientIp'] ?? null);

        if ($ip !== null) {
            $headers['X-FSC-Client-Ip'] = $ip;
        }

        if ($this->context->isServerToken() && !empty($options['userAgent'])) {
            $headers['X-FSC-Client-User-Agent'] = substr((string) $options['userAgent'], 0, 200);
        }

        return $this->context->execute([
            'method' => 'POST',
            'path' => '/consent',
            'body' => $input,
            'headers' => $headers === [] ? null : $headers,
            'options' => $options,
        ])->data;
    }

    // --- FullStack Intelligence (module `intelligence`) ------------------------------------------------------------------------------

    /**
     * Server token only. Links a CONSENTING browser (the tracker's `pid`, which it only sends with consent) to its Intelligence profile,
     * optionally with the raw value of the portal recognition cookie (the Hub verifies the signature and only uses it when the project
     * opted in). Answers `{active, profileId, recognized}`; `active: false` while the module is off. Never cached.
     *
     * @param array{timeoutMs?: int} $options
     * @return array{active?: bool, profileId?: ?string, recognized?: bool}
     */
    public function identifyVisitor(string $pid, ?string $recognition = null, array $options = []): array
    {
        $body = ['pid' => $pid];

        if ($recognition !== null && $recognition !== '') {
            $body['recognition'] = substr($recognition, 0, 200);
        }

        return $this->context->execute([
            'method' => 'POST',
            'path' => '/intelligence/identify',
            'body' => $body,
            'options' => $options,
        ])->data;
    }

    /**
     * FullStack Intelligence personalisation (phase 7): which variant of each slot fits this visitor (`POST /api/v1/intelligence/decide`,
     * server token). `pid` counts only with `$consent`; the recognition cookie (portal) only answers "is a logged-in customer". Answers
     * `{active, controlPercent, decisions: {slot: {variant, fields, hide, functional} | null}}`; `active: false` while anything is off.
     * `$locale` is the language of the page: only variants written for it count (default `nl` in the Hub).
     * Never cached here (the SDK route caches briefly); pass a small `timeoutMs`.
     *
     * @param list<string> $slots
     * @param array{timeoutMs?: int} $options
     * @return array{active?: bool, controlPercent?: int, decisions?: array<string, array{variant: string, fields: array<string, string>, hide: bool, functional: bool}|null>}
     */
    public function decideSlots(array $slots, string $path, ?string $referrer, ?string $pid, bool $consent, ?string $recognition = null, ?string $locale = null, array $options = []): array
    {
        $body = ['slots' => array_values($slots), 'path' => $path, 'consent' => $consent];

        if ($locale !== null && $locale !== '') {
            $body['locale'] = $locale;
        }

        if ($referrer !== null && $referrer !== '') {
            $body['referrer'] = $referrer;
        }

        if ($consent && $pid !== null && $pid !== '') {
            $body['pid'] = $pid;
        }

        if ($recognition !== null && $recognition !== '') {
            $body['recognition'] = substr($recognition, 0, 200);
        }

        return $this->context->execute([
            'method' => 'POST',
            'path' => '/intelligence/decide',
            'body' => $body,
            'options' => $options,
        ])->data;
    }

    /**
     * The visitor's own FullStack Intelligence profile (`POST /intelligence/me`), for the site's dev panel. Read-only: nothing is written.
     * `$pid` is the consented browser id (`fsa_pid` cookie), `$recognition` the portal recognition cookie; both optional. The Hub never
     * returns the persistent id. Inactive module or no consent = `consent: false, profile: null`.
     *
     * @param array{timeoutMs?: int} $options
     * @return array{consent?: bool, profile?: array{ref: string, alias: string, warmth: mixed, stage: string, hotTopics: list<array{key: string, label: string}>, visits: int, firstSeenAt: string, lastSeenAt: string}|null, recognized?: bool}
     */
    public function intelligenceMe(?string $pid, ?string $recognition = null, array $options = []): array
    {
        $body = [];

        if ($pid !== null && $pid !== '') {
            $body['pid'] = $pid;
        }

        if ($recognition !== null && $recognition !== '') {
            $body['recognition'] = substr($recognition, 0, 200);
        }

        return $this->context->execute([
            'method' => 'POST',
            'path' => '/intelligence/me',
            'body' => $body,
            'options' => $options,
        ])->data;
    }

    /**
     * Server token only. Links a CONSENTING browser (the `fsa_pid` browser id) to the newsletter subscriber a click link was sent to
     * (`POST /intelligence/link` with `newsletterToken`, plan ootb-integrations D9): `$token` is the `fscn` query parameter the Hub's redirect
     * added. The Hub verifies the token, needs Intelligence `recognition` on and stores a CLAIMED link (source `newsletter`); it never creates
     * a profile. Answers `{active, linked}`. {@see \FullStackStudio\Content\Laravel\NewsletterClickLink} calls this for you, once per browser
     * and token, never under `Sec-GPC: 1`.
     *
     * @param array{timeoutMs?: int} $options
     * @return array{active?: bool, linked?: bool}
     */
    public function linkNewsletterClick(string $pid, string $token, array $options = []): array
    {
        return $this->context->execute([
            'method' => 'POST',
            'path' => '/intelligence/link',
            'body' => ['pid' => $pid, 'newsletterToken' => $token],
            'options' => $options,
        ])->data;
    }
}
