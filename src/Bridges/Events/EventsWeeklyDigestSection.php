<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\Events;

use Capell\Core\Facades\CapellCore;
use Capell\DashboardReports\Bridges\CountsWeeklyDigestRows;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestMetricData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Capell\DashboardReports\Enums\WeeklyDigestDirection;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestUrls;
use Capell\Events\Enums\EventRegistrationStatusEnum;
use Capell\Events\Filament\Resources\Registrations\EventRegistrationResource;
use Capell\Events\Models\Event;
use Capell\Events\Models\EventRegistration;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Override;

/**
 * New registrations, cancellations, registrations still pending and
 * the events people signed up for most, for people who handle registrations.
 */
final class EventsWeeklyDigestSection implements WeeklyDigestSection
{
    use CountsWeeklyDigestRows;

    #[Override]
    public function key(): string
    {
        return 'events';
    }

    #[Override]
    public function label(): string
    {
        return __('capell-dashboard-reports::dashboard.digest_events_label');
    }

    #[Override]
    public function package(): string
    {
        return 'capell-app/events';
    }

    #[Override]
    public function enabledByDefault(): bool
    {
        return true;
    }

    #[Override]
    public function allows(Authenticatable $actor): bool
    {
        if (! CapellCore::isPackageAvailable('capell-app/events')) {
            return false;
        }

        return Gate::forUser($actor)->allows('viewAny', EventRegistration::class);
    }

    #[Override]
    public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/events')) {
            return [];
        }

        $url = WeeklyDigestUrls::resource(EventRegistrationResource::class);

        // Registrations carry no site of their own, so the site filter goes through the event and the rows count every site.
        return [
            new WeeklyDigestTableData(
                key: 'events',
                title: __('capell-dashboard-reports::dashboard.digest_events_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_column_metric_generic'),
                rows: [
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_events_registrations'),
                        fn (): Builder => $this->registrations($siteIds),
                        'registered_at',
                        null,
                        $rangeStart,
                        $rangeEnd,
                    ),
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_events_cancelled'),
                        fn (): Builder => $this->registrations($siteIds),
                        'cancelled_at',
                        null,
                        $rangeStart,
                        $rangeEnd,
                        WeeklyDigestDirection::LowerIsBetter,
                    ),
                    // Registrations made in each week that nobody has confirmed or declined yet.
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_events_awaiting'),
                        fn (): Builder => $this->registrations($siteIds)->where('status', EventRegistrationStatusEnum::Pending->value),
                        'registered_at',
                        null,
                        $rangeStart,
                        $rangeEnd,
                        WeeklyDigestDirection::LowerIsBetter,
                    ),
                ],
                viewAllUrl: $url,
            ),
            new WeeklyDigestTableData(
                key: 'events-top',
                title: __('capell-dashboard-reports::dashboard.digest_events_top_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_events_top_column'),
                rows: $this->registrationsPerEvent($siteIds, $rangeStart, $rangeEnd),
                viewAllUrl: $url,
                ranked: true,
            ),
        ];
    }

    /**
     * Registrations for events on the given sites, or on every site when null.
     * Registrations for a deleted event are left out.
     *
     * @param  list<int>|null  $siteIds
     * @return Builder<EventRegistration>
     */
    private function registrations(?array $siteIds): Builder
    {
        if (! CapellCore::isPackageAvailable('capell-app/events')) {
            throw new LogicException('Events is not available.');
        }

        return EventRegistration::query()->whereHas(
            'occurrence.event',
            static fn (Builder $event): Builder => $siteIds === null ? $event : $event->whereIn('site_id', $siteIds),
        );
    }

    /**
     * @param  list<int>|null  $siteIds
     * @return list<WeeklyDigestRowData>
     */
    private function registrationsPerEvent(?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/events')) {
            return [];
        }

        $previousStart = $rangeStart->subSeconds((int) $rangeStart->diffInSeconds($rangeEnd));
        $current = $this->registrationsByEvent($siteIds, $rangeStart, $rangeEnd);
        $previous = $this->registrationsByEvent($siteIds, $previousStart, $rangeStart);
        $names = Event::query()->whereKey(array_keys($current + $previous))->pluck('name', 'id');
        $rows = [];

        foreach ($current + $previous as $eventId => $unused) {
            $name = $names[$eventId] ?? null;

            if (is_string($name)) {
                $rows[] = new WeeklyDigestRowData($name, new WeeklyDigestMetricData($current[$eventId] ?? 0, $previous[$eventId] ?? 0));
            }
        }

        return $rows;
    }

    /**
     * @param  list<int>|null  $siteIds
     * @return array<int, int>
     */
    private function registrationsByEvent(?array $siteIds, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/events')) {
            return [];
        }

        $registrations = new EventRegistration;
        $occurrences = $registrations->occurrence()->getRelated();
        $events = new Event;

        $query = EventRegistration::query()
            ->toBase()
            ->join($occurrences->getTable(), $occurrences->getQualifiedKeyName(), '=', $registrations->qualifyColumn('event_occurrence_id'))
            ->join($events->getTable(), $events->getQualifiedKeyName(), '=', $occurrences->qualifyColumn('event_id'))
            ->whereNull($events->getQualifiedDeletedAtColumn())
            ->where($registrations->qualifyColumn('registered_at'), '>=', $start)
            ->where($registrations->qualifyColumn('registered_at'), '<', $end);

        if ($siteIds !== null) {
            $query->whereIn($events->qualifyColumn('site_id'), $siteIds);
        }

        $counts = [];

        foreach ($query->select($events->getQualifiedKeyName() . ' as digest_event_id')->selectRaw('COUNT(*) as digest_count')->groupBy($events->getQualifiedKeyName())->get() as $row) {
            $counts[(int) $row->digest_event_id] = (int) $row->digest_count;
        }

        return $counts;
    }
}
