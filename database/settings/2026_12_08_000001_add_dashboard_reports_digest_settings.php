<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('dashboard_reports_digest.section_order')) {
            $this->migrator->add('dashboard_reports_digest.section_order', []);
        }
    }
};
