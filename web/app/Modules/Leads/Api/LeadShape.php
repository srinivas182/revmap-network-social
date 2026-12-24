<?php

declare(strict_types=1);

namespace App\Modules\Leads\Api;

use App\Platform\Api\Shape;

final class LeadShape implements Shape
{
    public function of(array $page): array
    {
        $lead = $page['lead'];

        return [
            'lead' => [...LeadsShape::card($lead), 'email' => $lead['email'], 'message' => $lead['message'], 'wants' => $lead['wants'], 'reasons' => $lead['reasons'], 'agreed' => $lead['agreed'], 'remindOf' => $lead['remindOf'], 'cleared' => $lead['cleared'], 'home' => $lead['link'] === null ? null : (int) basename((string) $lead['link'])],
            'stages' => $page['stages'], 'canEmail' => $page['canEmail'], 'talk' => $page['talk'], 'events' => $page['events'],
        ];
    }
}
