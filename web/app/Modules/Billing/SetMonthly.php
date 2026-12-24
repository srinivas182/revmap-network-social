<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use App\Platform\Work\SensitiveChange;

/** Lets an agency publish now and pay once a month. SRE can lose this money, so a second person looks. */
final class SetMonthly implements SensitiveChange
{
    public function __construct(private readonly AgencyDirectory $directory, private readonly Audit $audit) {}

    public function apply(array $data, User $asker): string
    {
        $agency = (int) $data['agency'];
        $name = $this->directory->approved()[$agency] ?? abort(409, 'This agency is not approved any more.');
        $limit = $data['limit'] === null ? null : (int) $data['limit'];
        $owner = User::query()->whereKey($this->directory->owner($agency))->firstOrFail();
        $payer = Payer::query()->createOrFirst(['agency_id' => $agency], ['name' => $name, 'email' => $owner->email]);
        $before = $payer->monthly_limit;
        // The first monthly bill is made next month.
        $payer->update(['monthly_limit' => $limit, 'monthly_on' => $limit === null ? null : ($payer->monthly_on ?? Product::today())]);
        $this->audit->record('billing.monthly', "agency:{$agency}", ['limit' => $before], ['limit' => $limit]);

        return $limit === null ? "{$payer->name} pays for each home at once again." : "{$payer->name} gets one bill a month, up to ".Bill::money($limit).'.';
    }
}
