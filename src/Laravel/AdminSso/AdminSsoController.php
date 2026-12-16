<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Laravel\AdminSso;

use FullStackStudio\Content\ContentClient;
use FullStackStudio\Content\ContentException;
use FullStackStudio\Content\Laravel\ContentServiceProvider;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

/**
 * `GET /_fsc/admin-sso?t=<token>` (plan site-admin-sso D5): the landing route of a one-click login from the FullStack Studio portal.
 *
 * 1. No handler registered (`Content::adminSso()`): 404, no Hub call.
 * 2. A token of another shape than the Hub's (`fsc_asso_` + 43 base64url characters): the neutral 403 page, no Hub call.
 * 3. At most {@see self::PER_MINUTE} attempts per visitor IP per minute, then 429 without a Hub call.
 * 4. The token is redeemed once at the Hub with the server token ({@see ContentClient::redeemAdminSso()}). Unknown, used, expired: the
 *    neutral 403 page. Hub unreachable or another refusal: 503 (open the panel again from the portal).
 * 5. The site's handler gets the {@see \FullStackStudio\Content\AdminSsoLogin} and the request; it returns a response (normally a redirect to
 *    `$login->redirectTo` after logging the user in). `null` or `false` = not allowed in: the neutral 403 page "no access". A handler that
 *    throws is reported and answered with a neutral 500 page.
 *
 * Every answer of this route carries `Cache-Control: no-store`, `Referrer-Policy: no-referrer` and `X-Robots-Tag: noindex`. The token is
 * removed from the request (query, `QUERY_STRING`, `REQUEST_URI`) before anything runs, so it is not in `fullUrl()` or the session's
 * `_previous.url`, and the error reporter redacts it. Access logs in front of PHP (nginx, Cloudflare) still see it: it works 60 s and once.
 */
final class AdminSsoController
{
    public const TOKEN_PATTERN = '/^fsc_asso_[A-Za-z0-9_-]{43}$/D';

    /** Login attempts per visitor IP per minute. */
    public const PER_MINUTE = 20;

    private const TIMEOUT_MS = 5000;

    public function __invoke(Request $request, AdminSso $sso, ContentClient $client): SymfonyResponse
    {
        // Before anything else: the token leaves the request (query bag, QUERY_STRING, REQUEST_URI), so neither the handler, `fullUrl()`,
        // the session's `_previous.url` nor a reporter that reads the request sees it. Only the redaction list keeps it, in memory.
        $token = self::takeToken($request);
        $handler = $sso->handler();

        if ($handler === null) {
            return self::secure(new Response('Not Found', 404, ['Content-Type' => 'text/plain; charset=utf-8']));
        }

        if (! is_string($token) || preg_match(self::TOKEN_PATTERN, $token) !== 1) {
            return self::page(403, 'Inloglink ongeldig', 'Deze inloglink is verlopen of al gebruikt. Open het beheerpaneel opnieuw vanuit het portaal.');
        }

        if (self::throttled($request)) {
            return self::page(429, 'Te veel pogingen', 'Probeer het over een minuut opnieuw vanuit het portaal.', ['Retry-After' => '60']);
        }

        try {
            $login = $client->redeemAdminSso($token, ['timeoutMs' => self::TIMEOUT_MS]);
        } catch (ContentException $error) {
            if ($error->status() === 404) {
                return self::page(403, 'Inloglink ongeldig', 'Deze inloglink is verlopen of al gebruikt. Open het beheerpaneel opnieuw vanuit het portaal.');
            }

            report($error);

            return self::page(503, 'Inloggen lukt nu niet', 'Het beheerpaneel kan je nu niet inloggen. Open het over een minuut opnieuw vanuit het portaal.');
        }

        try {
            $result = $handler($login, $request);

            if ($result === null || $result === false) {
                return self::page(403, 'Geen toegang', 'Je hebt geen toegang tot het beheerpaneel van deze site.');
            }

            return self::secure(Router::toResponse($request, $result));
        } catch (Throwable $error) {
            // The handler is the site's own code; its failure is reported (the token is not in the request any more and is redacted) and
            // the user gets a neutral page with the same headers as every other answer of this route.
            report($error);

            return self::page(500, 'Inloggen lukt nu niet', 'Er ging iets mis bij het inloggen in het beheerpaneel. Open het opnieuw vanuit het portaal.');
        }
    }

    /**
     * Reads `t` and removes it from every place the request keeps it: the query bag, `QUERY_STRING`, `REQUEST_URI` (and the cached request
     * URI) and the PHP superglobals. Other query parameters stay. The token is kept in the request attribute {@see AdminSso::TOKEN_ATTRIBUTE}
     * for the error reporter's redaction list only.
     */
    private static function takeToken(Request $request): mixed
    {
        $token = $request->query('t');
        $request->query->remove('t');

        if (is_string($token) && $token !== '') {
            $request->attributes->set(AdminSso::TOKEN_ATTRIBUTE, $token);
        }

        $query = self::withoutToken((string) $request->server->get('QUERY_STRING', ''));
        $uri = (string) strtok((string) $request->server->get('REQUEST_URI', '/'), '?');
        $uri .= $query === '' ? '' : '?' . $query;
        $request->server->set('QUERY_STRING', $query);
        $request->server->set('REQUEST_URI', $uri);

        try {
            // Symfony caches the request URI after the router read it; forget it so it is rebuilt from the scrubbed server bag.
            (new \ReflectionProperty(SymfonyRequest::class, 'requestUri'))->setValue($request, null);
        } catch (Throwable) {
        }

        unset($_GET['t'], $_REQUEST['t']);

        if (isset($_SERVER['QUERY_STRING']) || isset($_SERVER['REQUEST_URI'])) {
            $_SERVER['QUERY_STRING'] = $query;
            $_SERVER['REQUEST_URI'] = $uri;
        }

        return $token;
    }

    /** A raw query string without its `t` pairs (also an encoded or array-style `t`). */
    private static function withoutToken(string $query): string
    {
        $pairs = array_filter(explode('&', $query), static function (string $pair): bool {
            $key = rawurldecode(urldecode(explode('=', $pair, 2)[0]));

            return $pair !== '' && $key !== 't' && ! str_starts_with($key, 't[');
        });

        return implode('&', $pairs);
    }

    /** The per-IP limit. A cache failure never blocks a login. */
    private static function throttled(Request $request): bool
    {
        $ip = ContentServiceProvider::visitorIp($request, config('content.forms.ip_header'));
        $key = 'fsc-admin-sso:' . hash('sha256', (string) $ip);

        try {
            $limiter = app(RateLimiter::class);

            if ($limiter->tooManyAttempts($key, self::PER_MINUTE)) {
                return true;
            }

            $limiter->hit($key, 60);
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    /** @param array<string, string> $headers */
    private static function page(int $status, string $title, string $message, array $headers = []): SymfonyResponse
    {
        $html = view('content::admin-sso.message', ['status' => $status, 'title' => $title, 'message' => $message])->render();

        return self::secure(new Response($html, $status, ['Content-Type' => 'text/html; charset=utf-8', ...$headers]));
    }

    private static function secure(SymfonyResponse $response): SymfonyResponse
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
