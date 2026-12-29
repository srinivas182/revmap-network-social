<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Platform\Settings\Settings;
use Illuminate\Http\JsonResponse;

/** The two files Apple and Google read before a link to our website may open our app. */
final readonly class AppLinks
{
    private const string APP = 'ai.socialrealestate.app';

    private const array PATHS = ['/property/*', '/messages/*', '/visit/*', '/in/*', '/leads/*', '/enquiries/*', '/alerts'];

    public function __construct(private Settings $settings) {}

    public function apple(): JsonResponse
    {
        $team = (string) $this->settings->get('access.app-apple');
        abort_if($team === '', 404);

        return $this->answer(['applinks' => ['details' => [['appIDs' => ["{$team}.".self::APP], 'components' => array_map(fn (string $path): array => ['/' => $path], self::PATHS)]]]]);
    }

    public function android(): JsonResponse
    {
        $keys = array_values(array_filter(array_map(trim(...), explode(',', (string) $this->settings->get('access.app-android')))));
        abort_if($keys === [], 404);

        return $this->answer([['relation' => ['delegate_permission/common.handle_all_urls'], 'target' => ['namespace' => 'android_app', 'package_name' => self::APP, 'sha256_cert_fingerprints' => $keys]]]);
    }

    /** @param array<mixed> $file */
    private function answer(array $file): JsonResponse
    {
        return response()->json($file, options: JSON_UNESCAPED_SLASHES)->header('Cache-Control', 'public, max-age=3600');
    }
}
