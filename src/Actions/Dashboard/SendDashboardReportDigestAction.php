<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Actions\Dashboard;

use Capell\Core\Models\Site;
use Capell\Core\Support\Permissions\PermissionTeamContext;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\DashboardReports\Bridges\Insights\DashboardReportsInsightsBridge;
use Capell\DashboardReports\Bridges\PublishingStudio\DashboardReportsPublishingStudioBridge;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestData;
use Capell\DashboardReports\Notifications\DashboardReportDigestNotification;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * @method static array{sent: int, skipped: int, failed: list<string>} run(list<string> $recipients, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd, int $staleDays)
 */
final class SendDashboardReportDigestAction
{
    use AsFake;
    use AsObject;

    /**
     * How long a send is remembered, so a repeated or overlapping run for the
     * same period never emails the same person twice.
     */
    public const int SENT_MARKER_DAYS = 8;

    /**
     * @param  list<string>  $recipients
     * @return array{sent: int, skipped: int, failed: list<string>}
     */
    public function handle(array $recipients, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd, int $staleDays): array
    {
        $sent = 0;
        $skipped = 0;
        /** @var list<string> $failed */
        $failed = [];
        $previousUser = Auth::user();
        /** @var array<string, WeeklyDigestData> $snapshots */
        $snapshots = [];

        try {
            foreach ($this->normalizeRecipients($recipients) as $email) {
                $actor = $this->resolveActor($email);

                if (! $actor instanceof Authenticatable) {
                    // Mistyped, or somebody who has left. Nobody else would ever notice.
                    Log::warning('An address in capell-dashboard-reports.digest_recipients belongs to no user, so it gets no weekly digest.', [
                        'address' => Str::mask($email, '*', 1, max(1, (int) strpos($email, '@') - 1)),
                    ]);
                    $skipped++;

                    continue;
                }

                // The marker is claimed before sending so an overlapping run skips this person, and given back if the send fails so the next run tries them again.
                $sentMarkerKey = $this->sentMarkerKey($email, $rangeStart, $rangeEnd);

                if (! Cache::add($sentMarkerKey, true, now()->addDays(self::SENT_MARKER_DAYS))) {
                    $skipped++;

                    continue;
                }

                try {
                    $this->sendTo($email, $actor, $snapshots, $rangeStart, $rangeEnd, $staleDays);
                    $sent++;
                } catch (Throwable $exception) {
                    // One recipient's broken section or mail must not cost everyone after them their digest.
                    Cache::forget($sentMarkerKey);
                    report($exception);
                    $failed[] = $email;
                }
            }
        } finally {
            if ($previousUser instanceof Authenticatable) {
                Auth::guard()->setUser($previousUser);
            } else {
                Auth::guard()->logout();
            }
        }

        return [
            'sent' => $sent,
            'skipped' => $skipped,
            'failed' => $failed,
        ];
    }

    /**
     * @param  array<string, WeeklyDigestData>  $snapshots  Digests already built, by site scope, shared across recipients.
     */
    private function sendTo(string $email, Authenticatable $actor, array &$snapshots, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd, int $staleDays): void
    {
        Auth::guard()->setUser($actor);

        $scopeKey = $this->scopeKey($actor);
        $snapshots[$scopeKey] ??= $this->buildDigest($actor, $rangeStart, $rangeEnd, $staleDays);

        // The Insights panels and package sections depend on the recipient's own permissions, which the shared per-site digest cannot hold.
        $siteIds = SiteAccess::forActor($actor, acrossAssignedSites: true)->allowedSiteIds();
        $digest = $snapshots[$scopeKey]
            ->withInsights(DashboardReportsInsightsBridge::digest($actor, $siteIds, $rangeStart, $rangeEnd))
            // Package sections follow the recipient's own permissions and preferences.
            ->withSections(BuildWeeklyDigestSectionsAction::run($actor, $siteIds, $rangeStart, $rangeEnd));

        Notification::route('mail', $email)
            ->notify(new DashboardReportDigestNotification($digest, $this->siteName($siteIds)));
    }

    /**
     * The site the digest covers, for its header, when the recipient works on
     * exactly one; null for several, so the header names the application.
     *
     * @param  list<int>|null  $siteIds  Null for a recipient who can see every site.
     */
    private function siteName(?array $siteIds): ?string
    {
        $names = Site::query()
            ->when($siteIds !== null, static fn (Builder $query): Builder => $query->whereKey($siteIds))
            ->limit(2)
            ->pluck('name');

        $name = $names->count() === 1 ? $names->first() : null;

        return is_string($name) && trim($name) !== '' ? $name : null;
    }

    /**
     * @param  list<string>  $recipients
     * @return list<string>
     */
    private function normalizeRecipients(array $recipients): array
    {
        $emails = [];

        foreach ($recipients as $recipient) {
            $email = strtolower(trim($recipient));

            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $emails[] = $email;
            }
        }

        return array_values(array_unique($emails));
    }

    private function sentMarkerKey(string $email, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): string
    {
        return sprintf(
            'capell-dashboard-reports:digest-sent:%s:%s:%s',
            hash('sha256', $email),
            $rangeStart->format('Y-m-d'),
            $rangeEnd->format('Y-m-d'),
        );
    }

    private function resolveActor(string $email): ?Authenticatable
    {
        $modelClass = config('auth.providers.users.model');

        if (! is_string($modelClass) || ! is_subclass_of($modelClass, Model::class) || ! is_subclass_of($modelClass, Authenticatable::class)) {
            return null;
        }

        $actor = $modelClass::query()
            ->where('email', $email)
            ->first();

        return $actor instanceof Authenticatable ? $actor : null;
    }

    /**
     * A site role is held on one site at a time and a command has no active
     * site, so a recipient with access to some sites gets each site built on
     * its own, as that site's role holder, and the results merged.
     */
    private function buildDigest(Authenticatable $actor, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd, int $staleDays): WeeklyDigestData
    {
        $siteIds = SiteAccess::forActor($actor, acrossAssignedSites: true)->allowedSiteIds();

        return $this->buildSiteDigest($actor, $siteIds, $rangeStart, $rangeEnd, $staleDays)
            ->withInReview(DashboardReportsPublishingStudioBridge::workspacesInReview($siteIds));
    }

    /**
     * @param  list<int>|null  $siteIds
     */
    private function buildSiteDigest(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd, int $staleDays): WeeklyDigestData
    {
        if ($siteIds === null || $siteIds === []) {
            return BuildWeeklyDigestAction::run($rangeStart, $rangeEnd, $staleDays);
        }

        $digests = array_map(
            static fn (int $siteId): WeeklyDigestData => PermissionTeamContext::run(
                $siteId,
                static fn (): WeeklyDigestData => BuildWeeklyDigestAction::run($rangeStart, $rangeEnd, $staleDays),
                $actor instanceof Model ? $actor : null,
            ),
            $siteIds,
        );

        return WeeklyDigestData::merge($digests);
    }

    private function scopeKey(Authenticatable $actor): string
    {
        $siteIds = SiteAccess::forActor($actor, acrossAssignedSites: true)->allowedSiteIds();

        if ($siteIds === null) {
            return 'global';
        }

        sort($siteIds);

        return 'sites:' . implode(',', $siteIds);
    }
}
