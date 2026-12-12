<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Page;
use Capell\Core\Models\PageUrl;
use Capell\Core\Models\Site;
use Capell\DashboardReports\Actions\Dashboard\SendDashboardReportDigestAction;
use Capell\DashboardReports\Bridges\Insights\DashboardReportsInsightsBridge;
use Capell\DashboardReports\Bridges\PublishingStudio\DashboardReportsPublishingStudioBridge;
use Capell\DashboardReports\Notifications\DashboardReportDigestNotification;
use Capell\DashboardReports\Tests\DashboardReportsWithSiblingsTestCase;
use Capell\Insights\Actions\RebuildInsightsDailyRollupsAction;
use Capell\Insights\Models\InsightsDailyRollup;
use Capell\Insights\Models\InsightsEvent;
use Capell\Insights\Models\InsightsVisit;
use Capell\PublishingStudio\Models\Workspace;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailer;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(DashboardReportsWithSiblingsTestCase::class, CreatesAdminUser::class);

function optionalSectionsSuperAdminRole(): string
{
    $role = config('capell.roles.super_admin', 'super_admin');

    return is_string($role) ? $role : 'super_admin';
}

beforeEach(function (): void {
    config()->set('permission.teams', true);
    resolve(PermissionRegistrar::class)->teams = true;
    Role::findOrCreate(optionalSectionsSuperAdminRole());
    Role::findOrCreate('digest_site_editor')->givePermissionTo(Permission::findOrCreate('View:InsightsPage'));
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-08 12:00:00'));
});

/** The 1 to 8 May digest for one recipient, as the plain text of the email. */
function renderOptionalSectionsDigest(string $email): string
{
    Notification::fake();

    SendDashboardReportDigestAction::run(
        [$email],
        CarbonImmutable::parse('2026-05-01 00:00:00'),
        CarbonImmutable::parse('2026-05-08 00:00:00'),
        90,
    );

    $rendered = '';

    Notification::assertSentOnDemand(
        DashboardReportDigestNotification::class,
        function (DashboardReportDigestNotification $notification) use (&$rendered): bool {
            $rendered = html_entity_decode(strip_tags((string) $notification->toMail(new AnonymousNotifiable)->render()));

            return true;
        },
    );

    return $rendered;
}

function optionalSectionsVisits(?Site $site, string $day, int $count): void
{
    foreach (range(1, $count) as $unused) {
        $visit = InsightsVisit::factory()->create([
            'site_id' => $site?->getKey(),
            'visitor_hash' => fake()->unique()->sha256(),
            'started_at' => CarbonImmutable::parse($day),
        ]);

        InsightsEvent::factory()->create([
            'visit_id' => $visit->getKey(),
            'site_id' => $site?->getKey(),
            'occurred_at' => CarbonImmutable::parse($day),
        ]);
    }
}

/** Page views of one URL on one day, each in its own visit. */
function optionalSectionsPageViews(?Site $site, string $path, string $day, int $count, string $host = 'https://example.test'): void
{
    foreach (range(1, $count) as $unused) {
        $visit = InsightsVisit::factory()->create([
            'site_id' => $site?->getKey(),
            'visitor_hash' => fake()->unique()->sha256(),
            'started_at' => CarbonImmutable::parse($day),
        ]);

        InsightsEvent::factory()->create([
            'visit_id' => $visit->getKey(),
            'site_id' => $site?->getKey(),
            'url' => $host . $path,
            'path' => $path,
            'occurred_at' => CarbonImmutable::parse($day),
        ]);
    }
}

function optionalSectionsWorkspace(Site $site, string $state): void
{
    $workspace = Workspace::factory()->{$state}()->create();

    Page::factory()->create([
        'site_id' => $site->getKey(),
        'workspace_id' => $workspace->getKey(),
    ]);
}

it('counts the workspaces in review for a recipient who sees every site', function (): void {
    $this->createUserWithRole(optionalSectionsSuperAdminRole(), ['email' => 'owner@example.test']);

    Workspace::factory()->inReview()->count(2)->create();
    Workspace::factory()->open()->create();
    Workspace::factory()->approved()->create();

    expect(renderOptionalSectionsDigest('owner@example.test'))->toMatch('/2\s+In review\s/u');
});

it("counts only the workspaces in review that hold a page on the recipient's sites", function (): void {
    $northSite = Site::factory()->create();
    $southSite = Site::factory()->create();

    $this->createUser(['email' => 'nora@example.test'])->assignRoleForSite($northSite, 'digest_site_editor');

    optionalSectionsWorkspace($northSite, 'inReview');
    optionalSectionsWorkspace($southSite, 'inReview');
    optionalSectionsWorkspace($southSite, 'inReview');
    optionalSectionsWorkspace($northSite, 'open');

    expect(renderOptionalSectionsDigest('nora@example.test'))->toMatch('/1\s+In review\s/u');
});

it('shows visits this week against last week when Insights has traffic', function (): void {
    $this->createUserWithRole(optionalSectionsSuperAdminRole(), ['email' => 'owner@example.test']);

    optionalSectionsVisits(null, '2026-05-04 09:00:00', 5);
    optionalSectionsVisits(null, '2026-04-27 09:00:00', 3);

    expect(renderOptionalSectionsDigest('owner@example.test'))->toMatch('/Visits\s+5\s+↑ 2\s/u')
        ->toContain('Visits were up 67% on last week');
});

it('leaves the visits section out when Insights has recorded nothing', function (): void {
    $this->createUserWithRole(optionalSectionsSuperAdminRole(), ['email' => 'owner@example.test']);

    expect(renderOptionalSectionsDigest('owner@example.test'))->not->toContain(__('capell-dashboard-reports::dashboard.digest_badge_visits'));
});

it('shows a recipient limited to some sites only the visits on those sites', function (): void {
    $northSite = Site::factory()->create();
    $southSite = Site::factory()->create();

    $this->createUser(['email' => 'nora@example.test'])->assignRoleForSite($northSite, 'digest_site_editor');

    optionalSectionsVisits($northSite, '2026-05-04 09:00:00', 2);
    optionalSectionsVisits($southSite, '2026-05-04 09:00:00', 7);

    expect(renderOptionalSectionsDigest('nora@example.test'))
        ->toMatch('/Visits\s+2\s+New\s/u')
        ->not->toMatch('/Visits\s+9\s/u')
        ->not->toMatch('/Visits\s+7\s/u');
});

it('leaves the visits out for a recipient who may not open Insights', function (): void {
    $northSite = Site::factory()->create();

    Role::findOrCreate('digest_site_viewer');
    $this->createUser(['email' => 'vic@example.test'])->assignRoleForSite($northSite, 'digest_site_viewer');

    optionalSectionsVisits($northSite, '2026-05-04 09:00:00', 4);

    expect(renderOptionalSectionsDigest('vic@example.test'))->not->toContain(__('capell-dashboard-reports::dashboard.digest_badge_visits'));
});

it("decides the visits section by each recipient's own Insights permission when two share a site", function (): void {
    $site = Site::factory()->create();

    Role::findOrCreate('digest_site_viewer');
    $this->createUser(['email' => 'vic@example.test'])->assignRoleForSite($site, 'digest_site_viewer');
    $this->createUser(['email' => 'nora@example.test'])->assignRoleForSite($site, 'digest_site_editor');

    optionalSectionsVisits($site, '2026-05-04 09:00:00', 4);

    Notification::fake();

    SendDashboardReportDigestAction::run(
        ['vic@example.test', 'nora@example.test'],
        CarbonImmutable::parse('2026-05-01 00:00:00'),
        CarbonImmutable::parse('2026-05-08 00:00:00'),
        90,
    );

    $bodies = [];

    foreach (['vic@example.test', 'nora@example.test'] as $email) {
        Notification::assertSentOnDemand(
            DashboardReportDigestNotification::class,
            function (DashboardReportDigestNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$bodies): bool {
                if (($notifiable->routes['mail'] ?? null) !== $email) {
                    return false;
                }

                $bodies[$email] = html_entity_decode(strip_tags((string) $notification->toMail($notifiable)->render()));

                return true;
            },
        );
    }

    expect($bodies['vic@example.test'])->not->toContain(__('capell-dashboard-reports::dashboard.digest_badge_visits'))
        ->and($bodies['nora@example.test'])->toMatch('/Visits\s+4\s+New\s/u');
});

it('returns nothing from either bridge when the package is not installed', function (): void {
    CapellCore::forcePackageInstalled('capell-app/insights', false);
    CapellCore::forcePackageInstalled('capell-app/publishing-studio', false);

    $owner = $this->createUserWithRole(optionalSectionsSuperAdminRole(), ['email' => 'owner@example.test']);

    Workspace::factory()->inReview()->create();
    optionalSectionsVisits(null, '2026-05-04 09:00:00', 3);
    optionalSectionsPageViews(null, '/pricing', '2026-05-04 09:00:00', 3);

    expect(DashboardReportsPublishingStudioBridge::workspacesInReview(null))->toBeNull()
        ->and(DashboardReportsInsightsBridge::digest($owner, null, CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-05-08')))->toBeNull()
        ->and(renderOptionalSectionsDigest('owner@example.test'))
        ->not->toContain('in review')
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_badge_visits'))
        ->not->toContain('/pricing');
});

it('shows fewer visits than last week as a down arrow and the count', function (): void {
    $this->createUserWithRole(optionalSectionsSuperAdminRole(), ['email' => 'owner@example.test']);

    optionalSectionsVisits(null, '2026-05-04 09:00:00', 2);
    optionalSectionsVisits(null, '2026-04-27 09:00:00', 5);

    expect(renderOptionalSectionsDigest('owner@example.test'))->toMatch('/Visits\s+2\s+↓ 3\s/u');
});

it('shows the same visits as last week as a dash with no arrow', function (): void {
    $this->createUserWithRole(optionalSectionsSuperAdminRole(), ['email' => 'owner@example.test']);

    optionalSectionsVisits(null, '2026-05-04 09:00:00', 3);
    optionalSectionsVisits(null, '2026-04-27 09:00:00', 3);

    expect(renderOptionalSectionsDigest('owner@example.test'))
        ->toMatch('/Visits\s+3\s+–\s/u')
        ->toContain('Visits were level with last week')
        ->not->toContain('↑')
        ->not->toContain('↓')
        ->not->toContain('same as last week');
});

it('lists the five most viewed URLs this week, each with its change against last week', function (): void {
    $this->createUserWithRole(optionalSectionsSuperAdminRole(), ['email' => 'owner@example.test']);

    optionalSectionsPageViews(null, '/pricing', '2026-05-04 09:00:00', 9);
    optionalSectionsPageViews(null, '/pricing', '2026-04-27 09:00:00', 4);
    optionalSectionsPageViews(null, '/blog/launch', '2026-05-05 09:00:00', 7);
    optionalSectionsPageViews(null, '/about', '2026-05-03 09:00:00', 5);
    optionalSectionsPageViews(null, '/about', '2026-04-28 09:00:00', 8);
    optionalSectionsPageViews(null, '/contact', '2026-05-06 09:00:00', 4);
    optionalSectionsPageViews(null, '/contact', '2026-04-29 09:00:00', 4);
    optionalSectionsPageViews(null, '/docs', '2026-05-02 09:00:00', 3);
    optionalSectionsPageViews(null, '/careers', '2026-05-02 09:00:00', 2);
    // Busy last week but outside the top five this week.
    optionalSectionsPageViews(null, '/careers', '2026-04-30 09:00:00', 20);

    $body = renderOptionalSectionsDigest('owner@example.test');

    expect($body)
        ->toMatch('/' . preg_quote(__('capell-dashboard-reports::dashboard.digest_content_most_viewed'), '/') . '\s+\/pricing\s+9\s+↑ 5\s.*\/blog\/launch\s+7\s+New\s.*\/about\s+5\s+↓ 3\s.*\/contact\s+4\s+–\s.*\/docs\s+3\s+New\s/su')
        ->not->toContain('/careers');
});

it('lists only the URLs on the sites a site-limited recipient may open Insights on', function (): void {
    $northSite = Site::factory()->create();
    $southSite = Site::factory()->create();

    $this->createUser(['email' => 'nora@example.test'])->assignRoleForSite($northSite, 'digest_site_editor');

    optionalSectionsPageViews($northSite, '/north-news', '2026-05-04 09:00:00', 2);
    optionalSectionsPageViews($southSite, '/south-news', '2026-05-04 09:00:00', 6);

    expect(renderOptionalSectionsDigest('nora@example.test'))
        ->toContain('/north-news')
        ->not->toContain('south-news');
});

it('lists no URLs for a recipient who may not open Insights, even when a colleague on the same site sees them', function (): void {
    $site = Site::factory()->create();

    Role::findOrCreate('digest_site_viewer');
    $this->createUser(['email' => 'nora@example.test'])->assignRoleForSite($site, 'digest_site_editor');
    $this->createUser(['email' => 'vic@example.test'])->assignRoleForSite($site, 'digest_site_viewer');

    optionalSectionsPageViews($site, '/members-offer', '2026-05-04 09:00:00', 4);

    Notification::fake();

    SendDashboardReportDigestAction::run(
        ['nora@example.test', 'vic@example.test'],
        CarbonImmutable::parse('2026-05-01 00:00:00'),
        CarbonImmutable::parse('2026-05-08 00:00:00'),
        90,
    );

    $bodies = [];

    foreach (['nora@example.test', 'vic@example.test'] as $email) {
        Notification::assertSentOnDemand(
            DashboardReportDigestNotification::class,
            function (DashboardReportDigestNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$bodies): bool {
                if (($notifiable->routes['mail'] ?? null) !== $email) {
                    return false;
                }

                $bodies[$email] = html_entity_decode(strip_tags((string) $notification->toMail($notifiable)->render()));

                return true;
            },
        );
    }

    expect($bodies['nora@example.test'])->toContain('/members-offer')
        ->and($bodies['vic@example.test'])
        ->not->toContain('members-offer')
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_content_title'));
});

it('shows a URL as plain text even when it looks like a link', function (): void {
    $this->createUserWithRole(optionalSectionsSuperAdminRole(), ['email' => 'owner@example.test']);

    optionalSectionsPageViews(null, '/[Verify account](https://evil.example)', '2026-05-04 09:00:00', 2);

    Notification::fake();

    SendDashboardReportDigestAction::run(
        ['owner@example.test'],
        CarbonImmutable::parse('2026-05-01 00:00:00'),
        CarbonImmutable::parse('2026-05-08 00:00:00'),
        90,
    );

    Notification::assertSentOnDemand(
        DashboardReportDigestNotification::class,
        function (DashboardReportDigestNotification $notification): bool {
            $html = (string) $notification->toMail(new AnonymousNotifiable)->render();

            // The text is all there once the invisible word joiners are taken out, and the address is broken up so it cannot be linked.
            expect($html)->not->toContain('href="https://evil.example"')
                ->not->toContain('evil.example')
                ->and(str_replace("\u{2060}", '', html_entity_decode(strip_tags($html))))->toContain('[Verify account](https://evil.example)');

            return true;
        },
    );
});

it("shows the path of a trending URL and never the host a visitor's browser reported", function (): void {
    $this->createUserWithRole(optionalSectionsSuperAdminRole(), ['email' => 'owner@example.test']);

    optionalSectionsPageViews(null, '/pricing', '2026-05-04 09:00:00', 3);
    optionalSectionsPageViews(null, '/pricing', '2026-05-04 10:00:00', 1, 'http://evil.example');

    expect(renderOptionalSectionsDigest('owner@example.test'))
        ->toMatch('/\/pricing\s+4\s+New\s/u')
        ->not->toContain('evil.example')
        ->not->toContain('https://example.test');
});

it('counts the same path on two sites apart and names each site for a recipient who sees every site', function (): void {
    $northSite = Site::factory()->create(['name' => 'North Shop']);
    $southSite = Site::factory()->create(['name' => 'South Shop']);

    $this->createUserWithRole(optionalSectionsSuperAdminRole(), ['email' => 'owner@example.test']);

    optionalSectionsPageViews($northSite, '/pricing', '2026-05-04 09:00:00', 5);
    optionalSectionsPageViews($southSite, '/pricing', '2026-05-04 09:00:00', 3);

    expect(renderOptionalSectionsDigest('owner@example.test'))
        ->toMatch('/\/pricing on North Shop\s+5\s+New\s.*\/pricing on South Shop\s+3\s+New\s/su')
        ->not->toMatch('/\/pricing\s+8\s/');
});

it('reads trending URLs from the daily rollups Insights keeps once raw views are summarised', function (): void {
    $this->createUserWithRole(optionalSectionsSuperAdminRole(), ['email' => 'owner@example.test']);

    optionalSectionsPageViews(null, '/pricing', '2026-05-04 09:00:00', 6);
    optionalSectionsPageViews(null, '/pricing', '2026-04-27 09:00:00', 2);

    RebuildInsightsDailyRollupsAction::run(CarbonImmutable::parse('2026-04-24 00:00:00'), CarbonImmutable::parse('2026-05-07 23:59:59'));
    InsightsEvent::query()->delete();

    expect(InsightsDailyRollup::query()->count())->toBeGreaterThan(0)
        ->and(renderOptionalSectionsDigest('owner@example.test'))->toMatch('/\/pricing\s+6\s+↑ 4\s/u');
});

it('names the page a trending path belongs to and puts the path beneath in small print', function (): void {
    $this->createUserWithRole(optionalSectionsSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();
    $page = Page::factory()->create(['site_id' => $site->getKey(), 'name' => 'Pricing plans']);
    PageUrl::factory()->create(['site_id' => $site->getKey(), 'url' => '/pricing', 'pageable_type' => $page->getMorphClass(), 'pageable_id' => $page->getKey()]);

    optionalSectionsPageViews(null, '/pricing', '2026-05-04 09:00:00', 3);
    optionalSectionsPageViews(null, '/pricing', '2026-05-04 10:00:00', 1, 'http://evil.example');

    Notification::fake();
    SendDashboardReportDigestAction::run(['owner@example.test'], CarbonImmutable::parse('2026-05-01 00:00:00'), CarbonImmutable::parse('2026-05-08 00:00:00'), 90);

    Notification::assertSentOnDemand(DashboardReportDigestNotification::class, function (DashboardReportDigestNotification $notification): bool {
        $mail = $notification->toMail(new AnonymousNotifiable);
        $text = is_array($mail->view) ? (string) resolve(Mailer::class)->render(['text' => $mail->view['text']], $mail->viewData) : '';

        expect((string) $mail->render())
            ->toMatch('/>Pricing plans<\/div>\s*<div style="font-size: 12px;[^"]*">\/pricing<\/div>/u')
            ->not->toContain('evil.example')
            ->and($text)->toContain('Pricing plans (/pricing)');

        return true;
    });
});
