<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\FormBuilder;

use Capell\Core\Facades\CapellCore;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestMetricData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestUrls;
use Capell\FormBuilder\Enums\SubmissionStatus;
use Capell\FormBuilder\Filament\Resources\Submissions\SubmissionResource;
use Capell\FormBuilder\Models\Form;
use Capell\FormBuilder\Models\Submission;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Override;

/** Submissions per form, leaving out spam, for people who read submissions. */
final class FormBuilderWeeklyDigestSection implements WeeklyDigestSection
{
    #[Override]
    public function key(): string
    {
        return 'form-builder';
    }

    #[Override]
    public function label(): string
    {
        return __('capell-dashboard-reports::dashboard.digest_forms_label');
    }

    #[Override]
    public function package(): string
    {
        return 'capell-app/form-builder';
    }

    #[Override]
    public function enabledByDefault(): bool
    {
        return true;
    }

    #[Override]
    public function allows(Authenticatable $actor): bool
    {
        if (! CapellCore::isPackageAvailable('capell-app/form-builder')) {
            return false;
        }

        return Gate::forUser($actor)->allows('viewAny', Submission::class);
    }

    #[Override]
    public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/form-builder')) {
            return [];
        }

        $previousStart = $rangeStart->subSeconds((int) $rangeStart->diffInSeconds($rangeEnd));
        $current = $this->submissionsByForm($siteIds, $rangeStart, $rangeEnd);
        $previous = $this->submissionsByForm($siteIds, $previousStart, $rangeStart);
        $names = Form::query()->whereKey(array_keys($current + $previous))->pluck('name', 'id');
        $rows = [];

        foreach ($current + $previous as $formId => $unused) {
            $name = $names[$formId] ?? null;

            if (is_string($name)) {
                $rows[] = new WeeklyDigestRowData($name, new WeeklyDigestMetricData($current[$formId] ?? 0, $previous[$formId] ?? 0));
            }
        }

        return [
            new WeeklyDigestTableData(
                key: 'form-builder',
                title: __('capell-dashboard-reports::dashboard.digest_forms_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_forms_column'),
                rows: $rows,
                viewAllUrl: WeeklyDigestUrls::resource(SubmissionResource::class),
                ranked: true,
            ),
        ];
    }

    /**
     * @param  list<int>|null  $siteIds
     * @return array<int, int>
     */
    private function submissionsByForm(?array $siteIds, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/form-builder')) {
            return [];
        }

        $query = Submission::query()
            ->where('status', '!=', SubmissionStatus::Spam->value)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end);

        if ($siteIds !== null) {
            $query->whereIn('site_id', $siteIds);
        }

        $counts = [];

        foreach ($query->toBase()->selectRaw('form_id, COUNT(*) as digest_count')->groupBy('form_id')->get() as $row) {
            $counts[(int) $row->form_id] = (int) $row->digest_count;
        }

        return $counts;
    }
}
