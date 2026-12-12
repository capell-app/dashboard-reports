<?php

declare(strict_types=1);

use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\DashboardReports\Actions\Dashboard\SendDashboardReportDigestAction;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestMetricData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Capell\DashboardReports\Notifications\DashboardReportDigestNotification;
use Capell\DashboardReports\Tests\DashboardReportsWithSiblingsTestCase;
use Capell\Insights\Models\InsightsEvent;
use Capell\Insights\Models\InsightsVisit;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Mail\Mailer;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(DashboardReportsWithSiblingsTestCase::class, CreatesAdminUser::class);

function visualDigestSuperAdminRole(): string
{
    $role = config('capell.roles.super_admin', 'super_admin');

    return is_string($role) ? $role : 'super_admin';
}

beforeEach(function (): void {
    config()->set('permission.teams', true);
    resolve(PermissionRegistrar::class)->teams = true;
    Role::findOrCreate(visualDigestSuperAdminRole());
    Role::findOrCreate('digest_site_editor')->givePermissionTo(Permission::findOrCreate('View:InsightsPage'));
    Role::findOrCreate('digest_site_viewer');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-08 12:00:00'));
});

/**
 * The digest for Friday 1 May to Thursday 7 May 2026 (or the given week) for each recipient, sent
 * through the real action, as the HTML, the plain-text part and the HTML's
 * visible text.
 *
 * @param  list<string>  $emails
 * @return array<string, array{html: string, text: string, body: string}>
 */
function visualDigests(array $emails, string $from = '2026-05-01 00:00:00', string $to = '2026-05-08 00:00:00'): array
{
    Notification::fake();

    SendDashboardReportDigestAction::run($emails, CarbonImmutable::parse($from), CarbonImmutable::parse($to), 90);

    $digests = [];

    foreach ($emails as $email) {
        Notification::assertSentOnDemand(
            DashboardReportDigestNotification::class,
            function (DashboardReportDigestNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$digests): bool {
                if (($notifiable->routes['mail'] ?? null) !== $email) {
                    return false;
                }

                $mail = $notification->toMail($notifiable);
                assert(is_array($mail->view));
                $html = (string) $mail->render();

                $digests[$email] = [
                    'html' => $html,
                    'text' => (string) resolve(Mailer::class)->render(['text' => $mail->view['text']], $mail->viewData),
                    'body' => html_entity_decode(strip_tags($html)),
                ];

                return true;
            },
        );
    }

    return $digests;
}

/** @return array{html: string, text: string, body: string} */
function visualDigest(string $email, string $from = '2026-05-01 00:00:00', string $to = '2026-05-08 00:00:00'): array
{
    return visualDigests([$email], $from, $to)[$email];
}

/**
 * One visit on the given day, with its page views of one path.
 *
 * @param  array<string, mixed>  $visit
 */
function visualDigestVisit(?Site $site, string $at, array $visit = [], int $pageViews = 1, string $path = '/'): void
{
    $record = InsightsVisit::factory()->create([
        'site_id' => $site?->getKey(),
        'visitor_hash' => fake()->unique()->sha256(),
        'started_at' => CarbonImmutable::parse($at),
        ...$visit,
    ]);

    foreach (range(1, $pageViews) as $unused) {
        InsightsEvent::factory()->create([
            'visit_id' => $record->getKey(),
            'site_id' => $site?->getKey(),
            'url' => 'https://example.test' . $path,
            'path' => $path,
            'occurred_at' => CarbonImmutable::parse($at),
        ]);
    }
}

/**
 * @param  array<string, mixed>  $visit
 */
function visualDigestVisits(?Site $site, string $at, int $count, array $visit = [], string $path = '/'): void
{
    foreach (range(1, $count) as $unused) {
        visualDigestVisit($site, $at, $visit, path: $path);
    }
}

it('shows the headline badges with a green pill for a figure that grew and a red one for a figure that fell', function (): void {
    $owner = $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    // Visits 3 against 2; page views 3 against 6.
    visualDigestVisits(null, '2026-05-04 09:00:00', 3);
    visualDigestVisit(null, '2026-04-27 09:00:00', pageViews: 3);
    visualDigestVisit(null, '2026-04-28 09:00:00', pageViews: 3);

    Page::factory()->published(CarbonImmutable::parse('2026-05-04 09:00:00'))->create([
        'updated_at' => CarbonImmutable::parse('2026-05-04 09:00:00'),
        'updated_by' => $owner->getKey(),
    ]);

    $digest = visualDigest('owner@example.test');

    expect($digest['html'])
        ->toMatch('/>Visits<\/div>\s*<div class="dg-value"[^>]*>3<\/div>\s*<span style="[^"]*background-color: #ecfdf5; color: #15803d;">↑ 1<\/span>/u')
        ->toMatch('/>Page views<\/div>\s*<div class="dg-value"[^>]*>3<\/div>\s*<span style="[^"]*background-color: #fef2f2; color: #b91c1c;">↓ 3<\/span>/u')
        ->toMatch('/>Pages published<\/div>\s*<div class="dg-value"[^>]*>1<\/div>\s*<span style="[^"]*color: #15803d;">New<\/span>/u')
        ->and($digest['body'])
        ->toMatch('/Visits\s+3\s+↑ 1\s+Page views\s+3\s+↓ 3\s+Pages published\s+1\s+New\s+Pages edited\s+1\s+New\s+Arrows compare with last week\./u')
        ->toContain('Visits were up 50% on last week');
});

it('draws visits by day against last week, scaled to the busiest day, and names that day', function (): void {
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    visualDigestVisits(null, '2026-05-04 09:00:00', 4);
    visualDigestVisits(null, '2026-05-07 09:00:00', 2);
    visualDigestVisits(null, '2026-04-27 09:00:00', 1);

    $digest = visualDigest('owner@example.test');

    expect($digest['html'])
        ->toContain('data-digest-chart="visits-by-day"')
        ->toContain('height: 110px; background-color: #0f766e')
        ->toContain('height: 55px; background-color: #0f766e')
        ->toContain('height: 28px; background-color: #cbd5e1')
        // Outlook ignores the height of a div, so each bar is a sized, coloured table cell.
        ->toContain('height="110" bgcolor="#0f766e"')
        ->toContain('height="28" bgcolor="#cbd5e1"')
        // A table cell is never shorter than its line height in Outlook, so the line height matches the bar.
        ->toContain('height: 110px; background-color: #0f766e; border-radius: 3px 3px 0 0; font-size: 1px; mso-line-height-rule: exactly; line-height: 110px;')
        ->toContain('height: 28px; background-color: #cbd5e1; border-radius: 3px 3px 0 0; font-size: 1px; mso-line-height-rule: exactly; line-height: 28px;')
        ->and($digest['body'])
        ->toContain('Visits were up 500% on last week, and Monday was your busiest day.')
        ->toMatch('/Fri\s+0\s+Sat\s+0\s+Sun\s+0\s+Mon\s+4\s+Tue\s+0\s+Wed\s+0\s+Thu\s+2\s/u')
        ->and($digest['text'])
        ->toContain('This week: Fri 0, Sat 0, Sun 0, Mon 4, Tue 0, Wed 0, Thu 2')
        ->toContain('Last week: Fri 0, Sat 0, Sun 0, Mon 1, Tue 0, Wed 0, Thu 0');
});

it('draws all seven days of a week in which the clocks go back', function (): void {
    config()->set('app.timezone', 'Europe/London');
    date_default_timezone_set('Europe/London');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-26 12:00:00'));

    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    // British Summer Time ends on Sunday 25 October 2026, so this week is 169 hours long.
    visualDigestVisit(null, '2026-10-19 09:00:00');
    visualDigestVisits(null, '2026-10-25 12:00:00', 2);
    visualDigestVisit(null, '2026-10-12 09:00:00');

    $digest = visualDigest('owner@example.test', '2026-10-19 00:00:00', '2026-10-26 00:00:00');

    expect($digest['html'])->toContain('data-digest-chart="visits-by-day"')
        ->and($digest['text'])
        ->toContain('This week: Mon 1, Tue 0, Wed 0, Thu 0, Fri 0, Sat 0, Sun 2')
        ->toContain('Last week: Mon 1, Tue 0, Wed 0, Thu 0, Fri 0, Sat 0, Sun 0');
});

it('leaves the chart out when Insights recorded no visits', function (): void {
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    $digest = visualDigest('owner@example.test');

    expect($digest['html'])->not->toContain('data-digest-chart')
        ->not->toContain('data-digest-panel="countries-devices"')
        ->and($digest['body'])->not->toContain(__('capell-dashboard-reports::dashboard.digest_chart_title'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_audience_title'))
        ->and($digest['text'])->not->toContain(__('capell-dashboard-reports::dashboard.digest_chart_title'));
});

it('lists the pages growing fastest by their rise on last week, leaving out any already in most viewed', function (): void {
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    foreach ([
        '/pricing' => [9, 8],
        '/docs' => [8, 2],
        '/about' => [7, 7],
        '/contact' => [6, 6],
        '/team' => [5, 5],
        '/blog/launch' => [4, 0],
        '/careers' => [3, 1],
        '/faq' => [2, 2],
    ] as $path => [$thisWeek, $lastWeek]) {
        visualDigestVisit(null, '2026-05-04 09:00:00', pageViews: $thisWeek, path: $path);

        if ($lastWeek > 0) {
            visualDigestVisit(null, '2026-04-27 09:00:00', pageViews: $lastWeek, path: $path);
        }
    }

    $digest = visualDigest('owner@example.test');

    // /docs rose most, but it is already the second most viewed page.
    expect($digest['body'])->toMatch('/Growing fastest\s+\/blog\/launch\s+New\s+\/careers\s+↑ 2\s+Most viewed\s+'
        . '\/pricing\s+9\s+↑ 1\s+\/docs\s+8\s+↑ 6\s+\/about\s+7\s+–\s+\/contact\s+6\s+–\s+\/team\s+5\s+–\s/u')
        ->and($digest['text'])
        ->toContain("Growing fastest:\n- /blog/launch: New\n- /careers: ↑ 2\nMost viewed:\n- /pricing: 9 (↑ 1)");
});

it('breaks up a recorded page path that looks like a web address in most viewed and growing fastest', function (): void {
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    // Insights records whatever path a visitor requested, with no page title when no page has that address.
    foreach ([
        '/casino.example.com' => [9, 0],
        '/a' => [8, 8],
        '/b' => [7, 7],
        '/c' => [6, 6],
        '/d' => [5, 5],
        '/deals.example.net' => [4, 1],
    ] as $path => [$thisWeek, $lastWeek]) {
        visualDigestVisit(null, '2026-05-04 09:00:00', pageViews: $thisWeek, path: $path);

        if ($lastWeek > 0) {
            visualDigestVisit(null, '2026-04-27 09:00:00', pageViews: $lastWeek, path: $path);
        }
    }

    $digest = visualDigest('owner@example.test');

    foreach (['html', 'body', 'text'] as $part) {
        expect($digest[$part])
            ->not->toContain('casino.example.com')
            ->not->toContain('deals.example.net');
    }

    expect(str_replace("\u{2060}", '', $digest['body']))->toMatch('/Growing fastest\s+\/deals\.example\.net\s+↑ 3\s+Most viewed\s+\/casino\.example\.com\s+9\s+New\s/u')
        ->and(str_replace("\u{2060}", '', $digest['text']))
        ->toContain("Growing fastest:\n- /deals.example.net: ↑ 3\nMost viewed:\n- /casino.example.com: 9 (New)")
        ->and($digest['html'])->toContain('/casino<span>.</span>&#8288;example<span>.</span>&#8288;com');
});

it('leaves growing fastest out when every page that grew is already in most viewed', function (): void {
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    visualDigestVisit(null, '2026-05-04 09:00:00', pageViews: 3, path: '/pricing');
    visualDigestVisit(null, '2026-05-04 09:00:00', pageViews: 2, path: '/docs');
    visualDigestVisit(null, '2026-04-27 09:00:00', pageViews: 1, path: '/docs');

    $digest = visualDigest('owner@example.test');

    expect($digest['body'])->toMatch('/Most viewed\s+\/pricing\s+3\s+New\s+\/docs\s+2\s+↑ 1\s/u')
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_content_growing'))
        ->and($digest['text'])->not->toContain(__('capell-dashboard-reports::dashboard.digest_content_growing'));
});

it("groups visit sources under readable names with their share and never shows a referrer's address", function (): void {
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    visualDigestVisits(null, '2026-05-04 09:00:00', 3, ['referrer_url' => 'https://www.google.co.uk/search?q=secret+term']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 2);
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['referrer_url' => 'https://news.example.org/private/path?token=abc']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 2, ['utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'spring-sale']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['utm_source' => 'google', 'utm_medium' => 'cpc']);
    visualDigestVisits(null, '2026-04-27 09:00:00', 1, ['referrer_url' => 'https://www.google.com/']);

    $digest = visualDigest('owner@example.test');

    expect($digest['body'])
        ->toMatch('/How people found you\s+.*?\s+Google search\s+3\s+33%\s+↑ 2\s+Campaign: spring-sale\s+2\s+22%\s+New\s+Direct\s+2\s+22%\s+New\s+Google ads\s+1\s+11%\s+New\s+Other websites\s+1\s+11%\s+New\s/su')
        ->not->toContain('news.example.org')
        ->not->toContain('secret')
        ->not->toContain('private/path')
        ->not->toContain('token=abc')
        ->and($digest['html'])->toContain('width="33%"')
        ->and($digest['text'])->toContain('- Google search: 3, 33% (↑ 2)')
        ->not->toContain('news.example.org');
});

it('never names a website or UTM source it does not recognise, and breaks up a campaign that looks like an address', function (): void {
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    visualDigestVisits(null, '2026-05-04 09:00:00', 2, ['referrer_url' => 'https://cheap-pills.example.biz/landing']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['utm_source' => 'visit-casino.example.com']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['utm_source' => 'newsletter', 'utm_campaign' => 'win.big@spam.example.net']);

    $digest = visualDigest('owner@example.test');

    foreach (['html', 'body', 'text'] as $part) {
        expect($digest[$part])
            ->not->toContain('cheap-pills')
            ->not->toContain('example.biz')
            ->not->toContain('visit-casino')
            ->not->toContain('example.com')
            ->not->toContain('spam.example.net')
            ->not->toContain('big@spam');
    }

    expect($digest['body'])->toMatch('/Other websites\s+3\s+75%\s+New\s/u')
        ->and(str_replace("\u{2060}", '', $digest['body']))->toContain('Campaign: win.big@spam.example.net')
        ->and(str_replace("\u{2060}", '', $digest['text']))->toContain('- Campaign: win.big@spam.example.net: 1, 25% (New)')
        ->and($digest['html'])->toContain('win<span>.</span>&#8288;big@&#8288;spam<span>.</span>&#8288;example');
});

it("counts Facebook under one name however it arrives, webmail as Email, Google News apart from Google search and Yahoo's redirect host as Yahoo search", function (): void {
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['utm_source' => 'facebook', 'utm_medium' => 'social']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['referrer_url' => 'https://l.facebook.com/l.php?u=somewhere']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['referrer_url' => 'https://m.facebook.com/']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 2, ['referrer_url' => 'https://mail.google.com/mail/u/0/']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['referrer_url' => 'https://mail.yahoo.com/']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['referrer_url' => 'https://news.google.com/']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['referrer_url' => 'https://www.google.de/']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['referrer_url' => 'https://r.search.yahoo.com/_ylt=abc/RU=x']);

    $digest = visualDigest('owner@example.test');

    expect($digest['body'])
        ->toMatch('/Email\s+3\s+33%\s+New\s+Facebook\s+3\s+33%\s+New\s+Google News\s+1\s+11%\s+New\s+Google search\s+1\s+11%\s+New\s+Yahoo search\s+1\s+11%\s+New\s/u')
        ->not->toContain('facebook.com')
        ->not->toContain('mail.google')
        ->not->toContain('mail.yahoo')
        ->not->toContain('r.search.yahoo');
});

it('shows the countries and devices visits came from, with their share and change on last week, leaving out unknown ones', function (): void {
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    visualDigestVisits(null, '2026-05-04 09:00:00', 3, ['country_code' => 'GB', 'device_type' => 'mobile']);
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['country_code' => 'DE', 'device_type' => 'desktop']);
    // No known country or device, and a stored code that is not a country code: neither is listed.
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['country_code' => null, 'device_type' => null]);
    visualDigestVisits(null, '2026-05-04 09:00:00', 1, ['country_code' => 'Z9', 'device_type' => null]);
    visualDigestVisits(null, '2026-04-27 09:00:00', 1, ['country_code' => 'GB', 'device_type' => 'mobile']);

    $digest = visualDigest('owner@example.test');

    expect($digest['html'])
        ->toContain('data-digest-panel="countries-devices"')
        ->toContain('width="75%" height="6" bgcolor="#0f766e"')
        ->not->toContain('Z9')
        ->and($digest['body'])
        ->toMatch('/Countries and devices\s+.*?\s+Countries\s+United Kingdom\s+3\s+75%\s+↑ 2\s+Germany\s+1\s+25%\s+New\s+'
            . 'Devices\s+Mobile\s+3\s+75%\s+↑ 2\s+Desktop\s+1\s+25%\s+New\s/su')
        ->not->toContain('Tablet')
        ->and($digest['text'])
        ->toContain("Countries and devices\nCountries:\n- United Kingdom: 3, 75% (↑ 2)\n- Germany: 1, 25% (New)\nDevices:\n- Mobile: 3, 75% (↑ 2)\n- Desktop: 1, 25% (New)")
        ->not->toContain('Z9');
});

it('keeps every Insights panel to the sites a recipient may open Insights on and from a recipient who may not', function (): void {
    $north = Site::factory()->create();
    $south = Site::factory()->create();

    $this->createUser(['email' => 'nora@example.test'])->assignRoleForSite($north, 'digest_site_editor');
    $this->createUser(['email' => 'vic@example.test'])->assignRoleForSite($north, 'digest_site_viewer');

    visualDigestVisits($north, '2026-05-04 09:00:00', 2, ['referrer_url' => 'https://www.google.com/', 'country_code' => 'GB'], '/north-news');
    visualDigestVisits($south, '2026-05-05 09:00:00', 5, ['referrer_url' => 'https://www.bing.com/', 'country_code' => 'FR'], '/south-news');

    $digests = visualDigests(['nora@example.test', 'vic@example.test']);

    expect($digests['nora@example.test']['body'])
        ->toMatch('/Visits\s+2\s+New\s+Page views\s+2\s+New\s/u')
        ->toMatch('/Mon\s+2\s+Tue\s+0\s/u')
        ->toMatch('/Google search\s+2\s+100%/u')
        ->toContain('/north-news')
        ->toMatch('/United Kingdom\s+2\s+100%/u')
        ->not->toContain('France')
        ->not->toContain('Bing')
        ->not->toContain('south-news')
        ->and($digests['vic@example.test']['html'])->not->toContain('data-digest-chart')
        ->and($digests['vic@example.test']['body'])
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_badge_visits'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_badge_page_views'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_content_title'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_sources_title'))
        ->not->toContain('Google')
        ->not->toContain('United Kingdom')
        ->not->toContain('north-news')
        ->and($digests['vic@example.test']['text'])
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_badge_visits'))
        ->not->toContain('north-news');
});

it('leaves out a waiting tile with nothing in it, and the whole row when nothing is waiting', function (): void {
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'later@example.test']);

    Page::factory()->count(2)->create([
        'visible_from' => CarbonImmutable::parse('2026-05-12 09:00:00'),
        'updated_at' => CarbonImmutable::parse('2026-04-01 09:00:00'),
    ]);

    $scheduledOnly = visualDigest('owner@example.test');

    Page::query()->delete();

    $nothingWaiting = visualDigest('later@example.test');

    expect($scheduledOnly['body'])
        ->toContain(__('capell-dashboard-reports::dashboard.digest_section_waiting'))
        ->toMatch('/2\s+Scheduled\s/u')
        ->not->toMatch('/0\s+Drafts?\s/u')
        ->not->toMatch('/0\s+In review\s/u')
        ->and($nothingWaiting['body'])->not->toContain(__('capell-dashboard-reports::dashboard.digest_section_waiting'))
        ->and($nothingWaiting['text'])->not->toContain(__('capell-dashboard-reports::dashboard.digest_section_waiting'));
});

it("names the recipient's one site in the header, escaped, and the application for a recipient across several sites", function (): void {
    config()->set('app.name', 'Acme Admin');

    $north = Site::factory()->create(['name' => 'North & <Shop>']);
    Site::factory()->create(['name' => 'South']);

    $this->createUser(['email' => 'nora@example.test'])->assignRoleForSite($north, 'digest_site_viewer');
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    $digests = visualDigests(['nora@example.test', 'owner@example.test']);

    expect($digests['nora@example.test']['html'])
        ->toContain('Weekly digest · North &amp; &lt;Shop&gt; · May 1, 2026 to May 7, 2026')
        ->not->toContain('<Shop>')
        ->and($digests['nora@example.test']['text'])->toContain('Weekly digest · North & <Shop> · May 1, 2026 to May 7, 2026')
        ->and($digests['owner@example.test']['html'])->toContain('Weekly digest · Acme Admin · May 1, 2026 to May 7, 2026')
        ->and($digests['owner@example.test']['text'])->toContain('Weekly digest · Acme Admin · May 1, 2026');
});

it('shows a package table of figures as tiles, any rows past the fourth as a list, and a ranked table as a list', function (): void {
    $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    $section = new class implements WeeklyDigestSection
    {
        public function key(): string
        {
            return 'visual-test';
        }

        public function label(): string
        {
            return 'Visual test';
        }

        public function package(): string
        {
            return 'capell-app/dashboard-reports';
        }

        public function enabledByDefault(): bool
        {
            return true;
        }

        public function allows(Authenticatable $actor): bool
        {
            return true;
        }

        /**
         * @param  list<int>|null  $siteIds
         * @return list<WeeklyDigestTableData>
         */
        public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
        {
            /** @param array<string, array{int, int}> $figures */
            $rows = static fn (array $figures): array => array_map(
                static fn (string $label, array $metric): WeeklyDigestRowData => new WeeklyDigestRowData($label, new WeeklyDigestMetricData(...$metric)),
                array_keys($figures),
                $figures,
            );

            return [
                new WeeklyDigestTableData('figures', 'Figures', 'Figure', $rows(['First' => [1, 0], 'Second' => [2, 1], 'Third' => [3, 5], 'Fourth' => [4, 4], 'Fifth' => [5, 1], 'Sixth' => [6, 1]]), viewAllUrl: 'https://admin.example.test/figures'),
                new WeeklyDigestTableData('ranked', 'Top things', 'Thing', $rows(['Alpha' => [3, 1], 'Bravo' => [2, 0]]), ranked: true),
            ];
        }
    };

    app()->instance('visual-digest-test-section', $section);
    app()->tag(['visual-digest-test-section'], WeeklyDigestSection::TAG);

    $digest = visualDigest('owner@example.test');

    expect(substr_count($digest['html'], 'class="dg-tile"'))->toBe(4)
        ->and($digest['html'])
        ->toMatch('/>First<\/div>\s*<div class="dg-value"[^>]*>1<\/div>/u')
        ->toMatch('/>Fourth<\/div>\s*<div class="dg-value"[^>]*>4<\/div>/u')
        ->toMatch('/<td style="padding: 9px 0;[^"]*">\s*<div[^>]*>Fifth<\/div>/u')
        ->toMatch('/<td style="padding: 9px 0;[^"]*">\s*<div[^>]*>Alpha<\/div>/u')
        ->toContain('href="https://admin.example.test/figures"')
        ->not->toContain('Sixth')
        ->and($digest['body'])
        ->toMatch('/Figures\s+First\s+1\s+New\s+Second\s+2\s+↑ 1\s+Third\s+3\s+↓ 2\s+Fourth\s+4\s+–\s+Fifth\s+5\s+↑ 4\s+View all\s+Top things\s+Alpha\s+3\s+↑ 2\s+Bravo\s+2\s+New\s/u')
        ->toContain(__('capell-dashboard-reports::dashboard.digest_arrows_hint'))
        ->and($digest['text'])
        ->toContain("Figures\n- First: 1 (New)\n- Second: 2 (↑ 1)\n- Third: 3 (↓ 2)\n- Fourth: 4 (–)\n- Fifth: 5 (↑ 4)\nView all: https://admin.example.test/figures");
});

it("sends a plain-text part with every panel's figures and no markup or escapes", function (): void {
    $owner = $this->createUserWithRole(visualDigestSuperAdminRole(), ['email' => 'owner@example.test', 'name' => 'Ben & Jerry [Admin]']);

    visualDigestVisits(null, '2026-05-04 09:00:00', 2, ['referrer_url' => 'https://duckduckgo.com/'], '/tea-&-cake');
    visualDigestVisits(null, '2026-04-27 09:00:00', 1);

    Page::factory()->published(CarbonImmutable::parse('2026-05-04 09:00:00'))->create([
        'updated_at' => CarbonImmutable::parse('2026-05-04 09:00:00'),
        'updated_by' => $owner->getKey(),
    ]);

    $text = visualDigest('owner@example.test')['text'];

    expect($text)
        ->toContain('Visits were up 100% on last week, and Monday was your busiest day.')
        ->toContain('- Visits: 2 (↑ 1)')
        ->toContain('- Pages published: 1 (New)')
        ->toContain('This week: Fri 0, Sat 0, Sun 0, Mon 2, Tue 0, Wed 0, Thu 0')
        ->toContain('- /tea-&-cake: 2 (New)')
        ->toContain('- DuckDuckGo search: 2, 100% (New)')
        ->toContain('- Ben & Jerry [Admin]: edited 1 page')
        ->toContain(__('capell-dashboard-reports::dashboard.digest_footer_button') . ': ')
        ->toContain(__('capell-dashboard-reports::dashboard.digest_footer_reason'))
        ->not->toContain('<')
        ->not->toContain('&amp;')
        ->not->toContain('\\[');
});
