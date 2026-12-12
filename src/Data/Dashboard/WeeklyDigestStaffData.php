<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Data\Dashboard;

use Spatie\LaravelData\Data;

final class WeeklyDigestStaffData extends Data
{
    public function __construct(
        public readonly string $name,
        public readonly int $pagesEdited,
    ) {}
}
