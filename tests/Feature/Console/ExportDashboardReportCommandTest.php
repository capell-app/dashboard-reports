<?php

declare(strict_types=1);

use Capell\Core\Models\Page;
use Capell\DashboardReports\Tests\DashboardReportsTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Spatie\Permission\Models\Role;

uses(DashboardReportsTestCase::class, CreatesAdminUser::class);

beforeEach(function (): void {
    Role::findOrCreate(exportCommandSuperAdminRole());
});

it('fails closed when an export actor is not provided', function (): void {
    Page::factory()->pending()->create();

    $this->artisan('capell:dashboard-reports:export', ['report' => 'content-health'])
        ->assertExitCode(2);
});

it('exports using the named administrators authorised scope', function (): void {
    $this->createUserWithRole(exportCommandSuperAdminRole(), [
        'email' => 'owner@example.test',
    ]);

    Page::factory()->pending()->create();

    $this->artisan('capell:dashboard-reports:export', [
        'report' => 'content-health',
        '--actor' => 'owner@example.test',
    ])
        ->expectsOutputToContain('scheduled_pages')
        ->assertSuccessful();
});

function exportCommandSuperAdminRole(): string
{
    $role = config('capell.roles.super_admin', 'super_admin');

    return is_string($role) && $role !== '' ? $role : 'super_admin';
}
