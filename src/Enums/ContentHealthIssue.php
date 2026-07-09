<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Enums;

use Capell\DashboardReports\Support\Dashboard\DashboardReportsSettingsResolver;
use Filament\Support\Contracts\HasLabel;

enum ContentHealthIssue: string implements HasLabel
{
    case ScheduledPages = 'scheduled_pages';
    case ExpiredPages = 'expired_pages';
    case PagesWithoutUrls = 'pages_without_urls';
    case StalePages = 'stale_pages';

    public function getLabel(): string
    {
        if ($this === self::StalePages) {
            return __('capell-dashboard-reports::dashboard.issue_stale_pages', [
                'days' => resolve(DashboardReportsSettingsResolver::class)
                    ->settings()
                    ->stalePageThresholdDays,
            ]);
        }

        return __('capell-dashboard-reports::dashboard.issue_' . $this->value);
    }
}
