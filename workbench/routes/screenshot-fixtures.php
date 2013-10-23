<?php

declare(strict_types=1);

use Capell\DashboardReports\Filament\Widgets\ContentHealthFilamentWidget;
use Capell\DashboardReports\Filament\Widgets\PublishingTrendChartFilamentWidget;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->get('/screenshot-fixtures/dashboard-reports/widgets/{widget}', static function (string $widget): View {
    abort_unless(app()->environment('local', 'testing'), 403);

    $class = match ($widget) {
        'publishing-trend' => PublishingTrendChartFilamentWidget::class,
        'content-health' => ContentHealthFilamentWidget::class,
        default => abort(404),
    };

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    return view('workbench::screenshot-fixtures.widget', ['widget' => $class]);
});
