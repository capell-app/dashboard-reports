# Extension and action examples

<!-- Maintained by scripts/generate-package-readmes.php -->

Use the action functions with records and Data objects supplied by your application.
They pass each argument to the package operation and return its result.

These adapters show container registration. Use the owning package registry when
a contract requires contributor discovery.

Contract adapters wrap an existing implementation. Call their registration function
from your service provider with that implementation; tagged contracts keep their declared tag.
Resolve the backend by its concrete class before registration so the replacement contract
does not resolve itself. Static contract metadata uses one backend class per adapter.

## Contract `Capell\DashboardReports\Contracts\WeeklyDigestSection`

<!-- example: contract Capell\DashboardReports\Contracts\WeeklyDigestSection -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\DashboardReports;

final class WeeklyDigestSectionAdapter implements \Capell\DashboardReports\Contracts\WeeklyDigestSection
{
    public function __construct(private readonly \Capell\DashboardReports\Contracts\WeeklyDigestSection $backend) {}

    #[\Override]
    public function allows(\Illuminate\Contracts\Auth\Authenticatable $actor): bool
    {
        return $this->backend->allows($actor);
    }

    #[\Override]
    public function enabledByDefault(): bool
    {
        return $this->backend->enabledByDefault();
    }

    #[\Override]
    public function key(): string
    {
        return $this->backend->key();
    }

    #[\Override]
    public function label(): string
    {
        return $this->backend->label();
    }

    #[\Override]
    public function package(): string
    {
        return $this->backend->package();
    }

    #[\Override]
    public function tables(\Illuminate\Contracts\Auth\Authenticatable $actor, ?array $siteIds, \Carbon\CarbonImmutable $rangeStart, \Carbon\CarbonImmutable $rangeEnd): array
    {
        return $this->backend->tables($actor, $siteIds, $rangeStart, $rangeEnd);
    }
}

function registerWeeklyDigestSectionAdapter(\Capell\DashboardReports\Contracts\WeeklyDigestSection $backend): void
{
    app()->bind(WeeklyDigestSectionAdapter::class, static fn (): WeeklyDigestSectionAdapter => new WeeklyDigestSectionAdapter($backend));
    app()->bind(\Capell\DashboardReports\Contracts\WeeklyDigestSection::class, WeeklyDigestSectionAdapter::class);
    app()->tag([WeeklyDigestSectionAdapter::class], \Capell\DashboardReports\Contracts\WeeklyDigestSection::TAG);
}
```
