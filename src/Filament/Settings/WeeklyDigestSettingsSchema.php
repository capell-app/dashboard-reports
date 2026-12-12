<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Filament\Settings;

use Capell\Admin\Filament\Contracts\HasSchema;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestSectionRegistry;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Override;

/** One order of package sections for the whole installation, dragged into place. */
final class WeeklyDigestSettingsSchema implements HasSchema
{
    #[Override]
    public static function make(Schema $configurator): array
    {
        $registry = resolve(WeeklyDigestSectionRegistry::class);
        $labels = [];

        foreach ($registry->available() as $section) {
            $labels[$section->key()] = $section->label();
        }

        return [
            Text::make(__('capell-dashboard-reports::dashboard.digest_settings_no_sections'))
                ->visible(fn (): bool => $labels === [])
                ->columnSpanFull(),
            Repeater::make('section_order')
                ->label(__('capell-dashboard-reports::dashboard.digest_settings_section_order'))
                ->helperText(__('capell-dashboard-reports::dashboard.digest_settings_section_order_helper'))
                ->schema([Hidden::make('key')])
                ->formatStateUsing(fn (): array => array_map(
                    static fn (WeeklyDigestSection $section): array => ['key' => $section->key()],
                    $registry->ordered(),
                ))
                ->itemLabel(static fn (array $state): ?string => is_string($state['key'] ?? null) ? ($labels[$state['key']] ?? $state['key']) : null)
                ->addable(false)
                ->deletable(false)
                ->reorderable()
                ->collapsed()
                ->visible(fn (): bool => $labels !== [])
                ->columnSpanFull(),
        ];
    }
}
