<?php

declare(strict_types=1);

namespace App\Platform\Net;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Downloads a file from an address someone gave us, and refuses addresses inside our own network. */
final class OutsideFile
{
    public function fetch(string $url, int $mostBytes): string
    {
        // Each step of a redirect is checked again, so none can lead inside.
        for ($step = 0; $step < 4; $step++) {
            [$host, $ip, $port] = $this->check($url);
            $response = $this->ask($url, self::options($host, $port, $ip, $mostBytes));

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

    /** @param array<string, mixed> $options */
    private function ask(string $url, array $options): Response
    {
        try {
            return Http::timeout(30)->connectTimeout(8)->withoutRedirecting()->withOptions($options)->get($url);
        } catch (Throwable $problem) {
            // The client wraps our own "too big" in a problem of its own.
            for ($inner = $problem; $inner !== null; $inner = $inner->getPrevious()) {
                if ($inner instanceof RefusedFile) {
                    throw $inner;
                }
            }

            throw $problem;
        }
    }

    /**
     * The address stays the one we checked, and a file that is too big stops on the way. OutsideFileTest tries these with
     * the real client: a fake answer in a test does not notice when the client refuses an option.
     *
     * @return array<string, mixed>
     */
    public static function options(string $host, int $port, string $ip, int $mostBytes): array
    {
        return [
            'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]],
            'progress' => function (int|float $all, int|float $got) use ($mostBytes): void {
                if (max($all, $got) > $mostBytes) {
                    throw new RefusedFile('The file is over '.intdiv($mostBytes, 1024 * 1024).' MB.');
                }
            },
        ];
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

        return [$host, PublicAddress::of($host), $port];
    }
}
