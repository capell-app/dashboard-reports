<?php

declare(strict_types=1);

use Capell\DashboardReports\Filament\Widgets\ContentHealthFilamentWidget;
use Capell\DashboardReports\Filament\Widgets\PublishingTrendChartFilamentWidget;
use Capell\ScreenshotFixtures\FixtureState;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->get('/screenshot-fixtures/dashboard-reports/widgets/{widget}', static function (string $widget): View {
    // FixtureState is the capture checkout's own class; an installed copy of the package has none, so it stays closed.
    abort_unless(class_exists(FixtureState::class) && FixtureState::isSelectedRecordStateApplication(), 403);

    $class = match ($widget) {
        'publishing-trend' => PublishingTrendChartFilamentWidget::class,
        'content-health' => ContentHealthFilamentWidget::class,
        default => abort(404),
    };

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    return view('workbench::screenshot-fixtures.widget', ['widget' => $class]);
});
