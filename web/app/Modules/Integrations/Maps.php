<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\MapSource;
use App\Platform\Http\MapHost;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Four ways to show a map. Pages never know which one is on. */
final class Maps implements MapHost, MapSource
{
    private const GOOGLE = 'https://tile.googleapis.com';

    public function __construct(private readonly Credentials $credentials) {}

    public function current(): ?array
    {
        if (($keys = $this->credentials->for('google-maps')) !== null) {
            return $this->google($keys['api_key']);
        }

        if (($keys = $this->credentials->for('maptiler')) !== null) {
            return ['style' => 'https://api.maptiler.com/maps/'.($keys['style'] ?: 'streets-v2').'/style.json?key='.$keys['api_key'], 'host' => 'https://api.maptiler.com', 'google' => null];
        }

        if (($keys = $this->credentials->for('other-map')) !== null) {
            return ['style' => $keys['style'], 'host' => 'https://'.parse_url($keys['style'], PHP_URL_HOST), 'google' => null];
        }

        return $this->credentials->for('openstreetmap') === null ? null : ['style' => 'https://tiles.openfreemap.org/styles/liberty', 'host' => 'https://tiles.openfreemap.org', 'google' => null];
    }

    /** Only the address, in one question to the database and none to Google, because every page asks. */
    public function host(): ?string
    {
        $on = Integration::query()->whereIn('service', ['google-maps', 'maptiler', 'other-map', 'openstreetmap'])->where('is_on', true)->get()->keyBy('service');

        return match (true) {
            $on->has('google-maps') => self::GOOGLE, $on->has('maptiler') => 'https://api.maptiler.com',
            $on->has('other-map') => 'https://'.parse_url((string) $on->get('other-map')?->credentials['style'], PHP_URL_HOST),
            $on->has('openstreetmap') => 'https://tiles.openfreemap.org', default => null,
        };
    }

    /**
     * Google gives one pass for all visitors, which lasts about two weeks.
     *
     * @return array{style: array<string, mixed>, host: string, google: string}|null
     */
    private function google(string $key): ?array
    {
        $name = 'integrations.google-map.'.hash('sha256', $key);
        $session = Cache::get($name) ?? rescue(function () use ($key, $name): ?string {
            $pass = self::ask($key)->throw()->json();
            Cache::put($name, $pass['session'], CarbonImmutable::createFromTimestamp((int) $pass['expiry'])->subDay());

            return $pass['session'];
        });

        // No map is better than a broken page.
        return is_string($session) ? [
            'style' => ['version' => 8, 'sources' => ['google' => ['type' => 'raster', 'tiles' => [self::GOOGLE."/v1/2dtiles/{z}/{x}/{y}?session={$session}&key={$key}"], 'tileSize' => 256, 'maxzoom' => 22]], 'layers' => [['id' => 'google', 'type' => 'raster', 'source' => 'google']]],
            'host' => self::GOOGLE, 'google' => "session={$session}&key={$key}",
        ] : null;
    }

    public static function ask(string $key): Response
    {
        return Http::timeout(8)->connectTimeout(4)->withHeaders(['Referer' => url('/')])->post(self::GOOGLE.'/v1/createSession?key='.urlencode($key), ['mapType' => 'roadmap', 'language' => 'en-AU', 'region' => 'AU']);
    }
}
