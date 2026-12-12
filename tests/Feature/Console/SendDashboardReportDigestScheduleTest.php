<?php

declare(strict_types=1);

use Capell\DashboardReports\Tests\DashboardReportsTestCase;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

uses(DashboardReportsTestCase::class);

/**
 * The digest events on a freshly resolved schedule, so config set by the
 * test is read when the schedule is built.
 *
 * @return list<Event>
 */
function scheduledDigestEvents(): array
{
    app()->forgetInstance(Schedule::class);

    return array_values(array_filter(
        resolve(Schedule::class)->events(),
        static fn (Event $event): bool => str_contains((string) $event->command, 'capell:dashboard-reports:send-digest'),
    ));
}

it('sends the digest once a week on the configured day and time when the schedule is switched on', function (): void {
    config()->set('capell-dashboard-reports.digest_schedule_enabled', true);
    config()->set('capell-dashboard-reports.digest_schedule_day', 2);
    config()->set('capell-dashboard-reports.digest_schedule_time', '07:30');

    $events = scheduledDigestEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0]->expression)->toBe('30 7 * * 2')
        ->and($events[0]->onOneServer)->toBeTrue()
        ->and($events[0]->withoutOverlapping)->toBeTrue();
});

it('defaults to Monday at 08:00 when the schedule is switched on', function (): void {
    config()->set('capell-dashboard-reports.digest_schedule_enabled', true);

    expect(scheduledDigestEvents()[0]->expression)->toBe('0 8 * * 1');
});

it('does not schedule the digest until the schedule is switched on', function (): void {
    expect(config('capell-dashboard-reports.digest_schedule_enabled'))->toBeFalse()
        ->and(scheduledDigestEvents())->toBe([]);
});
