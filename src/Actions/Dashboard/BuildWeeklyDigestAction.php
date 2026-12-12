<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Actions\Dashboard;

use Capell\Admin\Data\Dashboard\ContentHealthIssueData;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Data\Database\SqlFragment;
use Capell\Core\Models\Page;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestMetricData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestStaffData;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Builds the weekly site digest for the signed-in actor's site scope: what
 * changed this week against the week before, who did the work, what is
 * waiting to go live and which pages need attention.
 *
 * @method static WeeklyDigestData run(CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd, int $staleDays)
 */
final class BuildWeeklyDigestAction
{
    use AsFake;
    use AsObject;

    public const int STAFF_LIMIT = 3;

    /**
     * Scheduled pages get their own "waiting to publish" line, so they are not
     * repeated under "needs work".
     */
    private const array WAITING_ISSUE_IDS = ['scheduled_pages'];

    public function handle(CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd, int $staleDays): WeeklyDigestData
    {
        $previousStart = $rangeStart->subSeconds((int) $rangeStart->diffInSeconds($rangeEnd));

        $needsWork = [];

        foreach (BuildDefaultContentHealthAction::run($staleDays)->issues as $issue) {
            if ($issue instanceof ContentHealthIssueData && $issue->count > 0 && ! in_array($issue->id, self::WAITING_ISSUE_IDS, true)) {
                $needsWork[] = $issue;
            }
        }

        return new WeeklyDigestData(
            rangeStart: $rangeStart,
            rangeEnd: $rangeEnd,
            published: new WeeklyDigestMetricData(
                current: $this->publishedBetween($rangeStart, $rangeEnd),
                previous: $this->publishedBetween($previousStart, $rangeStart),
            ),
            edited: new WeeklyDigestMetricData(
                current: $this->editedBetween($rangeStart, $rangeEnd),
                previous: $this->editedBetween($previousStart, $rangeStart),
            ),
            drafts: $this->basePageQuery()->draft()->count(),
            scheduled: $this->basePageQuery()->scheduled()->count(),
            activeStaff: $this->activeStaff($rangeStart, $rangeEnd),
            needsWork: $needsWork,
        );
    }

    /**
     * Pages published straight away have no `visible_from`, so their creation
     * time stands in, as on the publishing trend card.
     */
    private function publishedBetween(CarbonImmutable $start, CarbonImmutable $end): int
    {
        $page = new Page;
        $grammar = $page->getConnection()->getQueryGrammar();
        $publishedAt = SqlFragment::raw(sprintf(
            'COALESCE(%s, %s)',
            $grammar->wrap($page->qualifyColumn('visible_from')),
            $grammar->wrap($page->qualifyColumn('created_at')),
        ))->expression();

        return $this->basePageQuery()
            ->publishedDate()
            ->where($publishedAt, '>=', $start)
            ->where($publishedAt, '<', $end)
            ->count();
    }

    private function editedBetween(CarbonImmutable $start, CarbonImmutable $end): int
    {
        $column = (new Page)->qualifyColumn('updated_at');

        return $this->basePageQuery()
            ->where($column, '>=', $start)
            ->where($column, '<', $end)
            ->count();
    }

    /**
     * Pages are credited to whoever saved them last, so this counts the pages
     * each person was the last to edit during the week.
     *
     * @return list<WeeklyDigestStaffData>
     */
    private function activeStaff(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $page = new Page;
        $updatedBy = $page->qualifyColumn('updated_by');
        $updatedAt = $page->qualifyColumn('updated_at');

        $counts = [];

        $rows = $this->basePageQuery()
            ->toBase()
            ->select([$updatedBy . ' as digest_user_id'])
            ->selectRaw('COUNT(*) as digest_edits')
            ->whereNotNull($updatedBy)
            ->where($updatedAt, '>=', $start)
            ->where($updatedAt, '<', $end)
            ->groupBy($updatedBy)
            ->orderByDesc('digest_edits')
            ->limit(self::STAFF_LIMIT)
            ->get();

        foreach ($rows as $row) {
            $counts[(string) $row->digest_user_id] = (int) $row->digest_edits;
        }

        if ($counts === []) {
            return [];
        }

        $modelClass = config('auth.providers.users.model');

        if (! is_string($modelClass) || ! is_subclass_of($modelClass, Model::class)) {
            return [];
        }

        $names = [];

        foreach ($modelClass::query()->whereKey(array_keys($counts))->get() as $user) {
            $key = $user->getKey();
            $name = $user->getAttribute('name');

            if ((is_int($key) || is_string($key)) && is_string($name)) {
                $names[(string) $key] = $name;
            }
        }

        $staff = [];

        foreach ($counts as $userId => $count) {
            $name = $names[$userId] ?? '';

            if ($name !== '') {
                $staff[] = new WeeklyDigestStaffData(name: $name, pagesEdited: $count);
            }
        }

        return $staff;
    }

    /**
     * @return Builder<Page>
     */
    private function basePageQuery(): Builder
    {
        /** @var Builder<Page> $query */
        $query = SiteScope::applyForCurrentActor(Page::query(), denyWhenMissingActor: true);

        return $query;
    }
}
