<?php

declare(strict_types=1);

use Capell\Admin\Data\Dashboard\ContentHealthData;
use Capell\Admin\Data\Dashboard\ContentHealthIssueData;
use Capell\DashboardReports\Actions\Dashboard\BuildDefaultContentHealthAction;
use Capell\DashboardReports\Actions\Dashboard\BuildPublishingTrendAction;
use Capell\DashboardReports\Actions\Dashboard\ExportContentHealthCsvAction;
use Capell\DashboardReports\Actions\Dashboard\ExportPublishingTrendCsvAction;
use Capell\DashboardReports\Data\Dashboard\PublishingTrendData;
use Capell\DashboardReports\Data\Dashboard\PublishingTrendPointData;
use Capell\DashboardReports\Tests\DashboardReportsTestCase;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\DataCollection;

uses(DashboardReportsTestCase::class);

it('exports report labels and numeric cells without deprecation or CSV corruption', function (bool $trend): void {
    set_error_handler(static function (int $severity, string $message, string $file, int $line): false {
        if ($severity === E_DEPRECATED) {
            throw new ErrorException($message, 0, $severity, $file, $line);
        }

        return false;
    });

    try {
        if ($trend) {
            app()->instance(BuildPublishingTrendAction::class, new class
            {
                public function handle(CarbonImmutable $start, CarbonImmutable $end): PublishingTrendData
                {
                    return new PublishingTrendData([
                        new PublishingTrendPointData('Ordinary "quoted" label', -12),
                    ], -12, 25);
                }
            });
            $csv = ExportPublishingTrendCsvAction::run(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-01-07'));
        } else {
            app()->instance(BuildDefaultContentHealthAction::class, new class
            {
                public function handle(int $staleDays): ContentHealthData
                {
                    return new ContentHealthData(issues: ContentHealthIssueData::collect([
                        new ContentHealthIssueData('issue', 'Ordinary "quoted" label', -12, 'https://example.test/?a=1,b=2'),
                    ], DataCollection::class));
                }
            });
            $csv = ExportContentHealthCsvAction::run();
        }
    } finally {
        restore_error_handler();
    }

    $rows = array_map(static fn (string $row): array => str_getcsv($row, escape: ''), explode("\n", trim($csv)));
    expect($rows[1])->toBe($trend
        ? ['Ordinary "quoted" label', '-12']
        : ['issue', 'Ordinary "quoted" label', '-12', 'https://example.test/?a=1,b=2']);
    if ($trend) {
        expect($rows[2])->toBe([__('capell-dashboard-reports::dashboard.export_total_row'), '-12'])
            ->and($rows[3])->toBe([__('capell-dashboard-reports::dashboard.export_waiting_row'), '25']);
    }
})->with(['content health' => false, 'publishing trend' => true]);
