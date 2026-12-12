<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Settings;

use Capell\Core\Contracts\SettingsContract;
use Capell\DashboardReports\Filament\Settings\WeeklyDigestSettingsSchema;
use Spatie\LaravelSettings\Settings;

final class DashboardReportsDigestSettings extends Settings implements SettingsContract
{
    /**
     * The order package sections appear in the weekly digest, as the settings
     * form saves it: one item per section holding its key.
     *
     * @phpstan-var list<array<string, string>>
     */
    public array $section_order = [];

    public static function group(): string
    {
        return 'dashboard_reports_digest';
    }

    public static function schema(): string
    {
        return WeeklyDigestSettingsSchema::class;
    }

    /**
     * @return list<string>
     */
    public static function keysFrom(mixed $saved): array
    {
        if (! is_array($saved)) {
            return [];
        }

        $keys = [];

        foreach ($saved as $item) {
            $key = is_array($item) ? ($item['key'] ?? null) : $item;

            if (is_string($key) && $key !== '' && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
