<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

/** The CRMs we know. All of them can send ReaXML, so one reader serves them all. */
enum Crm: string
{
    case Soldly = 'soldly';
    case Eagle = 'eagle';
    case Vault = 'vault';
    case Rex = 'rex';
    case Reapit = 'reapit';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Soldly => 'Soldly', self::Eagle => 'Eagle (MRI)', self::Vault => 'VaultRE (MRI)', self::Rex => 'Rex', self::Reapit => 'Reapit Sales (Agentbox)', self::Other => 'Another CRM',
        };
    }

    /** Each CRM opens by itself, once that company has added Social Real Estate. */
    public function switch(): string
    {
        return "feeds.{$this->value}";
    }

    /** Rex takes a new portal only from the portal, so we ask for the agency. */
    public function weAsk(): bool
    {
        return $this === self::Rex;
    }

    /** We collect from these. The agency gives us one address, and nobody else has to do anything. */
    public function givesAddress(): bool
    {
        return $this === self::Soldly || $this === self::Other;
    }

    /** @return list<string> */
    public function steps(string $code): array
    {
        return match ($this) {
            self::Soldly => ['Sign in to Soldly and open Feeds.', 'Under Add a feed, choose the format REAXML and Every 15 minutes.', 'For How it gets there, choose They collect it from a private address. Then save.', 'Copy the private address that Soldly shows, and add it below.'],
            self::Eagle => ['Sign in to Eagle and open Portal Pushing.', 'Find Social Real Estate and choose Enabled By Default. New homes and later changes then come by themselves.', "If Eagle asks for an agency code, type {$code}.", 'Do not use Push Now alone. Eagle does not send later changes after it.'],
            self::Vault => ['Copy the message below and send it to VaultRE support.', 'VaultRE adds Social Real Estate to your account.', 'When they reply, publish one listing to Social Real Estate.'],
            self::Rex => ['We ask Rex to add Social Real Estate to your account. Rex takes this request only from us.', 'This page tells you when Rex is ready.', 'Then publish one listing to Social Real Estate.'],
            self::Reapit => ['In Reapit Sales, open My Office, then Edit Details, then Portal Exports.', 'Press Add Portal Feed and choose Social Real Estate.', "Type {$code} as the agency code and send the form.", 'When Reapit confirms, publish one listing to Social Real Estate.'],
            self::Other => ['Does your CRM give you a ReaXML address? Add it here, and you are done.', 'If not, ask its support team to send your listings to Social Real Estate as ReaXML.', "Give them your agency code, {$code}, and your private link."],
        };
    }

    /** Words the agency can send to its CRM. */
    public function message(string $code, string $agency): ?string
    {
        return $this === self::Vault || $this === self::Other
            ? "Hello,\n\nPlease add Social Real Estate (socialrealestate.ai) as an upload destination for our agency, {$agency}.\n\nFormat: ReaXML\nAgency ID for Social Real Estate: {$code}\n\nPlease send all current sale and rental listings, and every later change.\n\nThank you"
            : null;
    }
}
