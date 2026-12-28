<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

use App\Platform\Roles\Role;

/** Members as another member may see them. An agent or a group works in public, so they have their whole name; everyone else has a first name and one letter. */
interface Faces
{
    /**
     * @param  list<int>  $ids
     * @return array<int, array{name: string, role: string, label: string, photo: string|null, link: string|null, isOpen: bool}> isOpen: they work in public
     */
    public function of(array $ids): array;

    /**
     * What each of them mainly is here.
     *
     * @param  list<int>  $ids
     * @return array<int, string> a role, such as agent
     */
    public function roles(array $ids): array;

    /**
     * Members with this role. People who work in public are found by their whole name or their agency, everyone else by their first name only.
     *
     * @param  list<int>  $not
     * @return list<int>
     */
    public function find(Role $role, string $words, array $not, int $most): array;

    /** Keeps a picture as the photo of a person. */
    public function keep(int $userId, string $picture): void;
}
