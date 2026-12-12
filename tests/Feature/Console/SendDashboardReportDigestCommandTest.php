<?php

declare(strict_types=1);

use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Notifications\DashboardReportDigestNotification;
use Capell\DashboardReports\Tests\DashboardReportsTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

uses(DashboardReportsTestCase::class, CreatesAdminUser::class);

function commandSuperAdminRole(): string
{
    $superAdminRole = config('capell.roles.super_admin', 'super_admin');

    return is_string($superAdminRole) ? $superAdminRole : 'super_admin';
}

beforeEach(function (): void {
    Role::findOrCreate(commandSuperAdminRole());
});

it('sends dashboard report digests to configured recipients from the command', function (): void {
    Notification::fake();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-08 12:00:00'));

    $this->createUserWithRole(commandSuperAdminRole(), [
        'email' => 'owner@example.test',
    ]);

    config()->set('capell-dashboard-reports.digest_recipients', ['owner@example.test']);

    $this
        ->artisan('capell:dashboard-reports:send-digest', [
            '--from' => '2026-05-01',
            '--to' => '2026-05-08',
        ])
        ->assertSuccessful();

    Notification::assertSentOnDemand(DashboardReportDigestNotification::class);
});

it('does not fail when no digest recipients are configured', function (): void {
    config()->set('capell-dashboard-reports.digest_recipients', []);

    $this
        ->artisan('capell:dashboard-reports:send-digest')
        ->assertSuccessful();
});

/**
 * Who the digest went to, in sending order.
 *
 * @return list<string>
 */
function commandDigestRecipients(): array
{
    $recipients = [];

    Notification::assertSentOnDemand(
        DashboardReportDigestNotification::class,
        function (DashboardReportDigestNotification $notification, array $channels, AnonymousNotifiable $notifiable) use (&$recipients): bool {
            $recipients[] = $notifiable->routes['mail'];

            return true;
        },
    );

    return $recipients;
}

it('still sends to everyone else when one recipient\'s digest fails, and sends to that recipient when the same period is run again', function (): void {
    Notification::fake();
    Exceptions::fake();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-08 12:00:00'));

    foreach (['ada@example.test', 'broken@example.test', 'cleo@example.test'] as $email) {
        $this->createUserWithRole(commandSuperAdminRole(), ['email' => $email]);
    }

    // A package section whose figures cannot be loaded for one recipient.
    $section = new class implements WeeklyDigestSection
    {
        public bool $failing = true;

        public function key(): string
        {
            return 'failing-test-section';
        }

        public function label(): string
        {
            return 'Failing test section';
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

        public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
        {
            throw_if($this->failing && data_get($actor, 'email') === 'broken@example.test', RuntimeException::class, 'Section figures unavailable');

            return [];
        }
    };
    app()->instance('dashboard-reports.tests.failing-section', $section);
    app()->tag(['dashboard-reports.tests.failing-section'], WeeklyDigestSection::TAG);

    config()->set('capell-dashboard-reports.digest_recipients', ['ada@example.test', 'broken@example.test', 'cleo@example.test']);
    $arguments = ['--from' => '2026-05-01', '--to' => '2026-05-08'];

    $this->artisan('capell:dashboard-reports:send-digest', $arguments)
        ->expectsOutputToContain('broken@example.test')
        ->assertFailed()
        ->run();

    expect(commandDigestRecipients())->toBe(['ada@example.test', 'cleo@example.test']);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Section figures unavailable');

    // Once the section recovers, only the recipient who missed out is sent this week's digest.
    $section->failing = false;
    Notification::fake();

    $this->artisan('capell:dashboard-reports:send-digest', $arguments)
        ->assertSuccessful()
        ->run();

    expect(commandDigestRecipients())->toBe(['broken@example.test']);
});
