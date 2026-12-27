<?php

declare(strict_types=1);

namespace App\Modules\Social;

use App\Modules\Integrations\Contracts\Credentials;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** Facebook Pages and the Instagram business accounts behind them. Checked with Meta's own pages in December 2026. */
final readonly class Meta implements Door
{
    private const GRAPH = 'https://graph.facebook.com/v26.0';

    /** Only what a post needs. We never ask to read messages, comments or friends. */
    private const MAY = 'pages_show_list,pages_read_engagement,pages_manage_posts,instagram_basic,instagram_content_publish';

    public function __construct(private Credentials $keys) {}

    public function address(string $state): string
    {
        return 'https://www.facebook.com/v26.0/dialog/oauth?'.http_build_query(['client_id' => $this->keys()['app_id'], 'redirect_uri' => url('/social/back/meta'), 'state' => $state, 'scope' => self::MAY, 'response_type' => 'code']);
    }

    public function connect(string $code): array
    {
        $keys = $this->keys();
        $app = ['client_id' => $keys['app_id'], 'client_secret' => $keys['app_secret']];
        $short = $this->read(Http::timeout(15)->get(self::GRAPH.'/oauth/access_token', [...$app, 'redirect_uri' => url('/social/back/meta'), 'code' => $code]))['access_token'] ?? null;
        // The first one lives an hour. A Page that we read with a long one stays connected until somebody takes it away.
        $long = is_string($short) ? ($this->read(Http::timeout(15)->get(self::GRAPH.'/oauth/access_token', [...$app, 'grant_type' => 'fb_exchange_token', 'fb_exchange_token' => $short]))['access_token'] ?? null) : null;
        is_string($long) || throw new Refused('Facebook did not let us in. Please try again.');
        $found = [];

        foreach ($this->read(Http::timeout(15)->withToken($long)->get(self::GRAPH.'/me/accounts', ['fields' => 'id,name,access_token,tasks,instagram_business_account{id,username}', 'limit' => 50, 'appsecret_proof' => $this->proof($long)]))['data'] ?? [] as $page) {
            if (! is_array($page) || ! is_string($page['access_token'] ?? null) || ! in_array('CREATE_CONTENT', $page['tasks'] ?? ['CREATE_CONTENT'], true)) {
                continue;
            }

            $found[] = ['place' => 'facebook', 'id' => (string) $page['id'], 'name' => (string) ($page['name'] ?? 'Page'), 'token' => $page['access_token'], 'seconds' => null];

            if (is_array($gram = $page['instagram_business_account'] ?? null)) {
                $found[] = ['place' => 'instagram', 'id' => (string) $gram['id'], 'name' => '@'.($gram['username'] ?? 'instagram'), 'token' => $page['access_token'], 'seconds' => null];
            }
        }

        return $found === [] ? throw new Refused('We found no Facebook Page that you may post to. A personal profile does not work: Facebook allows only Pages.') : $found;
    }

    public function post(Account $account, SocialPost $post): ?string
    {
        return $account->place === 'instagram' ? $this->gram($account, $post) : $this->page($account, $post);
    }

    private function page(Account $account, SocialPost $post): ?string
    {
        // The link brings its own picture and headline, so the words do not need to repeat it.
        $words = trim((string) preg_replace('/\n*👉? ?\{link\}\n*/u', "\n\n", $post->words));
        $id = $this->read(Http::timeout(30)->withToken($account->token)->asForm()->post(self::GRAPH."/{$account->external_id}/feed", ['message' => $words, 'link' => $post->link, 'appsecret_proof' => $this->proof($account->token)]))['id'] ?? null;

        return is_string($id) ? "https://www.facebook.com/{$id}" : null;
    }

    private function gram(Account $account, SocialPost $post): ?string
    {
        $http = fn () => Http::timeout(30)->withToken($account->token);
        $proof = ['appsecret_proof' => $this->proof($account->token)];
        $box = $this->read($http()->asForm()->post(self::GRAPH."/{$account->external_id}/media", ['image_url' => $post->picture, 'caption' => trim(str_replace('{link}', '', $post->words)), ...$proof]))['id'] ?? throw new Refused('Instagram did not take the picture.');

        // Instagram fetches the picture first.
        for ($try = 0; $try < 12; $try++) {
            $state = $this->read($http()->get(self::GRAPH."/{$box}", ['fields' => 'status_code', ...$proof]))['status_code'] ?? '';

            if ($state === 'FINISHED') {
                break;
            }

            in_array($state, ['ERROR', 'EXPIRED'], true) && throw new Refused('Instagram could not read the picture. Please try again.');
            Sleep::for(5)->seconds();
        }

        $id = $this->read($http()->asForm()->post(self::GRAPH."/{$account->external_id}/media_publish", ['creation_id' => $box, ...$proof]))['id'] ?? null;
        // The post is out by now. When we cannot read its address, it is still a good post.
        $link = is_string($id) ? rescue(fn (): mixed => $http()->get(self::GRAPH."/{$id}", ['fields' => 'permalink', ...$proof])->json('permalink'), report: false) : null;

        return is_string($link) && str_starts_with($link, 'https://www.instagram.com/') ? $link : null;
    }

    /** A stolen key is of no use without the secret of our app. */
    private function proof(string $token): string
    {
        return hash_hmac('sha256', $token, $this->keys()['app_secret']);
    }

    /** @return array{app_id: string, app_secret: string} */
    private function keys(): array
    {
        $keys = $this->keys->for('meta-posts');

        return isset($keys['app_id'], $keys['app_secret']) ? ['app_id' => $keys['app_id'], 'app_secret' => $keys['app_secret']] : throw new Refused('Posting to Facebook is not open now.');
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ConnectionException
     */
    private function read(Response $answer): array
    {
        $body = $answer->json();

        if ($answer->successful() && is_array($body) && ! isset($body['error'])) {
            return $body;
        }

        $code = (int) $answer->json('error.code');

        throw match (true) {
            in_array($code, [102, 190, 467], true) => new Refused('Facebook closed the connection. Please connect again.', true),
            in_array($code, [10, 200, 283], true) => new Refused('Facebook does not let us post there. Connect again, and allow everything it asks.', true),
            in_array($code, [4, 9, 17, 32, 613], true) => new Refused('That was too many posts for today. Please try again tomorrow.'),
            $code === 368 => new Refused('Facebook stopped this account from posting for now. Look at your Page.'),
            default => new Refused('Facebook did not take the post. Please try again later.'),
        };
    }
}
