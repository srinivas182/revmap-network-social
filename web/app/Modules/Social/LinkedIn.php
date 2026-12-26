<?php

declare(strict_types=1);

namespace App\Modules\Social;

use App\Modules\Integrations\Contracts\Credentials;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** The own profile of a member. A company page needs a partner contract with LinkedIn, so it is not here. */
final readonly class LinkedIn implements Door
{
    /** LinkedIn closes each version after a year. Integrations tells HQ when this one is refused. */
    public const VERSION = '202611';

    public function __construct(private Credentials $keys) {}

    public function address(string $state): string
    {
        return 'https://www.linkedin.com/oauth/v2/authorization?'.http_build_query(['response_type' => 'code', 'client_id' => $this->keys()['client_id'], 'redirect_uri' => url('/social/back/linkedin'), 'state' => $state, 'scope' => 'openid profile w_member_social'], '', '&', PHP_QUERY_RFC3986);
    }

    public function connect(string $code): array
    {
        $keys = $this->keys();
        $answer = Http::timeout(15)->asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', ['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $keys['client_id'], 'client_secret' => $keys['client_secret'], 'redirect_uri' => url('/social/back/linkedin')]);
        $token = $answer->json('access_token');
        is_string($token) || throw new Refused('LinkedIn did not let us in. Please try again.');
        $person = Http::timeout(15)->withToken($token)->get('https://api.linkedin.com/v2/userinfo');
        is_string($person->json('sub')) || throw new Refused('LinkedIn did not tell us who you are. Please try again.');

        return [['place' => 'linkedin', 'id' => (string) $person->json('sub'), 'name' => Str::limit((string) ($person->json('name') ?? 'LinkedIn'), 110), 'token' => $token, 'seconds' => (int) ($answer->json('expires_in') ?? 5_184_000)]];
    }

    public function post(Account $account, SocialPost $post): ?string
    {
        $author = "urn:li:person:{$account->external_id}";
        $thumb = $this->picture($account, $author, $post->picture);
        $answer = $this->http($account)->post('https://api.linkedin.com/rest/posts', [
            'author' => $author, 'commentary' => self::plain(trim(str_replace('{link}', $post->link, $post->words))), 'visibility' => 'PUBLIC', 'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
            // LinkedIn does not look at the link by itself any more. Title and picture must come with it.
            'content' => ['article' => array_filter(['source' => $post->link, 'title' => Str::limit($post->title, 180), 'description' => 'On Social Real Estate', 'thumbnail' => $thumb])],
            'lifecycleState' => 'PUBLISHED', 'isReshareDisabledByAuthor' => false,
        ]);
        $this->check($answer);
        $id = $answer->header('x-restli-id');

        return preg_match('/^urn:li:(share|ugcPost):\d+$/', $id) === 1 ? "https://www.linkedin.com/feed/update/{$id}" : null;
    }

    /** @return string|null without a picture the post is still fine */
    private function picture(Account $account, string $author, string $address): ?string
    {
        return rescue(function () use ($account, $author, $address): ?string {
            $bytes = Http::timeout(20)->get($address);
            $place = $this->http($account)->post('https://api.linkedin.com/rest/images?action=initializeUpload', ['initializeUploadRequest' => ['owner' => $author]]);
            $to = $place->json('value.uploadUrl');

            if (! $bytes->successful() || ! is_string($to) || preg_match('#^https://([a-z0-9-]+\.)*linkedin\.com/#', $to) !== 1) {
                return null;
            }

            return Http::timeout(30)->withToken($account->token)->withBody($bytes->body(), 'image/jpeg')->put($to)->successful() && is_string($place->json('value.image')) ? $place->json('value.image') : null;
        }, null, false);
    }

    /** Some signs mean something in a LinkedIn post, so a stroke goes before them. A hashtag stays a hashtag. */
    public static function plain(string $words): string
    {
        return (string) preg_replace('/([\\\\|{}@\[\]()<>*_~])/', '\\\\$1', $words);
    }

    private function http(Account $account): PendingRequest
    {
        return Http::timeout(30)->withToken($account->token)->withHeaders(['LinkedIn-Version' => self::VERSION, 'X-Restli-Protocol-Version' => '2.0.0']);
    }

    private function check(Response $answer): void
    {
        $answer->successful() || throw match ($answer->status()) {
            401 => new Refused('LinkedIn closed the connection. It lasts 60 days. Please connect again.', true), 403 => new Refused('LinkedIn does not let us post there. Connect again, and allow everything it asks.', true),
            422 => new Refused('LinkedIn has this post already. Change a few words and try again.'), 429 => new Refused('That was too many posts for today. Please try again tomorrow.'), default => new Refused('LinkedIn did not take the post. Please try again later.'),
        };
    }

    /** @return array{client_id: string, client_secret: string} */
    private function keys(): array
    {
        $keys = $this->keys->for('linkedin-posts');

        return isset($keys['client_id'], $keys['client_secret']) ? ['client_id' => $keys['client_id'], 'client_secret' => $keys['client_secret']] : throw new Refused('Posting to LinkedIn is not open now.');
    }
}
