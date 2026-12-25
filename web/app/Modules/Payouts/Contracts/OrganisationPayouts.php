<?php

declare(strict_types=1);

namespace App\Modules\Payouts\Contracts;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Moves the money of an organisation. It can only go to a bank account in the name of that organisation. */
interface OrganisationPayouts
{
    /** @return array{details: array{status: string, reason: string|null, name: string, bankEnd: string, from: string|null}|null, least: int, most: int, days: int, payments: list<array{id: int, number: string, label: string, status: string, net: int, held: int, at: string, reason: string|null, papers: list<array{id: int, number: string, label: string}>}>} */
    public function view(User $account): array;

    /** @return array{gross: int, gst: int, held: int, net: int, why: string}|null null before the details are there */
    public function sum(User $account, int $cents): ?array;

    /** Throws when it cannot be paid. @return string what the bank gets, in words */
    public function check(User $account, int $cents): string;

    public function ask(User $account, int $cents): void;

    /**
     * Checks the form for the bank account, and gives what was typed. Nothing is saved.
     *
     * @param  array{name: string, abn: string}  $organisation
     * @return array<string, mixed>
     */
    public function read(Request $request, array $organisation): array;

    /** The words that the person signs. */
    public function words(string $abn): string;

    /** @param array<string, mixed> $input  from read() */
    public function save(User $account, array $input): void;

    public function paper(User $account, int $id): Response;
}
