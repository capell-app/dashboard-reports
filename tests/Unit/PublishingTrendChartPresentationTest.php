<?php

declare(strict_types=1);

use Capell\DashboardReports\Filament\Widgets\PublishingTrendChartFilamentWidget;
use Capell\DashboardReports\Tests\DashboardReportsTestCase;

uses(DashboardReportsTestCase::class);

it('allows the publishing count axis to grow above ten', function (): void {
    $widget = new PublishingTrendChartFilamentWidget;
    $options = new ReflectionMethod($widget, 'getOptions')->invoke($widget);

    expect(data_get($options, 'scales.y.min'))->toBe(0)
        ->and(data_get($options, 'scales.y.max'))->toBeNull()
        ->and(data_get($options, 'scales.y.ticks.precision'))->toBe(0);
});

it('plots exact counts without curves overshooting zero or the peak', function (): void {
    $widget = new PublishingTrendChartFilamentWidget;
    $data = new ReflectionMethod($widget, 'getData')->invoke($widget);

    expect(data_get($data, 'datasets.0.tension'))->toBe(0)
        ->and(data_get($data, 'datasets.1.tension'))->toBe(0);
});
