<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Files\Contracts\PictureMaker;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Samples\StockPhoto;

/** Two agencies, one person for each role, and two people who wait for a yes from SRE. */
final class PeopleSamples implements AddsSamples, ProvidesSamples
{
    /** The number that the ABN register itself uses as its example. */
    private const ABN = '51824753556';

    private const FIELDS = ['agent' => ['residential', 'rural'], 'agent2' => ['residential', 'commercial'], 'agency' => ['residential'], 'agency2' => ['residential', 'rural'], 'manager' => ['residential', 'commercial'], 'buyersagent' => ['residential', 'commercial']];

    /** Stock photos of models, not of the made-up people themselves. */
    private const FACES = ['agent' => '1556157382-97eda2d62296', 'agent2' => '1573497019940-1c28c88b4f3e', 'agency' => '1594744803329-e58b31de8bf5', 'agency2' => '1560250097-0b93528c311a', 'manager' => '1580489944761-15a19d654956', 'buyersagent' => '1573496359142-b8d87734a5a2'];

    public function __construct(private readonly People $people, private readonly PictureMaker $pictures) {}

    public function order(): int
    {
        return 10;
    }

    public function samples(Cast $cast): void
    {
        foreach (['buyer' => ['Mia Chen', Role::Buyer], 'buyer2' => ['Tom Reed', Role::Buyer], 'seller' => ['Grace Nolan', Role::Seller], 'socialiser' => ['Jack Doyle', Role::Socialiser], 'renter' => ['Kai Rhodes', Role::Buyer], 'helper' => ['Nina Cross', Role::Buyer]] as $key => [$name, $role]) {
            $this->people->join($cast->add($key, $name), $role);
        }

        foreach (['community' => ['Leo Marsh', Role::Community, 'Sample Surf Club'], 'buyersagent' => ['Zoe Page', Role::BuyersAgent, null], 'advertiser' => ['Sam Taylor', Role::Advertiser, 'Sample Bay Movers']] as $key => [$name, $role, $business]) {
            $this->approve($this->join($cast, $key, $name, $role), $business);
            $role->needsLicence() && $this->page($key, $cast->person($key), 'I search, check and negotiate for buyers');
        }

        foreach (['agency' => ['Olivia Hart', 'Sample Coast Realty', '#1d3b53', '1 Sample Street, Geelong VIC 3220'], 'agency2' => ['Hugo Bell', 'Sample River Homes', '#7a3b2e', '8 Example Road, Lara VIC 3212']] as $key => [$name, $business, $colour, $address]) {
            $owner = $cast->add($key, $name);
            $agency = Agency::query()->create(['name' => $business, 'owner_id' => $owner->id, 'abn' => self::ABN]);
            $cast->agencies[$key] = $agency->id;
            AgencyProfile::query()->create(['agency_id' => $agency->id, 'about' => 'A made-up agency for testing. We look after homes around Geelong and the coast.', 'phone' => '03 5550 0100', 'website' => 'https://agency.sample.test', 'address' => $address, 'colour' => $colour]);
            $this->work($cast, $key, $name, Role::Agency, $agency, $business);
        }

        $coast = Agency::query()->findOrFail($cast->agencies['agency']);
        $this->work($cast, 'agent', 'Noah Reid', Role::Agent, $coast);
        $this->work($cast, 'agent2', 'Priya Shah', Role::Agent, $coast);
        $this->work($cast, 'manager', 'Ruby Lane', Role::PropertyManager, $coast);
        $this->work($cast, 'staff', 'Ella Snow', Role::Staff, $coast);

        // Work for HQ: they sent their details and wait.
        foreach (['newagent' => ['Finn Hale', Role::Agent, null], 'newshop' => ['Ivy Blake', Role::Advertiser, 'Sample Gardens']] as $key => [$name, $role, $business]) {
            $member = $this->join($cast, $key, $name, $role);
            $member->update(['status' => 'waiting']);
            $this->check($member, 'waiting', $business);
        }
    }

    /** What each of them works with came later than the people themselves. */
    public function add(): void
    {
        foreach (self::FIELDS as $key => $fields) {
            AgentProfile::query()->whereNull('works_in')->whereIn('user_id', User::query()->select('id')->where('email', $key.Cast::DOMAIN))->update(['works_in' => json_encode($fields)]);
        }
    }

    private function join(Cast $cast, string $key, string $name, Role $role): Membership
    {
        $user = $cast->add($key, $name);
        $this->people->join($user, $role);

        return Membership::query()->where(['user_id' => $user->id, 'role' => $role->value])->sole();
    }

    private function work(Cast $cast, string $key, string $name, Role $role, Agency $agency, ?string $business = null): void
    {
        $user = $role === Role::Agency ? $cast->person($key) : $cast->add($key, $name);
        $this->people->add($user, Role::Buyer);
        $member = $this->people->add($user, $role, $agency, 'active', match ($role) {
            Role::Agency => null,
            Role::Staff => array_column(Permission::cases(), 'value'),
            default => ['listings', 'crm', 'leads', 'offers', 'inspections', 'messages', 'reports'],
        });
        $user->forceFill(['last_role' => (string) $member->id])->save();
        $role->needsAbn() && $this->check($member, 'approved', $business);
        $role->needsLicence() && $this->page($key, $user, 'Homes around Geelong and the coast');
    }

    private function page(string $key, User $user, string $headline): void
    {
        $face = isset(self::FACES[$key]) ? StockPhoto::face(self::FACES[$key]) : null;
        AgentProfile::query()->create(['user_id' => $user->id, 'works_in' => self::FIELDS[$key] ?? ['residential'], 'headline' => $headline, 'photo' => $face === null ? null : $this->pictures->make("people/{$user->id}", $face, ['s' => 160, 'm' => 480]), 'about' => "I help people buy, sell and rent around Geelong, Lara and the coast.\n\nCall me for a plain answer about any street.", 'phone' => '0400 555 0'.str_pad((string) ($user->id % 100), 2, '0', STR_PAD_LEFT)]);
    }

    private function approve(Membership $member, ?string $business): void
    {
        $this->check($member, 'approved', $business);
        $this->people->setStatus($member, 'active', 'A sample');
    }

    private function check(Membership $member, string $status, ?string $business): void
    {
        Check::query()->create([
            'membership_id' => $member->id, 'status' => $status, 'business_name' => $business, 'abn' => self::ABN, 'decided_at' => $status === 'approved' ? now() : null,
            'abn_result' => ['found' => true, 'active' => true, 'name' => $business ?? 'SAMPLE PERSON', 'type' => 'Individual/Sole Trader', 'state' => 'VIC', 'gst' => true],
            ...$member->role->needsLicence() ? ['licence_number' => 'SAMPLE-1', 'licence_state' => 'VIC', 'licence_expires_on' => now()->addDays(300)->toDateString(), 'register_link' => AgentLinks::REGISTERS['VIC'][1], 'portal_link' => $member->role === Role::BuyersAgent ? null : 'https://www.realestate.com.au/find-agent', 'website_link' => 'https://www.example.com.au/team'] : [],
        ]);
    }
}
