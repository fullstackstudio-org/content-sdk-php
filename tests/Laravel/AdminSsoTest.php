<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Tests\Laravel;

use FullStackStudio\Content\AdminSsoLogin;
use FullStackStudio\Content\ContentClient;
use FullStackStudio\Content\ContentException;
use FullStackStudio\Content\Http\Response as HubResponse;
use FullStackStudio\Content\Http\TransportException;
use FullStackStudio\Content\Laravel\AdminSso\AdminSso;
use FullStackStudio\Content\Laravel\Errors\Errors;
use FullStackStudio\Content\Laravel\Facades\Content;
use FullStackStudio\Content\Tests\Support\FakeTransport;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The one-click login from the portal into the site's own admin panel (plan site-admin-sso D5): `GET /_fsc/admin-sso?t=` redeems the token at
 * the Hub with the server token and calls the site's handler. Against a fake transport: no network call and no real Hub.
 */
final class AdminSsoTest extends LaravelTestCase
{
    /** A token as the Hub makes it: `fsc_asso_` + 32 random bytes as base64url without padding. */
    private const TOKEN = 'fsc_asso_AbCdEfGhIjKlMnOpQrStUvWxYz0123456789_-AbCde';

    private FakeTransport $http;

    /** @var array<string, mixed> */
    private array $config = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakes();
    }

    private function fakes(): void
    {
        $this->http = new FakeTransport();
        $this->app->singleton(ContentClient::class, fn () => new ContentClient(['token' => 'fsc_srv_laraveltoken', 'baseUrl' => 'https://content.test', 'transport' => $this->http]));
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        foreach ($this->config as $key => $value) {
            $app['config']->set($key, $value);
        }
    }

    protected function defineRoutes($router): void
    {
        // A site with a root catch-all that would answer any other path with a 200.
        $router->middleware('web')->get('/{path}', static fn (): string => 'site')->where('path', '.*');
    }

    /** @param array<string, mixed> $config */
    private function site(array $config): void
    {
        $this->config = $config;
        $this->refreshApplication();
        $this->fakes();
    }

    /** @return array<string, mixed> */
    private static function login(array $over = []): array
    {
        return array_replace_recursive([
            'user' => ['id' => '0c9a1f7e-5b2d-4e8a-9f31-6d2c4b8a1e70', 'email' => 'eigenaar@klant.test', 'name' => 'Eva Eigenaar', 'role' => 'owner'],
            'customer' => ['id' => '7d1e0c3a-2b4f-4c6d-8e9f-0a1b2c3d4e5f', 'name' => 'Klant BV'],
            'impersonatedBy' => null,
            'redirectTo' => 'https://example.nl/admin/dashboard',
            'issuedAt' => '2026-12-16T12:00:00.000Z',
        ], $over);
    }

    private static function assertSecure(\Symfony\Component\HttpFoundation\Response $response): void
    {
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertSame('noindex', $response->headers->get('X-Robots-Tag'));
    }

    public function testWithoutAHandlerTheRouteIs404WithoutAHubCall(): void
    {
        $response = $this->get('/_fsc/admin-sso?t=' . self::TOKEN);

        self::assertSame(404, $response->getStatusCode());
        self::assertCount(0, $this->http->requests);
        self::assertSecure($response->baseResponse);
    }

    public function testAValidTokenIsRedeemedAndTheHandlerLogsTheUserIn(): void
    {
        $seen = null;
        Content::adminSso(function (AdminSsoLogin $login, Request $request) use (&$seen) {
            $seen = [$login, $request->query('t'), $request->hasSession()];

            return redirect($login->redirectTo);
        });
        $this->http->queue(FakeTransport::json(self::login(['impersonatedBy' => 'Sanne van Support'])));

        $response = $this->get('/_fsc/admin-sso?t=' . self::TOKEN);

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('https://example.nl/admin/dashboard', $response->headers->get('Location'));
        self::assertSecure($response->baseResponse);

        $sent = $this->http->last();
        self::assertSame('POST', $sent->method);
        self::assertSame('https://content.test/api/v1/admin-sso/redeem', $sent->url);
        self::assertSame('Bearer fsc_srv_laraveltoken', $sent->headers['Authorization']);
        self::assertSame(['token' => self::TOKEN], json_decode((string) $sent->body, true));
        self::assertSame(5000, $sent->timeoutMs);

        [$login, $query, $session] = $seen;
        self::assertInstanceOf(AdminSsoLogin::class, $login);
        self::assertSame(['0c9a1f7e-5b2d-4e8a-9f31-6d2c4b8a1e70', 'eigenaar@klant.test', 'Eva Eigenaar', 'owner', '7d1e0c3a-2b4f-4c6d-8e9f-0a1b2c3d4e5f', 'Klant BV', 'Sanne van Support'], [$login->userId, $login->email, $login->name, $login->role, $login->customerId, $login->customerName, $login->impersonatedBy]);
        self::assertTrue($login->isManager());
        self::assertTrue($login->isImpersonated());
        // The handler never sees the token, and runs in the `web` group (session).
        self::assertNull($query);
        self::assertTrue($session);
    }

    public function testAHandlerThatLetsNobodyInShowsTheNoAccessPage(): void
    {
        Content::adminSso(static fn (AdminSsoLogin $login) => $login->isManager() ? redirect($login->redirectTo) : null);
        $this->http->queue(FakeTransport::json(self::login(['user' => ['role' => 'member']])));

        $response = $this->get('/_fsc/admin-sso?t=' . self::TOKEN);

        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('Je hebt geen toegang tot het beheerpaneel van deze site.', (string) $response->getContent());
        self::assertSecure($response->baseResponse);
    }

    /** @return array<string, array{0: string}> */
    public static function malformedTokens(): array
    {
        return [
            'no token' => [''],
            'empty' => ['?t='],
            'another prefix' => ['?t=fsc_srv_AbCdEfGhIjKlMnOpQrStUvWxYz0123456789_-AbCde'],
            'one character short' => ['?t=fsc_asso_AbCdEfGhIjKlMnOpQrStUvWxYz0123456789_-AbCd'],
            'padding' => ['?t=fsc_asso_AbCdEfGhIjKlMnOpQrStUvWxYz0123456789_-AbC='],
            'an array' => ['?t[]=' . self::TOKEN],
        ];
    }

    #[DataProvider('malformedTokens')]
    public function testAMalformedTokenGetsTheNeutralPageWithoutAHubCall(string $query): void
    {
        Content::adminSso(static fn (AdminSsoLogin $login) => redirect($login->redirectTo));

        $response = $this->get('/_fsc/admin-sso' . $query);

        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('Deze inloglink is verlopen of al gebruikt. Open het beheerpaneel opnieuw vanuit het portaal.', (string) $response->getContent());
        self::assertCount(0, $this->http->requests);
    }

    public function testAnUnknownUsedOrExpiredTokenGetsTheNeutralPage(): void
    {
        $called = false;
        Content::adminSso(function () use (&$called) {
            $called = true;

            return null;
        });
        $this->http->queue(FakeTransport::json(['error' => ['code' => 'token_invalid', 'message' => 'This login token is unknown, used or expired']], 404));

        $response = $this->get('/_fsc/admin-sso?t=' . self::TOKEN);

        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('Deze inloglink is verlopen of al gebruikt.', (string) $response->getContent());
        self::assertStringNotContainsString(self::TOKEN, (string) $response->getContent());
        self::assertFalse($called);
        self::assertSecure($response->baseResponse);
    }

    /** @return array<string, array{0: HubResponse|TransportException}> */
    public static function hubFailures(): array
    {
        return [
            'a timeout' => [new TransportException('timed out', true)],
            'the Hub is unreachable' => [new TransportException('connection refused')],
            'the Hub fails (500)' => [FakeTransport::json(['error' => ['code' => 'internal_error', 'message' => 'x']], 500)],
            'a publishable token (403)' => [FakeTransport::json(['error' => ['code' => 'insufficient_scope', 'message' => 'x']], 403)],
            'an unexpected shape' => [FakeTransport::json(['user' => 'x'])],
        ];
    }

    #[DataProvider('hubFailures')]
    public function testAHubThatCannotAnswerGives503(HubResponse|TransportException $outcome): void
    {
        Content::adminSso(static fn (AdminSsoLogin $login) => redirect($login->redirectTo));
        $this->http->queue($outcome);

        $response = $this->get('/_fsc/admin-sso?t=' . self::TOKEN);

        self::assertSame(503, $response->getStatusCode());
        self::assertStringContainsString('Open het over een minuut opnieuw vanuit het portaal.', (string) $response->getContent());
        self::assertSecure($response->baseResponse);
    }

    public function testAttemptsPerVisitorIpAreLimited(): void
    {
        Content::adminSso(static fn () => null);
        $this->http->always(FakeTransport::json(['error' => ['code' => 'token_invalid', 'message' => 'x']], 404));

        for ($i = 0; $i < 20; $i++) {
            self::assertSame(403, $this->get('/_fsc/admin-sso?t=' . self::TOKEN)->getStatusCode());
        }

        $response = $this->get('/_fsc/admin-sso?t=' . self::TOKEN);
        self::assertSame(429, $response->getStatusCode());
        self::assertSame('60', $response->headers->get('Retry-After'));
        self::assertCount(20, $this->http->requests);
    }

    public function testTheRouteIsNotShadowedByTheSiteCatchAllAndCanBeSwitchedOff(): void
    {
        Content::adminSso(static fn () => null);
        self::assertSame(AdminSso::NAME, app('router')->getRoutes()->match(Request::create('/_fsc/admin-sso'))->getName());

        $this->site(['content.auto.admin_sso' => false]);
        Content::adminSso(static fn () => null);
        $response = $this->get('/_fsc/admin-sso?t=' . self::TOKEN);

        self::assertSame('site', $response->getContent());
        self::assertCount(0, $this->http->requests);
    }

    public function testTheTokenIsRedactedFromErrorReports(): void
    {
        $redactions = null;
        Content::adminSso(function () use (&$redactions) {
            // What the error reporter would remove from an exception thrown by the handler.
            $redactions = app(Errors::class)->redactions();

            return null;
        });
        $this->http->queue(FakeTransport::json(self::login()));

        $this->get('/_fsc/admin-sso?t=' . self::TOKEN);

        self::assertSame([self::TOKEN => '…', rawurlencode(self::TOKEN) => '…'], $redactions);
    }

    public function testAHandlerThatThrowsIsReportedWithoutTheTokenAndGetsANeutral500(): void
    {
        Content::adminSso(static fn () => throw new \RuntimeException('database down'));
        $this->http->queue(FakeTransport::json(self::login()));
        $logged = [];
        $this->app['events']->listen(\Illuminate\Log\Events\MessageLogged::class, function ($event) use (&$logged): void {
            $exception = $event->context['exception'] ?? null;
            $logged[] = $event->message . ($exception instanceof \Throwable ? $exception->getMessage() . $exception->getTraceAsString() : '') . json_encode(array_diff_key($event->context, ['exception' => 1]));
        });

        $response = $this->get('/_fsc/admin-sso?t=' . self::TOKEN);

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('Er ging iets mis bij het inloggen in het beheerpaneel.', (string) $response->getContent());
        self::assertStringNotContainsString('database down', (string) $response->getContent());
        self::assertSecure($response->baseResponse);
        self::assertNotSame([], $logged);
        self::assertStringContainsString('database down', implode("\n", $logged));
        self::assertStringNotContainsString(self::TOKEN, implode("\n", $logged));
        self::assertStringNotContainsString(substr(self::TOKEN, 9), implode("\n", $logged));
    }

    public function testTheTokenIsNotInTheFullUrlTheRequestUriOrTheSessionPreviousUrl(): void
    {
        $seen = null;
        Content::adminSso(function (AdminSsoLogin $login, Request $request) use (&$seen) {
            $seen = [$request->fullUrl(), $request->getRequestUri(), $request->getQueryString(), $request->server('QUERY_STRING'), $request->server('REQUEST_URI'), $_GET['t'] ?? null];

            return redirect($login->redirectTo);
        });
        $this->http->queue(FakeTransport::json(self::login()));

        $this->get('/_fsc/admin-sso?t=' . self::TOKEN . '&tab=2')->assertRedirect('https://example.nl/admin/dashboard');

        self::assertIsArray($seen);
        foreach ($seen as $value) {
            self::assertStringNotContainsString(self::TOKEN, (string) $value);
        }
        self::assertSame('http://localhost/_fsc/admin-sso?tab=2', $seen[0]);
        self::assertSame('/_fsc/admin-sso?tab=2', $seen[1]);

        $previous = (string) $this->app['session.store']->get('_previous.url');
        self::assertStringContainsString('/_fsc/admin-sso', $previous);
        self::assertStringNotContainsString(self::TOKEN, $previous);
    }

    public function testAHubRedirectRuleNeverRunsOnTheLoginRoute(): void
    {
        $this->site(['content.auto.redirects' => true]);
        Content::adminSso(static fn (AdminSsoLogin $login) => redirect($login->redirectTo));
        // A redirect rule that would catch everything; the only Hub call must be the redeem.
        $this->http->queue(FakeTransport::json(self::login()));

        $this->get('/_fsc/admin-sso?t=' . self::TOKEN)->assertRedirect('https://example.nl/admin/dashboard');

        self::assertCount(1, $this->http->requests);
        self::assertSame('https://content.test/api/v1/admin-sso/redeem', $this->http->last()->url);
    }

    public function testTheClientMethodRefusesAnUnexpectedAnswer(): void
    {
        $client = new ContentClient(['token' => 'fsc_srv_x', 'baseUrl' => 'https://content.test', 'transport' => $this->http->queue(FakeTransport::json(['user' => ['id' => 'x']]))]);

        try {
            $client->redeemAdminSso(self::TOKEN);
            self::fail('expected an exception');
        } catch (ContentException $error) {
            self::assertSame('invalid_response', $error->errorCode());
            self::assertStringNotContainsString(self::TOKEN, $error->getMessage());
        }
    }
}
