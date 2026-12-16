<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Laravel\AdminSso;

use FullStackStudio\Content\AdminSsoLogin;
use FullStackStudio\Content\Laravel\Auto\Auto;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;

/**
 * One-click login from the FullStack Studio portal into the site's own admin panel (plan site-admin-sso D5).
 *
 * The portal sends the user to `GET /_fsc/admin-sso?t=<single-use token>` on this site; the SDK redeems the token with the server token and
 * calls the ONE handler the site registered with `Content::adminSso(fn (AdminSsoLogin $login, Request $request) => ...)`. The handler decides
 * who may in and logs the user in with the site's own auth; the SDK never creates a user or a session itself.
 *
 * Holds that handler (a container singleton, so it is per application and Octane safe) and registers the route: in the service provider's
 * `boot()`, before the site's route files (a catch-all of the site does not shadow it), in the `web` group (the handler can use the session).
 * `FSC_AUTO_ADMIN_SSO=false` (or `FSC_AUTO=false`) switches the route off.
 */
final class AdminSso
{
    /** The URI of the route (no leading slash), the same path the Hub puts in the login URL. */
    public const URI = '_fsc/admin-sso';

    public const NAME = 'content.admin-sso';

    /** Request attribute with the token of the current login, only for the error reporter's redaction list. */
    public const TOKEN_ATTRIBUTE = 'fsc.admin_sso.token';

    /** @var (callable(AdminSsoLogin, Request): mixed)|null */
    private $handler = null;

    /** @param callable(AdminSsoLogin, Request): mixed $handler */
    public function using(callable $handler): void
    {
        $this->handler = $handler;
    }

    /** @return (callable(AdminSsoLogin, Request): mixed)|null */
    public function handler(): ?callable
    {
        return $this->handler;
    }

    public function hasHandler(): bool
    {
        return $this->handler !== null;
    }

    public static function enabled(): bool
    {
        return Auto::on('admin_sso');
    }

    /** Called once from the service provider's `boot()`. */
    public static function registerRoute(Application $app): void
    {
        if ((method_exists($app, 'routesAreCached') && $app->routesAreCached()) || ! self::enabled()) {
            return;
        }

        /** @var Router $router */
        $router = $app->make('router');
        $router->middleware('web')->get(self::URI, AdminSsoController::class)->name(self::NAME);

        $routes = $router->getRoutes();
        $routes->refreshNameLookups();
        $routes->refreshActionLookups();
    }
}
