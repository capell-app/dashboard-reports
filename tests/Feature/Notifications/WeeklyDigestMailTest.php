<?php

declare(strict_types=1);

use Capell\Core\Models\Page;
use Capell\Core\Support\Publishing\PublishSentinel;
use Capell\DashboardReports\Actions\Dashboard\SendDashboardReportDigestAction;
use Capell\DashboardReports\Notifications\DashboardReportDigestNotification;
use Capell\DashboardReports\Tests\DashboardReportsTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

uses(DashboardReportsTestCase::class, CreatesAdminUser::class);

function weeklyDigestSuperAdminRole(): string
{
    $role = config('capell.roles.super_admin', 'super_admin');

    return is_string($role) ? $role : 'super_admin';
}

beforeEach(function (): void {
    Role::findOrCreate(weeklyDigestSuperAdminRole());
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-08 12:00:00'));
});

/**
 * Sends the digest for 1 to 8 May through the real action and returns the
 * rendered email HTML for the one recipient.
 */
function renderWeeklyDigestHtmlFor(string $email): string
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
            $rendered = (string) $notification->toMail(new AnonymousNotifiable)->render();

            return true;
        },
    );

    return $rendered;
}

function renderWeeklyDigestFor(string $email): string
{
    return html_entity_decode(strip_tags(renderWeeklyDigestHtmlFor($email)));
}

it('renders every digest section with week-on-week changes for a seeded site', function (): void {
    $owner = $this->createUserWithRole(weeklyDigestSuperAdminRole(), [
        'email' => 'owner@example.test',
        'name' => 'Owner Person',
    ]);
    $editor = $this->createUserWithRole(weeklyDigestSuperAdminRole(), [
        'name' => 'Ada Editor',
    ]);

    // Published this week: 4, one of them published straight away with no
    // publish date. Published the week before: 1.
    foreach (['2026-05-02 09:00:00', '2026-05-04 09:00:00', '2026-05-06 09:00:00'] as $publishedAt) {
        Page::factory()->published(CarbonImmutable::parse($publishedAt))->create([
            'updated_at' => CarbonImmutable::parse($publishedAt),
            'updated_by' => $editor->getKey(),
        ]);
    }

    Page::factory()->create([
        'visible_from' => null,
        'created_at' => CarbonImmutable::parse('2026-05-05 09:00:00'),
        'updated_at' => CarbonImmutable::parse('2026-05-05 09:00:00'),
        'updated_by' => $editor->getKey(),
    ]);

    Page::factory()->published(CarbonImmutable::parse('2026-04-27 09:00:00'))->create([
        'updated_at' => CarbonImmutable::parse('2026-04-27 09:00:00'),
        'updated_by' => $owner->getKey(),
    ]);

    // Edited the week before but published long ago: edits last week are 2.
    Page::factory()->published(CarbonImmutable::parse('2026-03-01 09:00:00'))->create([
        'updated_at' => CarbonImmutable::parse('2026-04-28 09:00:00'),
        'updated_by' => $owner->getKey(),
    ]);

    // Waiting to publish: one draft and two scheduled pages, edited before the week.
    Page::factory()->create([
        'visible_from' => PublishSentinel::draftValue(),
        'updated_at' => CarbonImmutable::parse('2026-04-01 09:00:00'),
    ]);
    Page::factory()->count(2)->create([
        'visible_from' => CarbonImmutable::parse('2026-05-12 09:00:00'),
        'updated_at' => CarbonImmutable::parse('2026-04-01 09:00:00'),
    ]);

    $body = renderWeeklyDigestFor('owner@example.test');

    expect($body)
        ->toContain(__('capell-dashboard-reports::dashboard.digest_heading'))
        ->toContain('May 1, 2026 to May 7, 2026')
        ->toContain('You published 4 pages and edited 4 this week.')
        ->toMatch('/Pages published\s+4\s+↑ 3\s/u')
        ->toMatch('/Pages edited\s+4\s+↑ 2\s/u')
        ->not->toContain('on last week')
        ->toContain('Ada Editor')
        ->toContain('edited 4 pages')
        ->toMatch('/1\s+Draft\s/u')
        ->toMatch('/2\s+Scheduled\s/u')
        ->toContain(__('capell-dashboard-reports::dashboard.issue_pages_without_urls'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.issue_scheduled_pages'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_summary_quiet'));
});

it('renders the digest as a laid-out HTML email rather than Markdown or code blocks', function (): void {
    Route::get('/admin/pages', fn (): string => '')->name('filament.admin.resources.pages.index');

    $owner = $this->createUserWithRole(weeklyDigestSuperAdminRole(), [
        'email' => 'owner@example.test',
    ]);

    Page::factory()->published(CarbonImmutable::parse('2026-05-04 09:00:00'))->create([
        'updated_at' => CarbonImmutable::parse('2026-05-04 09:00:00'),
        'updated_by' => $owner->getKey(),
    ]);

    $html = renderWeeklyDigestHtmlFor('owner@example.test');

    expect($html)
        ->toContain('<h1')
        ->toContain('<h2')
        ->toContain('<table role="presentation"')
        ->toContain('dashboard_reports_health')
        ->toContain('max-width: 600px')
        ->toContain('@media only screen and (max-width: 480px)')
        ->not->toContain('<pre')
        ->not->toContain('<code')
        ->not->toContain('<script')
        ->not->toContain('<img')
        ->not->toContain('**');
});

it('shows a staff name as plain text even when it looks like a link', function (): void {
    $this->createUserWithRole(weeklyDigestSuperAdminRole(), [
        'email' => 'owner@example.test',
    ]);
    $editor = $this->createUserWithRole(weeklyDigestSuperAdminRole(), [
        'name' => '[Verify account](https://evil.example)',
    ]);

    Page::factory()->create([
        'visible_from' => PublishSentinel::draftValue(),
        'updated_at' => CarbonImmutable::parse('2026-05-04 09:00:00'),
        'updated_by' => $editor->getKey(),
    ]);

    $html = renderWeeklyDigestHtmlFor('owner@example.test');

    expect($html)->not->toContain('href="https://evil.example"')
        ->and(html_entity_decode(strip_tags($html)))->toContain('[Verify account](https://evil.example)');
});

it('leaves out every panel with nothing to show and says the week was quiet', function (): void {
    $this->createUserWithRole(weeklyDigestSuperAdminRole(), [
        'email' => 'owner@example.test',
    ]);

    $body = renderWeeklyDigestFor('owner@example.test');

    expect($body)
        ->toContain(__('capell-dashboard-reports::dashboard.digest_summary_quiet'))
        ->toContain(__('capell-dashboard-reports::dashboard.digest_footer_button'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_badge_published'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_section_staff'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_section_waiting'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_section_needs_work'))
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_arrows_hint'));
});

it('emails each recipient once per digest period even when the send runs twice', function (): void {
    Notification::fake();

    $this->createUserWithRole(weeklyDigestSuperAdminRole(), [
        'email' => 'owner@example.test',
    ]);

    $rangeStart = CarbonImmutable::parse('2026-05-01 00:00:00');
    $rangeEnd = CarbonImmutable::parse('2026-05-08 00:00:00');

    $first = SendDashboardReportDigestAction::run(['owner@example.test'], $rangeStart, $rangeEnd, 90);
    $second = SendDashboardReportDigestAction::run(['Owner@Example.test '], $rangeStart, $rangeEnd, 90);

    expect($first)->toBe(['sent' => 1, 'skipped' => 0, 'failed' => []])
        ->and($second)->toBe(['sent' => 0, 'skipped' => 1, 'failed' => []]);

    Notification::assertSentOnDemandTimes(DashboardReportDigestNotification::class, 1);
});

it('explains the arrows once, under the headline figures', function (): void {
    $owner = $this->createUserWithRole(weeklyDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    Page::factory()->published(CarbonImmutable::parse('2026-05-04 09:00:00'))->create([
        'updated_at' => CarbonImmutable::parse('2026-05-04 09:00:00'),
        'updated_by' => $owner->getKey(),
    ]);

    $body = renderWeeklyDigestFor('owner@example.test');

    expect($body)
        ->toMatch('/Pages edited\s+1\s+New\s+' . preg_quote(__('capell-dashboard-reports::dashboard.digest_arrows_hint'), '/') . '/u')
        ->and(substr_count($body, __('capell-dashboard-reports::dashboard.digest_arrows_hint')))->toBe(1);
});

it('shows New when last week had none and hides a row with nothing in either week', function (): void {
    $owner = $this->createUserWithRole(weeklyDigestSuperAdminRole(), ['email' => 'owner@example.test']);

    // Published this week from a page last saved long ago, so nothing was edited in either week.
    Page::factory()->published(CarbonImmutable::parse('2026-05-04 09:00:00'))->create([
        'updated_at' => CarbonImmutable::parse('2026-03-01 09:00:00'),
        'updated_by' => $owner->getKey(),
    ]);

    expect(renderWeeklyDigestFor('owner@example.test'))
        ->toMatch('/Pages published\s+1\s+New\s/u')
        ->not->toContain(__('capell-dashboard-reports::dashboard.digest_badge_edited'));
});
