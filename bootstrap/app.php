<?php

use App\Exceptions\DomainRuleException;
use App\Http\Middleware\EnsureContentTypeAccess;
use App\Http\Middleware\EnsurePartner;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware('web')->group(base_path('routes/admin.php'));
            Route::middleware('web')->group(base_path('routes/admin-editorial.php'));
            Route::middleware('web')->group(base_path('routes/partner.php'));
            Route::middleware('web')->group(base_path('routes/partner-pilgrimage.php'));
            Route::middleware('web')->group(base_path('routes/admin-pilgrimage.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'city', 'locale']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            RequirePasswordChange::class,
        ]);

        $middleware->alias([
            'locale' => SetLocale::class,
            'staff' => EnsureStaff::class,
            'partner' => EnsurePartner::class,
            'content.type' => EnsureContentTypeAccess::class,
        ]);

        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        $middleware->redirectUsersTo(function (Request $request): string {
            if ($request->user()?->is_staff) {
                return '/admin';
            }

            if ($request->user()?->isPartner()) {
                return '/partner';
            }

            return '/'.($request->cookie('locale') ?: 'en').'/account';
        });

        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->is('admin', 'admin/*', 'settings', 'settings/*', 'partner', 'partner/*', 'password/change')) {
                return route('login');
            }

            $locale = $request->route('locale') ?: ($request->cookie('locale') ?: 'en');

            return route('sign-in', ['locale' => $locale, 'return' => '/'.ltrim($request->path(), '/')]);
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (DomainRuleException $e, Request $request) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['code' => $e->errorCode, 'message' => $e->getMessage()], 422);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['domain' => $e->getMessage()])->with('error_code', $e->errorCode);
        });

        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            if (! app()->environment(['local', 'testing']) || in_array($status, [403, 404, 410, 419, 429, 503], true)) {
                if (in_array($status, [403, 404, 410, 429, 500, 503], true) && ! $request->expectsJson() && $request->method() === 'GET') {
                    return Inertia::render('system/Error', ['status' => $status])
                        ->toResponse($request)
                        ->setStatusCode($status);
                }
            }

            return $response;
        });
    })->create();
