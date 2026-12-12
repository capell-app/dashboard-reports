<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Data\Dashboard;

use Capell\Admin\Data\Dashboard\ContentHealthIssueData;
use Capell\DashboardReports\Actions\Dashboard\BuildWeeklyDigestAction;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

final class WeeklyDigestData extends Data
{
    /**
     * @param  list<WeeklyDigestStaffData>  $activeStaff
     * @param  list<ContentHealthIssueData>  $needsWork
     * @param  list<WeeklyDigestSectionData>  $sections
     */
    public function __construct(
        public readonly CarbonImmutable $rangeStart,
        public readonly CarbonImmutable $rangeEnd,
        public readonly WeeklyDigestMetricData $published,
        public readonly WeeklyDigestMetricData $edited,
        public readonly int $drafts,
        public readonly int $scheduled,
        public readonly array $activeStaff,
        public readonly array $needsWork,
        public readonly ?int $inReview = null,
        public readonly ?WeeklyDigestInsightsData $insights = null,
        public readonly array $sections = [],
    ) {}

    /**
     * One digest for a recipient who works across several sites: counts add up,
     * the busiest editors across all of them are kept and issues of the same
     * kind are totalled.
     *
     * @param  non-empty-list<self>  $digests
     */
    public static function merge(array $digests): self
    {
        $first = $digests[0];

        $staff = [];
        $issues = [];

        foreach ($digests as $digest) {
            foreach ($digest->activeStaff as $person) {
                $staff[$person->name] = ($staff[$person->name] ?? 0) + $person->pagesEdited;
            }

            foreach ($digest->needsWork as $issue) {
                $issues[$issue->id] = isset($issues[$issue->id])
                    ? new ContentHealthIssueData($issue->id, $issue->label, $issues[$issue->id]->count + $issue->count, $issues[$issue->id]->filterUrl)
                    : $issue;
            }
        }

        arsort($staff);

        $activeStaff = [];

        foreach (array_slice($staff, 0, BuildWeeklyDigestAction::STAFF_LIMIT, true) as $name => $pagesEdited) {
            $activeStaff[] = new WeeklyDigestStaffData(name: (string) $name, pagesEdited: $pagesEdited);
        }

        return new self(
            rangeStart: $first->rangeStart,
            rangeEnd: $first->rangeEnd,
            published: new WeeklyDigestMetricData(
                current: array_sum(array_map(static fn (self $digest): int => $digest->published->current, $digests)),
                previous: array_sum(array_map(static fn (self $digest): int => $digest->published->previous, $digests)),
            ),
            edited: new WeeklyDigestMetricData(
                current: array_sum(array_map(static fn (self $digest): int => $digest->edited->current, $digests)),
                previous: array_sum(array_map(static fn (self $digest): int => $digest->edited->previous, $digests)),
            ),
            drafts: array_sum(array_map(static fn (self $digest): int => $digest->drafts, $digests)),
            scheduled: array_sum(array_map(static fn (self $digest): int => $digest->scheduled, $digests)),
            activeStaff: $activeStaff,
            needsWork: array_values($issues),
        );
    }

    public function withInReview(?int $inReview): self
    {
        return new self(
            rangeStart: $this->rangeStart,
            rangeEnd: $this->rangeEnd,
            published: $this->published,
            edited: $this->edited,
            drafts: $this->drafts,
            scheduled: $this->scheduled,
            activeStaff: $this->activeStaff,
            needsWork: $this->needsWork,
            inReview: $inReview,
            insights: $this->insights,
            sections: $this->sections,
        );
    }

    public function withInsights(?WeeklyDigestInsightsData $insights): self
    {
        return new self(
            rangeStart: $this->rangeStart,
            rangeEnd: $this->rangeEnd,
            published: $this->published,
            edited: $this->edited,
            drafts: $this->drafts,
            scheduled: $this->scheduled,
            activeStaff: $this->activeStaff,
            needsWork: $this->needsWork,
            inReview: $this->inReview,
            insights: $insights,
            sections: $this->sections,
        );
    }

    /**
     * @param  list<WeeklyDigestSectionData>  $sections
     */
    public function withSections(array $sections): self
    {
        return new self(
            rangeStart: $this->rangeStart,
            rangeEnd: $this->rangeEnd,
            published: $this->published,
            edited: $this->edited,
            drafts: $this->drafts,
            scheduled: $this->scheduled,
            activeStaff: $this->activeStaff,
            needsWork: $this->needsWork,
            inReview: $this->inReview,
            insights: $this->insights,
            sections: $sections,
        );
    }

    /**
     * The headline figures: visits and page views when Insights has them,
     * then pages published and edited. A figure with nothing in either week
     * is left out.
     *
     * @return list<WeeklyDigestRowData>
     */
    public function badges(): array
    {
        $badges = [];

        if ($this->insights instanceof WeeklyDigestInsightsData) {
            $badges[] = new WeeklyDigestRowData(__('capell-dashboard-reports::dashboard.digest_badge_visits'), $this->insights->visits);
            $badges[] = new WeeklyDigestRowData(__('capell-dashboard-reports::dashboard.digest_badge_page_views'), $this->insights->pageViews);
        }

        $badges[] = new WeeklyDigestRowData(__('capell-dashboard-reports::dashboard.digest_badge_published'), $this->published);
        $badges[] = new WeeklyDigestRowData(__('capell-dashboard-reports::dashboard.digest_badge_edited'), $this->edited);

        return array_values(array_filter($badges, static fn (WeeklyDigestRowData $badge): bool => ! $badge->metric->isEmpty()));
    }

    /**
     * The range end is exclusive, so a week ending at midnight on the 8th
     * reads as running to the 7th.
     */
    public function lastDay(): CarbonImmutable
    {
        return $this->rangeEnd->subSecond();
    }

    public function hasActivity(): bool
    {
        return ! $this->published->isEmpty() || ! $this->edited->isEmpty();
    }
}
