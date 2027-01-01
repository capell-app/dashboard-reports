<?php

declare(strict_types=1);

use Capell\Admin\Data\Dashboard\ContentHealthIssueData;
use Capell\Admin\Filament\Resources\Pages\Pages\ListPages;
use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\Core\Models\Translation;
use Capell\Core\Support\Publishing\PublishSentinel;
use Capell\DashboardReports\Actions\Dashboard\BuildDefaultContentHealthAction;
use Capell\DashboardReports\Tests\DashboardReportsFilamentTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Livewire\Livewire;

uses(DashboardReportsFilamentTestCase::class, CreatesAdminUser::class);

it('applies the content health filter when loading its generated list URL', function (string $issueId): void {
    $this->actingAsAdmin();

    $language = Language::factory()->create();
    $site = Site::factory()->recycle($language)
        ->has(SiteDomain::factory()->default()->language($language), 'siteDomains')->create();
    $pages = collect([
        'scheduled_pages' => ['visible_from' => now()->addDay(), 'updated_at' => now()],
        'expired_pages' => ['visible_from' => now()->subWeek(), 'visible_until' => now()->subDay(), 'updated_at' => now()],
        'stale_pages' => ['visible_from' => now()->subYear(), 'updated_at' => now()->subYear()],
        'draft' => ['visible_from' => PublishSentinel::draftValue(), 'updated_at' => now()],
        'current' => ['visible_from' => now()->subDay(), 'updated_at' => now()],
    ])->map(fn (array $attributes): Page => Page::factory()->site($site)
        ->has(Translation::factory()->state(['language_id' => $language->id]), 'translations')
        ->create($attributes));

    capell_test_instance($pages->get('current'), Page::class)->pageUrls()->delete();

    $issue = capell_test_instance(
        BuildDefaultContentHealthAction::run()->issues->toCollection()->firstWhere('id', $issueId),
        ContentHealthIssueData::class,
    );
    expect($issue)->not->toBeNull();
    expect($issue->count)->toBe(1);
    parse_str(str($issue->filterUrl)->after('?')->toString(), $query);
    $expected = $pages->only($issueId === 'pages_without_urls' ? 'current' : $issueId);

    Livewire::withQueryParams($query)->test(ListPages::class)
        ->assertSuccessful()
        ->assertCountTableRecords($issue->count)
        ->assertCanSeeTableRecords($expected)
        ->assertCanNotSeeTableRecords($pages->diff($expected))
        ->assertSet('tableFilters.' . BuildDefaultContentHealthAction::PAGE_TABLE_FILTER_KEY . '.value', $issueId);
})->with(['scheduled_pages', 'expired_pages', 'pages_without_urls', 'stale_pages']);
