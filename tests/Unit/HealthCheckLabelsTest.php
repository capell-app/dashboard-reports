<?php

declare(strict_types=1);

use Capell\DashboardReports\Health\DashboardReportsHealthCheck;
use Capell\DashboardReports\Tests\DashboardReportsTestCase;

uses(DashboardReportsTestCase::class);

it('keeps diagnostic identities while naming checks by package and purpose', function (): void {
    $results = DashboardReportsHealthCheck::runDiagnostics();
    $existingIds = [
        'legacy.dashboard.reports.installation',
        'legacy.dashboard.reports.content.health.provider',
        'legacy.dashboard.reports.widgets',
        'legacy.dashboard.reports.settings.contributor',
        'legacy.dashboard.reports.page.filters',
    ];

    expect($results)->not->toBeEmpty();

    foreach ($results as $result) {
        expect($result->label)->toStartWith('Dashboard Reports: ')
            ->not->toMatch('/morph|contributor|registry|binding|runtime surfaces/i');
        expect($existingIds)->toContain($result->id);
    }
});
