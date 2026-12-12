<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Data\Dashboard;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/** Visits on one day of the digest week, against the same day the week before. */
final class WeeklyDigestDayData extends Data
{
    public function __construct(
        public readonly CarbonImmutable $day,
        public readonly WeeklyDigestMetricData $visits,
    ) {}
}
