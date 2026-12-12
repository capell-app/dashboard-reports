<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Support\Dashboard;

use Capell\Admin\Models\AdminNotificationSubscription;
use Capell\Admin\Support\Notifications\AdminNotificationGroupRegistry;
use Capell\Core\Support\TableName;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Each digest section is a notification group, so a person ticks or clears it
 * with their other notification preferences on their user record. Without a
 * choice of their own they get the section's default.
 */
final class WeeklyDigestSectionPreferences
{
    public const string GROUP_PREFIX = 'dashboard_reports_digest_';

    public static function groupKey(WeeklyDigestSection $section): string
    {
        return self::GROUP_PREFIX . $section->key();
    }

    public function registerGroups(AdminNotificationGroupRegistry $groups): void
    {
        foreach (resolve(WeeklyDigestSectionRegistry::class)->available() as $section) {
            $groups->register(
                key: self::groupKey($section),
                label: __('capell-dashboard-reports::dashboard.digest_preference_label', ['section' => $section->label()]),
                description: __('capell-dashboard-reports::dashboard.digest_preference_description', ['section' => $section->label()]),
                defaultRecipients: fn (): Collection => $section->enabledByDefault() ? $this->configuredRecipients() : new Collection,
            );
        }
    }

    /**
     * The sections this person has chosen, or left at their default.
     *
     * @param  list<WeeklyDigestSection>  $sections
     * @return list<WeeklyDigestSection>
     */
    public function wantedBy(Model $user, array $sections): array
    {
        $choices = $this->choices($user);

        return array_values(array_filter(
            $sections,
            static fn (WeeklyDigestSection $section): bool => $choices[self::groupKey($section)] ?? $section->enabledByDefault(),
        ));
    }

    /**
     * @return array<string, bool>
     */
    private function choices(Model $user): array
    {
        if (! Schema::hasTable(TableName::resolve('capell_admin_notification_subscriptions'))) {
            return [];
        }

        $choices = [];

        $rows = AdminNotificationSubscription::query()
            ->where('user_type', $user::class)
            ->where('user_id', $user->getKey())
            ->where('group_key', 'like', self::GROUP_PREFIX . '%')
            ->get(['group_key', 'subscribed']);

        foreach ($rows as $row) {
            $choices[(string) $row->group_key] = (bool) $row->subscribed;
        }

        return $choices;
    }

    /**
     * The people the digest goes to, so their preferences show a default-on
     * section as ticked until they clear it.
     *
     * @return Collection<int, Model>
     */
    private function configuredRecipients(): Collection
    {
        $modelClass = config('auth.providers.users.model');
        $emails = config('capell-dashboard-reports.digest_recipients', []);

        if (! is_string($modelClass) || ! is_subclass_of($modelClass, Model::class) || ! is_array($emails) || $emails === []) {
            return new Collection;
        }

        $emails = array_values(array_filter(array_map(static fn (mixed $email): string => is_string($email) ? strtolower(trim($email)) : '', $emails)));

        return $modelClass::query()->whereIn('email', $emails)->get();
    }
}
