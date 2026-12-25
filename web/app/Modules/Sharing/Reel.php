<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Modules\Sharing\Contracts\Post;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/** Makes a short film from photos, moving words, a tune of our own and the link. One film at a time, and politely slow. */
final readonly class Reel
{
    public const WIDTH = 1080;

    public const HEIGHT = 1920;

    /** How much of it is the photo. */
    private const PART = 1230;

    private const STEP = 3.0;

    private const FADE = 0.5;

    private const FRAMES = 25;

    public function __construct(private Picture $picture) {}

    /** @return string the film */
    public function make(Post $post, string $link): string
    {
        $folder = storage_path('app/private/reels/'.Str::random(20));
        File::ensureDirectoryExists($folder);

        try {
            return $this->film($post, $link, $folder);
        } finally {
            File::deleteDirectory($folder);
        }
    }

    private function film(Post $post, string $link, string $folder): string
    {
        $says = array_slice(array_values(array_filter([$post->title, ...$post->lines])), 0, 4);
        $count = max(2, min(4, max(count($post->photos), count($says))));
        $inputs = [];
        $graph = [];

        for ($at = 0; $at < $count; $at++) {
            file_put_contents("{$folder}/{$at}.jpg", $this->picture->still($post->photos[$at % count($post->photos)], (int) (self::WIDTH * 1.5), (int) (self::PART * 1.5)));
            array_push($inputs, '-i', "{$folder}/{$at}.jpg");
            $long = (int) ((self::STEP + self::FADE) * self::FRAMES);
            // Slowly closer, then slowly away. Nothing in the photo changes.
            $zoom = $at % 2 === 0 ? "1+0.10*on/{$long}" : "1.10-0.10*on/{$long}";
            $graph[] = "[{$at}:v]zoompan=z='{$zoom}':x='(iw-iw/zoom)/2':y='(ih-ih/zoom)/2':d={$long}:s=".self::WIDTH.'x'.self::PART.':fps='.self::FRAMES.',pad='.self::WIDTH.':'.self::HEIGHT.":0:0:white,setsar=1,format=yuv420p[p{$at}]";
        }

        $input = $count;
        $end = $count * self::STEP;
        file_put_contents("{$folder}/end.jpg", $this->picture->last($post, $link, self::WIDTH, self::HEIGHT));
        file_put_contents("{$folder}/front.png", $this->picture->front($post, self::WIDTH, self::HEIGHT, self::PART));
        array_push($inputs, '-loop', '1', '-framerate', (string) self::FRAMES, '-t', (string) (self::STEP + self::FADE), '-i', "{$folder}/end.jpg", '-loop', '1', '-framerate', (string) self::FRAMES, '-t', (string) $end, '-i', "{$folder}/front.png");
        $now = 'p0';

        for ($at = 1; $at < $count; $at++) {
            $graph[] = "[{$now}][p{$at}]xfade=transition=fade:duration=".self::FADE.':offset='.($at * self::STEP)."[x{$at}]";
            $now = "x{$at}";
        }

        $graph[] = "[{$now}][".($input + 1).':v]overlay=0:0:eof_action=pass[f]';
        $now = 'f';

        foreach ($says as $at => $words) {
            file_put_contents("{$folder}/w{$at}.png", $this->picture->words($words, self::WIDTH, 330));
            array_push($inputs, '-loop', '1', '-framerate', (string) self::FRAMES, '-t', (string) $end, '-i', "{$folder}/w{$at}.png");
            // With fewer words than photos, the last words stay.
            [$from, $to] = [$at * self::STEP, $at === count($says) - 1 ? $end : ($at + 1) * self::STEP];
            $number = $input + 2 + $at;
            $graph[] = "[{$number}:v]format=rgba,fade=t=in:st={$from}:d=0.4:alpha=1,fade=t=out:st=".($to - 0.3).":d=0.3:alpha=1[t{$at}]";
            $graph[] = "[{$now}][t{$at}]overlay=x=0:y='".(self::PART + 25)."+40*max(0,1-(t-{$from})/0.4)':enable='between(t,{$from},{$to})':eof_action=pass[o{$at}]";
            $now = "o{$at}";
        }

        $graph[] = "[{$input}:v]setsar=1,format=yuv420p[e]";
        $graph[] = "[{$now}]trim=duration=".($end + self::FADE).',setpts=PTS-STARTPTS,format=yuv420p[m]';
        $graph[] = '[m][e]xfade=transition=fade:duration='.self::FADE.":offset={$end}[v]";
        $whole = $end + self::STEP;
        $music = $input + 2 + count($says);
        $graph[] = "[{$music}:a]atrim=duration={$whole},afade=t=out:st=".($whole - 1.5).':d=1.5[a]';
        $tune = resource_path('sound/'.(in_array($post->tune, ['bright', 'warm', 'proud'], true) ? $post->tune : 'warm').'.m4a');
        $run = Process::timeout(80)->run(['nice', '-n', '15', 'ffmpeg', '-y', '-loglevel', 'error', '-nostdin', ...$inputs, '-i', $tune, '-filter_complex', implode(';', $graph), '-map', '[v]', '-map', '[a]', '-t', (string) $whole, '-r', (string) self::FRAMES, '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-profile:v', 'high', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '128k', '-ac', '2', '-ar', '44100', '-movflags', '+faststart', '-map_metadata', '-1', "{$folder}/film.mp4"]);

        if (! $run->successful()) {
            throw new RuntimeException('The film was not made: '.mb_substr($run->errorOutput(), -400));
        }

        return (string) file_get_contents("{$folder}/film.mp4");
    }
}
