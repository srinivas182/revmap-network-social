<?php

declare(strict_types=1);

namespace App\Platform\Net;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Downloads a file from an address someone gave us, and refuses addresses inside our own network. */
final class OutsideFile
{
    public function fetch(string $url, int $mostBytes): string
    {
        // Each step of a redirect is checked again, so none can lead inside.
        for ($step = 0; $step < 4; $step++) {
            [$host, $ip, $port] = $this->check($url);
            $response = Http::timeout(30)->connectTimeout(8)->withoutRedirecting()->withOptions([
                'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"], CURLOPT_MAXFILESIZE => $mostBytes],
            ])->get($url);

            if ($response->redirect()) {
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($response->header('Location')));

                continue;
            }

            if (in_array($response->status(), [401, 403, 404, 410], true)) {
                throw new RefusedFile("The address answered {$response->status()}.");
            }

            $body = $response->throw()->body();

            return strlen($body) <= $mostBytes ? $body : throw new RefusedFile('The file is over '.intdiv($mostBytes, 1024 * 1024).' MB.');
        }

        throw new RefusedFile('The address moves too many times.');
    }

    /** @return array{string, string, int} */
    private function check(string $url): array
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        $scheme = $parts['scheme'] ?? '';
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || ! in_array($port, [80, 443], true)) {
            throw new RefusedFile('This address is not allowed.');
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP) !== false ? $host : gethostbyname($host);

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw new RuntimeException('The address could not be found.');
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            throw new RefusedFile('This address is not allowed.');
        }

        return [$host, $ip, $port];
    }
}
