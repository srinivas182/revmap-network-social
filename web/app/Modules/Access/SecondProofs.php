<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** The authenticator app and the backup codes of a person. */
final class SecondProofs
{
    private const CODES = 10;

    public function hasApp(User $user): bool
    {
        return DB::table('authenticators')->where('user_id', $user->id)->exists();
    }

    public function appSince(User $user): ?CarbonImmutable
    {
        $at = DB::table('authenticators')->where('user_id', $user->id)->value('created_at');

        return is_string($at) ? CarbonImmutable::parse($at) : null;
    }

    /** Saves the app once its first code is right. */
    public function addApp(User $user, string $secret, string $code): bool
    {
        $step = Totp::match($secret, $code);

        if ($step === null) {
            return false;
        }

        DB::table('authenticators')->upsert([['user_id' => $user->id, 'secret' => Crypt::encryptString($secret), 'last_step' => $step, 'created_at' => now(), 'updated_at' => now()]], ['user_id'], ['secret', 'last_step', 'created_at', 'updated_at']);

        return true;
    }

    public function checkApp(User $user, string $code): bool
    {
        $secret = DB::table('authenticators')->where('user_id', $user->id)->value('secret');
        $step = is_string($secret) ? Totp::match(Crypt::decryptString($secret), $code) : null;

        // The same code never works twice, also not when two people send it at the same moment.
        return $step !== null && DB::table('authenticators')->where('user_id', $user->id)->where('last_step', '<', $step)->update(['last_step' => $step, 'updated_at' => now()]) === 1;
    }

    public function dropApp(User $user): void
    {
        DB::table('authenticators')->where('user_id', $user->id)->delete();
    }

    public function codesLeft(User $user): int
    {
        return DB::table('backup_codes')->where('user_id', $user->id)->whereNull('used_at')->count();
    }

    /** @return list<string> shown once; we keep only a hash, and the old ones stop working */
    public function newCodes(User $user): array
    {
        $codes = [];

        while (count($codes) < self::CODES) {
            // No letter that looks like a number.
            $code = implode('', array_map(fn (): string => 'abcdefghjkmnpqrstuvwxyz23456789'[random_int(0, 30)], range(1, 10)));
            $codes[$code] = substr($code, 0, 5).'-'.substr($code, 5);
        }

        DB::transaction(function () use ($user, $codes): void {
            $this->dropCodes($user);
            DB::table('backup_codes')->insert(array_map(fn (string $code): array => ['user_id' => $user->id, 'hash' => $this->hash($user, $code), 'created_at' => now()], array_map(strval(...), array_keys($codes))));
        });

        return array_values($codes);
    }

    public function useCode(User $user, string $code): bool
    {
        return DB::table('backup_codes')->where(['user_id' => $user->id, 'hash' => $this->hash($user, $code)])->whereNull('used_at')->update(['used_at' => now()]) === 1;
    }

    public function dropCodes(User $user): void
    {
        DB::table('backup_codes')->where('user_id', $user->id)->delete();
    }

    /** Fifty bits of chance and the number of the person, so the table alone gives nobody a code. */
    private function hash(User $user, string $code): string
    {
        return hash('sha256', $user->id.'|'.preg_replace('/[^a-z0-9]/', '', strtolower($code)));
    }
}
