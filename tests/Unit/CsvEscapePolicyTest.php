<?php

declare(strict_types=1);

use Capell\DashboardReports\Actions\Dashboard\ExportContentHealthCsvAction;
use Capell\DashboardReports\Actions\Dashboard\ExportPublishingTrendCsvAction;

it('writes generated report cells with explicit CSV escaping on PHP 8.4', function (string $actionClass): void {
    set_error_handler(static function (int $severity, string $message, string $file, int $line): false {
        if ($severity === E_DEPRECATED) {
            throw new ErrorException($message, 0, $severity, $file, $line);
        }

        return false;
    });
    try {
        $csv = new ReflectionMethod($actionClass, 'toCsv')->invoke(new $actionClass, [['Ordinary "quoted" label', '-12', '1.25']]);
    } finally {
        restore_error_handler();
    }
    expect($csv)->toBeString();
    assert(is_string($csv));
    expect(str_getcsv(trim($csv), escape: ''))->toBe(['Ordinary "quoted" label', '-12', '1.25']);
})->with([ExportContentHealthCsvAction::class, ExportPublishingTrendCsvAction::class]);
