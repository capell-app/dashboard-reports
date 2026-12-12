<?php

declare(strict_types=1);

use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\DashboardReports\Actions\Dashboard\SendDashboardReportDigestAction;
use Capell\DashboardReports\Notifications\DashboardReportDigestNotification;
use Capell\DashboardReports\Tests\DashboardReportsTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(DashboardReportsTestCase::class, CreatesAdminUser::class);

beforeEach(function (): void {
    // Site access is a role held on a site, which needs permission teams on.
    config()->set('permission.teams', true);
    resolve(PermissionRegistrar::class)->teams = true;
    Role::findOrCreate('digest_site_editor');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-08 12:00:00'));
});

/**
 * Sends the 1 to 8 May digest to every address and returns each recipient's
 * email as plain text, keyed by address.
 *
 * @param  list<string>  $emails
 * @return array<string, string>
 */
function renderSiteScopedDigests(array $emails): array
{
    Notification::fake();

    SendDashboardReportDigestAction::run(
        $emails,
        CarbonImmutable::parse('2026-05-01 00:00:00'),
        CarbonImmutable::parse('2026-05-08 00:00:00'),
        90,
    );

    $rendered = [];

    foreach ($emails as $email) {
        Notification::assertSentOnDemand(
            DashboardReportDigestNotification::class,
            function (DashboardReportDigestNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$rendered): bool {
                if (($notifiable->routes['mail'] ?? null) !== $email) {
                    return false;
                }

                $rendered[$email] = html_entity_decode(strip_tags((string) $notification->toMail($notifiable)->render()));

                return true;
            },
        );
    }

    return $rendered;
}

it('shows a recipient with access to some sites only those sites pages and people', function (): void {
    $northSite = Site::factory()->create();
    $southSite = Site::factory()->create();

    $northEditor = $this->createUser(['name' => 'Nora North', 'email' => 'nora@example.test']);
    $northEditor->assignRoleForSite($northSite, 'digest_site_editor');

    $southEditor = $this->createUser(['name' => 'Sam South', 'email' => 'sam@example.test']);
    $southEditor->assignRoleForSite($southSite, 'digest_site_editor');

    foreach (range(1, 3) as $unused) {
        Page::factory()->published(CarbonImmutable::parse('2026-05-04 09:00:00'))->create([
            'site_id' => $northSite->getKey(),
            'updated_at' => CarbonImmutable::parse('2026-05-04 09:00:00'),
            'updated_by' => $northEditor->getKey(),
        ]);
    }

    foreach (range(1, 5) as $unused) {
        Page::factory()->published(CarbonImmutable::parse('2026-05-05 09:00:00'))->create([
            'site_id' => $southSite->getKey(),
            'updated_at' => CarbonImmutable::parse('2026-05-05 09:00:00'),
            'updated_by' => $southEditor->getKey(),
        ]);
    }

    $bodies = renderSiteScopedDigests(['nora@example.test', 'sam@example.test']);

    expect($bodies['nora@example.test'])
        ->toContain('Nora North')
        ->not->toContain('Sam South')
        ->and($bodies['sam@example.test'])
        ->toContain('Sam South')
        ->not->toContain('Nora North');
});

it("counts only the recipient's own sites and adds up a recipient who works on several", function (): void {
    $northSite = Site::factory()->create();
    $eastSite = Site::factory()->create();
    $southSite = Site::factory()->create();

    $multiSiteEditor = $this->createUser(['name' => 'Nora North', 'email' => 'nora@example.test']);
    $multiSiteEditor->assignRoleForSite($northSite, 'digest_site_editor');
    $multiSiteEditor->assignRoleForSite($eastSite, 'digest_site_editor');

    $southEditor = $this->createUser(['name' => 'Sam South', 'email' => 'sam@example.test']);
    $southEditor->assignRoleForSite($southSite, 'digest_site_editor');

    foreach ([[$northSite, 3], [$eastSite, 2], [$southSite, 4]] as [$site, $count]) {
        foreach (range(1, $count) as $unused) {
            Page::factory()->published(CarbonImmutable::parse('2026-05-04 09:00:00'))->create([
                'site_id' => $site->getKey(),
                'updated_at' => CarbonImmutable::parse('2026-05-04 09:00:00'),
                'updated_by' => $site->is($southSite) ? $southEditor->getKey() : $multiSiteEditor->getKey(),
            ]);
        }
    }

    $bodies = renderSiteScopedDigests(['nora@example.test', 'sam@example.test']);

    expect($bodies['nora@example.test'])
        ->toMatch('/Pages published\s+5\s/')
        ->toContain('edited 5 pages')
        ->not->toContain('Sam South')
        ->and($bodies['sam@example.test'])
        ->toMatch('/Pages published\s+4\s/')
        ->not->toContain('Nora North');
});
