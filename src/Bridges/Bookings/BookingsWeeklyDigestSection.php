<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\Bookings;

use Capell\Bookings\Enums\AppointmentRequestStatusEnum;
use Capell\Bookings\Filament\Resources\AppointmentRequests\AppointmentRequestResource;
use Capell\Bookings\Models\AppointmentRequest;
use Capell\Core\Facades\CapellCore;
use Capell\DashboardReports\Bridges\CountsWeeklyDigestRows;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestMetricData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Capell\DashboardReports\Enums\WeeklyDigestDirection;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestUrls;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Override;

/** New bookings, cancellations and the busiest slots, for people who handle bookings. */
final class BookingsWeeklyDigestSection implements WeeklyDigestSection
{
    use CountsWeeklyDigestRows;

    #[Override]
    public function key(): string
    {
        return 'bookings';
    }

    #[Override]
    public function label(): string
    {
        return __('capell-dashboard-reports::dashboard.digest_bookings_label');
    }

    #[Override]
    public function package(): string
    {
        return 'capell-app/bookings';
    }

    #[Override]
    public function enabledByDefault(): bool
    {
        return true;
    }

    #[Override]
    public function allows(Authenticatable $actor): bool
    {
        if (! CapellCore::isPackageAvailable('capell-app/bookings')) {
            return false;
        }

        return Gate::forUser($actor)->allows('viewAny', AppointmentRequest::class);
    }

    #[Override]
    public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/bookings')) {
            return [];
        }

        $url = WeeklyDigestUrls::resource(AppointmentRequestResource::class);

        return [
            new WeeklyDigestTableData(
                key: 'bookings',
                title: __('capell-dashboard-reports::dashboard.digest_bookings_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_column_metric_generic'),
                rows: [
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_bookings_new'),
                        static fn () => AppointmentRequest::query()->where('status', '!=', AppointmentRequestStatusEnum::Provisional->value),
                        'created_at',
                        $siteIds,
                        $rangeStart,
                        $rangeEnd,
                    ),
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_bookings_cancelled'),
                        static fn () => AppointmentRequest::query(),
                        'cancelled_at',
                        $siteIds,
                        $rangeStart,
                        $rangeEnd,
                        WeeklyDigestDirection::LowerIsBetter,
                    ),
                ],
                viewAllUrl: $url,
            ),
            new WeeklyDigestTableData(
                key: 'bookings-slots',
                title: __('capell-dashboard-reports::dashboard.digest_bookings_slots_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_bookings_slot_column'),
                rows: $this->busiestSlots($siteIds, $rangeStart, $rangeEnd),
                viewAllUrl: $url,
                ranked: true,
            ),
        ];
    }

    /**
     * Bookings starting at each weekday and time this week, against the same
     * weekday and time last week.
     *
     * @param  list<int>|null  $siteIds
     * @return list<WeeklyDigestRowData>
     */
    private function busiestSlots(?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        $previousStart = $rangeStart->subSeconds((int) $rangeStart->diffInSeconds($rangeEnd));
        $current = $this->slotCounts($siteIds, $rangeStart, $rangeEnd);
        $previous = $this->slotCounts($siteIds, $previousStart, $rangeStart);
        $rows = [];

        foreach ($current as $slot => $count) {
            $rows[] = new WeeklyDigestRowData((string) $slot, new WeeklyDigestMetricData($count, $previous[$slot] ?? 0));
        }

        return $rows;
    }

    /**
     * @param  list<int>|null  $siteIds
     * @return array<string, int>
     */
    private function slotCounts(?array $siteIds, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/bookings')) {
            return [];
        }

        $counts = [];

        // Statuses that never took a slot, so they do not make a slot busy.
        $notBooked = [
            AppointmentRequestStatusEnum::Provisional->value,
            AppointmentRequestStatusEnum::Declined->value,
            AppointmentRequestStatusEnum::Cancelled->value,
        ];

        $starts = $this->between(
            AppointmentRequest::query()->whereNotIn('status', $notBooked),
            'requested_starts_at',
            $siteIds,
            $start,
            $end,
        )->pluck('requested_starts_at');

        foreach ($starts as $startsAt) {
            if ($startsAt instanceof DateTimeInterface) {
                $slot = CarbonImmutable::instance($startsAt)->translatedFormat('l H:i');
                $counts[$slot] = ($counts[$slot] ?? 0) + 1;
            }
        }

        return $counts;
    }
}
