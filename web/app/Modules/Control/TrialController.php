<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Platform\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Try a setting on your own screen first. Nobody else sees it, and nothing that is saved, sent or charged uses it. */
final class TrialController
{
    public function start(Request $request, Settings $settings, string $key): RedirectResponse
    {
        $definition = ModulesController::setting($settings, $key);
        abort_if($definition->isSensitive, 422, 'This one cannot be tried out.');
        $value = $request->validate(['value' => $definition->validationRules()])['value'] ?? null;
        $request->session()->put(Settings::TRIAL, [...(array) $request->session()->get(Settings::TRIAL, []), $key => $value]);

        return back()->with('message', 'You see the new value now. Everyone else has the old one.');
    }

    public function stop(Request $request): RedirectResponse
    {
        $request->session()->forget(Settings::TRIAL);

        return back()->with('message', 'You see what everyone sees again.');
    }

    /** Everyone gets what was tried. */
    public function publish(Request $request, Settings $settings): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']])['reason'];

        foreach ((array) $request->session()->pull(Settings::TRIAL, []) as $key => $value) {
            $settings->set((string) $key, $value, $reason);
        }

        return back()->with('message', 'Everyone has the new values now.');
    }
}
