<?php

declare(strict_types=1);

namespace App\Modules\Papers;

use App\Models\User;
use App\Modules\Search\Contracts\SharedFolders;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** One home with a document of each way to share it. */
final readonly class PapersSamples implements AddsSamples, ProvidesSamples
{
    private const PAPERS = [['price', 'Sample price statement.pdf', true, true], ['contract', 'Sample contract of sale.pdf', false, true], ['building', 'Sample building report.pdf', false, true], ['other', 'Sample note for the team.pdf', false, false]];

    public function __construct(private SharedFolders $homes) {}

    public function order(): int
    {
        return 91;
    }

    public function samples(Cast $cast): void
    {
        $this->add();
    }

    public function add(): void
    {
        $by = User::query()->where('email', 'agent'.Cast::DOMAIN)->first();

        if ($by === null || DB::table('home_papers')->exists()) {
            return;
        }

        foreach ($this->homes->forSale(3) as $home) {
            foreach (self::PAPERS as [$kind, $name, $isPublic, $isSent]) {
                $bytes = self::pdf($name);
                $path = 'papers/'.Str::random(40);
                Storage::disk('local')->put($path, Crypt::encryptString($bytes));
                Paper::query()->create(['listing_id' => $home, 'user_id' => $by->id, 'kind' => $kind, 'name' => $name, 'path' => $path, 'mime' => 'application/pdf', 'size' => strlen($bytes), 'is_public' => $isPublic, 'is_sent' => $isSent]);
            }
        }
    }

    /** A real PDF of one page, small enough to write by hand. */
    public static function pdf(string $words): string
    {
        $line = 'BT /F1 22 Tf 60 740 Td ('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $words).') Tj ET';
        $parts = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>', '<< /Length '.strlen($line)." >>\nstream\n{$line}\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $pdf = "%PDF-1.4\n";
        $at = [];

        foreach ($parts as $number => $part) {
            $at[] = strlen($pdf);
            $pdf .= ($number + 1)." 0 obj\n{$part}\nendobj\n";
        }

        $table = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n".implode('', array_map(fn (int $one): string => sprintf("%010d 00000 n \n", $one), $at));

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$table}\n%%EOF\n";
    }
}
