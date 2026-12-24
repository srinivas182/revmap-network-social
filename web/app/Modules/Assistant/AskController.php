<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Platform\Answers\Asker;
use App\Platform\Roles\CurrentRole;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AskController
{
    private const MINE = 'assistant.mine';

    public function ask(Request $request, #[CurrentUser] ?User $user, CurrentRole $current, Ask $ask): JsonResponse
    {
        $input = $request->validate(['question' => ['required', 'string', 'min:2', 'max:500'], 'home' => ['nullable', 'integer', 'min:1'], 'before' => ['nullable', 'string', 'max:500'], 'search' => ['nullable', 'array', 'max:20']], ['question.required' => 'Type your question.', 'question.min' => 'Type your question.']);
        $answer = $ask->answer($input['question'], new Asker($user, $user === null ? null : $current->get(), isset($input['home']) ? (int) $input['home'] : null, (string) ($input['before'] ?? ''), $input['search'] ?? []));
        $request->session()->put(self::MINE, array_slice([...(array) $request->session()->get(self::MINE, []), $answer['id']], -30));

        return response()->json($answer);
    }

    /** Did it help, or did they go on to a person? Only for an answer that this visitor got. */
    public function vote(Request $request, int $id): JsonResponse
    {
        abort_unless(in_array($id, (array) $request->session()->get(self::MINE, []), true), 404);
        $input = $request->validate(['helped' => ['nullable', 'boolean', 'required_without:handed'], 'handed' => ['sometimes', 'accepted']]);
        DB::table('ai_answers')->where('id', $id)->update(isset($input['handed']) ? ['handed' => true] : ['helped' => (bool) $input['helped']]);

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
