<?php

use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SessionTimeout;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web([
            SetLocale::class,
            SessionTimeout::class,
        ]);
        // Behind a reverse proxy (e.g. nginx in Docker) every request would
        // otherwise share the proxy's IP, so per-IP limits such as the career
        // apply throttle would apply to all visitors together. Only proxies on
        // private/loopback networks are trusted to set X-Forwarded-*.
        $middleware->trustProxies(at: [
            '127.0.0.1',
            '::1',
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
            'fc00::/7',
        ]);
        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'menu' => \App\Http\Middleware\MenuPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Career applicants should never land on a bare 413/419/429 error page:
        // send them back to the form with a clear message instead.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (!$request->isMethod('post') || !$request->is('career/apply')) {
                return null;
            }

            $messageKey = match ($e->getStatusCode()) {
                413 => 'website.career.apply.upload_too_large',
                419 => 'website.career.apply.session_expired',
                429 => 'website.career.apply.too_many_attempts',
                default => null,
            };
            if ($messageKey === null) {
                return null;
            }

            return redirect()->back(fallback: route('career.apply'))
                ->withInput($request->except(['cv', '_token', 'g-recaptcha-response']))
                ->withErrors(['form' => __($messageKey)]);
        });
    })->create();
