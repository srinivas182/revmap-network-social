<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Platform\Answers\Asker;
use App\Platform\Roles\CurrentRole;
use App\Platform\Skills\NotClear;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AskController
{
    private const MINE = 'assistant.mine';

    public function ask(Request $request, #[CurrentUser] ?User $user, CurrentRole $current, Ask $ask): JsonResponse
    {
        $input = $request->validate(['question' => ['required', 'string', 'min:2', 'max:500'], 'home' => ['nullable', 'integer', 'min:1'], 'stay' => ['nullable', 'integer', 'min:1'], 'before' => ['nullable', 'string', 'max:500'], 'search' => ['nullable', 'array', 'max:20'], 'page' => ['nullable', 'integer', 'min:1'], 'chat' => ['nullable', 'string', 'regex:/^[A-Za-z0-9-]{8,40}$/'], 'talk' => ['nullable', 'array', 'max:6'], 'talk.*.q' => ['required', 'string', 'max:500'], 'talk.*.a' => ['required', 'string', 'max:1500'], 'office' => ['nullable', 'boolean'], 'at' => ['nullable', 'string', 'max:200']], ['question.required' => 'Type your question.', 'question.min' => 'Type your question.']);
        $home = isset($input['home']) ? (int) $input['home'] : null;
        $talk = array_values(array_map(fn (array $one): array => ['q' => (string) $one['q'], 'a' => (string) $one['a']], $input['talk'] ?? []));
        $where = Where::find($request, $user, $home, isset($input['page']) ? (int) $input['page'] : null);
        $answer = $ask->answer($input['question'], new Asker($user, $user === null ? null : $current->get(), $home, (string) ($input['before'] ?? ''), $input['search'] ?? [], $where->page, (string) ($input['at'] ?? ''), isset($input['stay']) ? (int) $input['stay'] : null), $where, $input['chat'] ?? null, $talk, (bool) ($input['office'] ?? false));
        $request->session()->put(self::MINE, array_slice([...(array) $request->session()->get(self::MINE, []), $answer['id']], -30));

        return response()->json($answer);
    }

    /** They saw what will happen and pressed the button. */
    public function do(Request $request, #[CurrentUser] User $user, CurrentRole $current, Hands $hands): JsonResponse
    {
        $token = (string) $request->validate(['token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{40}$/']])['token'];

        try {
            $done = $hands->do($token, new Asker($user, $current->get()));
        } catch (NotClear $problem) {
            throw ValidationException::withMessages(['token' => $problem->getMessage()]);
        }

        return response()->json(['text' => $done->text, 'label' => $done->label, 'href' => $done->href]);
    }

    /** Did it help, or did they go on to a person? Only for an answer that this visitor got. */
    public function vote(Request $request, int $id): JsonResponse
    {
        abort_unless(in_array($id, (array) $request->session()->get(self::MINE, []), true), 404);
        $input = $request->validate(['helped' => ['nullable', 'boolean', 'required_without_all:handed,visit'], 'handed' => ['sometimes', 'accepted'], 'visit' => ['sometimes', 'accepted']]);
        DB::table('ai_answers')->where('id', $id)->update(isset($input['visit']) ? ['visit' => true] : (isset($input['handed']) ? ['handed' => true] : ['helped' => (bool) $input['helped']]));

        return response()->json(['ok' => true]);
    }

    /** The only fair test of a tool for agents: they say it saves time. */
    public function savedTime(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $input = $request->validate(['tool' => ['required', Rule::in(['calls', 'post', 'home'])], 'good' => ['required', 'boolean']]);
        DB::table('ai_votes')->upsert([['user_id' => $user->id, 'tool' => $input['tool'], 'day' => now('Australia/Melbourne')->toDateString(), 'good' => (bool) $input['good']]], ['user_id', 'tool', 'day'], ['good']);

        return response()->json(['ok' => true]);
    }
}
