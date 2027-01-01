<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\DashboardReports\Actions\Dashboard\SendDashboardReportDigestAction;
use Capell\DashboardReports\Notifications\DashboardReportDigestNotification;
use Capell\DashboardReports\Tests\DashboardReportsWithShopTestCase;
use Capell\Shop\Actions\LinkStoreSiteAction;
use Capell\Shop\Data\StoreSiteData;
use Capell\ShopAdmin\Tests\Support\OrderFixtures;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(DashboardReportsWithShopTestCase::class, CreatesAdminUser::class);

beforeEach(function (): void {
    config()->set('permission.teams', true);
    resolve(PermissionRegistrar::class)->teams = true;
    Role::findOrCreate('digest_order_handler')->givePermissionTo(Permission::findOrCreate('View:ShopOrder'));
    Role::findOrCreate('digest_catalogue_editor')->givePermissionTo(Permission::findOrCreate('View:ShopProduct'));
});

afterEach(function (): void {
    Date::setTestNow();
});

/** The 1 to 8 May digest for one recipient, as the plain text of the email. */
function renderShopDigest(string $email): string
{
    Date::setTestNow('2026-05-08 12:00:00');
    Notification::fake();

    SendDashboardReportDigestAction::run([$email], CarbonImmutable::parse('2026-05-01 00:00:00'), CarbonImmutable::parse('2026-05-08 00:00:00'), 90);

    $rendered = '';

    Notification::assertSentOnDemand(
        DashboardReportDigestNotification::class,
        function (DashboardReportDigestNotification $notification) use (&$rendered): bool {
            $rendered = html_entity_decode(strip_tags((string) $notification->toMail(new AnonymousNotifiable)->render()));

            return true;
        },
    );

    return $rendered;
}

/** Two paid orders of two teas this week and one last week. */
function seedShopWeeks(Site $site): void
{
    foreach (['2026-04-28 10:00:00', '2026-05-04 10:00:00', '2026-05-05 10:00:00'] as $placedAt) {
        Date::setTestNow($placedAt);
        OrderFixtures::pay(OrderFixtures::order(site: (string) $site->id));
    }
}

it('shows paid orders, revenue and best-selling products to someone who may open Shop reports', function (): void {
    $site = Site::factory()->create();
    $this->createUser(['email' => 'olive@example.test'])->assignRoleForSite($site, 'digest_order_handler');
    seedShopWeeks($site);

    expect(renderShopDigest('olive@example.test'))
        ->toMatch('/Paid orders\s+2\s+↑ 1\s/u')
        ->toMatch('/Revenue \(GBP\)\s+£52\.00\s+↑ £26\.00\s/u')
        ->toMatch('/Tea\s+4\s+↑ 2\s/u');
});

it('counts an order in the week it was paid when it was placed the week before', function (): void {
    $site = Site::factory()->create();
    $this->createUser(['email' => 'olive@example.test'])->assignRoleForSite($site, 'digest_order_handler');
    Date::setTestNow('2026-04-30 23:50:00');
    $order = OrderFixtures::order(site: (string) $site->id);
    Date::setTestNow('2026-05-01 00:10:00');
    OrderFixtures::pay($order);

    expect(renderShopDigest('olive@example.test'))
        ->toMatch('/Paid orders\s+1\s+New\s/u')
        ->toMatch('/Tea\s+2\s+New\s/u');
});

it("counts a store that serves two of the recipient's sites once", function (): void {
    $north = Site::factory()->create();
    $south = Site::factory()->create();
    $olive = $this->createUser(['email' => 'olive@example.test']);
    $olive->assignRoleForSite($north, 'digest_order_handler');
    $olive->assignRoleForSite($south, 'digest_order_handler');
    seedShopWeeks($north);
    LinkStoreSiteAction::run(new StoreSiteData('north-shop', (string) $south->id));

    expect(renderShopDigest('olive@example.test'))
        ->toMatch('/Paid orders\s+2\s+↑ 1\s/u')
        ->toMatch('/Revenue \(GBP\)\s+£52\.00\s+↑ £26\.00\s/u')
        ->toMatch('/Tea\s+4\s+↑ 2\s/u');
});

it('hides revenue from someone who works on the catalogue but may not open Shop reports', function (): void {
    $site = Site::factory()->create();
    $this->createUser(['email' => 'carl@example.test'])->assignRoleForSite($site, 'digest_catalogue_editor');
    seedShopWeeks($site);

    expect(renderShopDigest('carl@example.test'))
        ->toMatch('/Paid orders\s+2\s+↑ 1\s/u')
        ->toMatch('/Tea\s+4\s+↑ 2\s/u')
        ->not->toContain('Revenue')
        ->not->toContain('£');
});

it('leaves the Shop out for someone with no Shop permission', function (): void {
    $site = Site::factory()->create();
    Role::findOrCreate('digest_page_editor');
    $this->createUser(['email' => 'vic@example.test'])->assignRoleForSite($site, 'digest_page_editor');
    seedShopWeeks($site);

    expect(renderShopDigest('vic@example.test'))->not->toContain('Paid orders')->not->toContain('Tea');
});
