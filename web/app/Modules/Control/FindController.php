<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Find\Found;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Roles\CurrentRole;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** One search for SRE over people, homes, stays, groups, invoices and the help desk. Nobody finds what they may not open. */
final readonly class FindController
{
    private const MOST = 5;

    public function __construct(private ModuleRegistry $modules, private Container $container, private Features $features, private CurrentRole $current) {}

    public function __invoke(Request $request): JsonResponse
    {
        $words = trim((string) $request->string('q')->limit(80, ''));
        $parts = [];

        foreach (mb_strlen($words) < 2 ? [] : $this->modules->all() as $module) {
            if ($module->finds() === null || (! $module->isCore() && $this->features->audience($module->switchKey()) === Audience::Off)) {
                continue;
            }

            $finds = $this->container->make($module->finds());
            $found = $this->current->get()?->can($finds->area()) === true ? $finds->find($words, self::MOST) : [];

            if ($found !== []) {
                $parts[] = ['label' => $finds->label(), 'lines' => array_map(fn (Found $one): array => ['title' => $one->title, 'detail' => $one->detail, 'href' => $one->href], $found)];
            }
        }

        // People first: most of the time it is a person or an agency.
        usort($parts, fn (array $a, array $b): int => ($a['label'] === 'People and agencies' ? 0 : 1) <=> ($b['label'] === 'People and agencies' ? 0 : 1));

        return response()->json(['parts' => $parts])->header('Cache-Control', 'no-store');
    }
}
