<?php

declare(strict_types=1);

use Capell\Admin\Models\AdminNotificationSubscription;
use Capell\Admin\Support\Notifications\AdminNotificationGroupRegistry;
use Capell\Bookings\Enums\AppointmentRequestStatusEnum;
use Capell\Bookings\Models\AppointmentRequest;
use Capell\Comments\Enums\CommentStatus;
use Capell\Comments\Models\Comment;
use Capell\Core\Models\Site;
use Capell\DashboardReports\Actions\Dashboard\SendDashboardReportDigestAction;
use Capell\DashboardReports\Notifications\DashboardReportDigestNotification;
use Capell\DashboardReports\Settings\DashboardReportsDigestSettings;
use Capell\DashboardReports\Tests\DashboardReportsWithSectionPackagesTestCase;
use Capell\FormBuilder\Enums\SubmissionStatus;
use Capell\FormBuilder\Models\Form;
use Capell\FormBuilder\Models\Submission;
use Capell\Newsletter\Enums\SubscriberStatus;
use Capell\Newsletter\Models\Subscriber;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Carbon\CarbonImmutable;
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
    Role::findOrCreate(sectionsSuperAdminRole());
    Role::findOrCreate('digest_list_manager')->givePermissionTo(Permission::findOrCreate('View:Subscriber'));
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-08 12:00:00'));
});

function sectionsSuperAdminRole(): string
{
    $role = config('capell.roles.super_admin', 'super_admin');

    return is_string($role) ? $role : 'super_admin';
}

/**
 * The 1 to 8 May digest for one recipient, sent through the real action.
 *
 * @return array{html: string, text: string, body: string}
 */
function renderSectionsDigest(string $email): array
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

function sectionsSubscriber(Site $site, string $subscribedAt, ?string $unsubscribedAt = null): void
{
    Subscriber::factory()->create([
        'site_id' => $site->getKey(),
        'status' => $unsubscribedAt === null ? SubscriberStatus::Subscribed : SubscriberStatus::Unsubscribed,
        'subscribed_at' => CarbonImmutable::parse($subscribedAt),
        'unsubscribed_at' => $unsubscribedAt === null ? null : CarbonImmutable::parse($unsubscribedAt),
    ]);
}

function sectionsSubmissions(Form $form, string $at, int $count, SubmissionStatus $status = SubmissionStatus::New): void
{
    Submission::factory()->count($count)->create([
        'form_id' => $form->getKey(),
        'site_id' => $form->site_id,
        'status' => $status,
        'created_at' => CarbonImmutable::parse($at),
        'submitted_at' => CarbonImmutable::parse($at),
    ]);
}

it('shows newsletter sign-ups and unsubscribes with fewer unsubscribes in green and fewer sign-ups in red', function (): void {
    $this->createUserWithRole(sectionsSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();

    // Sign-ups: 1 this week, 3 last week. Unsubscribes: 1 this week, 2 last week.
    sectionsSubscriber($site, '2026-05-04 09:00:00');
    sectionsSubscriber($site, '2026-04-27 09:00:00');
    sectionsSubscriber($site, '2026-04-28 09:00:00');
    sectionsSubscriber($site, '2026-04-29 09:00:00', '2026-05-05 09:00:00');
    sectionsSubscriber($site, '2026-03-01 09:00:00', '2026-04-27 10:00:00');
    sectionsSubscriber($site, '2026-03-01 09:00:00', '2026-04-28 10:00:00');

    $digest = renderSectionsDigest('owner@example.test');

    expect($digest['body'])
        ->toContain(__('capell-dashboard-reports::dashboard.digest_newsletter_title'))
        ->toMatch('/New subscribers\s+1\s+↓ 2\s.*Unsubscribes\s+1\s+↓ 1\s/su')
        ->and($digest['html'])
        ->toMatch('/<span style="[^"]*color: #b91c1c;[^"]*">↓ 2<\/span>/u')
        ->toMatch('/<span style="[^"]*color: #15803d;[^"]*">↓ 1<\/span>/u');
});

it('leaves a section out for a recipient who may not see that area, while a colleague with permission gets it', function (): void {
    $site = Site::factory()->create();
    $this->createUser(['email' => 'nora@example.test'])->assignRoleForSite($site, 'digest_list_manager');
    Role::findOrCreate('digest_page_editor');
    $this->createUser(['email' => 'vic@example.test'])->assignRoleForSite($site, 'digest_page_editor');

    sectionsSubscriber($site, '2026-05-04 09:00:00');

    expect(renderSectionsDigest('nora@example.test')['body'])->toContain(__('capell-dashboard-reports::dashboard.digest_newsletter_subscribed'))
        ->and(renderSectionsDigest('vic@example.test')['body'])->not->toContain(__('capell-dashboard-reports::dashboard.digest_newsletter_subscribed'));
});

it("counts only the recipient's own sites in a package section", function (): void {
    $north = Site::factory()->create();
    $south = Site::factory()->create();
    $this->createUser(['email' => 'nora@example.test'])->assignRoleForSite($north, 'digest_list_manager');

    sectionsSubscriber($north, '2026-05-04 09:00:00');
    sectionsSubscriber($south, '2026-05-04 09:00:00');
    sectionsSubscriber($south, '2026-05-05 09:00:00');

    expect(renderSectionsDigest('nora@example.test')['body'])->toMatch('/New subscribers\s+1\s+New\s/u')
        ->not->toMatch('/New subscribers\s+3\s/u');
});

it('leaves out a section the recipient opted out of and keeps the others', function (): void {
    $owner = $this->createUserWithRole(sectionsSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();
    sectionsSubscriber($site, '2026-05-04 09:00:00');
    sectionsSubmissions(Form::factory()->create(['site_id' => $site->getKey(), 'name' => 'Contact us']), '2026-05-04 09:00:00', 2);

    AdminNotificationSubscription::query()->create([
        'user_type' => $owner::class,
        'user_id' => $owner->getKey(),
        'group_key' => 'dashboard_reports_digest_newsletter',
        'subscribed' => false,
    ]);

    expect(renderSectionsDigest('owner@example.test')['body'])
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_newsletter_subscribed'))
        ->toMatch('/Contact us\s+2\s+New\s/u');
});

it('keeps comments out until the recipient ticks them in their preferences', function (): void {
    $owner = $this->createUserWithRole(sectionsSuperAdminRole(), ['email' => 'owner@example.test']);
    Comment::factory()->create(['status' => CommentStatus::PendingApproval, 'submitted_at' => CarbonImmutable::parse('2026-05-04 09:00:00')]);
    Comment::factory()->create(['submitted_at' => CarbonImmutable::parse('2026-05-05 09:00:00')]);

    expect(renderSectionsDigest('owner@example.test')['body'])->not->toContain(__('capell-dashboard-reports::dashboard.digest_comments_new'));

    AdminNotificationSubscription::query()->create([
        'user_type' => $owner::class,
        'user_id' => $owner->getKey(),
        'group_key' => 'dashboard_reports_digest_comments',
        'subscribed' => true,
    ]);
    cache()->flush();

    expect(renderSectionsDigest('owner@example.test')['body'])
        ->toMatch('/New comments\s+2\s+New\s.*Still awaiting moderation\s+1\s+New\s/su');
});

it('counts neither spam nor comments still waiting for their author to confirm an email as new comments', function (): void {
    $owner = $this->createUserWithRole(sectionsSuperAdminRole(), ['email' => 'owner@example.test']);
    AdminNotificationSubscription::query()->create([
        'user_type' => $owner::class,
        'user_id' => $owner->getKey(),
        'group_key' => 'dashboard_reports_digest_comments',
        'subscribed' => true,
    ]);

    foreach ([CommentStatus::Approved, CommentStatus::PendingApproval, CommentStatus::Spam, CommentStatus::Spam, CommentStatus::PendingEmailVerification] as $status) {
        Comment::factory()->create(['status' => $status, 'submitted_at' => CarbonImmutable::parse('2026-05-04 09:00:00')]);
    }

    expect(renderSectionsDigest('owner@example.test')['body'])
        ->toMatch('/New comments\s+2\s+New\s.*Still awaiting moderation\s+1\s+New\s/su');
});

it('orders package sections as saved in the digest settings and puts a section missing from the saved order last', function (): void {
    $this->createUserWithRole(sectionsSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();
    sectionsSubscriber($site, '2026-05-04 09:00:00');
    sectionsSubmissions(Form::factory()->create(['site_id' => $site->getKey(), 'name' => 'Contact us']), '2026-05-04 09:00:00', 1);
    AppointmentRequest::factory()->create(['site_id' => $site->getKey(), 'status' => AppointmentRequestStatusEnum::Confirmed, 'created_at' => CarbonImmutable::parse('2026-05-04 09:00:00')]);

    $settings = resolve(DashboardReportsDigestSettings::class);
    $settings->section_order = [['key' => 'newsletter'], ['key' => 'form-builder']];
    $settings->save();

    $body = renderSectionsDigest('owner@example.test')['body'];

    expect($body)->toMatch('/'
        . preg_quote(__('capell-dashboard-reports::dashboard.digest_newsletter_title'), '/') . '\s.*'
        . preg_quote(__('capell-dashboard-reports::dashboard.digest_forms_title'), '/') . '\s.*'
        . preg_quote(__('capell-dashboard-reports::dashboard.digest_bookings_new'), '/') . '/su');
});

it('leaves out a section with nothing in either week and one whose package is not installed', function (): void {
    $this->createUserWithRole(sectionsSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();
    sectionsSubscriber($site, '2026-03-01 09:00:00');

    $body = renderSectionsDigest('owner@example.test')['body'];

    expect($body)
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_newsletter_title'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_shop_paid_orders'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_bookings_new'));
});

it('shows the five busiest forms, busiest first, without spam', function (): void {
    $this->createUserWithRole(sectionsSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();

    foreach (['Alpha' => 6, 'Bravo' => 5, 'Charlie' => 4, 'Delta' => 3, 'Echo' => 2, 'Foxtrot' => 1] as $name => $count) {
        sectionsSubmissions(Form::factory()->create(['site_id' => $site->getKey(), 'name' => $name]), '2026-05-04 09:00:00', $count);
    }

    sectionsSubmissions(Form::factory()->create(['site_id' => $site->getKey(), 'name' => 'Spammed']), '2026-05-04 09:00:00', 9, SubmissionStatus::Spam);

    $digest = renderSectionsDigest('owner@example.test');

    expect($digest['body'])
        ->toMatch('/Alpha\s+6\s.*Bravo\s+5\s.*Charlie\s+4\s.*Delta\s+3\s.*Echo\s+2\s/su')
        ->not->toContain('Foxtrot')
        ->not->toContain('Spammed');
});

it('shows new bookings, cancellations going down in green and the busiest slots', function (): void {
    $this->createUserWithRole(sectionsSuperAdminRole(), ['email' => 'owner@example.test']);
    $site = Site::factory()->create();

    foreach (['2026-05-05 10:00:00', '2026-05-05 10:00:00', '2026-05-06 14:30:00'] as $startsAt) {
        AppointmentRequest::factory()->create([
            'site_id' => $site->getKey(),
            'status' => AppointmentRequestStatusEnum::Confirmed,
            'requested_starts_at' => CarbonImmutable::parse($startsAt),
            'requested_ends_at' => CarbonImmutable::parse($startsAt)->addHour(),
            'created_at' => CarbonImmutable::parse('2026-05-02 09:00:00'),
        ]);
    }

    // Two cancelled last week, none this week.
    AppointmentRequest::factory()->count(2)->create([
        'site_id' => $site->getKey(),
        'status' => AppointmentRequestStatusEnum::Cancelled,
        'cancelled_at' => CarbonImmutable::parse('2026-04-28 09:00:00'),
        'created_at' => CarbonImmutable::parse('2026-04-20 09:00:00'),
        'requested_starts_at' => CarbonImmutable::parse('2026-04-29 10:00:00'),
        'requested_ends_at' => CarbonImmutable::parse('2026-04-29 11:00:00'),
    ]);

    $digest = renderSectionsDigest('owner@example.test');

    expect($digest['body'])
        ->toMatch('/New bookings\s+3\s+New\s.*Cancellations\s+0\s+↓ 2\s/su')
        ->toMatch('/Tuesday 10:00\s+2\s+New\s.*Wednesday 14:30\s+1\s+New\s/su')
        ->and($digest['html'])->toMatch('/<span style="[^"]*color: #15803d;[^"]*">↓ 2<\/span>/u');
});

it('offers each installed section in notification preferences, ticked by default only for default-on sections', function (): void {
    config()->set('capell-dashboard-reports.digest_recipients', ['owner@example.test']);
    $this->createUserWithRole(sectionsSuperAdminRole(), ['email' => 'owner@example.test']);

    $groups = resolve(AdminNotificationGroupRegistry::class);

    expect($groups->options())
        ->toHaveKey('dashboard_reports_digest_newsletter', 'Weekly digest: Newsletter')
        ->toHaveKey('dashboard_reports_digest_comments', 'Weekly digest: Comments')
        ->not->toHaveKey('dashboard_reports_digest_shop')
        ->and(($groups->get('dashboard_reports_digest_newsletter')?->defaultRecipients)()->pluck('email')->all())->toBe(['owner@example.test'])
        ->and(($groups->get('dashboard_reports_digest_comments')?->defaultRecipients)()->all())->toBe([]);
});

it('sends a plain-text part with the same figures and no markup', function (): void {
    $this->createUserWithRole(sectionsSuperAdminRole(), ['email' => 'owner@example.test']);
    sectionsSubscriber(Site::factory()->create(), '2026-05-04 09:00:00');

    $text = renderSectionsDigest('owner@example.test')['text'];

    expect($text)
        ->toContain('- New subscribers: 1 (New)')
        ->toContain(__('capell-dashboard-reports::dashboard.digest_arrows_hint'))
        ->not->toContain('<span')
        ->not->toContain('<br');
});
