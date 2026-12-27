<?php

declare(strict_types=1);

namespace App\Modules\Measure;

use App\Modules\Integrations\Contracts\Credentials;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Http\Request;

/** Google Analytics and the Meta Pixel: on public pages only, and only for someone who said yes. */
final readonly class Counting
{
    public const COOKIE = 'sre_choice';

    public const DAYS = 180;

    /** Pages for everyone. Nothing of these services ever loads where people sign in, write or pay, or where the address is a key. */
    public const PAGES = '^/(?:$|(?:search|property|agent|agency|suburb|school|for|groups|market/how)(?:/|$)|(?:agents|about|faqs|contact|prices|calculators|thanks|privacy-policy|terms-and-conditions|top-sharers)$)';

    private const GOOGLE = ['script' => ['https://www.googletagmanager.com'], 'connect' => ['https://*.google-analytics.com', 'https://*.analytics.google.com', 'https://www.googletagmanager.com'], 'img' => ['https://*.google-analytics.com', 'https://www.googletagmanager.com']];

    private const META = ['script' => ['https://connect.facebook.net'], 'connect' => ['https://www.facebook.com'], 'img' => ['https://www.facebook.com']];

    public function __construct(private Features $features, private Settings $settings, private Credentials $keys) {}

    /** @return array{google: string|null, meta: string|null}|null null when nobody is asked anything */
    public function services(): ?array
    {
        if (! $this->features->enabled('module.measure') || trim((string) $this->settings->get('measure.advice')) === '') {
            return null;
        }

        $google = $this->keys->for('google-analytics')['measurement_id'] ?? null;
        $meta = $this->keys->for('meta-pixel')['pixel_id'] ?? null;

        return $google === null && $meta === null ? null : ['google' => $google, 'meta' => $meta];
    }

    /**
     * What the page needs, and the only moment when the browser may load something from these services.
     *
     * @return array{google: string|null, meta: string|null, said: string|null, pages: string}|null
     */
    public function page(Request $request): ?array
    {
        $services = $this->services();

        if ($services === null) {
            return null;
        }

        $said = $request->cookie(self::COOKIE);
        // A browser that asks every site not to follow it has answered already.
        $said = $request->header('Sec-GPC') === '1' ? 'no' : (in_array($said, ['yes', 'no'], true) ? $said : null);

        if ($said === 'yes' && preg_match('#'.self::PAGES.'#', '/'.ltrim($request->path(), '/')) === 1) {
            $request->attributes->set('measure-hosts', array_merge_recursive($services['google'] === null ? [] : self::GOOGLE, $services['meta'] === null ? [] : self::META));
        }

        // Before a yes the browser gets no number of any service.
        return ['google' => $said === 'yes' ? $services['google'] : null, 'meta' => $said === 'yes' ? $services['meta'] : null, 'said' => $said, 'pages' => self::PAGES];
    }
}
