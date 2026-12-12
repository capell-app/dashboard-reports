<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Support\Dashboard;

use Capell\Admin\Data\Dashboard\ContentHealthIssueData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestInsightsData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestSourceData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Carbon\CarbonImmutable;

/**
 * What the digest email shows, worked out from the digest data before the
 * templates print it: the summary sentence, the bar heights, initials and
 * which section rows become tiles. It runs no queries.
 */
final readonly class WeeklyDigestMailView
{
    /** The tallest bar in the visits chart, in pixels. */
    public const int CHART_HEIGHT = 110;

    /** At most this many rows of a package table are shown as tiles; the rest are a list. */
    public const int TILE_LIMIT = 4;

    private const array AVATAR_COLOURS = ['#0f766e', '#7c3aed', '#c2410c'];

    public WeeklyDigestMailFormatter $format;

    /**
     * @param  string|null  $siteName  The recipient's one site, or null to name the application.
     */
    public function __construct(public WeeklyDigestData $digest, bool $plainText, private ?string $siteName = null)
    {
        $this->format = new WeeklyDigestMailFormatter($plainText);
    }

    /** "Weekly digest · North Shop · May 1, 2026 to May 7, 2026": what this email covers and where it is from. */
    public function eyebrow(): string
    {
        $appName = config('app.name');
        $name = $this->siteName !== null && trim($this->siteName) !== '' ? $this->siteName : (is_string($appName) ? $appName : 'Capell');

        return __('capell-dashboard-reports::dashboard.digest_eyebrow', ['name' => $name, 'range' => $this->dateRange()]);
    }

    public function dateRange(): string
    {
        return __('capell-dashboard-reports::dashboard.digest_date_range', [
            'from' => $this->digest->rangeStart->toFormattedDateString(),
            'to' => $this->digest->lastDay()->toFormattedDateString(),
        ]);
    }

    /**
     * One sentence about the week, built from the figures: how visits moved
     * and the busiest day when Insights has visits, otherwise what was
     * published and edited.
     */
    public function summary(): string
    {
        $insights = $this->digest->insights;

        if ($insights instanceof WeeklyDigestInsightsData && ! $insights->visits->isEmpty()) {
            $busiest = count($insights->days) > 1 ? $insights->busiestDay() : null;
            $visits = $this->visitsSentence($insights);

            return $busiest instanceof CarbonImmutable
                ? __('capell-dashboard-reports::dashboard.digest_summary_with_busiest_day', ['visits' => $visits, 'day' => $this->dayName($busiest, 'dddd')])
                : __('capell-dashboard-reports::dashboard.digest_summary_sentence', ['visits' => $visits]);
        }

        if (! $this->digest->hasActivity()) {
            return __('capell-dashboard-reports::dashboard.digest_summary_quiet');
        }

        return __('capell-dashboard-reports::dashboard.digest_summary_activity', [
            'published' => trans_choice('capell-dashboard-reports::dashboard.digest_summary_published', $this->digest->published->current, ['count' => number_format($this->digest->published->current)]),
            'edited' => trans_choice('capell-dashboard-reports::dashboard.digest_summary_edited', $this->digest->edited->current, ['count' => number_format($this->digest->edited->current)]),
        ]);
    }

    /**
     * @return list<WeeklyDigestRowData>
     */
    public function badges(): array
    {
        return $this->digest->badges();
    }

    /**
     * Where the one line explaining the arrows goes: under the headline
     * figures, or under the header when only later panels show arrows.
     */
    public function arrowsHintPlacement(): ?string
    {
        if ($this->badges() !== []) {
            return 'badges';
        }

        return $this->hasContent() || $this->sources() !== [] || $this->sectionTables() !== [] ? 'header' : null;
    }

    /**
     * The visits chart, one column per day, each with this week's and last
     * week's bar scaled to the busiest day of either week.
     *
     * @return list<array{label: string, current: int, previous: int, currentHeight: int, previousHeight: int}>
     */
    public function chart(): array
    {
        $insights = $this->digest->insights;

        if (! $insights instanceof WeeklyDigestInsightsData || $insights->busiestDayVisits() === 0) {
            return [];
        }

        $highest = $insights->busiestDayVisits();
        $columns = [];

        foreach ($insights->days as $day) {
            $columns[] = [
                'label' => $this->dayName($day->day, 'ddd'),
                'current' => $day->visits->current,
                'previous' => $day->visits->previous,
                'currentHeight' => $this->barHeight($day->visits->current, $highest),
                'previousHeight' => $this->barHeight($day->visits->previous, $highest),
            ];
        }

        return $columns;
    }

    /** The chart as one line of text for this week or last week: "Mon 512, Tue 560 …". */
    public function chartLine(bool $thisWeek): string
    {
        return implode(', ', array_map(
            static fn (array $column): string => $column['label'] . ' ' . number_format($thisWeek ? $column['current'] : $column['previous']),
            $this->chart(),
        ));
    }

    /**
     * @return list<WeeklyDigestRowData>
     */
    public function growing(): array
    {
        return $this->digest->insights instanceof WeeklyDigestInsightsData ? $this->digest->insights->growingTable()->visibleRows() : [];
    }

    public function mostViewed(): ?WeeklyDigestTableData
    {
        $table = $this->digest->insights?->trendingTable();

        return $table instanceof WeeklyDigestTableData && ! $table->isEmpty() ? $table : null;
    }

    public function hasContent(): bool
    {
        return $this->growing() !== [] || $this->mostViewed() instanceof WeeklyDigestTableData;
    }

    /**
     * @return list<array{label: string, row: WeeklyDigestRowData, share: int}>
     */
    public function sources(): array
    {
        return $this->shares($this->digest->insights instanceof WeeklyDigestInsightsData ? $this->digest->insights->sources : []);
    }

    /**
     * @return list<array{label: string, row: WeeklyDigestRowData, share: int}>
     */
    public function countries(): array
    {
        return $this->shares($this->digest->insights instanceof WeeklyDigestInsightsData ? $this->digest->insights->countries : []);
    }

    /**
     * @return list<array{label: string, row: WeeklyDigestRowData, share: int}>
     */
    public function devices(): array
    {
        return $this->shares($this->digest->insights instanceof WeeklyDigestInsightsData ? $this->digest->insights->devices : []);
    }

    /**
     * @return list<array{name: string, initials: string, colour: string, pages: string}>
     */
    public function staff(): array
    {
        $staff = [];

        foreach ($this->digest->activeStaff as $index => $person) {
            $staff[] = [
                'name' => $person->name,
                'initials' => $this->initials($person->name),
                'colour' => self::AVATAR_COLOURS[$index % count(self::AVATAR_COLOURS)],
                'pages' => trans_choice('capell-dashboard-reports::dashboard.digest_staff_pages', $person->pagesEdited, ['count' => number_format($person->pagesEdited)]),
            ];
        }

        return $staff;
    }

    /**
     * Drafts, scheduled pages and, with Publishing Studio, workspaces in
     * review, each with its own colour. A tile with nothing waiting is left out.
     *
     * @return list<array{count: int, label: string, background: string, colour: string}>
     */
    public function waiting(): array
    {
        $tiles = [
            ['count' => $this->digest->drafts, 'label' => trans_choice('capell-dashboard-reports::dashboard.digest_tile_drafts', $this->digest->drafts), 'background' => '#f1f5f9', 'colour' => '#0f172a'],
            ['count' => $this->digest->scheduled, 'label' => trans_choice('capell-dashboard-reports::dashboard.digest_tile_scheduled', $this->digest->scheduled), 'background' => '#eff6ff', 'colour' => '#1d4ed8'],
        ];

        if ($this->digest->inReview !== null) {
            $tiles[] = ['count' => $this->digest->inReview, 'label' => trans_choice('capell-dashboard-reports::dashboard.digest_tile_in_review', $this->digest->inReview), 'background' => '#fffbeb', 'colour' => '#b45309'];
        }

        return array_values(array_filter($tiles, static fn (array $tile): bool => $tile['count'] > 0));
    }

    /**
     * Each package table with its rows split: a table of figures shows its
     * first rows as tiles and any more as a list; a ranked table, such as
     * best-selling products, is a list.
     *
     * @return list<array{table: WeeklyDigestTableData, tiles: list<WeeklyDigestRowData>, rows: list<WeeklyDigestRowData>}>
     */
    public function sectionTables(): array
    {
        $tables = [];

        foreach ($this->digest->sections as $section) {
            foreach ($section->tables as $table) {
                $rows = $table->visibleRows();

                if ($rows === []) {
                    continue;
                }

                $tables[] = $table->ranked
                    ? ['table' => $table, 'tiles' => [], 'rows' => $rows]
                    : ['table' => $table, 'tiles' => array_slice($rows, 0, self::TILE_LIMIT), 'rows' => array_slice($rows, self::TILE_LIMIT)];
            }
        }

        return $tables;
    }

    public function dashboardUrl(): string
    {
        return WeeklyDigestUrls::dashboard();
    }

    /**
     * The plain-text part: the same panels as the HTML part, in the same
     * order, as plain lines. Charts become one line of figures per week.
     */
    public function toPlainText(): string
    {
        $format = $this->format;
        $lines = [
            __('capell-dashboard-reports::dashboard.digest_heading'),
            $this->eyebrow(),
            '',
            $this->summary(),
        ];

        $row = static fn (WeeklyDigestRowData $row): string => '- ' . $format->label($row) . ': ' . $format->value($row) . ' (' . $format->changeText($row) . ')' . $format->linkSuffix($row);
        $panel = static function (string $title, array $body) use (&$lines): void {
            if ($body !== []) {
                array_push($lines, '', $title, ...$body);
            }
        };

        $badges = array_map($row, $this->badges());

        if ($badges !== []) {
            array_push($lines, '', ...$badges);
        }

        if ($this->arrowsHintPlacement() !== null) {
            $lines[] = __('capell-dashboard-reports::dashboard.digest_arrows_hint');
        }

        if ($this->chart() !== []) {
            $panel(__('capell-dashboard-reports::dashboard.digest_chart_title'), [
                __('capell-dashboard-reports::dashboard.digest_chart_this_week') . ': ' . $this->chartLine(thisWeek: true),
                __('capell-dashboard-reports::dashboard.digest_chart_last_week') . ': ' . $this->chartLine(thisWeek: false),
            ]);
        }

        $content = [];

        if ($this->growing() !== []) {
            $content[] = __('capell-dashboard-reports::dashboard.digest_content_growing') . ':';

            foreach ($this->growing() as $growing) {
                $content[] = '- ' . $format->defusedLabel($growing) . ': ' . $format->changeText($growing);
            }
        }

        $mostViewed = $this->mostViewed();

        if ($mostViewed instanceof WeeklyDigestTableData) {
            $content[] = $mostViewed->title . ':';
            array_push($content, ...array_map(
                static fn (WeeklyDigestRowData $page): string => '- ' . $format->defusedLabel($page) . ': ' . $format->value($page) . ' (' . $format->changeText($page) . ')',
                $mostViewed->visibleRows(),
            ));

            if ($mostViewed->viewAllUrl !== null) {
                $content[] = __('capell-dashboard-reports::dashboard.digest_view_all_insights') . ': ' . $mostViewed->viewAllUrl;
            }
        }

        $panel(__('capell-dashboard-reports::dashboard.digest_content_title'), $content);

        $shareLine = static fn (array $share): string => '- ' . $format->defuse($share['label']) . ': ' . number_format($share['row']->metric->current)
            . ', ' . __('capell-dashboard-reports::dashboard.digest_source_share', ['percent' => $share['share']])
            . ' (' . $format->changeText($share['row']) . ')';

        $panel(__('capell-dashboard-reports::dashboard.digest_sources_title'), array_map($shareLine, $this->sources()));

        $audience = [];

        foreach ([__('capell-dashboard-reports::dashboard.digest_countries') => $this->countries(), __('capell-dashboard-reports::dashboard.digest_devices') => $this->devices()] as $title => $shares) {
            if ($shares !== []) {
                array_push($audience, $title . ':', ...array_map($shareLine, $shares));
            }
        }

        $panel(__('capell-dashboard-reports::dashboard.digest_audience_title'), $audience);

        $panel(__('capell-dashboard-reports::dashboard.digest_section_staff'), array_map(
            static fn (array $person): string => '- ' . $person['name'] . ': ' . $person['pages'],
            $this->staff(),
        ));

        $panel(__('capell-dashboard-reports::dashboard.digest_section_waiting'), array_map(
            static fn (array $tile): string => '- ' . $tile['label'] . ': ' . number_format($tile['count']),
            $this->waiting(),
        ));

        $panel(__('capell-dashboard-reports::dashboard.digest_section_needs_work'), array_map(
            static fn (ContentHealthIssueData $issue): string => '- ' . $issue->label . ': ' . number_format($issue->count) . ($issue->filterUrl ? ' (' . $issue->filterUrl . ')' : ''),
            $this->digest->needsWork,
        ));

        foreach ($this->sectionTables() as $section) {
            // Listed labels can be text a visitor chose, such as a search query or a mistyped address.
            $body = [
                ...array_map($row, $section['tiles']),
                ...array_map(static fn (WeeklyDigestRowData $listed): string => '- ' . $format->defusedLabel($listed) . ': ' . $format->value($listed) . ' (' . $format->changeText($listed) . ')' . $format->linkSuffix($listed), $section['rows']),
            ];

            if ($section['table']->viewAllUrl !== null) {
                $body[] = __('capell-dashboard-reports::dashboard.digest_view_all') . ': ' . $section['table']->viewAllUrl;
            }

            $panel($section['table']->title, $body);
        }

        $lines[] = '';
        $lines[] = __('capell-dashboard-reports::dashboard.digest_footer_button') . ': ' . $this->dashboardUrl();
        $lines[] = '';
        $lines[] = __('capell-dashboard-reports::dashboard.digest_footer_reason');

        return implode("\n", $lines) . "\n";
    }

    /** Up to two capital letters from the first and last word of a name. */
    public function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);

        if ($words === false || $words === []) {
            return '?';
        }

        $first = mb_substr($words[0], 0, 1);
        $last = count($words) > 1 ? mb_substr($words[count($words) - 1], 0, 1) : '';

        return mb_strtoupper($first . $last);
    }

    /**
     * @param  list<WeeklyDigestSourceData>  $shares
     * @return list<array{label: string, row: WeeklyDigestRowData, share: int}>
     */
    private function shares(array $shares): array
    {
        return array_map(
            static fn (WeeklyDigestSourceData $share): array => ['label' => $share->label, 'row' => new WeeklyDigestRowData($share->label, $share->visits), 'share' => max(0, min(100, $share->share))],
            $shares,
        );
    }

    private function visitsSentence(WeeklyDigestInsightsData $insights): string
    {
        $visits = $insights->visits;

        if ($visits->previous === 0) {
            return trans_choice('capell-dashboard-reports::dashboard.digest_summary_visits_first', $visits->current, ['count' => number_format($visits->current)]);
        }

        $percent = (int) round(abs($visits->change()) * 100 / $visits->previous);

        return match (true) {
            $percent > 0 && $visits->change() > 0 => __('capell-dashboard-reports::dashboard.digest_summary_visits_up', ['percent' => number_format($percent)]),
            $percent > 0 && $visits->change() < 0 => __('capell-dashboard-reports::dashboard.digest_summary_visits_down', ['percent' => number_format($percent)]),
            default => __('capell-dashboard-reports::dashboard.digest_summary_visits_level'),
        };
    }

    private function dayName(CarbonImmutable $day, string $format): string
    {
        $localised = $day->locale(app()->getLocale());

        return ($localised instanceof CarbonImmutable ? $localised : $day)->isoFormat($format);
    }

    private function barHeight(int $value, int $highest): int
    {
        if ($value <= 0 || $highest <= 0) {
            return 0;
        }

        return max(3, (int) round($value * self::CHART_HEIGHT / $highest));
    }
}
