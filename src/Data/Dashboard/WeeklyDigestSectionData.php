<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Data\Dashboard;

use Spatie\LaravelData\Data;

/** A package's part of one recipient's digest, holding only tables with something to show. */
final class WeeklyDigestSectionData extends Data
{
    /**
     * @param  list<WeeklyDigestTableData>  $tables
     */
    public function __construct(
        public readonly string $key,
        public readonly array $tables,
    ) {}
}
