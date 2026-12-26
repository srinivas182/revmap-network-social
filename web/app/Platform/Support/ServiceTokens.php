<?php

declare(strict_types=1);

namespace App\Platform\Support;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Short-lived passes for the two video services. Both ask for one with a machine account, so nobody has to sign in. */
final class ServiceTokens
{
    private const GOOGLE = 'https://oauth2.googleapis.com/token';

    public const MEET = 'https://www.googleapis.com/auth/meetings.space.created';

    /** @param array<string, string> $keys account_id, client_id and client_secret of a Server-to-Server app */
    public static function zoom(array $keys): Response
    {
        return Http::timeout(10)->connectTimeout(5)->withoutRedirecting()->acceptJson()->withBasicAuth($keys['client_id'], $keys['client_secret'])->asForm()
            ->post('https://zoom.us/oauth/token', ['grant_type' => 'account_credentials', 'account_id' => $keys['account_id']]);
    }

    /**
     * Signs in as one person of the Google Workspace, whose name stands behind each room.
     *
     * @param  array<string, string>  $keys  key_file and person
     * @return Response|null null when the key file is not one
     */
    public static function google(array $keys): ?Response
    {
        $file = json_decode($keys['key_file'], true);
        $private = is_array($file) && is_string($file['private_key'] ?? null) && is_string($file['client_email'] ?? null) ? openssl_pkey_get_private($file['private_key']) : false;

        if ($private === false) {
            return null;
        }

        $part = fn (string $text): string => rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
        $body = $part((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$part((string) json_encode(['iss' => $file['client_email'], 'sub' => $keys['person'], 'scope' => self::MEET, 'aud' => self::GOOGLE, 'iat' => now()->timestamp, 'exp' => now()->addHour()->timestamp], JSON_UNESCAPED_SLASHES));

        if (! openssl_sign($body, $sign, $private, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        return Http::timeout(10)->connectTimeout(5)->withoutRedirecting()->acceptJson()->asForm()->post(self::GOOGLE, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $body.'.'.$part($sign)]);
    }
}
