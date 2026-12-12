<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Data\Dashboard;

use Spatie\LaravelData\Data;

final class WeeklyDigestMetricData extends Data
{
    public function __construct(
        public readonly int $current,
        public readonly int $previous,
    ) {}

    public function change(): int
    {
        return $this->current - $this->previous;
    }

    public function isEmpty(): bool
    {
        return $this->current === 0 && $this->previous === 0;
    }
}
