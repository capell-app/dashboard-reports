<?php

declare(strict_types=1);

use Capell\Admin\Models\AdminNotificationSubscription;
use Capell\Admin\Support\Notifications\AdminNotificationGroupRegistry;
use Capell\Core\Models\Site;
use Capell\DashboardReports\Actions\Dashboard\SendDashboardReportDigestAction;
use Capell\DashboardReports\Notifications\DashboardReportDigestNotification;
use Capell\DashboardReports\Tests\DashboardReportsWithSectionPackagesTestCase;
use Capell\Events\Enums\EventRegistrationStatusEnum;
use Capell\Events\Models\Event;
use Capell\Events\Models\EventOccurrence;
use Capell\Events\Models\EventRegistration;
use Capell\LiveChat\Enums\ConversationStatus;
use Capell\LiveChat\Models\LiveChatConversation;
use Capell\SiteMonitor\Enums\SiteMonitorIncidentStatus;
use Capell\SiteMonitor\Models\SiteMonitorIncident;
use Capell\SiteMonitor\Models\SiteMonitorTarget;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailer;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(DashboardReportsWithSectionPackagesTestCase::class, CreatesAdminUser::class);

beforeEach(function (): void {
    config()->set('permission.teams', true);
    resolve(PermissionRegistrar::class)->teams = true;
    Role::findOrCreate(secondWaveSuperAdminRole());
    Role::findOrCreate('digest_event_organiser')->givePermissionTo(Permission::findOrCreate('View:EventRegistration'));
    Role::findOrCreate('digest_monitor_watcher')->givePermissionTo(Permission::findOrCreate('View:SiteMonitorIncident'));
    Role::findOrCreate('digest_chat_agent')->givePermissionTo(Permission::findOrCreate('View:LiveChatConversation'));
    Role::findOrCreate('digest_page_editor');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-08 12:00:00'));
});

function secondWaveSuperAdminRole(): string
{
    $role = config('capell.roles.super_admin', 'super_admin');

    return is_string($role) ? $role : 'super_admin';
}

/**
 * The 1 to 8 May digest for one recipient, sent through the real action.
 *
 * @return array{html: string, text: string, body: string}
 */
function renderSecondWaveDigest(string $email): array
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

function secondWaveEvent(Site $site, string $name): EventOccurrence
{
    return EventOccurrence::factory()->create([
        'event_id' => Event::factory()->create(['site_id' => $site->getKey(), 'name' => $name])->getKey(),
    ]);
}

function secondWaveRegistrations(EventOccurrence $occurrence, string $registeredAt, int $count = 1, EventRegistrationStatusEnum $status = EventRegistrationStatusEnum::Confirmed, ?string $cancelledAt = null): void
{
    EventRegistration::factory()->count($count)->create([
        'event_occurrence_id' => $occurrence->getKey(),
        'status' => $status,
        'registered_at' => CarbonImmutable::parse($registeredAt),
        'cancelled_at' => $cancelledAt === null ? null : CarbonImmutable::parse($cancelledAt),
    ]);
}

function secondWaveMonitor(?Site $site, string $name): SiteMonitorTarget
{
    return SiteMonitorTarget::query()->create([
        'site_id' => $site?->getKey(),
        'name' => $name,
        'url' => 'https://example.test/' . str($name)->slug(),
        'check_type' => 'http_status',
    ]);
}

function secondWaveIncidents(SiteMonitorTarget $target, string $openedAt, int $count = 1, SiteMonitorIncidentStatus $status = SiteMonitorIncidentStatus::Resolved): void
{
    foreach (range(1, $count) as $unused) {
        SiteMonitorIncident::query()->create([
            'target_id' => $target->getKey(),
            'status' => $status,
            'summary' => 'Returned 503',
            'opened_at' => CarbonImmutable::parse($openedAt),
            'resolved_at' => $status === SiteMonitorIncidentStatus::Resolved ? CarbonImmutable::parse($openedAt)->addMinutes(10) : null,
        ]);
    }
}

function secondWaveConversation(Site $site, string $createdAt, ConversationStatus $status = ConversationStatus::Closed, ?string $contactCapturedAt = null): void
{
    (new LiveChatConversation)->forceFill([
        'site_id' => $site->getKey(),
        'status' => $status,
        'contact_captured_at' => $contactCapturedAt === null ? null : CarbonImmutable::parse($contactCapturedAt),
        'created_at' => CarbonImmutable::parse($createdAt),
    ])->save();
}

function secondWaveOptIn(Model $user, string $section, bool $subscribed = true): void
{
    AdminNotificationSubscription::query()->create([
        'user_type' => $user::class,
        'user_id' => $user->getKey(),
        'group_key' => 'dashboard_reports_digest_' . $section,
        'subscribed' => $subscribed,
    ]);
    cache()->flush();
}

it('shows event registrations, cancellations going down in green and registrations still pending', function (): void {
    $this->createUserWithRole(secondWaveSuperAdminRole(), ['email' => 'owner@example.test']);
    $quiz = secondWaveEvent(Site::factory()->create(), 'Pub quiz');

    // Registrations: 3 this week (one still pending), 1 last week. Cancellations: 0 this week, 2 last week.
    secondWaveRegistrations($quiz, '2026-05-04 09:00:00', 2);
    secondWaveRegistrations($quiz, '2026-05-05 09:00:00', 1, EventRegistrationStatusEnum::Pending);
    secondWaveRegistrations($quiz, '2026-04-28 09:00:00');
    secondWaveRegistrations($quiz, '2026-03-01 09:00:00', 2, EventRegistrationStatusEnum::Cancelled, '2026-04-29 09:00:00');

    // Registrations for a deleted event are not counted.
    $deleted = secondWaveEvent(Site::factory()->create(), 'Deleted gala');
    secondWaveRegistrations($deleted, '2026-05-04 09:00:00', 4);
    $deleted->event->delete();

    $digest = renderSecondWaveDigest('owner@example.test');

    expect($digest['body'])
        ->toContain(__('capell-dashboard-reports::dashboard.digest_events_title'))
        ->not->toContain('Deleted gala')
        ->toMatch('/New registrations\s+3\s+↑ 2\s.*Cancellations\s+0\s+↓ 2\s.*Still pending\s+1\s+New\s/su')
        ->and($digest['html'])
        ->toMatch('/<span style="[^"]*color: #15803d;[^"]*">↓ 2<\/span>/u')
        ->and($digest['text'])
        ->toContain('- New registrations: 3 (↑ 2)');
});

it("shows the five events with the most registrations, busiest first, from the recipient's own sites only", function (): void {
    $north = Site::factory()->create();
    $south = Site::factory()->create();
    $this->createUser(['email' => 'olga@example.test'])->assignRoleForSite($north, 'digest_event_organiser');

    foreach (['Alpha' => 6, 'Bravo' => 5, 'Charlie' => 4, 'Delta' => 3, 'Echo' => 2, 'Foxtrot' => 1] as $name => $count) {
        secondWaveRegistrations(secondWaveEvent($north, $name), '2026-05-04 09:00:00', $count);
    }

    secondWaveRegistrations(secondWaveEvent($south, 'Southern gala'), '2026-05-04 09:00:00', 9);

    $body = renderSecondWaveDigest('olga@example.test')['body'];

    expect($body)
        ->toMatch('/New registrations\s+21\s+New\s/u')
        ->toMatch('/Alpha\s+6\s.*Bravo\s+5\s.*Charlie\s+4\s.*Delta\s+3\s.*Echo\s+2\s/su')
        ->not->toContain('Foxtrot')
        ->not->toContain('Southern gala');
});

it('shows site monitor incidents with more incidents in red and the monitors that failed most', function (): void {
    $this->createUserWithRole(secondWaveSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();
    $home = secondWaveMonitor($site, 'Home page');
    $checkout = secondWaveMonitor($site, 'Checkout');

    // Incidents: 3 this week (one still open), 1 last week.
    secondWaveIncidents($home, '2026-05-04 09:00:00', 2);
    secondWaveIncidents($checkout, '2026-05-06 09:00:00', 1, SiteMonitorIncidentStatus::Open);
    secondWaveIncidents($checkout, '2026-04-28 09:00:00');

    $digest = renderSecondWaveDigest('owner@example.test');

    expect($digest['body'])
        ->toContain(__('capell-dashboard-reports::dashboard.digest_site_monitor_title'))
        ->toMatch('/Incidents\s+3\s+↑ 2\s.*Still open\s+1\s+New\s/su')
        ->toMatch('/Home page\s+2\s+New\s.*Checkout\s+1\s+–\s/su')
        ->and($digest['html'])
        ->toMatch('/<span style="[^"]*color: #b91c1c;[^"]*">↑ 2<\/span>/u');
});

it('leaves site monitor and events out for a recipient without permission, while a colleague with permission gets them', function (): void {
    $site = Site::factory()->create();
    $this->createUser(['email' => 'mo@example.test'])->assignRoleForSite($site, 'digest_monitor_watcher');
    $this->createUser(['email' => 'vic@example.test'])->assignRoleForSite($site, 'digest_page_editor');

    secondWaveIncidents(secondWaveMonitor($site, 'Home page'), '2026-05-04 09:00:00');
    secondWaveRegistrations(secondWaveEvent($site, 'Pub quiz'), '2026-05-04 09:00:00');

    $monitorWatcher = renderSecondWaveDigest('mo@example.test')['body'];
    $pageEditor = renderSecondWaveDigest('vic@example.test')['body'];

    expect($monitorWatcher)
        ->toContain(__('capell-dashboard-reports::dashboard.digest_site_monitor_incidents'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_events_registrations'))
        ->and($pageEditor)
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_site_monitor_incidents'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_events_registrations'));
});

it("counts only incidents on monitors of the recipient's own sites", function (): void {
    $north = Site::factory()->create();
    $south = Site::factory()->create();
    $this->createUser(['email' => 'mo@example.test'])->assignRoleForSite($north, 'digest_monitor_watcher');

    secondWaveIncidents(secondWaveMonitor($north, 'North home'), '2026-05-04 09:00:00');
    secondWaveIncidents(secondWaveMonitor($south, 'South home'), '2026-05-04 09:00:00', 2);

    expect(renderSecondWaveDigest('mo@example.test')['body'])
        ->toMatch('/Incidents\s+1\s+New\s/u')
        ->not->toContain('South home');
});

it('keeps live chat out until the recipient ticks it, then shows conversations, contact details and chats waiting for the team', function (): void {
    $owner = $this->createUserWithRole(secondWaveSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();

    // Conversations: 3 this week (one left contact details, one waiting for the team), 2 last week.
    secondWaveConversation($site, '2026-05-04 09:00:00', ConversationStatus::Closed, '2026-05-04 09:05:00');
    secondWaveConversation($site, '2026-05-05 09:00:00', ConversationStatus::WaitingForHuman);
    secondWaveConversation($site, '2026-05-06 09:00:00');
    secondWaveConversation($site, '2026-04-27 09:00:00');
    secondWaveConversation($site, '2026-04-28 09:00:00');

    expect(renderSecondWaveDigest('owner@example.test')['body'])
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_live_chat_conversations'));

    secondWaveOptIn($owner, 'live-chat');

    expect(renderSecondWaveDigest('owner@example.test')['body'])
        ->toMatch('/New conversations\s+3\s+↑ 1\s.*Left contact details\s+1\s+New\s.*Still waiting for your team\s+1\s+New\s/su');
});

it("counts only live chats on the recipient's own sites and only for people who may read conversations", function (): void {
    $north = Site::factory()->create();
    $south = Site::factory()->create();
    $agent = $this->createUser(['email' => 'cat@example.test']);
    $agent->assignRoleForSite($north, 'digest_chat_agent');

    $editor = $this->createUser(['email' => 'vic@example.test']);
    $editor->assignRoleForSite($north, 'digest_page_editor');
    secondWaveOptIn($agent, 'live-chat');
    secondWaveOptIn($editor, 'live-chat');

    secondWaveConversation($north, '2026-05-04 09:00:00');
    secondWaveConversation($south, '2026-05-04 09:00:00');
    secondWaveConversation($south, '2026-05-05 09:00:00');

    expect(renderSecondWaveDigest('cat@example.test')['body'])->toMatch('/New conversations\s+1\s+New\s/u')
        ->and(renderSecondWaveDigest('vic@example.test')['body'])->not->toContain(__('capell-dashboard-reports::dashboard.digest_live_chat_conversations'));
});

it('leaves out the events section for a recipient who opted out and keeps site monitor', function (): void {
    $owner = $this->createUserWithRole(secondWaveSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();
    secondWaveRegistrations(secondWaveEvent($site, 'Pub quiz'), '2026-05-04 09:00:00');
    secondWaveIncidents(secondWaveMonitor($site, 'Home page'), '2026-05-04 09:00:00');

    secondWaveOptIn($owner, 'events', subscribed: false);

    expect(renderSecondWaveDigest('owner@example.test')['body'])
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_events_registrations'))
        ->toContain(__('capell-dashboard-reports::dashboard.digest_site_monitor_incidents'));
});

it('offers events and site monitor ticked by default and live chat unticked in notification preferences', function (): void {
    config()->set('capell-dashboard-reports.digest_recipients', ['owner@example.test']);
    $this->createUserWithRole(secondWaveSuperAdminRole(), ['email' => 'owner@example.test']);

    $groups = resolve(AdminNotificationGroupRegistry::class);

    expect($groups->options())
        ->toHaveKey('dashboard_reports_digest_events', 'Weekly digest: Events')
        ->toHaveKey('dashboard_reports_digest_site-monitor', 'Weekly digest: Site monitor')
        ->toHaveKey('dashboard_reports_digest_live-chat', 'Weekly digest: Live chat')
        ->and(($groups->get('dashboard_reports_digest_events')?->defaultRecipients)()->pluck('email')->all())->toBe(['owner@example.test'])
        ->and(($groups->get('dashboard_reports_digest_site-monitor')?->defaultRecipients)()->pluck('email')->all())->toBe(['owner@example.test'])
        ->and(($groups->get('dashboard_reports_digest_live-chat')?->defaultRecipients)()->all())->toBe([]);
});
