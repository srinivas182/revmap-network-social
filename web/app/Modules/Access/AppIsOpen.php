<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class AppIsOpen
{
    public function __construct(private Features $features) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($this->features->audience('access.app') === Audience::Off, 404);

        return $next($request);
    }
}
