<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\LiveChat;

use Capell\Core\Facades\CapellCore;
use Capell\DashboardReports\Bridges\CountsWeeklyDigestRows;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Capell\DashboardReports\Enums\WeeklyDigestDirection;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestUrls;
use Capell\LiveChat\Enums\ConversationStatus;
use Capell\LiveChat\Filament\Resources\Conversations\ConversationResource;
use Capell\LiveChat\Models\LiveChatConversation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * New conversations, visitors who left contact details and chats still
 * waiting for a person, for people who read live chat. Off until a recipient
 * ticks it.
 */
final class LiveChatWeeklyDigestSection implements WeeklyDigestSection
{
    use CountsWeeklyDigestRows;

    #[Override]
    public function key(): string
    {
        return 'live-chat';
    }

    #[Override]
    public function label(): string
    {
        return __('capell-dashboard-reports::dashboard.digest_live_chat_label');
    }

    #[Override]
    public function package(): string
    {
        return 'capell-app/live-chat';
    }

    #[Override]
    public function enabledByDefault(): bool
    {
        return false;
    }

    #[Override]
    public function allows(Authenticatable $actor): bool
    {
        if (! CapellCore::isPackageAvailable('capell-app/live-chat')) {
            return false;
        }

        return Gate::forUser($actor)->allows('viewAny', LiveChatConversation::class);
    }

    #[Override]
    public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/live-chat')) {
            return [];
        }

        return [
            new WeeklyDigestTableData(
                key: 'live-chat',
                title: __('capell-dashboard-reports::dashboard.digest_live_chat_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_column_metric_generic'),
                rows: [
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_live_chat_conversations'),
                        static fn () => LiveChatConversation::query(),
                        'created_at',
                        $siteIds,
                        $rangeStart,
                        $rangeEnd,
                    ),
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_live_chat_contacts'),
                        static fn () => LiveChatConversation::query(),
                        'contact_captured_at',
                        $siteIds,
                        $rangeStart,
                        $rangeEnd,
                    ),
                    // Conversations started in each week that are still waiting for someone on the team to reply.
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_live_chat_waiting'),
                        static fn () => LiveChatConversation::query()->where('status', ConversationStatus::WaitingForHuman->value),
                        'created_at',
                        $siteIds,
                        $rangeStart,
                        $rangeEnd,
                        WeeklyDigestDirection::LowerIsBetter,
                    ),
                ],
                viewAllUrl: WeeklyDigestUrls::resource(ConversationResource::class),
            ),
        ];
    }
}
