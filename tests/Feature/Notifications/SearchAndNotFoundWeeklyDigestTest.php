<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Site;
use Capell\DashboardReports\Actions\Dashboard\SendDashboardReportDigestAction;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestMetricData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData;
use Capell\DashboardReports\Notifications\DashboardReportDigestNotification;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestMailFormatter;
use Capell\DashboardReports\Tests\DashboardReportsWithSectionPackagesAndPanelTestCase;
use Capell\SeoSuite\Filament\Pages\SearchRankingsPage;
use Capell\SeoSuite\Models\SearchConsoleQueryMetric;
use Capell\SeoSuite\Models\SearchConsoleUrlMetric;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Capell\UrlManager\Enums\NotFoundOpportunityStatus;
use Capell\UrlManager\Models\NotFoundOpportunity;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Mail\Mailer;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(DashboardReportsWithSectionPackagesAndPanelTestCase::class, CreatesAdminUser::class);

beforeEach(function (): void {
    config()->set('permission.teams', true);
    resolve(PermissionRegistrar::class)->teams = true;
    Role::findOrCreate(searchDigestSuperAdminRole());
    Role::findOrCreate('digest_search_marketer')->givePermissionTo(Permission::findOrCreate('View:SearchRankingsPage'), Permission::findOrCreate('View:NotFoundOpportunitiesPage'));
    Role::findOrCreate('digest_search_writer');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-08 12:00:00'));
});

/** The admin page a section links to, which SEO Suite and URL Manager add to the panel when their own providers boot. */
function searchDigestAdminRoute(string $slug, ?string $name = null): void
{
    Route::get('admin/' . $slug, static fn (): string => '')->name($name ?? 'filament.admin.pages.' . str_replace('/', '.', $slug));
    resolve(Router::class)->getRoutes()->refreshNameLookups();
}

function searchDigestSuperAdminRole(): string
{
    $role = config('capell.roles.super_admin', 'super_admin');

    return is_string($role) ? $role : 'super_admin';
}

/**
 * The 1 to 8 May digest for one recipient, sent through the real action.
 *
 * @return array{html: string, text: string, body: string}
 */
function renderSearchDigest(string $email): array
{
    Notification::fake();

    SendDashboardReportDigestAction::run(
        [$email],
        CarbonImmutable::parse('2026-05-01 00:00:00'),
        CarbonImmutable::parse('2026-05-08 00:00:00'),
        90,
    );

    $mail = null;

    Notification::assertSentOnDemand(
        DashboardReportDigestNotification::class,
        function (DashboardReportDigestNotification $notification) use (&$mail): bool {
            $mail = $notification->toMail(new AnonymousNotifiable);

            return true;
        },
    );

    assert($mail instanceof MailMessage && is_array($mail->view));
    $html = (string) $mail->render();
    $text = (string) resolve(Mailer::class)->render(['text' => $mail->view['text']], $mail->viewData);

    return ['html' => $html, 'text' => $text, 'body' => html_entity_decode(strip_tags($html))];
}

/** One page's Search Console figures for the 28 days to the given end, against the 28 before. */
function searchPage(Site $site, string $url, int $clicks, int $previousClicks, int $impressions = 0, int $previousImpressions = 0, string $windowEnd = '2026-05-05'): void
{
    $end = CarbonImmutable::parse($windowEnd);

    SearchConsoleUrlMetric::query()->create([
        'site_id' => $site->getKey(),
        'url' => $url,
        'url_hash' => hash('sha256', $url),
        'window_start' => $end->subDays(27)->toDateString(),
        'window_end' => $end->toDateString(),
        'clicks' => $clicks,
        'previous_clicks' => $previousClicks,
        'impressions' => $impressions,
        'previous_impressions' => $previousImpressions,
        'click_delta' => $clicks - $previousClicks,
        'impression_delta' => $impressions - $previousImpressions,
    ]);
}

function searchQuery(Site $site, string $query, int $clicks, int $previousClicks, string $url = 'https://example.test/', string $windowEnd = '2026-05-05'): void
{
    $end = CarbonImmutable::parse($windowEnd);

    SearchConsoleQueryMetric::query()->create([
        'site_id' => $site->getKey(),
        'query' => $query,
        'query_hash' => hash('sha256', $query),
        'url' => $url,
        'url_hash' => hash('sha256', $url),
        'window_start' => $end->subDays(27)->toDateString(),
        'window_end' => $end->toDateString(),
        'clicks' => $clicks,
        'previous_clicks' => $previousClicks,
        'click_delta' => $clicks - $previousClicks,
    ]);
}

function notFound(?Site $site, string $url, int $hits, string $firstSeenAt, NotFoundOpportunityStatus $status = NotFoundOpportunityStatus::Open): void
{
    NotFoundOpportunity::query()->create([
        'site_id' => $site?->getKey(),
        'source_url' => $url,
        'source_hash' => hash('sha256', $url),
        'hit_count' => $hits,
        'first_seen_at' => CarbonImmutable::parse($firstSeenAt),
        'last_seen_at' => CarbonImmutable::parse($firstSeenAt),
        'status' => $status,
    ]);
}

it('shows Google Search clicks and impressions for the latest synced window, the top and fastest-growing queries and the pages losing clicks', function (): void {
    searchDigestAdminRoute('seo-suite/search-rankings', SearchRankingsPage::getRouteName(Filament::getPanel('admin')));
    $this->createUserWithRole(searchDigestSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();

    searchPage($site, 'https://example.test/pricing', 120, 80, 3000, 2000);
    searchPage($site, 'https://example.test/blog/old-post', 10, 50, 900, 1500);
    searchPage($site, 'https://example.test/about', 30, 45, 600, 500);
    // An older window of the same site is superseded by the latest one.
    searchPage($site, 'https://example.test/pricing', 999, 1, 99999, 1, '2026-04-28');

    // One query reached two pages, so its clicks are added together.
    searchQuery($site, 'capell cms', 60, 50, 'https://example.test/');
    searchQuery($site, 'capell cms', 20, 10, 'https://example.test/pricing');
    foreach (['headless cms' => [40, 38], 'laravel cms' => [30, 31], 'cms pricing' => [25, 5], 'page builder' => [22, 20], 'site search' => [21, 21], 'multisite cms' => [15, 1], 'cms demo' => [3, 4]] as $query => [$clicks, $previous]) {
        searchQuery($site, $query, $clicks, $previous);
    }

    $digest = renderSearchDigest('owner@example.test');

    expect($digest['body'])
        ->toMatch('/Apr 8, 2026\D+May 5, 2026/u')
        ->toMatch('/Clicks\s+160\s+↓ 15\s.*Impressions\s+4,500\s+↑ 500\s/su')
        ->not->toContain('99,999')
        // Top queries by clicks: five rows, most first.
        ->toMatch('/Top search queries.*capell cms\s+80\s+↑ 20\s.*headless cms\s+40\s.*laravel cms\s+30\s.*cms pricing\s+25\s.*page builder\s+22\s.*Fastest-growing/su')
        // Growing: those gaining most clicks that are not already in the top five.
        ->toMatch('/Fastest-growing search queries.*multisite cms\s+15\s+↑ 14\s/su')
        ->not->toContain('site search')
        ->not->toContain('cms demo')
        // The five pages that lost most, by path, busiest first.
        ->toMatch('/Pages losing search clicks.*\/about\s+30\s+↓ 15\s.*\/blog\/old-post\s+10\s+↓ 40\s/su')
        ->not->toContain('/pricing')
        ->and($digest['html'])->toContain('href="' . url('/admin/seo-suite/search-rankings'))
        ->and($digest['text'])->toContain('- Clicks: 160 (↓ 15)')
        // A row without a url is never a link.
        ->toContain("- capell cms: 80 (↑ 20)\n")
        ->and($digest['html'])->not->toMatch('/<a [^>]*>capell cms/');
});

it('escapes and breaks up a search query and a not-found address a visitor chose', function (): void {
    $this->createUserWithRole(searchDigestSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();
    searchPage($site, 'https://example.test/', 5, 1);
    searchQuery($site, '<b>win</b> at evil.example', 5, 1);
    notFound($site, '/login@evil.example/<i>x</i>', 4, '2026-05-03 09:00:00');

    $digest = renderSearchDigest('owner@example.test');

    expect($digest['html'])
        ->not->toContain('<b>win</b>')
        ->not->toContain('<i>x</i>')
        ->toContain('&lt;b&gt;win&lt;/b&gt; at evil<span>.</span>&#8288;example')
        ->toContain('/login@&#8288;evil<span>.</span>&#8288;example/&lt;i&gt;x&lt;/i&gt;')
        ->and($digest['text'])
        ->toContain("- <b>win</b> at evil.\u{2060}example: 5")
        ->toContain("- /login@\u{2060}evil.\u{2060}example/<i>x</i>: 4");
});

it('leaves out a site whose Search Console sync stopped more than two weeks before the week ended', function (): void {
    $this->createUserWithRole(searchDigestSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();
    searchPage($site, 'https://example.test/stale', 70, 10, 800, 100, '2026-04-20');
    searchQuery($site, 'stale query', 70, 10, windowEnd: '2026-04-20');

    $body = renderSearchDigest('owner@example.test')['body'];

    expect($body)
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_search_label'))
        ->not->toContain('stale query');
});

it('shows the URLs first seen returning not found this week, most hits first, with a link to turn them into redirects', function (): void {
    searchDigestAdminRoute('url-manager/not-found-opportunities');
    $this->createUserWithRole(searchDigestSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();

    notFound($site, '/old-pricing', 12, '2026-05-02 09:00:00');
    notFound($site, '/wp-login.php', 30, '2026-05-06 09:00:00');
    notFound($site, '/typo', 2, '2026-05-07 23:00:00');
    // Already handled, found only by SEO Suite's crawl with no visitor hits, or first seen last week.
    notFound($site, '/converted', 50, '2026-05-03 09:00:00', NotFoundOpportunityStatus::Converted);
    notFound($site, '/ignored', 40, '2026-05-03 09:00:00', NotFoundOpportunityStatus::Ignored);
    notFound($site, '/crawled-only', 0, '2026-05-03 09:00:00');
    notFound($site, '/last-week', 60, '2026-04-29 09:00:00');

    $digest = renderSearchDigest('owner@example.test');

    expect($digest['body'])
        // Five first seen this week, handled or not, against one last week.
        ->toMatch('/First seen this week\s+5\s+↑ 4\s/u')
        ->toMatch('/New not-found URLs \(hits\).*\/wp-login\.\x{2060}php\s+30\s+New\s.*\/old-pricing\s+12\s+New\s.*\/typo\s+2\s+New\s/su')
        ->not->toContain('/converted')
        ->not->toContain('/ignored')
        ->not->toContain('/crawled-only')
        ->not->toContain('/last-week')
        ->and($digest['html'])->toContain('href="' . url('/admin/url-manager/not-found-opportunities') . '"');

    // Each address links to the form that turns it into a redirect, in HTML and in plain text.
    $wpLogin = NotFoundOpportunity::query()->where('source_url', '/wp-login.php')->value('id');
    $convert = url('/admin/url-manager/not-found-opportunities') . '?' . http_build_query(['tableAction' => 'convert_to_redirect', 'tableActionRecord' => $wpLogin]);

    expect($digest['html'])
        ->toContain('<a href="' . e($convert) . '" style="color: #0f766e; text-decoration: underline;">/wp-login<span>.</span>&#8288;php</a>')
        ->and($digest['text'])
        ->toContain("- /wp-login.\u{2060}php: 30 (New) <" . $convert . ">\n");
});

it('links a row only to an admin web address it carries, never its label', function (): void {
    $format = new WeeklyDigestMailFormatter(plainText: false);
    $plain = new WeeklyDigestMailFormatter(plainText: true);
    $metric = new WeeklyDigestMetricData(3, 1);
    $unlinked = new WeeklyDigestRowData('https://evil.example', $metric);
    $script = new WeeklyDigestRowData('Click me', $metric, url: 'javascript:alert(1)');

    expect($format->linked($unlinked, e($unlinked->label)))->toBe('https://evil.example')
        ->and($plain->linkSuffix($unlinked))->toBe('')
        ->and($format->linked($script, 'Click me'))->toBe('Click me')
        ->and($plain->linkSuffix($script))->toBe('');
});

it('shows Google Search and not-found URLs only to people who may see them, from their own sites', function (): void {
    $north = Site::factory()->create();
    $south = Site::factory()->create();
    $this->createUser(['email' => 'mia@example.test'])->assignRoleForSite($north, 'digest_search_marketer');
    $this->createUser(['email' => 'will@example.test'])->assignRoleForSite($north, 'digest_search_writer');

    searchPage($north, 'https://north.test/', 40, 20, 500, 400);
    searchQuery($north, 'northern query', 40, 20);
    searchPage($south, 'https://south.test/', 900, 20, 9000, 400);
    searchQuery($south, 'southern query', 900, 20);
    notFound($north, '/north-missing', 3, '2026-05-03 09:00:00');
    notFound($south, '/south-missing', 9, '2026-05-03 09:00:00');
    // Install-wide addresses with no site are for people who work on every site.
    notFound(null, '/install-wide-missing', 7, '2026-05-03 09:00:00');

    $marketer = renderSearchDigest('mia@example.test')['body'];
    $writer = renderSearchDigest('will@example.test')['body'];

    expect($marketer)
        ->toMatch('/Clicks\s+40\s+↑ 20\s/u')
        ->toContain('northern query')
        ->toContain('/north-missing')
        ->not->toContain('southern query')
        ->not->toContain('/south-missing')
        ->not->toContain('/install-wide-missing')
        ->and($writer)
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_search_label'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_not_found_title'))
        ->not->toContain('northern query')
        ->not->toContain('/north-missing');
});

it('links a not-found URL to its redirect form only on sites where the recipient may make redirects', function (): void {
    searchDigestAdminRoute('url-manager/not-found-opportunities');
    Role::findOrCreate('digest_redirect_manager')->givePermissionTo(Permission::findOrCreate('Manage:NotFoundOpportunities'));
    $north = Site::factory()->create();
    $south = Site::factory()->create();
    $this->createUser(['email' => 'vic@example.test'])->assignRoleForSite($north, 'digest_search_marketer');
    $manager = $this->createUser(['email' => 'max@example.test']);
    $manager->assignRoleForSite($north, 'digest_redirect_manager');
    $manager->assignRoleForSite($south, 'digest_search_marketer');
    notFound($north, '/north-missing', 3, '2026-05-03 09:00:00');
    notFound($south, '/south-missing', 9, '2026-05-03 09:00:00');
    $convert = static fn (string $path): string => url('/admin/url-manager/not-found-opportunities') . '?' . http_build_query([
        'tableAction' => 'convert_to_redirect',
        'tableActionRecord' => NotFoundOpportunity::query()->where('source_url', $path)->value('id'),
    ]);

    $viewer = renderSearchDigest('vic@example.test');
    $managed = renderSearchDigest('max@example.test');

    // Viewing not-found URLs is not enough to open the redirect form, so the row is shown without a link.
    expect($viewer['body'])->toContain('/north-missing')
        ->and($viewer['html'])->not->toContain('tableAction=convert_to_redirect')
        ->and($viewer['text'])->not->toContain('tableAction=convert_to_redirect')
        ->and($managed['body'])->toContain('/north-missing')->toContain('/south-missing')
        ->and($managed['html'])
        ->toContain('<a href="' . e($convert('/north-missing')) . '"')
        ->not->toContain(e($convert('/south-missing')))
        ->and($managed['text'])
        ->toContain('<' . $convert('/north-missing') . '>')
        ->not->toContain($convert('/south-missing'));
});

it('leaves out both sections when SEO Suite and URL Manager are not installed', function (): void {
    CapellCore::forcePackageInstalled('capell-app/seo-suite', false);
    CapellCore::forcePackageInstalled('capell-app/url-manager', false);
    $this->createUserWithRole(searchDigestSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();
    searchPage($site, 'https://example.test/', 40, 20, 500, 400);
    searchQuery($site, 'capell cms', 40, 20);
    notFound($site, '/missing', 3, '2026-05-03 09:00:00');

    $body = renderSearchDigest('owner@example.test')['body'];

    expect($body)
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_search_label'))
        ->not->toContain('capell cms')
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_not_found_title'))
        ->not->toContain('/missing');
});
