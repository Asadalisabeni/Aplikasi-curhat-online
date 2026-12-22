<?php

declare(strict_types=1);

namespace App\Modules\Region\Contracts;

interface CountryDirectory
{
    /** Returns the country only when the service is launched there. */
    public function findActive(string $code): ?CountryInfo;

    /** @return list<CountryInfo> */
    public function allActive(): array;
}
