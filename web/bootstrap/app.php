<?php

declare(strict_types=1);

use App\Modules\Health\RecordRequest;
use App\Platform\Http\Middleware\EnsureModuleIsOn;
use App\Platform\Http\Middleware\EnsureStaff;
use App\Platform\Http\Middleware\HandleInertiaRequests;
use App\Platform\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(
            append: [HandleInertiaRequests::class, SecurityHeaders::class],
            prepend: [RecordRequest::class],
        );
        $middleware->alias(['module' => EnsureModuleIsOn::class, 'staff' => EnsureStaff::class]);
        $middleware->redirectGuestsTo(fn (): string => route('staff.sign-in'));
        $middleware->redirectUsersTo('/admin');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia')),
        );
        $exceptions->respond(function (Response $response, Throwable $error, Request $request): Response {
            $status = $response->getStatusCode();

            if ($status === 419) {
                return back()->with('message', 'Your page was open for a long time. Please try again.');
            }

            if ($request->is('api/*') || $request->is('up') || ! in_array($status, [403, 404, 429, 503], true) && ! ($status === 500 && ! config('app.debug'))) {
                return $response;
            }

            return Inertia::render('error', ['status' => $status])->toResponse($request)->setStatusCode($status);
        });
    })->create();
