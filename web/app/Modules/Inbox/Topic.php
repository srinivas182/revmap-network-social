<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

/** What someone wants help with. */
enum Topic: string
{
    case Start = 'start';
    case Buy = 'buy';
    case Agents = 'agents';
    case Money = 'money';
    case Safety = 'safety';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Start => 'My account', self::Buy => 'Finding a home', self::Agents => 'For agents and agencies', self::Money => 'Money and adverts', self::Safety => 'Safety', self::Other => 'Something else',
        };
    }

    /** Someone who may lose money or feels unsafe does not wait a day. */
    public function isUrgent(): bool
    {
        return $this === self::Safety;
    }
}
