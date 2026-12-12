<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\Comments;

use Capell\Comments\Enums\CommentStatus;
use Capell\Comments\Filament\Resources\Comments\CommentResource;
use Capell\Comments\Models\Comment;
use Capell\Core\Facades\CapellCore;
use Capell\DashboardReports\Bridges\CountsWeeklyDigestRows;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Capell\DashboardReports\Enums\WeeklyDigestDirection;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestUrls;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * New comments and those still waiting for a moderator, for people who
 * moderate comments. Off until a recipient ticks it.
 */
final class CommentsWeeklyDigestSection implements WeeklyDigestSection
{
    use CountsWeeklyDigestRows;

    #[Override]
    public function key(): string
    {
        return 'comments';
    }

    #[Override]
    public function label(): string
    {
        return __('capell-dashboard-reports::dashboard.digest_comments_label');
    }

    #[Override]
    public function package(): string
    {
        return 'capell-app/comments';
    }

    #[Override]
    public function enabledByDefault(): bool
    {
        return false;
    }

    #[Override]
    public function allows(Authenticatable $actor): bool
    {
        if (! CapellCore::isPackageAvailable('capell-app/comments')) {
            return false;
        }

        return Gate::forUser($actor)->allows('viewAny', Comment::class);
    }

    #[Override]
    public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/comments')) {
            return [];
        }

        return [
            new WeeklyDigestTableData(
                key: 'comments',
                title: __('capell-dashboard-reports::dashboard.digest_comments_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_column_metric_generic'),
                rows: [
                    // Spam, and comments whose author has not yet confirmed their email, are not new comments.
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_comments_new'),
                        static fn () => Comment::query()->whereNotIn('status', [CommentStatus::Spam->value, CommentStatus::PendingEmailVerification->value]),
                        'submitted_at',
                        $siteIds,
                        $rangeStart,
                        $rangeEnd,
                    ),
                    // Comments sent in each week that a moderator has not yet dealt with.
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_comments_awaiting'),
                        static fn () => Comment::query()->where('status', CommentStatus::PendingApproval->value),
                        'submitted_at',
                        $siteIds,
                        $rangeStart,
                        $rangeEnd,
                        WeeklyDigestDirection::LowerIsBetter,
                    ),
                ],
                viewAllUrl: WeeklyDigestUrls::resource(CommentResource::class, ['filters' => ['status' => ['value' => CommentStatus::PendingApproval->value]]]),
            ),
        ];
    }
}
