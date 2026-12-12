<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges;

use Capell\DashboardReports\Data\Dashboard\WeeklyDigestMetricData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData;
use Capell\DashboardReports\Enums\WeeklyDigestDirection;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Week-on-week counts over a package's own table, limited to the given sites. */
trait CountsWeeklyDigestRows
{
    /**
     * @template TModel of Model
     *
     * @param  Closure(): Builder<TModel>  $query
     * @param  list<int>|null  $siteIds
     */
    private function countRow(string $label, Closure $query, string $column, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd, WeeklyDigestDirection $better = WeeklyDigestDirection::HigherIsBetter): WeeklyDigestRowData
    {
        $previousStart = $rangeStart->subSeconds((int) $rangeStart->diffInSeconds($rangeEnd));

        return new WeeklyDigestRowData(
            $label,
            new WeeklyDigestMetricData(
                $this->between($query(), $column, $siteIds, $rangeStart, $rangeEnd)->count(),
                $this->between($query(), $column, $siteIds, $previousStart, $rangeStart)->count(),
            ),
            $better,
        );
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<int>|null  $siteIds
     * @return Builder<TModel>
     */
    private function between(Builder $query, string $column, ?array $siteIds, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        $model = $query->getModel();

        if ($siteIds !== null) {
            $query->whereIn($model->qualifyColumn('site_id'), $siteIds);
        }

        return $query
            ->where($model->qualifyColumn($column), '>=', $start)
            ->where($model->qualifyColumn($column), '<', $end);
    }
}
