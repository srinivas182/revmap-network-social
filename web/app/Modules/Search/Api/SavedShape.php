<?php

declare(strict_types=1);

namespace App\Modules\Search\Api;

use App\Platform\Api\HomeCard;
use App\Platform\Api\Shape;

final class SavedShape implements Shape
{
    public function of(array $page): array
    {
        return [
            'folders' => array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'mine' => $one['mine'], 'owner' => $one['owner'], 'people' => count($one['people']), 'link' => $one['link'],
                'homes' => array_map(fn (array $home): array => ['id' => $home['id'], 'listing' => $home['listing'], 'note' => $home['note'], 'by' => $home['by'], 'card' => HomeCard::of($home['card'])], $one['homes'])], $page['folders']),
            'searches' => array_map(function (array $one): array {
                parse_str((string) parse_url($one['link'], PHP_URL_QUERY), $filters);

                return ['id' => $one['id'], 'name' => $one['name'], 'often' => $one['often'], 'new' => $one['new'], 'filters' => (object) $filters];
            }, $page['searches']),
            'often' => (object) $page['often'],
        ];
    }
}
