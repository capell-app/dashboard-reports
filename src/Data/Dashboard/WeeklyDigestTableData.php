<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Data\Dashboard;

use Spatie\LaravelData\Data;

/**
 * One table in the digest. Rows with nothing in either week are hidden and
 * at most five are shown; a ranked table is sorted busiest first.
 */
final class WeeklyDigestTableData extends Data
{
    public const int ROW_LIMIT = 5;

    /**
     * @param  list<WeeklyDigestRowData>  $rows
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly string $labelHeading,
        public readonly array $rows,
        public readonly ?string $viewAllUrl = null,
        public readonly bool $ranked = false,
    ) {}

    /**
     * @return list<WeeklyDigestRowData>
     */
    public function visibleRows(): array
    {
        $rows = array_values(array_filter($this->rows, static fn (WeeklyDigestRowData $row): bool => ! $row->metric->isEmpty()));

        if ($this->ranked) {
            usort($rows, static fn (WeeklyDigestRowData $left, WeeklyDigestRowData $right): int => [$right->metric->current, $right->metric->previous, $left->label] <=> [$left->metric->current, $left->metric->previous, $right->label]);
        }

        return array_slice($rows, 0, self::ROW_LIMIT);
    }

    public function isEmpty(): bool
    {
        return $this->visibleRows() === [];
    }
}
