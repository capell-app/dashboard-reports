<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\Newsletter;

use Capell\Core\Facades\CapellCore;
use Capell\DashboardReports\Bridges\CountsWeeklyDigestRows;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Capell\DashboardReports\Enums\WeeklyDigestDirection;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestUrls;
use Capell\Newsletter\Filament\Resources\Subscribers\SubscriberResource;
use Capell\Newsletter\Models\Subscriber;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Override;

/** New subscribers and unsubscribes, for people who manage the mailing list. */
final class NewsletterWeeklyDigestSection implements WeeklyDigestSection
{
    use CountsWeeklyDigestRows;

    #[Override]
    public function key(): string
    {
        return 'newsletter';
    }

    #[Override]
    public function label(): string
    {
        return __('capell-dashboard-reports::dashboard.digest_newsletter_label');
    }

    #[Override]
    public function package(): string
    {
        return 'capell-app/newsletter';
    }

    #[Override]
    public function enabledByDefault(): bool
    {
        return true;
    }

    #[Override]
    public function allows(Authenticatable $actor): bool
    {
        if (! CapellCore::isPackageAvailable('capell-app/newsletter')) {
            return false;
        }

        return Gate::forUser($actor)->allows('viewAny', Subscriber::class);
    }

    #[Override]
    public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/newsletter')) {
            return [];
        }

        return [
            new WeeklyDigestTableData(
                key: 'newsletter',
                title: __('capell-dashboard-reports::dashboard.digest_newsletter_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_column_metric_generic'),
                rows: [
                    $this->countRow(__('capell-dashboard-reports::dashboard.digest_newsletter_subscribed'), static fn () => Subscriber::query(), 'subscribed_at', $siteIds, $rangeStart, $rangeEnd),
                    $this->countRow(__('capell-dashboard-reports::dashboard.digest_newsletter_unsubscribed'), static fn () => Subscriber::query(), 'unsubscribed_at', $siteIds, $rangeStart, $rangeEnd, WeeklyDigestDirection::LowerIsBetter),
                ],
                viewAllUrl: WeeklyDigestUrls::resource(SubscriberResource::class),
            ),
        ];
    }
}
