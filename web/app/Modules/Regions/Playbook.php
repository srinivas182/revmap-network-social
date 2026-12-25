<?php

declare(strict_types=1);

namespace App\Modules\Regions;

/** What Geelong teaches us, as steps for every next region. A person ticks these; the rest is counted. */
final class Playbook
{
    /** @var array<string, array{0: string, 1: string, 2: bool, 3: string|null}> label, words, must, where */
    public const STEPS = [
        'rules' => ['Rules of the state checked', 'Price range words, offers and renting are switched on for each state by hand, after a lawyer looked.', true, '/admin/modules'],
        'partner' => ['First agency chosen', 'One agency that others look up to goes first. In Geelong that is Real Estate Geelong.', true, null],
        'offer' => ['Founding offer ready', 'A code for the first agencies, with an end date.', false, '/admin/packages'],
        'calls' => ['Every agency here called', 'Look up who sells here, call each one, and note who says yes.', false, null],
        'training' => ['First agencies trained', 'One hour in their office: connect the CRM, add a home, answer a lead.', true, null],
        'trial' => ['Two weeks tried by the first agency', 'Real homes and real leads, with nobody else looking yet.', true, null],
        'answer' => ['Someone answers the phone', 'For the first month, on weekdays and on Saturday.', true, null],
        'news' => ['Local news and groups told', 'The paper, the radio, a school or club that earns from our gifts.', false, null],
    ];
}
