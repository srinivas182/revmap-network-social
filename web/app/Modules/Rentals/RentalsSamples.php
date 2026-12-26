<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Settings\Settings;
use App\Platform\Support\SafeFiles;
use Illuminate\Http\UploadedFile;

/** Three people who apply for one rental, for the property manager to choose from. */
final class RentalsSamples implements ProvidesSamples
{
    public function __construct(private readonly Desk $desk, private readonly SafeFiles $files, private readonly Settings $settings) {}

    public function order(): int
    {
        return 85;
    }

    public function samples(Cast $cast): void
    {
        $this->settings->set('rentals.advice', Cast::APPROVED, 'Test server');
        $this->settings->set('rentals.states', 'VIC, NSW, QLD', 'Test server');
        $home = $cast->home('manager', rental: true);

        foreach (['buyer' => ['Sample Bakery', 1250, null], 'renter' => ['Test Hospital', 1480, null], 'buyer2' => [null, null, 'I study full time. My savings cover one year of rent.']] as $key => [$work, $income, $other]) {
            $user = $cast->person($key);
            Renter::query()->create(['user_id' => $user->id, 'used_at' => now(), 'form' => [
                'name' => $user->name, 'born' => '1994-06-12', 'phone' => '0400 555 222', 'address' => '3 Example Road, Geelong VIC 3220', 'work' => ['employer' => $work, 'address' => null, 'income' => $income], 'other' => $other,
                'homes' => [['address' => '3 Example Road, Geelong VIC 3220', 'from' => '2024-02', 'to' => null, 'name' => 'Sample Rentals', 'email' => 'rentals'.Cast::DOMAIN, 'phone' => '03 5550 0001']], 'people' => [['name' => 'Kim Doyle', 'email' => 'kim'.Cast::DOMAIN, 'phone' => null]],
            ]]);

            foreach ([['identity', 'Driver licence'], ['income', $work === null ? 'Proof of savings' : 'Payslip']] as [$kind, $label]) {
                Paper::query()->create(['user_id' => $user->id, 'kind' => $kind, 'label' => $label, 'file' => $this->files->store('renters', [$this->paper($label)])[0]]);
            }

            $one = $this->desk->send($user, $home['id'], ['move_on' => today()->addDays(20)->toDateString(), 'months' => 12, 'people' => 2, 'may_keep' => true, 'code' => null]);
            $key === 'buyer' && $this->desk->move($one, 'reading', null, $cast->person('manager'));
        }
    }

    private function paper(string $label): UploadedFile
    {
        $page = imagecreatetruecolor(600, 400);
        imagefill($page, 0, 0, (int) imagecolorallocate($page, 240, 244, 248));
        imagestring($page, 5, 200, 190, "SAMPLE: {$label}", (int) imagecolorallocate($page, 60, 70, 80));
        $path = (string) tempnam(sys_get_temp_dir(), 'sample');
        imagejpeg($page, $path);

        return new UploadedFile($path, 'sample.jpg', 'image/jpeg', test: true);
    }
}
