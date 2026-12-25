<?php

declare(strict_types=1);

namespace App\Platform\Reports;

interface ProvidesFigures
{
    /**
     * @param  list<string>  $months  such as 2027-01, oldest first, in Melbourne time
     * @return list<Figure>
     */
    public function figures(array $months): array;

    /** @return list<Check> */
    public function checks(): array;
}
