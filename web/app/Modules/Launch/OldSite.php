<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use stdClass;

/**
 * Reads the database of the old website. It never writes there: the connection refuses it.
 * Passwords, bank details, tax numbers, messages and keys are not read at all.
 */
final class OldSite
{
    private ?Connection $connection = null;

    public function isThere(): bool
    {
        return (string) config('database.connections.old.host') !== '' || (string) config('database.connections.old.unix_socket') !== '';
    }

    private function db(): Connection
    {
        if ($this->connection === null) {
            $this->connection = DB::connection('old');
            $this->connection->getDriverName() === 'mysql' && $this->connection->statement('SET SESSION TRANSACTION READ ONLY');
        }

        return $this->connection;
    }

    /** @return Collection<int, stdClass> everyone who did not leave, the oldest first */
    public function people(): Collection
    {
        return $this->db()->table('users')->leftJoin('roles', 'roles.id', '=', 'users.role_id')->whereNull('users.deleted_at')->orderBy('users.id')
            ->get(['users.id', 'users.email', 'users.name', 'users.surname', 'users.phone', 'users.mobile_number', 'users.is_agency', 'users.is_agency_owner', 'users.agency_id', 'users.agency_name', 'users.company_name', 'users.company_abn', 'users.agent_type', 'users.affiliate_id', 'users.promoter_code', 'users.status', 'users.account_status', 'users.wallet_balance', 'users.held_balance', 'users.created_at', 'roles.name as role']);
    }

    /** @return Collection<int, stdClass> the page of each agency, by the person who runs it */
    public function agencies(): Collection
    {
        return $this->db()->table('company_profiles')->orderBy('id')->get(['id', 'user_id', 'company_name', 'company_abn'])->keyBy('user_id');
    }

    /** @return LazyCollection<int, stdClass> */
    public function homes(): LazyCollection
    {
        return $this->db()->table('properties')
            ->leftJoin('property_listing_types', 'property_listing_types.id', '=', 'properties.listing_type_id')->leftJoin('property_types', 'property_types.id', '=', 'properties.property_type_id')
            ->select(['properties.id', 'properties.slug', 'properties.property_uniq_code', 'properties.agency_id', 'properties.agent_id', 'properties.created_by', 'properties.status', 'properties.approve_by_admin', 'properties.purpose', 'properties.property_for', 'properties.visibility', 'properties.title', 'properties.description', 'properties.price', 'properties.price_display', 'properties.price_range', 'properties.unit', 'properties.street_number', 'properties.street_name', 'properties.suburb', 'properties.state', 'properties.postcode', 'properties.addr_display', 'properties.total_bedroom', 'properties.total_bathroom', 'properties.total_garage', 'properties.total_land_area', 'properties.land_area_unit', 'properties.weekly_rent_price', 'properties.bond_deposit', 'properties.sale_price', 'properties.display_sale_price', 'properties.sold_date', 'properties.xml_file_name', 'properties.updated_at', 'properties.created_at', 'property_listing_types.name as kind', 'property_types.name as type'])
            ->lazyById(200, 'properties.id', 'id');
    }

    /** @return list<string> addresses of the photos, in order */
    public function photos(int $home): array
    {
        $base = rtrim((string) config('launch.old_files'), '/');

        return array_values(array_filter($this->db()->table('property_sliders')->where('property_id', $home)->orderByRaw('sort_order is null, sort_order, id')->limit(40)->get(['source_url', 'image'])
            ->map(fn (stdClass $one): string => match (true) {
                str_starts_with((string) $one->source_url, 'https://') => (string) $one->source_url,
                str_starts_with((string) $one->image, 'https://') => (string) $one->image,
                $base !== '' && (string) $one->image !== '' => $base.'/'.ltrim((string) $one->image, '/'),
                default => '',
            })->all()));
    }
}
