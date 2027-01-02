<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Access\Contracts\MobileProof;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\Payouts\Contracts\BankDetails;
use App\Modules\People\Contracts\Field;
use App\Platform\Events\EventRecorder;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Support\PhoneNumber;
use App\Platform\Support\PublicWebsite;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** An agent and an agency owner write what the public sees of them. */
final class ProfileController
{
    public const PHOTO = ['s' => 160, 'm' => 480];

    private const LOGO = ['s' => 240, 'm' => 480];

    private const RULES = 'You write short public profiles for Australian real estate people in plain, warm English. Use only the facts given. Never add an award, a number, a result, years of work or a promise. No emojis. 60 to 110 words, in two short paragraphs. Output only the text.';

    public function __construct(private readonly CurrentRole $current, private readonly Showcase $showcase, private readonly EventRecorder $events, private readonly SignatureMaker $signatures) {}

    public function edit(#[CurrentUser] User $user, AiDesk $desk, BankDetails $bank, MobileProof $proof): Response
    {
        $role = $this->current->get();
        $profile = AgentProfile::query()->findOrNew($user->id);
        $agency = $this->ownsAgency() ? AgencyProfile::query()->findOrNew($role?->agencyId) : null;

        return Inertia::render('people/profile', [
            'me' => ['worksIn' => $profile->works_in, 'fields' => $this->isPublic() ? Field::options() : [], ...$profile->only(['show_costs', 'headline', 'about', 'phone', 'is_shown', 'address', 'calendar_link']), 'links' => (object) ($profile->links ?? []), 'email' => $user->email, 'mobile' => $user->phone, 'mobileOk' => $user->phone_verified_at !== null, 'mobileCan' => $proof->canAsk(), 'mobileWaits' => session('phone_waiting'), 'code' => trim(chunk_split((string) $user->share_code, 4, ' ')), 'isPublic' => $this->isPublic(), 'works' => Address::works($user->id), 'name' => $user->name, 'photo' => $this->showcase->address($profile->photo, 'm'), 'page' => '/agent/'.($this->showcase->agents([$user->id])[$user->id]['slug'] ?? '')],
            'agency' => $agency === null ? null : [...$agency->only(['about', 'phone', 'website', 'address', 'colour', 'contact']), 'email' => $agency->email, 'name' => $role?->agencyName, 'logo' => $this->showcase->address($agency->logo, 'm'), 'page' => '/agency/'.($this->showcase->agencies([(int) $role?->agencyId])[(int) $role?->agencyId]['slug'] ?? '')],
            'signature' => ['on' => $profile->signature['on'] ?? true, 'card' => $this->signatures->make($user, $profile, always: true)], 'kinds' => SignatureMaker::LINKS,
            'ai' => $desk->offer($user, $role?->agencyId), 'approved' => $role->approved ?? false,
            // Staff of SRE earn nothing here. Everyone else can add an account before the first dollar comes.
            'bank' => $role?->role === Role::Admin ? null : ($bank->of($user->id) ?? ['status' => 'none', 'end' => '', 'reason' => null]),
        ]);
    }

    public function update(#[CurrentUser] User $user, Request $request, PictureMaker $pictures): RedirectResponse
    {
        $rules = ['show_costs' => ['sometimes', 'boolean'], 'works_in' => ['sometimes', 'array', 'min:1', 'max:3'], 'works_in.*' => [Rule::enum(Field::class), 'distinct'], 'headline' => ['nullable', 'string', 'max:120'], 'about' => ['nullable', 'string', 'max:3000'], 'phone' => $this->phone(), 'is_shown' => ['required', 'boolean'], 'address' => ['nullable', 'string', 'max:160'], 'calendar_link' => ['nullable', 'url:https', 'max:250'], 'links' => ['nullable', 'array:'.implode(',', array_keys(SignatureMaker::LINKS))], 'links.*' => ['nullable', 'url:https,http', 'max:250', new PublicWebsite], 'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:15360']];
        // Every wrong link shows at once.
        $input = Validator::make($request->all(), $rules)->after(fn (ValidatorContract $check) => self::addAll($check, self::ownPages((array) $request->input('links', []))))->validate();
        $this->ownMobile($user, $input['phone'] ?? null);
        $picture = $this->picture($request, 'photo', $pictures, "people/{$user->id}", self::PHOTO);
        AgentProfile::query()->updateOrCreate(['user_id' => $user->id], [...Arr::except($input, ['photo', 'links']), ...(isset($input['links']) ? ['links' => array_filter($input['links'])] : []), ...($picture === null ? [] : ['photo' => $picture])]);
        DB::transaction(fn () => $this->events->record(new ProfileChanged($user->id, null)));

        return back()->with('message', $this->isPublic() ? 'Saved. Your public page changes in a moment.' : 'Saved.');
    }

    public function signature(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['look' => ['required', Rule::in(SignatureMaker::LOOKS)], 'closing' => ['required', 'string', 'max:60'], 'on' => ['required', 'boolean']]);
        AgentProfile::query()->updateOrCreate(['user_id' => $user->id], ['signature' => [...$input, 'on' => (bool) $input['on']]]);

        return back()->with('message', $input['on'] ? 'Saved. It now stands under each email you write here.' : 'Saved. Your emails go without it.');
    }

    /** One line about someone, from what they wrote themselves. */
    public function line(#[CurrentUser] User $user, Request $request, AiDesk $desk): JsonResponse
    {
        $about = $request->validate(['about' => ['nullable', 'string', 'max:3000']])['about'] ?? '';
        $role = $this->current->get();
        $facts = implode("\n", array_filter(["Role: {$role?->label()}", $role?->agencyName ? "Agency: {$role->agencyName}" : null, $about === '' ? null : "About them:\n{$about}"]));
        $reply = $desk->ask($user, $role?->agencyId, Task::ProfileDraft, 'You write the one line that stands under a name in an email signature, for someone in Australian real estate. Use only the facts given. Never add an award, a number, years of work or a promise. No emojis, no quotation marks. At most 10 words. Output only the line.', $facts, 14, fn (string $text): bool => mb_strlen(trim($text)) <= 120);

        return response()->json(['line' => $reply->text === null ? null : trim($reply->text), 'left' => $reply->left, 'problem' => $reply->problem()]);
    }

    public function updateAgency(Request $request, PictureMaker $pictures): RedirectResponse
    {
        abort_unless($this->ownsAgency(), 403);
        $agency = (int) $this->current->get()?->agencyId;
        $input = $request->validate(['about' => ['nullable', 'string', 'max:3000'], 'phone' => $this->phone(), 'website' => ['nullable', 'url:https,http', 'max:200', new PublicWebsite], 'email' => ['nullable', 'email:rfc,filter', 'max:190'], 'contact' => ['nullable', 'string', 'max:120'], 'address' => ['nullable', 'string', 'max:160'], 'colour' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], 'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        if (isset($input['colour']) && ! self::isReadable($input['colour'])) {
            throw ValidationException::withMessages(['colour' => 'White words are hard to read on this colour. Choose a darker one.']);
        }

        $picture = $this->picture($request, 'logo', $pictures, "people/agency-{$agency}", self::LOGO);
        AgencyProfile::query()->updateOrCreate(['agency_id' => $agency], [...Arr::except($input, 'logo'), ...($picture === null ? [] : ['logo' => $picture])]);
        DB::transaction(fn () => $this->events->record(new ProfileChanged(null, $agency)));

        return back()->with('message', 'Saved. Your agency page changes in a moment.');
    }

    /** Drafts or improves "About". Nothing is saved until the person presses Save. */
    public function words(#[CurrentUser] User $user, Request $request, AiDesk $desk): JsonResponse
    {
        $input = $request->validate(['about' => ['nullable', 'string', 'max:3000'], 'for' => ['required', Rule::in(['me', 'agency'])], 'how' => ['nullable', Rule::in(['tidy', 'shorter', 'warmer', 'clearer'])]]);
        $role = $this->current->get();
        $how = ['tidy' => 'Correct spelling and grammar only.', 'shorter' => 'Make it about a third shorter.', 'warmer' => 'Make it warmer.', 'clearer' => 'Use plain words and short sentences.'][$input['how'] ?? ''] ?? '';
        $facts = implode("\n", array_filter([
            $input['for'] === 'me' ? "Name: {$user->name}" : "Agency: {$role?->agencyName}", $input['for'] === 'me' ? "Role: {$role?->label()}".($role?->agencyName ? " at {$role->agencyName}" : '') : null,
            $how === '' ? null : "The text to improve:\n".($input['about'] ?? ''),
        ]));
        $reply = $desk->ask($user, $role?->agencyId, $how === '' ? Task::ProfileDraft : Task::ProfileImprove, trim(self::RULES.' '.$how), $facts, 160);

        return response()->json(['about' => $reply->text, 'left' => $reply->left, 'problem' => $reply->problem()]);
    }

    /** White on this colour must pass the 4.5 to 1 rule for easy reading. */
    public static function isReadable(string $colour): bool
    {
        [$red, $green, $blue] = array_map(function (string $part): float {
            $value = hexdec($part) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($colour, '#'), 2));

        return 1.05 / (0.2126 * $red + 0.7152 * $green + 0.0722 * $blue + 0.05) >= 4.5;
    }

    /**
     * A Facebook link leads to Facebook. Anything else confuses whoever presses it.
     *
     * @param  array<array-key, mixed>  $links
     * @return array<string, string>
     */
    private static function ownPages(array $links): array
    {
        $wrong = [];

        foreach (['facebook' => ['facebook.com', 'fb.com'], 'instagram' => ['instagram.com'], 'linkedin' => ['linkedin.com'], 'youtube' => ['youtube.com', 'youtu.be'], 'tiktok' => ['tiktok.com']] as $key => $homes) {
            $link = is_string($links[$key] ?? null) ? $links[$key] : '';
            $host = strtolower((string) parse_url($link, PHP_URL_HOST));
            $path = trim((string) parse_url($link, PHP_URL_PATH), '/');

            if ($link !== '' && (! Str::endsWith(".{$host}", array_map(fn (string $home): string => ".{$home}", $homes)) || $path === '')) {
                $name = SignatureMaker::LINKS[$key];
                $wrong["links.{$key}"] = "Paste the address of your own {$name} page. It starts with https://www.{$homes[0]}/";
            }
        }

        return $wrong;
    }

    /** @param array<string, string> $wrong */
    private static function addAll(ValidatorContract $check, array $wrong): void
    {
        foreach ($wrong as $field => $words) {
            $check->errors()->has($field) || $check->errors()->add($field, $words);
        }
    }

    /** A mobile belongs to one person. Colleagues may share the number of their office. */
    private function ownMobile(User $user, ?string $phone): void
    {
        $plain = fn (string $number): string => (string) preg_replace('/^(\\+?61|0)(?=4)/', '0', (string) preg_replace('/[^0-9+]/', '', $number));
        $mobile = $plain((string) $phone);

        if (preg_match('/^04\\d{8}$/', $mobile) !== 1) {
            return;
        }

        $same = "regexp_replace(regexp_replace(phone, '[^0-9+]', '', 'g'), '^([+]?61|0)4', '04') = ?";

        if (AgentProfile::query()->where('user_id', '<>', $user->id)->whereRaw($same, [$mobile])->exists() || User::query()->whereKeyNot($user->id)->whereNotNull('phone_verified_at')->whereRaw($same, [$mobile])->exists()) {
            throw ValidationException::withMessages(['phone' => 'Another member uses this mobile already. Use your own number, or the number of your office.']);
        }
    }

    /** @return list<mixed> */
    private function phone(): array
    {
        return ['nullable', 'string', 'max:20', new PhoneNumber];
    }

    /**
     * @param  array<string, int>  $sizes
     * @return array{place: string, path: string, width: int, height: int}|null
     */
    private function picture(Request $request, string $field, PictureMaker $pictures, string $folder, array $sizes): ?array
    {
        $file = $request->file($field);

        if (! $file instanceof UploadedFile) {
            return null;
        }

        try {
            return $pictures->make($folder, (string) $file->get(), $sizes);
        } catch (BadPicture $problem) {
            throw ValidationException::withMessages([$field => $problem->getMessage()]);
        }
    }

    /** Only people who sell, let or buy for others have a page that everyone sees. */
    private function isPublic(): bool
    {
        return in_array($this->current->get()?->role, [Role::Agent, Role::Agency, Role::PropertyManager, Role::BuyersAgent], true);
    }

    private function ownsAgency(): bool
    {
        return $this->current->get()?->role === Role::Agency;
    }
}
