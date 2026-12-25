<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use Illuminate\Console\Command;

final class TryScanner extends Command
{
    protected $signature = 'shield:try-files';

    protected $description = 'Send a clean text and a harmless sample to the virus check';

    public function handle(Scanner $scanner): int
    {
        try {
            $clean = $scanner->check($this->file('Hello from Social Real Estate.'));
            $found = $scanner->check($this->file(Scanner::sample()));
        } catch (NoAnswer $problem) {
            $this->error($problem->getMessage());

            return self::FAILURE;
        }

        $clean === null ? $this->info('A clean text passes.') : $this->error("A clean text was refused: {$clean}");
        $found === null ? $this->error('The sample was not found.') : $this->info("The sample was found: {$found}");

        return $clean === null && $found !== null ? self::SUCCESS : self::FAILURE;
    }

    /** @return resource */
    private function file(string $words)
    {
        $file = fopen('php://memory', 'r+b') ?: throw new NoAnswer('No memory for a sample.');
        fwrite($file, $words);
        rewind($file);

        return $file;
    }
}
