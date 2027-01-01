<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Filament\Extenders;

use Capell\Admin\Contracts\Extenders\PageTableExtender;
use Capell\Core\Models\Page;
use Capell\DashboardReports\Actions\Dashboard\BuildDefaultContentHealthAction;
use Capell\DashboardReports\Enums\ContentHealthIssue;
use Capell\DashboardReports\Support\Dashboard\DashboardReportsSettingsResolver;
use Filament\Actions\BulkAction;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class DashboardReportsPageTableExtender implements PageTableExtender
{
    /**
     * @return array<int, Column>
     */
    public function getColumns(): array
    {
        return [];
    }

    /**
     * @return array<int, BulkAction>
     */
    public function getBulkActions(): array
    {
        return [];
    }

    /**
     * @return array<int, BaseFilter>
     */
    public function getFilters(): array
    {
        return [
            SelectFilter::make(BuildDefaultContentHealthAction::PAGE_TABLE_FILTER_KEY)
                ->label(__('capell-dashboard-reports::dashboard.content_health_filter'))
                ->options(ContentHealthIssue::class)
                ->query(fn (Builder $query, array $data): Builder => $this->applyHealthFilter($query, $data)),
        ];
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function modifyQuery(Builder $query): Builder
    {
        return $query;
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<Model>
     */
    private function applyHealthFilter(Builder $query, array $data): Builder
    {
        $value = $data['value'] ?? null;

        if (! $query->getModel() instanceof Page || ! is_string($value) || $value === '') {
            return $query;
        }

        return match ($value) {
            ContentHealthIssue::ScheduledPages->value => $this->scheduled($query),
            ContentHealthIssue::ExpiredPages->value => $query->expired(),
            ContentHealthIssue::PagesWithoutUrls->value => $query->whereDoesntHave('pageUrls'),
            ContentHealthIssue::StalePages->value => $query
                ->publishedDate()
                ->where($query->getModel()->qualifyColumn('updated_at'), '<', now()->subDays(resolve(DashboardReportsSettingsResolver::class)
                    ->settings()
                    ->stalePageThresholdDays)),
            default => $query,
        };
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function scheduled(Builder $query): Builder
    {
        /** @var Builder<Page> $pages */
        $pages = $query;
        $pages->scheduled();

        return $query;
    }
}
