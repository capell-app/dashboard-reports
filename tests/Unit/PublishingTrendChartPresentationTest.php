<?php

declare(strict_types=1);

use Capell\DashboardReports\Filament\Widgets\PublishingTrendChartFilamentWidget;
use Capell\DashboardReports\Tests\DashboardReportsTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Dom\HTMLDocument;
use Dom\XPath;
use Livewire\Livewire;

uses(DashboardReportsTestCase::class, CreatesAdminUser::class);

beforeEach(function (): void {
    $this->actingAsAdmin();
});

it('allows the publishing count axis to grow above ten', function (): void {
    $options = publishingTrendRenderedPayload('options');

    expect(data_get($options, 'scales.y.min'))->toBe(0)
        ->and(data_get($options, 'scales.y.max'))->toBeNull()
        ->and(data_get($options, 'scales.y.ticks.precision'))->toBe(0);
});

it('plots exact counts without curves overshooting zero or the peak', function (): void {
    $data = publishingTrendRenderedPayload('cachedData');

    expect(data_get($data, 'datasets.0.tension'))->toBe(0)
        ->and(data_get($data, 'datasets.1.tension'))->toBe(0);
});

/** @return array<array-key, mixed> */
function publishingTrendRenderedPayload(string $name): array
{
    $html = Livewire::test(PublishingTrendChartFilamentWidget::class)->assertSuccessful()->html();
    $dom = HTMLDocument::createFromString($html, LIBXML_NOERROR);

    $attributes = new XPath($dom)->query('//*[@x-data]/@x-data');
    foreach ($attributes as $attribute) {
        if (preg_match('/' . preg_quote($name, '/') . ": JSON\\.parse\\('([^']*)'\\)/", $attribute->nodeValue ?? '', $matches) !== 1) {
            continue;
        }
        $json = json_decode('"' . $matches[1] . '"', true, flags: JSON_THROW_ON_ERROR);
        assert(is_string($json));
        $payload = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        assert(is_array($payload));

        return $payload;
    }
    throw new RuntimeException('The rendered chart payload was missing: ' . $name);
}
