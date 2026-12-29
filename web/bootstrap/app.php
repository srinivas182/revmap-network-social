<?php

declare(strict_types=1);

use App\Modules\Access\AppDevice;
use App\Modules\Access\CheckDevice;
use App\Modules\Health\RecordRequest;
use App\Modules\Launch\OldAddress;
use App\Modules\People\NeedsApproval;
use App\Modules\Shield\Brakes;
use App\Modules\Shield\CheckFiles;
use App\Modules\Subscriptions\NeedsSubscription;
use App\Modules\Watchover\Catcher;
use App\Platform\Api\AppDoor;
use App\Platform\Api\AppShape;
use App\Platform\Http\Middleware\CleanInput;
use App\Platform\Http\Middleware\EnsureAgencyMay;
use App\Platform\Http\Middleware\EnsureApproved;
use App\Platform\Http\Middleware\EnsureCan;
use App\Platform\Http\Middleware\EnsureModuleIsOn;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Http\Middleware\EnsureRole;
use App\Platform\Http\Middleware\EnsureStaff;
use App\Platform\Http\Middleware\HandleInertiaRequests;
use App\Platform\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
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
            append: ['throttle:site', Brakes::class, CheckDevice::class, CheckFiles::class, HandleInertiaRequests::class, SecurityHeaders::class, NeedsApproval::class, NeedsSubscription::class],
            prepend: [RecordRequest::class],
        );
        $middleware->append([CleanInput::class, OldAddress::class]);
        // The phone app: no cookies, a token for each device.
        $middleware->group('app', [RecordRequest::class, AppDoor::class, AppDevice::class, 'throttle:app', Brakes::class, CheckFiles::class, SubstituteBindings::class]);
        $middleware->alias(['agency-may' => EnsureAgencyMay::class, 'shape' => AppShape::class, 'module' => EnsureModuleIsOn::class, 'staff' => EnsureStaff::class, 'role' => EnsureRole::class, 'can-do' => EnsureCan::class, 'approved' => EnsureApproved::class, 'recent' => EnsureRecentSignIn::class]);
        $middleware->redirectGuestsTo(fn (): string => route('login'));
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Watchover notes every fault that we would log.
        $exceptions->report(function (Throwable $error): void {
            app(Catcher::class)->thrown($error);
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia')),
        );
        $exceptions->respond(function (Response $response, Throwable $error, Request $request): Response {
            $status = $response->getStatusCode();

            if ($status === 419) {
                return back()->with('message', 'Your page was open for a long time. Please try again.');
            }

            // Someone was a moment too late, or too early. They see the page as it is now, and why.
            if (in_array($status, [400, 409, 410, 413, 422], true) && $request->header('X-Inertia') && ! $request->is('api/*') && ! $request->isMethod('GET')) {
                return back()->with('message', $error->getMessage() ?: 'Something changed here in the meantime. This is how it is now.')->with('tone', 'bad');
            }

            // A program gets words that it can read. Never the names of our own parts.
            if ($response instanceof JsonResponse && ($status === 404 || $status === 500 && ! config('app.debug'))) {
                return $response->setData(['message' => $status === 404 ? 'We cannot find this.' : 'Something went wrong on our side. We have been told.']);
            }

            if ($response instanceof JsonResponse || $request->is('api/*') || $request->is('up') || ! in_array($status, [403, 404, 429, 503], true) && ! ($status === 500 && ! config('app.debug'))) {
                return $response;
            }

            return Inertia::render('error', ['status' => $status])->toResponse($request)->setStatusCode($status);
        });
    })->create();
